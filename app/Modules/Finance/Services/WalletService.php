<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\CoinPackage;
use App\Modules\Finance\Models\CoinTransaction;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Wallet;
use App\Modules\Finance\Models\WalletHold;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * All wallet mutations go through the double-entry ledger. There is no
 * code path that writes a balance directly, and no endpoint accepts a
 * balance from a client.
 *
 * Chart of accounts (seeded): 1000 payment_clearing, 1010 bank,
 * 2000 customer_wallet_liability, 2010 astrologer_payable,
 * 2020 promo_liability, 2040 coin_liability, 4000 commission_revenue,
 * 5000 promo_expense, 5030 adjustment_expense.
 */
class WalletService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly CommissionService $commission,
        private readonly SettingsService $settings,
    ) {}

    public function walletFor(User $user, string $type = 'customer', string $currency = 'NPR'): Wallet
    {
        return Wallet::query()->firstOrCreate(
            ['user_id' => $user->id, 'type' => $type, 'currency' => $currency],
            ['uuid' => (string) Str::uuid(), 'status' => 'active'],
        );
    }

    public function customerWallet(User $user, string $currency = 'NPR'): Wallet
    {
        return $this->walletFor($user, 'customer', $currency);
    }

    public function earningsWallet(User $user, string $currency = 'NPR'): Wallet
    {
        return $this->walletFor($user, 'astrologer_earnings', $currency);
    }

    private function liabilityAccount(Wallet $wallet): string
    {
        return $wallet->type === 'astrologer_earnings' ? '2010' : '2000';
    }

    /** Verified payment -> customer available balance. Idempotent per payment. */
    public function creditRecharge(Payment $payment): JournalEntry
    {
        $wallet = $payment->wallet ?? $this->customerWallet($payment->user, $payment->currency);

        return $this->ledger->post([
            ['account' => '1000', 'debit' => $payment->amount_paisa, 'memo' => 'Payment clearing '.$payment->provider],
            ['account' => $this->liabilityAccount($wallet), 'wallet' => $wallet, 'bucket' => 'available', 'credit' => $payment->amount_paisa, 'memo' => 'Wallet recharge'],
        ], 'payment-credit:'.$payment->uuid, $payment->currency, [
            'type' => 'recharge',
            'description' => 'Wallet recharge via '.$payment->provider,
            'reference_type' => Payment::class,
            'reference_id' => $payment->id,
        ]);
    }

    /** Coin package purchase: coins (+bonus) credited; bonus value expensed as promo. */
    public function creditCoinPackage(Payment $payment, CoinPackage $package): JournalEntry
    {
        $wallet = $payment->wallet ?? $this->customerWallet($payment->user, $payment->currency);
        $coinValue = (int) $this->settings->get('finance.coin_value_paisa', 100);
        $totalCoins = $package->coins + $package->bonus_coins;
        $liability = $totalCoins * $coinValue;
        $bonusValue = max(0, $liability - $payment->amount_paisa);

        $lines = [
            ['account' => '1000', 'debit' => $payment->amount_paisa, 'memo' => 'Coin package payment'],
        ];
        if ($bonusValue > 0) {
            $lines[] = ['account' => '5000', 'debit' => $bonusValue, 'memo' => 'Coin bonus promo'];
        }
        // If package price exceeds coin face value, difference is commission/other revenue.
        $lines[] = ['account' => '2040', 'credit' => $liability, 'memo' => 'Coin liability issued'];
        if ($payment->amount_paisa > $liability) {
            $lines[] = ['account' => '4000', 'credit' => $payment->amount_paisa - $liability, 'memo' => 'Coin package margin'];
        }

        return DB::transaction(function () use ($payment, $package, $wallet, $lines, $totalCoins, $liability) {
            $entry = $this->ledger->post($lines, 'coin-purchase:'.$payment->uuid, $payment->currency, [
                'type' => 'coin_purchase',
                'description' => 'Coin package '.$package->slug,
                'reference_type' => Payment::class,
                'reference_id' => $payment->id,
                'metadata' => ['coins' => $totalCoins],
            ]);

            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->first();
            if (! CoinTransaction::query()->where('idempotency_key', 'coin-purchase:'.$payment->uuid)->exists()) {
                $locked->coin_balance += $totalCoins;
                $locked->save();
                CoinTransaction::create([
                    'wallet_id' => $locked->id,
                    'coin_package_id' => $package->id,
                    'payment_id' => $payment->id,
                    'journal_entry_id' => $entry->id,
                    'type' => 'purchase',
                    'coins' => $totalCoins,
                    'balance_after' => $locked->coin_balance,
                    'value_paisa' => $liability,
                    'idempotency_key' => 'coin-purchase:'.$payment->uuid,
                    'metadata' => ['bonus_coins' => $package->bonus_coins],
                ]);
            }

            return $entry;
        });
    }

    /** Redeem coins into available balance at the configured coin value. */
    public function redeemCoins(Wallet $wallet, int $coins, string $idempotencyKey): JournalEntry
    {
        if ($coins <= 0) {
            throw new InvalidArgumentException('Coins must be positive.');
        }
        $coinValue = (int) $this->settings->get('finance.coin_value_paisa', 100);
        $value = $coins * $coinValue;

        return DB::transaction(function () use ($wallet, $coins, $value, $idempotencyKey) {
            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->first();
            // Final-audit fix: idempotency keys are client-supplied and
            // globally unique — another wallet's key must not replay here.
            if ($existingTxn = CoinTransaction::query()->where('idempotency_key', $idempotencyKey)->first()) {
                if ($existingTxn->wallet_id !== $locked->id) {
                    throw new InvalidArgumentException('Idempotency key already used.');
                }

                return JournalEntry::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
            }
            if ($locked->coin_balance < $coins) {
                throw new InsufficientFundsException('coin');
            }
            $entry = $this->ledger->post([
                ['account' => '2040', 'debit' => $value, 'memo' => 'Coin redemption'],
                ['account' => $this->liabilityAccount($locked), 'wallet' => $locked, 'bucket' => 'available', 'credit' => $value, 'memo' => 'Coins redeemed'],
            ], $idempotencyKey, $locked->currency, [
                'type' => 'coin_redeem', 'description' => "Redeemed {$coins} coins",
                'reference_type' => Wallet::class, 'reference_id' => $locked->id,
            ]);
            $locked->refresh();
            $locked->coin_balance -= $coins;
            $locked->save();
            CoinTransaction::create([
                'wallet_id' => $locked->id, 'journal_entry_id' => $entry->id, 'type' => 'redeem',
                'coins' => -$coins, 'balance_after' => $locked->coin_balance, 'value_paisa' => $value,
                'idempotency_key' => $idempotencyKey,
            ]);

            return $entry;
        });
    }

    public function grantPromo(Wallet $wallet, int $amountPaisa, string $idempotencyKey, string $reason): JournalEntry
    {
        $this->assertPositive($amountPaisa);

        return $this->ledger->post([
            ['account' => '5000', 'debit' => $amountPaisa, 'memo' => $reason],
            ['account' => '2020', 'wallet' => $wallet, 'bucket' => 'promo', 'credit' => $amountPaisa, 'memo' => $reason],
        ], $idempotencyKey, $wallet->currency, [
            'type' => 'promo_grant', 'description' => $reason,
            'reference_type' => Wallet::class, 'reference_id' => $wallet->id,
        ]);
    }

    /**
     * Debit a customer wallet for a platform service (e.g. a paid
     * astrology report, Phase 5). Promo is consumed first when
     * finance.promo_first is on; the full amount is credited to the
     * service-revenue account. Server-side price only, idempotent.
     */
    public function debitForService(
        User $user,
        int $amountPaisa,
        string $idempotencyKey,
        string $service,
        ?string $referenceType = null,
        ?int $referenceId = null,
        string $revenueAccount = '4020',
    ): JournalEntry {
        $this->assertPositive($amountPaisa);
        $wallet = $this->customerWallet($user);

        return DB::transaction(function () use ($wallet, $amountPaisa, $idempotencyKey, $service, $referenceType, $referenceId, $revenueAccount) {
            // Final-audit fix: replaying a completed debit must return the
            // original entry, not fail on the now-lower balance.
            if ($existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }
            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->first();
            $promoFirst = (bool) $this->settings->get('finance.promo_first', true);
            $promoPart = $promoFirst ? min($locked->promo_paisa, $amountPaisa) : 0;
            $availablePart = $amountPaisa - $promoPart;
            if ($locked->available_paisa < $availablePart) {
                throw new InsufficientFundsException('available');
            }

            $lines = [];
            if ($availablePart > 0) {
                $lines[] = ['account' => $this->liabilityAccount($locked), 'wallet' => $locked, 'bucket' => 'available', 'debit' => $availablePart, 'memo' => $service];
            }
            if ($promoPart > 0) {
                $lines[] = ['account' => '2020', 'wallet' => $locked, 'bucket' => 'promo', 'debit' => $promoPart, 'memo' => $service];
            }
            $lines[] = ['account' => $revenueAccount, 'credit' => $amountPaisa, 'memo' => $service];

            return $this->ledger->post($lines, $idempotencyKey, $locked->currency, [
                'type' => 'service_debit', 'description' => $service,
                'reference_type' => $referenceType, 'reference_id' => $referenceId,
            ]);
        });
    }

    /**
     * Reserve funds for a consultation/booking. Promo is consumed first
     * when finance.promo_first is on. Returns the hold with breakdown.
     */
    public function reserve(Wallet $wallet, int $amountPaisa, string $idempotencyKey, ?string $service = null, ?string $referenceType = null, ?int $referenceId = null): WalletHold
    {
        $this->assertPositive($amountPaisa);
        if ($hold = WalletHold::query()->where('idempotency_key', $idempotencyKey)->first()) {
            return $hold;
        }

        return DB::transaction(function () use ($wallet, $amountPaisa, $idempotencyKey, $service, $referenceType, $referenceId) {
            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->first();
            if ($hold = WalletHold::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first()) {
                return $hold;
            }
            $promoFirst = (bool) $this->settings->get('finance.promo_first', true);
            $promoPart = $promoFirst ? min($locked->promo_paisa, $amountPaisa) : 0;
            $availablePart = $amountPaisa - $promoPart;
            if ($locked->available_paisa < $availablePart) {
                throw new InsufficientFundsException('available');
            }

            $lines = [];
            if ($availablePart > 0) {
                $lines[] = ['account' => $this->liabilityAccount($locked), 'wallet' => $locked, 'bucket' => 'available', 'debit' => $availablePart];
            }
            if ($promoPart > 0) {
                $lines[] = ['account' => '2020', 'wallet' => $locked, 'bucket' => 'promo', 'debit' => $promoPart];
            }
            $lines[] = ['account' => $this->liabilityAccount($locked), 'wallet' => $locked, 'bucket' => 'reserved', 'credit' => $amountPaisa];

            $this->ledger->post($lines, 'hold:'.$idempotencyKey, $locked->currency, [
                'type' => 'reserve', 'description' => 'Funds reserved',
                'reference_type' => $referenceType, 'reference_id' => $referenceId,
            ]);

            return WalletHold::create([
                'uuid' => (string) Str::uuid(),
                'wallet_id' => $locked->id,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'service' => $service,
                'available_paisa' => $availablePart,
                'promo_paisa' => $promoPart,
                'total_paisa' => $amountPaisa,
                'status' => 'held',
                'expires_at' => now()->addMinutes((int) $this->settings->get('finance.hold_expiry_minutes', 1440)),
                'idempotency_key' => $idempotencyKey,
            ]);
        });
    }

    public function releaseHold(WalletHold $hold, string $reason = 'Released'): WalletHold
    {
        return DB::transaction(function () use ($hold, $reason) {
            $locked = WalletHold::query()->whereKey($hold->id)->lockForUpdate()->first();
            if ($locked->status !== 'held') {
                return $locked;
            }
            $wallet = Wallet::query()->whereKey($locked->wallet_id)->lockForUpdate()->first();
            $lines = [
                ['account' => $this->liabilityAccount($wallet), 'wallet' => $wallet, 'bucket' => 'reserved', 'debit' => $locked->total_paisa],
            ];
            if ($locked->available_paisa > 0) {
                $lines[] = ['account' => $this->liabilityAccount($wallet), 'wallet' => $wallet, 'bucket' => 'available', 'credit' => $locked->available_paisa];
            }
            if ($locked->promo_paisa > 0) {
                $lines[] = ['account' => '2020', 'wallet' => $wallet, 'bucket' => 'promo', 'credit' => $locked->promo_paisa];
            }
            $this->ledger->post($lines, 'hold-release:'.$locked->uuid, $wallet->currency, [
                'type' => 'release', 'description' => $reason,
                'reference_type' => $locked->reference_type, 'reference_id' => $locked->reference_id,
            ]);
            $locked->update(['status' => 'released', 'released_at' => now()]);

            return $locked;
        });
    }

    /**
     * Capture a held amount (full or partial; remainder released):
     * customer reserved -> astrologer pending (net) + commission revenue.
     *
     * @return array{earning:AstrologerEarning, journal:JournalEntry, commission:array}
     */
    public function captureHold(WalletHold $hold, User $astrologerUser, ?AstrologerProfile $profile, ?int $capturePaisa = null, ?string $service = null): array
    {
        return DB::transaction(function () use ($hold, $astrologerUser, $profile, $capturePaisa, $service) {
            $locked = WalletHold::query()->whereKey($hold->id)->lockForUpdate()->first();
            if ($locked->status === 'captured') {
                $earning = AstrologerEarning::query()->where('idempotency_key', 'capture:'.$locked->uuid)->firstOrFail();

                return ['earning' => $earning, 'journal' => JournalEntry::findOrFail($earning->journal_entry_id), 'commission' => ['commission_paisa' => $earning->commission_paisa, 'net_paisa' => $earning->net_paisa]];
            }
            if ($locked->status !== 'held') {
                throw new InvalidArgumentException('Hold is not capturable.');
            }
            $gross = $capturePaisa ?? $locked->total_paisa;
            if ($gross <= 0 || $gross > $locked->total_paisa) {
                throw new InvalidArgumentException('Capture amount out of range.');
            }
            $service ??= $locked->service;
            $customerWallet = Wallet::query()->whereKey($locked->wallet_id)->lockForUpdate()->first();
            $earningsWallet = $this->earningsWallet($astrologerUser, $customerWallet->currency);

            $resolved = $this->commission->resolve($gross, $profile, $service);

            $lines = [
                ['account' => $this->liabilityAccount($customerWallet), 'wallet' => $customerWallet, 'bucket' => 'reserved', 'debit' => $gross, 'memo' => 'Consultation capture'],
            ];
            if ($resolved['net_paisa'] > 0) {
                $lines[] = ['account' => '2010', 'wallet' => $earningsWallet, 'bucket' => 'pending', 'credit' => $resolved['net_paisa'], 'memo' => 'Astrologer earnings (pending settlement)'];
            }
            if ($resolved['commission_paisa'] > 0) {
                $lines[] = ['account' => '4000', 'credit' => $resolved['commission_paisa'], 'memo' => 'Platform commission'];
            }

            $entry = $this->ledger->post($lines, 'capture:'.$locked->uuid, $customerWallet->currency, [
                'type' => 'capture', 'description' => 'Consultation capture',
                'reference_type' => $locked->reference_type, 'reference_id' => $locked->reference_id,
                'metadata' => ['commission' => $resolved['snapshot']],
            ]);

            $settlementDays = (int) $this->settings->get('finance.settlement_days', 3);
            $earning = AstrologerEarning::create([
                'uuid' => (string) Str::uuid(),
                'astrologer_profile_id' => $profile?->id,
                'wallet_id' => $earningsWallet->id,
                'reference_type' => $locked->reference_type,
                'reference_id' => $locked->reference_id,
                'service' => $service,
                'gross_paisa' => $gross,
                'commission_paisa' => $resolved['commission_paisa'],
                'net_paisa' => $resolved['net_paisa'],
                'currency' => $customerWallet->currency,
                'status' => 'pending',
                'available_at' => now()->addDays($settlementDays),
                'journal_entry_id' => $entry->id,
                'idempotency_key' => 'capture:'.$locked->uuid,
            ]);
            $this->commission->record($resolved, $earning->id, $profile?->id, $service, $customerWallet->currency, $entry->id);

            $remainder = $locked->total_paisa - $gross;
            $locked->update(['status' => 'captured', 'captured_at' => now()]);
            if ($remainder > 0) {
                // Release uncaptured remainder proportionally (promo last).
                $promoBack = min($locked->promo_paisa, $remainder);
                $availableBack = $remainder - $promoBack;
                $releaseLines = [
                    ['account' => $this->liabilityAccount($customerWallet), 'wallet' => $customerWallet, 'bucket' => 'reserved', 'debit' => $remainder],
                ];
                if ($availableBack > 0) {
                    $releaseLines[] = ['account' => $this->liabilityAccount($customerWallet), 'wallet' => $customerWallet, 'bucket' => 'available', 'credit' => $availableBack];
                }
                if ($promoBack > 0) {
                    $releaseLines[] = ['account' => '2020', 'wallet' => $customerWallet, 'bucket' => 'promo', 'credit' => $promoBack];
                }
                $this->ledger->post($releaseLines, 'hold-release-partial:'.$locked->uuid, $customerWallet->currency, [
                    'type' => 'release', 'description' => 'Uncaptured remainder released',
                    'reference_type' => $locked->reference_type, 'reference_id' => $locked->reference_id,
                ]);
            }

            return ['earning' => $earning, 'journal' => $entry, 'commission' => $resolved];
        });
    }

    /**
     * Capture part of a hold and KEEP the remainder held (Phase 4 periodic
     * consultation billing). Unlike captureHold() the remainder is not
     * released: the hold's remaining total/breakdown shrink by the captured
     * amount (available part consumed first, then promo — mirroring the
     * remainder-release order in captureHold) and the hold stays 'held'
     * until its remainder reaches zero ('captured') or releaseHold() frees
     * what is left. Each capture creates its own earning + commission
     * record. Idempotent per $idempotencyKey: a repeat call returns the
     * original earning/journal without moving money again.
     *
     * @return array{earning:AstrologerEarning, journal:JournalEntry, commission:array}
     */
    public function capturePartialHold(WalletHold $hold, User $astrologerUser, ?AstrologerProfile $profile, int $amountPaisa, ?string $service, string $idempotencyKey): array
    {
        $this->assertPositive($amountPaisa);

        return DB::transaction(function () use ($hold, $astrologerUser, $profile, $amountPaisa, $service, $idempotencyKey) {
            if ($earning = AstrologerEarning::query()->where('idempotency_key', $idempotencyKey)->first()) {
                return ['earning' => $earning, 'journal' => JournalEntry::findOrFail($earning->journal_entry_id), 'commission' => ['commission_paisa' => $earning->commission_paisa, 'net_paisa' => $earning->net_paisa]];
            }

            $locked = WalletHold::query()->whereKey($hold->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'held') {
                throw new InvalidArgumentException('Hold is not capturable.');
            }
            if ($amountPaisa > $locked->total_paisa) {
                throw new InvalidArgumentException('Capture amount exceeds held remainder.');
            }
            $service ??= $locked->service;
            $customerWallet = Wallet::query()->whereKey($locked->wallet_id)->lockForUpdate()->firstOrFail();
            $earningsWallet = $this->earningsWallet($astrologerUser, $customerWallet->currency);

            $resolved = $this->commission->resolve($amountPaisa, $profile, $service);

            $lines = [
                ['account' => $this->liabilityAccount($customerWallet), 'wallet' => $customerWallet, 'bucket' => 'reserved', 'debit' => $amountPaisa, 'memo' => 'Consultation period capture'],
            ];
            if ($resolved['net_paisa'] > 0) {
                $lines[] = ['account' => '2010', 'wallet' => $earningsWallet, 'bucket' => 'pending', 'credit' => $resolved['net_paisa'], 'memo' => 'Astrologer earnings (pending settlement)'];
            }
            if ($resolved['commission_paisa'] > 0) {
                $lines[] = ['account' => '4000', 'credit' => $resolved['commission_paisa'], 'memo' => 'Platform commission'];
            }

            $entry = $this->ledger->post($lines, $idempotencyKey, $customerWallet->currency, [
                'type' => 'capture', 'description' => 'Consultation period capture',
                'reference_type' => $locked->reference_type, 'reference_id' => $locked->reference_id,
                'metadata' => ['commission' => $resolved['snapshot'], 'partial_capture' => true, 'wallet_hold_id' => $locked->id],
            ]);

            $settlementDays = (int) $this->settings->get('finance.settlement_days', 3);
            $earning = AstrologerEarning::create([
                'uuid' => (string) Str::uuid(),
                'astrologer_profile_id' => $profile?->id,
                'wallet_id' => $earningsWallet->id,
                'reference_type' => $locked->reference_type,
                'reference_id' => $locked->reference_id,
                'service' => $service,
                'gross_paisa' => $amountPaisa,
                'commission_paisa' => $resolved['commission_paisa'],
                'net_paisa' => $resolved['net_paisa'],
                'currency' => $customerWallet->currency,
                'status' => 'pending',
                'available_at' => now()->addDays($settlementDays),
                'journal_entry_id' => $entry->id,
                'idempotency_key' => $idempotencyKey,
            ]);
            $this->commission->record($resolved, $earning->id, $profile?->id, $service, $customerWallet->currency, $entry->id);

            // Shrink the held remainder; available part is consumed first.
            $fromAvailable = min($locked->available_paisa, $amountPaisa);
            $locked->available_paisa -= $fromAvailable;
            $locked->promo_paisa -= ($amountPaisa - $fromAvailable);
            $locked->total_paisa -= $amountPaisa;
            if ($locked->total_paisa === 0) {
                $locked->status = 'captured';
                $locked->captured_at = now();
            }
            $locked->save();

            return ['earning' => $earning, 'journal' => $entry, 'commission' => $resolved];
        });
    }

    /**
     * Consultation dispute refund (Phase 4): credit the customer back,
     * funded by debiting the astrologer's earnings (pending bucket first,
     * then available) for the net portion and reversing platform
     * commission revenue for the commission portion. Buckets never go
     * negative: any net portion the astrologer no longer holds (already
     * withdrawn) is booked as a receivable on account 1300
     * (astrologer_receivable, seeded by ConsultationSeeder) to be
     * recovered from future earnings / manually — it is returned as
     * 'receivable_paisa' so the caller can record it.
     *
     * Pending earnings for the reference are reduced (latest first) so
     * settlement cannot later move refunded money; an earning reduced to
     * zero becomes status 'refunded'. Idempotent per $idempotencyKey.
     *
     * @return array{journal:JournalEntry, astrologer_debited_paisa:int, commission_reversed_paisa:int, receivable_paisa:int}
     */
    public function refundConsultation(
        User $customer,
        User $astrologerUser,
        int $refundPaisa,
        int $commissionReversalPaisa,
        string $idempotencyKey,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?User $actor = null,
        string $currency = 'NPR',
    ): array {
        $this->assertPositive($refundPaisa);
        $commissionReversalPaisa = max(0, min($commissionReversalPaisa, $refundPaisa));
        $netPortion = $refundPaisa - $commissionReversalPaisa;

        return DB::transaction(function () use ($customer, $astrologerUser, $refundPaisa, $commissionReversalPaisa, $netPortion, $idempotencyKey, $referenceType, $referenceId, $actor, $currency) {
            if ($existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first()) {
                $meta = $existing->metadata ?? [];

                return [
                    'journal' => $existing,
                    'astrologer_debited_paisa' => (int) ($meta['astrologer_debited_paisa'] ?? 0),
                    'commission_reversed_paisa' => (int) ($meta['commission_reversed_paisa'] ?? 0),
                    'receivable_paisa' => (int) ($meta['receivable_paisa'] ?? 0),
                ];
            }

            $customerWallet = $this->customerWallet($customer, $currency);
            $earningsWallet = $this->earningsWallet($astrologerUser, $currency);
            // Lock both wallets in id order (ledger re-locks in same order).
            $locked = Wallet::query()->whereIn('id', [$customerWallet->id, $earningsWallet->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $customerWallet = $locked[$customerWallet->id];
            $earningsWallet = $locked[$earningsWallet->id];

            $fromPending = min($earningsWallet->pending_paisa, $netPortion);
            $fromAvailable = min($earningsWallet->available_paisa, $netPortion - $fromPending);
            $receivable = $netPortion - $fromPending - $fromAvailable;

            $lines = [];
            if ($fromPending > 0) {
                $lines[] = ['account' => '2010', 'wallet' => $earningsWallet, 'bucket' => 'pending', 'debit' => $fromPending, 'memo' => 'Dispute refund: pending earnings clawback'];
            }
            if ($fromAvailable > 0) {
                $lines[] = ['account' => '2010', 'wallet' => $earningsWallet, 'bucket' => 'available', 'debit' => $fromAvailable, 'memo' => 'Dispute refund: available earnings clawback'];
            }
            if ($commissionReversalPaisa > 0) {
                $lines[] = ['account' => '4000', 'debit' => $commissionReversalPaisa, 'memo' => 'Dispute refund: commission reversal'];
            }
            if ($receivable > 0) {
                $lines[] = ['account' => '1300', 'debit' => $receivable, 'memo' => 'Dispute refund: astrologer receivable (funds already withdrawn)'];
            }
            $lines[] = ['account' => $this->liabilityAccount($customerWallet), 'wallet' => $customerWallet, 'bucket' => 'available', 'credit' => $refundPaisa, 'memo' => 'Consultation dispute refund'];

            $entry = $this->ledger->post($lines, $idempotencyKey, $currency, [
                'type' => 'consultation_refund', 'description' => 'Consultation dispute refund',
                'reference_type' => $referenceType, 'reference_id' => $referenceId,
                'actor' => $actor,
                'metadata' => [
                    'refund_paisa' => $refundPaisa,
                    'astrologer_debited_paisa' => $fromPending + $fromAvailable,
                    'commission_reversed_paisa' => $commissionReversalPaisa,
                    'receivable_paisa' => $receivable,
                ],
            ]);

            // Reduce still-pending earnings for this reference (latest
            // first) by the pending clawback so settlement moves only the
            // un-refunded remainder.
            if ($fromPending > 0 && $referenceType !== null && $referenceId !== null) {
                $remaining = $fromPending;
                $earnings = AstrologerEarning::query()
                    ->where('reference_type', $referenceType)
                    ->where('reference_id', $referenceId)
                    ->where('status', 'pending')
                    ->orderByDesc('id')->lockForUpdate()->get();
                foreach ($earnings as $earning) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $take = min($earning->net_paisa, $remaining);
                    if ($take <= 0) {
                        continue;
                    }
                    $meta = $earning->metadata ?? [];
                    $meta['refunded_net_paisa'] = (int) ($meta['refunded_net_paisa'] ?? 0) + $take;
                    $earning->net_paisa -= $take;
                    $earning->metadata = $meta;
                    if ($earning->net_paisa === 0) {
                        $earning->status = 'refunded';
                    }
                    $earning->save();
                    $remaining -= $take;
                }
            }

            return [
                'journal' => $entry,
                'astrologer_debited_paisa' => $fromPending + $fromAvailable,
                'commission_reversed_paisa' => $commissionReversalPaisa,
                'receivable_paisa' => $receivable,
            ];
        });
    }

    /** Move due pending earnings to available. Returns count settled. */
    public function settleDueEarnings(): int
    {
        $count = 0;
        AstrologerEarning::query()
            ->where('status', 'pending')
            ->where('available_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($earnings) use (&$count) {
                foreach ($earnings as $earning) {
                    DB::transaction(function () use ($earning, &$count) {
                        $locked = AstrologerEarning::query()->whereKey($earning->id)->lockForUpdate()->first();
                        if ($locked->status !== 'pending') {
                            return;
                        }
                        if ($locked->net_paisa > 0) {
                            $wallet = Wallet::query()->whereKey($locked->wallet_id)->firstOrFail();
                            $this->ledger->post([
                                ['account' => '2010', 'wallet' => $wallet, 'bucket' => 'pending', 'debit' => $locked->net_paisa],
                                ['account' => '2010', 'wallet' => $wallet, 'bucket' => 'available', 'credit' => $locked->net_paisa],
                            ], 'settle:'.$locked->uuid, $locked->currency, [
                                'type' => 'settlement', 'description' => 'Earnings settled',
                                'reference_type' => AstrologerEarning::class, 'reference_id' => $locked->id,
                            ]);
                        }
                        $locked->update(['status' => 'available', 'settled_at' => now()]);
                        $count++;
                    });
                }
            });

        return $count;
    }

    /** Admin adjustment (finance.adjust + reason + audit at controller layer). */
    public function adjust(Wallet $wallet, int $signedPaisa, string $reason, string $idempotencyKey, ?User $actor = null): JournalEntry
    {
        if ($signedPaisa === 0) {
            throw new InvalidArgumentException('Adjustment must be non-zero.');
        }
        $amount = abs($signedPaisa);
        $lines = $signedPaisa > 0
            ? [
                ['account' => '5030', 'debit' => $amount, 'memo' => $reason],
                ['account' => $this->liabilityAccount($wallet), 'wallet' => $wallet, 'bucket' => 'available', 'credit' => $amount, 'memo' => $reason],
            ]
            : [
                ['account' => $this->liabilityAccount($wallet), 'wallet' => $wallet, 'bucket' => 'available', 'debit' => $amount, 'memo' => $reason],
                ['account' => '5030', 'credit' => $amount, 'memo' => $reason],
            ];

        return $this->ledger->post($lines, $idempotencyKey, $wallet->currency, [
            'type' => 'adjustment', 'description' => $reason,
            'reference_type' => Wallet::class, 'reference_id' => $wallet->id, 'actor' => $actor,
        ]);
    }

    /** Refund reversal: debit customer available, credit payment clearing. Blocks if spent. */
    public function debitForRefund(Payment $payment, int $amountPaisa, string $idempotencyKey): JournalEntry
    {
        $this->assertPositive($amountPaisa);
        $wallet = $payment->wallet ?? $this->customerWallet($payment->user, $payment->currency);

        // Coin package refunds debit coin liability instead of wallet
        // balance — and must claw the coins back. Final-audit fix:
        // previously the customer kept (and could redeem) the coins AND
        // received the refund. Proportional clawback; blocks when the
        // coins were already redeemed/spent, mirroring the wallet policy.
        if ($payment->purpose === 'coin_package') {
            return DB::transaction(function () use ($payment, $amountPaisa, $idempotencyKey, $wallet) {
                if ($existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first()) {
                    return $existing;
                }
                $purchase = CoinTransaction::query()
                    ->where('idempotency_key', 'coin-purchase:'.$payment->uuid)->first();
                $coinsToClaw = 0;
                if ($purchase && $payment->amount_paisa > 0) {
                    $coinsToClaw = (int) ceil($purchase->coins * $amountPaisa / $payment->amount_paisa);
                }
                $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
                if ($coinsToClaw > 0 && $locked->coin_balance < $coinsToClaw) {
                    throw new InsufficientFundsException('coin');
                }
                $entry = $this->ledger->post([
                    ['account' => '2040', 'debit' => $amountPaisa, 'memo' => 'Coin package refund'],
                    ['account' => '1000', 'credit' => $amountPaisa, 'memo' => 'Refund to provider/manual'],
                ], $idempotencyKey, $payment->currency, [
                    'type' => 'refund', 'description' => 'Coin package refund',
                    'reference_type' => Payment::class, 'reference_id' => $payment->id,
                    'metadata' => ['coins_clawed_back' => $coinsToClaw],
                ]);
                if ($coinsToClaw > 0) {
                    $locked->refresh();
                    $locked->coin_balance -= $coinsToClaw;
                    $locked->save();
                    CoinTransaction::create([
                        'wallet_id' => $locked->id, 'coin_package_id' => $payment->coin_package_id,
                        'payment_id' => $payment->id, 'journal_entry_id' => $entry->id,
                        'type' => 'refund', 'coins' => -$coinsToClaw,
                        'balance_after' => $locked->coin_balance, 'value_paisa' => $amountPaisa,
                        'idempotency_key' => $idempotencyKey.':coins',
                    ]);
                }

                return $entry;
            });
        }

        return $this->ledger->post([
            ['account' => $this->liabilityAccount($wallet), 'wallet' => $wallet, 'bucket' => 'available', 'debit' => $amountPaisa, 'memo' => 'Refund'],
            ['account' => '1000', 'credit' => $amountPaisa, 'memo' => 'Refund to provider/manual'],
        ], $idempotencyKey, $payment->currency, [
            'type' => 'refund', 'description' => 'Wallet refund',
            'reference_type' => Payment::class, 'reference_id' => $payment->id,
        ]);
    }

    private function assertPositive(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be positive paisa.');
        }
    }
}
