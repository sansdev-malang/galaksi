import { computed, ref } from 'vue';

const INSTALLED_KEY = 'galaksi_pwa_installed_v1';
const SNOOZE_KEY = 'galaksi_pwa_snooze_until_v1';
const SNOOZE_MS = 6 * 60 * 60 * 1000;

export interface BeforeInstallPromptEvent extends Event {
    readonly platforms: string[];
    readonly userChoice: Promise<{ outcome: 'accepted' | 'dismissed'; platform: string }>;
    prompt(): Promise<void>;
}

export type PwaModalMode = 'native' | 'inapp' | 'ios' | 'android-help' | null;

const deferredPrompt = ref<BeforeInstallPromptEvent | null>(null);
const bannerVisible = ref(false);
const bannerMode = ref<PwaModalMode>(null);
const modalMode = ref<PwaModalMode>(null);
const isInstalledState = ref(false);
const relatedAppsInstalled = ref(false);
const openedManually = ref(false);
const linkCopied = ref(false);

let listenersInitialized = false;

function getUa(): string {
    return typeof navigator !== 'undefined' ? navigator.userAgent || '' : '';
}

export const isAndroidDevice = computed(() => /Android/i.test(getUa()));
export const isIosDevice = computed(() => {
    const ua = getUa();
    return /iPad|iPhone|iPod/.test(ua) || (typeof navigator !== 'undefined' && navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
});
export const isInAppBrowser = computed(() => {
    const ua = getUa();
    return (
        /FBAN|FBAV|Instagram|Line\/|MicroMessenger|BytedanceWebview|TikTok|Musical_ly|Twitter|Threads/i.test(ua) ||
        (/; wv\)/i.test(ua) && /Android/i.test(ua))
    );
});

export function isRunningStandalone(): boolean {
    if (typeof window === 'undefined') return false;
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        window.matchMedia('(display-mode: fullscreen)').matches ||
        window.matchMedia('(display-mode: minimal-ui)').matches ||
        (window.navigator as Navigator & { standalone?: boolean }).standalone === true ||
        document.referrer.startsWith('android-app://')
    );
}

function isSnoozed(): boolean {
    try {
        return Number(localStorage.getItem(SNOOZE_KEY) || 0) > Date.now();
    } catch {
        return false;
    }
}

function snoozePrompt() {
    try {
        localStorage.setItem(SNOOZE_KEY, String(Date.now() + SNOOZE_MS));
    } catch {
        // Ignore storage error
    }
}

function isMarkedInstalled(): boolean {
    try {
        return localStorage.getItem(INSTALLED_KEY) === '1';
    } catch {
        return false;
    }
}

export function markPwaInstalled() {
    isInstalledState.value = true;
    bannerVisible.value = false;
    modalMode.value = null;
    try {
        localStorage.setItem(INSTALLED_KEY, '1');
    } catch {
        // Ignore storage error
    }
}

function clearInstalledMark() {
    isInstalledState.value = false;
    try {
        localStorage.removeItem(INSTALLED_KEY);
    } catch {
        // Ignore storage error
    }
}

export const shouldShowPwaTriggers = computed(() => !isInstalledState.value && !relatedAppsInstalled.value && !isRunningStandalone());

export function showPwaBanner(mode: PwaModalMode) {
    if (!mode || isRunningStandalone() || isMarkedInstalled() || isSnoozed()) return;
    bannerMode.value = mode;
    bannerVisible.value = true;
}

export function dismissPwaBanner() {
    snoozePrompt();
    bannerVisible.value = false;
}

export function closePwaModal(snoozeIfAuto = true) {
    modalMode.value = null;
    if (snoozeIfAuto && !openedManually.value) {
        snoozePrompt();
    }
}

export async function triggerNativePwaInstall() {
    const promptEvent = deferredPrompt.value;
    if (!promptEvent) {
        modalMode.value = isInAppBrowser.value ? 'inapp' : isIosDevice.value ? 'ios' : 'android-help';
        bannerVisible.value = false;
        return;
    }

    promptEvent.prompt();
    try {
        const choice = await promptEvent.userChoice;
        if (choice && choice.outcome === 'accepted') {
            markPwaInstalled();
        } else {
            snoozePrompt();
            bannerVisible.value = false;
            modalMode.value = null;
        }
    } catch {
        modalMode.value = null;
    }
    deferredPrompt.value = null;
}

export function openPwaInstallSheet() {
    openedManually.value = true;
    bannerVisible.value = false;
    if (isRunningStandalone()) {
        markPwaInstalled();
        return;
    }
    if (deferredPrompt.value) {
        triggerNativePwaInstall();
        return;
    }
    if (isInAppBrowser.value) {
        modalMode.value = 'inapp';
        return;
    }
    if (isIosDevice.value) {
        modalMode.value = 'ios';
        return;
    }
    modalMode.value = 'android-help';
}

export function handleBannerInstallClick() {
    openedManually.value = true;
    if (bannerMode.value === 'native' && deferredPrompt.value) {
        triggerNativePwaInstall();
        return;
    }
    bannerVisible.value = false;
    modalMode.value = bannerMode.value || (isIosDevice.value ? 'ios' : 'android-help');
}

export function buildChromeIntentUrl(): string {
    if (typeof window === 'undefined') return '#';
    const loc = window.location;
    const scheme = loc.protocol.replace(':', '') || 'https';
    return `intent://${loc.host}${loc.pathname}${loc.search}#Intent;scheme=${scheme};package=com.android.chrome;end`;
}

export function copyPwaUrl() {
    if (typeof window === 'undefined') return;
    const url = `${window.location.origin}/`;
    const onDone = () => {
        linkCopied.value = true;
        window.setTimeout(() => {
            linkCopied.value = false;
        }, 2500);
    };

    if (navigator.clipboard?.writeText) {
        navigator.clipboard
            .writeText(url)
            .then(onDone)
            .catch(() => {
                fallbackCopy(url);
                onDone();
            });
    } else {
        fallbackCopy(url);
        onDone();
    }
}

function fallbackCopy(text: string) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try {
        document.execCommand('copy');
    } catch {
        // Ignore clipboard fallback error
    }
    ta.remove();
}

export async function initPwaInstallListeners() {
    if (typeof window === 'undefined' || listenersInitialized) return;
    listenersInitialized = true;

    (window as Window & { galaksiShowInstallSheet?: () => void }).galaksiShowInstallSheet = openPwaInstallSheet;

    if (isRunningStandalone()) {
        markPwaInstalled();
        return;
    }

    isInstalledState.value = isMarkedInstalled();

    const nav = navigator as Navigator & { getInstalledRelatedApps?: () => Promise<unknown[]> };
    if (typeof nav.getInstalledRelatedApps === 'function') {
        try {
            const related = await nav.getInstalledRelatedApps();
            if (related && related.length > 0) {
                relatedAppsInstalled.value = true;
                markPwaInstalled();
                return;
            }
        } catch {
            // Ignore getInstalledRelatedApps errors
        }
    }

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt.value = e as BeforeInstallPromptEvent;
        if (!isRunningStandalone()) {
            clearInstalledMark();
        }
        window.setTimeout(() => {
            if (!isRunningStandalone() && !isMarkedInstalled() && !isSnoozed() && deferredPrompt.value) {
                showPwaBanner('native');
            }
        }, 700);
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt.value = null;
        markPwaInstalled();
    });

    if (!isMarkedInstalled() && !isSnoozed()) {
        if (isInAppBrowser.value || isIosDevice.value) {
            window.setTimeout(() => {
                if (!isRunningStandalone() && !deferredPrompt.value) {
                    showPwaBanner(isInAppBrowser.value ? 'inapp' : 'ios');
                }
            }, 900);
        } else if (isAndroidDevice.value || window.innerWidth < 1024) {
            window.setTimeout(() => {
                if (!isRunningStandalone() && !isMarkedInstalled() && !isSnoozed() && !deferredPrompt.value && bannerMode.value === null) {
                    showPwaBanner('android-help');
                }
            }, 1200);
        }
    }
}

export function usePwaInstallState() {
    return {
        bannerVisible,
        bannerMode,
        modalMode,
        linkCopied,
        shouldShowPwaTriggers,
        isAndroidDevice,
        isIosDevice,
    };
}
