<?php
namespace App\Modules\Marketing\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Support\Money;
use App\Modules\Marketing\Exceptions\MarketingException;
use App\Modules\Shop\Models\Coupon;
use App\Modules\Shop\Models\CouponRedemption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 10 full coupon engine extending the Phase 8 shop coupons.
 * Scopes: shop|puja|courses|consultation|ai|membership|all.
 * Single-coupon rule: stacking is never applied (stackable flag is stored
 * for reporting/future policy; checkout paths accept one code only).
 * Discount funding: the discount reduces the amount captured through the
 * existing ledger paths (vendor/instructor/provider net is computed on
 * the discounted total in shop/courses/puja, consistent with Phase 8);
 * no separate journal is posted for the discount itself — redemption
 * records are the audit trail. Server-side calculation only.
 */
class CouponEngine
{
    public const SCOPES = ['shop', 'puja', 'courses', 'consultation', 'ai', 'membership'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{coupon: Coupon, discount_paisa: int} */
    public function quote(string $code, string $scope, int $grossPaisa, ?User $user = null, ?string $currency = null, bool $lock = false): array
    {
        $query = Coupon::query()->whereRaw('UPPER(code) = ?', [Str::upper(trim($code))]);
        if ($lock) $query->lockForUpdate();
        $coupon = $query->first();
        $fail = fn (string $c, string $k) => throw new MarketingException($c, __('app.phase10.coupon.'.$k));
        if (! $coupon || ! $coupon->is_active) $fail('coupon_invalid', 'invalid');
        $scopes = $coupon->scopes ?: ['shop']; // legacy Phase 8 coupons = shop only
        if (! in_array('all', $scopes, true) && ! in_array($scope, $scopes, true)) $fail('coupon_scope', 'scope');
        $now = now();
        if (($coupon->starts_at && $coupon->starts_at->gt($now)) || ($coupon->expires_at && $coupon->expires_at->lt($now))) $fail('coupon_expired', 'expired');
        if ($grossPaisa < (int) $coupon->min_spend_paisa) $fail('coupon_min_spend', 'min_spend');
        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) $fail('coupon_exhausted', 'exhausted');
        if ($currency && $coupon->currency && Str::upper($currency) !== Str::upper($coupon->currency)) $fail('coupon_currency', 'currency');
        if ($user) {
            if ($coupon->per_user_limit !== null) {
                $used = CouponRedemption::query()->where('coupon_id', $coupon->id)->where('user_id', $user->id)->where('status', 'applied')->count();
                if ($used >= $coupon->per_user_limit) $fail('coupon_exhausted', 'exhausted');
            }
            if (! empty($coupon->eligible_user_ids) && ! in_array($user->id, array_map('intval', $coupon->eligible_user_ids), true)) $fail('coupon_not_eligible', 'not_eligible');
            if ($coupon->country_code) {
                $code2 = $user->profile?->country?->code ?? $user->profile?->country?->iso2 ?? null;
                if ($code2 && Str::upper($code2) !== Str::upper($coupon->country_code)) $fail('coupon_country', 'country');
                if (! $code2) $fail('coupon_country', 'country');
            }
            if ($coupon->first_time_only && $this->hasPriorPaidActivity($user)) $fail('coupon_first_time', 'first_time');
        } elseif ($coupon->first_time_only || ! empty($coupon->eligible_user_ids)) {
            $fail('coupon_not_eligible', 'not_eligible');
        }
        $discount = $coupon->type === 'percent'
            ? Money::percentBps($grossPaisa, (int) $coupon->percent_bps)
            : (int) $coupon->value_paisa;
        if ($coupon->max_discount_paisa !== null) $discount = min($discount, (int) $coupon->max_discount_paisa);
        return ['coupon' => $coupon, 'discount_paisa' => max(0, min($discount, $grossPaisa))];
    }

    public function hasPriorPaidActivity(User $user): bool
    {
        if (CouponRedemption::query()->where('user_id', $user->id)->where('status', 'applied')->exists()) return true;
        $checks = [
            ['shop_orders', 'customer_id', fn ($q) => $q->where('payment_status', '!=', 'unpaid')],
            ['course_enrollments', 'user_id', fn ($q) => $q->where('price_paisa', '>', 0)->whereIn('status', ['active', 'completed'])],
            ['puja_bookings', 'customer_id', fn ($q) => $q->whereNotNull('paid_at')],
            ['memberships', 'user_id', fn ($q) => $q->where('price_snapshot_paisa', '>', 0)],
        ];
        foreach ($checks as [$table, $col, $filter]) {
            if (! Schema::hasTable($table)) continue;
            $q = DB::table($table)->where($col, $user->id);
            $filter($q);
            if ($q->exists()) return true;
        }
        return false;
    }

    /** Record redemption; call inside the checkout transaction after quote(lock:true). Idempotent per reference. */
    public function redeem(Coupon $coupon, User $user, string $scope, ?string $refType, ?int $refId, int $discountPaisa, int $grossPaisa): CouponRedemption
    {
        if ($refType && $refId) {
            $existing = CouponRedemption::query()->where('coupon_id', $coupon->id)->where('reference_type', $refType)->where('reference_id', $refId)->where('status', 'applied')->first();
            if ($existing) return $existing;
        }
        $coupon->increment('used_count');
        return CouponRedemption::create([
            'coupon_id' => $coupon->id, 'user_id' => $user->id,
            'shop_order_id' => $refType === \App\Modules\Shop\Models\ShopOrder::class ? $refId : null,
            'scope' => $scope, 'reference_type' => $refType, 'reference_id' => $refId,
            'gross_paisa' => $grossPaisa, 'discount_paisa' => $discountPaisa,
            'coupon_code' => $coupon->code, 'status' => 'applied',
        ]);
    }

    public function releaseForReference(string $refType, int $refId): void
    {
        DB::transaction(function () use ($refType, $refId) {
            $rows = CouponRedemption::query()->where('reference_type', $refType)->where('reference_id', $refId)->where('status', 'applied')->lockForUpdate()->get();
            foreach ($rows as $r) {
                $r->update(['status' => 'released']);
                Coupon::query()->whereKey($r->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
            }
        });
    }

    public function saveCoupon(User $admin, array $data, ?Coupon $coupon = null): Coupon
    {
        $scopes = array_values(array_intersect((array) ($data['scopes'] ?? ['shop']), [...self::SCOPES, 'all']));
        $attrs = [
            'code' => Str::upper(trim($data['code'])), 'type' => $data['type'],
            'value_paisa' => $data['type'] === 'fixed' ? (int) ($data['value_paisa'] ?? 0) : null,
            'percent_bps' => $data['type'] === 'percent' ? (int) ($data['percent_bps'] ?? 0) : null,
            'min_spend_paisa' => (int) ($data['min_spend_paisa'] ?? 0),
            'max_discount_paisa' => isset($data['max_discount_paisa']) && $data['max_discount_paisa'] !== '' ? (int) $data['max_discount_paisa'] : null,
            'starts_at' => $data['starts_at'] ?? null, 'expires_at' => $data['expires_at'] ?? null,
            'usage_limit' => isset($data['usage_limit']) && $data['usage_limit'] !== '' ? (int) $data['usage_limit'] : null,
            'per_user_limit' => isset($data['per_user_limit']) && $data['per_user_limit'] !== '' ? (int) $data['per_user_limit'] : null,
            'is_active' => $data['is_active'] ?? true, 'description' => $data['description'] ?? null,
            'scopes' => $scopes ?: ['shop'], 'first_time_only' => (bool) ($data['first_time_only'] ?? false),
            'country_code' => isset($data['country_code']) && $data['country_code'] !== '' ? Str::upper($data['country_code']) : null,
            'currency' => isset($data['currency']) && $data['currency'] !== '' ? Str::upper($data['currency']) : null,
            'eligible_user_ids' => ! empty($data['eligible_user_ids']) ? array_map('intval', (array) $data['eligible_user_ids']) : null,
            'campaign' => $data['campaign'] ?? null, 'stackable' => false,
        ];
        $coupon = $coupon ? tap($coupon)->update($attrs) : Coupon::create($attrs);
        $this->audit->log('marketing.coupon_saved', $coupon, actor: $admin);
        return $coupon->fresh();
    }

    public static function present(Coupon $c): array
    {
        return [
            'id' => $c->id, 'code' => $c->code, 'type' => $c->type, 'value_paisa' => $c->value_paisa,
            'percent_bps' => $c->percent_bps, 'min_spend_paisa' => $c->min_spend_paisa,
            'max_discount_paisa' => $c->max_discount_paisa, 'starts_at' => $c->starts_at?->toIso8601String(),
            'expires_at' => $c->expires_at?->toIso8601String(), 'usage_limit' => $c->usage_limit,
            'per_user_limit' => $c->per_user_limit, 'used_count' => $c->used_count, 'is_active' => (bool) $c->is_active,
            'description' => $c->description, 'scopes' => $c->scopes ?: ['shop'],
            'first_time_only' => (bool) $c->first_time_only, 'country_code' => $c->country_code,
            'currency' => $c->currency, 'eligible_user_ids' => $c->eligible_user_ids, 'campaign' => $c->campaign,
            'redemptions_count' => $c->redemptions_count ?? null,
            'discount_total_paisa' => isset($c->discount_total) ? (int) $c->discount_total : null,
        ];
    }
}
