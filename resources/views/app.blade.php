@php
    $platformSettings = app(\App\Modules\Settings\Services\SettingsService::class)->structuredPublicSettings();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="{{ $platformSettings['pwa']['theme_color'] }}">
        <meta name="description" content="{{ $platformSettings['tagline'] !== '' ? $platformSettings['tagline'] : __('app.tagline') }}">
        <title inertia>{{ $platformSettings['name'] }}</title>

        <link rel="manifest" href="/manifest.webmanifest">
        @if ($platformSettings['favicon_url'])
            <link rel="icon" href="{{ $platformSettings['favicon_url'] }}">
        @else
            <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
        @endif
        <link rel="apple-touch-icon" href="{{ $platformSettings['logo_url'] ?? '/icons/icon-192.png' }}">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased bg-ivory-100 text-navy-900">
        @inertia
    </body>
</html>
