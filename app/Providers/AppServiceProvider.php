<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Consultations\Rtc\AgoraProvider;
use App\Modules\Consultations\Rtc\RtcProvider;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Policies\PermissionPolicy;
use App\Modules\Identity\Policies\RolePolicy;
use App\Modules\Identity\Policies\SettingPolicy;
use App\Modules\Identity\Policies\UserAddressPolicy;
use App\Modules\Identity\Policies\UserDevicePolicy;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Settings\Models\Setting;
use App\Modules\Platform\Services\PublicDataCache;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // RTC provider adapter point (Agora now; ZegoCloud documented in
        // app/Modules/Consultations/Rtc/README.md — swap this binding).
        $this->app->bind(RtcProvider::class, AgoraProvider::class);
        // Phase 11: one pricing engine per request so its rules memo
        // is shared across a listing page but never across requests.
        $this->app->scoped(\App\Modules\Astrologers\Services\PricingEngine::class);
    }

    public function boot(): void
    {
        Gate::policy(Setting::class, SettingPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(UserAddress::class, UserAddressPolicy::class);
        Gate::policy(UserDevice::class, UserDevicePolicy::class);

        // Super Admin bypasses every ability. Any dotted ability that
        // matches a permission slug (e.g. $user->can('settings.update'))
        // is granted when the user's roles hold that permission; otherwise
        // resolution falls through to policies/gates as usual.
        Gate::before(function (User $user, string $ability) {
            if ($user->isSuperAdmin()) {
                return true;
            }

            if (str_contains($ability, '.') && $user->hasPermission($ability)) {
                return true;
            }

            return null;
        });

        Gate::define('manage-settings', fn (User $user) => $user->hasPermission('settings.update'));

        RateLimiter::for('auth', function (Request $request) {
            $key = strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('password-reset', function (Request $request) {
            $key = strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('verification', function (Request $request) {
            return Limit::perMinute(6)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('otp', function (Request $request) {
            $key = (string) $request->input('phone').'|'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        // Phase 11: MFA challenge/enrollment attempts.
        RateLimiter::for('two-factor', function (Request $request) {
            $key = ($request->user()?->id ?: $request->session()->get('mfa_pending_user_id') ?: 'guest').'|'.$request->ip().'|'.($request->route()?->getName() ?? $request->path());

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
        // Phase 8: verified gateway payments settle AstroShop orders.
        Event::listen(
            \App\Modules\Finance\Events\PaymentCompleted::class,
            \App\Modules\Shop\Listeners\SettleShopGatewayPayment::class,
        );
        // Phase 10: referral reward on verified recharge.
        Event::listen(
            \App\Modules\Finance\Events\PaymentCompleted::class,
            \App\Modules\Marketing\Listeners\QualifyReferralOnPayment::class,
        );

        \App\Modules\Astrologers\Models\PricingRule::saved(fn () => app(\App\Modules\Astrologers\Services\PricingEngine::class)->clearRulesMemo());
        \App\Modules\Astrologers\Models\PricingRule::deleted(fn () => app(\App\Modules\Astrologers\Services\PricingEngine::class)->clearRulesMemo());

        // Phase 11: public reference-data cache invalidation.
        foreach (array_keys(PublicDataCache::INVALIDATION_MAP) as $model) {
            $model::saved(fn () => PublicDataCache::forgetFor($model));
            $model::deleted(fn () => PublicDataCache::forgetFor($model));
        }

        $this->applySettingsDrivenMailConfig();
    }

    /**
     * Settings-driven mail configuration, applied at boot where safe:
     * - From name/address apply only when email.from_address is set.
     * - SMTP transport applies only when email.mailer = smtp AND a host is
     *   configured; the encrypted email.smtp_password is decrypted here
     *   server-side only. Otherwise the .env mailer (log locally, array in
     *   tests) is untouched, so local/testing defaults never break.
     * Admin edits take effect from the next request (boot re-reads the
     * cached settings). Failures (DB not migrated) are ignored.
     */
    private function applySettingsDrivenMailConfig(): void
    {
        try {
            $settings = app(SettingsService::class);

            $fromAddress = trim((string) $settings->get('email.from_address', ''));
            if ($fromAddress !== '' && filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
                config([
                    'mail.from.address' => $fromAddress,
                    'mail.from.name' => (string) $settings->get('email.from_name', config('app.name')),
                ]);
            }

            $host = trim((string) $settings->get('email.smtp_host', ''));
            if ($settings->get('email.mailer', 'log') === 'smtp' && $host !== '') {
                $encryption = trim((string) $settings->get('email.smtp_encryption', 'tls'));
                config([
                    'mail.default' => 'smtp',
                    'mail.mailers.smtp.host' => $host,
                    'mail.mailers.smtp.port' => (int) $settings->get('email.smtp_port', 587),
                    'mail.mailers.smtp.username' => (string) $settings->get('email.smtp_username', ''),
                    'mail.mailers.smtp.password' => (string) $settings->get('email.smtp_password', ''),
                    'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : null,
                ]);
            }

            $timezone = (string) $settings->get('platform.timezone', '');
            if ($timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
                config(['app.timezone' => $timezone]);
                date_default_timezone_set($timezone);
            }
        } catch (\Throwable) {
            // Settings table unavailable (fresh install): keep .env config.
        }
    }
}
