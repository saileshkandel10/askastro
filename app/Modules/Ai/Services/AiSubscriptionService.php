<?php

namespace App\Modules\Ai\Services;

use App\Models\User;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Models\AiMessage;
use App\Modules\Ai\Models\AiSubscription;
use App\Modules\Ai\Models\AiSubscriptionPlan;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Services\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * AI subscription plans + purchase. Purchase debits the wallet through the
 * Phase 3 ledger (WalletService::debitForService, promo-first, revenue
 * account 4020) with the client-supplied idempotency reference; a repeat
 * purchase with the same reference returns the original subscription and
 * never debits twice. Buying while a subscription is active stacks the
 * new period after the current end date.
 */
class AiSubscriptionService
{
    public function __construct(
        private readonly AiSettings $settings,
        private readonly WalletService $wallets,
    ) {}

    /** @return list<array<string, mixed>> */
    public function activePlans(): array
    {
        if (! $this->settings->subscriptionEnabled()) {
            return [];
        }

        return AiSubscriptionPlan::query()
            ->where('active', true)->orderBy('sort')->orderBy('price_paisa')
            ->get()->map(fn (AiSubscriptionPlan $p) => $p->toPublicArray())->all();
    }

    public function activeSubscription(User $user): ?AiSubscription
    {
        return AiSubscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->orderByDesc('ends_at')
            ->with('plan')
            ->first();
    }

    /**
     * Remaining allowance for an active subscription, or null when the
     * plan's allowance is exhausted. daily/total null = unlimited.
     *
     * @return array{daily_remaining: ?int, total_remaining: ?int}|null
     */
    public function remainingAllowance(AiSubscription $subscription): ?array
    {
        $plan = $subscription->plan;
        if (! $plan) {
            return null;
        }

        $dailyRemaining = null;
        if ($plan->daily_allowance !== null) {
            [$start, $end] = self::kathmanduDayBounds();
            $usedToday = AiMessage::query()
                ->where('subscription_id', $subscription->id)
                ->where('role', 'user')->where('status', 'completed')
                ->whereBetween('created_at', [$start, $end])
                ->count();
            $dailyRemaining = max(0, $plan->daily_allowance - $usedToday);
        }

        $totalRemaining = null;
        if ($plan->total_allowance !== null) {
            $usedTotal = AiMessage::query()
                ->where('subscription_id', $subscription->id)
                ->where('role', 'user')->where('status', 'completed')
                ->count();
            $totalRemaining = max(0, $plan->total_allowance - $usedTotal);
        }

        if ($dailyRemaining === 0 || $totalRemaining === 0) {
            return null;
        }

        return ['daily_remaining' => $dailyRemaining, 'total_remaining' => $totalRemaining];
    }

    /**
     * @throws AiNotConfiguredException subscriptions disabled
     * @throws InsufficientFundsException wallet cannot cover the price
     */
    public function purchase(User $user, AiSubscriptionPlan $plan, string $idempotencyKey): AiSubscription
    {
        if (! $this->settings->subscriptionEnabled()) {
            throw new AiNotConfiguredException('disabled');
        }
        if (! $plan->active) {
            throw new InvalidArgumentException('This plan is not available.');
        }
        if ($existing = AiSubscription::query()->where('payment_reference', $idempotencyKey)->first()) {
            abort_unless($existing->user_id === $user->id, 403);

            return $existing->load('plan');
        }

        return DB::transaction(function () use ($user, $plan, $idempotencyKey) {
            // Serialize purchases per user so stacking cannot race.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($existing = AiSubscription::query()->where('payment_reference', $idempotencyKey)->lockForUpdate()->first()) {
                abort_unless($existing->user_id === $user->id, 403);

                return $existing->load('plan');
            }

            $journalEntryId = null;
            if ($plan->price_paisa > 0) {
                $entry = $this->wallets->debitForService(
                    $user,
                    (int) $plan->price_paisa,
                    'ai:subscription:'.$idempotencyKey,
                    'AI Astro subscription '.$plan->slug,
                    AiSubscriptionPlan::class,
                    $plan->id,
                    '4020',
                );
                $journalEntryId = $entry->id;
            }

            $current = AiSubscription::query()
                ->where('user_id', $user->id)->where('status', 'active')
                ->where('ends_at', '>', now())->orderByDesc('ends_at')->first();
            $startsAt = $current ? CarbonImmutable::parse($current->ends_at) : CarbonImmutable::now();

            $subscription = AiSubscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addDays(max(1, (int) $plan->duration_days)),
                'status' => 'active',
                'price_snapshot_paisa' => (int) $plan->price_paisa,
                'currency' => $plan->currency,
                'payment_reference' => $idempotencyKey,
                'journal_entry_id' => $journalEntryId,
            ]);

            return $subscription->load('plan');
        });
    }

    /**
     * Bounds of today in Asia/Kathmandu, expressed in the application
     * timezone (timestamps are stored as app-timezone wall time; the app
     * timezone itself is platform-configured, default Asia/Kathmandu).
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function kathmanduDayBounds(): array
    {
        $start = CarbonImmutable::now('Asia/Kathmandu')->startOfDay();
        $appTz = date_default_timezone_get();

        return [$start->setTimezone($appTz), $start->addDay()->setTimezone($appTz)];
    }
}
