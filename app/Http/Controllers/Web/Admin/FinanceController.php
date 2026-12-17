<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Models\CoinPackage;
use App\Modules\Finance\Models\CommissionRule;
use App\Modules\Finance\Models\CurrencyExchangeRate;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\WalletTransaction;
use App\Modules\Finance\Models\WithdrawalRequest;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Services\WithdrawalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    public function __construct(
        private readonly FinanceReportService $reports,
        private readonly PaymentService $payments,
        private readonly WithdrawalService $withdrawals,
        private readonly WalletService $wallets,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        $from = $request->date('from') ?: now()->startOfMonth();
        $to = $request->date('to')?->endOfDay() ?: now()->endOfMonth();
        $currency = strtoupper((string) $request->query('currency', 'NPR'));
        $search = trim((string) $request->query('search', ''));

        $transactions = WalletTransaction::query()
            ->join('wallets', 'wallets.id', '=', 'wallet_transactions.wallet_id')
            ->join('users', 'users.id', '=', 'wallets.user_id')
            ->select('wallet_transactions.*', 'users.name as user_name')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('users.name', 'like', "%{$search}%")
                ->orWhere('users.email', 'like', "%{$search}%")
                ->orWhere('wallet_transactions.type', 'like', "%{$search}%")
                ->orWhere('wallet_transactions.description', 'like', "%{$search}%")))
            ->where('wallet_transactions.currency', $currency)
            ->latest('wallet_transactions.id')
            ->paginate(20)->withQueryString();

        return Inertia::render('Admin/Finance/Dashboard', [
            'report' => $this->reports->dashboard($from, $to, $currency),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'currency' => $currency, 'search' => $search],
            'transactions' => $transactions,
            'withdrawals' => WithdrawalRequest::query()->with(['user', 'payoutMethod'])->latest()->limit(50)->get()
                ->map(fn (WithdrawalRequest $w) => [
                    'uuid' => $w->uuid, 'user_name' => $w->user->name, 'amount_paisa' => $w->amount_paisa,
                    'currency' => $w->currency, 'status' => $w->status, 'created_at' => $w->created_at,
                    'payout_method_type' => $w->payoutMethod?->type,
                    'masked_account' => $w->payoutMethod?->maskedAccount(),
                ]),
            'payments' => Payment::query()->with('user')->latest()->limit(50)->get()
                ->map(fn (Payment $p) => [
                    'uuid' => $p->uuid, 'user_name' => $p->user->name, 'provider' => $p->provider,
                    'purpose' => $p->purpose, 'amount_paisa' => $p->amount_paisa, 'currency' => $p->currency,
                    'status' => $p->status, 'created_at' => $p->created_at,
                    'manual_reference' => $p->manual_reference, 'has_proof' => (bool) $p->proof_path,
                ]),
            'commissionRules' => CommissionRule::query()->latest()->get(),
            'packages' => CoinPackage::query()->orderBy('sort_order')->get(),
            'rates' => CurrencyExchangeRate::query()->latest('effective_at')->limit(30)->get(),
        ]);
    }

    public function approveWithdrawal(Request $request, string $uuid)
    {
        $this->withdrawals->approve(WithdrawalRequest::where('uuid', $uuid)->firstOrFail(), $request->user());

        return back()->with('success', __('app.finance.withdrawal_approved'));
    }

    public function rejectWithdrawal(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->withdrawals->reject(WithdrawalRequest::where('uuid', $uuid)->firstOrFail(), $request->user(), $data['reason']);

        return back()->with('success', __('app.finance.withdrawal_rejected'));
    }

    public function markPaid(Request $request, string $uuid)
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:128']]);
        $this->withdrawals->markPaid(WithdrawalRequest::where('uuid', $uuid)->firstOrFail(), $request->user(), $data['reference']);

        return back()->with('success', __('app.finance.withdrawal_paid'));
    }

    public function refund(Request $request, string $uuid)
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
            'manual_reference' => ['nullable', 'string', 'max:128'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);
        try {
            $this->payments->refund(
                Payment::where('uuid', $uuid)->firstOrFail(),
                $data['amount_paisa'], $data['reason'], $request->user(), $data['manual_reference'] ?? null, $data['idempotency_key'] ?? null,
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['amount_paisa' => $e->getMessage()]);
        }

        return back()->with('success', __('app.finance.refund_issued'));
    }

    public function verifyManual(Request $request, string $uuid)
    {
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $this->payments->verifyManual(
            Payment::where('uuid', $uuid)->firstOrFail(),
            $request->user(), (bool) $data['approve'], $data['reason'] ?? null,
        );

        return back()->with('success', __('app.finance.manual_verified'));
    }

    public function manualProof(Request $request, string $uuid)
    {
        $payment = Payment::where('uuid', $uuid)->firstOrFail();
        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);
        $this->audit->log('finance.payment.proof_viewed', $payment, null, null, $request->user());

        return Storage::disk('local')->download($payment->proof_path);
    }

    public function adjust(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'amount_paisa' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
            'wallet_type' => ['nullable', 'in:customer,astrologer_earnings'],
        ]);
        $user = User::findOrFail($data['user_id']);
        $wallet = $this->wallets->walletFor($user, $data['wallet_type'] ?? 'customer');
        try {
            $this->wallets->adjust($wallet, $data['amount_paisa'], $data['reason'], 'admin-adjust:'.Str::uuid(), $request->user());
        } catch (\Throwable $e) {
            return back()->withErrors(['amount_paisa' => $e->getMessage()]);
        }
        $this->audit->log('finance.wallet.adjusted', $wallet, null, [
            'amount_paisa' => $data['amount_paisa'], 'reason' => $data['reason'], 'user_id' => $user->id,
        ], $request->user());

        return back()->with('success', __('app.finance.adjustment_done'));
    }

    public function storeCommissionRule(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'scope' => ['required', 'in:global,astrologer,service,promotional'],
            'service' => ['nullable', 'in:chat,audio,video'],
            'astrologer_profile_id' => ['nullable', 'integer', 'exists:astrologer_profiles,id'],
            'percent_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'fixed_paisa' => ['nullable', 'integer', 'min:0'],
            'min_paisa' => ['nullable', 'integer', 'min:0'],
            'max_paisa' => ['nullable', 'integer', 'min:0'],
            'priority' => ['nullable', 'integer'],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $rule = CommissionRule::create(array_merge($data, ['is_active' => $data['is_active'] ?? true]));
        $this->audit->log('finance.commission_rule.created', $rule, null, $data, $request->user());

        return back()->with('success', __('app.finance.saved'));
    }

    public function destroyCommissionRule(Request $request, CommissionRule $rule)
    {
        $rule->update(['is_active' => false]);
        $this->audit->log('finance.commission_rule.deactivated', $rule, null, null, $request->user());

        return back()->with('success', __('app.finance.saved'));
    }

    public function storePackage(Request $request)
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:64', 'unique:coin_packages,slug'],
            'name_en' => ['required', 'string', 'max:128'],
            'name_ne' => ['nullable', 'string', 'max:128'],
            'name_hi' => ['nullable', 'string', 'max:128'],
            'price_paisa' => ['required', 'integer', 'min:1'],
            'currency' => ['nullable', 'string', 'size:3'],
            'coins' => ['required', 'integer', 'min:1'],
            'bonus_coins' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $package = CoinPackage::create(array_merge($data, [
            'currency' => strtoupper($data['currency'] ?? 'NPR'),
            'bonus_coins' => $data['bonus_coins'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]));
        $this->audit->log('finance.coin_package.created', $package, null, $data, $request->user());

        return back()->with('success', __('app.finance.saved'));
    }

    public function destroyPackage(Request $request, CoinPackage $package)
    {
        $package->update(['is_active' => false]);
        $this->audit->log('finance.coin_package.deactivated', $package, null, null, $request->user());

        return back()->with('success', __('app.finance.saved'));
    }

    public function storeRate(Request $request)
    {
        $data = $request->validate([
            'base_currency' => ['required', 'string', 'size:3'],
            'quote_currency' => ['required', 'string', 'size:3'],
            'rate' => ['required', 'string', 'regex:/^\d+(\.\d+)?$/'],
            'source' => ['nullable', 'string', 'max:128'],
            'effective_at' => ['nullable', 'date'],
        ]);
        $rate = CurrencyExchangeRate::create([
            'base_currency' => strtoupper($data['base_currency']),
            'quote_currency' => strtoupper($data['quote_currency']),
            'rate' => $data['rate'],
            'source' => $data['source'] ?? 'manual',
            'effective_at' => $data['effective_at'] ?? now(),
            'created_by' => $request->user()->id,
        ]);
        $this->audit->log('finance.fx_rate.created', $rate, null, $data, $request->user());

        return back()->with('success', __('app.finance.saved'));
    }

    public function exportTransactions(Request $request)
    {
        return $this->csv('wallet-transactions.csv',
            ['id', 'created_at', 'user', 'wallet_id', 'type', 'bucket', 'amount_paisa', 'balance_after_paisa', 'currency', 'description'],
            WalletTransaction::query()->join('wallets', 'wallets.id', '=', 'wallet_transactions.wallet_id')
                ->join('users', 'users.id', '=', 'wallets.user_id')
                ->select('wallet_transactions.*', 'users.name as user_name')
                ->when($request->date('from'), fn ($q, $d) => $q->where('wallet_transactions.created_at', '>=', $d))
                ->when($request->date('to'), fn ($q, $d) => $q->where('wallet_transactions.created_at', '<=', $d->endOfDay()))
                ->when($request->query('currency'), fn ($q, $c) => $q->where('wallet_transactions.currency', strtoupper($c)))
                ->orderBy('wallet_transactions.id')
                ->cursor()
                ->map(fn ($t) => [$t->id, $t->created_at, $t->user_name, $t->wallet_id, $t->type, $t->bucket, $t->amount_paisa, $t->balance_after_paisa, $t->currency, $t->description]));
    }

    public function exportWithdrawals(Request $request)
    {
        return $this->csv('withdrawals.csv',
            ['uuid', 'created_at', 'user', 'amount_paisa', 'currency', 'status', 'payout_method', 'reason'],
            WithdrawalRequest::query()->with(['user', 'payoutMethod'])->orderBy('id')->cursor()
                ->map(fn (WithdrawalRequest $w) => [$w->uuid, $w->created_at, $w->user->name, $w->amount_paisa, $w->currency, $w->status, $w->payoutMethod?->type, $w->reason]));
    }

    private function csv(string $filename, array $header, iterable $rows)
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
