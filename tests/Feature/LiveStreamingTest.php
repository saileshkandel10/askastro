<?php

use App\Http\Controllers\Admin\GiftAdminController;
use App\Http\Controllers\Admin\LiveAdminController;
use App\Http\Controllers\Api\V1\Live\AdminGiftApiController;
use App\Http\Controllers\Api\V1\Live\AdminLiveApiController;
use App\Http\Controllers\Api\V1\Live\GiftApiController;
use App\Http\Controllers\Api\V1\Live\LiveApiController;
use App\Http\Controllers\Api\V1\Live\ReplayWebhookController;
use App\Http\Controllers\Live\GiftController;
use App\Http\Controllers\Live\LiveController;
use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerFavorite;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Services\LiveSessionService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\LiveSeeder;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/*
 * Phase 6 live streaming. Routes are registered here (guarded) exactly
 * as in docs/phase6-integration-live.md until the coordinator lands
 * them in routes/web.php + routes/api.php; after integration the
 * guard makes this a no-op and tests hit the real routes.
 */
function liveTestRegisterRoutes(): void
{
    if (Route::has('live.index')) {
        return;
    }

    Route::middleware('web')->group(function () {
        Route::get('/live', [LiveController::class, 'index'])->name('live.index');
        Route::get('/gifts', [GiftController::class, 'catalog'])->name('gifts.catalog');
        Route::post('/live/{live}/join', [LiveController::class, 'join'])->whereNumber('live')->name('live.join');
        Route::post('/live/{live}/heartbeat', [LiveController::class, 'heartbeat'])->whereNumber('live')->name('live.heartbeat');
        Route::post('/live/{live}/leave', [LiveController::class, 'leave'])->whereNumber('live')->name('live.leave');
        Route::post('/live/{live}/token', [LiveController::class, 'token'])->whereNumber('live')->name('live.token');
        Route::get('/live/{live}/state', [LiveController::class, 'state'])->whereNumber('live')->name('live.state');
        Route::get('/live/{live}/messages', [LiveController::class, 'messages'])->whereNumber('live')->name('live.messages.index');
        Route::get('/live/{live}/replay', [LiveController::class, 'replay'])->whereNumber('live')->name('live.replay');
        Route::get('/live/{live}', [LiveController::class, 'show'])->whereNumber('live')->name('live.show');

        Route::middleware(['auth', 'email.verified'])->group(function () {
            Route::get('/live/create', [LiveController::class, 'create'])->middleware('permission:live.host')->name('live.create');
            Route::post('/live', [LiveController::class, 'store'])->middleware('permission:live.host')->name('live.store');
            Route::get('/live/manage', [LiveController::class, 'manage'])->middleware('permission:live.host')->name('live.manage');
            Route::put('/live/{live}', [LiveController::class, 'update'])->whereNumber('live')->name('live.update');
            Route::post('/live/{live}/go-live', [LiveController::class, 'goLive'])->whereNumber('live')->name('live.go-live');
            Route::post('/live/{live}/end', [LiveController::class, 'end'])->whereNumber('live')->name('live.end');
            Route::post('/live/{live}/cancel', [LiveController::class, 'cancel'])->whereNumber('live')->name('live.cancel');
            Route::post('/live/{live}/slow-mode', [LiveController::class, 'slowMode'])->whereNumber('live')->name('live.slow-mode');
            Route::post('/live/{live}/replay', [LiveController::class, 'attachReplay'])->whereNumber('live')->name('live.replay.attach');
            Route::post('/live/{live}/messages', [LiveController::class, 'storeMessage'])->whereNumber('live')->name('live.messages.store');
            Route::delete('/live/{live}/messages/{message}', [LiveController::class, 'deleteMessage'])->whereNumber(['live', 'message'])->name('live.messages.destroy');
            Route::post('/live/{live}/restrict', [LiveController::class, 'restrict'])->whereNumber('live')->name('live.restrict');
            Route::post('/live/{live}/unrestrict', [LiveController::class, 'unrestrict'])->whereNumber('live')->name('live.unrestrict');
            Route::post('/live/{live}/gifts', [LiveController::class, 'sendGift'])->whereNumber('live')->name('live.gifts.send');
            Route::post('/astrologers/{slug}/gifts', [GiftController::class, 'sendToProfile'])->name('astrologers.gifts.send');
            Route::get('/gifts/history', [GiftController::class, 'history'])->name('gifts.history');

            Route::middleware('permission:dashboard.admin.view')->prefix('admin')->name('admin.')->group(function () {
                Route::get('/live', [LiveAdminController::class, 'index'])->middleware('permission:live.admin.view,live.moderate')->name('live.index');
                Route::get('/live/{live}', [LiveAdminController::class, 'show'])->whereNumber('live')->middleware('permission:live.admin.view,live.moderate')->name('live.show');
                Route::post('/live/{live}/force-end', [LiveAdminController::class, 'forceEnd'])->whereNumber('live')->middleware('permission:live.admin.update,live.moderate')->name('live.force-end');
                Route::post('/live/{live}/cancel', [LiveAdminController::class, 'cancel'])->whereNumber('live')->middleware('permission:live.admin.update,live.moderate')->name('live.cancel');
                Route::delete('/live/{live}/messages/{message}', [LiveAdminController::class, 'deleteMessage'])->whereNumber(['live', 'message'])->middleware('permission:live.admin.update,live.moderate')->name('live.messages.destroy');
                Route::post('/live/{live}/replay', [LiveAdminController::class, 'attachReplay'])->whereNumber('live')->middleware('permission:live.admin.update')->name('live.replay.attach');
                Route::get('/gifts', [GiftAdminController::class, 'index'])->middleware('permission:gifts.admin.view')->name('gifts.index');
                Route::post('/gifts', [GiftAdminController::class, 'store'])->middleware('permission:gifts.admin.update')->name('gifts.store');
                Route::put('/gifts/commission', [GiftAdminController::class, 'updateCommission'])->middleware('permission:gifts.admin.update')->name('gifts.commission');
                Route::put('/gifts/{gift}', [GiftAdminController::class, 'update'])->whereNumber('gift')->middleware('permission:gifts.admin.update')->name('gifts.update');
                Route::delete('/gifts/{gift}', [GiftAdminController::class, 'destroy'])->whereNumber('gift')->middleware('permission:gifts.admin.update')->name('gifts.destroy');
            });
        });
    });

    Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(function () {
        Route::get('/live', [LiveApiController::class, 'index'])->name('live.index');
        Route::get('/gifts', [GiftApiController::class, 'catalog'])->name('gifts.catalog');
        Route::post('/webhooks/live-replay', ReplayWebhookController::class)->name('webhooks.live-replay');
        Route::post('/live/{live}/join', [LiveApiController::class, 'join'])->whereNumber('live')->name('live.join');
        Route::post('/live/{live}/heartbeat', [LiveApiController::class, 'heartbeat'])->whereNumber('live')->name('live.heartbeat');
        Route::post('/live/{live}/leave', [LiveApiController::class, 'leave'])->whereNumber('live')->name('live.leave');
        Route::post('/live/{live}/token', [LiveApiController::class, 'token'])->whereNumber('live')->name('live.token');
        Route::get('/live/{live}/state', [LiveApiController::class, 'state'])->whereNumber('live')->name('live.state');
        Route::get('/live/{live}/messages', [LiveApiController::class, 'messages'])->whereNumber('live')->name('live.messages.index');
        Route::get('/live/{live}/replay', [LiveApiController::class, 'replay'])->whereNumber('live')->name('live.replay');
        Route::get('/astrologers/{astrologerProfileId}/live-badge', [LiveApiController::class, 'badge'])->whereNumber('astrologerProfileId')->name('astrologers.live-badge');
        Route::get('/live/{live}', [LiveApiController::class, 'show'])->whereNumber('live')->name('live.show');

        Route::middleware(['auth:sanctum', 'email.verified'])->group(function () {
            Route::post('/live', [LiveApiController::class, 'store'])->middleware('permission:live.host')->name('live.store');
            Route::get('/live/my', [LiveApiController::class, 'mySessions'])->middleware('permission:live.host')->name('live.my');
            Route::put('/live/{live}', [LiveApiController::class, 'update'])->whereNumber('live')->name('live.update');
            Route::post('/live/{live}/go-live', [LiveApiController::class, 'goLive'])->whereNumber('live')->name('live.go-live');
            Route::post('/live/{live}/end', [LiveApiController::class, 'end'])->whereNumber('live')->name('live.end');
            Route::post('/live/{live}/cancel', [LiveApiController::class, 'cancel'])->whereNumber('live')->name('live.cancel');
            Route::post('/live/{live}/slow-mode', [LiveApiController::class, 'slowMode'])->whereNumber('live')->name('live.slow-mode');
            Route::post('/live/{live}/replay', [LiveApiController::class, 'attachReplay'])->whereNumber('live')->name('live.replay.attach');
            Route::post('/live/{live}/messages', [LiveApiController::class, 'storeMessage'])->whereNumber('live')->name('live.messages.store');
            Route::delete('/live/{live}/messages/{message}', [LiveApiController::class, 'deleteMessage'])->whereNumber(['live', 'message'])->name('live.messages.destroy');
            Route::post('/live/{live}/restrict', [LiveApiController::class, 'restrict'])->whereNumber('live')->name('live.restrict');
            Route::post('/live/{live}/unrestrict', [LiveApiController::class, 'unrestrict'])->whereNumber('live')->name('live.unrestrict');
            Route::post('/live/{live}/gifts', [LiveApiController::class, 'sendGift'])->whereNumber('live')->name('live.gifts.send');
            Route::post('/astrologers/{slug}/gifts', [GiftApiController::class, 'sendToProfile'])->name('astrologers.gifts.send');
            Route::get('/gifts/history/sent', [GiftApiController::class, 'sentHistory'])->name('gifts.history.sent');
            Route::get('/gifts/history/received', [GiftApiController::class, 'receivedHistory'])->name('gifts.history.received');

            Route::middleware('permission:dashboard.admin.view')->prefix('admin')->name('admin.')->group(function () {
                Route::get('/live', [AdminLiveApiController::class, 'index'])->middleware('permission:live.admin.view,live.moderate')->name('live.index');
                Route::get('/live/{live}', [AdminLiveApiController::class, 'show'])->whereNumber('live')->middleware('permission:live.admin.view,live.moderate')->name('live.show');
                Route::post('/live/{live}/force-end', [AdminLiveApiController::class, 'forceEnd'])->whereNumber('live')->middleware('permission:live.admin.update,live.moderate')->name('live.force-end');
                Route::post('/live/{live}/cancel', [AdminLiveApiController::class, 'cancel'])->whereNumber('live')->middleware('permission:live.admin.update,live.moderate')->name('live.cancel');
                Route::delete('/live/{live}/messages/{message}', [AdminLiveApiController::class, 'deleteMessage'])->whereNumber(['live', 'message'])->middleware('permission:live.admin.update,live.moderate')->name('live.messages.destroy');
                Route::post('/live/{live}/replay', [AdminLiveApiController::class, 'attachReplay'])->whereNumber('live')->middleware('permission:live.admin.update')->name('live.replay.attach');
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
    liveTestRegisterRoutes();
});

/** @return array{0: User, 1: AstrologerProfile} approved astrologer host */
function liveTestHost(): array
{
    $user = User::factory()->create();
    $user->assignRole('astrologer');
    $profile = AstrologerProfile::factory()->approved()->create(['user_id' => $user->id]);

    return [$user, $profile];
}

function liveTestCustomer(): User
{
    $user = User::factory()->create();
    $user->assignRole('customer');

    return $user;
}

/** Schedule + go live through HTTP; returns the session. */
function liveTestGoLive($test, User $host, array $overrides = []): LiveSession
{
    $response = $test->actingAs($host)->postJson('/live', array_merge([
        'title' => 'Morning Jyotish live',
        'language' => 'ne',
    ], $overrides));
    $response->assertCreated();
    $id = $response->json('data.id');
    $test->actingAs($host)->postJson("/live/{$id}/go-live")->assertOk();

    return LiveSession::query()->findOrFail($id);
}

/** Drop the actingAs user so the next request is a true guest. */
function liveTestAsGuest($test): void
{
    auth()->logout();
    auth()->forgetGuards();
    app('session.store')->flush();
}

/** Decode RTC privilege keys from a 007 token. @return list<int> */
function liveTestTokenPrivileges(string $token): array
{
    expect($token)->toStartWith('007');
    $raw = gzuncompress(base64_decode(substr($token, 3), true));
    $offset = 0;
    $readString = function () use ($raw, &$offset) {
        $len = unpack('v', substr($raw, $offset, 2))[1];
        $offset += 2;
        $value = substr($raw, $offset, $len);
        $offset += $len;

        return $value;
    };
    $readUint16 = function () use ($raw, &$offset) {
        $value = unpack('v', substr($raw, $offset, 2))[1];
        $offset += 2;

        return $value;
    };
    $readString(); // signature
    $readString(); // app id
    $offset += 12; // issueTs, expire, salt
    $readUint16(); // service count
    $readUint16(); // service type
    $count = $readUint16();
    $privileges = [];
    for ($i = 0; $i < $count; $i++) {
        $privileges[] = $readUint16();
        $offset += 4;
    }

    return $privileges;
}

test('approved astrologer schedules a session and favoriters are notified in-app', function () {
    [$host, $profile] = liveTestHost();
    $fan = liveTestCustomer();
    AstrologerFavorite::create(['user_id' => $fan->id, 'astrologer_profile_id' => $profile->id]);

    $this->actingAs($host)->postJson('/live', [
        'title' => 'Shani transit talk',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'replay_visibility' => 'followers',
    ])->assertCreated()->assertJsonPath('data.status', 'scheduled');

    expect($fan->notifications()->count())->toBe(1)
        ->and($fan->notifications()->first()->data['key'])->toBe('live_scheduled');

    // Guest can view listing and room.
    $session = LiveSession::query()->firstOrFail();
    $this->get('/live')->assertOk();
    $this->get("/live/{$session->id}")->assertOk();
    $this->getJson('/api/v1/live')->assertOk()
        ->assertJsonPath('data.upcoming.0.id', $session->id);
});

test('non-astrologer and unapproved astrologer cannot host', function () {
    $customer = liveTestCustomer();
    $this->actingAs($customer)->postJson('/live', ['title' => 'Nope session'])
        ->assertForbidden();

    $pending = User::factory()->create();
    $pending->assignRole('astrologer'); // has live.host permission but profile not approved
    AstrologerProfile::factory()->pending()->create(['user_id' => $pending->id]);
    $this->actingAs($pending)->postJson('/live', ['title' => 'Pending session'])
        ->assertForbidden();

    expect(LiveSession::query()->count())->toBe(0);
});

test('only the owner can go live, end and cancel; invalid transitions are 422', function () {
    [$host] = liveTestHost();
    [$other] = liveTestHost();
    $session = liveTestGoLive($this, $host);

    // Already live: go-live again is a state error for the owner.
    $this->actingAs($host)->postJson("/live/{$session->id}/go-live")->assertStatus(422);
    // Another astrologer cannot end or cancel it.
    $this->actingAs($other)->postJson("/live/{$session->id}/end")->assertForbidden();
    $this->actingAs($other)->postJson("/live/{$session->id}/cancel")->assertForbidden();
    // Live sessions cannot be cancelled even by the owner.
    $this->actingAs($host)->postJson("/live/{$session->id}/cancel")->assertStatus(422);

    $this->actingAs($host)->postJson("/live/{$session->id}/end")
        ->assertOk()->assertJsonPath('data.status', 'ended');
    expect($session->refresh()->ended_at)->not->toBeNull();

    // Go-live notifies favoriters too.
    [$host2, $profile2] = liveTestHost();
    $fan = liveTestCustomer();
    AstrologerFavorite::create(['user_id' => $fan->id, 'astrologer_profile_id' => $profile2->id]);
    liveTestGoLive($this, $host2);
    expect($fan->notifications()->where('data->key', 'live_started')->count())->toBe(1);
});

test('agora token is an honest 503 when unconfigured and role-scoped when configured', function () {
    [$host] = liveTestHost();
    $viewer = liveTestCustomer();
    $session = liveTestGoLive($this, $host);

    $this->actingAs($host)->postJson("/live/{$session->id}/token")
        ->assertStatus(503)->assertJsonPath('error.code', 'feature_unavailable');
    $this->postJson("/api/v1/live/{$session->id}/token")
        ->assertStatus(503)->assertJsonPath('error.code', 'feature_unavailable');

    $settings = app(SettingsService::class);
    $settings->set('consultation.agora_app_id', 'test-app-id-1234567890abcdef');
    $settings->set('consultation.agora_app_certificate', 'test-app-certificate-0123456789');

    $hostToken = $this->actingAs($host)->postJson("/live/{$session->id}/token")
        ->assertOk()->assertJsonPath('data.role', 'host')
        ->assertJsonPath('data.channel', $session->channel_name)
        ->json('data');
    // Publisher: join + publish audio/video/data.
    expect(liveTestTokenPrivileges($hostToken['token']))->toBe([1, 2, 3, 4])
        ->and($hostToken['uid'])->toBe($host->id);

    $viewerToken = $this->actingAs($viewer)->postJson("/live/{$session->id}/token")
        ->assertOk()->assertJsonPath('data.role', 'audience')->json('data');
    // Audience: join only — a viewer can never publish into the channel.
    expect(liveTestTokenPrivileges($viewerToken['token']))->toBe([1]);

    // Guests get an audience token too (room is guest-viewable).
    liveTestAsGuest($this);
    $this->postJson("/live/{$session->id}/token", ['guest_token' => 'guest-abc'])
        ->assertOk()->assertJsonPath('data.role', 'audience');
});

test('viewer counter follows heartbeats and tracks peak and total', function () {
    [$host] = liveTestHost();
    $viewer = liveTestCustomer();
    $session = liveTestGoLive($this, $host);
    liveTestAsGuest($this);

    $guest = $this->postJson("/live/{$session->id}/join")->assertOk()->json('data');
    expect($guest['viewer_count'])->toBe(1)->and($guest['guest_token'])->not->toBeEmpty();

    $this->actingAs($viewer)->postJson("/live/{$session->id}/join")
        ->assertOk()->assertJsonPath('data.viewer_count', 2);

    // Re-joining does not double-count total viewers.
    $this->postJson("/live/{$session->id}/join", ['guest_token' => $guest['guest_token']])
        ->assertOk()->assertJsonPath('data.viewer_count', 2);
    expect($session->refresh()->total_viewers)->toBe(2)
        ->and($session->peak_viewers)->toBe(2);

    // Heartbeats expire after the 45s window: count drops to zero.
    $this->travel(46)->seconds();
    $this->getJson("/live/{$session->id}/state")
        ->assertOk()->assertJsonPath('data.session.viewer_count', 0);

    // A fresh heartbeat brings the guest back.
    $this->postJson("/live/{$session->id}/heartbeat", ['guest_token' => $guest['guest_token']])
        ->assertOk()->assertJsonPath('data.viewer_count', 1);
    $this->postJson("/live/{$session->id}/leave", ['guest_token' => $guest['guest_token']])
        ->assertOk()->assertJsonPath('data.viewer_count', 0);
});

test('chat enforces mute, ban and slow mode; delete is host/moderator only', function () {
    [$host] = liveTestHost();
    $viewer = liveTestCustomer();
    $other = liveTestCustomer();
    $session = liveTestGoLive($this, $host);

    // Guests cannot chat.
    liveTestAsGuest($this);
    $this->postJson("/live/{$session->id}/messages", ['body' => 'guest hi'])->assertUnauthorized();

    $messageId = $this->actingAs($viewer)
        ->postJson("/live/{$session->id}/messages", ['body' => 'Namaste!'])
        ->assertCreated()->json('data.message.id');

    // A random viewer cannot delete someone else's message; the host can.
    $this->actingAs($other)->deleteJson("/live/{$session->id}/messages/{$messageId}")
        ->assertForbidden();
    $this->actingAs($host)->deleteJson("/live/{$session->id}/messages/{$messageId}")
        ->assertOk()->assertJsonPath('data.message.is_deleted', true)
        ->assertJsonPath('data.message.body', null);

    // Mute blocks chat but not viewing.
    $this->actingAs($host)->postJson("/live/{$session->id}/restrict", [
        'user_id' => $viewer->id, 'type' => 'mute',
    ])->assertOk();
    $this->actingAs($viewer)->postJson("/live/{$session->id}/messages", ['body' => 'muted'])
        ->assertForbidden();
    $this->actingAs($viewer)->postJson("/live/{$session->id}/join")->assertOk();

    // Ban blocks joining and token issuance as well.
    $this->actingAs($host)->postJson("/live/{$session->id}/restrict", [
        'user_id' => $viewer->id, 'type' => 'ban', 'reason' => 'spam',
    ])->assertOk();
    $this->actingAs($viewer)->postJson("/live/{$session->id}/join")->assertForbidden();
    $this->actingAs($viewer)->postJson("/live/{$session->id}/token")->assertForbidden();

    // Unrestrict restores access.
    $this->actingAs($host)->postJson("/live/{$session->id}/unrestrict", ['user_id' => $viewer->id])
        ->assertOk();
    $this->actingAs($viewer)->postJson("/live/{$session->id}/messages", ['body' => 'back again'])
        ->assertCreated();

    // Slow mode: second message inside the window is rejected.
    $this->actingAs($host)->postJson("/live/{$session->id}/slow-mode", ['slow_mode_seconds' => 30])
        ->assertOk();
    $this->actingAs($viewer)->postJson("/live/{$session->id}/messages", ['body' => 'too fast'])
        ->assertStatus(422);
    $this->travel(31)->seconds();
    $this->actingAs($viewer)->postJson("/live/{$session->id}/messages", ['body' => 'slow ok'])
        ->assertCreated();

    // Polling cursor returns only newer messages.
    $state = $this->getJson("/live/{$session->id}/state?after_message_id={$messageId}")
        ->assertOk()->json('data');
    expect(collect($state['messages'])->pluck('id')->min())->toBeGreaterThan($messageId);
});

test('replay visibility: public, followers and none are enforced', function () {
    [$host, $profile] = liveTestHost();
    $fan = liveTestCustomer();
    $stranger = liveTestCustomer();
    AstrologerFavorite::create(['user_id' => $fan->id, 'astrologer_profile_id' => $profile->id]);

    $makeEnded = function (string $visibility) use ($host) {
        $session = liveTestGoLive($this, $host, ['replay_visibility' => $visibility]);
        $this->actingAs($host)->postJson("/live/{$session->id}/end")->assertOk();
        $this->actingAs($host)->postJson("/live/{$session->id}/replay", [
            'replay_url' => 'https://cdn.example.com/replay.mp4',
            'replay_visibility' => $visibility,
        ])->assertOk();

        return $session;
    };

    $public = $makeEnded('public');
    $this->getJson("/api/v1/live/{$public->id}/replay")->assertOk()
        ->assertJsonPath('data.replay_authorized', true)
        ->assertJsonPath('data.session.replay_url', 'https://cdn.example.com/replay.mp4');

    $followers = $makeEnded('followers');
    Sanctum::actingAs($fan);
    $this->getJson("/api/v1/live/{$followers->id}/replay")->assertOk()
        ->assertJsonPath('data.replay_authorized', true);
    Sanctum::actingAs($stranger);
    $this->getJson("/api/v1/live/{$followers->id}/replay")->assertOk()
        ->assertJsonPath('data.replay_authorized', false)
        ->assertJsonPath('data.session.replay_url', null);

    $none = $makeEnded('none');
    Sanctum::actingAs($fan);
    $this->getJson("/api/v1/live/{$none->id}/replay")
        ->assertJsonPath('data.replay_authorized', false);
    Sanctum::actingAs($host);
    $this->getJson("/api/v1/live/{$none->id}/replay")
        ->assertJsonPath('data.replay_authorized', true);
});

test('replay webhook is 503 unconfigured and signature-checked when configured', function () {
    [$host] = liveTestHost();
    $session = liveTestGoLive($this, $host);
    $this->actingAs($host)->postJson("/live/{$session->id}/end")->assertOk();

    $payload = ['live_session_id' => $session->id, 'replay_url' => 'https://cdn.example.com/r.mp4'];
    $this->postJson('/api/v1/webhooks/live-replay', $payload)
        ->assertStatus(503)->assertJsonPath('error.code', 'feature_unavailable');

    app(SettingsService::class)->set('live.replay_webhook_secret', 'webhook-secret');
    $body = json_encode($payload);
    $this->call('POST', '/api/v1/webhooks/live-replay', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_LIVE_SIGNATURE' => 'deadbeef',
    ], $body)->assertStatus(401);

    $this->call('POST', '/api/v1/webhooks/live-replay', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_LIVE_SIGNATURE' => hash_hmac('sha256', $body, 'webhook-secret'),
    ], $body)->assertOk();
    expect($session->refresh()->replay_url)->toBe('https://cdn.example.com/r.mp4');
});

test('admin can force-end and see stats; support can moderate; customers cannot', function () {
    [$host] = liveTestHost();
    $session = liveTestGoLive($this, $host);

    $customer = liveTestCustomer();
    $this->actingAs($customer)->get('/admin/live')->assertForbidden();
    $this->actingAs($customer)->postJson("/admin/live/{$session->id}/force-end")->assertForbidden();

    $support = User::factory()->create();
    $support->assignRole('support_agent'); // live.moderate + live.admin.view via LiveSeeder
    $this->actingAs($support)->get('/admin/live')->assertOk();

    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/live')->assertOk()
        ->assertJsonPath('data.stats.live_now', 1);
    $this->postJson("/api/v1/admin/live/{$session->id}/force-end")->assertOk()
        ->assertJsonPath('data.status', 'ended');
    expect($session->refresh()->status)->toBe('ended');
});

test('live badge service and API expose the current live session for a profile', function () {
    [$host, $profile] = liveTestHost();
    expect(app(LiveSessionService::class)->liveBadgeForProfile($profile->id))->toBeNull();

    $session = liveTestGoLive($this, $host);
    $badge = app(LiveSessionService::class)->liveBadgeForProfile($profile->id);
    expect($badge['is_live'])->toBeTrue()
        ->and($badge['live_session_id'])->toBe($session->id)
        ->and($badge['url'])->toBe("/live/{$session->id}");

    $this->getJson("/api/v1/astrologers/{$profile->id}/live-badge")->assertOk()
        ->assertJsonPath('data.badge.live_session_id', $session->id);
});

test('api parity: schedule, go live and chat over api v1', function () {
    [$host] = liveTestHost();
    $viewer = liveTestCustomer();

    Sanctum::actingAs($host);
    $id = $this->postJson('/api/v1/live', ['title' => 'API live session'])
        ->assertCreated()->json('data.id');
    $this->postJson("/api/v1/live/{$id}/go-live")->assertOk()
        ->assertJsonPath('data.status', 'live');

    Sanctum::actingAs($viewer);
    $this->postJson("/api/v1/live/{$id}/messages", ['body' => 'hello from api'])
        ->assertCreated()->assertJsonPath('data.message.body', 'hello from api');
    $this->getJson("/api/v1/live/{$id}/state")->assertOk()
        ->assertJsonPath('data.messages.0.body', 'hello from api');
});
