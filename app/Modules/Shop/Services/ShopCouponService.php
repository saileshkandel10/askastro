<?php

namespace App\Modules\Shop\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Marketing\Exceptions\MarketingException;
use App\Modules\Marketing\Services\CouponEngine;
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
    public function __construct(private readonly AuditLogger $audit, private readonly ?CouponEngine $engine = null) {}
    private function engine(): CouponEngine { return $this->engine ?? app(CouponEngine::class); }

    /**
     * Validate a code against a subtotal. Returns [coupon, discount].
     *
     * @return array{coupon: Coupon, discount_paisa: int}
     */
    public function quote(string $code, int $subtotalPaisa, ?User $user = null, bool $lock = false): array
    {
        try {
            return $this->engine()->quote($code, 'shop', $subtotalPaisa, $user, null, $lock);
        } catch (MarketingException $e) {
            // Preserve Phase 8 shop error codes/messages.
            $map = ['coupon_invalid'=>'shop_coupon_invalid','coupon_expired'=>'shop_coupon_expired','coupon_min_spend'=>'shop_coupon_min_spend','coupon_exhausted'=>'shop_coupon_exhausted'];
            $code2 = $map[$e->errorCode] ?? 'shop_'.$e->errorCode;
            $key = str_replace('shop_coupon_', 'coupon_', $code2);
            $msg = __('app.shop.errors.'.$key);
            throw new ShopException($code2, str_starts_with($msg, 'app.') ? $e->getMessage() : $msg);
        }
    }

    /** Record redemption inside the checkout transaction (coupon locked by quote()). */
    public function redeem(Coupon $coupon, User $user, ShopOrder $order, int $discountPaisa): CouponRedemption
    {
        $coupon->increment('used_count');

        return CouponRedemption::create([
            'coupon_id' => $coupon->id, 'user_id' => $user->id, 'shop_order_id' => $order->id,
            'discount_paisa' => $discountPaisa, 'status' => 'applied', 'scope' => 'shop', 'reference_type' => ShopOrder::class, 'reference_id' => $order->id, 'gross_paisa' => (int) $order->subtotal_paisa, 'coupon_code' => $coupon->code,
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
        return $this->engine()->saveCoupon($admin, $data, $coupon);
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
