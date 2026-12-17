<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Http\Controllers\Api\V1\ApiController;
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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminFinanceApiController extends ApiController
{
    public function __construct(
        private readonly FinanceReportService $reports,
        private readonly PaymentService $payments,
        private readonly WithdrawalService $withdrawals,
        private readonly WalletService $wallets,
        private readonly AuditLogger $audit,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $from = $request->date('from') ?: now()->startOfMonth();
        $to = $request->date('to')?->endOfDay() ?: now()->endOfMonth();

        return $this->success($this->reports->dashboard($from, $to, strtoupper((string) $request->query('currency', 'NPR'))));
    }

    public function transactions(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $page = WalletTransaction::query()
            ->join('wallets', 'wallets.id', '=', 'wallet_transactions.wallet_id')
            ->join('users', 'users.id', '=', 'wallets.user_id')
            ->select('wallet_transactions.*', 'users.name as user_name')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('users.name', 'like', "%{$search}%")
                ->orWhere('users.email', 'like', "%{$search}%")
                ->orWhere('wallet_transactions.type', 'like', "%{$search}%")))
            ->when($request->query('currency'), fn ($q, $c) => $q->where('wallet_transactions.currency', strtoupper($c)))
            ->latest('wallet_transactions.id')
            ->paginate($this->perPage($request));

        return $this->success(['items' => $page->items(), 'pagination' => $this->pagination($page)]);
    }

    public function payments(Request $request): JsonResponse
    {
        $page = Payment::query()->with('user:id,name,email')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('provider'), fn ($q, $p) => $q->where('provider', $p))
            ->latest()->paginate($this->perPage($request));

        return $this->success(['items' => $page->items(), 'pagination' => $this->pagination($page)]);
    }

    public function refund(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
            'manual_reference' => ['nullable', 'string', 'max:128'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);
        try {
            $refund = $this->payments->refund(Payment::where('uuid', $uuid)->firstOrFail(), $data['amount_paisa'], $data['reason'], $request->user(), $data['manual_reference'] ?? null, $data['idempotency_key'] ?? null);
        } catch (\Throwable $e) {
            return $this->error('refund_failed', $e->getMessage(), 422);
        }

        return $this->success($refund->only(['uuid', 'amount_paisa', 'currency', 'status', 'method', 'provider_reference']), null, 201);
    }

    public function verifyManual(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:500']]);
        $payment = $this->payments->verifyManual(Payment::where('uuid', $uuid)->firstOrFail(), $request->user(), (bool) $data['approve'], $data['reason'] ?? null);

        return $this->success($payment->only(['uuid', 'status', 'amount_paisa', 'currency']));
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $page = WithdrawalRequest::query()->with(['user:id,name,email', 'payoutMethod'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate($this->perPage($request));
        $items = collect($page->items())->map(fn (WithdrawalRequest $w) => [
            'uuid' => $w->uuid, 'user' => $w->user->only(['id', 'name', 'email']),
            'amount_paisa' => $w->amount_paisa, 'currency' => $w->currency, 'status' => $w->status,
            'reason' => $w->reason, 'created_at' => $w->created_at,
            'payout_method' => $w->payoutMethod ? [
                'type' => $w->payoutMethod->type, 'masked_account' => $w->payoutMethod->maskedAccount(),
            ] : null,
        ]);

        return $this->success(['items' => $items, 'pagination' => $this->pagination($page)]);
    }

    public function approveWithdrawal(Request $request, string $uuid): JsonResponse
    {
        $w = $this->withdrawals->approve(WithdrawalRequest::where('uuid', $uuid)->firstOrFail(), $request->user());

        return $this->success($w->only(['uuid', 'status']));
    }

    public function rejectWithdrawal(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $w = $this->withdrawals->reject(WithdrawalRequest::where('uuid', $uuid)->firstOrFail(), $request->user(), $data['reason']);

        return $this->success($w->only(['uuid', 'status', 'reason']));
    }

    public function markPaid(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:128']]);
        $w = $this->withdrawals->markPaid(WithdrawalRequest::where('uuid', $uuid)->firstOrFail(), $request->user(), $data['reference']);

        return $this->success($w->only(['uuid', 'status']));
    }

    public function adjust(Request $request): JsonResponse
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
            return $this->error('adjustment_failed', $e->getMessage(), 422);
        }
        $this->audit->log('finance.wallet.adjusted', $wallet, null, [
            'amount_paisa' => $data['amount_paisa'], 'reason' => $data['reason'], 'user_id' => $user->id,
        ], $request->user());

        return $this->success($wallet->fresh()->only(['available_paisa', 'pending_paisa', 'reserved_paisa', 'promo_paisa', 'currency']));
    }

    public function commissionRules(): JsonResponse
    {
        return $this->success(CommissionRule::query()->latest()->get());
    }

    public function storeCommissionRule(Request $request): JsonResponse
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

        return $this->success($rule, null, 201);
    }

    public function packages(): JsonResponse
    {
        return $this->success(CoinPackage::query()->orderBy('sort_order')->get());
    }

    public function storePackage(Request $request): JsonResponse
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

        return $this->success($package, null, 201);
    }

    public function rates(): JsonResponse
    {
        return $this->success(CurrencyExchangeRate::query()->latest('effective_at')->limit(50)->get());
    }

    public function storeRate(Request $request): JsonResponse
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

        return $this->success($rate, null, 201);
    }
}
