<script setup lang="ts">
import SocialBrandIcon from '@/components/SocialBrandIcon.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Bell,
    BellRing,
    Camera,
    CheckCircle2,
    ChevronDown,
    Home,
    LayoutGrid,
    LogOut,
    MapPin,
    ReceiptText,
    Settings,
    TriangleAlert,
    UserPlus,
    UserRound,
    UtensilsCrossed,
} from 'lucide-vue-next';
import { playAlertChime, showBrowserNotification, subscribeToWebPush } from '@/lib/galaksiAudio';

const notifEnabled = ref(typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted');
const notifBusy = ref(false);
const notifToast = ref<{ tone: 'success' | 'warn'; text: string } | null>(null);
let notifToastTimer: number | null = null;

function pushNotifToast(tone: 'success' | 'warn', text: string) {
    notifToast.value = { tone, text };
    if (notifToastTimer !== null && typeof window !== 'undefined') {
        window.clearTimeout(notifToastTimer);
    }
    if (typeof window !== 'undefined') {
        notifToastTimer = window.setTimeout(() => {
            notifToast.value = null;
        }, 4200);
    }
}

async function activateNavbarNotif() {
    if (notifBusy.value) return;
    notifBusy.value = true;
    playAlertChime('arrived');

    try {
        const portalToken = page.props.auth?.buyer?.portal_token ?? null;
        const vapidKey = (page.props as { vapidPublicKey?: string | null }).vapidPublicKey ?? null;
        const res = await subscribeToWebPush(vapidKey, portalToken);
        notifEnabled.value = res.granted;

        if (res.reason === 'unsupported') {
            pushNotifToast('warn', 'Browser tidak mendukung pop-up notifikasi, tapi bunyi alarm pesanan tetap aktif.');
            return;
        }
        if (!res.granted) {
            pushNotifToast('warn', 'Izin notifikasi diblokir browser. Izinkan notifikasi di ikon gembok/info pada address bar.');
            return;
        }

        showBrowserNotification(
            'Notifikasi GALAKSI Aktif',
            'Anda akan langsung mendapat kabar & bunyi alarm saat pesanan atau tiket diperbarui.',
        );

        pushNotifToast(
            'success',
            res.subscribed
                ? 'Notifikasi push & alarm suara aktif! Pemberitahuan uji telah dikirim.'
                : 'Notifikasi browser & alarm suara aktif! Pemberitahuan uji telah dikirim.',
        );
    } finally {
        notifBusy.value = false;
    }
}
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const page = usePage<{
    flash?: { success?: string | null; error?: string | null };
}>();

const PUBLIC_NAV_PATHS = new Set([
    '/',
    '/e-ticket',
    '/bazar',
    '/info-booth',
    '/liputan',
    '/sponsor',
    '/masuk',
    '/login',
    '/parent/login',
    '/buyer/login',
    '/register',
    '/daftar-tenant',
    '/tickets/public',
]);

function normalizePath(urlOrPath: string): string {
    try {
        const clean = urlOrPath.split('?')[0].split('#')[0];
        if (!clean || clean === '/') return '/';
        return clean.replace(/\/+$/, '') || '/';
    } catch {
        return '/';
    }
}

const isScrolled = ref(false);
function handleScroll() {
    isScrolled.value = window.scrollY > 12;
}

const isNavigating = ref(false);
const targetPath = ref('/');
let safetyTimer: number | null = null;
const cleanups: Array<() => void> = [];

function stopNavigating() {
    isNavigating.value = false;
    if (safetyTimer !== null) {
        window.clearTimeout(safetyTimer);
        safetyTimer = null;
    }
}

function beginNavigation(visit: { method: string; prefetch: boolean; only?: string[]; url: URL }) {
    if (visit.method !== 'get' || visit.prefetch || (visit.only && visit.only.length > 0)) {
        return;
    }

    const nextPath = normalizePath(visit.url.pathname);
    const currentPath = normalizePath(window.location.pathname);

    if (nextPath !== currentPath && PUBLIC_NAV_PATHS.has(nextPath)) {
        targetPath.value = nextPath;
        isNavigating.value = true;
        if (window.scrollY > 0) {
            window.scrollTo({ top: 0 });
        }

        if (safetyTimer !== null) window.clearTimeout(safetyTimer);
        safetyTimer = window.setTimeout(() => {
            isNavigating.value = false;
        }, 8000);
    }
}

function handleDocumentClick(e: MouseEvent) {
    if (accountMenuRef.value && !accountMenuRef.value.contains(e.target as Node)) {
        showAccountMenu.value = false;
    }
}

onMounted(() => {
    window.addEventListener('scroll', handleScroll, { passive: true });
    document.addEventListener('click', handleDocumentClick);
    cleanups.push(router.on('before', (event) => beginNavigation(event.detail.visit)));
    cleanups.push(router.on('start', (event) => beginNavigation(event.detail.visit)));
    cleanups.push(
        router.on('finish', (event) => {
            if (!event.detail.visit.prefetch) {
                stopNavigating();
            }
        }),
    );
    cleanups.push(
        router.on('navigate', () => {
            showAccountMenu.value = false;
            stopNavigating();
        }),
    );
    cleanups.push(router.on('invalid', stopNavigating));
    cleanups.push(router.on('error', stopNavigating));
    cleanups.push(router.on('exception', stopNavigating));
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    document.removeEventListener('click', handleDocumentClick);
    cleanups.forEach((off) => off());
    if (safetyTimer !== null) window.clearTimeout(safetyTimer);
});

const showAccountMenu = ref(false);
const accountMenuRef = ref<HTMLElement | null>(null);

const activePath = computed(() => {
    if (isNavigating.value) return targetPath.value;
    return normalizePath(page.url || '/');
});

const isLoginPage = computed(() =>
    activePath.value === '/masuk' ||
    activePath.value === '/login' ||
    activePath.value === '/parent/login' ||
    activePath.value === '/buyer/login',
);

const authSession = computed(() => {
    const props = page.props as {
        auth?: {
            user?: { id: number; name: string; email?: string; role_label?: string } | null;
            parentFamily?: { id: number; parent_name: string; kk_number: string } | null;
            buyer?: { id: number; name: string; phone: string; portal_token: string } | null;
        };
    };
    const staffUser = props.auth?.user as ({ id: number; name: string; email?: string; role?: string; role_label?: string } | null);
    const parentFamily = props.auth?.parentFamily ?? null;
    const buyer = props.auth?.buyer ?? null;

    if (staffUser && staffUser.role !== 'buyer') {
        return {
            loggedIn: true,
            name: staffUser.name,
            roleLabel: staffUser.role_label || 'Panitia / Operator',
            portalHref: '/dashboard',
            profileHref: '/settings/profile',
            logoutUrl: '/logout',
        };
    }

    if (parentFamily) {
        return {
            loggedIn: true,
            name: parentFamily.parent_name,
            roleLabel: `Wali Murid · KK ${parentFamily.kk_number}`,
            portalHref: '/parent/dashboard',
            profileHref: '/profil',
            logoutUrl: '/parent/logout',
        };
    }

    if (buyer || staffUser?.role === 'buyer') {
        return {
            loggedIn: true,
            name: buyer?.name || staffUser?.name || 'Pengunjung',
            roleLabel: 'Pembeli Tiket / Akun Umum',
            portalHref: buyer?.portal_token ? `/my/${buyer.portal_token}` : '/dashboard',
            profileHref: '/profil',
            logoutUrl: staffUser ? '/logout' : '/buyer/logout',
        };
    }

    return {
        loggedIn: false,
        name: '',
        roleLabel: '',
        portalHref: '/masuk',
        profileHref: '/masuk',
        logoutUrl: '/logout',
    };
});

watch(
    () => [page.props.flash?.success, page.props.flash?.error] as const,
    ([successMsg, errorMsg]) => {
        if (errorMsg) {
            pushNotifToast('warn', errorMsg);
        } else if (successMsg) {
            pushNotifToast('success', successMsg);
        }
    },
    { immediate: true },
);

function handleLogout() {
    showAccountMenu.value = false;
    router.post(authSession.value.logoutUrl);
}

const eventMeta = computed(() => {
    const props = page.props as {
        event?: { name?: string; tagline?: string; venue_name?: string; venue_address?: string };
        cms?: {
            organizer_name?: string;
            social_links?: Array<{ platform: string; label: string; url: string }>;
        };
        publicShell?: {
            event_name?: string;
            tagline?: string;
            venue_name?: string;
            venue_address?: string;
            organizer_name?: string;
            social_links?: Array<{ platform: string; label: string; url: string }>;
        };
    };
    const venueName = props.event?.venue_name || props.publicShell?.venue_name || 'Graha Cakrawala, Universitas Negeri Malang';
    const venueAddress = props.event?.venue_address || props.publicShell?.venue_address || '';
    const mapsQuery = encodeURIComponent(venueAddress ? `${venueName}, ${venueAddress}` : venueName);

    return {
        name: props.event?.name || props.publicShell?.event_name || 'GALAKSI 2027',
        tagline: props.event?.tagline || props.publicShell?.tagline || 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
        venueName,
        venueMapsUrl: `https://www.google.com/maps/search/?api=1&query=${mapsQuery}`,
        organizerName: props.cms?.organizer_name || props.publicShell?.organizer_name || 'Sekolah Alam Anak Saleh',
        socialLinks: props.cms?.social_links || props.publicShell?.social_links || [],
    };
});

const homeHref = computed(() => (authSession.value.loggedIn ? authSession.value.portalHref : '/'));
const isAtPortal = computed(
    () => authSession.value.loggedIn && activePath.value === normalizePath(authSession.value.portalHref),
);

const navItems = computed(() => [
    { label: 'Home', href: homeHref.value },
    { label: 'e-Ticket', href: '/e-ticket' },
    { label: 'Bazar F&B', href: '/bazar' },
    { label: 'Info Booth', href: '/info-booth' },
    { label: 'Sponsor', href: '/sponsor' },
    { label: 'Liputan', href: '/liputan' },
]);

function isNavActive(href: string): boolean {
    if (href === homeHref.value) return activePath.value === normalizePath(homeHref.value);
    if (href === '/') return activePath.value === '/';
    if (href === '/e-ticket') return activePath.value === '/e-ticket' || activePath.value === '/tickets/public';
    if (href === '/info-booth') return activePath.value === '/info-booth' || activePath.value === '/daftar-tenant';
    return activePath.value === href;
}

const routeVariant = computed<'home' | 'eticket' | 'bazar' | 'infobooth' | 'liputan' | 'sponsor' | 'form'>(() => {
    switch (targetPath.value) {
        case '/':
            return 'home';
        case '/e-ticket':
        case '/tickets/public':
            return 'eticket';
        case '/bazar':
            return 'bazar';
        case '/info-booth':
            return 'infobooth';
        case '/liputan':
            return 'liputan';
        case '/sponsor':
            return 'sponsor';
        default:
            return 'form';
    }
});
</script>

<template>
    <div class="relative min-h-screen w-full overflow-x-clip bg-white text-[#14201E] selection:bg-[#007B69]/15 selection:text-[#005E50]">
        <!-- Continuous Soft Atmospheric Top Glow -->
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-[680px] bg-gradient-to-b from-[#EAF5F2] via-[#FBF7EE]/85 to-white"
        />
        <div
            class="pointer-events-none absolute -top-24 left-1/4 h-[360px] w-[500px] rounded-full bg-[radial-gradient(closest-side,rgba(212,160,36,0.15),transparent_75%)]"
        />
        <div
            class="pointer-events-none absolute right-[-6%] top-0 h-[400px] w-[440px] rounded-full bg-[radial-gradient(closest-side,rgba(0,123,105,0.09),transparent_75%)]"
        />

        <!-- Persistent Sticky Header (Selalu Tetap Utuh, Tidak Tertutup Skeleton) -->
        <header
            :class="[
                'sticky top-0 z-40 w-full transition-colors duration-200',
                isScrolled ? 'bg-white/85 shadow-[0_4px_24px_rgba(0,0,0,0.04)] backdrop-blur-xl' : 'bg-transparent',
            ]"
        >
            <div class="mx-auto flex w-full max-w-[1520px] items-center justify-between gap-4 px-4 py-3.5 sm:px-8 lg:px-14">
                <Link :href="homeHref" prefetch class="flex min-w-0 items-center gap-3">
                    <img src="/images/logo-galaksi.png" alt="Logo GALAKSI" class="h-9 w-9 shrink-0 object-contain sm:h-10 sm:w-10" />
                    <div class="min-w-0">
                        <div class="truncate text-base font-extrabold tracking-tight text-[#005E50] sm:text-lg">{{ eventMeta.name }}</div>
                        <div class="hidden text-[10px] font-bold tracking-[0.14em] text-[#9A701B] uppercase sm:block">
                            {{ eventMeta.organizerName }}
                        </div>
                    </div>
                </Link>

                <nav class="hidden items-center gap-8 text-[13px] font-semibold text-[#3F514E] lg:flex">
                    <Link
                        v-for="item in navItems"
                        :key="item.href"
                        :href="item.href"
                        prefetch
                        :class="[
                            'relative py-1 transition-colors',
                            isNavActive(item.href)
                                ? 'text-[#007B69] after:absolute after:inset-x-0 after:bottom-0 after:h-0.5 after:rounded-full after:bg-[#007B69]'
                                : 'text-[#3F514E] hover:text-[#006858]',
                        ]"
                    >
                        {{ item.label }}
                    </Link>
                </nav>

                <div class="flex items-center gap-2">
                    <a
                        v-if="!authSession.loggedIn"
                        :href="eventMeta.venueMapsUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        title="Buka lokasi di Google Maps"
                        class="inline-flex max-w-[145px] items-center gap-1.5 rounded-full bg-white/75 px-3 py-1.5 text-[11px] font-bold text-[#243532] shadow-2xs backdrop-blur-sm transition hover:bg-white hover:text-[#007B69] sm:max-w-none sm:px-3.5"
                    >
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-[#007B69]" />
                        <span class="truncate">{{ eventMeta.venueName }}</span>
                    </a>
                    <button
                        v-else
                        type="button"
                        :disabled="notifBusy"
                        @click="activateNavbarNotif"
                        :title="notifEnabled ? 'Klik untuk uji notifikasi & alarm suara' : 'Aktifkan notifikasi pesanan & tiket'"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-bold shadow-2xs backdrop-blur-sm transition active:scale-95 disabled:opacity-70 sm:px-3.5"
                        :class="
                            notifEnabled
                                ? 'bg-[#E6F4F0] text-[#006153] ring-1 ring-[#007B69]/25 hover:bg-[#D7EFE8]'
                                : 'bg-[#FAF3DF] text-[#9A6E14] ring-1 ring-[#DFBA62]/45 hover:bg-[#F5E9C4]'
                        "
                    >
                        <BellRing v-if="notifEnabled" class="h-3.5 w-3.5 shrink-0 text-[#007B69]" />
                        <Bell v-else class="h-3.5 w-3.5 shrink-0 text-[#B7841E]" />
                        <span>{{ notifBusy ? 'Mengaktifkan...' : notifEnabled ? 'Notif Aktif' : 'Aktifkan Notif' }}</span>
                    </button>

                    <!-- Logged-in Account Pill + Dropdown -->
                    <div v-if="authSession.loggedIn" ref="accountMenuRef" class="relative">
                        <button
                            type="button"
                            @click.stop="showAccountMenu = !showAccountMenu"
                            class="inline-flex max-w-[190px] cursor-pointer items-center gap-1.5 rounded-full bg-[#064E3B] px-3.5 py-1.5 text-xs font-bold text-white shadow-xs transition hover:bg-[#053D2F]"
                        >
                            <UserRound class="h-3.5 w-3.5 shrink-0 text-[#F2C24E]" />
                            <span class="truncate">{{ authSession.name }}</span>
                            <ChevronDown class="h-3.5 w-3.5 shrink-0 opacity-80" />
                        </button>

                        <div
                            v-if="showAccountMenu"
                            class="absolute right-0 mt-2 w-60 origin-top-right rounded-2xl bg-white p-2 shadow-[0_18px_48px_rgba(16,42,35,0.16)] ring-1 ring-black/[0.08]"
                        >
                            <div class="border-b border-[#F0EFEA] px-3 py-2">
                                <div class="truncate text-xs font-extrabold text-[#14201E]">{{ authSession.name }}</div>
                                <div class="truncate text-[11px] font-semibold text-[#007B69]">{{ authSession.roleLabel }}</div>
                            </div>
                            <div class="mt-1.5 space-y-1">
                                <Link
                                    :href="authSession.profileHref"
                                    @click="showAccountMenu = false"
                                    class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-[#14201E] transition hover:bg-[#EBF6F3] hover:text-[#005E50]"
                                >
                                    <Settings class="h-3.5 w-3.5 text-[#007B69]" />
                                    <span>Profil</span>
                                </Link>
                                <button
                                    type="button"
                                    @click="handleLogout"
                                    class="flex w-full cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-left text-xs font-bold text-rose-600 transition hover:bg-rose-50"
                                >
                                    <LogOut class="h-3.5 w-3.5" />
                                    <span>Logout / Keluar</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- On Login Pages -> Show Register Button -->
                    <Link
                        v-else-if="isLoginPage"
                        href="/register"
                        prefetch
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#007B69] px-5 py-1.5 text-xs font-bold text-white shadow-xs transition hover:bg-[#006153]"
                    >
                        <span>Register</span>
                    </Link>

                    <!-- Default Guest -> Show Login Role Selector Button -->
                    <Link
                        v-else
                        href="/masuk"
                        prefetch
                        class="inline-flex shrink-0 rounded-full bg-[#007B69] px-5 py-1.5 text-xs font-bold text-white shadow-xs transition hover:bg-[#006153]"
                    >
                        Login
                    </Link>
                </div>
            </div>
        </header>

        <!-- Floating Toast (Notification Activation & Flash Messages) -->
        <div
            v-if="notifToast"
            role="status"
            class="fixed right-4 top-[72px] z-50 flex max-w-sm items-start gap-2.5 rounded-2xl px-4 py-3 text-xs font-bold shadow-lg ring-1 backdrop-blur-md transition"
            :class="
                notifToast.tone === 'success'
                    ? 'bg-[#EBF6F3]/95 text-[#005E50] ring-[#007B69]/25'
                    : 'bg-[#FFF8EB]/95 text-[#9A4D10] ring-amber-300/80'
            "
        >
            <CheckCircle2 v-if="notifToast.tone === 'success'" class="mt-0.5 h-4 w-4 shrink-0 text-[#007B69]" />
            <TriangleAlert v-else class="mt-0.5 h-4 w-4 shrink-0 text-[#D97706]" />
            <div class="flex-1 leading-relaxed">{{ notifToast.text }}</div>
            <button
                type="button"
                @click="notifToast = null"
                class="cursor-pointer rounded-full px-1.5 py-0.5 text-[10px] font-extrabold opacity-70 hover:opacity-100"
                aria-label="Tutup notifikasi"
            >
                ✕
            </button>
        </div>

        <!-- Content Area Only: Shows Tailored Skeleton During Navigation -->
        <div class="relative z-10 min-h-[calc(100vh-140px)] w-full">

            <main
                v-if="isNavigating"
                aria-busy="true"
                aria-label="Memuat konten halaman"
                class="mx-auto min-h-[calc(100vh-140px)] w-full max-w-[1520px] animate-pulse px-4 pb-28 pt-6 sm:px-8 sm:pt-8 lg:px-14 lg:pb-16"
            >
                <!-- HOME CONTENT SKELETON -->
                <template v-if="routeVariant === 'home'">
                    <div class="mx-auto flex max-w-3xl flex-col items-center pt-6 text-center">
                        <div class="h-28 w-28 rounded-full bg-[#E3EDE9]" />
                        <div class="mt-5 h-7 w-72 rounded-full bg-[#E9E4D8] sm:w-96" />
                        <div class="mt-3 h-8 w-64 rounded-full bg-[#EEF3F1]" />
                        <div class="mt-5 h-12 w-full max-w-md rounded-full bg-[#F1F4F3]" />
                    </div>
                    <div class="mt-14 grid grid-cols-1 gap-6 md:grid-cols-3">
                        <div v-for="n in 3" :key="n" class="space-y-3">
                            <div class="aspect-[16/9] w-full rounded-2xl bg-[#EEF3F1]" />
                            <div class="h-4 w-2/3 rounded-full bg-[#E6ECEA]" />
                            <div class="h-3 w-1/2 rounded-full bg-[#F0F4F2]" />
                        </div>
                    </div>
                </template>

                <!-- SPONSOR CONTENT SKELETON -->
                <template v-else-if="routeVariant === 'sponsor'">
                    <div class="mx-auto flex max-w-2xl flex-col items-center text-center">
                        <div class="h-3 w-36 rounded-full bg-[#EFE7D4]" />
                        <div class="mt-3 h-9 w-80 rounded-full bg-[#E6ECEA] sm:w-[440px]" />
                        <div class="mt-3 h-4 w-full max-w-lg rounded-full bg-[#F1F4F3]" />
                    </div>

                    <div class="mt-12 text-center">
                        <div class="mx-auto h-3 w-28 rounded-full bg-[#EFE7D4]" />
                        <div class="mt-6 flex flex-wrap justify-center gap-10">
                            <div v-for="n in 2" :key="n" class="flex flex-col items-center gap-2.5">
                                <div class="h-20 w-44 rounded-2xl bg-[#EEF3F1]" />
                                <div class="h-3 w-28 rounded-full bg-[#F1F4F3]" />
                            </div>
                        </div>
                    </div>

                    <div class="mt-12 text-center">
                        <div class="mx-auto h-3 w-36 rounded-full bg-[#E9EEEC]" />
                        <div class="mx-auto mt-6 flex max-w-4xl flex-wrap justify-center gap-6">
                            <div v-for="n in 10" :key="n" class="h-14 w-24 rounded-xl bg-[#F0F4F2]" />
                        </div>
                    </div>

                    <div class="mt-14 grid grid-cols-1 gap-10 border-t border-[#F0EFEA] pt-10 lg:grid-cols-12">
                        <div class="space-y-4 lg:col-span-6">
                            <div class="h-6 w-64 rounded-full bg-[#E6ECEA]" />
                            <div class="h-4 w-full rounded-full bg-[#F1F4F3]" />
                            <div v-for="n in 3" :key="n" class="mt-4 flex gap-3">
                                <div class="h-10 w-10 rounded-xl bg-[#E6F4F1]" />
                                <div class="flex-1 space-y-2">
                                    <div class="h-4 w-44 rounded-full bg-[#E6ECEA]" />
                                    <div class="h-3 w-full rounded-full bg-[#F1F4F3]" />
                                </div>
                            </div>
                        </div>
                        <div class="lg:col-span-6">
                            <div class="h-80 rounded-3xl bg-[#F7F9F8] ring-1 ring-black/[0.04]" />
                        </div>
                    </div>
                </template>

                <!-- INFO BOOTH CONTENT SKELETON -->
                <template v-else-if="routeVariant === 'infobooth'">
                    <div class="border-b border-[#EFECE4] pb-6">
                        <div class="h-3 w-40 rounded-full bg-[#EFE7D4]" />
                        <div class="mt-3 h-9 w-80 rounded-full bg-[#E6ECEA] sm:w-[460px]" />
                        <div class="mt-3 h-4 w-full max-w-xl rounded-full bg-[#F1F4F3]" />
                    </div>
                    <div class="mt-7 grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <div v-for="n in 4" :key="n" class="h-24 rounded-2xl bg-[#F4F7F6]" />
                    </div>
                    <div class="mt-7 h-36 rounded-3xl bg-[#F6F9F8]" />
                    <div class="mt-7 grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <div v-for="n in 4" :key="n" class="h-56 rounded-2xl bg-[#F5F8F7]" />
                    </div>
                </template>

                <!-- BAZAR F&B CONTENT SKELETON -->
                <template v-else-if="routeVariant === 'bazar'">
                    <div class="flex flex-col justify-between gap-4 border-b border-[#EFECE4] pb-6 lg:flex-row lg:items-end">
                        <div>
                            <div class="h-3 w-32 rounded-full bg-[#F4DFDA]" />
                            <div class="mt-3 h-9 w-72 rounded-full bg-[#E6ECEA]" />
                            <div class="mt-3 h-4 w-96 rounded-full bg-[#F1F4F3]" />
                        </div>
                        <div class="h-11 w-full max-w-sm rounded-full bg-[#F1F4F3]" />
                    </div>
                    <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <div v-for="n in 4" :key="n" class="h-16 rounded-2xl bg-[#F6F8F7]" />
                    </div>
                    <div class="mt-8 grid grid-cols-1 gap-10 lg:grid-cols-12">
                        <div class="space-y-6 lg:col-span-8">
                            <div v-for="n in 3" :key="n" class="space-y-4">
                                <div class="h-14 w-full rounded-xl bg-[#F3F6F5]" />
                                <div class="ml-14 h-20 rounded-xl bg-[#F7F9F8]" />
                            </div>
                        </div>
                        <div class="lg:col-span-4">
                            <div class="h-72 rounded-3xl bg-[#F6F8F7]" />
                        </div>
                    </div>
                </template>

                <!-- LIPUTAN CONTENT SKELETON -->
                <template v-else-if="routeVariant === 'liputan'">
                    <div class="flex flex-col justify-between gap-4 border-b border-[#EFECE4] pb-6 lg:flex-row lg:items-end">
                        <div>
                            <div class="h-3 w-36 rounded-full bg-[#EFE7D4]" />
                            <div class="mt-3 h-9 w-80 rounded-full bg-[#E6ECEA]" />
                            <div class="mt-3 h-4 w-96 rounded-full bg-[#F1F4F3]" />
                        </div>
                        <div class="h-10 w-72 rounded-2xl bg-[#F3F5F4]" />
                    </div>
                    <div class="mt-8 grid grid-cols-1 items-center gap-8 lg:grid-cols-12">
                        <div class="aspect-[16/10] w-full rounded-3xl bg-[#EEF3F1] lg:col-span-7" />
                        <div class="space-y-3 lg:col-span-5">
                            <div class="h-3 w-32 rounded-full bg-[#EFE7D4]" />
                            <div class="h-7 w-full rounded-full bg-[#E6ECEA]" />
                            <div class="h-4 w-5/6 rounded-full bg-[#F1F4F3]" />
                            <div class="h-10 w-40 rounded-full bg-[#E6F4F1]" />
                        </div>
                    </div>
                    <div class="mt-12 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="n in 3" :key="n" class="space-y-3">
                            <div class="aspect-[16/10] w-full rounded-2xl bg-[#EEF3F1]" />
                            <div class="h-4 w-2/3 rounded-full bg-[#E6ECEA]" />
                            <div class="h-3 w-1/2 rounded-full bg-[#F1F4F3]" />
                        </div>
                    </div>
                </template>

                <!-- E-TICKET / FORM CONTENT SKELETON -->
                <template v-else>
                    <div class="border-b border-[#EFECE4] pb-6">
                        <div class="h-3 w-36 rounded-full bg-[#EFE7D4]" />
                        <div class="mt-3 h-9 w-80 rounded-full bg-[#E6ECEA]" />
                        <div class="mt-3 h-4 w-full max-w-lg rounded-full bg-[#F1F4F3]" />
                    </div>
                    <div class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-12">
                        <div class="space-y-4 lg:col-span-7">
                            <div v-for="n in 4" :key="n" class="h-24 rounded-2xl bg-[#F5F8F7]" />
                        </div>
                        <div class="lg:col-span-5">
                            <div class="h-80 rounded-3xl bg-[#F6F8F7]" />
                        </div>
                    </div>
                </template>
            </main>

            <slot v-else />
        </div>

        <!-- Seamless Footer -->
        <footer class="relative z-10 w-full border-t border-[#F0EFEA] px-4 pb-24 pt-8 text-center text-xs text-[#6E7C79] sm:px-8 lg:px-14 lg:pb-10">
            <div class="mx-auto flex w-full max-w-[1520px] flex-col items-center justify-between gap-4 sm:flex-row">
                <img src="/images/logo-saans-hijau.png" alt="SAANS — Sekolah Alam Anak Saleh" class="h-8 object-contain sm:h-9" />
                <div v-if="eventMeta.socialLinks.length > 0" class="flex flex-wrap items-center justify-center gap-4 text-[11px] font-semibold">
                    <a
                        v-for="soc in eventMeta.socialLinks"
                        :key="soc.platform"
                        :href="soc.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        :title="`${soc.platform}: ${soc.label}`"
                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[#4D5E5A] transition hover:bg-[#F3FAF8] hover:text-[#007B69]"
                    >
                        <SocialBrandIcon :platform="soc.platform" :label="soc.label" :url="soc.url" size-class="h-4 w-4 shrink-0" />
                        <span>{{ soc.label }}</span>
                    </a>
                </div>
                <span class="text-[11px]">{{ eventMeta.name }} · {{ eventMeta.tagline }}</span>
            </div>
        </footer>

        <!-- Mobile & Tablet App-Style Bottom Navigation Bar -->
        <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-[#ECECEC] bg-white/95 backdrop-blur-lg lg:hidden">
            <div class="grid grid-cols-6 py-1.5">
                <Link
                    :href="homeHref"
                    prefetch
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 py-1 transition',
                        isNavActive(homeHref) ? 'text-[#007B69]' : 'text-[#5E6A68] hover:text-[#007B69]',
                    ]"
                >
                    <div :class="isNavActive(homeHref) ? 'rounded-full bg-[#E6F4F1] px-2 py-0.5' : 'px-2 py-0.5'">
                        <Home class="h-4 w-4" />
                    </div>
                    <span class="text-[10px] font-semibold">Home</span>
                </Link>
                <Link
                    href="/e-ticket"
                    prefetch
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 py-1 transition',
                        isNavActive('/e-ticket') ? 'text-[#007B69]' : 'text-[#5E6A68] hover:text-[#007B69]',
                    ]"
                >
                    <div :class="isNavActive('/e-ticket') ? 'rounded-full bg-[#E6F4F1] px-2 py-0.5' : 'px-2 py-0.5'">
                        <ReceiptText class="h-4 w-4" />
                    </div>
                    <span class="text-[10px] font-semibold">Tiket</span>
                </Link>
                <Link
                    href="/bazar"
                    prefetch
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 py-1 transition',
                        isNavActive('/bazar') ? 'text-[#007B69]' : 'text-[#5E6A68] hover:text-[#007B69]',
                    ]"
                >
                    <div :class="isNavActive('/bazar') ? 'rounded-full bg-[#E6F4F1] px-2 py-0.5' : 'px-2 py-0.5'">
                        <UtensilsCrossed class="h-4 w-4" />
                    </div>
                    <span class="text-[10px] font-semibold">Bazar</span>
                </Link>
                <Link
                    href="/info-booth"
                    prefetch
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 py-1 transition',
                        isNavActive('/info-booth') ? 'text-[#007B69]' : 'text-[#5E6A68] hover:text-[#007B69]',
                    ]"
                >
                    <div :class="isNavActive('/info-booth') ? 'rounded-full bg-[#E6F4F1] px-2 py-0.5' : 'px-2 py-0.5'">
                        <LayoutGrid class="h-4 w-4" />
                    </div>
                    <span class="text-[10px] font-semibold">Booth</span>
                </Link>
                <Link
                    href="/liputan"
                    prefetch
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 py-1 transition',
                        isNavActive('/liputan') ? 'text-[#007B69]' : 'text-[#5E6A68] hover:text-[#007B69]',
                    ]"
                >
                    <div :class="isNavActive('/liputan') ? 'rounded-full bg-[#E6F4F1] px-2 py-0.5' : 'px-2 py-0.5'">
                        <Camera class="h-4 w-4" />
                    </div>
                    <span class="text-[10px] font-semibold">Liputan</span>
                </Link>
                <Link
                    v-if="authSession.loggedIn"
                    :href="authSession.portalHref"
                    class="flex flex-col items-center justify-center gap-0.5 py-1 text-[#007B69]"
                >
                    <div class="rounded-full bg-[#E6F4F1] px-2 py-0.5">
                        <LayoutDashboard class="h-4 w-4" />
                    </div>
                    <span class="max-w-[54px] truncate text-[10px] font-bold">{{ authSession.name.split(' ')[0] }}</span>
                </Link>
                <Link
                    v-else-if="isLoginPage"
                    href="/register"
                    prefetch
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 py-1 transition',
                        isNavActive('/register') ? 'text-[#007B69]' : 'text-[#5E6A68] hover:text-[#007B69]',
                    ]"
                >
                    <div class="px-2 py-0.5"><UserPlus class="h-4 w-4" /></div>
                    <span class="text-[10px] font-semibold">Register</span>
                </Link>
                <Link
                    v-else
                    href="/masuk"
                    prefetch
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 py-1 transition',
                        isNavActive('/masuk') ? 'text-[#007B69]' : 'text-[#5E6A68] hover:text-[#007B69]',
                    ]"
                >
                    <div :class="isNavActive('/masuk') ? 'rounded-full bg-[#E6F4F1] px-2 py-0.5' : 'px-2 py-0.5'">
                        <UserRound class="h-4 w-4" />
                    </div>
                    <span class="text-[10px] font-semibold">Login</span>
                </Link>
            </div>
        </nav>
    </div>
</template>
