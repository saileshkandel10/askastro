<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Finance\Exceptions\ProviderNotConfiguredException;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use App\Modules\Finance\Models\CoinPackage;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\WithdrawalRequest;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Finance\Services\ProviderManager;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceApiController extends ApiController
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly PaymentService $payments,
        private readonly WithdrawalService $withdrawals,
        private readonly ProviderManager $providers,
    ) {}

    public function wallet(Request $request): JsonResponse
    {
        $wallet = $this->wallets->customerWallet($request->user());

        return $this->success([
            'wallet' => $wallet->only(['available_paisa', 'pending_paisa', 'reserved_paisa', 'promo_paisa', 'coin_balance', 'currency', 'status']),
            'providers' => $this->providers->catalog(),
            'packages' => CoinPackage::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (CoinPackage $p) => [
                    'id' => $p->id, 'slug' => $p->slug, 'name' => $p->localizedName(),
                    'price_paisa' => $p->price_paisa, 'currency' => $p->currency,
                    'coins' => $p->coins, 'bonus_coins' => $p->bonus_coins,
                ]),
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $wallet = $this->wallets->customerWallet($request->user());
        $page = $wallet->transactions()->paginate($this->perPage($request));

        return $this->success(['items' => $page->items(), 'pagination' => $this->pagination($page)]);
    }

    public function recharge(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', 'in:esewa,khalti,fonepay,connectips,manual,stripe'],
            'amount_paisa' => ['nullable', 'integer', 'min:1'],
            'coin_package_id' => ['nullable', 'integer', 'exists:coin_packages,id'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        try {
            ['payment' => $payment, 'initiation' => $initiation] = $this->payments->initiate(
                $request->user(), $data['provider'], $data['amount_paisa'] ?? null,
                $data['coin_package_id'] ?? null, $data['idempotency_key'],
            );
        } catch (ProviderNotConfiguredException $e) {
            return $this->error('provider_not_configured', $e->getMessage(), 503);
        } catch (\InvalidArgumentException $e) {
            return $this->error('validation', $e->getMessage(), 422);
        }

        return $this->success([
            'payment' => $payment->only(['uuid', 'provider', 'purpose', 'amount_paisa', 'currency', 'status']),
            'initiation' => $initiation,
        ], null, 201);
    }

    public function payment(Request $request, string $uuid): JsonResponse
    {
        $payment = Payment::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->firstOrFail();

        return $this->success($payment->only(['uuid', 'provider', 'purpose', 'amount_paisa', 'currency', 'status', 'created_at', 'completed_at']));
    }

    public function manualProof(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:128'],
            'proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $payment = Payment::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->firstOrFail();
        $path = $request->hasFile('proof')
            ? $request->file('proof')->store('payment-proofs/'.$request->user()->id, 'local')
            : null;

        return $this->success($this->payments->submitManualProof($payment, $data['reference'], $path)
            ->only(['uuid', 'status', 'manual_reference']));
    }

    public function redeemCoins(Request $request): JsonResponse
    {
        $data = $request->validate([
            'coins' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        try {
            $this->wallets->redeemCoins($this->wallets->customerWallet($request->user()), $data['coins'], $data['idempotency_key']);
        } catch (\Throwable $e) {
            return $this->error('insufficient_funds', $e->getMessage(), 422);
        }

        return $this->success($this->wallets->customerWallet($request->user())->fresh()
            ->only(['available_paisa', 'coin_balance', 'currency']));
    }

    public function earnings(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('astrologer'), 403);
        $wallet = $this->wallets->earningsWallet($request->user());
        $page = AstrologerEarning::query()->where('wallet_id', $wallet->id)->latest()->paginate($this->perPage($request));

        return $this->success([
            'wallet' => $wallet->only(['available_paisa', 'pending_paisa', 'reserved_paisa', 'currency', 'status']),
            'earnings' => $page->items(),
            'pagination' => $this->pagination($page),
            'withdrawals' => WithdrawalRequest::query()->where('user_id', $request->user()->id)->latest()->limit(30)->get()
                ->map(fn (WithdrawalRequest $w) => $w->only(['uuid', 'amount_paisa', 'currency', 'status', 'reason', 'created_at'])),
            'payout_methods' => AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->where('is_active', true)->get()
                ->map(fn (AstrologerPayoutMethod $m) => [
                    'id' => $m->id, 'type' => $m->type, 'account_name' => $m->account_name,
                    'masked_account' => $m->maskedAccount(), 'bank_name' => $m->bank_name, 'is_default' => $m->is_default,
                ]),
        ]);
    }

    public function storePayoutMethod(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('astrologer'), 403);
        $data = $request->validate([
            'type' => ['required', 'in:bank,esewa,khalti,fonepay'],
            'account_name' => ['required', 'string', 'max:128'],
            'account_number' => ['required', 'string', 'max:64'],
            'bank_name' => ['nullable', 'string', 'max:128'],
            'branch' => ['nullable', 'string', 'max:128'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        if (! empty($data['is_default'])) {
            AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->update(['is_default' => false]);
        }
        $method = AstrologerPayoutMethod::create(array_merge($data, ['user_id' => $request->user()->id, 'is_active' => true]));

        return $this->success([
            'id' => $method->id, 'type' => $method->type, 'account_name' => $method->account_name,
            'masked_account' => $method->maskedAccount(), 'is_default' => $method->is_default,
        ], null, 201);
    }

    public function withdraw(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('astrologer'), 403);
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'payout_method_id' => ['nullable', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        try {
            $withdrawal = $this->withdrawals->request($request->user(), $data['amount_paisa'], $data['payout_method_id'] ?? null, $data['idempotency_key']);
        } catch (\Throwable $e) {
            return $this->error('withdrawal_rejected', $e->getMessage(), 422);
        }

        return $this->success($withdrawal->only(['uuid', 'amount_paisa', 'currency', 'status']), null, 201);
    }

    /** Signed provider webhook (Stripe). Duplicate deliveries are no-ops. */
    public function webhook(Request $request, string $provider): JsonResponse
    {
        abort_unless(in_array($provider, ['stripe'], true), 404);
        $result = $this->payments->handleWebhook($provider, $request);
        if (! empty($result['invalid_signature'])) {
            return $this->error('invalid_signature', 'Webhook signature verification failed.', 400);
        }

        return $this->success(['received' => true, 'duplicate' => $result['duplicate']]);
    }
}
