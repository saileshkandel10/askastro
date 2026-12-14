<?php

namespace Database\Seeders;

use App\Modules\Finance\Models\LedgerAccount;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 4 consultation seed: consultation.* settings (Agora certificate /
 * notification secret encrypted and empty until an admin configures real
 * credentials — audio/video stay blocked until then), consultation
 * permissions + role grants, en/ne/hi notification templates, and ledger
 * account 1300 (astrologer receivable for dispute refunds that exceed the
 * astrologer's held earnings). Idempotent and value-preserving for
 * settings, like FinanceSeeder. Permission catalog also lives in
 * config/askastro.php and the matrix in RolePermissionSeeder; the grants
 * here make this seeder safe to run standalone.
 */
class ConsultationSeeder extends Seeder
{
    /** slug => [group, name] */
    public const PERMISSIONS = [
        'consultations.view' => ['consultations', 'View consultations'],
        'consultations.manage' => ['consultations', 'Manage consultations (force end / cancel)'],
        'consultations.disputes.resolve' => ['consultations', 'Resolve consultation disputes'],
        'consultations.billing.view' => ['consultations', 'View consultation billing'],
        'consultations.messages.view' => ['consultations', 'View consultation chat messages'],
        'consultations.adjust' => ['consultations', 'Adjust consultation billing / refunds'],
    ];

    /** role slug => granted consultation permissions (admin/super_admin get all via matrix '*') */
    public const ROLE_GRANTS = [
        'support_agent' => ['consultations.view', 'consultations.disputes.resolve'],
        'finance_manager' => ['consultations.billing.view', 'consultations.adjust'],
    ];

    public function run(): void
    {
        LedgerAccount::query()->updateOrCreate(
            ['code' => '1300'],
            ['name' => 'Astrologer receivable', 'type' => 'asset', 'currency' => 'NPR', 'normal_balance' => 'debit', 'is_system' => true, 'is_active' => true],
        );

        $this->seedPermissions();
        $this->seedSettings();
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
        $group = SettingGroup::query()->updateOrCreate(
            ['key' => 'consultation'],
            ['name' => 'Consultations', 'description' => 'Consultation billing, free intro, presence timeouts and Agora (audio/video) configuration. Agora secrets are encrypted; audio/video stay unavailable until configured.', 'sort_order' => 130],
        );

        // key => [value, type, is_public, is_encrypted, label]
        $settings = [
            'consultation.billing_interval_seconds' => [60, 'integer', false, false, 'Billing interval (seconds per charged period)'],
            'consultation.minimum_duration_seconds' => [60, 'integer', false, false, 'Minimum billed duration once past grace (seconds)'],
            'consultation.grace_seconds' => [30, 'integer', true, false, 'Free grace period at session start (seconds)'],
            'consultation.initial_reserve_minutes' => [5, 'integer', false, false, 'Initial wallet hold (minutes of rate)'],
            'consultation.low_balance_warning_minutes' => [2, 'integer', false, false, 'Low-balance warning threshold (minutes of rate)'],
            'consultation.free_intro_enabled' => [false, 'boolean', true, false, 'Free intro consultations enabled'],
            'consultation.free_intro_minutes' => [3, 'integer', true, false, 'Free intro duration cap (minutes)'],
            'consultation.free_intro_once_per_pair' => [true, 'boolean', false, false, 'Free intro only once per customer/astrologer pair'],
            'consultation.request_expiry_seconds' => [120, 'integer', false, false, 'Instant request expiry (seconds awaiting acceptance)'],
            'consultation.connecting_timeout_seconds' => [120, 'integer', false, false, 'Connecting timeout (seconds)'],
            'consultation.heartbeat_timeout_seconds' => [90, 'integer', false, false, 'Heartbeat timeout before session is failed (seconds)'],
            'consultation.max_session_minutes' => [120, 'integer', false, false, 'Maximum session duration (minutes)'],
            'consultation.agora_app_id' => ['', 'string', true, false, 'Agora App ID (required for audio/video)'],
            'consultation.agora_app_certificate' => ['', 'string', false, true, 'Agora App Certificate (required for audio/video tokens)'],
            'consultation.agora_token_ttl_seconds' => [3600, 'integer', false, false, 'Agora token TTL (seconds)'],
            'consultation.agora_notification_secret' => ['', 'string', false, true, 'Agora notification (webhook) secret'],
            'consultation.chat_attachments_max_kb' => [5120, 'integer', true, false, 'Chat attachment max size (KB)'],
            'consultation.scheduled_start_window_minutes' => [15, 'integer', true, false, 'Scheduled session start window (± minutes)'],
        ];

        $sort = 0;
        foreach ($settings as $key => [$value, $type, $isPublic, $isEncrypted, $label]) {
            $sort += 10;
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value, $isEncrypted),
                    'type' => $type, 'group' => 'consultation', 'setting_group_id' => $group->id,
                    'is_public' => $isPublic, 'is_encrypted' => $isEncrypted,
                    'label' => $label, 'description' => '', 'sort_order' => $sort,
                ],
            );
            if ($isEncrypted && ! $setting->is_encrypted) {
                $setting->value = Setting::encodeValue($setting->decodedValue(), encrypted: true);
            }
            $setting->fill([
                'type' => $type, 'group' => 'consultation', 'setting_group_id' => $group->id,
                'is_public' => $isPublic, 'is_encrypted' => $isEncrypted,
                'label' => $label, 'sort_order' => $sort,
            ])->save();
        }
    }

    private function seedTemplates(): void
    {
        $placeholders = ['name', 'app_name', 'customer_name', 'astrologer_name', 'type', 'amount', 'currency', 'reason', 'scheduled_at', 'session_uuid'];
        $templates = [
            ['consultation_requested', 'en', 'New consultation request', 'Namaste {{name}}, {{customer_name}} has requested a {{type}} consultation on {{app_name}}. Please respond before it expires.'],
            ['consultation_requested', 'ne', 'नयाँ परामर्श अनुरोध', 'नमस्ते {{name}}, {{customer_name}} ले {{app_name}} मा {{type}} परामर्श अनुरोध गर्नुभएको छ। म्याद सकिनुअघि जवाफ दिनुहोस्।'],
            ['consultation_requested', 'hi', 'नया परामर्श अनुरोध', 'नमस्ते {{name}}, {{customer_name}} ने {{app_name}} पर {{type}} परामर्श का अनुरोध किया है। कृपया समाप्त होने से पहले जवाब दें।'],
            ['consultation_accepted', 'en', 'Consultation accepted', 'Namaste {{name}}, {{astrologer_name}} has accepted your {{type}} consultation on {{app_name}}.'],
            ['consultation_accepted', 'ne', 'परामर्श स्वीकार भयो', 'नमस्ते {{name}}, {{astrologer_name}} ले तपाईंको {{type}} परामर्श {{app_name}} मा स्वीकार गर्नुभयो।'],
            ['consultation_accepted', 'hi', 'परामर्श स्वीकार हुआ', 'नमस्ते {{name}}, {{astrologer_name}} ने {{app_name}} पर आपका {{type}} परामर्श स्वीकार किया है।'],
            ['consultation_rejected', 'en', 'Consultation declined', 'Namaste {{name}}, {{astrologer_name}} could not accept your consultation on {{app_name}}. {{reason}} Any reserved amount has been returned to your wallet.'],
            ['consultation_rejected', 'ne', 'परामर्श अस्वीकृत', 'नमस्ते {{name}}, {{astrologer_name}} ले {{app_name}} मा तपाईंको परामर्श स्वीकार गर्न सक्नुभएन। {{reason}} आरक्षित रकम तपाईंको वालेटमा फिर्ता भएको छ।'],
            ['consultation_rejected', 'hi', 'परामर्श अस्वीकृत', 'नमस्ते {{name}}, {{astrologer_name}} {{app_name}} पर आपका परामर्श स्वीकार नहीं कर सके। {{reason}} आरक्षित राशि आपके वॉलेट में लौट आई है।'],
            ['consultation_cancelled', 'en', 'Consultation cancelled', 'Namaste {{name}}, your {{type}} consultation with {{astrologer_name}} on {{app_name}} was cancelled. Any reserved amount has been returned to your wallet.'],
            ['consultation_cancelled', 'ne', 'परामर्श रद्द भयो', 'नमस्ते {{name}}, {{app_name}} मा {{astrologer_name}} सँगको तपाईंको {{type}} परामर्श रद्द भयो। आरक्षित रकम तपाईंको वालेटमा फिर्ता भएको छ।'],
            ['consultation_cancelled', 'hi', 'परामर्श रद्द हुआ', 'नमस्ते {{name}}, {{app_name}} पर {{astrologer_name}} के साथ आपका {{type}} परामर्श रद्द हो गया। आरक्षित राशि आपके वॉलेट में लौट आई है।'],
            ['consultation_completed', 'en', 'Consultation completed', 'Namaste {{name}}, your {{type}} consultation with {{astrologer_name}} on {{app_name}} is complete. Total charged: {{currency}} {{amount}}.'],
            ['consultation_completed', 'ne', 'परामर्श सम्पन्न', 'नमस्ते {{name}}, {{app_name}} मा {{astrologer_name}} सँगको तपाईंको {{type}} परामर्श सम्पन्न भयो। कुल शुल्क: {{currency}} {{amount}}।'],
            ['consultation_completed', 'hi', 'परामर्श पूर्ण हुआ', 'नमस्ते {{name}}, {{app_name}} पर {{astrologer_name}} के साथ आपका {{type}} परामर्श पूर्ण हो गया। कुल शुल्क: {{currency}} {{amount}}।'],
            ['consultation_low_balance', 'en', 'Low wallet balance', 'Namaste {{name}}, your {{app_name}} wallet balance is running low during this consultation. Please recharge to avoid interruption.'],
            ['consultation_low_balance', 'ne', 'वालेट ब्यालेन्स कम छ', 'नमस्ते {{name}}, यो परामर्शका क्रममा तपाईंको {{app_name}} वालेट ब्यालेन्स कम हुँदैछ। अवरोध नआओस् भनेर रिचार्ज गर्नुहोस्।'],
            ['consultation_low_balance', 'hi', 'वॉलेट बैलेंस कम है', 'नमस्ते {{name}}, इस परामर्श के दौरान आपका {{app_name}} वॉलेट बैलेंस कम हो रहा है। रुकावट से बचने के लिए रिचार्ज करें।'],
            ['consultation_dispute_opened', 'en', 'Consultation dispute opened', 'Namaste {{name}}, a dispute has been opened for a {{type}} consultation on {{app_name}}. Our team will review it.'],
            ['consultation_dispute_opened', 'ne', 'परामर्श विवाद खोलियो', 'नमस्ते {{name}}, {{app_name}} मा {{type}} परामर्शका लागि विवाद खोलिएको छ। हाम्रो टोलीले समीक्षा गर्नेछ।'],
            ['consultation_dispute_opened', 'hi', 'परामर्श विवाद खोला गया', 'नमस्ते {{name}}, {{app_name}} पर {{type}} परामर्श के लिए विवाद खोला गया है। हमारी टीम इसकी समीक्षा करेगी।'],
            ['consultation_dispute_resolved', 'en', 'Consultation dispute resolved', 'Namaste {{name}}, your consultation dispute on {{app_name}} has been resolved. Refund issued: {{currency}} {{amount}}.'],
            ['consultation_dispute_resolved', 'ne', 'परामर्श विवाद समाधान भयो', 'नमस्ते {{name}}, {{app_name}} मा तपाईंको परामर्श विवाद समाधान भएको छ। फिर्ता रकम: {{currency}} {{amount}}।'],
            ['consultation_dispute_resolved', 'hi', 'परामर्श विवाद हल हुआ', 'नमस्ते {{name}}, {{app_name}} पर आपका परामर्श विवाद हल हो गया है। रिफंड: {{currency}} {{amount}}।'],
            ['consultation_reminder', 'en', 'Consultation reminder', 'Namaste {{name}}, your {{type}} consultation with {{astrologer_name}} on {{app_name}} is scheduled for {{scheduled_at}}.'],
            ['consultation_reminder', 'ne', 'परामर्श सम्झना', 'नमस्ते {{name}}, {{app_name}} मा {{astrologer_name}} सँगको तपाईंको {{type}} परामर्श {{scheduled_at}} का लागि तय भएको छ।'],
            ['consultation_reminder', 'hi', 'परामर्श अनुस्मारक', 'नमस्ते {{name}}, {{app_name}} पर {{astrologer_name}} के साथ आपका {{type}} परामर्श {{scheduled_at}} के लिए निर्धारित है।'],
        ];
        foreach ($templates as [$key, $locale, $subject, $body]) {
            foreach (['database', 'mail'] as $channel) {
                NotificationTemplate::query()->firstOrCreate(
                    ['key' => $key, 'locale' => $locale, 'channel' => $channel],
                    ['subject' => $subject, 'body' => $body, 'placeholders' => $placeholders],
                );
            }
        }
    }
}
