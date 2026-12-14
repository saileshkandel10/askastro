<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Contracts\SocialProvider;
use App\Modules\Identity\Exceptions\SocialUnavailableException;
use Illuminate\Http\Request;

/** Stub adapter used when a provider is not configured: never fakes a flow. */
class UnavailableSocialProvider implements SocialProvider
{
    public function redirectUrl(): string
    {
        throw new SocialUnavailableException(__('auth.social.unavailable'));
    }

    public function userFromCallback(Request $request): array
    {
        throw new SocialUnavailableException(__('auth.social.unavailable'));
    }
}
