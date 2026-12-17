<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\DeviceTrackingService;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\SocialLoginService;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(SocialLoginService $social): Response
    {
        return Inertia::render('Auth/Login', [
            'socialProviders' => $social->configuredProviders(),
            'otpAvailable' => app(OtpService::class)->isAvailable(),
        ]);
    }

    public function store(
        LoginRequest $request,
        AuthService $auth,
        DeviceTrackingService $devices,
    ): RedirectResponse {
        $credentials = $request->only('email', 'password');

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $user = $request->user();

        try {
            $auth->assertActive($user);
        } catch (ValidationException $e) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw $e;
        }

        // Phase 11 MFA: password alone is not a login when TOTP is on.
        // Park the pending user in the session and challenge; the guard
        // is logged out so no authenticated session exists yet.
        if (app(TwoFactorService::class)->isEnabled($user)) {
            $remember = $request->boolean('remember');
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $request->session()->put('mfa_pending_user_id', $user->id);
            $request->session()->put('mfa_remember', $remember);

            return redirect()->route('two-factor.challenge');
        }

        return redirect()->intended(route($auth->completeWebLogin($request, $user)));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $deviceId = $request->session()->get('device_id');
        if ($deviceId && $request->user()) {
            $request->user()->devices()->whereKey($deviceId)
                ->update(['revoked_at' => now()]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', __('auth.logged_out'));
    }
}
