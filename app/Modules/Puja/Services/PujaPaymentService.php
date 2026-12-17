<?php

namespace App\Modules\Puja\Services;

use App\Models\User;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Models\WalletHold;
use App\Modules\Finance\Services\CommissionService;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Support\Money;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * e-Puja money movement, Phase 3 ledger only — no simulated gateway.
 *
 * Pay = wallet hold (available/promo -> reserved, promo-first) with the
 * commission resolved and snapshotted at payment time. The hold expiry
 * is extended past the service + dispute window so the generic hold
 * expiry job can never release a live booking.
 *
 * Settle = one balanced journal: debit reserved (full hold), credit
 * customer refund share back to available/promo, credit provider
 * pending earnings (net) and platform commission (4000). Provider
 * earnings are AstrologerEarning rows (service=e_puja) so settlement
 * and withdrawal reuse the existing finance pipeline.
 *
 * Post-capture refunds claw back pending/available earnings and
 * reverse commission via WalletService::refundConsultation (any
 * shortfall becomes a provider receivable, account 1300).
 */
class PujaPaymentService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly LedgerService $ledger,
        private readonly CommissionService $commission,
        private readonly SettingsService $settings,
    ) {}

    /** Reserve the booking total. Idempotent: repeat pay returns the same hold. */
    public function pay(PujaBooking $booking, User $customer): ?WalletHold
    {
        if ($booking->wallet_hold_id) {
            return WalletHold::query()->find($booking->wallet_hold_id);
        }
        if ($booking->total_paisa === 0) {
            $booking->update([
                'payment_status' => 'captured', 'paid_at' => now(),
                'commission_snapshot' => ['scope' => 'zero_total', 'percent_bps' => 0, 'gross_paisa' => 0, 'commission_paisa' => 0, 'net_paisa' => 0],
            ]);

            return null;
        }

        $resolved = $this->commission->resolve($booking->total_paisa, null, 'e_puja');
        $wallet = $this->wallets->customerWallet($customer, $booking->currency);
        // Throws InsufficientFundsException when balance is short; the
        // booking stays PENDING_PAYMENT and nothing is posted.
        $hold = $this->wallets->reserve(
            $wallet,
            $booking->total_paisa,
            'puja:pay:'.$booking->uuid,
            'e_puja',
            PujaBooking::class,
            $booking->id,
        );

        $disputeHours = (int) $this->settings->get('puja.dispute_window_hours', 72);
        $hold->update(['expires_at' => $booking->scheduled_end_at->copy()->addHours($disputeHours + 48)]);

        $booking->update([
            'wallet_hold_id' => $hold->id,
            'payment_status' => 'held',
            'paid_at' => now(),
            'commission_snapshot' => $resolved['snapshot'],
        ]);

        return $hold;
    }

    /**
     * Settle a held booking: capture $capturePaisa (provider net +
     * commission, or all commission when no provider), refund the rest
     * to the customer. Idempotent per $idempotencyKey.
     *
     * @return array{captured_paisa:int, refunded_paisa:int, commission_paisa:int, net_paisa:int, journal:?JournalEntry}
     */
    public function settle(PujaBooking $booking, int $capturePaisa, ?User $providerUser, string $idempotencyKey, string $reason): array
    {
        if ($existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first()) {
            $meta = $existing->metadata ?? [];

            return [
                'captured_paisa' => (int) ($meta['captured_paisa'] ?? 0),
                'refunded_paisa' => (int) ($meta['refunded_paisa'] ?? 0),
                'commission_paisa' => (int) ($meta['commission_paisa'] ?? 0),
                'net_paisa' => (int) ($meta['net_paisa'] ?? 0),
                'journal' => $existing,
            ];
        }

        if (! $booking->wallet_hold_id) {
            // Zero-total booking: nothing held, nothing to move.
            return ['captured_paisa' => 0, 'refunded_paisa' => 0, 'commission_paisa' => 0, 'net_paisa' => 0, 'journal' => null];
        }

        return DB::transaction(function () use ($booking, $capturePaisa, $providerUser, $idempotencyKey, $reason) {
            $hold = WalletHold::query()->whereKey($booking->wallet_hold_id)->lockForUpdate()->firstOrFail();
            if ($hold->status !== 'held') {
                throw new PujaException('puja_hold_not_held', __('app.puja.errors.hold_not_held'));
            }
            $capturePaisa = max(0, min($capturePaisa, $hold->total_paisa));
            $refundPaisa = $hold->total_paisa - $capturePaisa;

            $commissionPaisa = $providerUser
                ? $this->commissionFor($booking, $capturePaisa)
                : $capturePaisa;
            $netPaisa = $capturePaisa - $commissionPaisa;

            $customerWallet = $this->wallets->customerWallet($booking->customer, $booking->currency);
            $promoBack = min($hold->promo_paisa, $refundPaisa);
            $availableBack = $refundPaisa - $promoBack;

            $lines = [
                ['account' => '2000', 'wallet' => $customerWallet, 'bucket' => 'reserved', 'debit' => $hold->total_paisa, 'memo' => 'e-Puja hold settlement '.$booking->reference],
            ];
            if ($availableBack > 0) {
                $lines[] = ['account' => '2000', 'wallet' => $customerWallet, 'bucket' => 'available', 'credit' => $availableBack, 'memo' => 'e-Puja refund '.$booking->reference];
            }
            if ($promoBack > 0) {
                $lines[] = ['account' => '2020', 'wallet' => $customerWallet, 'bucket' => 'promo', 'credit' => $promoBack, 'memo' => 'e-Puja promo refund '.$booking->reference];
            }
            $earningsWallet = null;
            if ($netPaisa > 0 && $providerUser) {
                $earningsWallet = $this->wallets->earningsWallet($providerUser, $booking->currency);
                $lines[] = ['account' => '2010', 'wallet' => $earningsWallet, 'bucket' => 'pending', 'credit' => $netPaisa, 'memo' => 'e-Puja provider earnings (pending) '.$booking->reference];
            }
            if ($commissionPaisa > 0) {
                $lines[] = ['account' => '4000', 'credit' => $commissionPaisa, 'memo' => 'e-Puja platform commission '.$booking->reference];
            }

            $entry = $this->ledger->post($lines, $idempotencyKey, $booking->currency, [
                'type' => 'puja_settlement',
                'description' => $reason.' '.$booking->reference,
                'reference_type' => PujaBooking::class,
                'reference_id' => $booking->id,
                'metadata' => [
                    'captured_paisa' => $capturePaisa, 'refunded_paisa' => $refundPaisa,
                    'commission_paisa' => $commissionPaisa, 'net_paisa' => $netPaisa,
                    'commission_snapshot' => $booking->commission_snapshot,
                ],
            ]);

            if ($capturePaisa > 0 && $providerUser && $earningsWallet) {
                $earning = AstrologerEarning::query()->firstOrCreate(
                    ['idempotency_key' => $idempotencyKey.':earning'],
                    [
                        'uuid' => (string) Str::uuid(),
                        'astrologer_profile_id' => null,
                        'wallet_id' => $earningsWallet->id,
                        'reference_type' => PujaBooking::class,
                        'reference_id' => $booking->id,
                        'service' => 'e_puja',
                        'gross_paisa' => $capturePaisa,
                        'commission_paisa' => $commissionPaisa,
                        'net_paisa' => $netPaisa,
                        'currency' => $booking->currency,
                        'status' => 'pending',
                        'available_at' => now()->addDays((int) $this->settings->get('finance.settlement_days', 3)),
                        'journal_entry_id' => $entry->id,
                        'metadata' => ['puja_booking_reference' => $booking->reference, 'provider_id' => $booking->provider_id],
                    ],
                );
                if ($earning->wasRecentlyCreated) {
                    $snapshot = $booking->commission_snapshot ?? [];
                    $this->commission->record([
                        'rule' => null,
                        'scope' => $snapshot['scope'] ?? 'snapshot',
                        'percent_bps' => $snapshot['percent_bps'] ?? null,
                        'commission_paisa' => $commissionPaisa,
                        'net_paisa' => $netPaisa,
                        'snapshot' => array_merge($snapshot, [
                            'gross_paisa' => $capturePaisa,
                            'commission_paisa' => $commissionPaisa,
                            'net_paisa' => $netPaisa,
                        ]),
                    ], $earning->id, null, 'e_puja', $booking->currency, $entry->id);
                }
            }

            $hold->update([
                'status' => $capturePaisa > 0 ? 'captured' : 'released',
                'captured_at' => $capturePaisa > 0 ? now() : null,
                'released_at' => $capturePaisa === 0 ? now() : null,
            ]);

            $meta = $booking->metadata ?? [];
            $meta['captured_paisa'] = (int) ($meta['captured_paisa'] ?? 0) + $capturePaisa;
            $meta['commission_captured_paisa'] = (int) ($meta['commission_captured_paisa'] ?? 0) + $commissionPaisa;
            $booking->update([
                'metadata' => $meta,
                'payment_status' => $refundPaisa === 0 ? 'captured' : ($capturePaisa === 0 ? 'refunded' : 'partially_refunded'),
            ]);

            return [
                'captured_paisa' => $capturePaisa, 'refunded_paisa' => $refundPaisa,
                'commission_paisa' => $commissionPaisa, 'net_paisa' => $netPaisa, 'journal' => $entry,
            ];
        });
    }

    /**
     * Refund after capture (admin/dispute): claw back provider earnings
     * + reverse commission; shortfall becomes a provider receivable.
     */
    public function refundCaptured(PujaBooking $booking, int $refundPaisa, ?User $actor, string $idempotencyKey): array
    {
        // Final-audit fix: replaying the same key must not double-count
        // refund metadata (the journal itself was already idempotent).
        if (JournalEntry::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return ['refunded_paisa' => $refundPaisa,
                'journal' => JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first()];
        }
        $meta = $booking->metadata ?? [];
        $captured = (int) ($meta['captured_paisa'] ?? 0);
        $already = (int) ($meta['post_capture_refunded_paisa'] ?? 0);
        if ($refundPaisa <= 0 || $refundPaisa > $captured - $already) {
            throw new PujaException('puja_refund_out_of_range', __('app.puja.errors.refund_out_of_range'));
        }
        $commissionCaptured = (int) ($meta['commission_captured_paisa'] ?? 0);
        $commissionReversal = $captured > 0 ? (int) round($refundPaisa * $commissionCaptured / $captured) : 0;
        $providerUser = $booking->provider?->user;

        if ($providerUser) {
            $result = $this->wallets->refundConsultation(
                $booking->customer, $providerUser, $refundPaisa, $commissionReversal,
                $idempotencyKey, PujaBooking::class, $booking->id, $actor, $booking->currency,
            );
            $journal = $result['journal'];
        } else {
            $customerWallet = $this->wallets->customerWallet($booking->customer, $booking->currency);
            $journal = $this->ledger->post([
                ['account' => '4000', 'debit' => $refundPaisa, 'memo' => 'e-Puja post-capture refund '.$booking->reference],
                ['account' => '2000', 'wallet' => $customerWallet, 'bucket' => 'available', 'credit' => $refundPaisa, 'memo' => 'e-Puja refund '.$booking->reference],
            ], $idempotencyKey, $booking->currency, [
                'type' => 'puja_refund', 'description' => 'e-Puja refund '.$booking->reference,
                'reference_type' => PujaBooking::class, 'reference_id' => $booking->id, 'actor' => $actor,
            ]);
        }

        $meta['post_capture_refunded_paisa'] = $already + $refundPaisa;
        $booking->update([
            'metadata' => $meta,
            'refund_paisa' => $booking->refund_paisa + $refundPaisa,
            'refunded_at' => now(),
            'payment_status' => ($already + $refundPaisa) >= $captured ? 'refunded' : 'partially_refunded',
        ]);

        return ['refunded_paisa' => $refundPaisa, 'journal' => $journal];
    }

    /** Commission for a (possibly partial) capture, from the payment-time snapshot. */
    public function commissionFor(PujaBooking $booking, int $capturePaisa): int
    {
        $snapshot = $booking->commission_snapshot ?? [];
        if (isset($snapshot['percent_bps']) && $snapshot['percent_bps'] !== null) {
            return Money::percentBps($capturePaisa, (int) $snapshot['percent_bps']);
        }
        $gross = (int) ($snapshot['gross_paisa'] ?? 0);
        $commission = (int) ($snapshot['commission_paisa'] ?? 0);
        if ($gross <= 0) {
            return 0;
        }

        return max(0, min($capturePaisa, (int) round($capturePaisa * $commission / $gross)));
    }
}
