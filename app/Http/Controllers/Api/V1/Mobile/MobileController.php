<?php
namespace App\Http\Controllers\Api\V1\Mobile;
use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Mobile\Services\AppConfigService;
use App\Modules\Mobile\Services\MobileDeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Phase 12 mobile bootstrap + native device registration + token
 * lifecycle + in-app account deletion (store requirement).
 */
class MobileController extends ApiController {
    public function __construct(
        private readonly AppConfigService $config,
        private readonly MobileDeviceService $devices,
    ) {}

    /** Public. Optional bearer token personalizes feature-flag rollout. */
    public function appConfig(Request $request): JsonResponse {
        $data = $request->validate([
            'platform' => ['nullable', Rule::in(['android', 'ios'])],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);
        return $this->success($this->config->config(
            $data['platform'] ?? null, $data['app_version'] ?? null,
            $request->user('sanctum'),
        ));
    }

    public function listDevices(Request $request): JsonResponse {
        return $this->success(['devices' => $this->devices->listFor($request->user())
            ->map(fn ($d) => $d->toApiArray())->all()]);
    }

    public function registerDevice(Request $request): JsonResponse {
        $data = $this->validateDevice($request, creating: true);
        $device = $this->devices->register($request->user(), $data);
        return $this->success(['device' => $device->toApiArray()],
            message: __('app.phase12.device_registered'), status: 201);
    }

    public function updateDevice(Request $request, string $deviceId): JsonResponse {
        $data = $this->validateDevice($request, creating: false);
        $device = $this->devices->update($request->user(), $deviceId, $data);
        if ($device === null) return $this->error('not_found', __('app.phase12.device_not_found'), 404);
        return $this->success(['device' => $device->toApiArray()]);
    }

    public function unregisterDevice(Request $request, string $deviceId): JsonResponse {
        if (! $this->devices->unregister($request->user(), $deviceId)) {
            return $this->error('not_found', __('app.phase12.device_not_found'), 404);
        }
        return $this->success(message: __('app.phase12.device_unregistered'));
    }

    private function validateDevice(Request $request, bool $creating): array {
        $req = $creating ? 'required' : 'sometimes';
        return $request->validate([
            'device_id' => [$req, 'string', 'min:8', 'max:128'],
            'platform' => [$req, Rule::in(['android', 'ios'])],
            'push_token' => ['nullable', 'string', 'max:512'],
            'push_provider' => ['nullable', Rule::in(['fcm', 'apns'])],
            'app_version' => ['nullable', 'string', 'max:32'],
            'build_number' => ['nullable', 'string', 'max:32'],
            'os_version' => ['nullable', 'string', 'max:64'],
            'device_model' => ['nullable', 'string', 'max:128'],
            'locale' => ['nullable', Rule::in(['en', 'ne', 'hi'])],
            'timezone' => ['nullable', 'string', 'max:64'],
            'notifications_enabled' => ['nullable', 'boolean'],
        ]);
    }

    /** Rotate the current Sanctum token; the old token stops working. */
    public function refreshToken(Request $request): JsonResponse {
        $user = $request->user();
        $current = $user->currentAccessToken();
        if ($current === null || ! isset($current->id)) {
            return $this->error('token_not_refreshable', __('app.phase12.token_not_refreshable'), 422);
        }
        $new = DB::transaction(function () use ($user, $current) {
            $token = $user->createToken($current->name ?? 'api', $current->abilities ?? ['*']);
            $user->devices()->where('sanctum_token_id', $current->id)
                ->update(['sanctum_token_id' => $token->accessToken->id, 'last_seen_at' => now()]);
            $current->delete();
            return $token;
        });
        return $this->success([
            'token' => $new->plainTextToken, 'token_type' => 'Bearer',
            'expires_at' => $new->accessToken->expires_at?->toIso8601String()
                ?? now()->addMinutes((int) config('sanctum.expiration', 43200))->toIso8601String(),
        ]);
    }

    /** Password-confirmed: revoke every token + native device. */
    public function logoutAll(Request $request): JsonResponse {
        $data = $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();
        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => [__('auth.password')]]);
        }
        $tokens = $user->tokens()->count();
        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->devices->revokeAllFor($user);
        });
        return $this->success(['revoked_tokens' => $tokens],
            message: __('app.phase12.logged_out_all'));
    }

    /**
     * In-app account deletion (Play/App Store). PII is anonymized and
     * access revoked immediately; financial/consultation records are
     * retained against the anonymized row for legal/accounting duties
     * (disclosed in the privacy policy — legal review still pending).
     * Privileged accounts cannot self-delete.
     */
    public function deleteAccount(Request $request): JsonResponse {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'confirm' => ['required', Rule::in(['DELETE'])],
        ]);
        $user = $request->user();
        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => [__('auth.password')]]);
        }
        if ($user->isAdmin() || $user->hasPermission('dashboard.admin.view')) {
            return $this->error('privileged_account', __('app.phase12.delete_privileged'), 403);
        }
        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->devices->revokeAllFor($user);
            $user->addresses()->delete();
            $user->birthProfiles()->delete();
            $user->profile()->delete();
            $user->socialAccounts()->delete();
            $user->forceFill([
                'name' => 'Deleted User',
                'email' => 'deleted-'.Str::uuid().'@deleted.invalid',
                'phone' => null, 'avatar_path' => null,
                'password' => Str::random(64),
                'status' => UserStatus::Deactivated,
                'email_verified_at' => null, 'phone_verified_at' => null,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();
        });
        return $this->success(message: __('app.phase12.account_deleted'));
    }
}
