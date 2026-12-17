<?php

use App\Models\User;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Settings\Models\Setting;

test('seeded roles and permission catalog are complete', function () {
    expect(Role::pluck('slug')->sort()->values()->all())->toBe(collect(config('askastro.roles'))->sort()->values()->all())
        ->and(Role::where('is_system', true)->count())->toBe(10)
        ->and(Permission::count())->toBe(count(config('askastro.permissions')));

    foreach (['users.view', 'roles.delete', 'permissions.update', 'settings.update',
        'feature-flags.create', 'audit-logs.view', 'countries.update', 'currencies.delete',
        'locales.view', 'notification-templates.create', 'translations.update',
        'dashboard.admin.view', 'profile.update'] as $slug) {
        $this->assertDatabaseHas('permissions', ['slug' => $slug]);
    }
});

test('permission matrix grants each role its intended scope', function () {
    $admin = User::factory()->admin()->create();
    expect($admin->hasPermission('settings.update'))->toBeTrue()
        ->and($admin->hasPermission('users.delete'))->toBeTrue()
        ->and($admin->hasPermission('permissions.view'))->toBeTrue()
        ->and($admin->hasPermission('permissions.update'))->toBeFalse()
        ->and($admin->hasPermission('roles.delete'))->toBeFalse();

    $finance = User::factory()->withRole('finance_manager')->create();
    expect($finance->hasAnyPermission(['settings.view', 'audit-logs.view', 'dashboard.admin.view']))->toBeTrue()
        ->and($finance->hasPermission('settings.update'))->toBeFalse();

    $support = User::factory()->withRole('support_agent')->create();
    expect($support->hasPermission('users.view'))->toBeTrue()
        ->and($support->hasPermission('audit-logs.view'))->toBeTrue()
        ->and($support->hasPermission('users.update'))->toBeFalse()
        ->and($support->hasPermission('settings.view'))->toBeFalse();

    $content = User::factory()->withRole('content_manager')->create();
    expect($content->hasAllPermissions([
        'notification-templates.create', 'translations.update', 'locales.view',
    ]))->toBeTrue()
        ->and($content->hasPermission('settings.update'))->toBeFalse();

    foreach (['astrologer', 'puja_provider', 'shop_vendor', 'instructor'] as $slug) {
        $user = User::factory()->withRole($slug)->create();
        expect($user->hasPermission('dashboard.view'))->toBeTrue()
            ->and($user->hasPermission('dashboard.admin.view'))->toBeFalse()
            ->and($user->hasPermission('settings.view'))->toBeFalse();
    }

    $customer = User::factory()->customer()->create();
    expect($customer->permissionSlugs())->toEqualCanonicalizing(['profile.view', 'profile.update', 'astrology.use', 'ai.use', 'puja.book', 'shop.buy', 'courses.learn'])
        ->and($customer->hasPermission('dashboard.admin.view'))->toBeFalse();
});

test('super admin bypasses the matrix even with no permission rows attached', function () {
    Role::where('slug', 'super_admin')->first()->permissions()->detach();
    $super = User::factory()->superAdmin()->create();

    expect($super->permissionSlugs())->toBe([])
        ->and($super->hasPermission('permissions.update'))->toBeTrue()
        ->and($super->can('settings.update'))->toBeTrue()
        ->and($super->can('viewAny', Setting::class))->toBeTrue();

    $this->actingAs($super)->get('/admin/settings')->assertOk();
});

test('gate abilities resolve permission slugs and policies', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->customer()->create();

    expect($admin->can('settings.view'))->toBeTrue()
        ->and($admin->can('manage-settings'))->toBeTrue()
        ->and($admin->can('viewAny', Setting::class))->toBeTrue()
        ->and($admin->can('update', Setting::class))->toBeTrue()
        ->and($admin->can('viewAny', User::class))->toBeTrue()
        ->and($admin->can('update', Role::class))->toBeTrue()
        ->and($customer->can('settings.view'))->toBeFalse()
        ->and($customer->can('viewAny', Setting::class))->toBeFalse()
        ->and($customer->can('view', $customer))->toBeTrue()
        ->and($customer->can('view', $admin))->toBeFalse();
});

test('permission middleware blocks an admin stripped of settings.view', function () {
    $settingsView = Permission::where('slug', 'settings.view')->first();
    Role::where('slug', 'admin')->first()->permissions()->detach($settingsView->id);

    $admin = User::factory()->admin()->create();
    $token = $admin->createToken('test')->plainTextToken;

    $this->actingAs($admin)->get('/admin/settings')->assertForbidden();
    $this->withToken($token)->getJson('/api/v1/admin/settings')->assertForbidden();

    // Other admin permissions are unaffected.
    $this->actingAs($admin)->get('/admin')->assertOk();
});

test('permission middleware allows a seeded admin on web and api', function () {
    $admin = User::factory()->admin()->create();
    $token = $admin->createToken('test')->plainTextToken;

    $this->actingAs($admin)->get('/admin/settings')->assertOk();
    $this->withToken($token)->getJson('/api/v1/admin/settings')->assertOk();
    $this->withToken($token)->putJson('/api/v1/admin/settings', [
        'settings' => ['platform.name' => 'ASK ASTRO'],
    ])->assertOk();
});

test('staff roles with dashboard.admin.view can reach the admin dashboard only within their permissions', function () {
    // Stage 2: admin area is permission-based. finance/support/content hold
    // dashboard.admin.view, so /admin opens; settings still requires
    // settings.view (finance only).
    foreach (['finance_manager', 'support_agent', 'content_manager'] as $slug) {
        $user = User::factory()->withRole($slug)->create();
        $this->actingAs($user)->get('/admin')->assertOk();
    }

    $finance = User::factory()->withRole('finance_manager')->create();
    $this->actingAs($finance)->get('/admin/settings')->assertOk();

    foreach (['support_agent', 'content_manager'] as $slug) {
        $user = User::factory()->withRole($slug)->create();
        $this->actingAs($user)->get('/admin/settings')->assertForbidden();
    }
});

test('role permissions relation and eager-loaded checks work', function () {
    $admin = User::factory()->admin()->create();
    $loaded = User::with('roles.permissions')->find($admin->id);

    expect($loaded->hasPermission('settings.view'))->toBeTrue()
        ->and(Role::where('slug', 'admin')->first()->permissions()->count())
        ->toBe(count(config('askastro.permissions')) - 2)
        ->and(Permission::where('slug', 'settings.view')->first()->roles->pluck('slug'))
        ->toContain('super_admin', 'admin', 'finance_manager');
});

test('user factory role states attach the right roles', function () {
    expect(User::factory()->admin()->create()->hasRole('admin'))->toBeTrue()
        ->and(User::factory()->customer()->create()->hasRole('customer'))->toBeTrue()
        ->and(User::factory()->astrologer()->create()->hasRole('astrologer'))->toBeTrue()
        ->and(User::factory()->superAdmin()->create()->isSuperAdmin())->toBeTrue()
        ->and(User::factory()->suspended()->create()->isActive())->toBeFalse();
});
