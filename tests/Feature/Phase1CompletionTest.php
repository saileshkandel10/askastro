<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\FeatureFlagSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Phase 1 Core completion criteria, exercised end-to-end over HTTP:
 *  1. A new customer can register, log in, land on the customer dashboard,
 *     update their profile, add an address and see their devices.
 *  2. A first super admin (register + assignRole, the documented bootstrap
 *     path) can log in to /admin and manage a user, a role, a permission,
 *     platform settings and a feature flag — all audit-logged.
 */

test('phase 1 completion: customer register, login, dashboard, profile, address, devices', function () {
    Notification::fake();

    // Register -> authenticated, customer role, customer dashboard.
    $this->post('/register', [
        'name' => 'Completion Customer', 'email' => 'completion-customer@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'terms' => true,
    ])->assertRedirect('/dashboard');

    $customer = User::where('email', 'completion-customer@example.com')->firstOrFail();
    expect($customer->roleSlugs())->toContain('customer');
    $this->assertAuthenticatedAs($customer);

    $this->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));

    // Logout, then log back in -> same dashboard.
    $this->post('/logout')->assertRedirect();
    $this->assertGuest();
    $this->post('/login', [
        'email' => 'completion-customer@example.com', 'password' => 'password123',
    ])->assertRedirect('/dashboard');

    // Update profile.
    $this->put('/profile', [
        'name' => 'Completion Customer Updated', 'locale' => 'ne',
        'timezone' => 'Asia/Kathmandu', 'bio' => 'Namaste',
    ])->assertRedirect();
    expect($customer->fresh()->name)->toBe('Completion Customer Updated')
        ->and($customer->fresh()->locale)->toBe('ne');

    // Add an address (first address becomes default).
    $this->post('/profile/addresses', [
        'line1' => 'Thamel', 'city' => 'Kathmandu', 'type' => 'home',
    ])->assertRedirect();
    $address = $customer->addresses()->firstOrFail();
    expect($address->city)->toBe('Kathmandu')
        ->and($address->is_default)->toBeTrue();

    // Devices: registration + login sessions are tracked and listed.
    expect($customer->devices()->count())->toBeGreaterThanOrEqual(1);
    $this->get('/profile/devices')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('devices'));
});

test('phase 1 completion: first super admin manages user, role, permission, settings, flag', function () {
    Notification::fake();
    $this->seed(FeatureFlagSeeder::class);

    // Documented bootstrap: register normally, then promote (tinker in prod).
    $this->post('/register', [
        'name' => 'First Admin', 'email' => 'first-admin@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'terms' => true,
    ])->assertRedirect('/dashboard');
    $admin = User::where('email', 'first-admin@example.com')->firstOrFail();
    $admin->assignRole('super_admin');
    $this->post('/logout');

    // Login lands on the admin dashboard.
    $this->post('/login', [
        'email' => 'first-admin@example.com', 'password' => 'password123',
    ])->assertRedirect('/admin');
    $this->get('/admin')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard'));

    // Manage a user (create + suspend via edit).
    $this->post('/admin/users', [
        'name' => 'Managed User', 'email' => 'managed@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'status' => 'active', 'roles' => ['customer'],
    ])->assertRedirect();
    $managed = User::where('email', 'managed@example.com')->firstOrFail();
    $this->put("/admin/users/{$managed->id}", [
        'name' => 'Managed User', 'email' => 'managed@example.com',
        'status' => 'suspended', 'roles' => ['customer', 'instructor'],
    ])->assertRedirect();
    expect($managed->fresh()->status->value ?? $managed->fresh()->status)->toBe('suspended')
        ->and($managed->fresh()->roleSlugs())->toContain('instructor');

    // Manage a role (create with permissions).
    $this->post('/admin/roles', [
        'name' => 'Completion Moderator', 'slug' => 'completion_moderator',
        'permissions' => ['users.view', 'audit-logs.view'],
    ])->assertRedirect();
    $role = Role::where('slug', 'completion_moderator')->firstOrFail();
    expect($role->permissions()->pluck('slug')->all())->toContain('users.view');

    // Manage a permission (metadata; slug immutable).
    $permission = Permission::where('slug', 'users.view')->firstOrFail();
    $this->put("/admin/permissions/{$permission->id}", [
        'name' => 'View users (completion)', 'group' => 'users',
    ])->assertRedirect('/admin/permissions');
    expect($permission->fresh()->name)->toBe('View users (completion)')
        ->and($permission->fresh()->slug)->toBe('users.view');

    // Manage platform settings via the configuration center.
    $this->post('/admin/settings', [
        'settings' => ['platform.name' => 'ASK ASTRO Completion'],
    ])->assertRedirect();
    expect(app(SettingsService::class)->get('platform.name'))->toBe('ASK ASTRO Completion');

    // Manage a feature flag (toggle a seeded flag on, then back off).
    $flag = FeatureFlag::where('key', 'courses')->firstOrFail();
    $wasEnabled = (bool) $flag->is_enabled;
    $this->post("/admin/feature-flags/{$flag->id}/toggle")->assertRedirect();
    expect((bool) $flag->fresh()->is_enabled)->toBe(! $wasEnabled);

    // Every management action above left an audit trail.
    foreach ([
        'identity.user_created', 'identity.user_updated', 'identity.role_created',
        'identity.permission_updated', 'platform.feature_flag_updated',
    ] as $action) {
        expect(AuditLog::where('action', $action)->exists())->toBeTrue("missing audit {$action}");
    }
    expect(AuditLog::where('actor_id', $admin->id)->count())->toBeGreaterThanOrEqual(5);
});
