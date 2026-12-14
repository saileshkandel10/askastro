<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Live\Models\Gift;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 6 live streaming + virtual gifts seed: permissions + role
 * grants, live.* / gifts.* settings (replay webhook secret encrypted
 * and empty until an admin configures a recording provider), the
 * starter gift catalog, and en/ne/hi live notification templates.
 * Idempotent and value-preserving (admin-edited settings and gift
 * prices/active flags survive re-seeding). NOT registered in
 * DatabaseSeeder yet — coordinator registers it (see
 * docs/phase6-integration-live.md).
 */
class LiveSeeder extends Seeder
{
    /** slug => [group, name] */
    public const PERMISSIONS = [
        'live.host' => ['live', 'Host live sessions (approved astrologers)'],
        'live.moderate' => ['live', 'Moderate live rooms (mute/ban, delete chat, force-end)'],
        'live.admin.view' => ['live', 'View live sessions in admin'],
        'live.admin.update' => ['live', 'Manage live sessions in admin'],
        'gifts.admin.view' => ['gifts', 'View gift catalog and transactions in admin'],
        'gifts.admin.update' => ['gifts', 'Manage gift catalog and commission in admin'],
    ];

    /** role slug => granted permissions (super_admin bypasses; admin granted explicitly) */
    public const ROLE_GRANTS = [
        'astrologer' => ['live.host'],
        'support_agent' => ['live.moderate', 'live.admin.view'],
        'finance_manager' => ['gifts.admin.view'],
        'admin' => [
            'live.moderate', 'live.admin.view', 'live.admin.update',
            'gifts.admin.view', 'gifts.admin.update',
        ],
    ];

    /** Starter catalog: slug => [name_en, name_ne, name_hi, icon, color, price_paisa, animation] */
    public const GIFTS = [
        'flower' => ['Flower', 'फूल', 'फूल', 'flower-2', '#E879A6', 1000, 'float'],
        'diya-lamp' => ['Diya Lamp', 'दियो', 'दीया', 'flame', '#C49A52', 2100, 'glow'],
        'gem' => ['Gem', 'रत्न', 'रत्न', 'gem', '#7C5CD6', 5100, 'burst'],
        'crown' => ['Crown', 'मुकुट', 'मुकुट', 'crown', '#C49A52', 11000, 'rise'],
    ];

    public function run(): void
    {
        $this->seedPermissions();
        $this->seedSettings();
        $this->seedGifts();
        $this->seedTemplates();
        app(SettingsService::class)->forgetCache();
    }

    private function seedPermissions(): void
    {
        $permissions = [];
        foreach (self::PERMISSIONS as $slug => [$group, $name]) {
            $permissions[$slug] = Permission::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'group' => $group],
            );
        }

        foreach (self::ROLE_GRANTS as $roleSlug => $slugs) {
            $role = Role::query()->where('slug', $roleSlug)->first();
            if ($role === null) {
                continue;
            }
            $role->permissions()->syncWithoutDetaching(
                collect($slugs)->map(fn (string $slug) => $permissions[$slug]->id)->all(),
            );
        }
    }

    private function seedSettings(): void
    {
        $groups = [
            'live' => ['Live Streaming', 'Live rooms, viewer presence, chat slow mode and replay recording webhook.', 140],
            'gifts' => ['Virtual Gifts', 'Gift catalog commission. Prices are per-gift in the catalog.', 150],
        ];
        foreach ($groups as $key => [$name, $description, $sortOrder]) {
            SettingGroup::query()->updateOrCreate(
                ['key' => $key],
                ['name' => $name, 'description' => $description, 'sort_order' => $sortOrder],
            );
        }

        // key => [value, type, is_public, is_encrypted, label]
        $settings = [
            'live.viewer_heartbeat_window_seconds' => [45, 'integer', true, false, 'Viewer heartbeat window (seconds)'],
            'live.chat_slow_mode_max_seconds' => [300, 'integer', false, false, 'Max chat slow mode (seconds)'],
            'live.replay_webhook_secret' => ['', 'string', false, true, 'Replay recording webhook secret (empty = webhook disabled)'],
            'gifts.commission_percent' => [20, 'integer', false, false, 'Gift platform commission (percent)'],
        ];

        $sort = 0;
        foreach ($settings as $key => [$value, $type, $isPublic, $isEncrypted, $label]) {
            $sort += 10;
            $groupKey = explode('.', $key)[0];
            $group = SettingGroup::query()->where('key', $groupKey)->first();
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value, $isEncrypted),
                    'type' => $type, 'group' => $groupKey, 'setting_group_id' => $group?->id,
                    'is_public' => $isPublic, 'is_encrypted' => $isEncrypted,
                    'label' => $label, 'description' => '', 'sort_order' => $sort,
                ],
            );
            if ($isEncrypted && ! $setting->is_encrypted) {
                $setting->value = Setting::encodeValue($setting->decodedValue(), encrypted: true);
            }
            $setting->fill([
                'type' => $type, 'group' => $groupKey, 'setting_group_id' => $group?->id,
                'is_public' => $isPublic, 'is_encrypted' => $isEncrypted,
                'label' => $label, 'sort_order' => $sort,
            ])->save();
        }
    }

    private function seedGifts(): void
    {
        $sort = 0;
        foreach (self::GIFTS as $slug => [$en, $ne, $hi, $icon, $color, $price, $animation]) {
            $sort += 10;
            $gift = Gift::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi,
                    'icon' => $icon, 'color' => $color, 'price_paisa' => $price,
                    'animation' => $animation, 'is_active' => true, 'sort_order' => $sort,
                ],
            );
            // Refresh display metadata only; preserve admin price/active edits.
            $gift->fill([
                'name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi,
                'icon' => $icon, 'color' => $color, 'animation' => $animation,
                'sort_order' => $sort,
            ])->save();
        }
    }

    private function seedTemplates(): void
    {
        $placeholders = ['name', 'app_name', 'astrologer_name', 'title', 'scheduled_at', 'live_session_id'];
        $templates = [
            ['live_scheduled', 'en', 'Live session scheduled', 'Namaste {{name}}, {{astrologer_name}} scheduled a live session on {{app_name}}: {{title}} ({{scheduled_at}}).'],
            ['live_scheduled', 'ne', 'लाइभ सत्र तय भयो', 'नमस्ते {{name}}, {{astrologer_name}} ले {{app_name}} मा लाइभ सत्र तय गर्नुभएको छ: {{title}} ({{scheduled_at}})।'],
            ['live_scheduled', 'hi', 'लाइव सत्र निर्धारित हुआ', 'नमस्ते {{name}}, {{astrologer_name}} ने {{app_name}} पर लाइव सत्र निर्धारित किया है: {{title}} ({{scheduled_at}})।'],
            ['live_started', 'en', 'Live now', 'Namaste {{name}}, {{astrologer_name}} is live now on {{app_name}}: {{title}}. Join the room to watch and ask questions.'],
            ['live_started', 'ne', 'अहिले लाइभ', 'नमस्ते {{name}}, {{astrologer_name}} अहिले {{app_name}} मा लाइभ हुनुहुन्छ: {{title}}। हेर्न र प्रश्न सोध्न कोठामा सामेल हुनुहोस्।'],
            ['live_started', 'hi', 'अभी लाइव', 'नमस्ते {{name}}, {{astrologer_name}} अभी {{app_name}} पर लाइव हैं: {{title}}। देखने और प्रश्न पूछने के लिए कमरे में शामिल हों।'],
        ];
        foreach ($templates as [$key, $locale, $subject, $body]) {
            NotificationTemplate::query()->firstOrCreate(
                ['key' => $key, 'locale' => $locale, 'channel' => 'database'],
                ['subject' => $subject, 'body' => $body, 'placeholders' => $placeholders],
            );
        }
    }
}
