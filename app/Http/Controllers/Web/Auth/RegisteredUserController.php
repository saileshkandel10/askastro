<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\DeviceTrackingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(Request $request, AuthService $auth): Response
    {
        $ref = $request->query('ref');
        if (is_string($ref) && $ref !== '') {
            Cookie::queue('referral_code', strtoupper($ref), 60 * 24 * 30);
        }
        return Inertia::render('Auth/Register', [
            'registrationEnabled' => $auth->registrationEnabled(),
            'referralCode' => is_string($ref) ? strtoupper($ref) : $request->cookie('referral_code'),
        ]);
    }

    public function store(
        RegisterRequest $request,
        AuthService $auth,
        DeviceTrackingService $devices,
    ): RedirectResponse {
        if (! $auth->registrationEnabled()) {
            return redirect()->route('register')
                ->with('error', __('auth.registration_disabled'));
        }

        $data = $request->validated();
        $data['locale'] ??= app()->getLocale();

        $user = $auth->register($data, $request);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('locale', $user->locale);
        $auth->recordLogin($user);
        $device = $devices->record($user, $request, sessionId: $request->session()->getId());
        $request->session()->put('device_id', $device->id);

        if (feature_enabled('email_verification_required', $user) && ! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('success', __('auth.registered'));
        }

        return redirect()->intended(route($auth->homeRouteFor($user)))
            ->with('success', __('auth.registered'));
    }
}
