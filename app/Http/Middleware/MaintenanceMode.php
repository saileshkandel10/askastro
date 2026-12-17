<?php

namespace App\Http\Middleware;

use App\Modules\Settings\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Database-driven maintenance mode (maintenance.enabled / .message).
 * When on: public/guest/customer web routes get a localized 503 Inertia
 * maintenance page and API routes a 503 envelope. Bypass: admins/super
 * admin (and staff with dashboard.admin.view), login + password reset +
 * email verification routes (so admins can sign in), locale switch,
 * offline page, PWA manifest, health endpoints.
 */
class MaintenanceMode
{
    private const BYPASS_ROUTE_NAMES = [
        'login', 'logout', 'locale.update', 'offline',
        'password.request', 'password.email', 'password.reset', 'password.update',
        'verification.notice', 'verification.verify', 'verification.send',
        'manifest', 'api.v1.health', 'api.v1.app.config', 'api.v1.app.version',
        'api.v1.auth.login', 'api.v1.auth.forgot-password', 'api.v1.auth.reset-password',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $settings = app(SettingsService::class);

        if (! $settings->get('maintenance.enabled', false)) {
            return $next($request);
        }

        if ($request->routeIs(...self::BYPASS_ROUTE_NAMES)
            || $request->is('up', 'manifest.webmanifest', 'offline')) {
            return $next($request);
        }

        $user = $request->user() ?? $request->user('sanctum');
        if ($user !== null && ($user->isAdmin() || $user->hasPermission('dashboard.admin.view'))) {
            return $next($request);
        }

        $message = trim((string) $settings->get('maintenance.message', ''))
            ?: __('app.maintenance.body');

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'maintenance', 'message' => $message],
            ], 503);
        }

        return Inertia::render('Maintenance', ['message' => $message])
            ->toResponse($request)
            ->setStatusCode(503);
    }
}
