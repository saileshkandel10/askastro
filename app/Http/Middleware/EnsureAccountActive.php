<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Final-audit fix: account status was only checked at login, so a
 * suspended/deactivated user kept full access with an existing session
 * or Sanctum token (30-day lifetime). Enforce status on every
 * authenticated request; guests pass through untouched.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? $request->user('sanctum');

        // Re-read status: the guard user may be a stale cached instance.
        $rawStatus = $user !== null
            ? User::query()->whereKey($user->id)->value('status')
            : null;
        $status = $rawStatus instanceof UserStatus
            ? $rawStatus
            : UserStatus::tryFrom((string) $rawStatus);

        if ($user !== null && $status !== UserStatus::Active) {
            if ($request->is('api/*') || $request->expectsJson()) {
                abort(403, __('auth.account_suspended'));
            }
            Auth::logout();
            $request->session()?->invalidate();
            $request->session()?->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => __('auth.account_suspended')]);
        }

        return $next($request);
    }
}
