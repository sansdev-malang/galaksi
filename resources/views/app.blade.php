<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="{{ request()->is('/') ? '#FBF0CE' : (request()->is('e-ticket', 'tickets/public') ? '#83C2E8' : '#ffffff') }}">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="mobile-web-app-capable" content="yes">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="preload" as="image" href="/images/logo-galaksi.webp" type="image/webp" fetchpriority="high">
        <link rel="preload" as="image" href="/images/logo-galaksi.png" type="image/png" fetchpriority="high">
        <link rel="preload" as="image" href="/images/splash-kids.png" type="image/png" fetchpriority="high">
        @if (request()->is('/'))
            <link rel="preload" as="image" href="/images/hero-graha-cakrawala.png" type="image/png" fetchpriority="high">
        @endif
        @if (request()->is('e-ticket', 'tickets/public'))
            <link rel="preload" as="image" href="/images/hero-eticket.jpg" type="image/jpeg" fetchpriority="high">
        @endif
        <link rel="icon" type="image/png" href="/images/logo-galaksi-192.png">
        <link rel="apple-touch-icon" href="/images/logo-galaksi-192.png">

        <title inertia>{{ config('app.name', 'GALAKSI 2027') }}</title>

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

        @routes
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @include('partials.splash-screen')
        @inertia
    </body>
</html>
