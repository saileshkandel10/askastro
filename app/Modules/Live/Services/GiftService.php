<?php

namespace App\Modules\Live\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\Wallet;
use App\Modules\Finance\Services\CommissionService;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Support\Money;
use App\Modules\Live\Events\LiveGiftSent;
use App\Modules\Live\Exceptions\LiveStateException;
use App\Modules\Live\Models\Gift;
use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Models\LiveBan;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Support\LiveConfig;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Virtual gifts. Price always comes from the gifts table (any client
 * price field is ignored by validation), commission from the
 * gifts.commission_percent setting, snapshotted on the transaction.
 * Money moves in one balanced Phase 3 ledger journal mirroring the
 * consultation capture lines:
 *   debit  sender wallet (2000 available / 2020 promo, promo-first)
 *   credit 2010 astrologer pending earnings (net)
 *   credit 4000 platform commission revenue
 * plus an AstrologerEarning (pending settlement) and CommissionRecord,
 * exactly like captureHold(). Idempotent per client key: a duplicate
 * returns the original transaction and never double-charges.
 * Coins are intentionally not a gift currency (wallet paisa only) —
 * coin balances can be redeemed to wallet balance first (Phase 3).
 */
class GiftService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly LedgerService $ledger,
        private readonly CommissionService $commission,
        private readonly SettingsService $settings,
        private readonly LiveConfig $config,
        private readonly LivePresenter $presenter,
        private readonly AuditLogger $audit,
    ) {}

    /** @return list<array<string, mixed>> */
    public function catalog(bool $activeOnly = true): array
    {
        return Gift::query()
            ->when($activeOnly, fn ($q) => $q->active())
            ->when(! $activeOnly, fn ($q) => $q->orderBy('sort_order')->orderBy('price_paisa'))
            ->get()
            ->map(fn (Gift $g) => $this->presenter->gift($g))
            ->all();
    }

    public function send(
        User $sender,
        Gift $gift,
        AstrologerProfile $profile,
        ?LiveSession $session,
        string $idempotencyKey,
    ): GiftTransaction {
        if ($existing = GiftTransaction::query()->where('idempotency_key', $idempotencyKey)->first()) {
            if ($existing->sender_id !== $sender->id) {
                throw ValidationException::withMessages([
                    'idempotency_key' => __('app.gifts.idempotency_conflict'),
                ]);
            }

            return $existing;
        }

        if ($sender->id === $profile->user_id) {
            throw ValidationException::withMessages(['gift_id' => __('app.gifts.self_gift')]);
        }
        if ($profile->status !== 'approved' || ! $profile->is_active) {
            throw ValidationException::withMessages(['astrologer' => __('app.gifts.astrologer_unavailable')]);
        }
        if ($session !== null) {
            if ($session->astrologer_profile_id !== $profile->id) {
                throw ValidationException::withMessages(['live_session_id' => __('app.gifts.session_mismatch')]);
            }
            if (! $session->isLive()) {
                throw new LiveStateException(__('app.live.not_live'));
            }
            $restriction = $this->presenter->activeRestriction($session, $sender);
            if ($restriction?->type === LiveBan::BAN) {
                throw new AuthorizationException(__('app.live.banned_from_room'));
            }
        }

        $astrologerUser = $profile->user()->firstOrFail();

        $txn = DB::transaction(function () use ($sender, $gift, $profile, $session, $idempotencyKey, $astrologerUser) {
            // Re-check inside the transaction (concurrent duplicate).
            if ($existing = GiftTransaction::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first()) {
                return $existing;
            }

            $lockedGift = Gift::query()->whereKey($gift->id)->lockForUpdate()->firstOrFail();
            if (! $lockedGift->is_active) {
                throw ValidationException::withMessages(['gift_id' => __('app.gifts.inactive')]);
            }
            $price = (int) $lockedGift->price_paisa;
            if ($price <= 0) {
                throw ValidationException::withMessages(['gift_id' => __('app.gifts.inactive')]);
            }

            $bps = $this->config->giftCommissionBps();
            $commissionPaisa = Money::percentBps($price, $bps);
            $netPaisa = $price - $commissionPaisa;

            $senderWallet = $this->wallets->customerWallet($sender);
            $lockedSender = Wallet::query()->whereKey($senderWallet->id)->lockForUpdate()->firstOrFail();
            $promoFirst = (bool) $this->settings->get('finance.promo_first', true);
            $promoPart = $promoFirst ? min($lockedSender->promo_paisa, $price) : 0;
            $availablePart = $price - $promoPart;
            if ($lockedSender->available_paisa < $availablePart) {
                throw new InsufficientFundsException('available');
            }
            $earningsWallet = $this->wallets->earningsWallet($astrologerUser, $lockedSender->currency);

            $txn = GiftTransaction::create([
                'uuid' => (string) Str::uuid(),
                'gift_id' => $lockedGift->id,
                'sender_id' => $sender->id,
                'astrologer_profile_id' => $profile->id,
                'live_session_id' => $session?->id,
                'price_snapshot_paisa' => $price,
                'commission_paisa' => $commissionPaisa,
                'astrologer_amount_paisa' => $netPaisa,
                'commission_percent_bps' => $bps,
                'idempotency_key' => $idempotencyKey,
                'status' => 'pending',
            ]);

            $lines = [];
            if ($availablePart > 0) {
                $lines[] = ['account' => '2000', 'wallet' => $lockedSender, 'bucket' => 'available', 'debit' => $availablePart, 'memo' => 'Gift '.$lockedGift->slug];
            }
            if ($promoPart > 0) {
                $lines[] = ['account' => '2020', 'wallet' => $lockedSender, 'bucket' => 'promo', 'debit' => $promoPart, 'memo' => 'Gift '.$lockedGift->slug];
            }
            if ($netPaisa > 0) {
                $lines[] = ['account' => '2010', 'wallet' => $earningsWallet, 'bucket' => 'pending', 'credit' => $netPaisa, 'memo' => 'Gift earnings (pending settlement)'];
            }
            if ($commissionPaisa > 0) {
                $lines[] = ['account' => '4000', 'credit' => $commissionPaisa, 'memo' => 'Gift platform commission'];
            }

            $entry = $this->ledger->post($lines, 'gift:'.$idempotencyKey, $lockedSender->currency, [
                'type' => 'gift',
                'description' => 'Virtual gift '.$lockedGift->slug,
                'reference_type' => GiftTransaction::class,
                'reference_id' => $txn->id,
                'actor' => $sender,
                'metadata' => [
                    'gift_slug' => $lockedGift->slug,
                    'commission_percent_bps' => $bps,
                    'live_session_id' => $session?->id,
                ],
            ]);

            $settlementDays = (int) $this->settings->get('finance.settlement_days', 3);
            $earning = AstrologerEarning::create([
                'uuid' => (string) Str::uuid(),
                'astrologer_profile_id' => $profile->id,
                'wallet_id' => $earningsWallet->id,
                'reference_type' => GiftTransaction::class,
                'reference_id' => $txn->id,
                'service' => 'gift',
                'gross_paisa' => $price,
                'commission_paisa' => $commissionPaisa,
                'net_paisa' => $netPaisa,
                'currency' => $lockedSender->currency,
                'status' => 'pending',
                'available_at' => now()->addDays($settlementDays),
                'journal_entry_id' => $entry->id,
                'idempotency_key' => 'gift-earning:'.$idempotencyKey,
            ]);
            $this->commission->record([
                'rule' => null,
                'scope' => 'gift_settings',
                'percent_bps' => $bps,
                'commission_paisa' => $commissionPaisa,
                'net_paisa' => $netPaisa,
                'snapshot' => [
                    'scope' => 'gift_settings', 'rule_id' => null, 'rule_name' => null,
                    'percent_bps' => $bps, 'fixed_paisa' => null,
                    'min_paisa' => null, 'max_paisa' => null,
                    'gross_paisa' => $price, 'commission_paisa' => $commissionPaisa,
                    'net_paisa' => $netPaisa, 'rounding' => 'half_up',
                    'resolved_at' => now()->toIso8601String(),
                ],
            ], $earning->id, $profile->id, 'gift', $lockedSender->currency, $entry->id);

            $txn->update([
                'status' => 'completed',
                'journal_entry_id' => $entry->id,
                'astrologer_earning_id' => $earning->id,
            ]);

            return $txn->refresh();
        });

        if ($session !== null && $txn->status === 'completed') {
            try {
                event(new LiveGiftSent($txn));
            } catch (\Throwable $e) {
                Log::warning('Live gift broadcast failed', ['error' => $e->getMessage()]);
            }
        }

        return $txn;
    }

    /**
     * Recent gifts for the room overlay / polling payload.
     *
     * @return list<array<string, mixed>>
     */
    public function recentForSession(LiveSession $session, ?int $afterId = null, int $limit = 20): array
    {
        return GiftTransaction::query()
            ->with(['gift', 'sender', 'astrologerProfile'])
            ->where('live_session_id', $session->id)
            ->where('status', 'completed')
            ->when($afterId !== null, fn ($q) => $q->where('id', '>', $afterId))
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 50)))
            ->get()
            ->reverse()
            ->values()
            ->map(fn (GiftTransaction $t) => $this->presenter->giftTransaction($t))
            ->all();
    }

    // ---- Admin catalog management (audited) ----

    /** @param array<string, mixed> $data validated input */
    public function createGift(User $actor, array $data): Gift
    {
        $gift = Gift::create($data);
        $this->audit->log('gifts.created', $gift, ['new' => $data], actor: $actor);

        return $gift;
    }

    /** @param array<string, mixed> $data validated input */
    public function updateGift(User $actor, Gift $gift, array $data): Gift
    {
        $old = $gift->only(array_keys($data));
        $gift->update($data);
        $this->audit->log('gifts.updated', $gift, ['old' => $old, 'new' => $data], actor: $actor);

        return $gift->refresh();
    }

    /** Gifts with transactions are deactivated, never deleted (history integrity). */
    public function deleteGift(User $actor, Gift $gift): string
    {
        if ($gift->transactions()->exists()) {
            $gift->update(['is_active' => false]);
            $this->audit->log('gifts.deactivated', $gift, actor: $actor);

            return 'deactivated';
        }
        $this->audit->log('gifts.deleted', $gift, ['old' => $gift->toArray()], actor: $actor);
        $gift->delete();

        return 'deleted';
    }

    public function updateCommissionPercent(User $actor, float $percent): float
    {
        $percent = max(0.0, min(100.0, $percent));
        $this->settings->set('gifts.commission_percent', $percent, $actor);
        $this->audit->log('gifts.commission_updated', null, ['new' => ['percent' => $percent]], actor: $actor);

        return $percent;
    }

    /** @return array<string, int> */
    public function reportTotals(): array
    {
        $completed = GiftTransaction::query()->where('status', 'completed');

        return [
            'transactions' => (clone $completed)->count(),
            'gross_paisa' => (int) (clone $completed)->sum('price_snapshot_paisa'),
            'commission_paisa' => (int) (clone $completed)->sum('commission_paisa'),
            'astrologer_paisa' => (int) (clone $completed)->sum('astrologer_amount_paisa'),
        ];
    }
}
