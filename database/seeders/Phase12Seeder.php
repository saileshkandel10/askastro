<?php
namespace Database\Seeders;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;
/** Phase 12: mobile version-gate settings. Idempotent; admin edits preserved. */
class Phase12Seeder extends Seeder {
    public const SETTINGS = [
        'mobile.min_supported_version_android' => ['1.0.0', 'mobile', 'string', false, 'Minimum supported Android app version (force update below)'],
        'mobile.min_supported_version_ios' => ['1.0.0', 'mobile', 'string', false, 'Minimum supported iOS app version (force update below)'],
        'mobile.latest_version_android' => ['1.0.0', 'mobile', 'string', false, 'Latest Android app version'],
        'mobile.latest_version_ios' => ['1.0.0', 'mobile', 'string', false, 'Latest iOS app version'],
        'mobile.android_store_url' => ['', 'mobile', 'string', false, 'Google Play listing URL (set after store listing exists)'],
        'mobile.ios_store_url' => ['', 'mobile', 'string', false, 'App Store listing URL (set after store listing exists)'],
        'mobile.force_update_message' => ['', 'mobile', 'string', false, 'Force-update message shown by the app (empty = app default)'],
    ];
    public function run(): void {
        SettingGroup::query()->updateOrCreate(['key' => 'mobile'],
            ['name' => 'Mobile App', 'description' => 'Native app version gate and store links.', 'sort_order' => 190]);
        $sort = 0;
        foreach (self::SETTINGS as $key => [$value, $group, $type, $encrypted, $label]) {
            $sort += 10;
            $groupId = SettingGroup::query()->where('key', $group)->value('id');
            $setting = Setting::query()->firstOrCreate(['key' => $key], [
                'value' => Setting::encodeValue($value), 'type' => $type, 'group' => $group,
                'setting_group_id' => $groupId, 'is_public' => true, 'is_encrypted' => $encrypted,
                'label' => $label, 'description' => $label, 'sort_order' => $sort,
            ]);
            $setting->fill(['type' => $type, 'group' => $group, 'setting_group_id' => $groupId,
                'is_encrypted' => $encrypted, 'label' => $label, 'sort_order' => $sort])->save();
        }
        app(SettingsService::class)->forgetCache();
    }
}
