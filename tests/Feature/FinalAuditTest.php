<?php

/**
 * Final independent audit regression tests (docs/FINAL_AUDIT.md).
 * Each test pins a Critical/High fix or a critical scenario that had
 * no coverage. Do not weaken these to make a change pass.
 */

use App\Models\User;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use App\Modules\Finance\Models\CoinPackage;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Services\WithdrawalService;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\ProfileService;
use App\Modules\Identity\Services\RoleService;
use App\Modules\Notifications\Services\WebPushSender;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\FinanceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(FinanceSeeder::class);
});

// ---- Privilege escalation -------------------------------------------------

test('audit: admin cannot grant super_admin via direct role sync endpoint', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->customer()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['super_admin']])
        ->assertStatus(422);
    expect($target->fresh()->isSuperAdmin())->toBeFalse();

    // Self-escalation is equally blocked.
    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/v1/admin/users/{$admin->id}/roles", ['roles' => ['super_admin']])
        ->assertStatus(422);
    expect($admin->fresh()->isSuperAdmin())->toBeFalse();
});

test('audit: last super admin cannot be stripped via role sync', function () {
    $super = User::factory()->superAdmin()->create();
    expect(fn () => app(RoleService::class)->sync($super, ['customer'], actor: $super))
        ->toThrow(ValidationException::class);
    expect($super->fresh()->isSuperAdmin())->toBeTrue();
});

test('audit: registration never receives a privileged default role from settings', function () {
    app(SettingsService::class)->set('registration.default_role', 'super_admin');
    $user = app(AuthService::class)->register([
        'name' => 'Audit User', 'email' => 'audit-default-role@example.com',
        'password' => 'password123', 'terms' => true,
    ]);
    expect($user->roleSlugs())->toBe(['customer']);
});

test('audit: non-super-admin cannot mint a role with permissions they do not hold', function () {
    $admin = User::factory()->admin()->create(); // lacks permissions.update + roles.delete
    expect(fn () => app(AdminManagementService::class)->createRole($admin, [
        'name' => 'Escalation', 'slug' => 'escalation',
        'permissions' => ['permissions.update'],
    ]))->toThrow(ValidationException::class);
});

test('audit: suspended user loses API access immediately despite a valid token', function () {
    $user = User::factory()->customer()->create();
    $token = $user->createToken('audit')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/profile')->assertOk();

    $user->forceFill(['status' => 'suspended'])->save();
    $this->withToken($token)->getJson('/api/v1/profile')->assertStatus(403);
});

test('audit: customer cannot reach admin endpoints', function () {
    $customer = User::factory()->customer()->create();
    $this->actingAs($customer, 'sanctum')->getJson('/api/v1/admin/users')->assertStatus(403);
    $this->actingAs($customer, 'sanctum')->getJson('/api/v1/admin/reports/phase6')->assertStatus(403);
    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/v1/admin/finance/adjust', [])->assertStatus(403);
});

test('audit: admin cannot hard-delete a user with financial history', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->customer()->create();
    app(WalletService::class)->customerWallet($user);

    expect(fn () => app(AdminManagementService::class)->deleteUser($admin, $user))
        ->toThrow(ValidationException::class);
    expect(User::find($user->id))->not->toBeNull();
});

// ---- Payments / webhooks ----------------------------------------------------

test('audit: invalid-signature webhook does not poison the event for the genuine retry', function () {
    $settings = app(SettingsService::class);
    $settings->set('finance.provider.stripe.enabled', true);
    $settings->set('finance.provider.stripe.secret_key', 'sk_test_123');
    $settings->set('finance.provider.stripe.webhook_secret', 'whsec_test');
    $user = User::factory()->customer()->create();

    Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response([
        'id' => 'cs_audit_1', 'url' => 'https://checkout.stripe.com/cs_audit_1',
    ])]);
    ['payment' => $payment] = app(PaymentService::class)->initiate($user, 'stripe', 10000, null, 'stripe-audit-1');

    $payload = json_encode([
        'id' => 'evt_audit_1', 'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => 'cs_audit_1', 'client_reference_id' => $payment->uuid,
            'payment_status' => 'paid', 'amount_total' => 10000, 'payment_intent' => 'pi_audit',
        ]],
    ]);
    $timestamp = time();

    // Forged delivery first (event-id poisoning attempt).
    $this->call('POST', '/api/v1/payments/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=deadbeef",
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertStatus(400);
    expect($payment->fresh()->status)->not->toBe('completed');

    // Genuine signed retry must still credit exactly once.
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');
    $this->call('POST', '/api/v1/payments/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk();
    expect($payment->fresh()->status)->toBe('completed')
        ->and(app(WalletService::class)->customerWallet($user)->available_paisa)->toBe(10000);
});

test('audit: unauthenticated esewa failure redirect cannot kill a pending payment', function () {
    app(SettingsService::class)->set('finance.provider.esewa.enabled', true);
    $user = User::factory()->customer()->create();
    ['payment' => $payment] = app(PaymentService::class)->initiate($user, 'esewa', 50000, null, 'esewa-audit-fail');

    $result = app(PaymentService::class)->handleReturn('esewa', ['failed' => 1, 'payment' => $payment->uuid]);
    expect($result->status)->toBe('processing');
});

test('audit: stale-payment expiry never overwrites a completed payment', function () {
    $user = User::factory()->customer()->create();
    $wallet = app(WalletService::class)->customerWallet($user);
    $payment = Payment::create([
        'uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'wallet_id' => $wallet->id,
        'provider' => 'manual', 'purpose' => 'wallet_recharge', 'amount_paisa' => 10000,
        'currency' => 'NPR', 'status' => 'completed', 'idempotency_key' => 'audit-expire-1',
        'expires_at' => now()->subHour(),
    ]);
    app(PaymentService::class)->expireStalePayments();
    expect($payment->fresh()->status)->toBe('completed');
});

test('audit: duplicate refund submit with same client idempotency key refunds once', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->customer()->create();
    ['payment' => $payment] = app(PaymentService::class)->initiate($user, 'manual', 50000, null, 'audit-refund-1');
    app(PaymentService::class)->submitManualProof($payment, 'BANK-AUDIT', null);
    app(PaymentService::class)->verifyManual($payment->fresh(), $admin, true);

    $first = app(PaymentService::class)->refund($payment->fresh(), 20000, 'dup', $admin, 'OUT-1', 'client-key-1');
    $second = app(PaymentService::class)->refund($payment->fresh(), 20000, 'dup', $admin, 'OUT-1', 'client-key-1');
    expect($second->id)->toBe($first->id)
        ->and(app(WalletService::class)->customerWallet($user)->fresh()->available_paisa)->toBe(30000);
});

// ---- Wallet / coins / idempotency ownership --------------------------------

test('audit: coin package refund claws coins back and blocks after redemption', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->customer()->create();
    $wallets = app(WalletService::class);
    $wallet = $wallets->customerWallet($user);
    $package = CoinPackage::where('slug', 'popular')->firstOrFail();
    $payment = Payment::create([
        'uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'wallet_id' => $wallet->id,
        'provider' => 'manual', 'purpose' => 'coin_package', 'coin_package_id' => $package->id,
        'amount_paisa' => $package->price_paisa, 'currency' => 'NPR', 'status' => 'completed',
        'idempotency_key' => 'audit-coin-1',
    ]);
    $wallets->creditCoinPackage($payment, $package);
    expect($wallet->fresh()->coin_balance)->toBe(550);

    app(PaymentService::class)->refund($payment->fresh(), $package->price_paisa, 'full', $admin, 'OUT-COIN');
    expect($wallet->fresh()->coin_balance)->toBe(0);

    // Second package: redeem everything, refund must now block.
    $payment2 = Payment::create([
        'uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'wallet_id' => $wallet->id,
        'provider' => 'manual', 'purpose' => 'coin_package', 'coin_package_id' => $package->id,
        'amount_paisa' => $package->price_paisa, 'currency' => 'NPR', 'status' => 'completed',
        'idempotency_key' => 'audit-coin-2',
    ]);
    $wallets->creditCoinPackage($payment2, $package);
    $wallets->redeemCoins($wallet->fresh(), 550, 'audit-redeem-all');
    expect(fn () => app(PaymentService::class)->refund($payment2->fresh(), $package->price_paisa, 'full', $admin, 'OUT-COIN-2'))
        ->toThrow(InsufficientFundsException::class);
});

test('audit: cross-user idempotency keys never replay another user\'s withdrawal or coin redemption', function () {
    $wallets = app(WalletService::class);
    $alice = User::factory()->customer()->create();
    $bob = User::factory()->customer()->create();

    // Coin redemption key collision.
    $aliceWallet = $wallets->customerWallet($alice);
    $package = CoinPackage::where('slug', 'popular')->firstOrFail();
    $payment = Payment::create([
        'uuid' => (string) Str::uuid(), 'user_id' => $alice->id, 'wallet_id' => $aliceWallet->id,
        'provider' => 'manual', 'purpose' => 'coin_package', 'coin_package_id' => $package->id,
        'amount_paisa' => $package->price_paisa, 'currency' => 'NPR', 'status' => 'completed',
        'idempotency_key' => 'audit-coin-3',
    ]);
    $wallets->creditCoinPackage($payment, $package);
    $wallets->redeemCoins($aliceWallet->fresh(), 100, 'shared-key');
    expect(fn () => $wallets->redeemCoins($wallets->customerWallet($bob), 100, 'shared-key'))
        ->toThrow(InvalidArgumentException::class);

    // Withdrawal key collision.
    $earnings = $wallets->earningsWallet($alice);
    $wallets->adjust($earnings, 100000, 'audit funds', 'audit-adjust-1');
    AstrologerPayoutMethod::create([
        'user_id' => $alice->id, 'type' => 'bank', 'account_name' => 'Alice',
        'account_number' => '123456789', 'is_default' => true, 'is_active' => true,
    ]);
    app(WithdrawalService::class)->request($alice, 50000, null, 'shared-withdraw-key');
    expect(fn () => app(WithdrawalService::class)->request($bob, 50000, null, 'shared-withdraw-key'))
        ->toThrow(InvalidArgumentException::class);
});

test('audit: debitForService replay returns original entry even after balance is spent', function () {
    $user = User::factory()->customer()->create();
    $wallets = app(WalletService::class);
    $wallet = $wallets->customerWallet($user);
    $wallets->adjust($wallet, 10000, 'audit funds', 'audit-adjust-2');
    $entry = $wallets->debitForService($user, 10000, 'audit-service-1', 'Audit service');
    expect($wallet->fresh()->available_paisa)->toBe(0);
    $replay = $wallets->debitForService($user, 10000, 'audit-service-1', 'Audit service');
    expect($replay->id)->toBe($entry->id);
});

test('audit: ledger trial balance is zero and wallets reconcile after mixed flows', function () {
    $user = User::factory()->customer()->create();
    $wallets = app(WalletService::class);
    $wallet = $wallets->customerWallet($user);
    $wallets->adjust($wallet, 100000, 'audit funds', 'audit-adjust-3');
    $wallets->grantPromo($wallet, 5000, 'audit-promo-1', 'audit promo');
    $hold = $wallets->reserve($wallet->fresh(), 30000, 'audit-hold-1', 'chat');
    $wallets->releaseHold($hold, 'audit release');
    $wallets->debitForService($user, 12345, 'audit-service-2', 'Audit service');

    $summary = app(FinanceReportService::class)->reconciliationSummary();
    expect($summary['trial_balance_ok'])->toBeTrue()
        ->and($summary['wallets_drifted'])->toBe(0)
        ->and((int) JournalLine::sum('debit_paisa'))->toBe((int) JournalLine::sum('credit_paisa'));
});

// ---- Uploads / SSRF / XSS -----------------------------------------------------

test('audit: svg settings upload is sanitized of script and event handlers', function () {
    Storage::fake('public');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="10" height="10"/></svg>';
    $file = UploadedFile::fake()->createWithContent('logo.svg', $svg);
    app(SettingsService::class)->updateMany(['general.logo' => $file]);

    $stored = Storage::disk('public')->get(app(SettingsService::class)->get('general.logo'));
    expect($stored)->not->toContain('<script')
        ->and($stored)->not->toContain('onload');
});

test('audit: push endpoint SSRF hosts are rejected', function () {
    foreach (['127.0.0.1', '10.0.0.5', '192.168.1.1', '169.254.169.254', 'localhost', 'metadata.google.internal'] as $host) {
        expect(fn () => WebPushSender::assertPublicHost($host))
            ->toThrow(InvalidArgumentException::class);
    }
});

test('audit: password change revokes API tokens', function () {
    $user = User::factory()->customer()->create(['password' => bcrypt('old-password-1')]);
    $user->createToken('audit');
    app(ProfileService::class)
        ->changePassword($user, 'old-password-1', 'new-password-1');
    expect($user->tokens()->count())->toBe(0);
});
