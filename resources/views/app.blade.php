@php
    $platformSettings = app(\App\Modules\Settings\Services\SettingsService::class)->structuredPublicSettings();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="{{ $platformSettings['pwa']['theme_color'] }}">
        @php $seo = $seoMeta ?? []; @endphp
        <meta name="description" content="{{ $seo['description'] ?? ($platformSettings['tagline'] !== '' ? $platformSettings['tagline'] : __('app.tagline')) }}">
        <meta name="robots" content="{{ $seo['robots'] ?? 'index,follow' }}">
        @if (!empty($seo['canonical']))<link rel="canonical" href="{{ $seo['canonical'] }}">@endif
        <meta property="og:title" content="{{ $seo['title'] ?? $platformSettings['name'] }}">
        <meta property="og:description" content="{{ $seo['description'] ?? '' }}">
        <meta property="og:type" content="{{ $seo['type'] ?? 'website' }}">
        @if (!empty($seo['canonical']))<meta property="og:url" content="{{ $seo['canonical'] }}">@endif
        @if (!empty($seo['og_image']))<meta property="og:image" content="{{ $seo['og_image'] }}">@endif
        <meta name="twitter:card" content="{{ !empty($seo['og_image']) ? 'summary_large_image' : 'summary' }}">
        <meta name="twitter:title" content="{{ $seo['title'] ?? $platformSettings['name'] }}">
        <meta name="twitter:description" content="{{ $seo['description'] ?? '' }}">
        @if (!empty($seo['og_image']))<meta name="twitter:image" content="{{ $seo['og_image'] }}">@endif
        @foreach (($seo['json_ld'] ?? []) as $ld)
        <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endforeach
        <title inertia>{{ $seo['title'] ?? $platformSettings['name'] }}</title>

        <link rel="manifest" href="/manifest.webmanifest">
        @if ($platformSettings['favicon_url'])
            <link rel="icon" href="{{ $platformSettings['favicon_url'] }}">
        @else
            <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
        @endif
        <link rel="apple-touch-icon" sizes="180x180" href="/icons/apple-touch-icon.png">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="{{ $platformSettings['pwa']['short_name'] }}">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased bg-ivory-100 text-navy-900">
        @inertia
    </body>
</html>
