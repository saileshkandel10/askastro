<?php

use App\Models\User;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Providers\EsewaProvider;
use App\Modules\Finance\Providers\FonepayProvider;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\FinanceSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(FinanceSeeder::class);
    $this->payments = app(PaymentService::class);
    $this->wallets = app(WalletService::class);
    $this->settings = app(SettingsService::class);
});

function enableProvider(string $provider): void
{
    app(SettingsService::class)->set("finance.provider.{$provider}.enabled", true);
}

test('provider not configured returns honest 503 via API and no payment is credited', function () {
    $user = User::factory()->create();
    $user->assignRole('customer');
    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/wallet/recharge', [
            'provider' => 'khalti', 'amount_paisa' => 50000, 'idempotency_key' => 'k-503',
        ])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'provider_not_configured');
    expect(Payment::count())->toBe(0);
});

test('esewa signature vector and return verification credits exactly once', function () {
    // Published sandbox test vector.
    expect(EsewaProvider::sign(
        ['total_amount' => '110', 'transaction_uuid' => 'ab14a8f2b02c3', 'product_code' => 'EPAYTEST'],
        ['total_amount', 'transaction_uuid', 'product_code'],
        '8gBm/:&EnhH.1/q',
    ))->toBe('0Gh9pc1fiZDZH7OKOBdn42QMx8drH7tOeMPdRQhI83g=');

    enableProvider('esewa');
    $user = User::factory()->create();
    $user->assignRole('customer');

    Http::fake([
        'rc.esewa.com.np/*' => Http::response([
            'product_code' => 'EPAYTEST', 'status' => 'COMPLETE',
            'total_amount' => 500, 'ref_id' => 'ESEWA-REF-1',
        ]),
    ]);

    ['payment' => $payment, 'initiation' => $initiation] = $this->payments->initiate($user, 'esewa', 50000, null, 'esewa-1');
    expect($initiation['type'])->toBe('form')
        ->and($initiation['fields']['signature'])->not->toBeEmpty();

    $payload = [
        'transaction_code' => 'ESEWA-REF-1', 'status' => 'COMPLETE',
        'total_amount' => '500', 'transaction_uuid' => $payment->uuid,
        'product_code' => 'EPAYTEST',
        'signed_field_names' => 'transaction_code,status,total_amount,transaction_uuid,product_code',
    ];
    $payload['signature'] = EsewaProvider::sign(
        $payload,
        explode(',', $payload['signed_field_names']),
        '8gBm/:&EnhH.1/q',
    );
    $data = ['data' => base64_encode(json_encode($payload))];

    $completed = $this->payments->handleReturn('esewa', $data);
    expect($completed->status)->toBe('completed')
        ->and($this->wallets->customerWallet($user)->available_paisa)->toBe(50000)
        ->and(Invoice::where('payment_id', $payment->id)->exists())->toBeTrue();

    // Duplicate callback: no double credit.
    $this->payments->handleReturn('esewa', $data);
    expect($this->wallets->customerWallet($user)->fresh()->available_paisa)->toBe(50000)
        ->and(Invoice::count())->toBe(1);
});

test('esewa redirect with invalid signature does not credit', function () {
    enableProvider('esewa');
    $user = User::factory()->create();
    $user->assignRole('customer');
    ['payment' => $payment] = $this->payments->initiate($user, 'esewa', 50000, null, 'esewa-bad');

    $payload = [
        'transaction_code' => 'X', 'status' => 'COMPLETE', 'total_amount' => '500',
        'transaction_uuid' => $payment->uuid, 'product_code' => 'EPAYTEST',
        'signed_field_names' => 'transaction_code,status,total_amount,transaction_uuid,product_code',
        'signature' => 'forged',
    ];
    $result = $this->payments->handleReturn('esewa', ['data' => base64_encode(json_encode($payload))]);
    // Final audit: invalid signature must not mutate state (was 'failed',
    // which let anyone knowing the uuid kill a pending payment).
    expect($result->status)->toBe('processing')
        ->and($this->wallets->customerWallet($user)->available_paisa)->toBe(0);
});

test('khalti initiation stores pidx and lookup completion credits once', function () {
    enableProvider('khalti');
    $this->settings->set('finance.provider.khalti.secret_key', 'test-secret');
    $user = User::factory()->create();
    $user->assignRole('customer');

    Http::fake([
        'dev.khalti.com/api/v2/epayment/initiate/' => Http::response([
            'pidx' => 'pidx-123', 'payment_url' => 'https://dev.khalti.com/pay/pidx-123',
        ]),
        'dev.khalti.com/api/v2/epayment/lookup/' => Http::response([
            'pidx' => 'pidx-123', 'status' => 'Completed', 'total_amount' => 25000, 'transaction_id' => 'K-TXN-1',
        ]),
    ]);

    ['payment' => $payment] = $this->payments->initiate($user, 'khalti', 25000, null, 'khalti-1');
    expect($payment->provider_reference)->toBe('pidx-123');

    $completed = $this->payments->handleReturn('khalti', ['pidx' => 'pidx-123', 'status' => 'Completed']);
    expect($completed->status)->toBe('completed')
        ->and($this->wallets->customerWallet($user)->available_paisa)->toBe(25000);
    $this->payments->handleReturn('khalti', ['pidx' => 'pidx-123']);
    expect($this->wallets->customerWallet($user)->fresh()->available_paisa)->toBe(25000);
});

test('fonepay DV vector, signed return credits, forged DV fails', function () {
    // Published dev vector.
    expect(FonepayProvider::dv(
        ['d1580724437729', 'NBQM', 'true', 'successful', '36463', 'NICENPKA', '9841845631', '20.0', '30'],
        'a7e3512f5032480a83137793cb2021dc',
    ))->toBe('667860224021DF1891F7DE873A37B1DEDA720CCDC43F63BC88F86ED20F579E0DE66526D37C71B1D14A8D466E4B740D17D4FF274CD2819FD6ED2AA3D9A89D7C52');

    enableProvider('fonepay');
    $user = User::factory()->create();
    $user->assignRole('customer');
    ['payment' => $payment, 'initiation' => $initiation] = $this->payments->initiate($user, 'fonepay', 30000, null, 'fone-1');
    expect($initiation['url'])->toContain('dev-clientapi.fonepay.com');

    $params = [
        'PRN' => $payment->transaction_uuid, 'PID' => 'NBQM', 'PS' => 'true', 'RC' => 'successful',
        'UID' => 'UID-1', 'BC' => 'NICENPKA', 'INI' => '9841845631', 'P_AMT' => '300', 'R_AMT' => '300',
    ];
    $forged = array_merge($params, ['DV' => str_repeat('A', 128)]);
    expect($this->payments->handleReturn('fonepay', $forged)->status)->toBe('processing') // final audit: forged DV must not mutate state
        ->and($this->wallets->customerWallet($user)->available_paisa)->toBe(0);

    // Fresh payment for the valid return.
    ['payment' => $payment2] = $this->payments->initiate($user, 'fonepay', 30000, null, 'fone-2');
    $params['PRN'] = $payment2->transaction_uuid;
    $params['DV'] = FonepayProvider::dv(array_values($params), 'a7e3512f5032480a83137793cb2021dc');
    $completed = $this->payments->handleReturn('fonepay', $params);
    expect($completed->status)->toBe('completed')
        ->and($this->wallets->customerWallet($user)->fresh()->available_paisa)->toBe(30000);
});

test('stripe signed webhook credits once, duplicate and bad signature are safe', function () {
    enableProvider('stripe');
    $this->settings->set('finance.provider.stripe.secret_key', 'sk_test_123');
    $this->settings->set('finance.provider.stripe.webhook_secret', 'whsec_test');
    $user = User::factory()->create();
    $user->assignRole('customer');

    Http::fake([
        'api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/cs_test_1',
        ]),
    ]);
    ['payment' => $payment] = $this->payments->initiate($user, 'stripe', 10000, null, 'stripe-1');

    $payload = json_encode([
        'id' => 'evt_1', 'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => 'cs_test_1', 'client_reference_id' => $payment->uuid,
            'payment_status' => 'paid', 'amount_total' => 10000, 'payment_intent' => 'pi_1',
        ]],
    ]);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

    $this->call('POST', '/api/v1/payments/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk();
    expect($payment->fresh()->status)->toBe('completed')
        ->and($this->wallets->customerWallet($user)->available_paisa)->toBe(10000);

    // Duplicate delivery.
    $this->call('POST', '/api/v1/payments/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk()->assertJsonPath('data.duplicate', true);
    expect($this->wallets->customerWallet($user)->fresh()->available_paisa)->toBe(10000);

    // Bad signature rejected.
    $this->call('POST', '/api/v1/payments/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=deadbeef",
        'CONTENT_TYPE' => 'application/json',
    ], str_replace('evt_1', 'evt_2', $payload))->assertStatus(400);
});

test('manual bank transfer credits only after admin verification', function () {
    $user = User::factory()->create();
    $user->assignRole('customer');
    $admin = User::factory()->create();
    $admin->assignRole('finance_manager');

    ['payment' => $payment] = $this->payments->initiate($user, 'manual', 40000, null, 'manual-1');
    $this->payments->submitManualProof($payment, 'BANK-REF-9', null);
    expect($payment->fresh()->status)->toBe('awaiting_verification')
        ->and($this->wallets->customerWallet($user)->available_paisa)->toBe(0);

    $this->payments->verifyManual($payment->fresh(), $admin, true);
    expect($payment->fresh()->status)->toBe('completed')
        ->and($this->wallets->customerWallet($user)->fresh()->available_paisa)->toBe(40000);
});

test('payment expiry re-verifies then expires stale payments', function () {
    enableProvider('khalti');
    $this->settings->set('finance.provider.khalti.secret_key', 'test-secret');
    $user = User::factory()->create();
    $user->assignRole('customer');
    Http::fake([
        'dev.khalti.com/api/v2/epayment/initiate/' => Http::response(['pidx' => 'pidx-x', 'payment_url' => 'https://x']),
        'dev.khalti.com/api/v2/epayment/lookup/' => Http::response(['status' => 'Expired'], 400),
    ]);
    ['payment' => $payment] = $this->payments->initiate($user, 'khalti', 10000, null, 'khalti-exp');
    $payment->update(['expires_at' => now()->subMinute()]);

    $result = $this->payments->expireStalePayments();
    expect($result['expired'])->toBe(1)
        ->and($payment->fresh()->status)->toBe('expired')
        ->and($this->wallets->customerWallet($user)->available_paisa)->toBe(0);
});

test('refund reverses wallet, partial refund, and blocks when funds spent', function () {
    $user = User::factory()->create();
    $user->assignRole('customer');
    $admin = User::factory()->create();
    $admin->assignRole('finance_manager');

    ['payment' => $payment] = $this->payments->initiate($user, 'manual', 50000, null, 'manual-refund');
    $this->payments->submitManualProof($payment, 'REF', null);
    $this->payments->verifyManual($payment->fresh(), $admin, true);
    expect($this->wallets->customerWallet($user)->available_paisa)->toBe(50000);

    $refund = $this->payments->refund($payment->fresh(), 20000, 'partial', $admin, 'BANK-OUT-1');
    expect($refund->status)->toBe('manual_recorded')
        ->and($payment->fresh()->status)->toBe('partially_refunded')
        ->and($this->wallets->customerWallet($user)->fresh()->available_paisa)->toBe(30000);

    // Spend the rest, then a further refund must block (no overdraft).
    $wallet = $this->wallets->customerWallet($user);
    $this->wallets->reserve($wallet->fresh(), 30000, 'hold-refund-test');
    expect(fn () => $this->payments->refund($payment->fresh(), 30000, 'rest', $admin, 'BANK-OUT-2'))
        ->toThrow(InsufficientFundsException::class);
    expect($payment->fresh()->status)->toBe('partially_refunded');
});

test('amount mismatch from provider does not credit', function () {
    enableProvider('khalti');
    $this->settings->set('finance.provider.khalti.secret_key', 'test-secret');
    $user = User::factory()->create();
    $user->assignRole('customer');
    Http::fake([
        'dev.khalti.com/api/v2/epayment/initiate/' => Http::response(['pidx' => 'pidx-m', 'payment_url' => 'https://x']),
        'dev.khalti.com/api/v2/epayment/lookup/' => Http::response(['status' => 'Completed', 'total_amount' => 999]),
    ]);
    ['payment' => $payment] = $this->payments->initiate($user, 'khalti', 25000, null, 'khalti-mismatch');
    $result = $this->payments->handleReturn('khalti', ['pidx' => 'pidx-m']);
    expect($result->status)->toBe('failed')
        ->and($this->wallets->customerWallet($user)->available_paisa)->toBe(0);
});
