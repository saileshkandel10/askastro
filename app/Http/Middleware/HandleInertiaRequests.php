<?php

namespace App\Http\Middleware;

use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\SocialLoginService;
use App\Modules\Localization\Services\TranslationService;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Shared props (Stage 3 UI contract):
     * - auth.user: id/name/email/phone/locale/avatar_url/status/
     *   email_verified/roles/permissions (null for guests)
     * - translations: app+auth groups, DB overrides merged over lang files
     * - platform: flat public settings (backwards compatible)
     * - platformSettings: structured name/logo/favicon/contact/social/
     *   registration_enabled/maintenance/pwa (see SettingsService)
     * - socialProviders: configured provider keys ([] = no buttons)
     * - features: otp_login_available/social_login/email_verification_required
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();
        $translations = app(TranslationService::class);
        $settings = app(SettingsService::class);

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'locale' => $user->locale,
                    'avatar_url' => $user->avatarUrl(),
                    'status' => $user->status?->value,
                    'email_verified' => $user->hasVerifiedEmail(),
                    'roles' => $user->roleSlugs(),
                    'permissions' => $user->permissionSlugs(),
                ] : null,
            ],
            'locale' => $locale,
            'locales' => config('askastro.locale_names', []),
            'translations' => [
                'app' => $translations->allForGroup($locale, 'app'),
                'auth' => $translations->allForGroup($locale, 'auth'),
            ],
            'platform' => $settings->publicSettings(),
            'platformSettings' => $settings->structuredPublicSettings(),
            'socialProviders' => app(SocialLoginService::class)->configuredProviders(),
            'features' => [
                'otp_login_available' => app(OtpService::class)->isAvailable(),
                'social_login' => feature_enabled('social_login'),
                'email_verification_required' => feature_enabled('email_verification_required', $user),
            ],
            'announcement' => fn () => app(\App\Modules\Cms\Services\CmsService::class)->homepageContent()['announcement'],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
