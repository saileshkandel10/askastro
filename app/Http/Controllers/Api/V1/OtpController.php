<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Modules\Identity\Exceptions\OtpUnavailableException;
use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\DeviceTrackingService;
use App\Modules\Identity\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * OTP endpoints. 503 feature_unavailable until a real provider is
 * configured and the otp_login flag is on. The code is never returned.
 */
class OtpController extends ApiController
{
    public function request(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'purpose' => ['sometimes', Rule::in(OtpChallenge::PURPOSES)],
        ]);

        try {
            $challenge = $otp->request(
                $data['phone'],
                $data['purpose'] ?? 'login',
                user: $request->user('sanctum'),
                ipAddress: $request->ip(),
                locale: app()->getLocale(),
            );
        } catch (OtpUnavailableException) {
            return $this->error('feature_unavailable', __('auth.otp.unavailable'), 503);
        }

        return $this->success([
            'expires_at' => $challenge->expires_at->toIso8601String(),
        ], message: __('auth.otp.sent'));
    }

    public function verify(
        Request $request,
        OtpService $otp,
        AuthService $auth,
        DeviceTrackingService $devices,
    ): JsonResponse {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'code' => ['required', 'string', 'size:6'],
            'purpose' => ['sometimes', Rule::in(OtpChallenge::PURPOSES)],
            'device_name' => ['sometimes', 'string', 'max:255'],
        ]);
        $purpose = $data['purpose'] ?? 'login';

        try {
            $otp->verify($data['phone'], $data['code'], $purpose);
        } catch (OtpUnavailableException) {
            return $this->error('feature_unavailable', __('auth.otp.unavailable'), 503);
        }

        $user = User::query()->where('phone', $data['phone'])->first();

        if ($purpose === 'phone_verification') {
            if ($user !== null) {
                $user->forceFill(['phone_verified_at' => now()])->save();
            }

            return $this->success(message: __('auth.otp.verified'));
        }

        if ($user === null) {
            throw ValidationException::withMessages(['phone' => [__('auth.otp.no_account')]]);
        }

        $auth->assertActive($user);
        [$token, $tokenId] = $auth->issueTokenWithId($user, $data['device_name'] ?? 'api');
        $auth->recordLogin($user);
        $devices->record($user, $request, sanctumTokenId: $tokenId,
            deviceName: $data['device_name'] ?? null);

        return $this->success([
            'user' => new UserResource($user->load('roles')),
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }
}
