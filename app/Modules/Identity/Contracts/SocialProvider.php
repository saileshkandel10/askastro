<?php

namespace App\Modules\Identity\Contracts;

use Illuminate\Http\Request;

/**
 * Integration point for a real OAuth provider adapter (Google, Facebook).
 * An adapter is only wired when its class is named in
 * config('askastro.social.providers.{provider}.adapter') AND credentials
 * are configured (env GOOGLE_CLIENT_ID/SECRET etc. or encrypted settings
 * social.{provider}_client_id / _client_secret) AND the social_login
 * feature flag is on. Until then routes return 503 and no buttons render.
 * (Laravel Socialite can back an adapter later; it is not installed yet.)
 */
interface SocialProvider
{
    public function redirectUrl(): string;

    /**
     * Exchange the callback request for the provider profile.
     *
     * @return array{provider_user_id: string, email: ?string, name: ?string, avatar: ?string, email_verified: bool, access_token: ?string, refresh_token: ?string, token_expires_at: mixed}
     */
    public function userFromCallback(Request $request): array;
}
