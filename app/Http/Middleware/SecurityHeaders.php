<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 11 security headers + PWA cache marking.
 *
 * CSP ships report-only by default (CSP_MODE=enforcing to enforce,
 * after staging report review). Directives allow the real integrations:
 * Agora (wss/https connect, blob workers/media, camera/microphone on
 * self), Reverb websockets, YouTube/Vimeo lesson embeds, HTTPS payment
 * gateway form posts (eSewa/FonePay/connectIPS), S3/CDN images.
 *
 * Cache policy: authenticated responses are private/no-store (Inertia
 * props embed auth.user). Guest GETs on allowlisted public pages are
 * marked X-PWA-Cacheable: public so the service worker may keep a
 * guest copy for offline fallback — see config/pwa.php + public/sw.js.
 * Do not place a shared HTTP cache in front of HTML responses.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Agora calls need camera/microphone on our own origin only.
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=(), payment=(self), usb=(), serial=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->remove('X-Powered-By');

        if ($request->isSecure() && config('security.hsts')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $cspMode = (string) config('security.csp_mode', 'report-only');
        if ($cspMode !== 'off') {
            $header = $cspMode === 'enforcing'
                ? 'Content-Security-Policy'
                : 'Content-Security-Policy-Report-Only';
            if (! $response->headers->has($header)) {
                $response->headers->set($header, $this->contentSecurityPolicy());
            }
        }

        $this->applyCachePolicy($request, $response);

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $connectExtra = trim((string) config('security.csp_connect_extra', ''));
        $directives = [
            "default-src 'self'",
            // Built Vite assets are same-origin; inline JSON-LD in blade.
            "script-src 'self' 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:",
            "media-src 'self' blob: https:",
            "font-src 'self' data:",
            // Reverb (wss), Agora signaling/media, provider APIs via browser.
            "connect-src 'self' https: wss:".($connectExtra !== '' ? ' '.$connectExtra : ''),
            // Agora SDK workers.
            "worker-src 'self' blob:",
            // Course lesson embeds.
            'frame-src https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com',
            "object-src 'none'",
            "base-uri 'self'",
            // Payment gateway form posts leave to HTTPS providers.
            "form-action 'self' https:",
            "frame-ancestors 'none'",
            "manifest-src 'self'",
        ];
        $reportUri = trim((string) config('security.csp_report_uri', ''));
        if ($reportUri !== '') {
            $directives[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $directives);
    }

    private function applyCachePolicy(Request $request, Response $response): void
    {
        if ($request->user() !== null) {
            // Never let browsers/shared caches/SW store authenticated
            // HTML or API payloads. Downloads keep their disposition.
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->remove('X-PWA-Cacheable');

            return;
        }

        if ($request->isMethod('GET') && $response->getStatusCode() === 200
            && ! $request->is('api/*') && $this->isPublicPage($request->path())) {
            $response->headers->set('X-PWA-Cacheable', 'public');
            $response->headers->set('Cache-Control', 'public, max-age=0, must-revalidate');
            $response->headers->set('Vary', 'Cookie, X-Inertia, Accept-Language');
        }
    }

    private function isPublicPage(string $path): bool
    {
        $path = '/'.ltrim($path, '/');
        if (in_array($path, config('pwa.public_exact', []), true)) {
            return true;
        }
        foreach (config('pwa.denylist', []) as $entry) {
            if ($path === $entry || str_starts_with($path, $entry.'/')) {
                return false;
            }
        }
        foreach (config('pwa.public_pages', []) as $entry) {
            if ($path === $entry || str_starts_with($path, $entry.'/')) {
                return true;
            }
        }

        return false;
    }
}
