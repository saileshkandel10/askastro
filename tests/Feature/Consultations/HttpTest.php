<?php

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\AstrologerReview;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Consultations\Models\ConsultationDispute;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Services\ConsultationService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\ConsultationSeeder;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\MarketplaceSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/* Phase 4 part B: HTTP layer (web + admin + API parity). */

beforeEach(function () {
    $this->seed([FinanceSeeder::class, MarketplaceSeeder::class, ConsultationSeeder::class]);
});

/** Switch Sanctum bearer token between calls in one test. */
function consultationApiAs($test, string $token)
{
    auth()->forgetGuards();

    return $test->withToken($token);
}

function httpPair(int $fundPaisa = 100000): array
{
    $customer = User::factory()->create();
    $customer->assignRole('customer');
    $astrologer = User::factory()->create();
    $astrologer->assignRole('astrologer');
    $profile = AstrologerProfile::factory()->approved()->online()->create(['user_id' => $astrologer->id]);
    if ($fundPaisa > 0) {
        $wallets = app(WalletService::class);
        $wallets->adjust($wallets->customerWallet($customer), $fundPaisa, 'test funds', 'http-fund-'.$customer->id);
    }

    return [$customer, $astrologer, $profile];
}

/** Drive a chat session to completed over HTTP; returns [session, uuid]. */
function httpCompletedSession($test, User $customer, User $astrologer, AstrologerProfile $profile): ConsultationSession
{
    $created = $test->actingAs($customer)->postJson('/consultations', [
        'astrologer_slug' => $profile->slug, 'type' => 'chat', 'mode' => 'instant',
        'message' => 'Namaste',
    ])->assertCreated()->assertJsonPath('data.state', 'requested');
    $uuid = $created->json('data.uuid');

    $test->actingAs($astrologer)->postJson("/consultations/{$uuid}/accept")
        ->assertOk()->assertJsonPath('data.state', 'accepted');
    $test->actingAs($customer)->postJson("/consultations/{$uuid}/connect")
        ->assertOk()->assertJsonPath('data.state', 'connecting');
    $test->actingAs($astrologer)->postJson("/consultations/{$uuid}/activate")
        ->assertOk()->assertJsonPath('data.state', 'active');

    // 30s grace + 90s billable.
    $test->travel(120)->seconds();
    $test->actingAs($customer)->postJson("/consultations/{$uuid}/heartbeat")
        ->assertOk()->assertJsonPath('data.state', 'active');
    $test->actingAs($customer)->getJson("/consultations/{$uuid}/state")
        ->assertOk()->assertJsonStructure(['data' => ['state', 'server_now', 'remaining_funds_paisa', 'low_balance']]);

    $test->actingAs($customer)->postJson("/consultations/{$uuid}/end")
        ->assertOk()->assertJsonPath('data.state', 'completed')
        ->assertJsonPath('data.billed_seconds', 90);

    return ConsultationSession::where('uuid', $uuid)->firstOrFail();
}

test('web happy path: create, accept, connect, activate, end, review syncs aggregate', function () {
    [$customer, $astrologer, $profile] = httpPair();
    $session = httpCompletedSession($this, $customer, $astrologer, $profile);

    expect($session->gross_paisa)->toBe(3000); // 90s at NPR 20/min

    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/review", [
        'rating' => 5, 'body' => 'Very insightful.',
    ])->assertCreated()->assertJsonPath('data.review.rating', 5);

    // Phase 2 public review + profile aggregate synced.
    expect(AstrologerReview::where('consultation_id', $session->id)->count())->toBe(1)
        ->and($profile->fresh()->rating_count)->toBe(1)
        ->and((float) $profile->fresh()->rating_average)->toBe(5.0);

    // Second review rejected.
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/review", ['rating' => 4])
        ->assertStatus(422);

    // History + workspace Inertia pages.
    $this->actingAs($customer)->get('/consultations')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Consultations/Index')
            ->has('consultations', 1)
            ->where('consultations.0.uuid', $session->uuid));
    $this->actingAs($customer)->get("/consultations/{$session->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Consultations/Show')
            ->where('consultation.uuid', $session->uuid)
            ->where('consultation.state', 'completed')
            ->has('messages'));
    $this->actingAs($astrologer)->get('/astrologer/consultations')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Astrologer/Consultations/Index')
            ->has('incoming')
            ->where('earnings_estimate_paisa', $session->net_paisa));

    // Stranger cannot open the workspace.
    $stranger = User::factory()->create();
    $this->actingAs($stranger)->get("/consultations/{$session->uuid}")->assertForbidden();
});

test('create validation: insufficient funds 422, invalid state transitions 422', function () {
    [$customer, $astrologer, $profile] = httpPair(fundPaisa: 0);

    $this->actingAs($customer)->postJson('/consultations', [
        'astrologer_slug' => $profile->slug, 'type' => 'chat', 'mode' => 'instant',
    ])->assertStatus(422)->assertJsonPath('error.code', 'insufficient_funds');

    $wallets = app(WalletService::class);
    $wallets->adjust($wallets->customerWallet($customer), 100000, 'funds', 'http-fund2-'.$customer->id);
    $uuid = $this->actingAs($customer)->postJson('/consultations', [
        'astrologer_slug' => $profile->slug, 'type' => 'chat',
    ])->assertCreated()->json('data.uuid');

    // Customer cannot accept own request; end before active is a state error.
    $this->actingAs($customer)->postJson("/consultations/{$uuid}/accept")->assertStatus(422);
    $this->actingAs($customer)->postJson("/consultations/{$uuid}/end")
        ->assertStatus(422)->assertJsonPath('error.code', 'consultation_state');

    // Astrologer reject releases the hold.
    $this->actingAs($astrologer)->postJson("/consultations/{$uuid}/reject", ['reason' => 'Busy'])
        ->assertOk()->assertJsonPath('data.state', 'rejected');
    expect($wallets->customerWallet($customer)->refresh()->reserved_paisa)->toBe(0);
});

test('dispute via HTTP and admin resolve with refund', function () {
    [$customer, $astrologer, $profile] = httpPair();
    $session = httpCompletedSession($this, $customer, $astrologer, $profile);
    $walletBefore = app(WalletService::class)->customerWallet($customer)->refresh()->available_paisa;

    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/dispute", [
        'reason' => 'poor_quality', 'details' => 'Session dropped repeatedly.',
    ])->assertCreated()
        ->assertJsonPath('data.dispute.status', 'open')
        ->assertJsonPath('data.consultation.state', 'disputed');

    $dispute = ConsultationDispute::firstOrFail();
    $support = User::factory()->withRole('support_agent')->create();

    $this->actingAs($support)->get('/admin/consultations/disputes')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Consultations/Disputes')
            ->has('disputes', 1));

    $this->actingAs($support)->postJson("/admin/consultations/disputes/{$dispute->id}/resolve", [
        'resolution' => 'Partial refund for dropped session.',
        'refund_paisa' => 1000,
    ])->assertOk()->assertJsonPath('data.dispute.status', 'resolved');

    expect($session->fresh()->state)->toBe('completed')
        ->and(app(WalletService::class)->customerWallet($customer)->refresh()->available_paisa)
        ->toBe($walletBefore + 1000);
});

test('admin list/detail permissions, message content gating + audit, adjust, report', function () {
    [$customer, $astrologer, $profile] = httpPair();
    $session = httpCompletedSession($this, $customer, $astrologer, $profile);

    // Send a message in a second active session for message-content checks.
    $service = app(ConsultationService::class);
    $active = $service->createInstant($customer, $profile, 'chat');
    $service->accept($astrologer, $active);
    $service->markConnecting($active);
    $this->actingAs($customer)->postJson("/consultations/{$active->uuid}/messages", [
        'body' => 'private question',
    ])->assertCreated();

    // content_manager enters admin area but has no consultation permissions.
    $content = User::factory()->withRole('content_manager')->create();
    $this->actingAs($content)->get('/admin/consultations')->assertForbidden();
    $this->actingAs($customer)->get('/admin/consultations')->assertForbidden();

    // support_agent: view yes, message content no, billing no, adjust no.
    $support = User::factory()->withRole('support_agent')->create();
    $this->actingAs($support)->get('/admin/consultations?state=completed')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Consultations/Index')
            ->has('consultations', 1)
            ->where('report', null));
    $this->actingAs($support)->get("/admin/consultations/{$active->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Consultations/Show')
            ->where('messages', null)
            ->where('billing_logs', null));
    $this->actingAs($support)->getJson('/admin/consultations/report')->assertForbidden();
    $this->actingAs($support)->postJson("/admin/consultations/{$session->uuid}/adjust", [
        'amount_paisa' => 500, 'reason' => 'goodwill',
    ])->assertForbidden();

    // super_admin: message content visible + audit entry written.
    $admin = User::factory()->withRole('super_admin')->create();
    $this->actingAs($admin)->get("/admin/consultations/{$active->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Consultations/Show')
            ->has('messages', 1)
            ->where('messages.0.body', 'private question')
            ->has('billing_logs'));
    expect(AuditLog::where('action', 'consultation.messages_viewed')
        ->where('actor_id', $admin->id)->exists())->toBeTrue();

    // finance_manager: report + adjustment (audited, ledger-backed).
    $finance = User::factory()->withRole('finance_manager')->create();
    $report = $this->actingAs($finance)->getJson('/admin/consultations/report')
        ->assertOk();
    expect($report->json('data.totals.sessions'))->toBe(1)
        ->and($report->json('data.totals.gross_paisa'))->toBe($session->gross_paisa)
        ->and($report->json('data.by_type.0.type'))->toBe('chat');

    $before = app(WalletService::class)->customerWallet($customer)->refresh()->available_paisa;
    $this->actingAs($finance)->postJson("/admin/consultations/{$session->uuid}/adjust", [
        'amount_paisa' => 500, 'reason' => 'goodwill credit',
    ])->assertOk();
    expect(app(WalletService::class)->customerWallet($customer)->refresh()->available_paisa)
        ->toBe($before + 500)
        ->and(AuditLog::where('action', 'consultation.adjusted')->exists())->toBeTrue();
});

test('API v1 parity smoke: create/accept/state/messages/admin envelope', function () {
    [$customer, $astrologer, $profile] = httpPair();
    $customerToken = $customer->createToken('test')->plainTextToken;
    $astrologerToken = $astrologer->createToken('test')->plainTextToken;

    $created = consultationApiAs($this, $customerToken)->postJson('/api/v1/consultations', [
        'astrologer_slug' => $profile->slug, 'type' => 'chat', 'mode' => 'instant',
    ])->assertCreated()->assertJsonPath('success', true)
        ->assertJsonPath('data.state', 'requested');
    $uuid = $created->json('data.uuid');

    consultationApiAs($this, $astrologerToken)->getJson('/api/v1/astrologer/consultations')
        ->assertOk()->assertJsonCount(1, 'data.incoming');
    consultationApiAs($this, $astrologerToken)->postJson("/api/v1/consultations/{$uuid}/accept")
        ->assertOk()->assertJsonPath('data.state', 'accepted');
    consultationApiAs($this, $customerToken)->postJson("/api/v1/consultations/{$uuid}/connect")->assertOk();
    consultationApiAs($this, $customerToken)->postJson("/api/v1/consultations/{$uuid}/messages", [
        'body' => 'hello via api',
    ])->assertCreated()->assertJsonPath('data.message.body', 'hello via api');
    consultationApiAs($this, $customerToken)->getJson("/api/v1/consultations/{$uuid}/state")
        ->assertOk()->assertJsonPath('data.state', 'connecting');
    consultationApiAs($this, $customerToken)->getJson('/api/v1/consultations')
        ->assertOk()->assertJsonCount(1, 'data.consultations');

    // Domain error envelope on API.
    consultationApiAs($this, $customerToken)->postJson("/api/v1/consultations/{$uuid}/end")
        ->assertStatus(422)->assertJsonPath('error.code', 'consultation_state');

    // Admin API parity + permission denial.
    $admin = User::factory()->withRole('super_admin')->create();
    consultationApiAs($this, $admin->createToken('test')->plainTextToken)
        ->getJson('/api/v1/admin/consultations')
        ->assertOk()->assertJsonCount(1, 'data.consultations');
    consultationApiAs($this, $customerToken)->getJson('/api/v1/admin/consultations')->assertForbidden();
});

test('astrologer profile page exposes consultation actions props', function () {
    [$customer, , $profile] = httpPair();

    $this->get("/astrologers/{$profile->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('consultation_actions.wallet', null));

    $this->actingAs($customer)->get("/astrologers/{$profile->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Astrologers/Show')
            ->where('consultation_actions.agora_configured', false)
            ->where('consultation_actions.free_intro.enabled', false)
            ->where('consultation_actions.wallet.available_paisa', 100000)
            ->where('consultation_actions.is_own_profile', false));
});

test('free intro creation via HTTP respects the enabled setting', function () {
    [$customer, , $profile] = httpPair(fundPaisa: 0);

    // Disabled by default.
    $this->actingAs($customer)->postJson('/consultations', [
        'astrologer_slug' => $profile->slug, 'type' => 'chat', 'mode' => 'free_intro',
    ])->assertStatus(422);

    app(SettingsService::class)
        ->set('consultation.free_intro_enabled', true);
    $this->actingAs($customer)->postJson('/consultations', [
        'astrologer_slug' => $profile->slug, 'type' => 'chat', 'mode' => 'free_intro',
    ])->assertCreated()
        ->assertJsonPath('data.mode', 'free_intro')
        ->assertJsonPath('data.rate_paisa_per_minute', 0)
        ->assertJsonPath('data.free_intro.enabled', true);
});
