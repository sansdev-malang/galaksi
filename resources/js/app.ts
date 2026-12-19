import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { configureEcho } from '@laravel/echo-vue';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { initializeTheme } from './composables/useAppearance';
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

createInertiaApp({
    title: (title) => (!title ? appName : title.includes('GALAKSI') || title.includes('SAANS') ? title : `${title} - ${appName}`),
    resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        syncNotificationAudio(props.initialPage?.props as Record<string, unknown> | undefined);

        router.on('success', (event) => {
            syncNotificationAudio(event.detail.page.props as Record<string, unknown> | undefined);
        });

        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#007B69',
        delay: 150,
    },
});

// This will set light / dark mode on page load...
initializeTheme();

if (typeof window !== 'undefined' && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
}
