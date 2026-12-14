<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use App\Providers\AppServiceProvider;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('grouped settings update validates per type and coerces values', function () {
    $admin = User::factory()->withRole('admin')->create();
    $token = $admin->createToken('test')->plainTextToken;

    Setting::create([
        'key' => 'platform.feature_matrix', 'value' => Setting::encodeValue([]),
        'type' => 'json', 'group' => 'platform', 'is_public' => false,
        'is_encrypted' => false, 'label' => 'Feature matrix',
    ]);
    app(SettingsService::class)->forgetCache();

    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => [
            'maintenance.enabled' => 'false',
            'otp.expiry_minutes' => '10',
            'commission.default_percent' => '12.5',
            'platform.feature_matrix' => ['wallet' => true],
            'general.tagline' => 'Namaste Nepal',
        ],
    ])->assertOk()
        ->assertJsonPath('data.grouped_settings.maintenance.0.key', 'maintenance.enabled')
        ->assertJsonStructure(['data' => ['grouped_settings', 'setting_groups', 'changed_keys']]);

    $settings = app(SettingsService::class);
    expect($settings->get('maintenance.enabled'))->toBeFalse()
        ->and($settings->get('otp.expiry_minutes'))->toBe(10)
        ->and($settings->get('commission.default_percent'))->toBe(12.5)
        ->and($settings->get('platform.feature_matrix'))->toBe(['wallet' => true])
        ->and($settings->get('general.tagline'))->toBe('Namaste Nepal');

    // Invalid values per type are rejected.
    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['maintenance.enabled' => 'not-a-boolean'],
    ])->assertUnprocessable();
    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['otp.expiry_minutes' => 'soon'],
    ])->assertUnprocessable();
    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['social.facebook_url' => 'not a url'],
    ])->assertUnprocessable();
});

test('encrypted settings are write-only, masked and audit-redacted', function () {
    $admin = User::factory()->withRole('admin')->create();
    $token = $admin->createToken('test')->plainTextToken;

    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['email.smtp_password' => 'super-secret-value'],
    ])->assertOk();

    $index = $this->withToken($token)->getJson('/api/v1/admin/settings')->assertOk();
    expect($index->getContent())->not->toContain('super-secret-value')
        ->and($index->json('data.settings'))->not->toHaveKey('email.smtp_password');

    $emailGroup = collect($index->json('data.grouped_settings.email'))->keyBy('key');
    expect($emailGroup['email.smtp_password']['value'])->toBeNull()
        ->and($emailGroup['email.smtp_password']['is_encrypted'])->toBeTrue();

    // Blank keeps the existing secret.
    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['email.smtp_password' => '', 'email.smtp_host' => 'smtp.example.com'],
    ])->assertOk();
    expect(app(SettingsService::class)->get('email.smtp_password'))->toBe('super-secret-value');

    $audit = AuditLog::where('action', 'settings.updated')
        ->where('actor_id', $admin->id)->get()
        ->first(fn ($log) => ($log->changes['key'] ?? null) === 'email.smtp_password');
    expect($audit->changes['new'])->toBe('[redacted]');
});

test('logo upload stores the file, cleans up the old one and updates the setting', function () {
    Storage::fake('public');
    Storage::disk('public')->put('settings/general/old-logo.png', 'old');
    app(SettingsService::class)->set('general.logo', 'settings/general/old-logo.png');

    $admin = User::factory()->withRole('admin')->create();
    $token = $admin->createToken('test')->plainTextToken;

    $this->withToken($token)->post('/api/v1/admin/settings', [
        'settings' => ['general.logo' => UploadedFile::fake()->image('logo.png', 128, 128)],
    ], ['Accept' => 'application/json'])->assertOk();

    $path = app(SettingsService::class)->get('general.logo');
    expect($path)->toStartWith('settings/general/');
    Storage::disk('public')->assertExists($path);
    Storage::disk('public')->assertMissing('settings/general/old-logo.png');

    // Non-image uploads are rejected for image settings.
    $this->withToken($token)->post('/api/v1/admin/settings', [
        'settings' => ['general.logo' => UploadedFile::fake()->create('logo.php', 10, 'application/x-php')],
    ], ['Accept' => 'application/json'])->assertUnprocessable();
});

test('maintenance mode blocks public and customer routes but bypasses admin and login', function () {
    $settings = app(SettingsService::class);
    $settings->set('maintenance.enabled', true);
    $settings->set('maintenance.message', 'Back at 6pm NPT');

    $this->get('/')->assertStatus(503)
        ->assertInertia(fn (Assert $page) => $page->component('Maintenance')
            ->where('message', 'Back at 6pm NPT'));
    $this->get('/login')->assertOk();
    $this->getJson('/api/v1/health')->assertOk();
    $this->get('/manifest.webmanifest')->assertOk();

    $customer = User::factory()->withRole('customer')->create();
    $this->actingAs($customer)->get('/dashboard')->assertStatus(503);
    $customerToken = $customer->createToken('test')->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($customerToken)->getJson('/api/v1/profile')
        ->assertStatus(503)->assertJsonPath('error.code', 'maintenance');

    $admin = User::factory()->withRole('admin')->create();
    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($admin)->get('/admin/settings')->assertOk();
    $adminToken = $admin->createToken('test')->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($adminToken)->getJson('/api/v1/admin/settings')->assertOk();
});

test('manifest is generated from settings', function () {
    $settings = app(SettingsService::class);
    $settings->set('pwa.name', 'ASK ASTRO Nepal');
    $settings->set('pwa.theme_color', '#292448');

    $this->get('/manifest.webmanifest')->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('name', 'ASK ASTRO Nepal')
        ->assertJsonPath('theme_color', '#292448')
        ->assertJsonPath('display', 'standalone')
        ->assertJsonStructure(['icons']);
});

test('public settings are shared structured and only configured links render', function () {
    $settings = app(SettingsService::class);
    $settings->set('contact.email', 'namaste@example.com');
    $settings->set('social.facebook_url', 'https://facebook.com/askastro');
    $settings->set('platform.name', 'ASK ASTRO Test');

    $this->get('/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('platformSettings.name', 'ASK ASTRO Test')
            ->where('platformSettings.contact.email', 'namaste@example.com')
            ->where('platformSettings.social.facebook', 'https://facebook.com/askastro')
            ->where('platformSettings.registration_enabled', true)
            ->where('platform', fn ($platform) => ($platform['platform.name'] ?? null) === 'ASK ASTRO Test'));

    $structured = $settings->structuredPublicSettings();
    expect($structured['social'])->toHaveCount(1)
        ->and($structured['contact'])->not->toHaveKey('phone');
});

test('settings-driven mail config applies only when smtp is configured', function () {
    $settings = app(SettingsService::class);
    $settings->set('email.from_address', 'hello@askastro.example');
    $settings->set('email.from_name', 'ASK ASTRO Mail');
    $settings->set('email.mailer', 'smtp');
    $settings->set('email.smtp_host', 'smtp.example.com');
    $settings->set('email.smtp_port', 2525);
    $settings->set('email.smtp_username', 'mailer');
    $settings->set('email.smtp_password', 'smtp-secret');

    (new AppServiceProvider(app()))->boot();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.from.address'))->toBe('hello@askastro.example')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.example.com')
        ->and(config('mail.mailers.smtp.port'))->toBe(2525)
        ->and(config('mail.mailers.smtp.password'))->toBe('smtp-secret');
});
