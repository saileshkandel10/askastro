<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Contracts\SocialProvider;
use App\Modules\Identity\Exceptions\SocialUnavailableException;
use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Social login architecture. A provider counts as configured only when:
 * social_login flag on + adapter class in config + client id/secret present
 * (config/services env, or encrypted settings social.{provider}_client_id /
 * _client_secret). Otherwise: no buttons, routes 503. Linking: existing
 * social account wins; else a matching email links to that user; else a new
 * customer account is created (random password, verified only if the
 * provider asserts a verified email).
 */
class SocialLoginService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly RoleService $roles,
    ) {}

    /** @return list<string> configured provider keys, e.g. ['google'] */
    public function configuredProviders(): array
    {
        if (! feature_enabled('social_login')) {
            return [];
        }

        return array_values(array_filter(
            array_keys((array) config('askastro.social.providers', [])),
            fn (string $provider) => $this->isConfigured($provider),
        ));
    }

    public function isConfigured(string $provider): bool
    {
        $config = config("askastro.social.providers.{$provider}");
        if (! is_array($config) || ! feature_enabled('social_login')) {
            return false;
        }

        $adapter = $config['adapter'] ?? null;
        if (! is_string($adapter) || ! class_exists($adapter)
            || ! is_subclass_of($adapter, SocialProvider::class)
            || $adapter === UnavailableSocialProvider::class) {
            return false;
        }

        return $this->credentials($provider)['client_id'] !== ''
            && $this->credentials($provider)['client_secret'] !== '';
    }

    /** @return array{client_id: string, client_secret: string, redirect: ?string} */
    public function credentials(string $provider): array
    {
        return [
            'client_id' => (string) (config("services.{$provider}.client_id")
                ?: $this->settings->get("social.{$provider}_client_id", '')),
            'client_secret' => (string) (config("services.{$provider}.client_secret")
                ?: $this->settings->get("social.{$provider}_client_secret", '')),
            'redirect' => config("services.{$provider}.redirect"),
        ];
    }

    /** @throws SocialUnavailableException */
    public function provider(string $provider): SocialProvider
    {
        if (! $this->isConfigured($provider)) {
            throw new SocialUnavailableException(__('auth.social.unavailable'));
        }

        $adapter = config("askastro.social.providers.{$provider}.adapter");

        return app()->makeWith($adapter, [
            'provider' => $provider,
            'credentials' => $this->credentials($provider),
        ]);
    }

    /**
     * Link a provider profile to a user, creating the account if needed.
     *
     * @param  array{provider_user_id: string, email: ?string, name: ?string, avatar: ?string, email_verified?: bool, access_token?: ?string, refresh_token?: ?string, token_expires_at?: mixed}  $profile
     */
    public function linkOrCreateUser(string $provider, array $profile): User
    {
        return DB::transaction(function () use ($provider, $profile): User {
            $account = SocialAccount::query()
                ->where('provider', $provider)
                ->where('provider_user_id', $profile['provider_user_id'])
                ->first();

            $user = $account?->user;

            if ($user === null && ! empty($profile['email'])) {
                $user = User::query()->where('email', $profile['email'])->first();
            }

            if ($user === null) {
                if (empty($profile['email'])) {
                    throw new SocialUnavailableException(__('auth.social.failed'));
                }
                $user = User::create([
                    'name' => $profile['name'] ?: Str::before($profile['email'], '@'),
                    'email' => $profile['email'],
                    'password' => Hash::make(Str::random(48)),
                    'locale' => app()->getLocale(),
                    'avatar_path' => null,
                ]);
                if (! empty($profile['email_verified'])) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }
                $this->roles->assign($user, 'customer');
            }

            SocialAccount::query()->updateOrCreate(
                ['provider' => $provider, 'provider_user_id' => $profile['provider_user_id']],
                [
                    'user_id' => $user->id,
                    'email' => $profile['email'] ?? null,
                    'avatar' => $profile['avatar'] ?? null,
                    'access_token' => $profile['access_token'] ?? null,
                    'refresh_token' => $profile['refresh_token'] ?? null,
                    'token_expires_at' => $profile['token_expires_at'] ?? null,
                ],
            );

            return $user->load('roles');
        });
    }
}
