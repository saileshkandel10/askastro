<?php

namespace Database\Seeders;

use App\Modules\Ai\Models\AiSubscriptionPlan;
use App\Modules\Ai\Services\AiSettings;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 6 (Module A) AI Astro: ai.* settings, permissions + role grants,
 * and example subscription plans. Idempotent and value-preserving (safe
 * for the Vercel demo entrypoint's migrate --seed). AI ships DISABLED and
 * UNCONFIGURED: an admin must add a provider API key (encrypted) and
 * enable it. Defaults: 3 free messages/day, then NPR 5 (500 paisa) per
 * message, daily cap 50.
 *
 * Coordinator: register in DatabaseSeeder AFTER RolePermissionSeeder
 * (this seeder attaches grants to existing roles; also add the three
 * permissions to config/askastro.php + the role matrix so a
 * RolePermissionSeeder re-run does not strip them — see
 * docs/phase6-integration-ai.md).
 */
class AiSeeder extends Seeder
{
    /** slug => [group, name, roles granted] */
    public const PERMISSIONS = [
        'ai.use' => ['ai', 'Use AI Astro chat', ['customer', 'astrologer', 'puja_provider', 'shop_vendor', 'instructor']],
        'ai.admin.view' => ['ai', 'View AI Astro settings, plans and usage', ['admin', 'super_admin']],
        'ai.admin.update' => ['ai', 'Update AI Astro settings and plans', ['admin', 'super_admin']],
    ];

    /** slug => plan attributes (platform config; admin-editable) */
    public const PLANS = [
        'ai-monthly' => [
            'name' => 'AI Astro Monthly',
            'description' => '30 days of AI Astro with a generous daily allowance.',
            'price_paisa' => 29900, // NPR 299
            'duration_days' => 30,
            'daily_allowance' => 30,
            'total_allowance' => null,
            'premium' => false,
            'active' => true,
            'sort' => 10,
        ],
        'ai-premium-monthly' => [
            'name' => 'AI Astro Premium Monthly',
            'description' => '30 days of AI Astro Premium with a higher daily allowance.',
            'price_paisa' => 59900, // NPR 599
            'duration_days' => 30,
            'daily_allowance' => 100,
            'total_allowance' => null,
            'premium' => true,
            'active' => true,
            'sort' => 20,
        ],
    ];

    public function run(): void
    {
        $group = SettingGroup::query()->updateOrCreate(
            ['key' => 'ai'],
            ['name' => 'AI Astro', 'description' => 'AI Astro provider, prompts, pricing, allowances and subscription plans.', 'sort_order' => 120],
        );

        $sort = 0;
        foreach (AiSettings::DEFINITIONS as $key => [$value, $type, $isEncrypted, $label, $description]) {
            $sort += 10;
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value, $isEncrypted),
                    'type' => $type,
                    'group' => 'ai',
                    'setting_group_id' => $group->id,
                    'is_public' => false,
                    'is_encrypted' => $isEncrypted,
                    'label' => $label,
                    'description' => $description,
                    'sort_order' => $sort,
                ],
            );
            // Refresh metadata only; preserve admin-edited values.
            $setting->fill([
                'type' => $type,
                'group' => 'ai',
                'setting_group_id' => $group->id,
                'is_encrypted' => $isEncrypted,
                'label' => $label,
                'description' => $description,
                'sort_order' => $sort,
            ])->save();
        }
        app(SettingsService::class)->forgetCache();

        foreach (self::PERMISSIONS as $slug => [$permGroup, $name, $roleSlugs]) {
            $permission = Permission::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'group' => $permGroup],
            );
            foreach ($roleSlugs as $roleSlug) {
                $role = Role::query()->where('slug', $roleSlug)->first();
                $role?->permissions()->syncWithoutDetaching([$permission->id]);
            }
        }

        foreach (self::PLANS as $slug => $attributes) {
            AiSubscriptionPlan::query()->firstOrCreate(
                ['slug' => $slug],
                $attributes + ['currency' => 'NPR'],
            );
        }
    }
}
