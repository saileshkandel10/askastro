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

        $icons = [
            ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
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
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }
}
