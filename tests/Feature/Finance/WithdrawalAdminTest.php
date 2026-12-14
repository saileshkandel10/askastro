<?php

use App\Models\User;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Services\WithdrawalService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\FinanceSeeder;

beforeEach(function () {
    $this->seed(FinanceSeeder::class);
    $this->wallets = app(WalletService::class);
    $this->withdrawals = app(WithdrawalService::class);
});

function fundedAstrologer(int $available = 200000, int $pending = 0): User
{
    $user = User::factory()->create();
    $user->assignRole('astrologer');
    $wallet = app(WalletService::class)->earningsWallet($user);
    if ($available > 0) {
        app(WalletService::class)->adjust($wallet, $available, 'earnings seed', 'seed-avail-'.$user->id);
    }
    AstrologerPayoutMethod::create([
        'user_id' => $user->id, 'type' => 'bank', 'account_name' => $user->name,
        'account_number' => '1234567890', 'bank_name' => 'Test Bank', 'is_default' => true, 'is_active' => true,
    ]);

    return $user;
}

test('withdrawal reserves available, reject releases, mark paid pays out with reference', function () {
    $astrologer = fundedAstrologer();
    $admin = User::factory()->create();
    $admin->assignRole('finance_manager');
    $wallet = $this->wallets->earningsWallet($astrologer);

    $request = $this->withdrawals->request($astrologer, 100000, null, 'wd-1');
    expect($wallet->fresh()->available_paisa)->toBe(100000)
        ->and($wallet->fresh()->reserved_paisa)->toBe(100000);

    // Idempotent duplicate request.
    expect($this->withdrawals->request($astrologer, 100000, null, 'wd-1')->id)->toBe($request->id)
        ->and($wallet->fresh()->reserved_paisa)->toBe(100000);

    $this->withdrawals->reject($request, $admin, 'Bank details mismatch');
    expect($wallet->fresh()->available_paisa)->toBe(200000)
        ->and($wallet->fresh()->reserved_paisa)->toBe(0)
        ->and($request->fresh()->status)->toBe('rejected');

    $request2 = $this->withdrawals->request($astrologer, 150000, null, 'wd-2');
    $this->withdrawals->approve($request2, $admin);
    $this->withdrawals->markPaid($request2->fresh(), $admin, 'BANK-TXN-777');
    expect($request2->fresh()->status)->toBe('paid')
        ->and($wallet->fresh()->available_paisa)->toBe(50000)
        ->and($wallet->fresh()->reserved_paisa)->toBe(0)
        ->and($request2->fresh()->payout->reference)->toBe('BANK-TXN-777');
});

test('withdrawal of reserved or unsettled funds and below minimum is blocked', function () {
    $astrologer = fundedAstrologer(60000);
    // Below minimum (50000 default is ok; use 40000).
    expect(fn () => $this->withdrawals->request($astrologer, 40000, null, 'wd-min'))
        ->toThrow(InvalidArgumentException::class);
    // More than available (pending/reserved do not count).
    expect(fn () => $this->withdrawals->request($astrologer, 60001, null, 'wd-over'))
        ->toThrow(InsufficientFundsException::class);

    $this->withdrawals->request($astrologer, 60000, null, 'wd-all');
    expect(fn () => $this->withdrawals->request($astrologer, 50000, null, 'wd-reserved'))
        ->toThrow(InsufficientFundsException::class);
});

test('admin finance dashboard aggregates and permission gates', function () {
    $astrologer = fundedAstrologer();
    $this->withdrawals->request($astrologer, 100000, null, 'wd-report');

    $report = app(FinanceReportService::class)->dashboard(now()->startOfMonth(), now()->endOfMonth(), 'NPR');
    expect($report['pending_withdrawals_paisa'])->toBe(100000)
        ->and($report['astrologer_payable_paisa'])->toBe(200000)
        ->and($report['reconciliation']['trial_balance_ok'])->toBeTrue()
        ->and($report['reconciliation']['wallets_drifted'])->toBe(0);

    $customer = User::factory()->create();
    $customer->assignRole('customer');
    $this->actingAs($customer)->get('/admin/finance')->assertForbidden();
    $this->actingAs($customer, 'sanctum')->getJson('/api/v1/admin/finance')->assertForbidden();

    $finance = User::factory()->create();
    $finance->assignRole('finance_manager');
    $this->actingAs($finance, 'sanctum')->getJson('/api/v1/admin/finance')
        ->assertOk()->assertJsonPath('data.pending_withdrawals_paisa', 100000);
});

test('wallet API recharge with manual provider and balance endpoints', function () {
    $user = User::factory()->create();
    $user->assignRole('customer');
    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/wallet/recharge', [
            'provider' => 'manual', 'amount_paisa' => 50000, 'idempotency_key' => 'api-manual-1',
        ])->assertCreated()->assertJsonPath('data.payment.status', 'pending');

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/wallet')
        ->assertOk()->assertJsonPath('data.wallet.available_paisa', 0);

    // Users cannot set their own balance: no such field is honoured.
    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/wallet/recharge', [
            'provider' => 'manual', 'amount_paisa' => 50000,
            'available_paisa' => 999999999, 'idempotency_key' => 'api-manual-2',
        ])->assertCreated();
    $this->actingAs($user, 'sanctum')->getJson('/api/v1/wallet')
        ->assertJsonPath('data.wallet.available_paisa', 0);
});

test('connectips not configured without merchant enrolment', function () {
    $user = User::factory()->create();
    $user->assignRole('customer');
    app(SettingsService::class)
        ->set('finance.provider.connectips.enabled', true);
    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/wallet/recharge', [
            'provider' => 'connectips', 'amount_paisa' => 50000, 'idempotency_key' => 'cips-1',
        ])->assertStatus(503);
});
