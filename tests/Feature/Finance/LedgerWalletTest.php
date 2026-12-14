<?php

use App\Models\User;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\CoinPackage;
use App\Modules\Finance\Models\CommissionRule;
use App\Modules\Finance\Models\CurrencyExchangeRate;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\CommissionService;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Support\Money;
use Database\Seeders\FinanceSeeder;

beforeEach(function () {
    $this->seed(FinanceSeeder::class);
    $this->wallets = app(WalletService::class);
    $this->ledger = app(LedgerService::class);
});

function financeUser(string $role = 'customer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('ledger posting is balanced, idempotent and updates cached buckets', function () {
    $wallet = $this->wallets->customerWallet(financeUser());
    $entry = $this->wallets->adjust($wallet, 50000, 'seed funds', 'adj-1');
    $again = $this->wallets->adjust($wallet, 50000, 'seed funds', 'adj-1');

    expect($again->id)->toBe($entry->id)
        ->and($wallet->fresh()->available_paisa)->toBe(50000)
        ->and(JournalEntry::count())->toBe(1)
        ->and($entry->lines->sum('debit_paisa'))->toBe($entry->lines->sum('credit_paisa'));

    $this->ledger->post([
        ['account' => '5030', 'debit' => 100],
        ['account' => '2000', 'wallet' => $wallet, 'bucket' => 'available', 'credit' => 99],
    ], 'unbalanced');
})->throws(InvalidArgumentException::class);

test('journal entries are immutable and reversal mirrors the original', function () {
    $wallet = $this->wallets->customerWallet(financeUser());
    $entry = $this->wallets->adjust($wallet, 20000, 'funds', 'adj-immutable');

    expect(fn () => $entry->update(['description' => 'tamper']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);

    $reversal = $this->ledger->reverse($entry, 'correction');
    expect($reversal->reversal_of_id)->toBe($entry->id)
        ->and($wallet->fresh()->available_paisa)->toBe(0)
        ->and($this->ledger->reverse($entry, 'again')->id)->toBe($reversal->id);
});

test('reserve uses promo first, capture splits commission, settlement moves pending to available', function () {
    $customer = financeUser();
    $astrologer = financeUser('astrologer');
    $wallet = $this->wallets->customerWallet($customer);
    $this->wallets->adjust($wallet, 100000, 'funds', 'adj-cap');
    $this->wallets->grantPromo($wallet, 10000, 'promo-1', 'welcome promo');

    $hold = $this->wallets->reserve($wallet->fresh(), 60000, 'hold-1', 'chat');
    expect($hold->promo_paisa)->toBe(10000)
        ->and($hold->available_paisa)->toBe(50000)
        ->and($wallet->fresh()->reserved_paisa)->toBe(60000);

    // Duplicate reserve with same key returns same hold, no double debit.
    expect($this->wallets->reserve($wallet->fresh(), 60000, 'hold-1', 'chat')->id)->toBe($hold->id)
        ->and($wallet->fresh()->reserved_paisa)->toBe(60000);

    ['earning' => $earning] = $this->wallets->captureHold($hold, $astrologer, null, null, 'chat');
    // Global default 20% commission.
    expect($earning->gross_paisa)->toBe(60000)
        ->and($earning->commission_paisa)->toBe(12000)
        ->and($earning->net_paisa)->toBe(48000)
        ->and($earning->status)->toBe('pending');

    $earningsWallet = $this->wallets->earningsWallet($astrologer);
    expect($earningsWallet->pending_paisa)->toBe(48000)
        ->and($wallet->fresh()->reserved_paisa)->toBe(0);

    // Capture is idempotent.
    $this->wallets->captureHold($hold->fresh(), $astrologer, null, null, 'chat');
    expect($earningsWallet->fresh()->pending_paisa)->toBe(48000);

    $earning->update(['available_at' => now()->subMinute()]);
    expect($this->wallets->settleDueEarnings())->toBe(1)
        ->and($earningsWallet->fresh()->available_paisa)->toBe(48000)
        ->and($earningsWallet->fresh()->pending_paisa)->toBe(0)
        ->and($earning->fresh()->status)->toBe('available');

    expect($this->ledger->reconcileWallet($wallet->fresh())['ok'])->toBeTrue()
        ->and($this->ledger->reconcileWallet($earningsWallet->fresh())['ok'])->toBeTrue();
});

test('spending more than available is blocked and release restores buckets', function () {
    $wallet = $this->wallets->customerWallet(financeUser());
    $this->wallets->adjust($wallet, 30000, 'funds', 'adj-spend');
    $hold = $this->wallets->reserve($wallet->fresh(), 30000, 'hold-spend');

    expect(fn () => $this->wallets->reserve($wallet->fresh(), 1, 'hold-over'))
        ->toThrow(InsufficientFundsException::class);

    $this->wallets->releaseHold($hold);
    expect($wallet->fresh()->available_paisa)->toBe(30000)
        ->and($wallet->fresh()->reserved_paisa)->toBe(0);
});

test('commission priority, effective dates, min/max and rounding', function () {
    $commission = app(CommissionService::class);
    // Seeded global 20%.
    expect($commission->resolve(10000, null, 'chat')['commission_paisa'])->toBe(2000);

    CommissionRule::create(['name' => 'Chat 10%', 'scope' => 'service', 'service' => 'chat', 'percent_bps' => 1000, 'is_active' => true]);
    expect($commission->resolve(10000, null, 'chat')['commission_paisa'])->toBe(1000)
        ->and($commission->resolve(10000, null, 'video')['commission_paisa'])->toBe(2000);

    CommissionRule::create(['name' => 'Promo 5%', 'scope' => 'promotional', 'percent_bps' => 500, 'is_active' => true,
        'effective_from' => now()->subDay(), 'effective_until' => now()->addDay()]);
    expect($commission->resolve(10000, null, 'chat')['commission_paisa'])->toBe(500);

    // Expired promo no longer applies (deactivate the live one first).
    CommissionRule::where('scope', 'promotional')->update(['effective_until' => now()->subHour()]);
    expect($commission->resolve(10000, null, 'chat')['commission_paisa'])->toBe(1000);

    // Min/max clamps + half-up rounding: 333 paisa at 15% = 49.95 -> 50.
    expect(Money::percentBps(333, 1500))->toBe(50)
        ->and(Money::percentBps(1, 5000))->toBe(1);
    CommissionRule::create(['name' => 'Clamped', 'scope' => 'promotional', 'percent_bps' => 9000,
        'max_paisa' => 700, 'is_active' => true]);
    expect($commission->resolve(10000, null, 'chat')['commission_paisa'])->toBe(700);
});

test('coin purchase, bonus liability and redemption reconcile', function () {
    $user = financeUser();
    $wallet = $this->wallets->customerWallet($user);
    $package = CoinPackage::where('slug', 'popular')->firstOrFail();
    $payment = Payment::create([
        'uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'wallet_id' => $wallet->id,
        'provider' => 'manual', 'purpose' => 'coin_package', 'coin_package_id' => $package->id,
        'amount_paisa' => $package->price_paisa, 'currency' => 'NPR', 'status' => 'completed',
        'idempotency_key' => 'coin-test-1',
    ]);
    $this->wallets->creditCoinPackage($payment, $package);
    $this->wallets->creditCoinPackage($payment, $package); // idempotent

    expect($wallet->fresh()->coin_balance)->toBe(550);
    $this->wallets->redeemCoins($wallet->fresh(), 100, 'redeem-1');
    $this->wallets->redeemCoins($wallet->fresh(), 100, 'redeem-1'); // idempotent
    expect($wallet->fresh()->coin_balance)->toBe(450)
        ->and($wallet->fresh()->available_paisa)->toBe(10000);
    expect(fn () => $this->wallets->redeemCoins($wallet->fresh(), 9999, 'redeem-2'))
        ->toThrow(InsufficientFundsException::class);
});

test('money decimal parsing and FX conversion rounding', function () {
    expect(Money::fromDecimalString('110.50'))->toBe(11050)
        ->and(Money::fromDecimalString('20.0'))->toBe(2000)
        ->and(Money::fromDecimalString('0.005'))->toBe(1)
        ->and(Money::toDecimalString(11050))->toBe('110.50')
        ->and(Money::toDecimalString(11000))->toBe('110')
        ->and(Money::convert(10000, '133.50'))->toBe(1335000)
        ->and(Money::convert(333, '0.0075'))->toBe(2); // 2.4975 -> 2

    CurrencyExchangeRate::create([
        'base_currency' => 'USD', 'quote_currency' => 'NPR', 'rate' => '133.50',
        'effective_at' => now()->subDay(), 'source' => 'test',
    ]);
    $reports = app(FinanceReportService::class);
    expect($reports->convert(10000, 'USD', 'NPR'))->toBe(1335000)
        ->and($reports->convert(1335000, 'NPR', 'USD'))->toBe(10000);
});
