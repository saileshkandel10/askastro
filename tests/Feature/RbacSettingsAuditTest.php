<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Settings\Services\SettingsService;

test('seeded roles exist', function () {
    foreach (config('askastro.roles') as $slug) {
        $this->assertDatabaseHas('roles', ['slug' => $slug]);
    }
});

test('customers cannot access admin settings on web or api', function () {
    $customer = User::factory()->withRole('customer')->create();

    $this->actingAs($customer)->get('/admin/settings')->assertForbidden();

    $token = $customer->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/admin/settings')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
});

test('admins can view and update settings, and the change is audit-logged', function () {
    $admin = User::factory()->withRole('admin')->create();
    $token = $admin->createToken('test')->plainTextToken;

    $index = $this->withToken($token)->getJson('/api/v1/admin/settings')->assertOk();
    expect($index->json('data.settings')['platform.name'])->toBe('ASK ASTRO')
        ->and($index->json('data.settings')['commission.default_percent'])->toBe(20);

    $update = $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => [
            'platform.name' => 'ASK ASTRO Nepal',
            'commission.default_percent' => 25,
        ],
    ])->assertOk();
    expect($update->json('data.settings')['platform.name'])->toBe('ASK ASTRO Nepal')
        ->and($update->json('data.settings')['commission.default_percent'])->toBe(25);

    expect(app(SettingsService::class)->get('platform.name'))->toBe('ASK ASTRO Nepal');

    $audit = AuditLog::where('action', 'settings.updated')
        ->where('actor_id', $admin->id)
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->changes['key'])->toBe('commission.default_percent')
        ->and($audit->changes['old'])->toBe(20)
        ->and($audit->changes['new'])->toBe(25);
});

test('super_admin can open the web admin settings page', function () {
    $superAdmin = User::factory()->withRole('super_admin')->create();

    $this->actingAs($superAdmin)->get('/admin/settings')->assertOk();
});

test('unknown or invalid settings are rejected', function () {
    $admin = User::factory()->withRole('admin')->create();
    $token = $admin->createToken('test')->plainTextToken;

    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['evil.key' => 'x'],
    ])->assertUnprocessable();

    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['commission.default_percent' => 150],
    ])->assertUnprocessable();

    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['platform.default_locale' => 'fr'],
    ])->assertUnprocessable();
});

test('admin can sync user roles and the change is audit-logged', function () {
    $admin = User::factory()->withRole('admin')->create();
    $customer = User::factory()->withRole('customer')->create();
    $token = $admin->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->putJson("/api/v1/admin/users/{$customer->id}/roles", [
            'roles' => ['customer', 'astrologer'],
        ])
        ->assertOk()
        ->assertJsonPath('data.user.roles', ['astrologer', 'customer']);

    expect($customer->fresh()->hasRole('astrologer'))->toBeTrue();

    $audit = AuditLog::where('action', 'identity.roles_synced')
        ->where('actor_id', $admin->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->changes['new'])->toContain('astrologer');
});

test('customers cannot sync roles', function () {
    $customer = User::factory()->withRole('customer')->create();
    $other = User::factory()->withRole('customer')->create();
    $token = $customer->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->putJson("/api/v1/admin/users/{$other->id}/roles", ['roles' => ['admin']])
        ->assertForbidden();

    expect($other->fresh()->hasRole('admin'))->toBeFalse();
});

test('settings service falls back to defaults and caches updates', function () {
    $service = app(SettingsService::class);

    expect($service->get('platform.default_currency'))->toBe('NPR')
        ->and($service->get('missing.key', 'fallback'))->toBe('fallback');

    $service->set('platform.default_currency', 'INR');

    expect($service->get('platform.default_currency'))->toBe('INR');
    $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
});
