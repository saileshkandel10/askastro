<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Platform\Models\Country;
use App\Modules\Platform\Models\Currency;
use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Platform\Models\Locale;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FeatureFlagSeeder;
use Database\Seeders\LocaleSeeder;
use Database\Seeders\NotificationTemplateSeeder;
use Inertia\Testing\AssertableInertia as Assert;

function adminUser(string $role = 'admin'): User
{
    return User::factory()->withRole($role)->create();
}

test('permission matrix gates every admin section per role', function () {
    $this->seed([CountrySeeder::class, CurrencySeeder::class, LocaleSeeder::class,
        FeatureFlagSeeder::class, NotificationTemplateSeeder::class]);
    $target = User::factory()->withRole('customer')->create();
    $role = Role::where('slug', 'customer')->first();
    $permission = Permission::first();
    $country = Country::first();
    $currency = Currency::first();
    $locale = Locale::first();
    $flag = FeatureFlag::first();
    $template = NotificationTemplate::first();
    $audit = AuditLog::create(['action' => 'test.entry']);

    $sections = [
        '/admin', '/admin/users', '/admin/users/create', "/admin/users/{$target->id}",
        "/admin/users/{$target->id}/edit", '/admin/roles', '/admin/roles/create',
        "/admin/roles/{$role->id}", "/admin/roles/{$role->id}/edit", '/admin/permissions',
        "/admin/permissions/{$permission->id}/edit", '/admin/countries', '/admin/countries/create',
        "/admin/countries/{$country->id}/edit", '/admin/currencies', '/admin/currencies/create',
        "/admin/currencies/{$currency->id}/edit", '/admin/locales', '/admin/locales/create',
        "/admin/locales/{$locale->id}/edit", '/admin/settings', '/admin/feature-flags',
        '/admin/feature-flags/create', "/admin/feature-flags/{$flag->id}/edit",
        '/admin/audit-logs', "/admin/audit-logs/{$audit->id}", '/admin/notification-templates',
        '/admin/notification-templates/create', "/admin/notification-templates/{$template->id}/edit",
        '/admin/translations', '/admin/profile', '/admin/profile/devices',
    ];

    // Customer: no admin access at all.
    $customer = adminUser('customer');
    foreach ($sections as $url) {
        $this->actingAs($customer)->get($url)->assertForbidden();
    }

    // Support agent: dashboard, users view, audit view, own profile only.
    $support = adminUser('support_agent');
    foreach (['/admin', '/admin/users', "/admin/users/{$target->id}", '/admin/audit-logs',
        "/admin/audit-logs/{$audit->id}", '/admin/profile'] as $url) {
        $this->actingAs($support)->get($url)->assertOk();
    }
    foreach (['/admin/users/create', "/admin/users/{$target->id}/edit", '/admin/roles',
        '/admin/permissions', '/admin/countries', '/admin/currencies', '/admin/locales',
        '/admin/settings', '/admin/feature-flags', '/admin/notification-templates',
        '/admin/translations'] as $url) {
        $this->actingAs($support)->get($url)->assertForbidden();
    }

    // Content manager: templates, translations, locales view, own profile.
    $content = adminUser('content_manager');
    foreach (['/admin', '/admin/notification-templates', '/admin/notification-templates/create',
        "/admin/notification-templates/{$template->id}/edit", '/admin/translations',
        '/admin/locales', '/admin/profile'] as $url) {
        $this->actingAs($content)->get($url)->assertOk();
    }
    foreach (['/admin/users', '/admin/roles', '/admin/permissions', '/admin/countries',
        '/admin/currencies', '/admin/settings', '/admin/feature-flags', '/admin/audit-logs',
        '/admin/locales/create', "/admin/locales/{$locale->id}/edit"] as $url) {
        $this->actingAs($content)->get($url)->assertForbidden();
    }

    // Admin: everything except permissions.update (matrix) — roles.delete is
    // also withheld, verified in the role tests below.
    $admin = adminUser('admin');
    foreach ($sections as $url) {
        if ($url === "/admin/permissions/{$permission->id}/edit") {
            $this->actingAs($admin)->get($url)->assertForbidden();
        } else {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    // Super admin: everything.
    $super = adminUser('super_admin');
    foreach ($sections as $url) {
        $this->actingAs($super)->get($url)->assertOk();
    }
});

test('admin can create, view, edit and delete users with audit entries', function () {
    $admin = adminUser();

    $this->actingAs($admin)->post('/admin/users', [
        'name' => 'New Person', 'email' => 'new@example.com', 'phone' => '+9779800000001',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'locale' => 'ne', 'status' => 'active', 'roles' => ['customer', 'astrologer'],
    ])->assertRedirect();

    $user = User::where('email', 'new@example.com')->firstOrFail();
    expect($user->roleSlugs())->toContain('customer', 'astrologer')
        ->and(AuditLog::where('action', 'identity.user_created')->where('subject_id', $user->id)->exists())->toBeTrue();

    $this->actingAs($admin)->get('/admin/users?search=new@example.com')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Users/Index')
            ->where('users.total', 1)->where('users.data.0.email', 'new@example.com'));

    $this->actingAs($admin)->get('/admin/users?role=astrologer&status=active')
        ->assertInertia(fn (Assert $page) => $page->where('users.total', 1));
    $this->actingAs($admin)->get('/admin/users?status=suspended')
        ->assertInertia(fn (Assert $page) => $page->where('users.total', 0));

    $this->actingAs($admin)->get("/admin/users/{$user->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Users/Show')
            ->where('user.email', 'new@example.com')->has('devices')->has('consents')->has('audit'));

    $this->actingAs($admin)->put("/admin/users/{$user->id}", [
        'name' => 'Renamed Person', 'email' => 'new@example.com', 'phone' => '+9779800000001',
        'locale' => 'en', 'status' => 'suspended', 'roles' => ['customer'],
    ])->assertRedirect("/admin/users/{$user->id}");
    $user->refresh();
    expect($user->name)->toBe('Renamed Person')
        ->and($user->status->value)->toBe('suspended')
        ->and($user->roleSlugs())->toBe(['customer'])
        ->and(AuditLog::where('action', 'identity.user_updated')->where('subject_id', $user->id)->exists())->toBeTrue();

    $this->actingAs($admin)->delete("/admin/users/{$user->id}")
        ->assertRedirect('/admin/users');
    expect(User::find($user->id))->toBeNull()
        ->and(AuditLog::where('action', 'identity.user_deleted')->exists())->toBeTrue();
});

test('user create validation and delete protections', function () {
    $admin = adminUser();
    $super = adminUser('super_admin');
    $existing = User::factory()->withRole('customer')->create();

    $this->actingAs($admin)->post('/admin/users', [
        'name' => 'Dup', 'email' => $existing->email,
        'password' => 'short', 'password_confirmation' => 'short',
        'status' => 'active', 'roles' => ['customer'],
    ])->assertSessionHasErrors(['email', 'password']);

    $this->actingAs($admin)->post('/admin/users', [
        'name' => 'Bad Role', 'email' => 'bad@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'status' => 'active', 'roles' => ['nope'],
    ])->assertSessionHasErrors(['roles.0']);

    // Cannot delete self.
    $this->actingAs($admin)->delete("/admin/users/{$admin->id}")
        ->assertSessionHasErrors(['delete']);
    expect(User::find($admin->id))->not->toBeNull();

    // Non-super admin cannot delete or grant super_admin.
    $this->actingAs($admin)->delete("/admin/users/{$super->id}")
        ->assertSessionHasErrors(['delete']);
    $this->actingAs($admin)->post('/admin/users', [
        'name' => 'Escalation', 'email' => 'esc@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'status' => 'active', 'roles' => ['super_admin'],
    ])->assertSessionHasErrors(['roles']);

    // Last super admin cannot be deleted, suspended or stripped of the role,
    // even by themselves.
    $this->actingAs($super)->delete("/admin/users/{$super->id}")
        ->assertSessionHasErrors(['delete']);
    $this->actingAs($super)->put("/admin/users/{$super->id}", [
        'name' => $super->name, 'email' => $super->email,
        'status' => 'active', 'roles' => ['admin'],
    ])->assertSessionHasErrors(['roles']);
    expect($super->fresh()->hasRole('super_admin'))->toBeTrue();
});

test('roles crud with permission sync, protections and audit', function () {
    $admin = adminUser();
    $super = adminUser('super_admin');

    $this->actingAs($admin)->post('/admin/roles', [
        'name' => 'Moderator', 'slug' => 'moderator', 'description' => 'Moderates content',
        'permissions' => ['users.view', 'audit-logs.view'],
    ])->assertRedirect();
    $role = Role::where('slug', 'moderator')->firstOrFail();
    expect($role->permissions()->pluck('slug')->all())->toContain('users.view', 'audit-logs.view')
        ->and(AuditLog::where('action', 'identity.role_created')->exists())->toBeTrue();

    $this->actingAs($admin)->get('/admin/roles')
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Roles/Index')
            ->where('roles.total', 11));
    $this->actingAs($admin)->get("/admin/roles/{$role->id}")
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Roles/Show')
            ->where('role.slug', 'moderator')->where('role.permissions_count', 2));

    $this->actingAs($admin)->put("/admin/roles/{$role->id}", [
        'name' => 'Senior Moderator', 'slug' => 'moderator', 'description' => 'Updated',
        'permissions' => ['users.view'],
    ])->assertRedirect("/admin/roles/{$role->id}");
    expect($role->fresh()->name)->toBe('Senior Moderator')
        ->and($role->fresh()->permissions()->count())->toBe(1)
        ->and(AuditLog::where('action', 'identity.role_updated')->exists())->toBeTrue();

    // Admin lacks roles.delete in the matrix.
    $this->actingAs($admin)->delete("/admin/roles/{$role->id}")->assertForbidden();

    // System roles are delete-protected and slug-immutable.
    $customerRole = Role::where('slug', 'customer')->first();
    $this->actingAs($super)->delete("/admin/roles/{$customerRole->id}")
        ->assertSessionHasErrors(['delete']);
    $this->actingAs($super)->put("/admin/roles/{$customerRole->id}", [
        'name' => 'Customer', 'slug' => 'client', 'permissions' => ['profile.view'],
    ])->assertSessionHasErrors(['slug']);

    // Roles with users are delete-protected.
    $member = User::factory()->withRole('moderator')->create();
    $this->actingAs($super)->delete("/admin/roles/{$role->id}")
        ->assertSessionHasErrors(['delete']);
    $member->roles()->detach();
    $this->actingAs($super)->delete("/admin/roles/{$role->id}")
        ->assertRedirect('/admin/roles');
    expect(Role::find($role->id))->toBeNull()
        ->and(AuditLog::where('action', 'identity.role_deleted')->exists())->toBeTrue();

    // Duplicate slug validation.
    $this->actingAs($admin)->post('/admin/roles', [
        'name' => 'Dup', 'slug' => 'customer', 'permissions' => [],
    ])->assertSessionHasErrors(['slug']);
});

test('permissions index and metadata edit with immutable slug', function () {
    $super = adminUser('super_admin');
    $admin = adminUser();
    $permission = Permission::where('slug', 'users.view')->firstOrFail();

    $this->actingAs($admin)->get('/admin/permissions?search=users.view')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Permissions/Index')
            ->where('permissions.data.0.slug', 'users.view')
            ->where('canUpdate', false));

    // Admin cannot edit permission metadata (permissions.update withheld).
    $this->actingAs($admin)->put("/admin/permissions/{$permission->id}", [
        'name' => 'Hacked', 'group' => 'users',
    ])->assertForbidden();

    $this->actingAs($super)->put("/admin/permissions/{$permission->id}", [
        'name' => 'View platform users', 'group' => 'users',
        'description' => 'Can browse the user list', 'slug' => 'users.browse',
    ])->assertRedirect('/admin/permissions');
    $permission->refresh();
    expect($permission->name)->toBe('View platform users')
        ->and($permission->slug)->toBe('users.view')
        ->and(AuditLog::where('action', 'identity.permission_updated')->exists())->toBeTrue();
});

test('dashboard shows extended real counts and permission-filtered search', function () {
    $this->seed([FeatureFlagSeeder::class, CountrySeeder::class]);
    $support = adminUser('support_agent');
    User::factory()->withRole('customer')->create(['name' => 'Findable Person']);

    $this->actingAs($support)->get('/admin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard')
            ->has('usersByStatus', 3)->has('featureFlags')->has('recentUsers')
            ->has('stats.settings_filled')->has('stats.feature_flags_total'));

    // Support has users.view but not settings.view: settings section omitted.
    $this->actingAs($support)->get('/admin?q=Findable')
        ->assertInertia(fn (Assert $page) => $page
            ->where('search.results.users.0.name', 'Findable Person')
            ->missing('search.results.settings'));

    $admin = adminUser();
    $this->actingAs($admin)->get('/admin?q=Nepal')
        ->assertInertia(fn (Assert $page) => $page
            ->where('search.results.countries.0.iso2', 'NP'));
});
