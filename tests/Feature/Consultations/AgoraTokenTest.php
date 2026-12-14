<?php

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Consultations\Models\CallEvent;
use App\Modules\Consultations\Rtc\AgoraAccessToken2;
use App\Modules\Consultations\Services\ConsultationService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\ConsultationSeeder;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\MarketplaceSeeder;

/*
 * Phase 4 part B: Agora AccessToken2 structure + token endpoint +
 * webhook. No official fixed test vector was obtainable, so the token
 * is verified structurally: prefix, base64+zlib round-trip, exact
 * field layout, and HMAC signature recomputation from the packed bytes.
 */

beforeEach(function () {
    $this->seed([FinanceSeeder::class, MarketplaceSeeder::class, ConsultationSeeder::class]);
});

function agoraConfigure(): void
{
    $settings = app(SettingsService::class);
    $settings->set('consultation.agora_app_id', 'test-app-id-1234567890abcdef');
    $settings->set('consultation.agora_app_certificate', 'test-app-certificate-0123456789');
    $settings->set('consultation.agora_notification_secret', 'test-notification-secret');
}

function agoraPair(): array
{
    $customer = User::factory()->create();
    $customer->assignRole('customer');
    $astrologer = User::factory()->create();
    $astrologer->assignRole('astrologer');
    $profile = AstrologerProfile::factory()->approved()->online()->create(['user_id' => $astrologer->id]);
    $wallets = app(WalletService::class);
    $wallets->adjust($wallets->customerWallet($customer), 200000, 'test funds', 'agora-fund-'.$customer->id);

    return [$customer, $astrologer, $profile];
}

/** Decode a 007 token into [signature, signingInfo, fields...]. */
function agoraDecode(string $token): array
{
    expect($token)->toStartWith('007');
    $raw = gzuncompress(base64_decode(substr($token, 3), true));
    expect($raw)->not->toBeFalse();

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
    $readUint32 = function () use ($raw, &$offset) {
        $value = unpack('V', substr($raw, $offset, 4))[1];
        $offset += 4;

        return $value;
    };

    $signature = $readString();
    $signingInfoStart = $offset;
    $appId = $readString();
    $issueTs = $readUint32();
    $expire = $readUint32();
    $salt = $readUint32();
    $serviceCount = $readUint16();
    $serviceType = $readUint16();
    $privilegeCount = $readUint16();
    $privileges = [];
    for ($i = 0; $i < $privilegeCount; $i++) {
        $privileges[$readUint16()] = $readUint32();
    }
    $channel = $readString();
    $uid = $readString();

    return [
        'signature' => $signature,
        'signing_info' => substr($raw, $signingInfoStart),
        'app_id' => $appId,
        'issue_ts' => $issueTs,
        'expire' => $expire,
        'salt' => $salt,
        'service_count' => $serviceCount,
        'service_type' => $serviceType,
        'privileges' => $privileges,
        'channel' => $channel,
        'uid' => $uid,
        'consumed_all' => $offset === strlen($raw),
    ];
}

test('AccessToken2 structure: fields, privileges, expiry duration, signature', function () {
    $token = AgoraAccessToken2::buildRtcToken(
        'my-app-id', 'my-certificate', 'consultation-abc', 42, 3600,
        issueTs: 1700000000, salt: 12345678,
    );

    $decoded = agoraDecode($token);
    expect($decoded['app_id'])->toBe('my-app-id')
        ->and($decoded['issue_ts'])->toBe(1700000000)
        // AccessToken2 packs a relative validity duration, not a timestamp.
        ->and($decoded['expire'])->toBe(3600)
        ->and($decoded['salt'])->toBe(12345678)
        ->and($decoded['service_count'])->toBe(1)
        ->and($decoded['service_type'])->toBe(1) // RTC
        ->and($decoded['privileges'])->toBe([1 => 3600, 2 => 3600, 3 => 3600, 4 => 3600])
        ->and($decoded['channel'])->toBe('consultation-abc')
        ->and($decoded['uid'])->toBe('42')
        ->and($decoded['consumed_all'])->toBeTrue();

    // Recompute the signature from the packed bytes exactly as Agora does.
    $signingKey = hash_hmac(
        'sha256',
        hash_hmac('sha256', 'my-certificate', pack('V', 1700000000), true),
        pack('V', 12345678),
        true,
    );
    $expected = hash_hmac('sha256', $decoded['signing_info'], $signingKey, true);
    expect(hash_equals($expected, $decoded['signature']))->toBeTrue();

    // Deterministic for fixed issueTs/salt; different salt => different token.
    expect(AgoraAccessToken2::buildRtcToken('my-app-id', 'my-certificate', 'consultation-abc', 42, 3600, 1700000000, 12345678))
        ->toBe($token)
        ->and(AgoraAccessToken2::buildRtcToken('my-app-id', 'my-certificate', 'consultation-abc', 42, 3600, 1700000000, 87654321))
        ->not->toBe($token);
});

test('rtc token endpoint: participant audio session, renewal shape, no certificate leak', function () {
    agoraConfigure();
    [$customer, $astrologer, $profile] = agoraPair();
    $service = app(ConsultationService::class);
    $session = $service->createInstant($customer, $profile, 'video');
    $service->accept($astrologer, $session);

    $response = $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/rtc-token");
    $response->assertOk()
        ->assertJsonPath('data.app_id', 'test-app-id-1234567890abcdef')
        ->assertJsonPath('data.channel', $session->channel_name)
        ->assertJsonPath('data.uid', $customer->id)
        ->assertJsonPath('data.provider', 'agora');
    expect($response->json('data.token'))->toStartWith('007')
        ->and($response->getContent())->not->toContain('test-app-certificate')
        ->and(strtotime($response->json('data.expires_at')))->toBeGreaterThan(time())
        ->and(strtotime($response->json('data.expires_at')))->toBeLessThanOrEqual(time() + 3600);

    $decoded = agoraDecode($response->json('data.token'));
    expect($decoded['channel'])->toBe($session->channel_name)
        ->and($decoded['uid'])->toBe((string) $customer->id)
        ->and($decoded['expire'])->toBeLessThanOrEqual(3600);

    // Astrologer gets own uid; stranger is forbidden.
    $this->actingAs($astrologer)->postJson("/consultations/{$session->uuid}/rtc-token")
        ->assertOk()->assertJsonPath('data.uid', $astrologer->id);
    $stranger = User::factory()->create();
    $this->actingAs($stranger)->postJson("/consultations/{$session->uuid}/rtc-token")
        ->assertForbidden();
});

test('rtc token: unconfigured Agora is honest 503, chat type and early state rejected', function () {
    [$customer, $astrologer, $profile] = agoraPair();
    $service = app(ConsultationService::class);

    // Audio creation itself is blocked while Agora is unconfigured.
    $this->actingAs($customer)->postJson('/consultations', [
        'astrologer_slug' => $profile->slug, 'type' => 'audio', 'mode' => 'instant',
    ])->assertStatus(503)->assertJsonPath('error.code', 'agora_not_configured');

    // Chat session: token endpoint rejects non-RTC type.
    agoraConfigure();
    $chat = $service->createInstant($customer, $profile, 'chat');
    $service->accept($astrologer, $chat);
    $this->actingAs($customer)->postJson("/consultations/{$chat->uuid}/rtc-token")
        ->assertStatus(422);

    // Video session still requested (not accepted): state rejected.
    $service->cancel($customer, $chat->refresh());
    $video = $service->createInstant($customer, $profile, 'video');
    $this->actingAs($customer)->postJson("/consultations/{$video->uuid}/rtc-token")
        ->assertStatus(422)->assertJsonPath('error.code', 'consultation_state');
});

test('call events are recorded idempotently and update presence', function () {
    agoraConfigure();
    [$customer, $astrologer, $profile] = agoraPair();
    $service = app(ConsultationService::class);
    $session = $service->createInstant($customer, $profile, 'audio');
    $service->accept($astrologer, $session);

    $payload = [
        'event_type' => 'joined',
        'client_event_id' => 'evt-1',
        'payload' => ['uid' => $customer->id],
    ];
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/call-events", $payload)
        ->assertCreated();
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/call-events", $payload)
        ->assertCreated();
    expect(CallEvent::where('consultation_session_id', $session->id)->count())->toBe(1)
        ->and($session->participants()->where('user_id', $customer->id)->first()->connection_status)
        ->toBe('connected')
        ->and($session->callSessions()->first()->status)->toBe('active');

    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/call-events", [
        'event_type' => 'bogus',
    ])->assertStatus(422);
});

test('agora webhook: unconfigured 503, bad signature 401, valid + duplicate recorded once', function () {
    [$customer, $astrologer, $profile] = agoraPair();
    $service = app(ConsultationService::class);

    // No secret yet: never accept unsigned notifications.
    $this->postJson('/api/v1/webhooks/agora', ['noticeId' => 'n1'])->assertStatus(503);

    agoraConfigure();
    $session = $service->createInstant($customer, $profile, 'video');
    $service->accept($astrologer, $session);

    $body = json_encode([
        'noticeId' => 'notice-123',
        'eventType' => 101,
        'notifyMs' => 1700000000000,
        'payload' => ['channelName' => $session->channel_name, 'uid' => $customer->id],
    ]);

    // Bad signature.
    $this->call('POST', '/api/v1/webhooks/agora', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AGORA_SIGNATURE' => 'deadbeef',
    ], $body)->assertStatus(401);
    expect(CallEvent::count())->toBe(0);

    // Valid signature (Agora-Signature), then duplicate delivery.
    $signature = hash_hmac('sha256', $body, 'test-notification-secret');
    $headers = [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AGORA_SIGNATURE' => $signature,
    ];
    $this->call('POST', '/api/v1/webhooks/agora', [], [], [], $headers, $body)
        ->assertOk()->assertJsonPath('data.recorded', true)
        ->assertJsonPath('data.duplicate', false);
    $this->call('POST', '/api/v1/webhooks/agora', [], [], [], $headers, $body)
        ->assertOk()->assertJsonPath('data.duplicate', true);
    expect(CallEvent::where('source', 'provider')->count())->toBe(1)
        ->and(CallEvent::first()->event_type)->toBe('webhook.101');

    // V2 header is accepted too; unknown channel is acknowledged unrecorded.
    $body2 = json_encode([
        'noticeId' => 'notice-999',
        'eventType' => 102,
        'payload' => ['channelName' => 'consultation-unknown'],
    ]);
    $this->call('POST', '/api/v1/webhooks/agora', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AGORA_SIGNATURE_V2' => hash_hmac('sha256', $body2, 'test-notification-secret'),
    ], $body2)->assertOk()->assertJsonPath('data.recorded', false);
});
