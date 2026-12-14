<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * Usage: ->middleware('permission:settings.view')
     * Multiple slugs are OR-ed: 'permission:users.view,users.update'.
     * Super Admin bypasses via User::hasAnyPermission().
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasAnyPermission($permissions)) {
            abort(403, __('auth.unauthorized'));
        }

        return $next($request);
    }
}
