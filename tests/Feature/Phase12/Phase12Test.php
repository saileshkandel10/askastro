<?php
use App\Models\User;
use App\Modules\Mobile\Models\MobileDevice;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\Phase12Seeder;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => $this->seed(Phase12Seeder::class));

function p12User(string $role = 'customer'): User {
    $user = User::factory()->create(['password' => 'password123']);
    $user->assignRole($role);
    return $user;
}
function p12ForgetGuards(): void { app('auth')->forgetGuards(); }
function p12Device(array $over = []): array {
    return array_merge([
        'device_id' => 'install-uuid-0001', 'platform' => 'android',
        'push_token' => 'fcm-token-aaa', 'push_provider' => 'fcm',
        'app_version' => '1.0.0', 'build_number' => '1',
        'os_version' => '14', 'device_model' => 'Pixel 8',
        'locale' => 'ne', 'timezone' => 'Asia/Kathmandu',
        'notifications_enabled' => true,
    ], $over);
}

test('app config is public, envelope-shaped and reports version gate', function () {
    $this->getJson('/api/v1/app/config?platform=android&app_version=1.0.0')
        ->assertOk()->assertJsonPath('success', true)
        ->assertJsonPath('data.version.force_update', false)
        ->assertJsonPath('data.version.min_supported_version', '1.0.0')
        ->assertJsonPath('data.supported_locales', ['en', 'ne', 'hi'])
        ->assertJsonPath('data.maintenance.enabled', false);
    $this->getJson('/api/v1/app/version?platform=ios&app_version=0.9.0')
        ->assertOk()->assertJsonPath('data.version.force_update', true);
    $this->getJson('/api/v1/app/config?platform=windows')->assertUnprocessable();
});

test('app config force-update follows admin settings', function () {
    app(SettingsService::class)->set('mobile.min_supported_version_android', '2.0.0');
    $this->getJson('/api/v1/app/config?platform=android&app_version=1.5.0')
        ->assertJsonPath('data.version.force_update', true)
        ->assertJsonPath('data.version.min_supported_version', '2.0.0');
    $this->getJson('/api/v1/app/config?platform=android&app_version=2.0.0')
        ->assertJsonPath('data.version.force_update', false);
});

test('app config stays reachable during maintenance and reports it', function () {
    app(SettingsService::class)->set('maintenance.enabled', true);
    app(SettingsService::class)->set('maintenance.message', 'Back soon');
    $this->getJson('/api/v1/app/config')->assertOk()
        ->assertJsonPath('data.maintenance.enabled', true)
        ->assertJsonPath('data.maintenance.message', 'Back soon');
    $this->getJson('/api/v1/astrologers')->assertStatus(503);
});

test('device registration requires auth, validates, and never echoes push token', function () {
    $this->postJson('/api/v1/devices', p12Device())->assertUnauthorized();
    Sanctum::actingAs(p12User());
    $this->postJson('/api/v1/devices', p12Device(['platform' => 'windows']))
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['details' => ['platform']]]);
    $this->postJson('/api/v1/devices', p12Device(['locale' => 'fr']))
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['locale']]]);
    $res = $this->postJson('/api/v1/devices', p12Device())->assertCreated()
        ->assertJsonPath('data.device.has_push_token', true)
        ->assertJsonPath('data.device.locale', 'ne');
    expect($res->getContent())->not->toContain('fcm-token-aaa');
});

test('device register is an upsert; update and unregister are own-only', function () {
    $a = p12User(); $b = p12User();
    Sanctum::actingAs($a);
    $this->postJson('/api/v1/devices', p12Device())->assertCreated();
    $this->postJson('/api/v1/devices', p12Device(['app_version' => '1.1.0']))->assertCreated();
    expect(MobileDevice::count())->toBe(1)
        ->and(MobileDevice::first()->app_version)->toBe('1.1.0');

    Sanctum::actingAs($b);
    $this->putJson('/api/v1/devices/install-uuid-0001', ['app_version' => '9.9.9'])
        ->assertNotFound();
    $this->deleteJson('/api/v1/devices/install-uuid-0001')->assertNotFound();
    $this->getJson('/api/v1/devices')->assertOk()->assertJsonCount(0, 'data.devices');

    Sanctum::actingAs($a);
    $this->putJson('/api/v1/devices/install-uuid-0001', ['notifications_enabled' => false])
        ->assertOk()->assertJsonPath('data.device.notifications_enabled', false);
    $this->deleteJson('/api/v1/devices/install-uuid-0001')->assertOk();
    expect(MobileDevice::count())->toBe(0);
});

test('push token moves to the new account and detaches from the old', function () {
    $a = p12User(); $b = p12User();
    Sanctum::actingAs($a);
    $this->postJson('/api/v1/devices', p12Device())->assertCreated();
    Sanctum::actingAs($b);
    $this->postJson('/api/v1/devices', p12Device())->assertCreated();
    expect(MobileDevice::where('user_id', $a->id)->first()->push_token)->toBeNull()
        ->and(MobileDevice::where('user_id', $b->id)->first()->push_token)->toBe('fcm-token-aaa');
});

test('token refresh rotates and kills the old token', function () {
    $user = p12User();
    $old = $user->createToken('android')->plainTextToken;
    $res = $this->withToken($old)->postJson('/api/v1/auth/token/refresh')->assertOk();
    $new = $res->json('data.token');
    p12ForgetGuards();
    expect($new)->not->toBe($old)->and($user->tokens()->count())->toBe(1);
    $this->withToken($old)->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->withToken($new)->getJson('/api/v1/auth/me')->assertOk();
});

test('logout-all requires password and revokes tokens and devices', function () {
    $user = p12User();
    $token = $user->createToken('android')->plainTextToken;
    $user->createToken('ios');
    Sanctum::actingAs($user);
    $this->postJson('/api/v1/devices', p12Device())->assertCreated();
    p12ForgetGuards();
    $this->withToken($token)->postJson('/api/v1/auth/logout-all', ['password' => 'wrong'])
        ->assertUnprocessable();
    $this->withToken($token)->postJson('/api/v1/auth/logout-all', ['password' => 'password123'])
        ->assertOk()->assertJsonPath('data.revoked_tokens', 2);
    expect($user->tokens()->count())->toBe(0)
        ->and(MobileDevice::count())->toBe(0);
    p12ForgetGuards();
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

test('account deletion anonymizes, revokes access, keeps the row for ledger retention', function () {
    $user = p12User();
    $email = $user->email;
    $token = $user->createToken('android')->plainTextToken;
    Sanctum::actingAs($user);
    $this->postJson('/api/v1/devices', p12Device())->assertCreated();

    p12ForgetGuards();
    $this->withToken($token)->deleteJson('/api/v1/profile/account',
        ['password' => 'password123', 'confirm' => 'yes'])->assertUnprocessable();
    $this->withToken($token)->deleteJson('/api/v1/profile/account',
        ['password' => 'wrong', 'confirm' => 'DELETE'])->assertUnprocessable();
    $this->withToken($token)->deleteJson('/api/v1/profile/account',
        ['password' => 'password123', 'confirm' => 'DELETE'])->assertOk();

    $fresh = User::find($user->id);
    expect($fresh)->not->toBeNull()
        ->and($fresh->email)->not->toBe($email)
        ->and($fresh->name)->toBe('Deleted User')
        ->and($fresh->status->value)->toBe('deactivated')
        ->and($user->tokens()->count())->toBe(0)
        ->and(MobileDevice::count())->toBe(0);
    p12ForgetGuards();
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->postJson('/api/v1/auth/login',
        ['email' => $email, 'password' => 'password123'])->assertUnprocessable();
});

test('privileged accounts cannot self-delete', function () {
    $admin = p12User('admin');
    Sanctum::actingAs($admin);
    $this->deleteJson('/api/v1/profile/account',
        ['password' => 'password123', 'confirm' => 'DELETE'])->assertForbidden();
});

test('well-known link files exist with clearly marked TODO placeholders', function () {
    $aasa = file_get_contents(public_path('.well-known/apple-app-site-association'));
    $links = file_get_contents(public_path('.well-known/assetlinks.json'));
    expect($aasa)->toContain('TODO_TEAMID')->toContain('com.askastro.app')
        ->and(json_decode($aasa, true))->toBeArray()
        ->and($links)->toContain('TODO_REPLACE_WITH_PLAY_SIGNING_SHA256_FINGERPRINT')
        ->and(json_decode($links, true))->toBeArray();
});

test('phase 12 seeder is idempotent and preserves admin edits', function () {
    app(SettingsService::class)->set('mobile.min_supported_version_ios', '3.0.0');
    $this->seed(Phase12Seeder::class);
    $this->seed(Phase12Seeder::class);
    expect(app(SettingsService::class)->get('mobile.min_supported_version_ios'))->toBe('3.0.0');
});
