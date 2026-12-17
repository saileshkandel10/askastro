<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\JsonResponse;

/**
 * Dynamic PWA manifest generated from settings (pwa.* + general.logo),
 * replacing the former static public/manifest.webmanifest. The service
 * worker precaches this URL; it is served fresh so admin edits apply.
 */
class ManifestController extends Controller
{
    public function __invoke(SettingsService $settings): JsonResponse
    {
        $public = $settings->structuredPublicSettings();

        // Phase 11 icon set generated from the brand mark
        // (scripts/generate-pwa-icons.py): navy/gold crescent + star.
        $icons = [
            ['src' => '/icons/icon-96.png', 'sizes' => '96x96', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icons/icon-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => '/icons/apple-touch-icon.png', 'sizes' => '180x180', 'type' => 'image/png', 'purpose' => 'any'],
        ];
        if ($public['logo_url'] !== null) {
            $icons[] = ['src' => $public['logo_url'], 'sizes' => 'any', 'purpose' => 'any'];
        }

        return response()->json([
            'name' => $public['pwa']['name'],
            'short_name' => $public['pwa']['short_name'],
            'description' => $public['tagline'] !== '' ? $public['tagline'] : __('app.tagline'),
            'id' => '/',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait-primary',
            'lang' => $public['default_locale'],
            'theme_color' => $public['pwa']['theme_color'],
            'background_color' => $public['pwa']['background_color'],
            'icons' => $icons,
            'categories' => ['lifestyle', 'education', 'shopping'],
            'display_override' => ['standalone', 'minimal-ui'],
            // No screenshots: none have been captured from a real device
            // yet; adding fabricated ones would misrepresent the app.
            'shortcuts' => [
                ['name' => __('app.astrologer.nav_astrologers'), 'url' => '/astrologers',
                    'icons' => [['src' => '/icons/icon-96.png', 'sizes' => '96x96', 'type' => 'image/png']]],
                ['name' => __('app.puja.nav'), 'url' => '/e-puja',
                    'icons' => [['src' => '/icons/icon-96.png', 'sizes' => '96x96', 'type' => 'image/png']]],
                ['name' => __('app.shop.nav'), 'url' => '/shop',
                    'icons' => [['src' => '/icons/icon-96.png', 'sizes' => '96x96', 'type' => 'image/png']]],
                ['name' => __('app.courses.nav'), 'url' => '/courses',
                    'icons' => [['src' => '/icons/icon-96.png', 'sizes' => '96x96', 'type' => 'image/png']]],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }
}
