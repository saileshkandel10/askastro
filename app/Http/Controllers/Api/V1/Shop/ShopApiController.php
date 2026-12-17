<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\ShopResponses;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use App\Modules\Finance\Services\WithdrawalService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopOrder;
use App\Modules\Shop\Models\ShopProduct;
use App\Modules\Shop\Models\ShopProductImage;
use App\Modules\Shop\Models\ShopProductVariant;
use App\Modules\Shop\Models\ShopProvince;
use App\Modules\Shop\Models\ShopSubOrder;
use App\Modules\Shop\Models\ShopVendorDocument;
use App\Modules\Shop\Models\ShopWishlist;
use App\Modules\Shop\Services\ShopCartService;
use App\Modules\Shop\Services\ShopCatalogService;
use App\Modules\Shop\Services\ShopOrderService;
use App\Modules\Shop\Services\ShopPresenter;
use App\Modules\Shop\Services\ShopValidation;
use App\Modules\Shop\Services\ShopVendorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** API v1 AstroShop parity: catalog, cart, checkout, orders, vendor. */
class ShopApiController extends ApiController
{
    use ShopResponses;

    public function __construct(
        private readonly ShopCatalogService $catalog,
        private readonly ShopCartService $carts,
        private readonly ShopOrderService $orders,
        private readonly ShopVendorService $vendors,
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
        private readonly WithdrawalService $withdrawals,
    ) {}

    // ---- Public catalog -------------------------------------------------------

    public function categories(): JsonResponse
    {
        return $this->success(['categories' => ShopCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn ($c) => ShopPresenter::category($c))->all()]);
    }

    public function provinces(): JsonResponse
    {
        return $this->success(['provinces' => ShopProvince::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn ($p) => ShopPresenter::province($p))->all()]);
    }

    public function products(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'category', 'vendor', 'min_price_paisa', 'max_price_paisa', 'in_stock', 'sort']);
        $products = $this->catalog->discover($filters, $this->perPage($request));

        return $this->success([
            'products' => collect($products->items())->map(fn ($p) => ShopPresenter::product($p))->all(),
            'pagination' => $this->pagination($products),
        ]);
    }

    public function product(string $slug): JsonResponse
    {
        return $this->success(['product' => ShopPresenter::product($this->catalog->publicProduct($slug))]);
    }

    // ---- Cart (guest token header or auth) -------------------------------------

    public function cart(Request $request): JsonResponse
    {
        $cart = $this->shopCart($request, $this->carts);

        return $this->success([
            'cart' => $this->carts->quote($cart, $request->user(), $request->query('province')),
            'guest_token' => $request->attributes->get('shop_guest_token'),
        ]);
    }

    public function addCartItem(Request $request): JsonResponse
    {
        $data = $request->validate(ShopValidation::cartItem());
        $cart = $this->carts->addItem($this->shopCart($request, $this->carts), $data['variant_id'], $data['quantity'] ?? 1);

        return $this->success([
            'cart' => $this->carts->quote($cart, $request->user()),
            'guest_token' => $request->attributes->get('shop_guest_token'),
        ], __('app.shop.messages.added_to_cart'));
    }

    public function updateCartItem(Request $request): JsonResponse
    {
        $data = $request->validate(ShopValidation::cartItem());
        $cart = $this->carts->updateItem($this->shopCart($request, $this->carts), $data['variant_id'], $data['quantity'] ?? 1);

        return $this->success(['cart' => $this->carts->quote($cart, $request->user())]);
    }

    public function removeCartItem(Request $request, int $variant): JsonResponse
    {
        $cart = $this->carts->removeItem($this->shopCart($request, $this->carts), $variant);

        return $this->success(['cart' => $this->carts->quote($cart, $request->user())]);
    }

    public function applyCoupon(Request $request): JsonResponse
    {
        $data = $request->validate(['coupon_code' => ['nullable', 'string', 'max:60']]);
        $cart = $this->carts->setCoupon($this->shopCart($request, $this->carts), $data['coupon_code'] ?? null);
        $quote = $this->carts->quote($cart, $request->user());
        if ($quote['coupon_error']) {
            throw new ShopException($quote['coupon_error'], __('app.shop.errors.'.str_replace('shop_', '', $quote['coupon_error'])));
        }

        return $this->success(['cart' => $quote]);
    }

    public function mergeCart(Request $request): JsonResponse
    {
        $cart = $this->shopCart($request, $this->carts);

        return $this->success(['cart' => $this->carts->quote($cart, $request->user())]);
    }

    // ---- Wishlist ----------------------------------------------------------------

    public function wishlist(Request $request): JsonResponse
    {
        $products = ShopProduct::query()->published()
            ->whereIn('id', ShopWishlist::query()->where('user_id', $request->user()->id)->pluck('product_id'))
            ->with(['category', 'vendor', 'images', 'variants' => fn ($q) => $q->where('is_active', true)])->get();

        return $this->success(['products' => $products->map(fn ($p) => ShopPresenter::product($p))->all()]);
    }

    public function toggleWishlist(Request $request, ShopProduct $product): JsonResponse
    {
        return $this->success(['wishlisted' => $this->carts->toggleWishlist($request->user(), $product)]);
    }

    // ---- Checkout + customer orders ------------------------------------------------

    public function checkout(Request $request): JsonResponse
    {
        $data = $request->validate(ShopValidation::checkout());
        $cart = empty($data['items']) ? $this->shopCart($request, $this->carts) : null;
        $result = $this->orders->placeOrder($request->user(), $data, $cart);

        return $this->success([
            'order' => ShopPresenter::order($result['order']),
            'initiation' => $result['initiation'],
        ], __('app.shop.messages.order_placed'), 201);
    }

    public function orders(Request $request): JsonResponse
    {
        $orders = ShopOrder::query()->with(['items', 'subOrders.vendor'])
            ->where('customer_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate($this->perPage($request));

        return $this->success([
            'orders' => collect($orders->items())->map(fn ($o) => ShopPresenter::order($o))->all(),
            'pagination' => $this->pagination($orders),
        ]);
    }

    public function order(Request $request, string $uuid): JsonResponse
    {
        return $this->success(['order' => ShopPresenter::order($this->ownOrder($request, $uuid))]);
    }

    public function payOrder(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'method' => ['required', 'in:wallet,gateway'],
            'provider' => ['nullable', 'string', 'max:40', 'required_if:method,gateway'],
        ]);
        $order = $this->ownOrder($request, $uuid);
        if ($data['method'] === 'wallet') {
            $order = $this->orders->payWithWallet($order, $request->user());
            $initiation = null;
        } else {
            $result = $this->orders->initiateGateway($order, $request->user(), $data['provider']);
            $order = $result['order'];
            $initiation = $result['initiation'];
        }

        return $this->success(['order' => ShopPresenter::order($order), 'initiation' => $initiation]);
    }

    public function cancelOrder(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $order = $this->orders->cancelByCustomer($this->ownOrder($request, $uuid), $request->user(), $data['reason'] ?? null);

        return $this->success(['order' => ShopPresenter::order($order)]);
    }

    public function requestReturn(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(ShopValidation::returnRequest());
        $return = $this->orders->requestReturn($this->ownOrder($request, $uuid), $request->user(), $data['items'], $data['reason']);

        return $this->success(['return' => ShopPresenter::returnRequest($return)], null, 201);
    }

    // ---- Vendor application -----------------------------------------------------------

    public function vendorApplication(Request $request): JsonResponse
    {
        $vendor = $this->vendors->forUser($request->user())->load('documents');

        return $this->success([
            'vendor' => ShopPresenter::vendor($vendor),
            'terms_version' => (string) $this->settings->get('shop.terms_version', '1.0'),
            'terms_text' => (string) $this->settings->get('shop.terms_text', ''),
        ]);
    }

    public function updateVendorApplication(Request $request): JsonResponse
    {
        $data = $request->validate(ShopValidation::vendorApplication());
        $vendor = $this->vendors->updateApplication($request->user(), $data);

        return $this->success(['vendor' => ShopPresenter::vendor($vendor)]);
    }

    public function submitVendorApplication(Request $request): JsonResponse
    {
        return $this->success(['vendor' => ShopPresenter::vendor($this->vendors->submit($request->user()))]);
    }

    public function storeVendorDocument(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:identity,pan,business_registration,other'],
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        $document = $this->vendors->storeDocument($request->user(), $request->file('document'), $data['type']);

        return $this->success(['document' => ['id' => $document->id, 'type' => $document->type, 'original_name' => $document->original_name]], null, 201);
    }

    public function destroyVendorDocument(Request $request, ShopVendorDocument $document): JsonResponse
    {
        $this->vendors->deleteDocument($request->user(), $document);

        return $this->success(null, __('app.shop.messages.document_deleted'));
    }

    public function downloadVendorDocument(Request $request, ShopVendorDocument $document)
    {
        $document->loadMissing('vendor');
        $user = $request->user();
        $isOwner = $document->vendor?->user_id === $user->id;
        if (! $isOwner && ! $user->hasPermission('shop.vendors.view')) {
            abort(403);
        }
        if (! $isOwner) {
            $this->audit->log('shop.kyc_document_viewed', $document->vendor, ['document_id' => $document->id], actor: $user);
        }
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->download($document->path, $document->original_name ?: 'document');
    }

    // ---- Vendor operations ---------------------------------------------------------------

    public function vendorDashboard(Request $request): JsonResponse
    {
        $vendor = $this->vendors->approvedFor($request->user());
        $products = $vendor->products()->with(['category', 'vendor', 'images', 'variants'])->latest('id')->get();
        $subOrders = $vendor->subOrders()->with(['items', 'vendor', 'order'])->latest('id')->limit(50)->get();
        $wallet = $this->wallets->earningsWallet($request->user());
        $earnings = AstrologerEarning::query()->where('wallet_id', $wallet->id)
            ->where('service', 'astroshop')->latest('id')->limit(50)->get();

        return $this->success([
            'vendor' => ShopPresenter::vendor($vendor),
            'products' => $products->map(fn ($p) => ShopPresenter::product($p, manage: true))->all(),
            'sub_orders' => $subOrders->map(fn ($s) => ShopPresenter::subOrder($s, manage: true) + [
                'order_reference' => $s->order?->reference, 'payment_status' => $s->order?->payment_status,
                'payment_method' => $s->order?->payment_method,
            ])->all(),
            'wallet' => ['pending_paisa' => $wallet->pending_paisa, 'available_paisa' => $wallet->available_paisa, 'reserved_paisa' => $wallet->reserved_paisa],
            'earnings' => $earnings->map(fn ($e) => [
                'id' => $e->id, 'gross_paisa' => $e->gross_paisa, 'commission_paisa' => $e->commission_paisa,
                'net_paisa' => $e->net_paisa, 'status' => $e->status,
                'available_at' => $e->available_at?->toIso8601String(),
                'reference' => $e->metadata['shop_order_reference'] ?? null,
            ])->all(),
        ]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $data = $request->validate(ShopValidation::product());
        $vendor = $this->vendors->approvedFor($request->user());
        $this->assertSkus($data['variants']);
        $product = $this->catalog->createProduct($vendor, $data);

        return $this->success(['product' => ShopPresenter::product($product, manage: true)], null, 201);
    }

    public function updateProduct(Request $request, ShopProduct $product): JsonResponse
    {
        $data = $request->validate(ShopValidation::product($product->id));
        $vendor = $this->vendors->approvedFor($request->user());
        $this->assertSkus($data['variants'], $product->id);
        $product = $this->catalog->updateProduct($vendor, $product, $data);

        return $this->success(['product' => ShopPresenter::product($product, manage: true)]);
    }

    public function transitionProduct(Request $request, ShopProduct $product): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'in:submit,publish,archive,unarchive']]);
        $vendor = $this->vendors->approvedFor($request->user());
        $product = $this->catalog->transitionProduct($vendor, $product, $data['action']);

        return $this->success(['product' => ShopPresenter::product($product, manage: true)]);
    }

    public function storeProductImage(Request $request, ShopProduct $product): JsonResponse
    {
        $data = $request->validate(ShopValidation::image());
        $vendor = $this->vendors->approvedFor($request->user());
        $image = $this->catalog->storeImage($vendor, $product, $request->file('image'), $data['alt'] ?? null);

        return $this->success(['image' => ['id' => $image->id, 'url' => $image->url()]], null, 201);
    }

    public function destroyProductImage(Request $request, ShopProduct $product, ShopProductImage $image): JsonResponse
    {
        $vendor = $this->vendors->approvedFor($request->user());
        $this->catalog->deleteImage($vendor, $product, $image);

        return $this->success(null, __('app.shop.messages.image_deleted'));
    }

    public function adjustInventory(Request $request, ShopProductVariant $variant): JsonResponse
    {
        $data = $request->validate([
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'delta' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $vendor = $this->vendors->approvedFor($request->user());
        $variant = $this->catalog->adjustInventory($request->user(), $vendor, $variant, $data['stock_quantity'] ?? null, $data['delta'] ?? null, $data['reason'] ?? null);

        return $this->success(['variant' => ShopPresenter::variant($variant, manage: true)]);
    }

    public function transitionSubOrder(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:processing,shipped,delivered,cancel'],
            'carrier' => ['nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'url', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $vendor = $this->vendors->approvedFor($request->user());
        $subOrder = ShopSubOrder::query()->with(['items', 'vendor', 'order'])
            ->where('uuid', $uuid)->where('vendor_id', $vendor->id)
            ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
        $subOrder = $data['action'] === 'cancel'
            ? $this->orders->cancelSubOrder($subOrder, $request->user(), $data['reason'] ?? null)
            : $this->orders->transitionSubOrder($subOrder, $request->user(), $data['action'], $data);

        return $this->success(['sub_order' => ShopPresenter::subOrder($subOrder, manage: true)]);
    }

    public function collectCod(Request $request, string $uuid): JsonResponse
    {
        $vendor = $this->vendors->approvedFor($request->user());
        $subOrder = ShopSubOrder::query()->with('order')
            ->where('uuid', $uuid)->where('vendor_id', $vendor->id)
            ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
        $order = $this->orders->markCodCollected($subOrder->order, $request->user());

        return $this->success(['order' => ShopPresenter::order($order)]);
    }

    public function storePayoutMethod(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:bank,esewa,khalti,fonepay'],
            'account_name' => ['required', 'string', 'max:128'],
            'account_number' => ['required', 'string', 'max:64'],
            'bank_name' => ['nullable', 'string', 'max:128'],
            'branch' => ['nullable', 'string', 'max:128'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        $this->vendors->approvedFor($request->user());
        if (! empty($data['is_default'])) {
            AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->update(['is_default' => false]);
        }
        $method = AstrologerPayoutMethod::create(array_merge($data, ['user_id' => $request->user()->id, 'is_active' => true]));

        return $this->success(['payout_method' => ['id' => $method->id, 'type' => $method->type, 'masked_account' => $method->maskedAccount()]], null, 201);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'payout_method_id' => ['nullable', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        $this->vendors->approvedFor($request->user());
        try {
            $withdrawal = $this->withdrawals->request($request->user(), $data['amount_paisa'], $data['payout_method_id'] ?? null, $data['idempotency_key']);
        } catch (\InvalidArgumentException $e) {
            throw new ShopException('shop_withdrawal_invalid', $e->getMessage());
        }

        return $this->success(['withdrawal' => ['uuid' => $withdrawal->uuid, 'amount_paisa' => $withdrawal->amount_paisa, 'status' => $withdrawal->status]], null, 201);
    }

    private function ownOrder(Request $request, string $uuid): ShopOrder
    {
        return ShopOrder::query()->with(['items.vendor', 'subOrders.vendor', 'subOrders.items', 'events', 'returns', 'invoice'])
            ->where('uuid', $uuid)->where('customer_id', $request->user()->id)
            ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
    }

    private function assertSkus(array $variants, ?int $ignoreProductId = null): void
    {
        $conflicts = ShopValidation::skuConflicts($variants, $ignoreProductId);
        if ($conflicts !== []) {
            throw new ShopException('shop_sku_taken', __('app.shop.errors.sku_taken').' '.implode(', ', $conflicts));
        }
    }
}
