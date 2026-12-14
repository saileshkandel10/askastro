<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Email verification enforcement, only when the
 * email_verification_required feature flag is on (default off: existing
 * users are unaffected). Web: redirect to the verification notice.
 * API: 403 envelope with code email_unverified. Verification, logout,
 * locale and auth/me routes stay reachable so users can recover.
 */
class EnsureEmailVerifiedWhenRequired
{
    private const EXEMPT_ROUTE_NAMES = [
        'verification.notice', 'verification.verify', 'verification.send',
        'logout', 'locale.update',
        'api.v1.auth.me', 'api.v1.auth.logout',
        'api.v1.auth.verification.resend', 'api.v1.auth.verification.verify',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || ! feature_enabled('email_verification_required', $user)
            || $user->hasVerifiedEmail()
            || $request->routeIs(...self::EXEMPT_ROUTE_NAMES)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'email_unverified', 'message' => __('auth.email_unverified')],
            ], 403);
        }

        return redirect()->route('verification.notice');
    }
}
