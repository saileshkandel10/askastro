<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Locale resolution order: authenticated user's saved locale, then the
     * session (language switcher), then the platform default.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('askastro.locales', ['en']);

        $locale = $request->user()?->locale
            ?? ($request->hasSession() ? $request->session()->get('locale') : null)
            ?? $request->header('X-Locale')
            ?? config('askastro.default_locale', 'en');

        if (! in_array($locale, $supported, true)) {
            $locale = config('askastro.default_locale', 'en');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
