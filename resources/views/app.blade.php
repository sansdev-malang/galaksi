@php
    $isBackofficeShell = request()->is([
        'admin',
        'admin/*',
        'dashboard',
        'dashboard/*',
        'gate',
        'gate/*',
        'runner',
        'runner/*',
        'hub',
        'hub/*',
        'tenant',
        'tenant/*',
        'settings',
        'settings/*',
    ]);

    $initialThemeColor = request()->is('/', 'bazar', 'informasi', 'informasi/*', 'info-booth', 'my/*', 'profil', 'parent/*')
        ? '#FBF0CE'
        : (request()->is('e-ticket', 'tickets/public')
            ? '#F4EFE9'
            : (request()->is('gate', 'gate/*')
                ? '#E6F4FE'
                : (request()->is('hub', 'hub/*')
                    ? '#F2ECFE'
                    : (request()->is('tenant', 'tenant/*')
                        ? '#FDECEF'
                        : (request()->is('runner', 'runner/*')
                            ? '#FFF1E6'
                            : (request()->is('admin', 'admin/*', 'dashboard', 'dashboard/*')
                                ? '#E9F6F2'
                                : '#ffffff'))))));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
        <meta name="theme-color" content="{{ $initialThemeColor }}">
        <script>
            (function () {
                try {
                    document.documentElement.style.backgroundColor = @json($initialThemeColor);
                } catch (e) {}
            })();
        </script>
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="mobile-web-app-capable" content="yes">
        <link rel="manifest" href="/manifest.webmanifest?v=2">
        <link rel="preload" as="image" href="/images/logo-galaksi.webp" type="image/webp" fetchpriority="high">
        <link rel="preload" as="image" href="/images/logo-galaksi.png" type="image/png" fetchpriority="high">
        <link rel="preload" as="image" href="/images/splash-kids.png" type="image/png" fetchpriority="high">
        @if (request()->is('/'))
            <link rel="preload" as="image" href="/images/hero-graha-cakrawala.png" type="image/png" fetchpriority="high">
        @endif
        @if (request()->is('e-ticket', 'tickets/public'))
            <link rel="preload" as="image" href="/images/hero-eticket.png" type="image/png" fetchpriority="high">
        @endif
        <link rel="icon" type="image/png" href="/images/logo-galaksi-192.png">
        <link rel="apple-touch-icon" href="/images/logo-galaksi-192.png">

        <title inertia>{{ config('app.name', 'GALAKSI 2027') }}</title>

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
        <noscript><link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"></noscript>

        @if ($isBackofficeShell)
            <style>
                #galaksi-boot-loader {
                    position: fixed;
                    inset: 0;
                    z-index: 9999;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: center;
                    gap: 14px;
                    background: #f8faf9;
                    color: #0f172a;
                    font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, -apple-system, sans-serif;
                    transition: opacity 0.18s ease-out, visibility 0.18s ease-out;
                }
                html.dark #galaksi-boot-loader,
                #galaksi-boot-loader.is-dark {
                    background: #0b1210;
                    color: #f1f5f9;
                }
                #galaksi-boot-loader.is-ready {
                    opacity: 0;
                    visibility: hidden;
                    pointer-events: none;
                }
                .gbl-logo-wrap {
                    position: relative;
                    width: 64px;
                    height: 64px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .gbl-ring {
                    position: absolute;
                    inset: 0;
                    border-radius: 9999px;
                    border: 3px solid rgba(6, 78, 59, 0.14);
                    border-top-color: #064e3b;
                    border-right-color: #d9a426;
                    animation: gbl-spin 0.85s linear infinite;
                }
                html.dark .gbl-ring,
                #galaksi-boot-loader.is-dark .gbl-ring {
                    border-color: rgba(255, 255, 255, 0.14);
                    border-top-color: #10b981;
                    border-right-color: #f2c24e;
                }
                .gbl-logo {
                    width: 40px;
                    height: 40px;
                    border-radius: 10px;
                    object-fit: contain;
                }
                .gbl-title {
                    font-size: 13px;
                    font-weight: 800;
                    letter-spacing: 0.08em;
                    text-transform: uppercase;
                    color: #064e3b;
                }
                html.dark .gbl-title,
                #galaksi-boot-loader.is-dark .gbl-title {
                    color: #6ee7b7;
                }
                .gbl-sub {
                    font-size: 12px;
                    font-weight: 600;
                    opacity: 0.7;
                }
                .gbl-slow {
                    margin-top: 4px;
                    font-size: 11px;
                    opacity: 0;
                    transition: opacity 0.3s ease;
                    text-align: center;
                    padding: 0 24px;
                }
                #galaksi-boot-loader.is-slow .gbl-slow {
                    opacity: 0.75;
                }
                @keyframes gbl-spin {
                    to { transform: rotate(360deg); }
                }
            </style>
        @endif

        @routes
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @if ($isBackofficeShell)
            <div id="galaksi-boot-loader" role="status" aria-live="polite" aria-label="Memuat GALAKSI">
                <div class="gbl-logo-wrap">
                    <div class="gbl-ring"></div>
                    <img src="/images/logo-galaksi.webp" alt="GALAKSI" class="gbl-logo">
                </div>
                <div style="text-align:center;line-height:1.4">
                    <div class="gbl-title">GALAKSI 2027</div>
                    <div class="gbl-sub">Memuat halaman &amp; data...</div>
                </div>
                <div class="gbl-slow">Koneksi sedang memuat aset, mohon tunggu sebentar...</div>
            </div>
            <script>
                (function () {
                    var el = document.getElementById('galaksi-boot-loader');
                    if (!el) return;
                    try {
                        var pref = localStorage.getItem('appearance');
                        var isDark = pref === 'dark' || ((!pref || pref === 'system') && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
                        if (isDark) el.classList.add('is-dark');
                    } catch (e) {}
                    setTimeout(function () {
                        if (el && el.parentNode && !el.classList.contains('is-ready')) {
                            el.classList.add('is-slow');
                        }
                    }, 2000);
                })();
            </script>
        @else
            @include('partials.splash-screen')
        @endif
        @inertia
    </body>
</html>
