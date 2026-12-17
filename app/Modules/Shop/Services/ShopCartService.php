<?php

namespace App\Modules\Shop\Services;

use App\Models\User;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\ShopCart;
use App\Modules\Shop\Models\ShopProduct;
use App\Modules\Shop\Models\ShopProductVariant;
use App\Modules\Shop\Models\ShopWishlist;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Server-side cart. Guests get a cart keyed by a random token (cookie /
 * X-Cart-Token header); on login the guest cart merges into the user's
 * cart. Prices in the quote always come from the current variant rows —
 * the client never supplies amounts. Checkout re-validates everything
 * under row locks.
 */
class ShopCartService
{
    public function __construct(
        private readonly ShopCouponService $coupons,
        private readonly ShopPricingService $pricing,
    ) {}

    /**
     * Resolve (creating if needed) the cart for a user or guest token.
     * When both are present the guest cart is merged into the user cart.
     *
     * @return array{cart: ShopCart, guest_token: ?string}
     */
    public function forActor(?User $user, ?string $guestToken): array
    {
        if ($user) {
            $cart = ShopCart::query()->firstOrCreate(['user_id' => $user->id], ['expires_at' => now()->addDays(30)]);
            if ($guestToken) {
                $guest = ShopCart::query()->where('guest_token', $guestToken)->first();
                if ($guest && $guest->id !== $cart->id) {
                    $this->merge($guest, $cart);
                }
            }

            return ['cart' => $cart->fresh('items.variant.product.vendor'), 'guest_token' => null];
        }

        if (! $guestToken) {
            $guestToken = Str::random(48);
        }
        $cart = ShopCart::query()->firstOrCreate(['guest_token' => $guestToken], ['expires_at' => now()->addDays(30)]);

        return ['cart' => $cart->fresh('items.variant.product.vendor'), 'guest_token' => $guestToken];
    }

    public function merge(ShopCart $from, ShopCart $into): ShopCart
    {
        DB::transaction(function () use ($from, $into) {
            foreach ($from->items()->with('variant')->get() as $item) {
                if (! $item->variant) {
                    continue;
                }
                $existing = $into->items()->where('variant_id', $item->variant_id)->lockForUpdate()->first();
                $quantity = min(99, ($existing?->quantity ?? 0) + $item->quantity);
                if ($existing) {
                    $existing->update(['quantity' => $quantity]);
                } else {
                    $into->items()->create(['variant_id' => $item->variant_id, 'quantity' => $quantity]);
                }
            }
            if (! $into->coupon_code && $from->coupon_code) {
                $into->update(['coupon_code' => $from->coupon_code]);
            }
            $from->delete();
        });

        return $into->fresh('items.variant.product.vendor');
    }

    public function addItem(ShopCart $cart, int $variantId, int $quantity): ShopCart
    {
        $variant = $this->purchasableVariant($variantId);
        $existing = $cart->items()->where('variant_id', $variant->id)->first();
        $quantity = min(99, ($existing?->quantity ?? 0) + max(1, $quantity));
        if ($quantity > $variant->availableQuantity()) {
            throw new ShopException('shop_out_of_stock', __('app.shop.errors.out_of_stock'));
        }
        if ($existing) {
            $existing->update(['quantity' => $quantity]);
        } else {
            $cart->items()->create(['variant_id' => $variant->id, 'quantity' => $quantity]);
        }

        return $cart->fresh('items.variant.product.vendor');
    }

    public function updateItem(ShopCart $cart, int $variantId, int $quantity): ShopCart
    {
        if ($quantity <= 0) {
            return $this->removeItem($cart, $variantId);
        }
        $variant = $this->purchasableVariant($variantId);
        if ($quantity > $variant->availableQuantity()) {
            throw new ShopException('shop_out_of_stock', __('app.shop.errors.out_of_stock'));
        }
        $cart->items()->updateOrCreate(['variant_id' => $variant->id], ['quantity' => min(99, $quantity)]);

        return $cart->fresh('items.variant.product.vendor');
    }

    public function removeItem(ShopCart $cart, int $variantId): ShopCart
    {
        $cart->items()->where('variant_id', $variantId)->delete();

        return $cart->fresh('items.variant.product.vendor');
    }

    public function setCoupon(ShopCart $cart, ?string $code): ShopCart
    {
        $cart->update(['coupon_code' => $code ? Str::upper(trim($code)) : null]);

        return $cart->fresh('items.variant.product.vendor');
    }

    public function clear(ShopCart $cart): void
    {
        $cart->items()->delete();
        $cart->update(['coupon_code' => null]);
    }

    /**
     * Quote with current server prices. Unavailable lines are flagged
     * (not silently dropped) so the customer can fix the cart.
     *
     * @return array{lines: array, subtotal_paisa:int, discount_paisa:int, coupon_code:?string, coupon_error:?string, shipping_paisa:?int, total_paisa:int}
     */
    public function quote(ShopCart $cart, ?User $user = null, ?string $province = null): array
    {
        $lines = [];
        $subtotal = 0;
        foreach ($cart->items as $item) {
            $variant = $item->variant;
            $product = $variant?->product;
            $available = $variant && $variant->is_active && $product
                && $product->status === 'published' && $product->vendor?->status === 'approved';
            $lineTotal = $available ? $variant->price_paisa * $item->quantity : 0;
            $subtotal += $lineTotal;
            $lines[] = [
                'variant_id' => $item->variant_id,
                'product_id' => $product?->id,
                'product_slug' => $product?->slug,
                'product_name' => $product?->localizedName(),
                'variant_name' => $variant?->localizedName(),
                'sku' => $variant?->sku,
                'vendor_name' => $product?->vendor?->shop_name,
                'unit_price_paisa' => $variant?->price_paisa ?? 0,
                'quantity' => $item->quantity,
                'available_quantity' => $variant?->availableQuantity() ?? 0,
                'line_total_paisa' => $lineTotal,
                'is_available' => (bool) $available,
            ];
        }

        $discount = 0;
        $couponError = null;
        if ($cart->coupon_code && $subtotal > 0) {
            try {
                $discount = $this->coupons->quote($cart->coupon_code, $subtotal, $user)['discount_paisa'];
            } catch (ShopException $e) {
                $couponError = $e->errorCode;
            }
        }

        $shipping = $province ? $this->pricing->shippingFor($province, $subtotal - $discount) : null;

        return [
            'lines' => $lines,
            'subtotal_paisa' => $subtotal,
            'discount_paisa' => $discount,
            'coupon_code' => $cart->coupon_code,
            'coupon_error' => $couponError,
            'shipping_paisa' => $shipping,
            'total_paisa' => $subtotal - $discount + ($shipping ?? 0),
        ];
    }

    // ---- Wishlist -------------------------------------------------------------

    public function toggleWishlist(User $user, ShopProduct $product): bool
    {
        $existing = ShopWishlist::query()->where('user_id', $user->id)->where('product_id', $product->id)->first();
        if ($existing) {
            $existing->delete();

            return false;
        }
        ShopWishlist::create(['user_id' => $user->id, 'product_id' => $product->id]);

        return true;
    }

    private function purchasableVariant(int $variantId): ShopProductVariant
    {
        $variant = ShopProductVariant::query()->with('product.vendor')->whereKey($variantId)->first();
        if (! $variant || ! $variant->is_active || ! $variant->product
            || $variant->product->status !== 'published'
            || $variant->product->vendor?->status !== 'approved') {
            throw new ShopException('shop_product_not_found', __('app.shop.errors.product_not_found'), 404);
        }

        return $variant;
    }
}
