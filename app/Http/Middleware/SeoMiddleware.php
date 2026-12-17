<?php
namespace App\Http\Middleware;

use App\Modules\Cms\Services\SeoService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Shares SEO meta with the blade head + X-Robots-Tag for private areas. */
class SeoMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $meta = app(SeoService::class)->metaForRequest($request);
        } catch (\Throwable) {
            $meta = ['title' => 'ASK ASTRO', 'description' => '', 'canonical' => $request->url(),
                'og_image' => null, 'robots' => 'index,follow', 'type' => 'website', 'json_ld' => []];
        }
        View::share('seoMeta', $meta);
        $response = $next($request);
        if (($meta['robots'] ?? '') === 'noindex,nofollow') {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        return $response;
    }
}
