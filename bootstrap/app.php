<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureEmailVerifiedWhenRequired;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\EnsureMfaEnrolled;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SeoMiddleware;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TouchDevice;
use App\Modules\Consultations\Exceptions\AgoraNotConfiguredException;
use App\Modules\Consultations\Exceptions\ConsultationStateException;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Marketing\Exceptions\MarketingException;
use App\Modules\Shop\Exceptions\ShopException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Vercel/nginx TLS termination, trust X-Forwarded-* so asset
        // and redirect URLs are generated as https. Set TRUSTED_PROXIES=*
        // only when the app is reachable exclusively through that proxy.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1'));

        // Phase 11: security headers + PWA cache marking on every response.
        $middleware->append([SecurityHeaders::class]);

        $middleware->web(append: [
            EnsureAccountActive::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            MaintenanceMode::class,
            TouchDevice::class,
            SeoMiddleware::class,
        ]);

        $middleware->api(append: [
            EnsureAccountActive::class,
            SetLocale::class,
            MaintenanceMode::class,
            TouchDevice::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'permission' => EnsurePermission::class,
            'email.verified' => EnsureEmailVerifiedWhenRequired::class,
            'mfa.enrolled' => EnsureMfaEnrolled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Consistent API error envelope: { success: false, error: {...} }
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            [$status, $code, $message, $details] = match (true) {
                $e instanceof ValidationException => [422, 'validation_failed', $e->getMessage(), $e->errors()],
                // Phase 4 consultation domain errors.
                $e instanceof ConsultationStateException => [422, 'consultation_state', $e->getMessage(), null],
                $e instanceof InsufficientFundsException => [422, 'insufficient_funds', __('app.consultation.insufficient_balance'), null],
                $e instanceof PujaException => [$e->status, $e->errorCode, $e->getMessage(), null],
                $e instanceof ShopException => [$e->status, $e->errorCode, $e->getMessage(), null],
                $e instanceof MarketingException => [$e->status, $e->errorCode, $e->getMessage(), null],
                $e instanceof CourseException => [$e->status, $e->errorCode, $e->getMessage(), null],
                $e instanceof AgoraNotConfiguredException => [503, 'agora_not_configured', __('app.consultation.agora_not_configured'), null],
                $e instanceof AuthenticationException => [401, 'unauthenticated', __('auth.unauthorized'), null],
                $e instanceof AuthorizationException => [403, 'forbidden', $e->getMessage() ?: __('auth.unauthorized'), null],
                $e instanceof NotFoundHttpException => [404, 'not_found', 'Resource not found.', null],
                $e instanceof HttpExceptionInterface => [
                    $e->getStatusCode(),
                    match ($e->getStatusCode()) {
                        401 => 'unauthenticated',
                        403 => 'forbidden',
                        404 => 'not_found',
                        429 => 'rate_limited',
                        503 => 'feature_unavailable',
                        default => 'http_error',
                    },
                    $e->getMessage() ?: 'Request failed.',
                    null,
                ],
                default => [500, 'server_error', app()->hasDebugModeEnabled() ? $e->getMessage() : 'Server error.', null],
            };

            return response()->json([
                'success' => false,
                'error' => array_filter([
                    'code' => $code,
                    'message' => $message,
                    'details' => $details,
                ], fn ($v) => $v !== null),
            ], $status);
        });
    })->create();
