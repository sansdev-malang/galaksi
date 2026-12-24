import axios from 'axios';

export type SoundPresetId =
    | 'galaksi_chime'
    | 'tenant_cashier'
    | 'runner_dispatch'
    | 'hub_bell'
    | 'crystal_sparkle'
    | 'urgent_double'
    | 'soft_chime'
    | 'voice_galaksi'
    | 'voice_galaksi_detail';

export type VibratePatternId = 'standard' | 'double' | 'gentle' | 'off';

export type NotificationChannelKey = 'tenant_new_order' | 'runner_job' | 'hub_arrived' | 'visitor_ready' | 'navbar_test';

export type AlertChimeKind = NotificationChannelKey | 'new_order' | 'arrived';

export interface NotificationAudioLibraryItem {
    id: string;
    name: string;
    url: string;
}

export interface NotificationChannelSetting {
    enabled: boolean;
    source: 'preset' | 'custom';
    preset: SoundPresetId;
    custom_url: string | null;
    custom_name: string | null;
    volume: number;
}

export interface NotificationSoundsSettings {
    vibrate_pattern: VibratePatternId;
    library: NotificationAudioLibraryItem[];
    channels: Record<NotificationChannelKey, NotificationChannelSetting>;
}

export const SOUND_PRESETS: Array<{
    id: SoundPresetId;
    name: string;
    tagline: string;
    notesLabel: string;
}> = [
    {
        id: 'galaksi_chime',
        name: 'Galaksi Lonceng (C-Mayor)',
        tagline: 'Hangat & ramah · cocok untuk pengunjung & pesanan siap',
        notesLabel: 'C5 · E5 · G5 · C6',
    },
    {
        id: 'tenant_cashier',
        name: 'Kasir Cerah (Ting-Tong G-Mayor)',
        tagline: 'Nyaring & jelas · cocok untuk pesanan masuk Tenant Booth',
        notesLabel: 'G5 · B5 · D6 · G6',
    },
    {
        id: 'runner_dispatch',
        name: 'Kurir Cepat (3 Nada Fokus)',
        tagline: 'Tegas & cepat · mudah terdengar Runner di area bazar ramai',
        notesLabel: 'E5 · A5 · C#6',
    },
    {
        id: 'hub_bell',
        name: 'Lonceng Hub Meja (2 Nada Hangat)',
        tagline: 'Klasik lonceng meja serah terima di Hub Bazar',
        notesLabel: 'A5 · E6',
    },
    {
        id: 'crystal_sparkle',
        name: 'Kristal Pop (Modern App)',
        tagline: 'Jernih & modern ala notifikasi pembayaran mobile',
        notesLabel: 'D5 · F#5 · A5 · D6',
    },
    {
        id: 'urgent_double',
        name: 'Peringatan Ganda (Double Chime)',
        tagline: 'Dua ketukan berulang agar tidak terlewat saat booth sibuk',
        notesLabel: 'G5-C6 × 2',
    },
    {
        id: 'soft_chime',
        name: 'Lembut Minimalis (Halus)',
        tagline: 'Singkat, tenang, dan tidak mengganggu sekitar',
        notesLabel: 'E5 · B5',
    },
    {
        id: 'voice_galaksi',
        name: 'Suara "GALAKSI!" (Ala BRImo)',
        tagline: 'Ting-nong diikuti ucapan suara "Galaksi!" dari perangkat',
        notesLabel: 'G5-C6 + "Galaksi!"',
    },
    {
        id: 'voice_galaksi_detail',
        name: 'Suara "GALAKSI!" + Info Tugas',
        tagline: 'Ting-nong + ucapan sesuai peran (pesanan baru/kurir/hub/siap)',
        notesLabel: 'G5-C6 + Info Peran',
    },
];

export const VIBRATE_PATTERNS: Array<{
    id: VibratePatternId;
    label: string;
    desc: string;
    sequence: number[];
}> = [
    { id: 'standard', label: 'Standar (2×)', desc: 'Getar seimbang untuk notif baru', sequence: [140, 70, 140] },
    { id: 'double', label: 'Ganda Tegas (3×)', desc: 'Lebih terasa di saku/area bising', sequence: [180, 70, 180, 70, 220] },
    { id: 'gentle', label: 'Lembut (1×)', desc: 'Getar singkat satu kali', sequence: [100] },
    { id: 'off', label: 'Matikan Getar', desc: 'Tanpa getaran perangkat', sequence: [] },
];

export const NOTIFICATION_CHANNELS: Array<{
    key: NotificationChannelKey;
    title: string;
    audience: string;
    routeHint: string;
    description: string;
    defaultPreset: SoundPresetId;
}> = [
    {
        key: 'tenant_new_order',
        title: 'Tenant Booth — Pesanan Baru Masuk',
        audience: 'Kasir / Pemilik Tenant',
        routeHint: '/tenant',
        description: 'Berbunyi saat order Bazar F&B lunas masuk ke antrean booth Tenant.',
        defaultPreset: 'tenant_cashier',
    },
    {
        key: 'runner_job',
        title: 'Runner / Kurir — Tugas Jemput & Antar Baru',
        audience: 'Kurir Runner Bazar',
        routeHint: '/runner',
        description: 'Berbunyi saat Tenant menandai pesanan siap diambil menuju Hub.',
        defaultPreset: 'runner_dispatch',
    },
    {
        key: 'hub_arrived',
        title: 'Petugas Hub — Pesanan Tiba di Hub',
        audience: 'Petugas Hub Bazar Utama',
        routeHint: '/hub',
        description: 'Berbunyi saat Runner tiba dan menitipkan pesanan ke Hub Bazar.',
        defaultPreset: 'hub_bell',
    },
    {
        key: 'visitor_ready',
        title: 'Pengunjung — Pesanan Siap Diambil',
        audience: 'Pembeli / Wali Murid (/my/*)',
        routeHint: '/my/{token}',
        description: 'Berbunyi di portal pembeli saat pesanan F&B siap diambil di Hub.',
        defaultPreset: 'galaksi_chime',
    },
    {
        key: 'navbar_test',
        title: 'Uji & Aktivasi Notifikasi Pengunjung',
        audience: 'Publik (Header & Menu Mobile)',
        routeHint: 'Semua halaman publik',
        description: 'Berbunyi saat pengunjung mengaktifkan atau menguji lonceng notifikasi.',
        defaultPreset: 'galaksi_chime',
    },
];

export function defaultNotificationSounds(): NotificationSoundsSettings {
    return {
        vibrate_pattern: 'standard',
        library: [],
        channels: {
            tenant_new_order: {
                enabled: true,
                source: 'preset',
                preset: 'tenant_cashier',
                custom_url: null,
                custom_name: null,
                volume: 0.9,
            },
            runner_job: {
                enabled: true,
                source: 'preset',
                preset: 'runner_dispatch',
                custom_url: null,
                custom_name: null,
                volume: 0.9,
            },
            hub_arrived: {
                enabled: true,
                source: 'preset',
                preset: 'hub_bell',
                custom_url: null,
                custom_name: null,
                volume: 0.85,
            },
            visitor_ready: {
                enabled: true,
                source: 'preset',
                preset: 'galaksi_chime',
                custom_url: null,
                custom_name: null,
                volume: 0.85,
            },
            navbar_test: {
                enabled: true,
                source: 'preset',
                preset: 'galaksi_chime',
                custom_url: null,
                custom_name: null,
                volume: 0.8,
            },
        },
    };
}

let runtimeConfig: NotificationSoundsSettings = defaultNotificationSounds();

export function setNotificationSoundConfig(incoming?: Partial<NotificationSoundsSettings> | null) {
    const base = defaultNotificationSounds();
    if (!incoming) {
        runtimeConfig = base;
        return;
    }

    const mergedChannels = { ...base.channels };
    (Object.keys(base.channels) as NotificationChannelKey[]).forEach((key) => {
        const entry = incoming.channels?.[key];
        if (entry) {
            mergedChannels[key] = {
                ...base.channels[key],
                ...entry,
                volume: typeof entry.volume === 'number' ? Math.max(0.1, Math.min(1, entry.volume)) : base.channels[key].volume,
            };
        }
    });

    runtimeConfig = {
        vibrate_pattern: incoming.vibrate_pattern || base.vibrate_pattern,
        library: Array.isArray(incoming.library) ? incoming.library : [],
        channels: mergedChannels,
    };
}

export function getNotificationSoundConfig(): NotificationSoundsSettings {
    return runtimeConfig;
}

const customAudioAssets = import.meta.glob('../../audio/*.{mp3,wav,ogg}', {
    eager: true,
    query: '?url',
    import: 'default',
}) as Record<string, string>;

let sharedAudioCtx: AudioContext | null = null;

function resolveBundledAudioFallback(kind: NotificationChannelKey): string | null {
    const legacyKey = kind === 'tenant_new_order' ? 'new_order' : kind === 'visitor_ready' ? 'arrived' : kind;
    const candidates = [`/${kind}.`, `/${legacyKey}.`, '/galaksi-notif.', '/notif.'];
    for (const prefix of candidates) {
        const match = Object.entries(customAudioAssets).find(([path]) => path.toLowerCase().includes(prefix));
        if (match?.[1]) {
            return match[1];
        }
    }
    return null;
}

function getAudioContext(): AudioContext | null {
    if (typeof window === 'undefined') return null;
    const Ctor = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
    if (!Ctor) return null;
    if (!sharedAudioCtx || sharedAudioCtx.state === 'closed') {
        sharedAudioCtx = new Ctor();
    }
    if (sharedAudioCtx.state === 'suspended') {
        void sharedAudioCtx.resume();
    }
    return sharedAudioCtx;
}

function playBellNote(ctx: AudioContext, freq: number, startTime: number, duration: number, peakGain: number, wave: OscillatorType = 'sine') {
    const masterGain = ctx.createGain();
    masterGain.connect(ctx.destination);

    // Smooth 12ms attack avoids speaker click; exponential release creates warm marimba/bell ring.
    masterGain.gain.setValueAtTime(0.0001, startTime);
    masterGain.gain.linearRampToValueAtTime(Math.max(0.005, peakGain), startTime + 0.012);
    masterGain.gain.exponentialRampToValueAtTime(0.0008, startTime + duration);

    const fundamental = ctx.createOscillator();
    fundamental.type = wave;
    fundamental.frequency.setValueAtTime(freq, startTime);
    fundamental.connect(masterGain);

    // Subtle harmonic shimmer makes the chime crisp on small mobile speakers.
    const shimmer = ctx.createOscillator();
    const shimmerGain = ctx.createGain();
    shimmer.type = 'triangle';
    shimmer.frequency.setValueAtTime(freq * 2, startTime);
    shimmerGain.gain.setValueAtTime(0.18, startTime);
    shimmerGain.gain.exponentialRampToValueAtTime(0.01, startTime + duration * 0.55);
    shimmer.connect(shimmerGain);
    shimmerGain.connect(masterGain);

    fundamental.start(startTime);
    shimmer.start(startTime);
    fundamental.stop(startTime + duration + 0.02);
    shimmer.stop(startTime + duration + 0.02);
}

const PRESET_PATTERNS: Record<SoundPresetId, Array<{ freq: number; delay: number; dur: number; gain: number; wave?: OscillatorType }>> = {
    galaksi_chime: [
        { freq: 523.25, delay: 0, dur: 0.22, gain: 0.16 },
        { freq: 659.25, delay: 0.095, dur: 0.22, gain: 0.17 },
        { freq: 783.99, delay: 0.19, dur: 0.24, gain: 0.18 },
        { freq: 1046.5, delay: 0.29, dur: 0.45, gain: 0.2 },
    ],
    tenant_cashier: [
        { freq: 783.99, delay: 0, dur: 0.2, gain: 0.17 },
        { freq: 987.77, delay: 0.09, dur: 0.2, gain: 0.17 },
        { freq: 1174.66, delay: 0.18, dur: 0.22, gain: 0.18 },
        { freq: 1567.98, delay: 0.28, dur: 0.42, gain: 0.19 },
    ],
    runner_dispatch: [
        { freq: 659.25, delay: 0, dur: 0.18, gain: 0.17 },
        { freq: 880.0, delay: 0.095, dur: 0.2, gain: 0.18 },
        { freq: 1108.73, delay: 0.195, dur: 0.38, gain: 0.2 },
    ],
    hub_bell: [
        { freq: 880.0, delay: 0, dur: 0.28, gain: 0.17 },
        { freq: 1318.51, delay: 0.15, dur: 0.48, gain: 0.19 },
    ],
    crystal_sparkle: [
        { freq: 587.33, delay: 0, dur: 0.16, gain: 0.15, wave: 'triangle' },
        { freq: 739.99, delay: 0.08, dur: 0.18, gain: 0.16, wave: 'triangle' },
        { freq: 880.0, delay: 0.16, dur: 0.2, gain: 0.18, wave: 'triangle' },
        { freq: 1174.66, delay: 0.24, dur: 0.44, gain: 0.2, wave: 'sine' },
    ],
    urgent_double: [
        { freq: 783.99, delay: 0, dur: 0.14, gain: 0.19 },
        { freq: 1046.5, delay: 0.09, dur: 0.18, gain: 0.21 },
        { freq: 783.99, delay: 0.29, dur: 0.14, gain: 0.19 },
        { freq: 1046.5, delay: 0.38, dur: 0.34, gain: 0.22 },
    ],
    soft_chime: [
        { freq: 659.25, delay: 0, dur: 0.24, gain: 0.11 },
        { freq: 987.77, delay: 0.14, dur: 0.38, gain: 0.13 },
    ],
    voice_galaksi: [
        { freq: 783.99, delay: 0, dur: 0.14, gain: 0.16 },
        { freq: 1046.5, delay: 0.085, dur: 0.26, gain: 0.18 },
    ],
    voice_galaksi_detail: [
        { freq: 783.99, delay: 0, dur: 0.14, gain: 0.16 },
        { freq: 1046.5, delay: 0.085, dur: 0.26, gain: 0.18 },
    ],
};

const CHANNEL_VOICE_PHRASES: Record<NotificationChannelKey, string> = {
    tenant_new_order: 'Galaksi! Ada pesanan baru.',
    runner_job: 'Galaksi! Tugas pengantaran baru.',
    hub_arrived: 'Galaksi! Pesanan tiba di hub.',
    visitor_ready: 'Galaksi! Pesanan Anda siap diambil.',
    navbar_test: 'Notifikasi Galaksi aktif!',
};

function speakGalaksiVoice(phrase: string, volume = 0.9) {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;
    try {
        const synth = window.speechSynthesis;
        synth.cancel();
        const utterance = new SpeechSynthesisUtterance(phrase);
        utterance.lang = 'id-ID';
        utterance.rate = 1.05;
        utterance.pitch = 1.06;
        utterance.volume = Math.max(0.1, Math.min(1, volume));

        const voices = synth.getVoices();
        const idVoice =
            voices.find((v) => v.lang.toLowerCase().startsWith('id') && /gadis|google|female|indonesia/i.test(v.name)) ||
            voices.find((v) => v.lang.toLowerCase().startsWith('id'));
        if (idVoice) {
            utterance.voice = idVoice;
        }

        window.setTimeout(() => {
            synth.speak(utterance);
        }, 150);
    } catch {
        // Ignore if speech synthesis is unavailable
    }
}

export function previewSoundPreset(preset: SoundPresetId, volume = 0.85, channelKey?: NotificationChannelKey) {
    try {
        const ctx = getAudioContext();
        const clampedVol = Math.max(0.1, Math.min(1, volume));
        if (ctx) {
            const notes = PRESET_PATTERNS[preset] ?? PRESET_PATTERNS.galaksi_chime;
            const now = ctx.currentTime + 0.01;

            notes.forEach((n) => playBellNote(ctx, n.freq, now + n.delay, n.dur, n.gain * clampedVol, n.wave ?? 'sine'));

            const last = notes[notes.length - 1];
            if (last) {
                playBellNote(ctx, last.freq, now + last.delay + 0.15, last.dur * 0.85, last.gain * clampedVol * 0.28, last.wave ?? 'sine');
            }
        }

        if (preset === 'voice_galaksi') {
            speakGalaksiVoice('Galaksi!', clampedVol);
        } else if (preset === 'voice_galaksi_detail') {
            speakGalaksiVoice(channelKey ? CHANNEL_VOICE_PHRASES[channelKey] : 'Galaksi! Ada notifikasi baru.', clampedVol);
        }
    } catch {
        // Ignore if audio context is blocked before interaction
    }
}

export function previewCustomAudio(url: string, volume = 0.85, fallbackPreset: SoundPresetId = 'galaksi_chime') {
    try {
        const audio = new Audio(url);
        audio.volume = Math.max(0.1, Math.min(1, volume));
        void audio.play().catch(() => {
            previewSoundPreset(fallbackPreset, volume);
        });
    } catch {
        previewSoundPreset(fallbackPreset, volume);
    }
}

export function triggerDeviceVibration(patternId?: VibratePatternId) {
    if (typeof navigator === 'undefined' || typeof navigator.vibrate !== 'function') return;
    const mode = patternId ?? runtimeConfig.vibrate_pattern;
    const meta = VIBRATE_PATTERNS.find((v) => v.id === mode);
    if (meta && meta.sequence.length > 0) {
        try {
            navigator.vibrate(meta.sequence);
        } catch {
            // Ignore vibration failures
        }
    }
}

function normalizeChannelKey(kind: AlertChimeKind): NotificationChannelKey {
    if (kind === 'new_order') return 'tenant_new_order';
    if (kind === 'arrived') return 'visitor_ready';
    return kind;
}

export function previewChannelConfig(channel: NotificationChannelSetting, vibratePattern?: VibratePatternId, channelKey?: NotificationChannelKey) {
    if (!channel.enabled) return;
    if (vibratePattern) {
        triggerDeviceVibration(vibratePattern);
    }
    if (channel.source === 'custom' && channel.custom_url) {
        previewCustomAudio(channel.custom_url, channel.volume, channel.preset);
        return;
    }
    previewSoundPreset(channel.preset, channel.volume, channelKey);
}

export function playAlertChime(kind: AlertChimeKind = 'tenant_new_order') {
    try {
        const channelKey = normalizeChannelKey(kind);
        if (channelKey === 'visitor_ready' && typeof window !== 'undefined' && window.localStorage.getItem('galaksi_notif_muted') === '1') {
            return;
        }

        const channel = runtimeConfig.channels[channelKey];
        if (channel && !channel.enabled) {
            return;
        }

        triggerDeviceVibration(runtimeConfig.vibrate_pattern);

        const vol = channel?.volume ?? 0.85;
        const preset = channel?.preset ?? 'galaksi_chime';

        if (channel?.source === 'custom' && channel.custom_url) {
            previewCustomAudio(channel.custom_url, vol, preset);
            return;
        }

        const bundledFallback = resolveBundledAudioFallback(channelKey);
        if (bundledFallback) {
            previewCustomAudio(bundledFallback, vol, preset);
            return;
        }

        previewSoundPreset(preset, vol, channelKey);
    } catch {
        // Ignore if audio playback is blocked before user interaction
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
                badge: '/images/notification-badge.png',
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
