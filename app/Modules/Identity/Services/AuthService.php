<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\UserConsent;
use App\Modules\Notifications\Notifications\WelcomeNotification;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly SettingsService $settings,
        private readonly DeviceTrackingService $devices,
    ) {}

    /**
     * Finish a web login after credentials (and MFA challenge, when
     * enabled) have passed: fresh session id, locale, login record,
     * device row. Returns the route name to land on.
     */
    public function completeWebLogin(Request $request, User $user): string
    {
        $request->session()->regenerate();
        $request->session()->put('locale', $user->locale);
        $this->recordLogin($user);
        $device = $this->devices->record($user, $request, sessionId: $request->session()->getId());
        $request->session()->put('device_id', $device->id);

        if (function_exists('feature_enabled') && feature_enabled('email_verification_required', $user) && ! $user->hasVerifiedEmail()) {
            return 'verification.notice';
        }

        return $this->homeRouteFor($user);
    }

    public function registrationEnabled(): bool
    {
        return (bool) $this->settings->get('registration.enabled', true);
    }

    /**
     * Register a user and assign the default customer role atomically.
     * Records terms/privacy consent when accepted, then sends the welcome
     * notification (mail + database, template-driven) and the email
     * verification mail. Callers must check registrationEnabled() first.
     *
     * @param  array{name: string, email: string, password: string, locale?: string, phone?: ?string, terms?: mixed}  $data
     */
    public function register(array $data, ?Request $request = null): User
    {
        $user = DB::transaction(function () use ($data, $request): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'locale' => $data['locale'] ?? config('askastro.default_locale', 'en'),
                'phone' => $data['phone'] ?? null,
            ]);

            // Final-audit fix: public registration must never receive a
            // privileged/operator role from a settings value (an admin
            // setting default_role=super_admin would make every signup a
            // super admin). Operator roles are granted on approval only.
            $this->roles->assign($user, 'customer');

            if (! empty($data['terms'])) {
                foreach (['terms', 'privacy'] as $type) {
                    UserConsent::create([
                        'user_id' => $user->id,
                        'consent_type' => $type,
                        'version' => (string) config('askastro.consent_version', '1.0'),
                        'granted' => true,
                        'ip_address' => $request?->ip(),
                        'user_agent' => $request?->userAgent(),
                        'granted_at' => now(),
                    ]);
                }
            }

            return $user->load('roles');
        });

        // Phase 10 referral attribution (code entry or cookie).
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('referrals')) {
                $code = $data['referral_code'] ?? $request?->cookie('referral_code') ?? $request?->input('referral_code');
                if ($code) app(\App\Modules\Marketing\Services\ReferralService::class)->attribute($user, (string) $code, $request);
            }
        } catch (\Throwable) {
            // Referral attribution must never block registration.
        }

        $user->notify(new WelcomeNotification);
        $user->sendEmailVerificationNotification();

        return $user;
    }

    /**
     * Verify credentials without starting a web session (API token flow).
     * Suspended/deactivated accounts are rejected with a localized error.
     *
     * @throws ValidationException
     */
    public function attemptCredentials(string $email, string $password): User
    {
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $this->assertActive($user);

        return $user->load('roles');
    }

    /** @throws ValidationException when the account may not sign in */
    public function assertActive(User $user): void
    {
        if ($user->status === UserStatus::Suspended) {
            throw ValidationException::withMessages(['email' => [__('auth.account_suspended')]]);
        }
        if ($user->status === UserStatus::Deactivated) {
            throw ValidationException::withMessages(['email' => [__('auth.account_deactivated')]]);
        }
    }

    public function recordLogin(User $user): void
    {
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    /** Post-login landing route by role/permission. */
    public function homeRouteFor(User $user): string
    {
        if ($user->hasPermission('dashboard.admin.view')) {
            return 'admin.dashboard';
        }
        if ($user->hasRole('astrologer')) {
            return 'astrologer.dashboard';
        }

        return 'dashboard';
    }

    public function issueToken(User $user, string $deviceName = 'api'): string
    {
        return $user->createToken($deviceName)->plainTextToken;
    }

    /**
     * Issue a Sanctum token and return [plainTextToken, tokenId] so the
     * caller can record the device against the token.
     *
     * @return array{0: string, 1: int}
     */
    public function issueTokenWithId(User $user, string $deviceName = 'api'): array
    {
        $token = $user->createToken($deviceName);

        return [$token->plainTextToken, (int) $token->accessToken->id];
    }

    public function revokeCurrentToken(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }
    }
}
