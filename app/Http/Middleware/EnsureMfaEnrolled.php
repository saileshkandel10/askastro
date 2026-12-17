<?php

namespace App\Http\Middleware;

use App\Modules\Identity\Services\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 11: when MFA enforcement is on (admin setting
 * security.mfa_enforce_privileged or MFA_ENFORCE_PRIVILEGED), privileged
 * users (super_admin/admin) without a confirmed authenticator cannot
 * enter the admin area — web redirects to enrollment, API gets 403.
 * Enrollment routes themselves are outside the admin group.
 */
class EnsureMfaEnrolled
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && $this->twoFactor->enforcementRequired($user)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'mfa_enrollment_required',
                        'message' => __('app.phase11.mfa.enrollment_required'),
                    ],
                ], 403);
            }

            return redirect()->route('profile.security')
                ->with('error', __('app.phase11.mfa.enrollment_required'));
        }

        return $next($request);
    }
}
