<?php

namespace App\Http\Controllers\Web\Finance;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Exceptions\ProviderNotConfiguredException;
use App\Modules\Finance\Models\CoinPackage;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Finance\Services\ProviderConfig;
use App\Modules\Finance\Services\ProviderManager;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly PaymentService $payments,
        private readonly ProviderManager $providers,
        private readonly ProviderConfig $providerConfig,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $wallet = $this->wallets->customerWallet($user);
        $manualConfigured = $this->providers->provider('manual')->configured();

        return Inertia::render('Finance/Wallet', [
            'wallet' => $wallet->only(['available_paisa', 'pending_paisa', 'reserved_paisa', 'promo_paisa', 'coin_balance', 'currency', 'status']),
            'transactions' => $wallet->transactions()->paginate(15)->withQueryString(),
            'payments' => Payment::query()->where('user_id', $user->id)->latest()->limit(20)->get()
                ->map(fn (Payment $p) => [
                    'uuid' => $p->uuid, 'provider' => $p->provider, 'purpose' => $p->purpose,
                    'amount_paisa' => $p->amount_paisa, 'currency' => $p->currency, 'status' => $p->status,
                    'created_at' => $p->created_at, 'invoice_number' => $p->invoice?->number,
                ]),
            'packages' => CoinPackage::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (CoinPackage $p) => [
                    'id' => $p->id, 'slug' => $p->slug, 'name' => $p->localizedName(),
                    'price_paisa' => $p->price_paisa, 'currency' => $p->currency,
                    'coins' => $p->coins, 'bonus_coins' => $p->bonus_coins,
                ]),
            'providers' => $this->providers->catalog(),
            'limits' => [
                'min_recharge_paisa' => (int) $this->settings->get('finance.min_recharge_paisa', 1000),
                'max_recharge_paisa' => (int) $this->settings->get('finance.max_recharge_paisa', 10000000),
                'coin_value_paisa' => (int) $this->settings->get('finance.coin_value_paisa', 100),
            ],
            'manual' => $manualConfigured ? [
                'bank_name' => (string) $this->providerConfig->get('manual', 'bank_name', ''),
                'account_name' => (string) $this->providerConfig->get('manual', 'account_name', ''),
                'account_number' => (string) $this->providerConfig->get('manual', 'account_number', ''),
                'instructions' => (string) $this->providerConfig->get('manual', 'instructions', ''),
            ] : null,
            'pendingManual' => Payment::query()->where('user_id', $user->id)->where('provider', 'manual')
                ->whereIn('status', ['pending', 'awaiting_verification'])->latest()->first()
                ?->only(['uuid', 'amount_paisa', 'currency', 'status']),
        ]);
    }

    public function recharge(Request $request)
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
        } catch (ProviderNotConfiguredException) {
            return back()->withErrors(['provider' => __('app.finance.provider_not_configured')]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['amount_paisa' => $e->getMessage()]);
        }

        if ($initiation['type'] === 'manual') {
            return redirect()->route('wallet.index')->with('success', __('app.finance.manual_instructions_sent'));
        }

        return Inertia::render('Finance/PaymentInitiate', [
            'payment' => $payment->only(['uuid', 'provider', 'amount_paisa', 'currency', 'status']),
            'initiation' => $initiation,
        ]);
    }

    public function manualProof(Request $request, string $uuid)
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:128'],
            'proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $payment = Payment::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->firstOrFail();
        $path = $request->hasFile('proof')
            ? $request->file('proof')->store('payment-proofs/'.$request->user()->id, 'local')
            : null;
        $this->payments->submitManualProof($payment, $data['reference'], $path);

        return back()->with('success', __('app.finance.manual_proof_submitted'));
    }

    public function redeemCoins(Request $request)
    {
        $data = $request->validate([
            'coins' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        try {
            $this->wallets->redeemCoins($this->wallets->customerWallet($request->user()), $data['coins'], $data['idempotency_key']);
        } catch (\Throwable $e) {
            return back()->withErrors(['coins' => $e->getMessage()]);
        }

        return back()->with('success', __('app.finance.coins_redeemed'));
    }

    public function invoice(Request $request, string $number)
    {
        $invoice = Invoice::query()->where('number', $number)
            ->where(fn ($q) => $q->where('user_id', $request->user()->id)
                ->orWhereHas('user', fn ($q) => $q->where('id', $request->user()->id)))
            ->first();
        if ($invoice === null && ! $request->user()->hasPermission('finance.view')) {
            abort(404);
        }
        $invoice ??= Invoice::query()->where('number', $number)->firstOrFail();

        $lines = [
            'ASK ASTRO — '.__('app.finance.invoice'),
            __('app.finance.invoice_number').': '.$invoice->number,
            __('app.finance.date').': '.$invoice->issued_at->toDateTimeString(),
            __('app.finance.customer').': '.($invoice->snapshot['customer_name'] ?? ''),
            __('app.finance.provider').': '.($invoice->snapshot['provider'] ?? ''),
            __('app.finance.amount').': '.$invoice->currency.' '.number_format($invoice->total_paisa / 100, 2),
            __('app.finance.status').': '.$invoice->status,
        ];

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.txt"',
        ]);
    }

    /** Provider browser return. Verification decides; never trust params. */
    public function paymentReturn(Request $request, string $provider)
    {
        abort_unless(in_array($provider, ProviderConfig::PROVIDERS, true), 404);
        try {
            $payment = $this->payments->handleReturn($provider, $request->all());
        } catch (\Throwable) {
            return redirect()->route('wallet.index')->withErrors(['payment' => __('app.finance.payment_not_found')]);
        }

        if (! $request->user() || $payment->user_id !== $request->user()->id) {
            return redirect()->route('login');
        }

        return Inertia::render('Finance/PaymentResult', [
            'payment' => $payment->only(['uuid', 'provider', 'amount_paisa', 'currency', 'status']),
        ]);
    }
}
