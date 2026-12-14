<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Exceptions\OtpUnavailableException;
use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\DeviceTrackingService;
use App\Modules\Identity\Services\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Web OTP login. 503 with a localized message until a real provider is
 * configured and the otp_login flag is on (no fake OTP).
 */
class OtpController extends Controller
{
    public function create(OtpService $otp): Response
    {
        abort_unless($otp->isAvailable(), 503, __('auth.otp.unavailable'));

        return Inertia::render('Auth/OtpLogin');
    }

    public function request(Request $request, OtpService $otp): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'purpose' => ['sometimes', Rule::in(OtpChallenge::PURPOSES)],
        ]);

        try {
            $otp->request(
                $data['phone'],
                $data['purpose'] ?? 'login',
                user: $request->user(),
                ipAddress: $request->ip(),
                locale: app()->getLocale(),
            );
        } catch (OtpUnavailableException) {
            throw new HttpException(503, __('auth.otp.unavailable'));
        }

        return back()->with('success', __('auth.otp.sent'));
    }

    public function verify(
        Request $request,
        OtpService $otp,
        AuthService $auth,
        DeviceTrackingService $devices,
    ): RedirectResponse {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'code' => ['required', 'string', 'size:6'],
            'purpose' => ['sometimes', Rule::in(OtpChallenge::PURPOSES)],
        ]);
        $purpose = $data['purpose'] ?? 'login';

        try {
            $otp->verify($data['phone'], $data['code'], $purpose);
        } catch (OtpUnavailableException) {
            throw new HttpException(503, __('auth.otp.unavailable'));
        }

        if ($purpose === 'phone_verification' && $request->user() !== null) {
            $request->user()->forceFill([
                'phone' => $data['phone'],
                'phone_verified_at' => now(),
            ])->save();

            return back()->with('success', __('auth.otp.verified'));
        }

        $user = User::query()->where('phone', $data['phone'])->first();
        if ($user === null) {
            throw ValidationException::withMessages(['phone' => [__('auth.otp.no_account')]]);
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
