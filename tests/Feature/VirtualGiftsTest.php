<?php

use App\Http\Controllers\Admin\GiftAdminController;
use App\Http\Controllers\Api\V1\Live\AdminGiftApiController;
use App\Http\Controllers\Api\V1\Live\GiftApiController;
use App\Http\Controllers\Api\V1\Live\LiveApiController;
use App\Http\Controllers\Live\GiftController;
use App\Http\Controllers\Live\LiveController;
use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\CommissionRecord;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Live\Models\Gift;
use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Models\LiveSession;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\LiveSeeder;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/*
 * Phase 6 virtual gifts. Registers the gift-related routes (guarded)
 * exactly as in docs/phase6-integration-live.md until the coordinator
 * lands them in routes/web.php + routes/api.php.
 */
function giftTestRegisterRoutes(): void
{
    if (Route::has('live.gifts.send')) {
        return;
    }

    Route::middleware('web')->group(function () {
        Route::get('/gifts', [GiftController::class, 'catalog'])->name('gifts.catalog');
        Route::middleware(['auth', 'email.verified'])->group(function () {
            Route::post('/live', [LiveController::class, 'store'])->middleware('permission:live.host')->name('live.store');
            Route::post('/live/{live}/go-live', [LiveController::class, 'goLive'])->whereNumber('live')->name('live.go-live');
            Route::post('/live/{live}/gifts', [LiveController::class, 'sendGift'])->whereNumber('live')->name('live.gifts.send');
            Route::post('/astrologers/{slug}/gifts', [GiftController::class, 'sendToProfile'])->name('astrologers.gifts.send');
            Route::get('/gifts/history', [GiftController::class, 'history'])->name('gifts.history');

            Route::middleware('permission:dashboard.admin.view')->prefix('admin')->name('admin.')->group(function () {
                Route::get('/gifts', [GiftAdminController::class, 'index'])->middleware('permission:gifts.admin.view')->name('gifts.index');
                Route::post('/gifts', [GiftAdminController::class, 'store'])->middleware('permission:gifts.admin.update')->name('gifts.store');
                Route::put('/gifts/commission', [GiftAdminController::class, 'updateCommission'])->middleware('permission:gifts.admin.update')->name('gifts.commission');
                Route::put('/gifts/{gift}', [GiftAdminController::class, 'update'])->whereNumber('gift')->middleware('permission:gifts.admin.update')->name('gifts.update');
                Route::delete('/gifts/{gift}', [GiftAdminController::class, 'destroy'])->whereNumber('gift')->middleware('permission:gifts.admin.update')->name('gifts.destroy');
            });
        });
    });

    Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(function () {
        Route::get('/gifts', [GiftApiController::class, 'catalog'])->name('gifts.catalog');
        Route::middleware(['auth:sanctum', 'email.verified'])->group(function () {
            Route::post('/live/{live}/gifts', [LiveApiController::class, 'sendGift'])->whereNumber('live')->name('live.gifts.send');
            Route::post('/astrologers/{slug}/gifts', [GiftApiController::class, 'sendToProfile'])->name('astrologers.gifts.send');
            Route::get('/gifts/history/sent', [GiftApiController::class, 'sentHistory'])->name('gifts.history.sent');
            Route::get('/gifts/history/received', [GiftApiController::class, 'receivedHistory'])->name('gifts.history.received');

            Route::middleware('permission:dashboard.admin.view')->prefix('admin')->name('admin.')->group(function () {
                Route::get('/gifts', [AdminGiftApiController::class, 'index'])->middleware('permission:gifts.admin.view')->name('gifts.index');
                Route::post('/gifts', [AdminGiftApiController::class, 'store'])->middleware('permission:gifts.admin.update')->name('gifts.store');
                Route::put('/gifts/commission', [AdminGiftApiController::class, 'updateCommission'])->middleware('permission:gifts.admin.update')->name('gifts.commission');
                Route::put('/gifts/{gift}', [AdminGiftApiController::class, 'update'])->whereNumber('gift')->middleware('permission:gifts.admin.update')->name('gifts.update');
                Route::delete('/gifts/{gift}', [AdminGiftApiController::class, 'destroy'])->whereNumber('gift')->middleware('permission:gifts.admin.update')->name('gifts.destroy');
            });
        });
    });
}

beforeEach(function () {
    $this->seed([FinanceSeeder::class, LiveSeeder::class]);
    giftTestRegisterRoutes();
});

/** @return array{0: User, 1: AstrologerProfile, 2: LiveSession} host + live session */
function giftTestLiveRoom($test): array
{
    $host = User::factory()->create();
    $host->assignRole('astrologer');
    $profile = AstrologerProfile::factory()->approved()->create(['user_id' => $host->id]);
    $id = $test->actingAs($host)->postJson('/live', ['title' => 'Gift room'])
        ->assertCreated()->json('data.id');
    $test->actingAs($host)->postJson("/live/{$id}/go-live")->assertOk();

    return [$host, $profile, LiveSession::query()->findOrFail($id)];
}

function giftTestSender(int $fundPaisa = 100000): User
{
    $user = User::factory()->create();
    $user->assignRole('customer');
    if ($fundPaisa > 0) {
        $wallets = app(WalletService::class);
        $wallets->adjust($wallets->customerWallet($user), $fundPaisa, 'test funds', 'gift-fund-'.$user->id);
    }

    return $user;
}

test('sending a gift in a live room splits wallet, pending earnings and commission via a balanced journal', function () {
    [$host, $profile, $session] = giftTestLiveRoom($this);
    $sender = giftTestSender(100000);
    $gem = Gift::query()->where('slug', 'gem')->firstOrFail(); // 5100 paisa, 20% commission

    $response = $this->actingAs($sender)->postJson("/live/{$session->id}/gifts", [
        'gift_id' => $gem->id,
        'idempotency_key' => 'gift-test-0001',
    ])->assertCreated();

    $response->assertJsonPath('data.gift_transaction.price_paisa', 5100)
        ->assertJsonPath('data.gift_transaction.commission_paisa', 1020)
        ->assertJsonPath('data.gift_transaction.astrologer_amount_paisa', 4080)
        ->assertJsonPath('data.gift_transaction.status', 'completed');

    $wallets = app(WalletService::class);
    expect($wallets->customerWallet($sender)->refresh()->available_paisa)->toBe(100000 - 5100)
        ->and($wallets->earningsWallet($host)->refresh()->pending_paisa)->toBe(4080);

    $txn = GiftTransaction::query()->firstOrFail();
    $journal = JournalEntry::query()->findOrFail($txn->journal_entry_id);
    $lines = $journal->lines;
    expect($lines->sum('debit_paisa'))->toBe(5100)
        ->and($lines->sum('credit_paisa'))->toBe(5100);

    $earning = AstrologerEarning::query()->findOrFail($txn->astrologer_earning_id);
    expect($earning->service)->toBe('gift')
        ->and($earning->gross_paisa)->toBe(5100)
        ->and($earning->net_paisa)->toBe(4080)
        ->and($earning->status)->toBe('pending');
    expect(CommissionRecord::query()->where('astrologer_earning_id', $earning->id)->exists())->toBeTrue();
});

test('duplicate idempotency key charges once and returns the original transaction', function () {
    [, , $session] = giftTestLiveRoom($this);
    $sender = giftTestSender(100000);
    $flower = Gift::query()->where('slug', 'flower')->firstOrFail();

    $payload = ['gift_id' => $flower->id, 'idempotency_key' => 'gift-dupe-0001'];
    $first = $this->actingAs($sender)->postJson("/live/{$session->id}/gifts", $payload)
        ->assertCreated()->json('data.gift_transaction.id');
    $second = $this->actingAs($sender)->postJson("/live/{$session->id}/gifts", $payload)
        ->assertCreated()->json('data.gift_transaction.id');

    expect($second)->toBe($first)
        ->and(GiftTransaction::query()->count())->toBe(1)
        ->and(app(WalletService::class)->customerWallet($sender)->refresh()->available_paisa)
        ->toBe(100000 - 1000);
});

test('insufficient balance, inactive gift and self-gift are rejected without moving money', function () {
    [$host, , $session] = giftTestLiveRoom($this);
    $crown = Gift::query()->where('slug', 'crown')->firstOrFail(); // 11000 paisa

    $poor = giftTestSender(5000);
    $this->actingAs($poor)->postJson("/live/{$session->id}/gifts", [
        'gift_id' => $crown->id, 'idempotency_key' => 'gift-poor-0001',
    ])->assertStatus(422)->assertJsonPath('error.code', 'insufficient_funds');

    $rich = giftTestSender(100000);
    $crown->update(['is_active' => false]);
    $this->actingAs($rich)->postJson("/live/{$session->id}/gifts", [
        'gift_id' => $crown->id, 'idempotency_key' => 'gift-inactive-1',
    ])->assertStatus(422);

    $flower = Gift::query()->where('slug', 'flower')->firstOrFail();
    $this->actingAs($host)->postJson("/live/{$session->id}/gifts", [
        'gift_id' => $flower->id, 'idempotency_key' => 'gift-self-0001',
    ])->assertStatus(422);

    expect(GiftTransaction::query()->count())->toBe(0)
        ->and(app(WalletService::class)->customerWallet($poor)->refresh()->available_paisa)->toBe(5000)
        ->and(app(WalletService::class)->customerWallet($rich)->refresh()->available_paisa)->toBe(100000);
});

test('client-supplied price is ignored; catalog price is charged', function () {
    [, , $session] = giftTestLiveRoom($this);
    $sender = giftTestSender(100000);
    $gem = Gift::query()->where('slug', 'gem')->firstOrFail();

    $this->actingAs($sender)->postJson("/live/{$session->id}/gifts", [
        'gift_id' => $gem->id,
        'idempotency_key' => 'gift-tamper-001',
        'price_paisa' => 1,
        'amount' => 1,
        'commission_paisa' => 0,
    ])->assertCreated()
        ->assertJsonPath('data.gift_transaction.price_paisa', 5100)
        ->assertJsonPath('data.gift_transaction.commission_paisa', 1020);

    expect(app(WalletService::class)->customerWallet($sender)->refresh()->available_paisa)
        ->toBe(100000 - 5100);
});

test('profile gift endpoint and history work over web and api', function () {
    [$host, $profile] = giftTestLiveRoom($this);
    $sender = giftTestSender(100000);
    $diya = Gift::query()->where('slug', 'diya-lamp')->firstOrFail(); // 2100 paisa

    $this->actingAs($sender)->postJson("/astrologers/{$profile->slug}/gifts", [
        'gift_id' => $diya->id, 'idempotency_key' => 'gift-profile-01',
    ])->assertCreated()
        ->assertJsonPath('data.gift_transaction.price_paisa', 2100)
        ->assertJsonPath('data.gift_transaction.live_session_id', null);

    Sanctum::actingAs($sender);
    $this->getJson('/api/v1/gifts/history/sent')->assertOk()
        ->assertJsonPath('data.items.0.gift.slug', 'diya-lamp');
    Sanctum::actingAs($host);
    $this->getJson('/api/v1/gifts/history/received')->assertOk()
        ->assertJsonPath('data.items.0.astrologer_amount_paisa', 1680); // 2100 - 20%

    $this->getJson('/api/v1/gifts')->assertOk()
        ->assertJsonCount(4, 'data.gifts');
});

test('admin manages catalog and commission; new commission applies to new gifts only', function () {
    [, , $session] = giftTestLiveRoom($this);
    $sender = giftTestSender(100000);
    $flower = Gift::query()->where('slug', 'flower')->firstOrFail();

    // Customers cannot reach gift admin.
    $this->actingAs($sender)->get('/admin/gifts')->assertForbidden();

    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin)->get('/admin/gifts')->assertOk();

    $newGiftId = $this->actingAs($admin)->postJson('/admin/gifts', [
        'slug' => 'lotus', 'name_en' => 'Lotus', 'icon' => 'flower-2',
        'price_paisa' => 3100, 'animation' => 'float', 'is_active' => true,
    ])->assertCreated()->json('data.gift.id');

    $this->actingAs($admin)->putJson('/admin/gifts/commission', ['commission_percent' => 10])
        ->assertOk()->assertJsonPath('data.commission_percent', 10);

    // 10% of 1000 = 100 commission now.
    $this->actingAs($sender)->postJson("/live/{$session->id}/gifts", [
        'gift_id' => $flower->id, 'idempotency_key' => 'gift-commission-1',
    ])->assertCreated()
        ->assertJsonPath('data.gift_transaction.commission_paisa', 100)
        ->assertJsonPath('data.gift_transaction.astrologer_amount_paisa', 900);

    // Deleting a gift with transactions deactivates it instead.
    $this->actingAs($admin)->deleteJson("/admin/gifts/{$flower->id}")
        ->assertOk()->assertJsonPath('data.result', 'deactivated');
    expect($flower->refresh()->is_active)->toBeFalse();

    // Unused gift deletes cleanly; report totals reflect the one sale.
    $this->actingAs($admin)->deleteJson("/admin/gifts/{$newGiftId}")
        ->assertOk()->assertJsonPath('data.result', 'deleted');

    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/gifts')->assertOk()
        ->assertJsonPath('data.totals.transactions', 1)
        ->assertJsonPath('data.totals.gross_paisa', 1000)
        ->assertJsonPath('data.totals.commission_paisa', 100);
});
