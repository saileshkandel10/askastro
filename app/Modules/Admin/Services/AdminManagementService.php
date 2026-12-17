<?php

namespace App\Modules\Admin\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\RoleService;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Platform\Models\Country;
use App\Modules\Platform\Models\Currency;
use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Platform\Models\Locale;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\FeatureFlagSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin mutations shared by the web panel and API v1. Every method is
 * audit-logged and enforces the protection rules server-side (the UI only
 * mirrors them): no deleting/suspending yourself, the last super_admin is
 * untouchable, only a super_admin may grant/edit/delete super_admin access,
 * system roles and seeded feature flags cannot be deleted, referenced or
 * default reference rows cannot be deleted.
 *
 * User deletion is a hard delete: every user-owned table cascades on delete
 * (profile, addresses, devices, consents, social accounts, OTP challenges,
 * role assignments), audit_logs.actor_id is nullOnDelete so history survives,
 * and tokens/notifications/sessions are cleaned explicitly below. When
 * financial records arrive (wallet/ledger phase) this must be revisited —
 * users with financial history will need deactivate-only handling.
 */
class AdminManagementService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleService $roles,
        private readonly SettingsService $settings,
    ) {}

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => [$message]]);
    }

    // ---------------------------------------------------------------- users

    /** @param array<string, mixed> $data validated input incl. roles[] slugs */
    public function createUser(User $actor, array $data, ?Request $request = null): User
    {
        $this->guardSuperAdminGrant($actor, $data['roles'] ?? []);

        return DB::transaction(function () use ($actor, $data, $request): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'locale' => $data['locale'] ?? config('askastro.default_locale', 'en'),
                'status' => $data['status'] ?? UserStatus::Active->value,
            ]);
            $this->roles->sync($user, $data['roles'], actor: $actor, request: $request);
            $this->audit->log('identity.user_created', subject: $user, changes: [
                'name' => $user->name, 'email' => $user->email,
                'roles' => $data['roles'], 'status' => $user->status->value,
            ], actor: $actor, request: $request);

            return $user->fresh()->load('roles');
        });
    }

    /** @param array<string, mixed> $data validated input incl. roles[] slugs */
    public function updateUser(User $actor, User $user, array $data, ?Request $request = null): User
    {
        if ($user->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            $this->fail('roles', __('app.admin.protected_super_admin'));
        }
        $this->guardSuperAdminGrant($actor, $data['roles'] ?? []);

        $newStatus = $data['status'] ?? $user->status->value;
        if ($actor->id === $user->id && $newStatus !== UserStatus::Active->value) {
            $this->fail('status', __('app.admin.cannot_deactivate_self'));
        }
        if ($user->isSuperAdmin()
            && ! in_array('super_admin', $data['roles'] ?? [], true)
            && $this->superAdminCount() <= 1) {
            $this->fail('roles', __('app.admin.last_super_admin'));
        }
        if ($user->isSuperAdmin() && $newStatus !== UserStatus::Active->value
            && $this->superAdminCount() <= 1) {
            $this->fail('status', __('app.admin.last_super_admin'));
        }

        return DB::transaction(function () use ($actor, $user, $data, $request, $newStatus): User {
            $old = [
                'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                'locale' => $user->locale, 'status' => $user->status->value,
                'roles' => $user->roleSlugs(),
            ];

            $user->fill(array_intersect_key($data, array_flip(['name', 'email', 'phone', 'locale'])));
            $user->status = UserStatus::from($newStatus);
            $passwordChanged = ! empty($data['password']);
            if ($passwordChanged) {
                $user->password = $data['password'];
            }
            $user->save();

            if (isset($data['roles'])) {
                $this->roles->sync($user, $data['roles'], actor: $actor, request: $request);
            }

            $this->audit->log('identity.user_updated', subject: $user, changes: [
                'old' => $old,
                'new' => [
                    'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                    'locale' => $user->locale, 'status' => $user->status->value,
                    'roles' => $user->fresh()->roleSlugs(),
                ],
                'password_changed' => $passwordChanged,
            ], actor: $actor, request: $request);

            return $user->fresh()->load('roles');
        });
    }

    public function deleteUser(User $actor, User $user, ?Request $request = null): void
    {
        if ($actor->id === $user->id) {
            $this->fail('delete', __('app.admin.cannot_delete_self'));
        }
        if ($user->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            $this->fail('delete', __('app.admin.protected_super_admin'));
        }
        if ($user->isSuperAdmin() && $this->superAdminCount() <= 1) {
            $this->fail('delete', __('app.admin.last_super_admin'));
        }

        // Final-audit fix: users with financial/commerce history cannot be
        // hard-deleted (restrict FKs previously surfaced as a 500, and
        // cascade tables would erase history). Deactivate instead.
        foreach (['wallets', 'payments', 'shop_orders', 'puja_bookings', 'course_enrollments', 'consultation_sessions'] as $table) {
            $column = in_array($table, ['shop_orders', 'puja_bookings', 'consultation_sessions'], true) ? 'customer_id' : 'user_id';
            if (\Illuminate\Support\Facades\Schema::hasTable($table)
                && \Illuminate\Support\Facades\DB::table($table)->where($column, $user->id)->exists()) {
                $this->fail('delete', __('app.admin.user_has_financial_history'));
            }
        }

        DB::transaction(function () use ($actor, $user, $request): void {
            // Audit first: subject id/name survive the hard delete.
            $this->audit->log('identity.user_deleted', subject: $user, changes: [
                'name' => $user->name, 'email' => $user->email, 'roles' => $user->roleSlugs(),
            ], actor: $actor, request: $request);

            $user->tokens()->delete();
            $user->notifications()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete(); // FK cascades: profile/addresses/devices/consents/social/otp/roles
        });
    }

    private function superAdminCount(): int
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->count();
    }

    /** @param list<string> $roleSlugs */
    private function guardSuperAdminGrant(User $actor, array $roleSlugs): void
    {
        if (in_array('super_admin', $roleSlugs, true) && ! $actor->isSuperAdmin()) {
            $this->fail('roles', __('app.admin.protected_super_admin'));
        }
    }

    // ---------------------------------------------------------------- roles

    /** @param array<string, mixed> $data incl. permissions[] slugs */
    public function createRole(User $actor, array $data, ?Request $request = null): Role
    {
        $this->guardPermissionSubset($actor, $data['permissions'] ?? []);

        return DB::transaction(function () use ($actor, $data, $request): Role {
            $role = Role::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'description' => $data['description'] ?? null,
                'is_system' => false,
            ]);
            $this->syncRolePermissions($role, $data['permissions'] ?? []);
            $this->audit->log('identity.role_created', subject: $role, changes: [
                'slug' => $role->slug, 'name' => $role->name,
                'permissions' => $data['permissions'] ?? [],
            ], actor: $actor, request: $request);

            return $role->fresh()->load('permissions');
        });
    }

    /** @param array<string, mixed> $data incl. permissions[] slugs */
    public function updateRole(User $actor, Role $role, array $data, ?Request $request = null): Role
    {
        if ($role->slug === 'super_admin' && ! $actor->isSuperAdmin()) {
            $this->fail('slug', __('app.admin.protected_super_admin'));
        }
        if ($role->is_system && ($data['slug'] ?? $role->slug) !== $role->slug) {
            $this->fail('slug', __('app.admin.system_role_slug_immutable'));
        }
        if (array_key_exists('permissions', $data)) {
            $this->guardPermissionSubset($actor, $data['permissions'] ?? []);
        }

        return DB::transaction(function () use ($actor, $role, $data, $request): Role {
            $old = [
                'name' => $role->name, 'slug' => $role->slug,
                'description' => $role->description,
                'permissions' => $role->permissions()->pluck('slug')->all(),
            ];
            $role->fill(array_intersect_key($data, array_flip(['name', 'slug', 'description'])))->save();
            if (array_key_exists('permissions', $data)) {
                $this->syncRolePermissions($role, $data['permissions'] ?? []);
            }
            $this->audit->log('identity.role_updated', subject: $role, changes: [
                'old' => $old,
                'new' => [
                    'name' => $role->name, 'slug' => $role->slug,
                    'description' => $role->description,
                    'permissions' => $role->fresh()->permissions()->pluck('slug')->all(),
                ],
            ], actor: $actor, request: $request);

            return $role->fresh()->load('permissions');
        });
    }

    public function deleteRole(User $actor, Role $role, ?Request $request = null): void
    {
        if ($role->is_system) {
            $this->fail('delete', __('app.admin.system_role_protected'));
        }
        if ($role->users()->exists()) {
            $this->fail('delete', __('app.admin.role_has_users'));
        }

        DB::transaction(function () use ($actor, $role, $request): void {
            $this->audit->log('identity.role_deleted', subject: $role, changes: [
                'slug' => $role->slug, 'name' => $role->name,
            ], actor: $actor, request: $request);
            $role->delete();
        });
    }

    /** @param list<string> $slugs */
    /**
     * Final-audit fix: a non-super-admin may not grant permissions they do
     * not themselves hold (previously roles.create/update allowed minting
     * a role with e.g. finance.adjust + settings.update and self-assigning).
     *
     * @param  list<string>  $slugs
     */
    private function guardPermissionSubset(User $actor, array $slugs): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }
        $excess = array_values(array_diff($slugs, $actor->permissionSlugs()));
        if ($excess !== []) {
            $this->fail('permissions', __('app.admin.protected_super_admin'));
        }
    }

    private function syncRolePermissions(Role $role, array $slugs): void
    {
        $ids = Permission::query()->whereIn('slug', $slugs)->pluck('id')->all();
        $role->permissions()->sync($ids);
    }

    // ------------------------------------------------------------ permissions

    /** Slug is immutable; only name/group/description metadata may change. */
    public function updatePermission(User $actor, Permission $permission, array $data, ?Request $request = null): Permission
    {
        $old = ['name' => $permission->name, 'group' => $permission->group, 'description' => $permission->description];
        $permission->fill(array_intersect_key($data, array_flip(['name', 'group', 'description'])))->save();
        $this->audit->log('identity.permission_updated', subject: $permission, changes: [
            'slug' => $permission->slug, 'old' => $old,
            'new' => ['name' => $permission->name, 'group' => $permission->group, 'description' => $permission->description],
        ], actor: $actor, request: $request);

        return $permission->fresh();
    }

    // ----------------------------------------------------------- feature flags

    public function createFeatureFlag(User $actor, array $data, ?Request $request = null): FeatureFlag
    {
        $flag = FeatureFlag::create($data);
        $this->audit->log('platform.feature_flag_created', subject: $flag, changes: $flag->only([
            'key', 'name', 'description', 'is_enabled', 'rollout_percentage',
        ]), actor: $actor, request: $request);

        return $flag;
    }

    public function updateFeatureFlag(User $actor, FeatureFlag $flag, array $data, ?Request $request = null): FeatureFlag
    {
        $old = $flag->only(['key', 'name', 'description', 'is_enabled', 'rollout_percentage']);
        // Seeded flag keys are referenced by code; custom keys may be renamed.
        if (isset($data['key']) && $data['key'] !== $flag->key && $this->isSeededFlag($flag)) {
            $this->fail('key', __('app.admin.system_flag_key_immutable'));
        }
        $flag->fill($data)->save();
        $this->audit->log('platform.feature_flag_updated', subject: $flag, changes: [
            'old' => $old,
            'new' => $flag->only(['key', 'name', 'description', 'is_enabled', 'rollout_percentage']),
        ], actor: $actor, request: $request);

        return $flag->fresh();
    }

    public function toggleFeatureFlag(User $actor, FeatureFlag $flag, ?Request $request = null): FeatureFlag
    {
        return $this->updateFeatureFlag($actor, $flag, ['is_enabled' => ! $flag->is_enabled], $request);
    }

    public function deleteFeatureFlag(User $actor, FeatureFlag $flag, ?Request $request = null): void
    {
        if ($this->isSeededFlag($flag)) {
            $this->fail('delete', __('app.admin.system_flag_protected'));
        }
        $this->audit->log('platform.feature_flag_deleted', subject: $flag, changes: [
            'key' => $flag->key, 'name' => $flag->name,
        ], actor: $actor, request: $request);
        $flag->delete();
    }

    public function isSeededFlag(FeatureFlag $flag): bool
    {
        return array_key_exists($flag->key, FeatureFlagSeeder::FLAGS);
    }

    // ---------------------------------------------------- notification templates

    public function createTemplate(User $actor, array $data, ?Request $request = null): NotificationTemplate
    {
        $template = NotificationTemplate::create($data);
        $this->audit->log('notifications.template_created', subject: $template, changes: [
            'key' => $template->key, 'locale' => $template->locale, 'channel' => $template->channel,
        ], actor: $actor, request: $request);

        return $template;
    }

    public function updateTemplate(User $actor, NotificationTemplate $template, array $data, ?Request $request = null): NotificationTemplate
    {
        $old = $template->only(['key', 'locale', 'channel', 'subject', 'body', 'placeholders']);
        $template->fill($data)->save();
        $this->audit->log('notifications.template_updated', subject: $template, changes: [
            'old' => $old,
            'new' => $template->only(['key', 'locale', 'channel', 'subject', 'body', 'placeholders']),
        ], actor: $actor, request: $request);

        return $template->fresh();
    }

    public function deleteTemplate(User $actor, NotificationTemplate $template, ?Request $request = null): void
    {
        $this->audit->log('notifications.template_deleted', subject: $template, changes: [
            'key' => $template->key, 'locale' => $template->locale, 'channel' => $template->channel,
        ], actor: $actor, request: $request);
        $template->delete();
    }

    // --------------------------------------------------------- reference data

    /**
     * Create/update a country/currency/locale row. Default exclusivity for
     * currencies/locales is enforced in a transaction with row locking.
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $data
     */
    public function saveReference(User $actor, string $modelClass, ?Model $row, array $data, string $actionPrefix, ?Request $request = null): Model
    {
        return DB::transaction(function () use ($actor, $modelClass, $row, $data, $actionPrefix, $request): Model {
            $isDefaultable = in_array($modelClass, [Currency::class, Locale::class], true);

            if ($isDefaultable && $row !== null && $row->is_default
                && array_key_exists('is_default', $data) && ! $data['is_default']) {
                $this->fail('is_default', __('app.admin.default_cannot_unset'));
            }
            if ($isDefaultable && $row !== null && $row->is_default
                && array_key_exists('is_active', $data) && ! $data['is_active']) {
                $this->fail('is_active', __('app.admin.default_cannot_deactivate'));
            }

            $old = $row?->getAttributes();
            $row ??= new $modelClass;
            $row->fill($data)->save();

            if ($isDefaultable && ! empty($data['is_default'])) {
                $this->makeDefault($modelClass, $row);
                $row->refresh();
            }

            $this->audit->log(
                $actionPrefix.($old === null ? '_created' : '_updated'),
                subject: $row,
                changes: ['old' => $old, 'new' => $row->getAttributes()],
                actor: $actor, request: $request,
            );

            return $row;
        });
    }

    /** @param class-string<Model> $modelClass */
    public function setDefaultReference(User $actor, string $modelClass, Model $row, string $actionPrefix, ?Request $request = null): Model
    {
        return DB::transaction(function () use ($actor, $modelClass, $row, $actionPrefix, $request): Model {
            $this->makeDefault($modelClass, $row);
            $row->refresh();

            // Keep the configuration center in sync with the reference table.
            if ($modelClass === Currency::class) {
                $this->settings->set('platform.default_currency', $row->code, actor: $actor, request: $request);
            }
            if ($modelClass === Locale::class && in_array($row->code, config('askastro.locales', []), true)) {
                $this->settings->set('platform.default_locale', $row->code, actor: $actor, request: $request);
            }

            $this->audit->log($actionPrefix.'_set_default', subject: $row, changes: [
                'code' => $row->code,
            ], actor: $actor, request: $request);

            return $row;
        });
    }

    /** @param class-string<Model> $modelClass */
    private function makeDefault(string $modelClass, Model $row): void
    {
        // Lock all rows so concurrent set-default calls cannot leave two defaults.
        $modelClass::query()->lockForUpdate()->get(['id']);
        $modelClass::query()->whereKeyNot($row->getKey())->update(['is_default' => false]);
        $row->forceFill(['is_default' => true, 'is_active' => true])->save();
    }

    public function deleteReference(User $actor, Model $row, string $actionPrefix, ?Request $request = null): void
    {
        if ($row instanceof Country && ($row->profiles()->exists() || $row->addresses()->exists())) {
            $this->fail('delete', __('app.admin.country_referenced'));
        }
        if ($row instanceof Currency) {
            if ($row->is_default) {
                $this->fail('delete', __('app.admin.default_protected'));
            }
            if (Country::query()->where('currency_code', $row->code)->exists()
                || $this->settings->get('platform.default_currency') === $row->code) {
                $this->fail('delete', __('app.admin.currency_referenced'));
            }
        }
        if ($row instanceof Locale) {
            if ($row->is_default) {
                $this->fail('delete', __('app.admin.default_protected'));
            }
            if (User::query()->where('locale', $row->code)->exists()) {
                $this->fail('delete', __('app.admin.locale_referenced'));
            }
        }

        DB::transaction(function () use ($actor, $row, $actionPrefix, $request): void {
            $this->audit->log($actionPrefix.'_deleted', subject: $row, changes: [
                'attributes' => $row->getAttributes(),
            ], actor: $actor, request: $request);
            $row->delete();
        });
    }
}
