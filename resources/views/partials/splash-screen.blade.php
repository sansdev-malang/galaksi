@php
    $showGalaksiSplash = ! request()->is([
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

    $splashTargetTheme = request()->is('/', 'bazar', 'informasi', 'informasi/*', 'info-booth', 'my/*', 'profil', 'parent/*')
        ? '#FBF0CE'
        : (request()->is('e-ticket', 'tickets/public') ? '#F4EFE9' : '#ffffff');
@endphp

@if ($showGalaksiSplash)
    <style>
        #galaksi-splash,
        #galaksi-splash * {
            box-sizing: border-box;
        }

        #galaksi-splash {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            height: 100vh;
            height: 100dvh;
            overflow: hidden;
            user-select: none;
            -webkit-user-select: none;
            -webkit-tap-highlight-color: transparent;
            cursor: pointer;
            background: linear-gradient(
                180deg,
                #fbf0ce 0%,
                #fdf5dd 14%,
                #fffbf0 28%,
                #ffffff 44%,
                #ffffff 74%,
                #f5f9ff 90%,
                #eaf3fe 100%
            );
            opacity: 1;
            transform: scale(1);
            transition:
                opacity 480ms cubic-bezier(0.4, 0, 0.2, 1),
                transform 480ms cubic-bezier(0.4, 0, 0.2, 1);
            will-change: opacity, transform;
        }

        #galaksi-splash.is-leaving {
            opacity: 0;
            transform: scale(1.025);
            pointer-events: none;
        }

        .galaksi-splash-center {
            position: relative;
            z-index: 3;
            flex: 1 1 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: calc(env(safe-area-inset-top, 0px) + clamp(2.25rem, 9vh, 5.5rem)) 1.5rem clamp(0.5rem, 2vh, 1.5rem);
        }

        .galaksi-splash-logo-wrap {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transform: translateY(14px) scale(0.92);
            animation:
                galaksiSplashLogoIn 720ms cubic-bezier(0.22, 1, 0.36, 1) 40ms forwards,
                galaksiSplashLogoFloat 3.4s ease-in-out 820ms infinite;
        }

        .galaksi-splash-logo-halo {
            position: absolute;
            inset: -18%;
            border-radius: 9999px;
            background: radial-gradient(circle, rgba(228, 177, 56, 0.14) 0%, rgba(255, 255, 255, 0) 68%);
            pointer-events: none;
        }

        .galaksi-splash-logo {
            position: relative;
            display: block;
            width: clamp(160px, 46vw, 224px);
            max-height: min(30dvh, 224px);
            height: auto;
            object-fit: contain;
            filter: drop-shadow(0 12px 28px rgba(0, 94, 80, 0.12));
            pointer-events: none;
        }

        .galaksi-splash-horizon {
            position: relative;
            z-index: 2;
            width: 100%;
            flex: 0 0 auto;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            line-height: 0;
        }

        .galaksi-splash-clouds {
            position: absolute;
            left: -4%;
            right: -4%;
            bottom: 0;
            z-index: 1;
            width: 108%;
            height: clamp(190px, 36dvh, 380px);
            pointer-events: none;
            animation: galaksiSplashCloudDrift 10s ease-in-out infinite;
        }

        .galaksi-splash-kids {
            position: relative;
            z-index: 2;
            display: block;
            width: 100%;
            max-width: 620px;
            max-height: 38dvh;
            height: auto;
            margin-bottom: -1px;
            object-fit: contain;
            object-position: bottom center;
            pointer-events: none;
            opacity: 0;
            transform: translateY(26px);
            animation: galaksiSplashKidsIn 780ms cubic-bezier(0.22, 1, 0.36, 1) 90ms forwards;
        }

        @keyframes galaksiSplashLogoIn {
            from {
                opacity: 0;
                transform: translateY(14px) scale(0.92);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @keyframes galaksiSplashLogoFloat {
            0%,
            100% {
                transform: translateY(0) scale(1);
            }
            50% {
                transform: translateY(-4px) scale(1.01);
            }
        }

        @keyframes galaksiSplashKidsIn {
            from {
                opacity: 0;
                transform: translateY(26px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes galaksiSplashCloudDrift {
            0%,
            100% {
                transform: translateX(0);
            }
            50% {
                transform: translateX(10px);
            }
        }

        @media (max-height: 520px) {
            .galaksi-splash-center {
                padding-top: calc(env(safe-area-inset-top, 0px) + 0.75rem);
                padding-bottom: 0.25rem;
            }
            .galaksi-splash-logo {
                width: clamp(110px, 28dvh, 160px);
                max-height: 34dvh;
            }
            .galaksi-splash-kids {
                max-height: 36dvh;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .galaksi-splash-logo-wrap,
            .galaksi-splash-kids,
            .galaksi-splash-clouds {
                animation: none !important;
                opacity: 1 !important;
                transform: none !important;
            }
            #galaksi-splash {
                transition: opacity 220ms ease;
            }
        }
    </style>

    <div id="galaksi-splash" role="status" aria-live="polite" aria-label="Memuat GALAKSI 2027">
        <div class="galaksi-splash-center">
            <div class="galaksi-splash-logo-wrap">
                <div class="galaksi-splash-logo-halo" aria-hidden="true"></div>
                <img
                    src="/images/logo-galaksi.png"
                    alt="GALAKSI 2027 — Sekolah Alam Anak Saleh"
                    width="512"
                    height="512"
                    decoding="sync"
                    fetchpriority="high"
                    class="galaksi-splash-logo"
                />
            </div>
        </div>

        <div class="galaksi-splash-horizon" aria-hidden="true">
            <svg
                class="galaksi-splash-clouds"
                viewBox="0 0 1440 380"
                preserveAspectRatio="none"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <path
                    d="M-40 132C58 104 148 112 224 146C306 182 406 206 530 220C664 235 810 232 954 214C1086 198 1188 164 1292 146C1364 134 1428 140 1480 162V380H-40V132Z"
                    fill="#EBF4FE"
                    fill-opacity="0.88"
                />
                <path
                    d="M-40 212C68 190 168 202 260 228C368 258 492 268 632 272C786 276 936 270 1084 252C1206 236 1324 208 1480 198V380H-40V212Z"
                    fill="#DEEDFC"
                    fill-opacity="0.58"
                />
                <path
                    d="M-40 282C112 268 264 276 420 290C604 306 792 308 986 300C1170 292 1336 276 1480 256V380H-40V282Z"
                    fill="#F3F9FF"
                    fill-opacity="0.88"
                />
            </svg>

            <img
                src="/images/splash-kids.png"
                alt="Siswa Sekolah Alam Anak Saleh menatap ke atas"
                width="1023"
                height="581"
                decoding="sync"
                fetchpriority="high"
                class="galaksi-splash-kids"
            />
        </div>
    </div>

    <script>
        (function () {
            var splash = document.getElementById('galaksi-splash');
            if (!splash) return;

            function setThemeColor(color) {
                var head = document.head;
                if (!head) return;
                var existing = document.querySelectorAll('meta[name="theme-color"]');
                for (var i = 0; i < existing.length; i++) {
                    existing[i].parentNode.removeChild(existing[i]);
                }
                var meta = document.createElement('meta');
                meta.name = 'theme-color';
                meta.content = color;
                head.appendChild(meta);
            }

            var targetTheme = @json($splashTargetTheme);
            setThemeColor('#FBF0CE');

            var htmlEl = document.documentElement;
            var prevOverflow = htmlEl.style.overflow;
            htmlEl.style.overflow = 'hidden';

            var dismissed = false;
            var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            var minDelay = reducedMotion ? 260 : 1450;
            var fadeMs = reducedMotion ? 240 : 500;
            var minDone = false;
            var pageReady = document.readyState === 'complete';

            function dismissSplash() {
                if (dismissed) return;
                dismissed = true;
                splash.classList.add('is-leaving');
                htmlEl.style.overflow = prevOverflow;
                setThemeColor(targetTheme);
                window.setTimeout(function () {
                    if (splash && splash.parentNode) {
                        splash.parentNode.removeChild(splash);
                    }
                    window.dispatchEvent(new CustomEvent('galaksi:splash-dismissed'));
                }, fadeMs);
            }

            function maybeDismiss() {
                if (minDone && pageReady) {
                    dismissSplash();
                }
            }

            splash.addEventListener('click', dismissSplash, { passive: true });
            splash.addEventListener('touchstart', dismissSplash, { passive: true });

            window.setTimeout(function () {
                minDone = true;
                maybeDismiss();
            }, minDelay);

            if (!pageReady) {
                window.addEventListener(
                    'load',
                    function () {
                        pageReady = true;
                        maybeDismiss();
                    },
                    { once: true }
                );
            }

            window.setTimeout(dismissSplash, 3200);
        })();
    </script>
@endif
