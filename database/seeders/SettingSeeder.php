<?php

namespace Database\Seeders;

use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Setting groups + platform settings. Idempotent and value-preserving:
 * existing rows keep their (possibly admin-edited) value; only metadata
 * (group, type, label, description, sort_order, is_public, is_encrypted)
 * is refreshed. Encrypted placeholders seed as an encrypted empty string —
 * real credentials are entered by an admin later, never in code.
 *
 * Existing Phase 1 keys keep working unchanged: platform.name,
 * platform.default_locale, platform.default_currency, platform.timezone,
 * commission.default_percent (group metadata moved commission -> platform).
 */
class SettingSeeder extends Seeder
{
    /** group key => [name, description, sort_order] */
    public const GROUPS = [
        'general' => ['General', 'Website identity and branding.', 10],
        'contact' => ['Contact', 'Public contact details.', 20],
        'social' => ['Social', 'Social profile URLs.', 30],
        'localization' => ['Localization', 'Locale, currency, timezone and formats.', 40],
        'maintenance' => ['Maintenance', 'Maintenance mode controls.', 50],
        'registration' => ['Registration', 'Sign-up controls.', 60],
        'email' => ['Email', 'Outgoing mail configuration. Credentials are encrypted.', 70],
        'otp' => ['OTP', 'One-time-code provider configuration. API key is encrypted.', 80],
        'pwa' => ['PWA', 'Installable web app identity.', 90],
        'platform' => ['Platform', 'Platform-wide business configuration.', 100],
    ];

    /**
     * key => [value, group, type, is_public, is_encrypted, label, description]
     * Order within a group follows declaration order (sort_order assigned).
     */
    public const SETTINGS = [
        // General — platform.name is the website name (Phase 1 key, kept).
        'platform.name' => ['ASK ASTRO', 'general', 'string', true, false, 'Website name', 'Public platform / website name.'],
        'general.logo' => ['', 'general', 'image', true, false, 'Logo', 'Storage path of the site logo image. Empty until brand assets are uploaded.'],
        'general.favicon' => ['', 'general', 'image', true, false, 'Favicon', 'Storage path of the favicon image. Empty until brand assets are uploaded.'],
        'general.tagline' => ['', 'general', 'string', true, false, 'Tagline', 'Short public tagline.'],

        // Contact
        'contact.email' => ['', 'contact', 'string', true, false, 'Contact email', 'Public support/contact email address.'],
        'contact.phone' => ['', 'contact', 'string', true, false, 'Contact phone', 'Public contact phone number.'],
        'contact.address' => ['', 'contact', 'text', true, false, 'Contact address', 'Public office address.'],

        // Social
        'social.facebook_url' => ['', 'social', 'string', true, false, 'Facebook URL', ''],
        'social.instagram_url' => ['', 'social', 'string', true, false, 'Instagram URL', ''],
        'social.youtube_url' => ['', 'social', 'string', true, false, 'YouTube URL', ''],
        'social.tiktok_url' => ['', 'social', 'string', true, false, 'TikTok URL', ''],
        'social.x_url' => ['', 'social', 'string', true, false, 'X URL', ''],
        'social.linkedin_url' => ['', 'social', 'string', true, false, 'LinkedIn URL', ''],

        // Localization — Phase 1 platform.* keys live in this group.
        'platform.default_locale' => ['en', 'localization', 'string', true, false, 'Default locale', 'Default locale (en, ne or hi).'],
        'platform.default_currency' => ['NPR', 'localization', 'string', true, false, 'Default currency', 'Default currency code.'],
        'platform.timezone' => ['Asia/Kathmandu', 'localization', 'string', true, false, 'Timezone', 'Platform timezone.'],
        'localization.date_format' => ['Y-m-d', 'localization', 'string', true, false, 'Date format', 'PHP date format for display.'],
        'localization.time_format' => ['H:i', 'localization', 'string', true, false, 'Time format', 'PHP time format for display.'],

        // Maintenance
        'maintenance.enabled' => [false, 'maintenance', 'boolean', true, false, 'Maintenance mode', 'When on, the public site shows the maintenance message.'],
        'maintenance.message' => ['', 'maintenance', 'text', true, false, 'Maintenance message', 'Message shown while maintenance mode is on.'],

        // Registration
        'registration.enabled' => [true, 'registration', 'boolean', true, false, 'Registration enabled', 'Allow new account registration.'],
        'registration.default_role' => ['customer', 'registration', 'string', false, false, 'Default role', 'Role slug assigned to new registrations.'],

        // Email (credentials encrypted, empty until configured)
        'email.from_name' => ['ASK ASTRO', 'email', 'string', false, false, 'From name', 'Sender name for outgoing mail.'],
        'email.from_address' => ['', 'email', 'string', false, false, 'From address', 'Sender email address for outgoing mail.'],
        'email.mailer' => ['log', 'email', 'string', false, false, 'Mailer', 'Mail transport (log until a provider is configured).'],
        'email.smtp_host' => ['', 'email', 'string', false, false, 'SMTP host', ''],
        'email.smtp_port' => [587, 'email', 'integer', false, false, 'SMTP port', ''],
        'email.smtp_username' => ['', 'email', 'string', false, false, 'SMTP username', ''],
        'email.smtp_password' => ['', 'email', 'string', false, true, 'SMTP password', 'Encrypted at rest; never exposed publicly.'],
        'email.smtp_encryption' => ['tls', 'email', 'string', false, false, 'SMTP encryption', 'tls, ssl or empty.'],

        // OTP (provider not configured yet; key encrypted + empty)
        'otp.enabled' => [false, 'otp', 'boolean', false, false, 'OTP enabled', 'Enable phone OTP flows once a provider is configured.'],
        'otp.provider' => ['', 'otp', 'string', false, false, 'OTP provider', 'SMS/OTP provider key. Empty = not configured.'],
        'otp.api_key' => ['', 'otp', 'string', false, true, 'OTP API key', 'Encrypted at rest; never exposed publicly.'],
        'otp.sender_id' => ['', 'otp', 'string', false, false, 'OTP sender ID', ''],
        'otp.expiry_minutes' => [5, 'otp', 'integer', false, false, 'OTP expiry (minutes)', ''],
        'otp.max_attempts' => [5, 'otp', 'integer', false, false, 'OTP max attempts', ''],

        // PWA
        'pwa.name' => ['ASK ASTRO', 'pwa', 'string', true, false, 'PWA name', 'Installable app name.'],
        'pwa.short_name' => ['ASK ASTRO', 'pwa', 'string', true, false, 'PWA short name', ''],
        'pwa.theme_color' => ['#11152C', 'pwa', 'string', true, false, 'PWA theme color', 'Deep midnight navy brand color.'],
        'pwa.background_color' => ['#F6F1E8', 'pwa', 'string', true, false, 'PWA background color', 'Warm ivory brand color.'],

        // Platform
        'commission.default_percent' => [20, 'platform', 'decimal', false, false, 'Default commission %', 'Default platform commission percent snapshotted into pricing snapshots.'],
        'astrologer.agreement_version' => ['1.0', 'platform', 'string', true, false, 'Astrologer agreement version', 'Version recorded when an astrologer accepts the platform agreement.'],
        'astrologer.agreement_text' => ['', 'platform', 'text', true, false, 'Astrologer agreement text', 'Optional override text; empty uses the localized agreement in lang files.'],
        'pricing.min_rate_paisa' => [100, 'platform', 'integer', false, false, 'Minimum astrologer rate (paisa/min)', 'Lower bound for astrologer-set per-minute rates.'],
        'pricing.max_rate_paisa' => [100000, 'platform', 'integer', false, false, 'Maximum astrologer rate (paisa/min)', 'Upper bound for astrologer-set per-minute rates.'],
        'pricing.default_chat_paisa' => [2000, 'platform', 'integer', false, false, 'Default chat rate (paisa/min)', 'Seed for the global chat pricing rule.'],
        'pricing.default_audio_paisa' => [3000, 'platform', 'integer', false, false, 'Default audio rate (paisa/min)', 'Seed for the global audio pricing rule.'],
        'pricing.default_video_paisa' => [4000, 'platform', 'integer', false, false, 'Default video rate (paisa/min)', 'Seed for the global video pricing rule.'],
    ];

    public function run(): void
    {
        $groups = [];
        foreach (self::GROUPS as $key => [$name, $description, $sort]) {
            $groups[$key] = SettingGroup::query()->updateOrCreate(
                ['key' => $key],
                ['name' => $name, 'description' => $description, 'sort_order' => $sort],
            );
        }

        $sortByGroup = [];
        foreach (self::SETTINGS as $key => [$value, $group, $type, $isPublic, $isEncrypted, $label, $description]) {
            $sortByGroup[$group] = ($sortByGroup[$group] ?? 0) + 10;

            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value, $isEncrypted),
                    'type' => $type,
                    'group' => $group,
                    'setting_group_id' => $groups[$group]->id,
                    'is_public' => $isPublic,
                    'is_encrypted' => $isEncrypted,
                    'label' => $label,
                    'description' => $description,
                    'sort_order' => $sortByGroup[$group],
                ],
            );

            // Refresh metadata only; never overwrite an admin-edited value.
            // If a row predates encryption for an encrypted key, re-encode
            // its current plaintext value encrypted instead of corrupting it.
            if ($isEncrypted && ! $setting->is_encrypted) {
                $setting->value = Setting::encodeValue($setting->decodedValue(), encrypted: true);
            }

            $setting->fill([
                'type' => $type,
                'group' => $group,
                'setting_group_id' => $groups[$group]->id,
                'is_public' => $isPublic,
                'is_encrypted' => $isEncrypted,
                'label' => $label,
                'description' => $description,
                'sort_order' => $sortByGroup[$group],
            ])->save();
        }

        app(SettingsService::class)->forgetCache();
    }
}
