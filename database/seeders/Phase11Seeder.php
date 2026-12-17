<?php

namespace Database\Seeders;

use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 11 seed: security settings group. Idempotent; admin edits are
 * preserved (firstOrCreate for values).
 */
class Phase11Seeder extends Seeder
{
    public const SETTINGS = [
        // key => [value, group, type, encrypted, label]
        'security.mfa_enforce_privileged' => [false, 'security', 'boolean', false,
            'Require TOTP MFA enrollment for super_admin/admin before admin access'],
    ];

    public function run(): void
    {
        SettingGroup::query()->updateOrCreate(
            ['key' => 'security'],
            ['name' => 'Security', 'description' => 'MFA enforcement and account-security switches.', 'sort_order' => 180],
        );

        $sort = 0;
        foreach (self::SETTINGS as $key => [$value, $group, $type, $encrypted, $label]) {
            $sort += 10;
            $groupId = SettingGroup::query()->where('key', $group)->value('id');
            $setting = Setting::query()->firstOrCreate(['key' => $key], [
                'value' => Setting::encodeValue($value), 'type' => $type, 'group' => $group,
                'setting_group_id' => $groupId, 'is_public' => false, 'is_encrypted' => $encrypted,
                'label' => $label, 'description' => $label, 'sort_order' => $sort,
            ]);
            $setting->fill(['type' => $type, 'group' => $group, 'setting_group_id' => $groupId,
                'is_encrypted' => $encrypted, 'label' => $label, 'sort_order' => $sort])->save();
        }

        app(SettingsService::class)->forgetCache();
    }
}
