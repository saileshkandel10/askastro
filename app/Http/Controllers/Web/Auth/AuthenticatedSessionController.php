<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\DeviceTrackingService;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\SocialLoginService;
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

        $request->session()->regenerate();
        $request->session()->put('locale', $user->locale);
        $auth->recordLogin($user);
        $device = $devices->record($user, $request, sessionId: $request->session()->getId());
        $request->session()->put('device_id', $device->id);

        if (feature_enabled('email_verification_required', $user) && ! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        return redirect()->intended(route($auth->homeRouteFor($user)));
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
