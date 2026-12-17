<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Roles, permissions and the role => permission matrix. Idempotent and
 * safe to re-run: roles/permissions are updateOrCreate by slug and each
 * system role's permission set is synced to the matrix below (so manual
 * matrix edits for system roles are overwritten on re-seed — edit here).
 *
 * Legacy Phase 1 slugs are reconciled without losing assignments:
 * support -> support_agent, finance -> finance_manager. If only the legacy
 * role exists it is renamed in place (same id, assignments untouched). If
 * both exist, user_roles and role_permissions rows are merged into the new
 * role and the legacy role is deleted.
 *
 * Matrix decisions:
 * - super_admin: every permission (plus Gate::before / hasPermission bypass).
 * - admin: everything except permissions.update (cannot rewrite the matrix)
 *   and roles.delete (cannot delete roles).
 * - finance_manager: admin dashboard, settings.view, audit-logs.view,
 *   users.view, own profile. No settings.update.
 * - support_agent: admin dashboard, users.view, audit-logs.view, own profile.
 *   Deliberately no users.update (status changes stay with admin for now).
 * - content_manager: admin dashboard, notification templates (full CRUD),
 *   translations view/update, locales.view, own profile.
 * - astrologer / puja_provider / shop_vendor / instructor: own dashboard +
 *   own profile only (module permissions arrive with their phases).
 * - customer: own profile only; no admin/dashboard permissions.
 */
class RolePermissionSeeder extends Seeder
{
    /** @var array<string, string> legacy slug => current slug */
    public const LEGACY_ROLE_SLUGS = [
        'support' => 'support_agent',
        'finance' => 'finance_manager',
    ];

    /** @var array<string, array{string, string}> slug => [name, description] */
    public const ROLES = [
        'super_admin' => ['Super Admin', 'Full platform access, including Horizon and settings.'],
        'admin' => ['Admin', 'Platform administration and settings.'],
        'finance_manager' => ['Finance Manager', 'Finance, payout and audit oversight.'],
        'astrologer' => ['Astrologer', 'Verified astrologer offering consultations.'],
        'customer' => ['Customer', 'Default role for new registrations.'],
        'puja_provider' => ['Puja Provider', 'Provides e-Puja services.'],
        'shop_vendor' => ['Shop Vendor', 'Sells products in AstroShop.'],
        'instructor' => ['Instructor', 'Teaches courses on the platform.'],
        'support_agent' => ['Support Agent', 'Customer support operations.'],
        'content_manager' => ['Content Manager', 'Manages templates, translations and editorial content.'],
    ];

    /**
     * Role => permission slugs. '*' = every permission in the catalog;
     * 'all-except:...' handled in matrixFor().
     *
     * @var array<string, list<string>>
     */
    public const MATRIX = [
        'super_admin' => ['*'],
        'admin' => ['*', '-permissions.update', '-roles.delete'],
        'finance_manager' => [
            'dashboard.admin.view', 'settings.view', 'audit-logs.view',
            'users.view', 'profile.view', 'profile.update',
            'finance.view', 'finance.adjust', 'finance.refund',
            'finance.withdrawals.review', 'finance.payouts.record',
            'finance.reports.export', 'finance.commission.manage',
            'finance.packages.manage', 'finance.rates.manage',
            'finance.payments.verify',
            'consultations.billing.view', 'consultations.adjust', 'gifts.admin.view',
            'puja.bookings.view', 'puja.refunds.manage', 'puja.reports.view',
            'shop.orders.view', 'shop.refunds.manage', 'shop.reports.view',
            'courses.enrollments.view', 'courses.refunds.manage', 'courses.reports.view',
            'analytics.view', 'marketing.referrals.view', 'marketing.coupons.manage', 'notifications.deliveries.view',
        ],
        'support_agent' => [
            'dashboard.admin.view', 'users.view', 'audit-logs.view', 'astrologers.view',
            'profile.view', 'profile.update',
            'consultations.view', 'consultations.disputes.resolve',
            'live.moderate', 'live.admin.view',
            'puja.bookings.view', 'puja.providers.view', 'puja.disputes.resolve',
            'shop.orders.view', 'shop.vendors.view', 'shop.returns.manage',
            'courses.instructors.view', 'courses.enrollments.view', 'courses.reviews.moderate',
            'support.tickets.view', 'support.tickets.manage',
        ],
        'content_manager' => [
            'dashboard.admin.view',
            'notification-templates.view', 'notification-templates.create',
            'notification-templates.update', 'notification-templates.delete',
            'translations.view', 'translations.update', 'locales.view',
            'horoscope.view', 'horoscope.create', 'horoscope.update', 'horoscope.delete',
            'stories.moderate', 'stories.admin.view', 'puja.catalog.manage',
            'shop.catalog.manage', 'shop.coupons.manage',
            'courses.catalog.manage', 'courses.reviews.moderate',
            'cms.pages.view', 'cms.pages.update', 'blog.view', 'blog.create', 'blog.update',
            'blog.categories.manage', 'marketing.banners.manage',
            'profile.view', 'profile.update',
        ],
        'astrologer' => ['dashboard.view', 'profile.view', 'profile.update', 'astrology.use', 'ai.use', 'live.host', 'stories.create', 'puja.book', 'shop.buy', 'courses.learn'],
        'puja_provider' => ['dashboard.view', 'profile.view', 'profile.update', 'astrology.use', 'ai.use', 'puja.book', 'puja.provider.operate', 'shop.buy', 'courses.learn'],
        'shop_vendor' => ['dashboard.view', 'profile.view', 'profile.update', 'astrology.use', 'ai.use', 'puja.book', 'shop.buy', 'shop.vendor.operate', 'courses.learn'],
        'instructor' => ['dashboard.view', 'profile.view', 'profile.update', 'astrology.use', 'ai.use', 'puja.book', 'shop.buy', 'courses.learn', 'courses.instructor.operate'],
        'customer' => ['profile.view', 'profile.update', 'astrology.use', 'ai.use', 'puja.book', 'shop.buy', 'courses.learn'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $this->reconcileLegacyRoles();

            $roles = [];
            foreach (self::ROLES as $slug => [$name, $description]) {
                $roles[$slug] = Role::query()->updateOrCreate(
                    ['slug' => $slug],
                    ['name' => $name, 'description' => $description, 'is_system' => true],
                );
            }

            $permissions = [];
            foreach ((array) config('askastro.permissions', []) as $slug => [$group, $name]) {
                $permissions[$slug] = Permission::query()->updateOrCreate(
                    ['slug' => $slug],
                    ['name' => $name, 'group' => $group],
                );
            }

            foreach (self::MATRIX as $roleSlug => $grants) {
                $ids = collect($this->expandGrants($grants, array_keys($permissions)))
                    ->map(fn (string $slug) => $permissions[$slug]->id)
                    ->all();
                $roles[$roleSlug]->permissions()->sync($ids);
            }
        });
    }

    /**
     * @param  list<string>  $grants
     * @param  list<string>  $allSlugs
     * @return list<string>
     */
    private function expandGrants(array $grants, array $allSlugs): array
    {
        $result = in_array('*', $grants, true) ? $allSlugs : [];

        foreach ($grants as $grant) {
            if ($grant === '*') {
                continue;
            }
            if (str_starts_with($grant, '-')) {
                $result = array_values(array_diff($result, [substr($grant, 1)]));
            } elseif (in_array($grant, $allSlugs, true)) {
                $result[] = $grant;
            }
        }

        return array_values(array_unique($result));
    }

    private function reconcileLegacyRoles(): void
    {
        foreach (self::LEGACY_ROLE_SLUGS as $legacy => $current) {
            $legacyRole = Role::query()->where('slug', $legacy)->first();
            if ($legacyRole === null) {
                continue;
            }

            $currentRole = Role::query()->where('slug', $current)->first();

            if ($currentRole === null) {
                // Rename in place: same id, so user_roles rows are untouched.
                [$name, $description] = self::ROLES[$current];
                $legacyRole->update([
                    'slug' => $current,
                    'name' => $name,
                    'description' => $description,
                    'is_system' => true,
                ]);

                continue;
            }

            // Both exist: merge assignments into the current role, then
            // delete the legacy role. insertOrIgnore preserves existing
            // assigned_at values and avoids duplicate-key failures.
            foreach (DB::table('user_roles')->where('role_id', $legacyRole->id)->get() as $row) {
                DB::table('user_roles')->insertOrIgnore([
                    'user_id' => $row->user_id,
                    'role_id' => $currentRole->id,
                    'assigned_at' => $row->assigned_at,
                ]);
            }

            if (DB::getSchemaBuilder()->hasTable('role_permissions')) {
                foreach (DB::table('role_permissions')->where('role_id', $legacyRole->id)->get() as $row) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $currentRole->id,
                        'permission_id' => $row->permission_id,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                }
            }

            $legacyRole->delete();
        }
    }
}
