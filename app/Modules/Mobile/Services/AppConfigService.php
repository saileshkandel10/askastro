<?php
namespace App\Modules\Mobile\Services;
use App\Models\User;
use App\Modules\Platform\Services\FeatureFlagService;
use App\Modules\Settings\Services\SettingsService;

/** Public mobile bootstrap config: version gate, maintenance, flags. */
class AppConfigService {
    public function __construct(
        private readonly SettingsService $settings,
        private readonly FeatureFlagService $flags,
    ) {}
    public function config(?string $platform, ?string $appVersion, ?User $user): array {
        $platform = in_array($platform, ['android', 'ios'], true) ? $platform : null;
        $min = $platform ? (string) $this->settings->get("mobile.min_supported_version_{$platform}", '1.0.0') : null;
        $latest = $platform ? (string) $this->settings->get("mobile.latest_version_{$platform}", '1.0.0') : null;
        $storeUrl = $platform ? (string) $this->settings->get(
            $platform === 'android' ? 'mobile.android_store_url' : 'mobile.ios_store_url', '') : '';
        $force = $platform !== null && $appVersion !== null && $appVersion !== ''
            && version_compare($this->normalize($appVersion), $this->normalize($min), '<');
        $updateAvailable = $platform !== null && $appVersion !== null && $appVersion !== ''
            && version_compare($this->normalize($appVersion), $this->normalize($latest), '<');

        $flags = [];
        foreach (array_keys($this->flags->all()) as $key) {
            $flags[$key] = $this->flags->enabled($key, $user);
        }

        return [
            'api_version' => 'v1',
            'server_time' => now()->toIso8601String(),
            'timezone' => (string) $this->settings->get('platform.timezone', 'Asia/Kathmandu'),
            'default_locale' => (string) $this->settings->get('platform.default_locale', 'en'),
            'supported_locales' => ['en', 'ne', 'hi'],
            'default_currency' => (string) $this->settings->get('platform.default_currency', 'NPR'),
            'registration_enabled' => (bool) $this->settings->get('registration.enabled', true),
            'maintenance' => [
                'enabled' => (bool) $this->settings->get('maintenance.enabled', false),
                'message' => (string) $this->settings->get('maintenance.message', ''),
            ],
            'version' => [
                'platform' => $platform,
                'min_supported_version' => $min,
                'latest_version' => $latest,
                'force_update' => $force,
                'update_available' => $updateAvailable,
                'store_url' => $storeUrl !== '' ? $storeUrl : null,
                'message' => (string) $this->settings->get('mobile.force_update_message', ''),
            ],
            'feature_flags' => $flags,
            'support' => [
                'email' => (string) $this->settings->get('contact.email', ''),
                'phone' => (string) $this->settings->get('contact.phone', ''),
            ],
            'legal' => [
                'terms_url' => url('/pages/terms'),
                'privacy_url' => url('/pages/privacy'),
                'refund_url' => url('/pages/refund'),
            ],
        ];
    }
    private function normalize(?string $v): string {
        $v = preg_replace('/[^0-9.]/', '', (string) $v) ?: '0.0.0';
        $parts = array_slice(array_pad(explode('.', $v), 3, '0'), 0, 3);
        return implode('.', array_map(fn ($p) => (string) (int) $p, $parts));
    }
}
