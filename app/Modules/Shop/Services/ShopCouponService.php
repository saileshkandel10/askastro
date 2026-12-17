<?php

namespace App\Modules\Shop\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Support\Money;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\Coupon;
use App\Modules\Shop\Models\CouponRedemption;
use App\Modules\Shop\Models\ShopOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Minimal coupons (Phase 10 extends): fixed/percent, minimum spend,
 * expiry window, global + per-user usage limits. All calculation is
 * server-side; redemption is recorded at checkout under row lock and
 * released when an unpaid/confirmed order is cancelled.
 */
class ShopCouponService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Validate a code against a subtotal. Returns [coupon, discount].
     *
     * @return array{coupon: Coupon, discount_paisa: int}
     */
    public function quote(string $code, int $subtotalPaisa, ?User $user = null, bool $lock = false): array
    {
        $query = Coupon::query()->where('code', Str::upper(trim($code)));
        if ($lock) {
            $query->lockForUpdate();
        }
        $coupon = $query->first();
        if (! $coupon || ! $coupon->is_active) {
            throw new ShopException('shop_coupon_invalid', __('app.shop.errors.coupon_invalid'));
        }
        $now = now();
        if (($coupon->starts_at && $coupon->starts_at->gt($now)) || ($coupon->expires_at && $coupon->expires_at->lt($now))) {
            throw new ShopException('shop_coupon_expired', __('app.shop.errors.coupon_expired'));
        }
        if ($subtotalPaisa < $coupon->min_spend_paisa) {
            throw new ShopException('shop_coupon_min_spend', __('app.shop.errors.coupon_min_spend'));
        }
        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw new ShopException('shop_coupon_exhausted', __('app.shop.errors.coupon_exhausted'));
        }
        if ($user && $coupon->per_user_limit !== null) {
            $used = CouponRedemption::query()->where('coupon_id', $coupon->id)
                ->where('user_id', $user->id)->where('status', 'applied')->count();
            if ($used >= $coupon->per_user_limit) {
                throw new ShopException('shop_coupon_exhausted', __('app.shop.errors.coupon_exhausted'));
            }
        }

        $discount = $coupon->type === 'percent'
            ? Money::percentBps($subtotalPaisa, (int) $coupon->percent_bps)
            : (int) $coupon->value_paisa;
        if ($coupon->max_discount_paisa !== null) {
            $discount = min($discount, $coupon->max_discount_paisa);
        }
        $discount = max(0, min($discount, $subtotalPaisa));

        return ['coupon' => $coupon, 'discount_paisa' => $discount];
    }

    /** Record redemption inside the checkout transaction (coupon locked by quote()). */
    public function redeem(Coupon $coupon, User $user, ShopOrder $order, int $discountPaisa): CouponRedemption
    {
        $coupon->increment('used_count');

        return CouponRedemption::create([
            'coupon_id' => $coupon->id, 'user_id' => $user->id, 'shop_order_id' => $order->id,
            'discount_paisa' => $discountPaisa, 'status' => 'applied',
        ]);
    }

    /** Release on order cancellation/expiry so limits are restored. Idempotent. */
    public function releaseForOrder(ShopOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $redemptions = CouponRedemption::query()->where('shop_order_id', $order->id)
                ->where('status', 'applied')->lockForUpdate()->get();
            foreach ($redemptions as $redemption) {
                $redemption->update(['status' => 'released']);
                Coupon::query()->whereKey($redemption->coupon_id)
                    ->where('used_count', '>', 0)->decrement('used_count');
            }
        });
    }

    // ---- Admin CRUD ---------------------------------------------------------

    public function saveCoupon(User $admin, array $data, ?Coupon $coupon = null): Coupon
    {
        $attributes = [
            'code' => Str::upper(trim($data['code'])),
            'type' => $data['type'],
            'value_paisa' => $data['type'] === 'fixed' ? (int) ($data['value_paisa'] ?? 0) : null,
            'percent_bps' => $data['type'] === 'percent' ? (int) ($data['percent_bps'] ?? 0) : null,
            'min_spend_paisa' => (int) ($data['min_spend_paisa'] ?? 0),
            'max_discount_paisa' => isset($data['max_discount_paisa']) && $data['max_discount_paisa'] !== '' ? (int) $data['max_discount_paisa'] : null,
            'starts_at' => $data['starts_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'usage_limit' => isset($data['usage_limit']) && $data['usage_limit'] !== '' ? (int) $data['usage_limit'] : null,
            'per_user_limit' => isset($data['per_user_limit']) && $data['per_user_limit'] !== '' ? (int) $data['per_user_limit'] : null,
            'is_active' => $data['is_active'] ?? true,
            'description' => $data['description'] ?? null,
        ];
        if ($coupon === null) {
            $coupon = Coupon::create($attributes);
        } else {
            $coupon->update($attributes);
        }
        $this->audit->log('shop.coupon_saved', $coupon, actor: $admin);

        return $coupon->fresh();
    }

    public function deleteCoupon(User $admin, Coupon $coupon): void
    {
        if ($coupon->redemptions()->where('status', 'applied')->exists()) {
            $coupon->update(['is_active' => false]);
            $this->audit->log('shop.coupon_deactivated', $coupon, actor: $admin);

            return;
        }
        $this->audit->log('shop.coupon_deleted', $coupon, actor: $admin);
        $coupon->delete();
    }
}
