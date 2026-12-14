<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\CommissionRecord;
use App\Modules\Finance\Models\CurrencyExchangeRate;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\PaymentRefund;
use App\Modules\Finance\Models\Wallet;
use App\Modules\Finance\Models\WithdrawalRequest;
use App\Modules\Finance\Support\Money;
use Carbon\CarbonInterface;

class FinanceReportService
{
    public function __construct(private readonly LedgerService $ledger) {}

    public function dashboard(?CarbonInterface $from = null, ?CarbonInterface $to = null, string $currency = 'NPR'): array
    {
        $from ??= now()->startOfMonth();
        $to ??= now()->endOfMonth();

        $payments = Payment::query()->where('currency', $currency)->whereBetween('created_at', [$from, $to]);
        $completed = (clone $payments)->whereIn('status', ['completed', 'refunded', 'partially_refunded']);

        return [
            'currency' => $currency,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'total_recharge_paisa' => (int) (clone $completed)->sum('amount_paisa'),
            'recharge_count' => (clone $completed)->count(),
            'consultation_revenue_paisa' => (int) AstrologerEarning::query()->where('currency', $currency)
                ->whereBetween('created_at', [$from, $to])->sum('gross_paisa'),
            'platform_commission_paisa' => (int) CommissionRecord::query()->where('currency', $currency)
                ->whereBetween('created_at', [$from, $to])->sum('commission_paisa'),
            'astrologer_payable_paisa' => (int) Wallet::query()->where('type', 'astrologer_earnings')->where('currency', $currency)
                ->sum(\DB::raw('available_paisa + pending_paisa + reserved_paisa')),
            'customer_wallet_liability_paisa' => (int) Wallet::query()->where('type', 'customer')->where('currency', $currency)
                ->sum(\DB::raw('available_paisa + reserved_paisa + promo_paisa')),
            'pending_withdrawals_paisa' => (int) WithdrawalRequest::query()->where('currency', $currency)
                ->whereIn('status', ['pending', 'approved'])->sum('amount_paisa'),
            'pending_withdrawals_count' => WithdrawalRequest::query()->where('currency', $currency)
                ->whereIn('status', ['pending', 'approved'])->count(),
            'refunds_paisa' => (int) PaymentRefund::query()->where('currency', $currency)
                ->whereIn('status', ['completed', 'manual_recorded'])->whereBetween('created_at', [$from, $to])->sum('amount_paisa'),
            'payment_failures' => (clone $payments)->whereIn('status', ['failed', 'expired', 'cancelled'])->count(),
            'payments_by_provider' => Payment::query()->where('currency', $currency)->whereBetween('created_at', [$from, $to])
                ->selectRaw('provider, status, COUNT(*) as total, SUM(amount_paisa) as amount')
                ->groupBy('provider', 'status')->get()
                ->map(fn ($r) => ['provider' => $r->provider, 'status' => $r->status, 'total' => (int) $r->total, 'amount_paisa' => (int) $r->amount])
                ->all(),
            'reconciliation' => $this->reconciliationSummary(),
        ];
    }

    public function reconciliationSummary(): array
    {
        $results = $this->ledger->reconcileAll();
        $drifted = array_filter($results, fn ($r) => ! $r['ok']);

        // Trial balance: total debits must equal total credits.
        $debits = (int) JournalLine::query()->sum('debit_paisa');
        $credits = (int) JournalLine::query()->sum('credit_paisa');

        return [
            'wallets_checked' => count($results),
            'wallets_drifted' => count($drifted),
            'drift' => array_values($drifted),
            'trial_balance_debits_paisa' => $debits,
            'trial_balance_credits_paisa' => $credits,
            'trial_balance_ok' => $debits === $credits,
        ];
    }

    /** Convert using the latest effective rate; throws when no rate exists. */
    public function convert(int $amountPaisa, string $fromCurrency, string $toCurrency): int
    {
        if ($fromCurrency === $toCurrency) {
            return $amountPaisa;
        }
        $rate = CurrencyExchangeRate::query()
            ->where('base_currency', $fromCurrency)->where('quote_currency', $toCurrency)
            ->where('effective_at', '<=', now())->latest('effective_at')->first();
        if ($rate !== null) {
            return Money::convert($amountPaisa, $rate->rate);
        }
        $inverse = CurrencyExchangeRate::query()
            ->where('base_currency', $toCurrency)->where('quote_currency', $fromCurrency)
            ->where('effective_at', '<=', now())->latest('effective_at')->first();
        if ($inverse !== null) {
            $invRate = bcdiv('1', $inverse->rate, 10);

            return Money::convert($amountPaisa, $invRate);
        }
        throw new \RuntimeException("No exchange rate {$fromCurrency}->{$toCurrency} configured.");
    }
}
