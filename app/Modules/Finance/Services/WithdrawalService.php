<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use App\Modules\Finance\Models\PayoutTransaction;
use App\Modules\Finance\Models\Wallet;
use App\Modules\Finance\Models\WithdrawalRequest;
use App\Modules\Finance\Notifications\FinanceNotification;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Withdrawals: available -> reserved on request (pending/reserved funds
 * can never be withdrawn), reject releases, mark-paid pays out of
 * reserved to bank with a recorded reference. Every step journalled.
 */
class WithdrawalService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function request(User $user, int $amountPaisa, ?int $payoutMethodId, string $idempotencyKey, string $currency = 'NPR'): WithdrawalRequest
    {
        if ($existing = WithdrawalRequest::query()->where('idempotency_key', $idempotencyKey)->first()) {
            // Final-audit fix: never return another user's withdrawal.
            if ($existing->user_id !== $user->id) {
                throw new InvalidArgumentException('Idempotency key already used.');
            }

            return $existing;
        }
        $min = (int) $this->settings->get('finance.min_withdrawal_paisa', 50000);
        if ($amountPaisa < $min) {
            throw new InvalidArgumentException("Minimum withdrawal is {$min} paisa.");
        }
        $method = $payoutMethodId
            ? AstrologerPayoutMethod::query()->where('user_id', $user->id)->where('is_active', true)->findOrFail($payoutMethodId)
            : AstrologerPayoutMethod::query()->where('user_id', $user->id)->where('is_active', true)->orderByDesc('is_default')->first();
        if ($method === null) {
            throw new InvalidArgumentException('Add a payout method before requesting a withdrawal.');
        }

        return DB::transaction(function () use ($user, $amountPaisa, $method, $idempotencyKey, $currency) {
            $wallet = $this->wallets->earningsWallet($user, $currency);
            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->first();
            if ($locked->available_paisa < $amountPaisa) {
                throw new InsufficientFundsException('available');
            }
            $entry = $this->ledger->post([
                ['account' => '2010', 'wallet' => $locked, 'bucket' => 'available', 'debit' => $amountPaisa],
                ['account' => '2010', 'wallet' => $locked, 'bucket' => 'reserved', 'credit' => $amountPaisa],
            ], 'withdrawal-reserve:'.$idempotencyKey, $currency, [
                'type' => 'withdrawal_reserve', 'description' => 'Withdrawal requested',
                'reference_type' => User::class, 'reference_id' => $user->id,
            ]);

            return WithdrawalRequest::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user->id,
                'wallet_id' => $locked->id,
                'payout_method_id' => $method->id,
                'amount_paisa' => $amountPaisa,
                'currency' => $currency,
                'status' => 'pending',
                'idempotency_key' => $idempotencyKey,
                'journal_entry_id' => $entry->id,
            ]);
        });
    }

    public function approve(WithdrawalRequest $request, User $admin): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $admin) {
            $locked = WithdrawalRequest::query()->whereKey($request->id)->lockForUpdate()->first();
            if ($locked->status !== 'pending') {
                throw new InvalidArgumentException('Only pending withdrawals can be approved.');
            }
            $locked->update(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $this->audit->log('finance.withdrawal.approved', $locked, null, ['amount_paisa' => $locked->amount_paisa], $admin);

            return $locked;
        });
    }

    public function reject(WithdrawalRequest $request, User $admin, string $reason): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $admin, $reason) {
            $locked = WithdrawalRequest::query()->whereKey($request->id)->lockForUpdate()->first();
            if (! in_array($locked->status, ['pending', 'approved'], true)) {
                throw new InvalidArgumentException('Withdrawal cannot be rejected in its current state.');
            }
            $wallet = Wallet::query()->whereKey($locked->wallet_id)->firstOrFail();
            $this->ledger->post([
                ['account' => '2010', 'wallet' => $wallet, 'bucket' => 'reserved', 'debit' => $locked->amount_paisa],
                ['account' => '2010', 'wallet' => $wallet, 'bucket' => 'available', 'credit' => $locked->amount_paisa],
            ], 'withdrawal-release:'.$locked->uuid, $locked->currency, [
                'type' => 'withdrawal_release', 'description' => 'Withdrawal rejected: '.$reason,
                'reference_type' => WithdrawalRequest::class, 'reference_id' => $locked->id, 'actor' => $admin,
            ]);
            $locked->update(['status' => 'rejected', 'reason' => $reason, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $this->audit->log('finance.withdrawal.rejected', $locked, null, ['reason' => $reason], $admin);
            $locked->user->notify(new FinanceNotification('withdrawal_rejected', $locked->amount_paisa, $locked->currency));

            return $locked;
        });
    }

    public function markPaid(WithdrawalRequest $request, User $admin, string $reference, ?string $method = null): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $admin, $reference, $method) {
            $locked = WithdrawalRequest::query()->whereKey($request->id)->lockForUpdate()->first();
            if ($locked->status === 'paid') {
                return $locked;
            }
            if (! in_array($locked->status, ['pending', 'approved'], true)) {
                throw new InvalidArgumentException('Withdrawal cannot be paid in its current state.');
            }
            if (trim($reference) === '') {
                throw new InvalidArgumentException('Payout reference is required.');
            }
            $wallet = Wallet::query()->whereKey($locked->wallet_id)->firstOrFail();
            $entry = $this->ledger->post([
                ['account' => '2010', 'wallet' => $wallet, 'bucket' => 'reserved', 'debit' => $locked->amount_paisa],
                ['account' => '1010', 'credit' => $locked->amount_paisa, 'memo' => 'Payout '.$reference],
            ], 'withdrawal-paid:'.$locked->uuid, $locked->currency, [
                'type' => 'payout', 'description' => 'Withdrawal paid '.$reference,
                'reference_type' => WithdrawalRequest::class, 'reference_id' => $locked->id, 'actor' => $admin,
            ]);
            PayoutTransaction::create([
                'withdrawal_request_id' => $locked->id,
                'amount_paisa' => $locked->amount_paisa,
                'currency' => $locked->currency,
                'method' => $method ?: ($locked->payoutMethod?->type ?? 'bank'),
                'reference' => $reference,
                'journal_entry_id' => $entry->id,
                'recorded_by' => $admin->id,
                'paid_at' => now(),
            ]);
            $locked->update(['status' => 'paid', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $this->audit->log('finance.withdrawal.paid', $locked, null, ['reference' => $reference, 'amount_paisa' => $locked->amount_paisa], $admin);
            $locked->user->notify(new FinanceNotification('withdrawal_paid', $locked->amount_paisa, $locked->currency));

            return $locked;
        });
    }
}
