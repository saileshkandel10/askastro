<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Exceptions\SocialUnavailableException;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\DeviceTrackingService;
use App\Modules\Identity\Services\SocialLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Social login routes. Inactive (503) until the provider adapter +
 * credentials are configured and the social_login flag is on.
 */
class SocialLoginController extends Controller
{
    public function redirect(string $provider, SocialLoginService $social): RedirectResponse
    {
        try {
            return redirect()->away($social->provider($provider)->redirectUrl());
        } catch (SocialUnavailableException) {
            throw new HttpException(503, __('auth.social.unavailable'));
        }
    }

    public function callback(
        Request $request,
        string $provider,
        SocialLoginService $social,
        AuthService $auth,
        DeviceTrackingService $devices,
    ): RedirectResponse {
        try {
            $profile = $social->provider($provider)->userFromCallback($request);
            $user = $social->linkOrCreateUser($provider, $profile);
        } catch (SocialUnavailableException) {
            throw new HttpException(503, __('auth.social.unavailable'));
        }

        $auth->assertActive($user);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('locale', $user->locale);
        $auth->recordLogin($user);
        $device = $devices->record($user, $request, sessionId: $request->session()->getId());
        $request->session()->put('device_id', $device->id);

        return redirect()->intended(route($auth->homeRouteFor($user)));
    }
}
