<?php

namespace App\Http\Controllers\Web\Profile;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Phase 11 account security: TOTP MFA enroll/confirm/disable/recovery.
 * Enrollment and disabling require the current password; the secret and
 * recovery codes are flashed once to the owner and never stored plain.
 */
class SecurityController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Security', [
            'mfa_enabled' => $this->twoFactor->isEnabled($user),
            'mfa_pending' => ! $this->twoFactor->isEnabled($user) && ! empty($user->two_factor_secret),
            'mfa_required' => $this->twoFactor->enforcementRequired($user),
            'confirmed_at' => $user->two_factor_confirmed_at?->toIso8601String(),
            // One-time flashes from enroll/confirm/regenerate.
            'enrollment' => $request->session()->get('mfa_enrollment'),
            'recovery_codes' => $request->session()->get('mfa_recovery_codes'),
        ]);
    }

    public function enroll(Request $request): RedirectResponse
    {
        $this->assertPassword($request);
        $enrollment = $this->twoFactor->beginEnrollment($request->user());
        $this->audit->log('mfa.enrollment_started', $request->user());

        return redirect()->route('profile.security')
            ->with('mfa_enrollment', $enrollment);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:16']]);
        $codes = $this->twoFactor->confirmEnrollment($request->user(), $data['code']);
        if ($codes === null) {
            throw ValidationException::withMessages([
                'code' => [__('app.phase11.mfa.invalid_code')],
            ]);
        }
        $this->audit->log('mfa.enabled', $request->user());

        return redirect()->route('profile.security')
            ->with('success', __('app.phase11.mfa.enabled'))
            ->with('mfa_recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $this->assertPassword($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        if (! $this->twoFactor->verifyChallenge($request->user(), $data['code'])) {
            throw ValidationException::withMessages([
                'code' => [__('app.phase11.mfa.invalid_code')],
            ]);
        }
        $this->twoFactor->disable($request->user());
        $this->audit->log('mfa.disabled', $request->user());

        return redirect()->route('profile.security')
            ->with('success', __('app.phase11.mfa.disabled'));
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        $this->assertPassword($request);
        abort_unless($this->twoFactor->isEnabled($request->user()), 422);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());
        $this->audit->log('mfa.recovery_codes_regenerated', $request->user());

        return redirect()->route('profile.security')
            ->with('mfa_recovery_codes', $codes);
    }

    private function assertPassword(Request $request): void
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages([
                'password' => [__('auth.failed')],
            ]);
        }
    }
}
