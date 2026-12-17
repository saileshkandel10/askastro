<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserDeviceResource;
use App\Http\Resources\UserResource;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Services\AuthService;
use App\Modules\Identity\Services\DeviceTrackingService;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly DeviceTrackingService $devices,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        if (! $this->auth->registrationEnabled()) {
            return $this->error('registration_disabled', __('auth.registration_disabled'), 403);
        }

        $user = $this->auth->register($request->validated(), $request);
        [$token, $tokenId] = $this->auth->issueTokenWithId(
            $user, $request->input('device_name', 'api'),
        );
        $this->auth->recordLogin($user);
        $this->devices->record($user, $request, sanctumTokenId: $tokenId,
            deviceName: $request->input('device_name'));

        return $this->success([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], status: 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->attemptCredentials(
            $request->validated('email'),
            $request->validated('password'),
        );

        // Phase 11 MFA: no token until a valid TOTP/recovery code is
        // presented alongside the password.
        $twoFactor = app(TwoFactorService::class);
        if ($twoFactor->isEnabled($user)) {
            $code = (string) ($request->validated('two_factor_code') ?? '');
            if ($code === '' || ! $twoFactor->verifyChallenge($user, $code)) {
                return $this->error('two_factor_required', __('app.phase11.mfa.challenge_required'), 401);
            }
        }

        [$token, $tokenId] = $this->auth->issueTokenWithId(
            $user, $request->validated('device_name') ?? 'api',
        );
        $this->auth->recordLogin($user);
        $this->devices->record($user, $request, sanctumTokenId: $tokenId,
            deviceName: $request->validated('device_name'));

        return $this->success([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->success(['user' => new UserResource($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token !== null && isset($token->id)) {
            $request->user()->devices()->where('sanctum_token_id', $token->id)
                ->update(['revoked_at' => now()]);
        }
        $this->auth->revokeCurrentToken($request->user());

        return $this->success(message: __('auth.logged_out'));
    }

    public function devices(Request $request): JsonResponse
    {
        $currentTokenId = $request->user()->currentAccessToken()?->id;
        $devices = $this->devices->listFor($request->user())
            ->each(function (UserDevice $d) use ($currentTokenId): void {
                $d->is_current = $currentTokenId !== null
                    && (int) $d->sanctum_token_id === (int) $currentTokenId;
            });

        return $this->success([
            'devices' => UserDeviceResource::collection($devices)->resolve($request),
            'tokens' => $request->user()->tokens()->orderByDesc('id')->get()
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'last_used_at' => $t->last_used_at?->toIso8601String(),
                    'created_at' => $t->created_at?->toIso8601String(),
                    'is_current' => (int) $t->id === (int) $currentTokenId,
                ])->all(),
        ]);
    }

    public function destroyDevice(Request $request, UserDevice $device): JsonResponse
    {
        $this->authorize('delete', $device);
        $this->devices->revoke($device);

        return $this->success(message: __('auth.devices.revoked'));
    }

    public function destroyToken(Request $request, int $token): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($token)->delete();
        if ($deleted === 0) {
            return $this->error('not_found', __('auth.unauthorized'), 404);
        }
        $request->user()->devices()->where('sanctum_token_id', $token)
            ->update(['revoked_at' => now()]);

        return $this->success(message: __('auth.devices.token_revoked'));
    }

    public function logoutOtherDevices(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => [__('auth.password')]]);
        }

        $revoked = $this->devices->revokeOthers(
            $request->user(),
            currentTokenId: $request->user()->currentAccessToken()?->id,
        );

        return $this->success(
            ['revoked_devices' => $revoked],
            message: __('auth.devices.logout_others_done'),
        );
    }
}
