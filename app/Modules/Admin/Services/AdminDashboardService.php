<?php

namespace App\Modules\Admin\Services;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\Role;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Platform\Models\Country;
use App\Modules\Platform\Models\Currency;
use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Platform\Models\Locale;
use App\Modules\Settings\Models\Setting;

/**
 * Real platform counts for the admin dashboard. Only data that exists
 * today — no placeholder metrics. Search results are permission-filtered
 * so staff only see sections they may open.
 */
class AdminDashboardService
{
    /** @return array<string, mixed> */
    public function overview(): array
    {
        $usersByRole = Role::query()
            ->withCount('users')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role) => [
                'slug' => $role->slug,
                'name' => $role->name,
                'users_count' => $role->users_count,
            ])->all();

        $usersByStatus = collect(UserStatus::cases())->map(fn (UserStatus $status) => [
            'status' => $status->value,
            'users_count' => User::query()->where('status', $status->value)->count(),
        ])->all();

        $settings = Setting::query()->where('is_encrypted', false)->get();
        $filled = $settings->filter(function (Setting $setting): bool {
            $value = $setting->decodedValue();

            return $value !== null && $value !== '' && $value !== [];
        })->count();

        return [
            'stats' => [
                'total_users' => User::query()->count(),
                'active_users' => User::query()->where('status', UserStatus::Active->value)->count(),
                'total_roles' => Role::query()->count(),
                'total_settings' => Setting::query()->count(),
                'settings_filled' => $filled,
                'settings_total_non_encrypted' => $settings->count(),
                'total_audit_entries' => AuditLog::query()->count(),
                'feature_flags_enabled' => FeatureFlag::query()->where('is_enabled', true)->count(),
                'feature_flags_total' => FeatureFlag::query()->count(),
                'total_countries' => Country::query()->count(),
                'total_currencies' => Currency::query()->count(),
                'total_locales' => Locale::query()->count(),
                'total_templates' => NotificationTemplate::query()->count(),
            ],
            'usersByRole' => $usersByRole,
            'usersByStatus' => $usersByStatus,
            'featureFlags' => FeatureFlag::query()->orderBy('key')->get()
                ->map(fn (FeatureFlag $flag) => [
                    'id' => $flag->id, 'key' => $flag->key, 'name' => $flag->name,
                    'is_enabled' => (bool) $flag->is_enabled,
                    'rollout_percentage' => $flag->rollout_percentage,
                ])->all(),
            'recentAudit' => AuditLog::query()
                ->with('actor:id,name,email')
                ->latest('id')->limit(10)->get()
                ->map(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'actor' => $log->actor?->name,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->all(),
            'recentUsers' => User::query()->with('roles:id,slug')->latest('id')->limit(5)->get()
                ->map(fn (User $user) => [
                    'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                    'status' => $user->status?->value, 'roles' => $user->roleSlugs(),
                    'created_at' => $user->created_at?->toIso8601String(),
                ])->all(),
        ];
    }

    /**
     * Global admin search across the entities that exist. Each section is
     * included only when the actor holds its view permission; every result
     * links to a real detail/index page in the UI.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function search(string $query, ?User $actor = null): array
    {
        $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($query)).'%';
        $can = fn (string $permission): bool => $actor === null || $actor->hasPermission($permission);
        $results = [];

        if ($can('users.view')) {
            $results['users'] = User::query()
                ->where(fn ($q) => $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term))
                ->orderBy('name')->limit(10)
                ->get(['id', 'name', 'email', 'phone', 'locale', 'status', 'created_at'])
                ->map(fn (User $user) => [
                    'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                    'phone' => $user->phone, 'locale' => $user->locale,
                    'status' => $user->status?->value, 'roles' => $user->roleSlugs(),
                ])->all();
        }
        if ($can('roles.view')) {
            $results['roles'] = Role::query()
                ->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('slug', 'like', $term))
                ->withCount('users')->orderBy('name')->limit(10)->get()
                ->map(fn (Role $role) => [
                    'id' => $role->id, 'name' => $role->name, 'slug' => $role->slug,
                    'users_count' => $role->users_count,
                ])->all();
        }
        if ($can('settings.view')) {
            $results['settings'] = Setting::query()
                ->where(fn ($q) => $q->where('key', 'like', $term)->orWhere('label', 'like', $term))
                ->orderBy('key')->limit(10)->get()
                ->map(fn (Setting $setting) => [
                    'key' => $setting->key, 'group' => $setting->group,
                    'label' => $setting->label,
                    'value' => $setting->is_encrypted ? null : $setting->decodedValue(),
                ])->all();
        }
        if ($can('countries.view')) {
            $results['countries'] = Country::query()
                ->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('iso2', 'like', $term))
                ->orderBy('name')->limit(10)->get()
                ->map(fn (Country $c) => ['id' => $c->id, 'name' => $c->name, 'iso2' => $c->iso2])->all();
        }
        if ($can('currencies.view')) {
            $results['currencies'] = Currency::query()
                ->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term))
                ->orderBy('code')->limit(10)->get()
                ->map(fn (Currency $c) => ['id' => $c->id, 'name' => $c->name, 'code' => $c->code])->all();
        }
        if ($can('locales.view')) {
            $results['locales'] = Locale::query()
                ->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term)
                    ->orWhere('native_name', 'like', $term))
                ->orderBy('code')->limit(10)->get()
                ->map(fn (Locale $l) => ['id' => $l->id, 'name' => $l->name, 'code' => $l->code])->all();
        }
        if ($can('feature-flags.view')) {
            $results['featureFlags'] = FeatureFlag::query()
                ->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('key', 'like', $term))
                ->orderBy('key')->limit(10)->get()
                ->map(fn (FeatureFlag $f) => [
                    'id' => $f->id, 'key' => $f->key, 'name' => $f->name,
                    'is_enabled' => (bool) $f->is_enabled,
                ])->all();
        }

        return $results;
    }
}
