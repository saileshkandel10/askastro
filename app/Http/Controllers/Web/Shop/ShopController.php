<?php

namespace App\Http\Controllers\Web\Shop;

use App\Http\Controllers\Concerns\ShopResponses;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\ProviderManager;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopProduct;
use App\Modules\Shop\Models\ShopProvince;
use App\Modules\Shop\Models\ShopVendor;
use App\Modules\Shop\Models\ShopWishlist;
use App\Modules\Shop\Services\ShopCartService;
use App\Modules\Shop\Services\ShopCatalogService;
use App\Modules\Shop\Services\ShopPresenter;
use App\Modules\Shop\Services\ShopPricingService;
use App\Modules\Shop\Services\ShopValidation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public AstroShop discovery, product detail, cart, checkout, wishlist. */
class ShopController extends Controller
{
    use ShopResponses;

    public function __construct(
        private readonly ShopCatalogService $catalog,
        private readonly ShopCartService $carts,
        private readonly ShopPricingService $pricing,
        private readonly WalletService $wallets,
        private readonly ProviderManager $providers,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'category', 'vendor', 'min_price_paisa', 'max_price_paisa', 'in_stock', 'sort']);
        $products = $this->catalog->discover($filters, 12);

        return Inertia::render('Shop/Index', [
            'products' => collect($products->items())->map(fn ($p) => ShopPresenter::product($p))->all(),
            'pagination' => [
                'current_page' => $products->currentPage(), 'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(), 'total' => $products->total(),
            ],
            'categories' => ShopCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($c) => ShopPresenter::category($c))->all(),
            'vendors' => ShopVendor::query()->where('status', 'approved')->orderBy('shop_name')->get()
                ->map(fn ($v) => ['id' => $v->id, 'shop_name' => $v->shop_name, 'slug' => $v->slug])->all(),
            'filters' => $filters,
            'wishlist_ids' => $this->wishlistIds($request),
            'enabled' => $this->pricing->enabled(),
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        try {
            $product = $this->catalog->publicProduct($slug);
        } catch (ShopException) {
            abort(404);
        }

        return Inertia::render('Shop/Show', [
            'product' => ShopPresenter::product($product),
            'wishlist_ids' => $this->wishlistIds($request),
            'enabled' => $this->pricing->enabled(),
        ]);
    }

    public function cart(Request $request): Response
    {
        $cart = $this->shopCart($request, $this->carts);

        return Inertia::render('Shop/Cart', [
            'cart' => $this->carts->quote($cart, $request->user(), $request->query('province')),
            'provinces' => $this->provinces(),
            'enabled' => $this->pricing->enabled(),
        ]);
    }

    public function checkout(Request $request): Response
    {
        $cart = $this->shopCart($request, $this->carts);
        $wallet = $this->wallets->customerWallet($request->user());

        return Inertia::render('Shop/Checkout', [
            'cart' => $this->carts->quote($cart, $request->user()),
            'provinces' => $this->provinces(),
            'wallet' => ['available_paisa' => $wallet->available_paisa, 'promo_paisa' => $wallet->promo_paisa],
            'cod_enabled' => $this->pricing->codEnabled(),
            'gateway_providers' => $this->providers->configuredKeys(),
            'enabled' => $this->pricing->enabled(),
        ]);
    }

    // ---- Cart mutations (guest or auth) --------------------------------------

    public function addCartItem(Request $request)
    {
        $data = $request->validate(ShopValidation::cartItem());
        try {
            $cart = $this->carts->addItem($this->shopCart($request, $this->carts), $data['variant_id'], $data['quantity'] ?? 1);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['cart' => $this->carts->quote($cart, $request->user()), 'guest_token' => $cart->guest_token], '/shop/cart', __('app.shop.messages.added_to_cart'));
    }

    public function updateCartItem(Request $request)
    {
        $data = $request->validate(ShopValidation::cartItem());
        try {
            $cart = $this->carts->updateItem($this->shopCart($request, $this->carts), $data['variant_id'], $data['quantity'] ?? 1);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['cart' => $this->carts->quote($cart, $request->user()), 'guest_token' => $cart->guest_token], '/shop/cart', __('app.shop.messages.cart_updated'));
    }

    public function removeCartItem(Request $request, int $variant)
    {
        $cart = $this->carts->removeItem($this->shopCart($request, $this->carts), $variant);

        return $this->shopOk($request, ['cart' => $this->carts->quote($cart, $request->user()), 'guest_token' => $cart->guest_token], '/shop/cart', __('app.shop.messages.cart_updated'));
    }

    public function applyCoupon(Request $request)
    {
        $data = $request->validate(['coupon_code' => ['nullable', 'string', 'max:60']]);
        $cart = $this->carts->setCoupon($this->shopCart($request, $this->carts), $data['coupon_code'] ?? null);
        $quote = $this->carts->quote($cart, $request->user());
        if ($quote['coupon_error']) {
            try {
                throw new ShopException($quote['coupon_error'], __('app.shop.errors.'.$this->couponErrorKey($quote['coupon_error'])));
            } catch (\Throwable $e) {
                return $this->shopFail($request, $e);
            }
        }

        return $this->shopOk($request, ['cart' => $quote], '/shop/cart', __('app.shop.messages.coupon_applied'));
    }

    public function mergeCart(Request $request)
    {
        $cart = $this->shopCart($request, $this->carts); // merges guest token automatically

        return $this->shopOk($request, ['cart' => $this->carts->quote($cart, $request->user()), 'guest_token' => $cart->guest_token], '/shop/cart', __('app.shop.messages.cart_updated'));
    }

    // ---- Wishlist ---------------------------------------------------------------

    public function wishlist(Request $request): Response
    {
        $products = ShopProduct::query()->published()
            ->whereIn('id', ShopWishlist::query()->where('user_id', $request->user()->id)->pluck('product_id'))
            ->with(['category', 'vendor', 'images', 'variants' => fn ($q) => $q->where('is_active', true)])
            ->latest('id')->get();

        return Inertia::render('Shop/Wishlist', [
            'products' => $products->map(fn ($p) => ShopPresenter::product($p))->all(),
            'wishlist_ids' => $products->pluck('id')->all(),
        ]);
    }

    public function toggleWishlist(Request $request, ShopProduct $product)
    {
        $added = $this->carts->toggleWishlist($request->user(), $product);

        return $this->shopOk($request, ['wishlisted' => $added], url()->previous(),
            __($added ? 'app.shop.messages.wishlist_added' : 'app.shop.messages.wishlist_removed'));
    }

    private function wishlistIds(Request $request): array
    {
        return $request->user()
            ? ShopWishlist::query()->where('user_id', $request->user()->id)->pluck('product_id')->all()
            : [];
    }

    private function provinces(): array
    {
        return ShopProvince::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn ($p) => ShopPresenter::province($p))->all();
    }

    private function couponErrorKey(string $code): string
    {
        return str_replace('shop_', '', $code);
    }
}
