<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Role;
use App\Modules\Platform\Models\FeatureFlag;
use Database\Seeders\FeatureFlagSeeder;

function apiAs($test, User $user)
{
    // Sanctum guard caches the resolved user between calls in one test.
    auth()->forgetGuards();

    return $test->withToken($user->createToken('test')->plainTextToken);
}

test('api admin users crud with envelope, permissions and audit', function () {
    $admin = User::factory()->withRole('admin')->create();
    $customer = User::factory()->withRole('customer')->create();
    $support = User::factory()->withRole('support_agent')->create();

    apiAs($this, $customer)->getJson('/api/v1/admin/users')->assertForbidden();
    apiAs($this, $support)->getJson('/api/v1/admin/users')
        ->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['data' => ['users', 'pagination']]);
    apiAs($this, $support)->postJson('/api/v1/admin/users', [
        'name' => 'Nope', 'email' => 'nope@example.com', 'password' => 'password123',
        'password_confirmation' => 'password123', 'status' => 'active', 'roles' => ['customer'],
    ])->assertForbidden();

    $created = apiAs($this, $admin)->postJson('/api/v1/admin/users', [
        'name' => 'Api Person', 'email' => 'api@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'status' => 'active', 'roles' => ['customer'],
    ])->assertCreated()->assertJsonPath('data.user.email', 'api@example.com');
    $id = $created->json('data.user.id');
    expect(AuditLog::where('action', 'identity.user_created')->where('subject_id', $id)->exists())->toBeTrue();

    apiAs($this, $admin)->getJson("/api/v1/admin/users/{$id}")
        ->assertOk()->assertJsonPath('data.user.roles.0', 'customer');
    apiAs($this, $admin)->putJson("/api/v1/admin/users/{$id}", [
        'name' => 'Api Renamed', 'email' => 'api@example.com',
        'status' => 'suspended', 'roles' => ['customer', 'instructor'],
    ])->assertOk()->assertJsonPath('data.user.status', 'suspended');
    apiAs($this, $admin)->deleteJson("/api/v1/admin/users/{$id}")
        ->assertOk()->assertJsonPath('success', true);
    expect(User::find($id))->toBeNull();

    // Self-delete protection applies on the API too.
    apiAs($this, $admin)->deleteJson("/api/v1/admin/users/{$admin->id}")
        ->assertUnprocessable();
});

test('api admin roles, feature flags and audit logs', function () {
    $this->seed(FeatureFlagSeeder::class);
    $admin = User::factory()->withRole('admin')->create();
    $super = User::factory()->withRole('super_admin')->create();
    $content = User::factory()->withRole('content_manager')->create();

    apiAs($this, $content)->getJson('/api/v1/admin/roles')->assertForbidden();
    apiAs($this, $admin)->getJson('/api/v1/admin/roles')
        ->assertOk()->assertJsonCount(10, 'data.roles');

    $created = apiAs($this, $admin)->postJson('/api/v1/admin/roles', [
        'name' => 'Api Role', 'slug' => 'api_role', 'permissions' => ['users.view'],
    ])->assertCreated()->assertJsonPath('data.role.slug', 'api_role');
    $roleId = $created->json('data.role.id');

    apiAs($this, $admin)->putJson("/api/v1/admin/roles/{$roleId}", [
        'name' => 'Api Role 2', 'slug' => 'api_role', 'permissions' => ['users.view', 'roles.view'],
    ])->assertOk()->assertJsonPath('data.role.permissions_count', 2);

    // Admin lacks roles.delete; super can delete the unused custom role.
    apiAs($this, $admin)->deleteJson("/api/v1/admin/roles/{$roleId}")->assertForbidden();
    apiAs($this, $super)->deleteJson("/api/v1/admin/roles/{$roleId}")->assertOk();
    expect(Role::find($roleId))->toBeNull();

    $flag = FeatureFlag::where('key', 'courses')->firstOrFail();
    apiAs($this, $admin)->getJson('/api/v1/admin/feature-flags')
        ->assertOk()->assertJsonCount(8, 'data.feature_flags');
    apiAs($this, $admin)->postJson("/api/v1/admin/feature-flags/{$flag->id}/toggle")
        ->assertOk()->assertJsonPath('data.feature_flag.is_enabled', true);
    apiAs($this, $admin)->postJson('/api/v1/admin/feature-flags', [
        'key' => 'api_flag', 'name' => 'API Flag', 'is_enabled' => false, 'rollout_percentage' => 10,
    ])->assertCreated();
    $custom = FeatureFlag::where('key', 'api_flag')->firstOrFail();
    apiAs($this, $admin)->deleteJson("/api/v1/admin/feature-flags/{$custom->id}")->assertOk();
    apiAs($this, $admin)->deleteJson("/api/v1/admin/feature-flags/{$flag->id}")
        ->assertUnprocessable(); // seeded flag protected

    $log = AuditLog::latest('id')->firstOrFail();
    apiAs($this, $admin)->getJson('/api/v1/admin/audit-logs?action=platform.feature_flag_updated')
        ->assertOk()->assertJsonPath('success', true);
    apiAs($this, $admin)->getJson("/api/v1/admin/audit-logs/{$log->id}")
        ->assertOk()->assertJsonStructure(['data' => ['audit_log' => ['id', 'action', 'changes']]]);
    apiAs($this, $content)->getJson('/api/v1/admin/audit-logs')->assertForbidden();
});
