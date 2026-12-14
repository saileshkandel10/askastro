<?php

namespace App\Modules\Consultations\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Consultations\Events\LowBalanceWarning;
use App\Modules\Consultations\Models\ConsultationDispute;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Models\SessionBillingLog;
use App\Modules\Consultations\Models\SessionSummary;
use App\Modules\Consultations\Notifications\ConsultationNotification;
use App\Modules\Consultations\Support\ConsultationConfig;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Models\WalletHold;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Server-clock consultation billing. The client never reports duration.
 *
 * Billing rules (all settings-driven, money integer paisa):
 * - Elapsed = now - active_started_at, capped at max_session_minutes
 *   (free intro: capped at free_intro_minutes, rate 0, never charged).
 * - The first grace_seconds are free. Billable = max(0, elapsed - grace).
 * - Periodic tick() charges only COMPLETED billing_interval_seconds
 *   periods of billable time, so a mid-period end is never overcharged.
 * - Finalize (final tick) charges the last partial period pro-rated by
 *   seconds. Once billable > 0 the billed total is at least
 *   minimum_duration_seconds (the top-up lands in the final period).
 * - Period amount = round-half-up(rate_paisa_per_minute * seconds / 60),
 *   computed per period in integer arithmetic; a full 60s period at the
 *   default interval therefore costs exactly the per-minute rate.
 * - Each period is captured immediately from the wallet hold(s) via
 *   WalletService::capturePartialHold (earning + commission per period).
 *   Holds are extended from available+promo as needed. Unique
 *   (session, period_index) + capture idempotency keys make duplicate
 *   ticks no-ops.
 * - If funds cannot cover a due period, whatever is covered is captured
 *   as a partial-coverage period (seconds pro-rated to the amount paid)
 *   and the session auto-ends with reason insufficient_balance. The same
 *   auto-end happens when a tick leaves exactly zero remaining funds.
 * - Low balance: when held remainder + available + promo drops below
 *   low_balance_warning_minutes * rate, LowBalanceWarning is broadcast
 *   and the customer notified once per threshold crossing (the flag
 *   resets if funds recover above the threshold).
 */
class ConsultationBillingService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly ConsultationConfig $config,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** Half-up integer paisa for $seconds at a per-minute rate. */
    public static function amountForSeconds(int $ratePaisaPerMinute, int $seconds): int
    {
        if ($ratePaisaPerMinute <= 0 || $seconds <= 0) {
            return 0;
        }

        return intdiv($ratePaisaPerMinute * $seconds + 30, 60);
    }

    /**
     * Billable seconds at $at. Non-final ticks round down to completed
     * intervals; the final tick pro-rates and applies the minimum.
     */
    public function billableSeconds(ConsultationSession $session, CarbonInterface $at, bool $final = false): int
    {
        if ($session->active_started_at === null) {
            return 0;
        }
        $request = $session->request;
        $capSeconds = $request?->mode === 'free_intro'
            ? $this->config->freeIntroMinutes() * 60
            : $this->config->maxSessionMinutes() * 60;

        $elapsed = max(0, (int) $session->active_started_at->diffInSeconds($at, false));
        $elapsed = min($elapsed, $capSeconds);

        $billable = max(0, $elapsed - $this->config->graceSeconds());
        if ($billable === 0) {
            return 0;
        }
        if (! $final) {
            $interval = $this->config->billingIntervalSeconds();

            return intdiv($billable, $interval) * $interval;
        }

        return max($billable, $this->config->minimumDurationSeconds());
    }

    /** Held remainder for this session + customer available + promo. */
    public function remainingFundsPaisa(ConsultationSession $session): int
    {
        $wallet = $this->wallets->customerWallet($session->customer, $session->currency);

        return $this->heldRemainderPaisa($session) + $wallet->available_paisa + $wallet->promo_paisa;
    }

    public function heldRemainderPaisa(ConsultationSession $session): int
    {
        return (int) $this->sessionHolds($session)->where('status', 'held')->sum('total_paisa');
    }

    /**
     * Charge every due period up to $now. Safe to call repeatedly and
     * concurrently (session row lock + unique period index + idempotency).
     *
     * @return array{billed_seconds:int, gross_paisa:int, commission_paisa:int, net_paisa:int,
     *               periods_captured:int, insufficient:bool, low_balance:bool,
     *               remaining_funds_paisa:int, auto_end_reason:?string}
     */
    public function tick(ConsultationSession $session, ?CarbonInterface $now = null, bool $final = false): array
    {
        $now ??= now();
        $sideEffects = [];

        $result = DB::transaction(function () use ($session, $now, $final, &$sideEffects) {
            $locked = ConsultationSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['request', 'customer', 'astrologerProfile.user']);

            $totals = fn (bool $insufficient = false, bool $lowBalance = false, int $captured = 0, ?string $autoEnd = null) => [
                'billed_seconds' => (int) $locked->billed_seconds,
                'gross_paisa' => (int) $locked->gross_paisa,
                'commission_paisa' => (int) $locked->commission_paisa,
                'net_paisa' => (int) $locked->net_paisa,
                'periods_captured' => $captured,
                'insufficient' => $insufficient,
                'low_balance' => $lowBalance,
                'remaining_funds_paisa' => $locked->rate_paisa_per_minute > 0 ? $this->remainingFundsPaisa($locked) : 0,
                'auto_end_reason' => $autoEnd,
            ];

            if ($locked->active_started_at === null
                || (! $final && $locked->state !== ConsultationSession::ACTIVE)
                || ($final && ! in_array($locked->state, [ConsultationSession::ACTIVE, ConsultationSession::ENDING], true))) {
                return $totals();
            }

            $rate = (int) $locked->rate_paisa_per_minute;
            $targetSeconds = $this->billableSeconds($locked, $now, $final);
            $interval = $this->config->billingIntervalSeconds();
            $grace = $this->config->graceSeconds();
            $periodsCaptured = 0;
            $insufficient = false;

            if ($rate > 0 && $targetSeconds > 0) {
                $existing = $locked->billingLogs()->get()->keyBy('period_index');
                $periodCount = (int) ceil($targetSeconds / $interval);

                for ($index = 1; $index <= $periodCount; $index++) {
                    if ($existing->has($index)) {
                        continue;
                    }
                    $seconds = min($interval, $targetSeconds - ($index - 1) * $interval);
                    $amount = self::amountForSeconds($rate, $seconds);
                    $periodStart = $locked->active_started_at->copy()->addSeconds($grace + ($index - 1) * $interval);
                    $periodEnd = $periodStart->copy()->addSeconds($seconds);

                    $covered = $this->ensureCoverage($locked, $amount, $index);
                    if ($covered < $amount) {
                        // Capture whatever is covered as a partial period;
                        // seconds are pro-rated to the amount actually paid.
                        $insufficient = true;
                        if ($covered > 0) {
                            $paidSeconds = min($seconds, intdiv($covered * 60, $rate));
                            $this->capturePeriod($locked, $index, $periodStart, $periodStart->copy()->addSeconds($paidSeconds), $paidSeconds, $covered, [
                                'partial_coverage' => true,
                                'requested_amount_paisa' => $amount,
                                'requested_seconds' => $seconds,
                            ]);
                            $periodsCaptured++;
                        }
                        break;
                    }

                    $this->capturePeriod($locked, $index, $periodStart, $periodEnd, $seconds, $amount);
                    $periodsCaptured++;
                }
            }

            $this->refreshTotals($locked, $now);

            // Auto-end conditions (never during the final tick itself).
            $autoEnd = null;
            if (! $final && $locked->state === ConsultationSession::ACTIVE) {
                $elapsed = max(0, (int) $locked->active_started_at->diffInSeconds($now, false));
                if ($locked->request?->mode === 'free_intro' && $elapsed >= $this->config->freeIntroMinutes() * 60) {
                    $autoEnd = 'free_intro_completed';
                } elseif ($elapsed >= $this->config->maxSessionMinutes() * 60) {
                    $autoEnd = 'max_duration';
                } elseif ($insufficient) {
                    $autoEnd = 'insufficient_balance';
                } elseif ($rate > 0 && $targetSeconds > 0 && $this->remainingFundsPaisa($locked) === 0) {
                    $autoEnd = 'insufficient_balance';
                    $insufficient = true;
                }
            }

            // Low-balance threshold crossing (paid sessions only).
            $lowBalance = false;
            if ($rate > 0 && $locked->state === ConsultationSession::ACTIVE) {
                $threshold = $this->config->lowBalanceWarningMinutes() * $rate;
                $remaining = $this->remainingFundsPaisa($locked);
                if ($threshold > 0 && $remaining < $threshold && $locked->low_balance_warned_at === null) {
                    $locked->forceFill(['low_balance_warned_at' => $now])->save();
                    $lowBalance = true;
                    $snapshot = clone $locked;
                    $sideEffects[] = function () use ($snapshot, $remaining, $threshold) {
                        event(new LowBalanceWarning($snapshot, $remaining, $threshold));
                        $snapshot->customer?->notify(new ConsultationNotification('consultation_low_balance', $snapshot, $remaining));
                    };
                } elseif ($remaining >= $threshold && $locked->low_balance_warned_at !== null) {
                    $locked->forceFill(['low_balance_warned_at' => null])->save();
                }
            }

            $session->forceFill($locked->only([
                'billed_seconds', 'gross_paisa', 'commission_paisa', 'net_paisa', 'last_billed_at', 'low_balance_warned_at',
            ]));

            return $totals($insufficient, $lowBalance, $periodsCaptured, $autoEnd);
        });

        $this->runSideEffects($sideEffects);

        if ($result['auto_end_reason'] !== null) {
            // Lazy resolution avoids a constructor cycle with
            // ConsultationService (which depends on this service).
            app(ConsultationService::class)->end(null, $session->refresh(), $result['auto_end_reason']);
            $session->refresh();
            $result['billed_seconds'] = (int) $session->billed_seconds;
            $result['gross_paisa'] = (int) $session->gross_paisa;
            $result['commission_paisa'] = (int) $session->commission_paisa;
            $result['net_paisa'] = (int) $session->net_paisa;
        }

        return $result;
    }

    /**
     * Final billing for an ending session: final tick to ended_at (or
     * $endedAt), release every unused hold, write the summary (the receipt
     * record) and, when money was charged, a paid invoice linked from the
     * summary. Idempotent: a second call returns the existing summary.
     */
    public function finalize(ConsultationSession $session, ?CarbonInterface $endedAt = null): SessionSummary
    {
        return DB::transaction(function () use ($session, $endedAt) {
            $locked = ConsultationSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['request', 'customer', 'astrologerProfile']);
            $endedAt ??= $locked->ended_at ?? now();

            if (in_array($locked->state, [ConsultationSession::ACTIVE, ConsultationSession::ENDING], true)
                && $locked->active_started_at !== null) {
                $this->tick($locked, $endedAt, final: true);
                $locked->refresh();
            }

            $this->releaseAllHolds($locked);
            $this->refreshTotals($locked, $endedAt);

            $duration = $locked->active_started_at
                ? max(0, (int) $locked->active_started_at->diffInSeconds($endedAt, false))
                : 0;

            $summary = SessionSummary::query()->updateOrCreate(
                ['consultation_session_id' => $locked->id],
                [
                    'duration_seconds' => $duration,
                    'gross_paisa' => (int) $locked->gross_paisa,
                    'commission_paisa' => (int) $locked->commission_paisa,
                    'net_paisa' => (int) $locked->net_paisa,
                ],
            );

            if ($locked->gross_paisa > 0 && $summary->invoice_id === null) {
                $summary->forceFill(['invoice_id' => $this->issueInvoice($locked, $summary)->id])->save();
            }

            $session->forceFill($locked->only(['billed_seconds', 'gross_paisa', 'commission_paisa', 'net_paisa', 'last_billed_at']));

            return $summary->refresh();
        });
    }

    /** Release every still-held hold belonging to this session. */
    public function releaseAllHolds(ConsultationSession $session): void
    {
        $this->sessionHolds($session)->where('status', 'held')->orderBy('id')->get()
            ->each(fn (WalletHold $hold) => $this->wallets->releaseHold($hold, 'Consultation hold released'));
    }

    /**
     * Dispute refund through the ledger (see WalletService::refundConsultation).
     * Commission reversal is proportional to the refunded share of gross,
     * computed cumulatively across disputes to avoid rounding drift.
     * Session/summary totals keep the original charged amounts; the dispute
     * row is the refund record. A full refund marks billing logs refunded.
     *
     * @return array{journal:JournalEntry, astrologer_debited_paisa:int, commission_reversed_paisa:int, receivable_paisa:int}
     */
    public function refundForDispute(ConsultationSession $session, ConsultationDispute $dispute, int $refundPaisa, ?User $admin = null): array
    {
        if ($refundPaisa <= 0) {
            throw new InvalidArgumentException('Refund must be positive paisa.');
        }
        $gross = (int) $session->gross_paisa;
        $priorRefunded = (int) $session->disputes()
            ->where('status', 'resolved')->whereKeyNot($dispute->id)->sum('refund_paisa');
        if ($priorRefunded + $refundPaisa > $gross) {
            throw new InvalidArgumentException('Refund exceeds the amount charged for this consultation.');
        }

        $reversalFor = fn (int $refundedTotal): int => $gross > 0
            ? intdiv($refundedTotal * (int) $session->commission_paisa * 2 + $gross, 2 * $gross) // half-up
            : 0;
        $commissionReversal = $reversalFor($priorRefunded + $refundPaisa) - $reversalFor($priorRefunded);

        $result = $this->wallets->refundConsultation(
            $session->customer,
            $session->astrologerProfile->user,
            $refundPaisa,
            $commissionReversal,
            'consultation:'.$session->uuid.':dispute:'.$dispute->id.':refund',
            ConsultationSession::class,
            $session->id,
            $admin,
            $session->currency,
        );

        if ($priorRefunded + $refundPaisa === $gross && $gross > 0) {
            $session->billingLogs()->where('status', 'captured')->update(['status' => 'refunded']);
        }

        $this->audit->log('consultation.dispute_refunded', $session, null, [
            'dispute_id' => $dispute->id,
            'refund_paisa' => $refundPaisa,
            'commission_reversed_paisa' => $result['commission_reversed_paisa'],
            'astrologer_debited_paisa' => $result['astrologer_debited_paisa'],
            'receivable_paisa' => $result['receivable_paisa'],
            'journal_entry_id' => $result['journal']->id,
        ], $admin);

        return $result;
    }

    // ------------------------------------------------------------------

    private function sessionHolds(ConsultationSession $session)
    {
        $initialHoldId = $session->request?->wallet_hold_id;

        return WalletHold::query()->where(function ($q) use ($session, $initialHoldId) {
            $q->where(fn ($q) => $q->where('reference_type', ConsultationSession::class)->where('reference_id', $session->id))
                ->when($initialHoldId, fn ($q) => $q->orWhere('id', $initialHoldId));
        });
    }

    /**
     * Make sure held funds cover $amount, extending the hold from
     * available+promo when needed. Returns the amount actually covered
     * (held remainder, capped at $amount).
     */
    private function ensureCoverage(ConsultationSession $session, int $amount, int $periodIndex): int
    {
        // Keep session holds from expiring under the finance hold-expiry job.
        $this->sessionHolds($session)->where('status', 'held')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '<', now()->addHours(2)))
            ->update(['expires_at' => now()->addDay()]);

        $held = $this->heldRemainderPaisa($session);
        if ($held >= $amount) {
            return $amount;
        }

        $wallet = $this->wallets->customerWallet($session->customer, $session->currency)->refresh();
        $spendable = $wallet->available_paisa + $wallet->promo_paisa;
        if ($spendable <= 0) {
            return $held;
        }

        // Extend in initial-reserve-sized chunks (or the shortfall, if
        // larger), capped at what the customer actually has.
        $chunk = max($amount - $held, $this->config->initialReserveMinutes() * (int) $session->rate_paisa_per_minute);
        $reserveAmount = min($chunk, $spendable);

        $this->wallets->reserve(
            $wallet,
            $reserveAmount,
            'consultation:'.$session->uuid.':extend:'.$periodIndex,
            $session->request?->type,
            ConsultationSession::class,
            $session->id,
        );

        return min($amount, $this->heldRemainderPaisa($session));
    }

    /** Capture one period from the session holds (oldest first) and log it. */
    private function capturePeriod(
        ConsultationSession $session,
        int $index,
        CarbonInterface $periodStart,
        CarbonInterface $periodEnd,
        int $seconds,
        int $amount,
        array $extraMetadata = [],
    ): SessionBillingLog {
        $commission = 0;
        $net = 0;
        $journalIds = [];
        $earningIds = [];
        $firstHoldId = null;
        $remaining = $amount;

        if ($amount > 0) {
            $astrologerUser = $session->astrologerProfile->user;
            $holds = $this->sessionHolds($session)->where('status', 'held')->orderBy('id')->get();
            foreach ($holds as $hold) {
                if ($remaining <= 0) {
                    break;
                }
                $take = min($remaining, (int) $hold->total_paisa);
                if ($take <= 0) {
                    continue;
                }
                $firstHoldId ??= $hold->id;
                $key = 'consultation:'.$session->uuid.':period:'.$index
                    .($holds->count() > 1 ? ':hold:'.$hold->id : '');
                $capture = $this->wallets->capturePartialHold(
                    $hold, $astrologerUser, $session->astrologerProfile, $take,
                    $session->request?->type, $key,
                );
                $commission += (int) $capture['commission']['commission_paisa'];
                $net += (int) $capture['commission']['net_paisa'];
                $journalIds[] = $capture['journal']->id;
                $earningIds[] = $capture['earning']->id;
                $remaining -= $take;
            }
            if ($remaining > 0) {
                throw new InvalidArgumentException('Held funds do not cover the billing period.');
            }
        }

        return SessionBillingLog::create([
            'consultation_session_id' => $session->id,
            'period_index' => $index,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'seconds' => $seconds,
            'rate_paisa_per_minute' => (int) $session->rate_paisa_per_minute,
            'amount_paisa' => $amount,
            'status' => 'captured',
            'journal_entry_id' => $journalIds[0] ?? null,
            'wallet_hold_id' => $firstHoldId,
            'metadata' => array_merge($extraMetadata, [
                'commission_paisa' => $commission,
                'net_paisa' => $net,
                'journal_entry_ids' => $journalIds,
                'earning_ids' => $earningIds,
            ]),
        ]);
    }

    /** Session totals are always derived from captured billing logs. */
    private function refreshTotals(ConsultationSession $session, CarbonInterface $at): void
    {
        $logs = $session->billingLogs()->whereIn('status', ['captured', 'refunded'])->get();
        $session->forceFill([
            'billed_seconds' => (int) $logs->sum('seconds'),
            'gross_paisa' => (int) $logs->sum('amount_paisa'),
            'commission_paisa' => (int) $logs->sum(fn (SessionBillingLog $log) => (int) ($log->metadata['commission_paisa'] ?? 0)),
            'net_paisa' => (int) $logs->sum(fn (SessionBillingLog $log) => (int) ($log->metadata['net_paisa'] ?? 0)),
            'last_billed_at' => $logs->isEmpty() ? $session->last_billed_at : $at,
        ])->save();
    }

    private function issueInvoice(ConsultationSession $session, SessionSummary $summary): Invoice
    {
        $prefix = (string) $this->settings->get('finance.invoice_prefix', 'AA');
        $invoice = Invoice::create([
            'number' => $prefix.'-TMP-'.$session->uuid,
            'user_id' => $session->customer_id,
            'payment_id' => null,
            'subtotal_paisa' => (int) $session->gross_paisa,
            'tax_paisa' => 0,
            'total_paisa' => (int) $session->gross_paisa,
            'currency' => $session->currency,
            'status' => 'paid',
            'snapshot' => [
                'purpose' => 'consultation',
                'session_uuid' => $session->uuid,
                'request_uuid' => $session->request?->uuid,
                'type' => $session->request?->type,
                'mode' => $session->request?->mode,
                'astrologer_profile_id' => $session->astrologer_profile_id,
                'astrologer_name' => $session->astrologerProfile?->display_name,
                'customer_name' => $session->customer?->name,
                'billed_seconds' => (int) $session->billed_seconds,
                'duration_seconds' => (int) $summary->duration_seconds,
                'rate_paisa_per_minute' => (int) $session->rate_paisa_per_minute,
                'gross_paisa' => (int) $session->gross_paisa,
                'commission_paisa' => (int) $session->commission_paisa,
                'net_paisa' => (int) $session->net_paisa,
                'currency' => $session->currency,
                'issued_at' => now()->toIso8601String(),
            ],
            'issued_at' => now(),
        ]);
        $invoice->update(['number' => sprintf('%s-%s-%06d', $prefix, now()->format('Ymd'), $invoice->id)]);

        return $invoice;
    }

    /** @param list<callable> $sideEffects */
    private function runSideEffects(array $sideEffects): void
    {
        foreach ($sideEffects as $effect) {
            try {
                $effect();
            } catch (\Throwable $e) {
                // Broadcast/notification failures never break billing.
                Log::warning('Consultation billing side effect failed', ['error' => $e->getMessage()]);
            }
        }
    }
}
