<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\LedgerAccount;
use App\Modules\Finance\Models\Wallet;
use App\Modules\Finance\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Immutable double-entry ledger.
 *
 * Every posting: balanced debits = credits > 0, one DB transaction,
 * wallet rows locked in deterministic (id) order, unique idempotency key
 * (duplicate returns the original entry, never double-posts), cached
 * wallet bucket balances updated atomically with the journal.
 *
 * Wallet buckets are liability sub-balances: a credit line increases the
 * bucket, a debit line decreases it. Buckets may never go negative.
 */
class LedgerService
{
    public const BUCKETS = ['available', 'pending', 'reserved', 'promo'];

    /**
     * @param  list<array{account:string|int, wallet?:Wallet|int|null, bucket?:string|null, debit?:int, credit?:int, memo?:string|null}>  $lines
     * @param  array{type?:string, description?:string, reference_type?:string|null, reference_id?:int|null, metadata?:array|null, actor?:User|null}  $options
     */
    public function post(array $lines, string $idempotencyKey, string $currency = 'NPR', array $options = []): JournalEntry
    {
        if ($existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first()) {
            return $existing;
        }

        $this->validateLines($lines);

        try {
            return DB::transaction(function () use ($lines, $idempotencyKey, $currency, $options) {
                // Re-check inside the transaction (concurrent duplicate).
                if ($existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first()) {
                    return $existing;
                }

                $walletIds = collect($lines)->pluck('wallet')
                    ->map(fn ($w) => $w instanceof Wallet ? $w->id : $w)
                    ->filter()->unique()->sort()->values();

                $wallets = Wallet::query()->whereIn('id', $walletIds)->orderBy('id')
                    ->lockForUpdate()->get()->keyBy('id');

                foreach ($wallets as $wallet) {
                    if ($wallet->status === 'closed') {
                        throw new InvalidArgumentException('Wallet is closed.');
                    }
                    if ($wallet->currency !== $currency) {
                        throw new InvalidArgumentException('Wallet currency mismatch.');
                    }
                }

                // Compute bucket deltas and guard against negatives BEFORE writing.
                $deltas = []; // wallet_id => bucket => delta
                foreach ($lines as $line) {
                    $walletRef = $line['wallet'] ?? null;
                    $walletId = $walletRef instanceof Wallet ? $walletRef->id : $walletRef;
                    if ($walletId === null) {
                        continue;
                    }
                    $bucket = $line['bucket'] ?? 'available';
                    $delta = (int) ($line['credit'] ?? 0) - (int) ($line['debit'] ?? 0);
                    $deltas[$walletId][$bucket] = ($deltas[$walletId][$bucket] ?? 0) + $delta;
                }
                foreach ($deltas as $walletId => $buckets) {
                    $wallet = $wallets[$walletId];
                    foreach ($buckets as $bucket => $delta) {
                        if ($wallet->{$bucket.'_paisa'} + $delta < 0) {
                            throw new InsufficientFundsException($bucket);
                        }
                    }
                }

                $entry = JournalEntry::create([
                    'uuid' => (string) Str::uuid(),
                    'reference_type' => $options['reference_type'] ?? null,
                    'reference_id' => $options['reference_id'] ?? null,
                    'description' => $options['description'] ?? ($options['type'] ?? 'journal'),
                    'currency' => $currency,
                    'idempotency_key' => $idempotencyKey,
                    'reversal_of_id' => $options['reversal_of_id'] ?? null,
                    'posted_at' => now(),
                    'created_by' => ($options['actor'] ?? null)?->id ?? auth()->id(),
                    'metadata' => $options['metadata'] ?? null,
                ]);

                foreach ($lines as $line) {
                    $accountId = is_int($line['account'])
                        ? $line['account']
                        : LedgerAccount::query()->where('code', $line['account'])->value('id');
                    if ($accountId === null) {
                        throw new InvalidArgumentException('Unknown ledger account: '.$line['account']);
                    }
                    JournalLine::create([
                        'journal_entry_id' => $entry->id,
                        'ledger_account_id' => $accountId,
                        'wallet_id' => ($line['wallet'] ?? null) instanceof Wallet ? $line['wallet']->id : ($line['wallet'] ?? null),
                        'bucket' => isset($line['wallet']) && $line['wallet'] !== null ? ($line['bucket'] ?? 'available') : null,
                        'debit_paisa' => (int) ($line['debit'] ?? 0),
                        'credit_paisa' => (int) ($line['credit'] ?? 0),
                        'memo' => $line['memo'] ?? null,
                    ]);
                }

                foreach ($deltas as $walletId => $buckets) {
                    $wallet = $wallets[$walletId];
                    foreach ($buckets as $bucket => $delta) {
                        if ($delta === 0) {
                            continue;
                        }
                        $wallet->{$bucket.'_paisa'} += $delta;
                        WalletTransaction::create([
                            'uuid' => (string) Str::uuid(),
                            'wallet_id' => $wallet->id,
                            'journal_entry_id' => $entry->id,
                            'type' => $options['type'] ?? 'journal',
                            'bucket' => $bucket,
                            'direction' => $delta >= 0 ? 'credit' : 'debit',
                            'amount_paisa' => $delta,
                            'balance_after_paisa' => $wallet->{$bucket.'_paisa'},
                            'currency' => $currency,
                            'reference_type' => $options['reference_type'] ?? null,
                            'reference_id' => $options['reference_id'] ?? null,
                            'idempotency_key' => $idempotencyKey,
                            'description' => $options['description'] ?? null,
                            'metadata' => $options['metadata'] ?? null,
                        ]);
                    }
                    $wallet->version++;
                    $wallet->save();
                }

                return $entry->load('lines');
            });
        } catch (QueryException $e) {
            // Unique idempotency race: another process posted first.
            if ($existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }
            throw $e;
        }
    }

    /** Mirror-image reversal. Original entry is never modified. */
    public function reverse(JournalEntry $entry, string $reason, ?User $actor = null): JournalEntry
    {
        $key = 'reversal:'.$entry->uuid;
        if ($existing = JournalEntry::query()->where('idempotency_key', $key)->first()) {
            return $existing;
        }
        $lines = $entry->lines->map(fn (JournalLine $l) => [
            'account' => $l->ledger_account_id,
            'wallet' => $l->wallet_id,
            'bucket' => $l->bucket,
            'debit' => $l->credit_paisa,
            'credit' => $l->debit_paisa,
            'memo' => 'Reversal: '.$reason,
        ])->all();

        return $this->post($lines, $key, $entry->currency, [
            'type' => 'reversal',
            'description' => 'Reversal of '.$entry->uuid.': '.$reason,
            'reference_type' => $entry->reference_type,
            'reference_id' => $entry->reference_id,
            'reversal_of_id' => $entry->id,
            'actor' => $actor,
        ]);
    }

    /**
     * Derived bucket balances from journal lines vs cached wallet columns.
     *
     * @return array{wallet_id:int, ok:bool, buckets:array<string, array{cached:int, derived:int, drift:int}>}
     */
    public function reconcileWallet(Wallet $wallet): array
    {
        $derived = JournalLine::query()
            ->where('wallet_id', $wallet->id)
            ->selectRaw('bucket, SUM(credit_paisa - debit_paisa) as total')
            ->groupBy('bucket')->pluck('total', 'bucket');

        $buckets = [];
        $ok = true;
        foreach (self::BUCKETS as $bucket) {
            $cached = (int) $wallet->{$bucket.'_paisa'};
            $derivedValue = (int) ($derived[$bucket] ?? 0);
            $buckets[$bucket] = ['cached' => $cached, 'derived' => $derivedValue, 'drift' => $cached - $derivedValue];
            $ok = $ok && $cached === $derivedValue;
        }

        return ['wallet_id' => $wallet->id, 'ok' => $ok, 'buckets' => $buckets];
    }

    /** @return list<array> reconciliation for every wallet (drift only flagged in 'ok') */
    public function reconcileAll(): array
    {
        return Wallet::query()->orderBy('id')->get()
            ->map(fn (Wallet $w) => $this->reconcileWallet($w))->all();
    }

    private function validateLines(array $lines): void
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('A journal entry needs at least two lines.');
        }
        $debits = 0;
        $credits = 0;
        foreach ($lines as $line) {
            $debit = (int) ($line['debit'] ?? 0);
            $credit = (int) ($line['credit'] ?? 0);
            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0) || ($debit === 0 && $credit === 0)) {
                throw new InvalidArgumentException('Each line must be a positive debit XOR credit.');
            }
            if (isset($line['bucket']) && $line['bucket'] !== null && ! in_array($line['bucket'], self::BUCKETS, true)) {
                throw new InvalidArgumentException('Unknown wallet bucket.');
            }
            $debits += $debit;
            $credits += $credit;
        }
        if ($debits !== $credits || $debits === 0) {
            throw new InvalidArgumentException("Unbalanced journal entry: debits {$debits} != credits {$credits}.");
        }
    }
}
