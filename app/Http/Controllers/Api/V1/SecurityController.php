<?php

namespace App\Http\Controllers\Api\V1;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Phase 11 API parity for TOTP MFA management (see web SecurityController). */
class SecurityController extends ApiController
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->success([
            'mfa_enabled' => $this->twoFactor->isEnabled($user),
            'mfa_pending' => ! $this->twoFactor->isEnabled($user) && ! empty($user->two_factor_secret),
            'mfa_required' => $this->twoFactor->enforcementRequired($user),
            'confirmed_at' => $user->two_factor_confirmed_at?->toIso8601String(),
        ]);
    }

    public function enroll(Request $request): JsonResponse
    {
        $this->assertPassword($request);
        $enrollment = $this->twoFactor->beginEnrollment($request->user());
        $this->audit->log('mfa.enrollment_started', $request->user());

        return $this->success($enrollment);
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:16']]);
        $codes = $this->twoFactor->confirmEnrollment($request->user(), $data['code']);
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => [__('app.phase11.mfa.invalid_code')]]);
        }
        $this->audit->log('mfa.enabled', $request->user());

        return $this->success(['mfa_enabled' => true, 'recovery_codes' => $codes]);
    }

    public function disable(Request $request): JsonResponse
    {
        $this->assertPassword($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        if (! $this->twoFactor->verifyChallenge($request->user(), $data['code'])) {
            throw ValidationException::withMessages(['code' => [__('app.phase11.mfa.invalid_code')]]);
        }
        $this->twoFactor->disable($request->user());
        $this->audit->log('mfa.disabled', $request->user());

        return $this->success(['mfa_enabled' => false]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $this->assertPassword($request);
        abort_unless($this->twoFactor->isEnabled($request->user()), 422);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());
        $this->audit->log('mfa.recovery_codes_regenerated', $request->user());

        return $this->success(['recovery_codes' => $codes]);
    }

    private function assertPassword(Request $request): void
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => [__('auth.failed')]]);
        }
    }
}
