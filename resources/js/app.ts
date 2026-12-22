import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { configureEcho } from '@laravel/echo-vue';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h, nextTick } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { initializeTheme } from './composables/useAppearance';
import { applyRoleThemeToDocument } from './composables/useRoleTheme';
import { setNotificationSoundConfig, type NotificationSoundsSettings } from './lib/galaksiAudio';

configureEcho({
    broadcaster: 'reverb',
});

const appName = import.meta.env.VITE_APP_NAME || 'GALAKSI 2027';

function syncNotificationAudio(pageProps: Record<string, unknown> | undefined) {
    const publicShell = pageProps?.publicShell as { notification_sounds?: Partial<NotificationSoundsSettings> } | undefined;
    if (publicShell?.notification_sounds) {
        setNotificationSoundConfig(publicShell.notification_sounds);
    }
}

function dismissBootLoader() {
    if (typeof document === 'undefined') return;
    const loader = document.getElementById('galaksi-boot-loader');
    if (!loader || loader.classList.contains('is-ready')) return;
    loader.classList.add('is-ready');
    window.setTimeout(() => {
        loader.remove();
    }, 220);
}

createInertiaApp({
    title: (title) => (!title ? appName : title.includes('GALAKSI') || title.includes('SAANS') ? title : `${title} - ${appName}`),
    resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        const initialProps = props.initialPage?.props as Record<string, unknown> | undefined;
        syncNotificationAudio(initialProps);
        applyRoleThemeToDocument(initialProps);

        router.on('success', (event) => {
            const pageProps = event.detail.page.props as Record<string, unknown> | undefined;
            syncNotificationAudio(pageProps);
            applyRoleThemeToDocument(pageProps);
        });

        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);

        nextTick(() => {
            requestAnimationFrame(dismissBootLoader);
        });
    },
    progress: {
        color: '#064E3B',
        delay: 40,
        showSpinner: true,
    },
});

// This will set light / dark mode on page load...
initializeTheme();

if (typeof window !== 'undefined' && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
}
