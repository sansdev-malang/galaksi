import axios from 'axios';

export function playAlertChime(kind: 'new_order' | 'runner_job' | 'arrived' = 'new_order') {
    try {
        const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
        const ctx = new AudioCtx();
        const notes = kind === 'arrived' ? [523, 659, 784] : kind === 'runner_job' ? [660, 880] : [587, 784, 987];

        notes.forEach((freq, idx) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.type = 'sine';
            const start = ctx.currentTime + idx * 0.11;
            osc.frequency.setValueAtTime(freq, start);
            gain.gain.setValueAtTime(0.14, start);
            gain.gain.exponentialRampToValueAtTime(0.001, start + 0.18);
            osc.start(start);
            osc.stop(start + 0.19);
        });
    } catch {
        // Ignore if audio context blocked before interaction
    }
}

export async function showBrowserNotification(title: string, body: string) {
    if (typeof window === 'undefined' || !('Notification' in window)) return;
    if (Notification.permission !== 'granted') return;

    try {
        const reg = await navigator.serviceWorker?.getRegistration();
        if (reg) {
            await reg.showNotification(title, {
                body,
                icon: '/images/logo-galaksi-192.png',
                badge: '/images/logo-galaksi-192.png',
            });
            return;
        }
        new Notification(title, { body, icon: '/images/logo-galaksi-192.png' });
    } catch {
        // Ignore browser notification failure
    }
}

function urlBase64ToUint8Array(base64String: string): Uint8Array {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

export type WebPushStatus = {
    granted: boolean;
    subscribed: boolean;
    reason?: 'unsupported' | 'denied' | 'granted' | 'subscribed';
};

export async function subscribeToWebPush(vapidPublicKey?: string | null, portalToken?: string | null): Promise<WebPushStatus> {
    if (typeof window === 'undefined' || !('Notification' in window)) {
        return { granted: false, subscribed: false, reason: 'unsupported' };
    }

    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
        return { granted: false, subscribed: false, reason: 'denied' };
    }

    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return { granted: true, subscribed: false, reason: 'granted' };
    }

    try {
        const registration = await Promise.race<ServiceWorkerRegistration | null>([
            navigator.serviceWorker.ready,
            new Promise((resolve) => window.setTimeout(() => resolve(null), 2500)),
        ]);
        const resolvedKey = vapidPublicKey || (import.meta.env.VITE_VAPID_PUBLIC_KEY as string | undefined) || '';

        if (!registration || !resolvedKey) {
            return { granted: true, subscribed: false, reason: 'granted' };
        }

        let subscription = await registration.pushManager.getSubscription();
        if (!subscription) {
            const applicationServerKey = urlBase64ToUint8Array(resolvedKey);
            subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: applicationServerKey.buffer as ArrayBuffer,
            });
        }

        const json = subscription.toJSON();
        const encoding =
            'supportedContentEncodings' in PushManager &&
            Array.isArray((PushManager as unknown as { supportedContentEncodings?: string[] }).supportedContentEncodings)
                ? (PushManager as unknown as { supportedContentEncodings: string[] }).supportedContentEncodings[0]
                : 'aes128gcm';

        await axios.post('/push/subscribe', {
            endpoint: subscription.endpoint,
            public_key: json.keys?.p256dh ?? null,
            auth_token: json.keys?.auth ?? null,
            content_encoding: encoding || 'aes128gcm',
            portal_token: portalToken ?? null,
        });

        return { granted: true, subscribed: true };
    } catch {
        return { granted: true, subscribed: false };
    }
}
