<?php

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Consultations\Exceptions\AgoraNotConfiguredException;
use App\Modules\Consultations\Exceptions\ConsultationStateException;
use App\Modules\Consultations\Models\ConsultationRequest;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Models\SessionBillingLog;
use App\Modules\Consultations\Services\ConsultationBillingService;
use App\Modules\Consultations\Services\ConsultationService;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Identity\Models\Permission;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\ConsultationSeeder;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\MarketplaceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
 * Phase 4 part A (backend core). Chat rate is the seeded service rule
 * NPR 20/min = 2000 paisa; commission is the seeded global 20%.
 * Defaults: grace 30s, interval 60s, minimum 60s, initial hold 5 min.
 */

beforeEach(function () {
    $this->seed([FinanceSeeder::class, MarketplaceSeeder::class, ConsultationSeeder::class]);
    $this->consultations = app(ConsultationService::class);
    $this->billing = app(ConsultationBillingService::class);
    $this->wallets = app(WalletService::class);
});

function consultationPair(int $fundPaisa = 100000): array
{
    $customer = User::factory()->create();
    $customer->assignRole('customer');
    $astrologer = User::factory()->create();
    $astrologer->assignRole('astrologer');
    $profile = AstrologerProfile::factory()->approved()->online()->create(['user_id' => $astrologer->id]);

    $wallets = app(WalletService::class);
    if ($fundPaisa > 0) {
        $wallets->adjust($wallets->customerWallet($customer), $fundPaisa, 'test funds', 'fund-'.$customer->id);
    }

    return [$customer, $astrologer, $profile];
}

function activeChatSession($test, int $fundPaisa = 100000): array
{
    [$customer, $astrologer, $profile] = consultationPair($fundPaisa);
    $session = $test->consultations->createInstant($customer, $profile, 'chat', 'Namaste');
    $test->consultations->accept($astrologer, $session);
    $test->consultations->activate($session);

    return [$customer, $astrologer, $profile, $session->refresh()];
}

test('chat lifecycle: hold, periodic capture, final pro-rate, exact balances', function () {
    [$customer, $astrologer, $profile] = consultationPair(100000);

    $session = $this->consultations->createInstant($customer, $profile, 'chat', 'Namaste');
    expect($session->state)->toBe('requested')
        ->and($session->request->status)->toBe('requested')
        ->and($session->rate_paisa_per_minute)->toBe(2000)
        ->and($session->participants)->toHaveCount(2);

    $wallet = $this->wallets->customerWallet($customer)->refresh();
    expect($wallet->available_paisa)->toBe(90000)
        ->and($wallet->reserved_paisa)->toBe(10000); // 5 min initial hold

    $this->consultations->accept($astrologer, $session);
    expect($profile->fresh()->online_status)->toBe('busy');

    $this->consultations->markConnecting($session);
    $this->consultations->activate($session);

    // 30s grace + 120s billable = 2 full periods.
    $this->travel(150)->seconds();
    $tick = $this->billing->tick($session->refresh());
    expect($tick['periods_captured'])->toBe(2)
        ->and($tick['gross_paisa'])->toBe(4000)
        ->and($tick['commission_paisa'])->toBe(800)
        ->and($tick['net_paisa'])->toBe(3200)
        ->and($this->billing->heldRemainderPaisa($session->refresh()))->toBe(6000);

    // 45s more: final partial period pro-rated 45/60 * 2000 = 1500.
    $this->travel(45)->seconds();
    $ended = $this->consultations->end($customer, $session->refresh());

    expect($ended->state)->toBe('completed')
        ->and($ended->request->status)->toBe('completed')
        ->and($ended->billed_seconds)->toBe(165)
        ->and($ended->gross_paisa)->toBe(5500)
        ->and($ended->commission_paisa)->toBe(1100)
        ->and($ended->net_paisa)->toBe(4400)
        ->and($ended->summary->duration_seconds)->toBe(195)
        ->and($ended->summary->gross_paisa)->toBe(5500)
        ->and($ended->summary->invoice->total_paisa)->toBe(5500)
        ->and($ended->summary->invoice->status)->toBe('paid')
        ->and(SessionBillingLog::where('consultation_session_id', $ended->id)->count())->toBe(3)
        ->and($profile->fresh()->online_status)->toBe('online');

    $wallet->refresh();
    expect($wallet->available_paisa)->toBe(94500) // unused hold released
        ->and($wallet->reserved_paisa)->toBe(0);
    expect($this->wallets->earningsWallet($astrologer)->pending_paisa)->toBe(4400)
        ->and(AstrologerEarning::where('reference_id', $ended->id)->count())->toBe(3)
        ->and(app(LedgerService::class)->reconcileWallet($wallet)['ok'])->toBeTrue()
        ->and(app(LedgerService::class)->reconcileWallet($this->wallets->earningsWallet($astrologer))['ok'])->toBeTrue();
});

test('grace period is free and minimum duration applies past grace', function () {
    [, , , $session] = activeChatSession($this);
    $this->travel(20)->seconds(); // inside 30s grace
    $ended = $this->consultations->end(null, $session->refresh());
    expect($ended->gross_paisa)->toBe(0)->and($ended->billed_seconds)->toBe(0);

    [, , , $session2] = activeChatSession($this);
    $this->travel(45)->seconds(); // 15s billable -> 60s minimum
    $ended2 = $this->consultations->end(null, $session2->refresh());
    expect($ended2->billed_seconds)->toBe(60)->and($ended2->gross_paisa)->toBe(2000);
});

test('invalid transitions throw ConsultationStateException', function () {
    [$customer, $astrologer, $profile] = consultationPair();
    $session = $this->consultations->createInstant($customer, $profile, 'chat');

    expect(fn () => $this->consultations->end($customer, $session))->toThrow(ConsultationStateException::class)
        ->and(fn () => $this->consultations->activate($session))->toThrow(ConsultationStateException::class)
        ->and(fn () => $this->consultations->dispute($customer, $session, 'x'))->toThrow(ConsultationStateException::class)
        ->and(fn () => $this->consultations->accept($customer, $session))->toThrow(ValidationException::class);

    $this->consultations->accept($astrologer, $session);
    expect(fn () => $this->consultations->accept($astrologer, $session->refresh()))
        ->toThrow(ConsultationStateException::class)
        ->and(fn () => $this->consultations->reject($astrologer, $session->refresh(), 'late'))
        ->toThrow(ConsultationStateException::class);
});

test('concurrent instant consultation is blocked while astrologer is busy', function () {
    [$customer, $astrologer, $profile, $session] = activeChatSession($this);

    $other = User::factory()->create();
    $other->assignRole('customer');
    $this->wallets->adjust($this->wallets->customerWallet($other), 100000, 'funds', 'fund-other');

    expect(fn () => $this->consultations->createInstant($other, $profile->fresh(), 'chat'))
        ->toThrow(ValidationException::class);
    expect(ConsultationRequest::count())->toBe(1);
});

test('insufficient initial balance creates no request and moves no money', function () {
    [$customer, , $profile] = consultationPair(5000); // hold needs 10000

    expect(fn () => $this->consultations->createInstant($customer, $profile, 'chat'))
        ->toThrow(InsufficientFundsException::class);
    expect(ConsultationRequest::count())->toBe(0)
        ->and(ConsultationSession::count())->toBe(0)
        ->and($this->wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(5000)
        ->and($this->wallets->customerWallet($customer)->reserved_paisa)->toBe(0);
});

test('audio/video are blocked until Agora is configured', function () {
    [$customer, , $profile] = consultationPair();

    expect(fn () => $this->consultations->createInstant($customer, $profile, 'video'))
        ->toThrow(AgoraNotConfiguredException::class);
    expect(ConsultationRequest::count())->toBe(0);

    $settings = app(SettingsService::class);
    $settings->set('consultation.agora_app_id', 'test-app-id');
    $settings->set('consultation.agora_app_certificate', 'test-certificate', isEncrypted: true);

    $session = $this->consultations->createInstant($customer, $profile, 'video');
    expect($session->state)->toBe('requested')
        ->and($session->rate_paisa_per_minute)->toBe(4000);
});

test('free intro: capped, zero rate, no hold, once per pair', function () {
    app(SettingsService::class)->set('consultation.free_intro_enabled', true);
    [$customer, $astrologer, $profile] = consultationPair(0);

    $session = $this->consultations->createFreeIntro($customer, $profile, 'chat');
    expect($session->rate_paisa_per_minute)->toBe(0)
        ->and($session->request->wallet_hold_id)->toBeNull()
        ->and($session->request->estimated_minutes)->toBe(3);

    $this->consultations->accept($astrologer, $session);
    $this->consultations->activate($session);
    $this->travel(180)->seconds(); // 3-minute cap
    $tick = $this->billing->tick($session->refresh());

    expect($tick['auto_end_reason'])->toBe('free_intro_completed')
        ->and($session->refresh()->state)->toBe('completed')
        ->and($session->gross_paisa)->toBe(0)
        ->and($profile->fresh()->online_status)->toBe('online');

    expect(fn () => $this->consultations->createFreeIntro($customer, $profile->fresh(), 'chat'))
        ->toThrow(ValidationException::class);
});

test('duplicate tick is a no-op', function () {
    [$customer, $astrologer, , $session] = activeChatSession($this);
    $this->travel(90)->seconds(); // 60s billable

    $first = $this->billing->tick($session->refresh());
    $second = $this->billing->tick($session->refresh());

    expect($first['periods_captured'])->toBe(1)
        ->and($second['periods_captured'])->toBe(0)
        ->and($second['gross_paisa'])->toBe(2000)
        ->and(SessionBillingLog::count())->toBe(1)
        ->and(AstrologerEarning::count())->toBe(1)
        ->and($this->wallets->customerWallet($customer)->refresh()->reserved_paisa)->toBe(8000)
        ->and($this->wallets->earningsWallet($astrologer)->pending_paisa)->toBe(1600);
});

test('insufficient funds auto-terminates after capturing what is covered', function () {
    // Exactly the initial hold: 5 periods covered, then zero remaining.
    [$customer, $astrologer, , $session] = activeChatSession($this, 10000);
    $this->travel(330)->seconds(); // 30 grace + 300 billable
    $tick = $this->billing->tick($session->refresh());

    expect($tick['auto_end_reason'])->toBe('insufficient_balance')
        ->and($session->refresh()->state)->toBe('completed')
        ->and($session->end_reason)->toBe('insufficient_balance')
        ->and($session->gross_paisa)->toBe(10000)
        ->and($this->wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(0)
        ->and($this->wallets->customerWallet($customer)->reserved_paisa)->toBe(0)
        ->and($this->wallets->earningsWallet($astrologer)->pending_paisa)->toBe(8000);
});

test('partial coverage captures the covered part of a period then auto-ends', function () {
    // Hold 10000 + 1000 available; 6th period (2000) is half covered.
    [$customer, , , $session] = activeChatSession($this, 11000);
    $this->travel(390)->seconds(); // 30 grace + 360 billable
    $tick = $this->billing->tick($session->refresh());

    $partial = SessionBillingLog::where('period_index', 6)->first();
    expect($tick['insufficient'])->toBeTrue()
        ->and($session->refresh()->state)->toBe('completed')
        ->and($session->gross_paisa)->toBe(11000)
        ->and($session->billed_seconds)->toBe(330) // 300 + 30 paid seconds
        ->and($partial->amount_paisa)->toBe(1000)
        ->and($partial->seconds)->toBe(30)
        ->and($partial->metadata['partial_coverage'])->toBeTrue()
        ->and($this->wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(0)
        ->and($this->wallets->customerWallet($customer)->reserved_paisa)->toBe(0);
});

test('reject and cancel release the hold in full', function () {
    [$customer, $astrologer, $profile] = consultationPair(50000);

    $session = $this->consultations->createInstant($customer, $profile, 'chat');
    $this->consultations->reject($astrologer, $session, 'Busy with family');
    expect($session->refresh()->state)->toBe('rejected')
        ->and($this->wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(50000)
        ->and($this->wallets->customerWallet($customer)->reserved_paisa)->toBe(0);

    $session2 = $this->consultations->createInstant($customer, $profile->fresh(), 'chat');
    $this->consultations->accept($astrologer, $session2);
    $this->consultations->cancel($customer, $session2->refresh());
    expect($session2->refresh()->state)->toBe('cancelled')
        ->and($this->wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(50000)
        ->and($profile->fresh()->online_status)->toBe('online');
});

test('unanswered instant request expires and releases the hold', function () {
    [$customer, , $profile] = consultationPair(50000);
    $session = $this->consultations->createInstant($customer, $profile, 'chat');

    $this->travel(121)->seconds();
    expect($this->consultations->expireStale())->toBe(1)
        ->and($session->refresh()->state)->toBe('expired')
        ->and($this->wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(50000)
        ->and($this->wallets->customerWallet($customer)->reserved_paisa)->toBe(0)
        ->and($this->consultations->expireStale())->toBe(0);
});

test('low balance warning fires once per threshold crossing', function () {
    [$customer, , , $session] = activeChatSession($this, 12000);
    // Threshold = 2 min * 2000 = 4000. After 5 periods: held 0 + available 2000.
    $this->travel(330)->seconds();
    $tick = $this->billing->tick($session->refresh());
    expect($tick['low_balance'])->toBeTrue()
        ->and($tick['remaining_funds_paisa'])->toBe(2000);

    $again = $this->billing->tick($session->refresh());
    expect($again['low_balance'])->toBeFalse()
        ->and(DB::table('notifications')->where('notifiable_id', $customer->id)
            ->where('data', 'like', '%consultation_low_balance%')->count())->toBe(1);
});

test('heartbeat monitor fails silent sessions billing to last heartbeat', function () {
    [$customer, , $profile, $session] = activeChatSession($this);
    $this->travel(200)->seconds();

    expect($this->consultations->monitorHeartbeats())->toBe(1)
        ->and($session->refresh()->state)->toBe('failed')
        ->and($session->end_reason)->toBe('heartbeat_timeout')
        ->and($session->gross_paisa)->toBe(0) // last heartbeat = activation
        ->and($this->wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(100000)
        ->and($profile->fresh()->online_status)->toBe('online');
});

test('scheduled consultation reserves a slot and only activates in its window', function () {
    $this->travelTo(now()->setDate(2026, 12, 14)->setTime(10, 0)); // Monday
    [$customer, $astrologer, $profile] = consultationPair(100000);
    $profile->schedule()->create([
        'slot_duration_minutes' => 30, 'buffer_minutes' => 0,
        'minimum_notice_minutes' => 0, 'max_advance_days' => 30,
    ]);
    $profile->availability()->create([
        'weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00', 'timezone' => 'Asia/Kathmandu',
    ]);

    $scheduledAt = now()->setTime(12, 0);
    $session = $this->consultations->createScheduled($customer, $profile, 'chat', $scheduledAt, 30);
    expect($session->request->mode)->toBe('scheduled')
        ->and($session->request->slot_reservation_id)->not->toBeNull()
        ->and($session->rate_paisa_per_minute)->toBe(2000);

    $this->consultations->accept($astrologer, $session);
    expect($profile->fresh()->online_status)->toBe('online'); // future booking: not busy

    expect(fn () => $this->consultations->activate($session->refresh()))
        ->toThrow(ConsultationStateException::class);

    $this->travelTo(now()->setTime(11, 50)); // inside ±15 min window
    $this->consultations->activate($session->refresh());
    expect($session->refresh()->state)->toBe('active')
        ->and($profile->fresh()->online_status)->toBe('busy');

    $this->travel(90)->seconds();
    $ended = $this->consultations->end($customer, $session->refresh());
    expect($ended->gross_paisa)->toBe(2000)
        ->and($profile->fresh()->online_status)->toBe('online');
});

test('dispute refund claws back earnings and commission proportionally', function () {
    [$customer, $astrologer, , $session] = activeChatSession($this);
    $this->travel(150)->seconds();
    $this->billing->tick($session->refresh());
    $this->travel(45)->seconds();
    $this->consultations->end($customer, $session->refresh());
    // gross 5500, commission 1100, net pending 4400, customer available 94500.

    $dispute = $this->consultations->dispute($customer, $session->refresh(), 'poor_quality', 'Disconnected often');
    expect($session->refresh()->state)->toBe('disputed');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    expect(fn () => $this->consultations->resolveDispute($admin, $dispute, 'too much', 5501))
        ->toThrow(InvalidArgumentException::class);

    $resolved = $this->consultations->resolveDispute($admin, $dispute->refresh(), 'Half refund', 2750);
    expect($resolved->status)->toBe('resolved')
        ->and($resolved->refund_paisa)->toBe(2750)
        ->and($resolved->journal_entry_id)->not->toBeNull()
        ->and($resolved->metadata['commission_reversed_paisa'])->toBe(550)
        ->and($resolved->metadata['astrologer_debited_paisa'])->toBe(2200)
        ->and($resolved->metadata['receivable_paisa'])->toBe(0)
        ->and($session->refresh()->state)->toBe('completed')
        ->and($this->wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(97250)
        ->and($this->wallets->earningsWallet($astrologer)->pending_paisa)->toBe(2200);
});

test('seeder is idempotent: settings, permissions, grants, templates', function () {
    $counts = fn () => [
        Setting::where('key', 'like', 'consultation.%')->count(),
        Permission::where('slug', 'like', 'consultations.%')->count(),
        NotificationTemplate::where('key', 'like', 'consultation_%')->count(),
        DB::table('role_permissions')->count(),
    ];
    $before = $counts();
    $this->seed(ConsultationSeeder::class);
    expect($counts())->toBe($before)
        ->and($before[0])->toBe(18)
        ->and($before[1])->toBe(6);

    $settings = app(SettingsService::class);
    expect($settings->get('consultation.billing_interval_seconds'))->toBe(60)
        ->and($settings->get('consultation.free_intro_enabled'))->toBeFalse()
        ->and($settings->get('consultation.agora_app_certificate'))->toBe('')
        ->and($settings->isEncrypted('consultation.agora_app_certificate'))->toBeTrue()
        ->and($settings->isEncrypted('consultation.agora_notification_secret'))->toBeTrue();

    $support = User::factory()->create();
    $support->assignRole('support_agent');
    $finance = User::factory()->create();
    $finance->assignRole('finance_manager');
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    expect($support->hasPermission('consultations.view'))->toBeTrue()
        ->and($support->hasPermission('consultations.disputes.resolve'))->toBeTrue()
        ->and($support->hasPermission('consultations.adjust'))->toBeFalse()
        ->and($finance->hasPermission('consultations.billing.view'))->toBeTrue()
        ->and($finance->hasPermission('consultations.adjust'))->toBeTrue()
        ->and($finance->hasPermission('consultations.view'))->toBeFalse()
        ->and($admin->hasPermission('consultations.messages.view'))->toBeTrue();
});
