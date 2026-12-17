<?php
namespace App\Modules\Marketing\Services;

use App\Models\User;
use App\Modules\Ai\Models\AiMessage;
use App\Modules\Ai\Services\AiSubscriptionService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Marketing\Exceptions\MarketingException;
use App\Modules\Marketing\Models\Membership;
use App\Modules\Marketing\Models\MembershipPlan;
use App\Modules\Notifications\Services\NotificationDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Memberships Free/Premium/VIP. Purchase/renew via wallet ledger
 * (debitForService, revenue 4020, promo-first, idempotent reference),
 * stacks after current end. Cancel keeps benefits until ends_at
 * (no auto-renew charge exists — auto_renew is a stored preference only,
 * renewal is an explicit purchase). Expiry job flips status + notifies.
 * Benefits snapshot JSON: ai_daily_allowance, ai_total_allowance,
 * consultation_discount_percent, course_discount_percent,
 * shop_discount_percent, free_reports_per_month.
 * AI bridge: membership allowance is consumed in AiChatService after the
 * free daily allowance and alongside Phase 6 AI subscriptions.
 */
class MembershipService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly CouponEngine $coupons,
        private readonly AuditLogger $audit,
    ) {}

    public function activeMembership(User $user): ?Membership
    {
        return Membership::query()->where('user_id', $user->id)
            ->whereIn('status', ['active', 'cancelled'])
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->orderByDesc('ends_at')->with('plan')->first();
    }

    public function purchase(User $user, MembershipPlan $plan, string $idempotencyKey, ?string $couponCode = null): Membership
    {
        if (! $plan->is_active) throw new MarketingException('membership_plan_unavailable', __('app.phase10.membership.unavailable'));
        if ($existing = Membership::query()->where('payment_reference', $idempotencyKey)->first()) {
            abort_unless($existing->user_id === $user->id, 403);
            return $existing->load('plan');
        }
        $membership = DB::transaction(function () use ($user, $plan, $idempotencyKey, $couponCode) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($existing = Membership::query()->where('payment_reference', $idempotencyKey)->lockForUpdate()->first()) {
                abort_unless($existing->user_id === $user->id, 403);
                return $existing->load('plan');
            }
            $gross = (int) $plan->price_paisa;
            $discount = 0; $coupon = null;
            if ($couponCode && $gross > 0) {
                $quote = $this->coupons->quote($couponCode, 'membership', $gross, $user, $plan->currency, lock: true);
                $coupon = $quote['coupon']; $discount = $quote['discount_paisa'];
            }
            $payable = max(0, $gross - $discount);
            $journalId = null;
            if ($payable > 0) {
                $entry = $this->wallets->debitForService($user, $payable, 'membership:'.$idempotencyKey,
                    'Membership '.$plan->slug, MembershipPlan::class, $plan->id, '4020');
                $journalId = $entry->id;
            }
            $current = Membership::query()->where('user_id', $user->id)->whereIn('status', ['active', 'cancelled'])
                ->where('ends_at', '>', now())->orderByDesc('ends_at')->first();
            $starts = $current ? CarbonImmutable::parse($current->ends_at) : CarbonImmutable::now();
            $membership = Membership::create([
                'user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active',
                'starts_at' => $starts, 'ends_at' => $starts->addDays(max(1, (int) $plan->duration_days)),
                'price_snapshot_paisa' => $payable, 'discount_paisa' => $discount,
                'coupon_code' => $coupon?->code, 'benefits_snapshot' => $plan->benefits ?? [],
                'payment_reference' => $idempotencyKey, 'journal_entry_id' => $journalId,
            ]);
            if ($coupon && $discount > 0) {
                $this->coupons->redeem($coupon, $user, 'membership', Membership::class, $membership->id, $discount, $gross);
            }
            $this->audit->log('marketing.membership_purchased', $membership, actor: $user);
            return $membership->load('plan');
        });
        // Referral qualifying hook (first paid transaction).
        if ($membership->price_snapshot_paisa > 0) {
            app(ReferralService::class)->qualify($user, 'first_paid', (int) $membership->price_snapshot_paisa, 'membership:'.$membership->id);
        }
        return $membership;
    }

    public function cancel(User $user, Membership $membership): Membership
    {
        abort_unless($membership->user_id === $user->id, 403);
        if ($membership->status === 'active') {
            $membership->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false]);
            $this->audit->log('marketing.membership_cancelled', $membership, actor: $user);
        }
        return $membership->fresh('plan');
    }

    /** Flip ended memberships to expired + notify once. Returns count. */
    public function expireDue(): int
    {
        $count = 0;
        Membership::query()->whereIn('status', ['active', 'cancelled'])->where('ends_at', '<=', now())
            ->with('user', 'plan')->chunkById(100, function ($rows) use (&$count) {
                foreach ($rows as $m) {
                    $m->update(['status' => 'expired']);
                    $count++;
                    if ($m->user && ! $m->expiry_notified_at) {
                        app(NotificationDeliveryService::class)->send($m->user, 'membership_expired', 'membership', [
                            'plan' => $m->plan?->localized('name') ?? $m->plan?->slug,
                        ], '/membership');
                        $m->update(['expiry_notified_at' => now()]);
                    }
                }
            });
        return $count;
    }

    /** Remaining AI allowance from membership, null when none/exhausted. */
    public function aiAllowance(User $user): ?array
    {
        $m = $this->activeMembership($user);
        if (! $m) return null;
        $daily = $m->benefit('ai_daily_allowance');
        $total = $m->benefit('ai_total_allowance');
        if ($daily === null && $total === null) return null;
        $dailyRemaining = null;
        if ($daily !== null) {
            [$start, $end] = AiSubscriptionService::kathmanduDayBounds();
            $used = AiMessage::query()->where('membership_id', $m->id)->where('role', 'user')
                ->where('status', 'completed')->whereBetween('created_at', [$start, $end])->count();
            $dailyRemaining = max(0, (int) $daily - $used);
        }
        $totalRemaining = null;
        if ($total !== null) {
            $used = AiMessage::query()->where('membership_id', $m->id)->where('role', 'user')->where('status', 'completed')->count();
            $totalRemaining = max(0, (int) $total - $used);
        }
        if ($dailyRemaining === 0 || $totalRemaining === 0) return null;
        return ['membership_id' => $m->id, 'daily_remaining' => $dailyRemaining, 'total_remaining' => $totalRemaining];
    }

    /** Percent discount benefit for a scope (courses|shop|consultation), 0 when none. */
    public function discountPercent(User $user, string $scope): int
    {
        $m = $this->activeMembership($user);
        if (! $m) return 0;
        return max(0, min(100, (int) $m->benefit($scope.'_discount_percent', 0)));
    }

    public static function presentPlan(MembershipPlan $p): array
    {
        return [
            'id' => $p->id, 'slug' => $p->slug, 'tier' => $p->tier,
            'name' => $p->localized('name'), 'name_en' => $p->name_en, 'name_ne' => $p->name_ne, 'name_hi' => $p->name_hi,
            'description' => $p->localized('description'),
            'description_en' => $p->description_en, 'description_ne' => $p->description_ne, 'description_hi' => $p->description_hi,
            'price_paisa' => (int) $p->price_paisa, 'currency' => $p->currency,
            'duration_days' => (int) $p->duration_days, 'benefits' => $p->benefits ?? [],
            'is_active' => (bool) $p->is_active, 'sort_order' => $p->sort_order,
        ];
    }

    public static function present(Membership $m): array
    {
        return [
            'id' => $m->id, 'uuid' => $m->uuid, 'plan' => $m->plan ? self::presentPlan($m->plan) : null,
            'status' => $m->isCurrentlyActive() ? $m->status : ($m->status === 'active' || $m->status === 'cancelled' ? 'expired' : $m->status),
            'starts_at' => $m->starts_at?->toIso8601String(), 'ends_at' => $m->ends_at?->toIso8601String(),
            'cancelled_at' => $m->cancelled_at?->toIso8601String(), 'auto_renew' => (bool) $m->auto_renew,
            'price_snapshot_paisa' => (int) $m->price_snapshot_paisa, 'discount_paisa' => (int) $m->discount_paisa,
            'coupon_code' => $m->coupon_code, 'benefits' => $m->benefits_snapshot ?? [],
            'user_id' => $m->user_id, 'user_name' => $m->user?->name,
        ];
    }
}
