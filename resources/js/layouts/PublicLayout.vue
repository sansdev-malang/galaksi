<script setup lang="ts">
import PwaInstallManager from '@/components/PwaInstallManager.vue';
import SocialBrandIcon from '@/components/SocialBrandIcon.vue';
import { playAlertChime, showBrowserNotification, subscribeToWebPush } from '@/lib/galaksiAudio';
import { openPwaInstallSheet, usePwaInstallState } from '@/lib/galaksiPwa';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Award,
    BellOff,
    BellRing,
    Camera,
    CheckCircle2,
    ChevronDown,
    Download,
    ExternalLink,
    Home,
    Info,
    KeyRound,
    LayoutDashboard,
    LayoutGrid,
    LogOut,
    MapPin,
    Menu,
    ReceiptText,
    Settings,
    Smartphone,
    Store,
    TriangleAlert,
    UserPlus,
    UserRound,
    UtensilsCrossed,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const { shouldShowPwaTriggers } = usePwaInstallState();

const notifMuted = ref(typeof window !== 'undefined' && window.localStorage.getItem('galaksi_notif_muted') === '1');
const browserNotifGranted = ref(typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted');
const notifBlocked = ref(typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'denied');
const notifEnabled = computed(() => browserNotifGranted.value && !notifMuted.value);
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
    notifMuted.value = false;
    if (typeof window !== 'undefined') {
        window.localStorage.removeItem('galaksi_notif_muted');
    }
    playAlertChime('navbar_test');

    try {
        const portalToken = page.props.auth?.buyer?.portal_token ?? null;
        const vapidKey = (page.props as { vapidPublicKey?: string | null }).vapidPublicKey ?? null;
        const res = await subscribeToWebPush(vapidKey, portalToken);
        browserNotifGranted.value = res.granted;
        notifBlocked.value =
            !res.granted &&
            res.reason !== 'unsupported' &&
            typeof window !== 'undefined' &&
            'Notification' in window &&
            Notification.permission === 'denied';

        if (res.reason === 'unsupported') {
            pushNotifToast('warn', 'Browser tidak mendukung pop-up notifikasi.');
            return;
        }
        if (!res.granted) {
            pushNotifToast('warn', 'Izin notifikasi diblokir browser. Izinkan notifikasi di ikon gembok/info pada address bar.');
            return;
        }

        showBrowserNotification('Notifikasi GALAKSI Aktif', 'Anda akan langsung mendapat pemberitahuan saat pesanan atau tiket diperbarui.');

        pushNotifToast(
            'success',
            res.subscribed ? 'Notifikasi aktif! Pemberitahuan uji telah dikirim.' : 'Notifikasi browser aktif! Pemberitahuan uji telah dikirim.',
        );
    } finally {
        notifBusy.value = false;
    }
}

function toggleNavbarNotif() {
    if (notifBusy.value) return;
    if (notifEnabled.value) {
        notifMuted.value = true;
        if (typeof window !== 'undefined') {
            window.localStorage.setItem('galaksi_notif_muted', '1');
        }
        pushNotifToast('warn', 'Notifikasi dinonaktifkan. Ketuk kembali kapan saja untuk mengaktifkan.');
        return;
    }

    void activateNavbarNotif();
}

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
    if (moreMenuRef.value && !moreMenuRef.value.contains(e.target as Node)) {
        showMoreMenu.value = false;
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
            showMoreMenu.value = false;
            showMobileSheet.value = false;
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
const showMoreMenu = ref(false);
const showMobileSheet = ref(false);
const accountMenuRef = ref<HTMLElement | null>(null);
const moreMenuRef = ref<HTMLElement | null>(null);

const activePath = computed(() => {
    if (isNavigating.value) return targetPath.value;
    return normalizePath(page.url || '/');
});

const isLoginPage = computed(
    () =>
        activePath.value === '/masuk' || activePath.value === '/login' || activePath.value === '/parent/login' || activePath.value === '/buyer/login',
);
const isAuthFocusedPage = computed(
    () =>
        isLoginPage.value ||
        activePath.value === '/register' ||
        activePath.value === '/forgot-password' ||
        activePath.value.startsWith('/reset-password'),
);

const authSession = computed(() => {
    const props = page.props as {
        auth?: {
            user?: { id: number; name: string; email?: string; role_label?: string } | null;
            parentFamily?: { id: number; parent_name: string; kk_number: string } | null;
            buyer?: { id: number; name: string; phone: string; portal_token: string } | null;
        };
    };
    const staffUser = props.auth?.user as { id: number; name: string; email?: string; role?: string; role_label?: string } | null;
    const parentFamily = props.auth?.parentFamily ?? null;
    const buyer = props.auth?.buyer ?? null;

    if (staffUser && staffUser.role !== 'buyer') {
        return {
            loggedIn: true,
            isParent: false,
            isStaff: true,
            name: staffUser.name,
            roleLabel: staffUser.role_label || 'Panitia / Operator',
            portalHref: '/dashboard',
            profileHref: '/settings/profile',
            logoutUrl: '/logout',
        };
    }

    if (staffUser?.role === 'buyer') {
        return {
            loggedIn: true,
            isParent: Boolean(parentFamily),
            isStaff: false,
            name: staffUser.name || buyer?.name || 'Pengunjung',
            roleLabel: parentFamily ? `Wali Murid · KK ${parentFamily.kk_number}` : 'Pengunjung & Akun Umum',
            portalHref: buyer?.portal_token ? `/my/${buyer.portal_token}` : parentFamily ? '/parent/dashboard' : '/dashboard',
            profileHref: '/profil',
            logoutUrl: '/logout',
        };
    }

    if (parentFamily) {
        return {
            loggedIn: true,
            isParent: true,
            isStaff: false,
            name: parentFamily.parent_name,
            roleLabel: `Wali Murid · KK ${parentFamily.kk_number}`,
            portalHref: '/parent/dashboard',
            profileHref: '/profil',
            logoutUrl: '/parent/logout',
        };
    }

    if (buyer) {
        return {
            loggedIn: true,
            isParent: false,
            isStaff: false,
            name: buyer.name || 'Pengunjung',
            roleLabel: 'Pembeli Tiket / Akun Umum',
            portalHref: buyer.portal_token ? `/my/${buyer.portal_token}` : '/dashboard',
            profileHref: '/profil',
            logoutUrl: '/buyer/logout',
        };
    }

    return {
        loggedIn: false,
        isParent: false,
        isStaff: false,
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
            visibility?: {
                disabled_behavior?: 'redirect_home' | 'coming_soon';
                pages?: Record<string, boolean>;
                home_sections?: Record<string, boolean>;
            };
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

const publicVisibility = computed(() => {
    const raw =
        (
            page.props.publicShell as {
                visibility?: {
                    disabled_behavior?: 'redirect_home' | 'coming_soon';
                    pages?: Record<string, boolean>;
                    home_sections?: Record<string, boolean>;
                };
            } | null
        )?.visibility ?? props.publicShell?.visibility;

    return {
        disabled_behavior: raw?.disabled_behavior || 'redirect_home',
        pages: {
            eticket: raw?.pages?.eticket ?? true,
            bazar: raw?.pages?.bazar ?? true,
            info_booth: raw?.pages?.info_booth ?? true,
            informasi: raw?.pages?.informasi ?? true,
            sponsor: raw?.pages?.sponsor ?? true,
            liputan: raw?.pages?.liputan ?? true,
            parent_portal: raw?.pages?.parent_portal ?? true,
        },
        home_sections: {
            countdown: raw?.home_sections?.countdown ?? true,
            ticket_lookup: raw?.home_sections?.ticket_lookup ?? true,
            parent_banner: raw?.home_sections?.parent_banner ?? true,
            info_cards: raw?.home_sections?.info_cards ?? true,
            rundown: raw?.home_sections?.rundown ?? true,
            tiers: raw?.home_sections?.tiers ?? true,
            venue_guides: raw?.home_sections?.venue_guides ?? true,
            bazar_showcase: raw?.home_sections?.bazar_showcase ?? true,
            sponsors: raw?.home_sections?.sponsors ?? true,
        },
    };
});

const homeHref = computed(() => (authSession.value.loggedIn ? authSession.value.portalHref : '/'));

const navItems = computed(() => {
    const pages = publicVisibility.value.pages;

    if (authSession.value.loggedIn) {
        return [
            { label: 'Home Portal', href: homeHref.value, visible: true },
            { label: 'e-Ticket', href: '/e-ticket', visible: pages.eticket },
            {
                label: 'Klaim & VVIP',
                href: '/parent/dashboard',
                visible: authSession.value.isParent && pages.parent_portal && homeHref.value !== '/parent/dashboard',
            },
            { label: 'Bazar F&B', href: '/bazar', visible: pages.bazar },
            { label: 'Info Acara', href: '/informasi', visible: pages.informasi },
        ].filter((item) => item.visible);
    }

    return [
        { label: 'Home', href: '/', visible: true },
        { label: 'e-Ticket', href: '/e-ticket', visible: pages.eticket },
        { label: 'Bazar F&B', href: '/bazar', visible: pages.bazar },
        { label: 'Info Booth', href: '/info-booth', visible: pages.info_booth },
        { label: 'Sponsor', href: '/sponsor', visible: pages.sponsor },
        { label: 'Liputan', href: '/liputan', visible: pages.liputan },
    ].filter((item) => item.visible);
});

const secondaryPublicLinks = computed(() => {
    const pages = publicVisibility.value.pages;
    return [
        { label: 'Beranda Publik', href: '/', visible: true },
        { label: 'Info Booth & Tenant', href: '/info-booth', visible: pages.info_booth },
        { label: 'Sponsor & Mitra', href: '/sponsor', visible: pages.sponsor },
        { label: 'Liputan & Live', href: '/liputan', visible: pages.liputan },
    ].filter((item) => item.visible);
});

const loggedInMobileFourthTab = computed<'parent' | 'info' | 'profile' | 'none'>(() => {
    if (!authSession.value.loggedIn) return 'none';
    const pages = publicVisibility.value.pages;
    if (authSession.value.isParent && pages.parent_portal && homeHref.value !== '/parent/dashboard') {
        return 'parent';
    }
    if (pages.informasi) return 'info';
    return 'profile';
});

const bottomNavGridClass = computed(() => {
    const pages = publicVisibility.value.pages;
    const fourthVisible = authSession.value.loggedIn ? loggedInMobileFourthTab.value !== 'none' : pages.info_booth;
    const count = 2 + (pages.eticket ? 1 : 0) + (pages.bazar ? 1 : 0) + (fourthVisible ? 1 : 0);

    switch (count) {
        case 2:
            return 'grid-cols-2';
        case 3:
            return 'grid-cols-3';
        case 4:
            return 'grid-cols-4';
        default:
            return 'grid-cols-5';
    }
});

function isNavActive(href: string): boolean {
    if (href === homeHref.value && authSession.value.loggedIn) {
        const portalPath = normalizePath(homeHref.value);
        if (portalPath === '/parent/dashboard') {
            return activePath.value === '/parent/dashboard';
        }
        return activePath.value === portalPath || activePath.value.startsWith('/my/');
    }
    if (href === '/') return activePath.value === '/';
    if (href === '/e-ticket') return activePath.value === '/e-ticket' || activePath.value === '/tickets/public';
    if (href === '/parent/dashboard') return activePath.value === '/parent/dashboard' || activePath.value === '/parent/vvip';
    if (href === '/informasi') return activePath.value === '/informasi' || activePath.value.startsWith('/informasi/');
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

const mobileHeaderMeta = computed<{ showBack: boolean; title: string; subtitle: string }>(() => {
    const p = activePath.value;
    if (p === '/') {
        return {
            showBack: false,
            title: eventMeta.value.name,
            subtitle: eventMeta.value.organizerName,
        };
    }
    if (p.startsWith('/my/')) {
        return {
            showBack: false,
            title: authSession.value.isParent ? 'Portal Wali Murid' : 'Portal Pengunjung',
            subtitle: authSession.value.name || 'e-Ticket & Pesanan',
        };
    }
    if (p === '/parent/dashboard') {
        return {
            showBack: false,
            title: 'Portal Wali Murid',
            subtitle: authSession.value.name || 'Keluarga SAANS',
        };
    }
    if (p === '/e-ticket' || p === '/tickets/public') {
        return {
            showBack: false,
            title: 'e-Ticket',
            subtitle: 'Pesan & Cek Gate Pass QR',
        };
    }
    if (p === '/bazar') {
        return {
            showBack: false,
            title: 'Bazar Kuliner',
            subtitle: 'Pesan Antar via Hub Utama',
        };
    }
    if (p === '/info-booth' || p === '/daftar-tenant') {
        return {
            showBack: p === '/daftar-tenant',
            title: p === '/daftar-tenant' ? 'Daftar Tenant' : 'Info Booth',
            subtitle: 'Kemitraan & Daftar Booth',
        };
    }
    if (p === '/liputan') {
        return {
            showBack: false,
            title: 'Liputan & Live',
            subtitle: 'Galeri & Siaran Langsung',
        };
    }
    if (p === '/sponsor') {
        return {
            showBack: false,
            title: 'Sponsor & Mitra',
            subtitle: 'Dukungan & Kolaborasi',
        };
    }
    if (p === '/parent/vvip') {
        return {
            showBack: true,
            title: 'Denah Kursi VVIP',
            subtitle: 'Pilih 2 Kursi Baris Depan',
        };
    }
    if (p === '/profil') {
        return {
            showBack: true,
            title: 'Profil Akun',
            subtitle: authSession.value.roleLabel || 'Pengaturan Akun',
        };
    }
    if (p === '/masuk') {
        return {
            showBack: true,
            title: 'Login',
            subtitle: 'Pengunjung & Wali Murid SAANS',
        };
    }
    if (p === '/login') {
        return {
            showBack: true,
            title: 'Login Petugas & Panitia',
            subtitle: 'Akses Portal Operasional',
        };
    }
    if (p === '/buyer/login') {
        return {
            showBack: true,
            title: 'Login Pengunjung',
            subtitle: 'Cek Tiket atau Akun Umum',
        };
    }
    if (p === '/parent/login') {
        return {
            showBack: true,
            title: 'Login Wali Murid',
            subtitle: 'Masuk dengan Nomor KK',
        };
    }
    if (p === '/register') {
        return {
            showBack: true,
            title: 'Daftar Akun',
            subtitle: 'Buat Akun Pengunjung',
        };
    }
    if (p === '/forgot-password') {
        return {
            showBack: true,
            title: 'Lupa Kata Sandi',
            subtitle: 'Pemulihan via WhatsApp & Email',
        };
    }
    if (p.startsWith('/reset-password')) {
        return {
            showBack: true,
            title: 'Atur Ulang Sandi',
            subtitle: 'Buat Kata Sandi Baru',
        };
    }
    if (p.startsWith('/payments/')) {
        return {
            showBack: true,
            title: 'Pembayaran QRIS',
            subtitle: 'Checkout Otomatis & Instan',
        };
    }

    return {
        showBack: true,
        title: eventMeta.value.name,
        subtitle: eventMeta.value.organizerName,
    };
});

function goMobileBack() {
    if (typeof window !== 'undefined' && window.history.length > 1) {
        window.history.back();
        return;
    }
    router.visit(homeHref.value);
}
</script>

<template>
    <PwaInstallManager :app-name="eventMeta.name" />
    <div
        :class="[
            'galaksi-public-shell relative w-full overflow-x-clip bg-[#f3f6f4] text-[#14201E] selection:bg-[#007B69]/15 selection:text-[#005E50] lg:bg-white',
            isAuthFocusedPage ? 'flex min-h-dvh flex-col' : 'min-h-screen',
        ]"
    >
        <!-- Continuous Soft Atmospheric Top Glow (Desktop Editorial Canvas Only) -->
        <div
            class="pointer-events-none absolute inset-x-0 top-0 hidden h-[680px] bg-gradient-to-b from-[#EAF5F2] via-[#FBF7EE]/85 to-white lg:block"
        />
        <div
            class="pointer-events-none absolute -top-24 left-1/4 hidden h-[360px] w-[500px] rounded-full bg-[radial-gradient(closest-side,rgba(212,160,36,0.15),transparent_75%)] lg:block"
        />
        <div
            class="pointer-events-none absolute right-[-6%] top-0 hidden h-[400px] w-[440px] rounded-full bg-[radial-gradient(closest-side,rgba(0,123,105,0.09),transparent_75%)] lg:block"
        />

        <!-- NATIVE TOP APP BAR (Mobile & Tablet < 1024px) -->
        <header
            class="sticky top-0 z-40 flex h-14 w-full items-center justify-between gap-3 border-b border-slate-200/70 bg-white/95 px-4 backdrop-blur-md lg:hidden"
        >
            <div class="flex min-w-0 items-center gap-2.5">
                <button
                    v-if="mobileHeaderMeta.showBack"
                    type="button"
                    @click="goMobileBack"
                    aria-label="Kembali"
                    class="-ml-1 flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-700 transition-all hover:bg-slate-100 active:scale-90"
                >
                    <ArrowLeft class="h-5 w-5" />
                </button>
                <Link v-else :href="homeHref" prefetch class="flex shrink-0 items-center justify-center">
                    <img
                        src="/images/logo-galaksi.webp"
                        alt="Logo GALAKSI"
                        width="32"
                        height="32"
                        decoding="async"
                        fetchpriority="high"
                        class="h-8 w-8 shrink-0 object-contain"
                    />
                </Link>

                <div class="min-w-0 leading-tight">
                    <div
                        class="truncate bg-gradient-to-r from-[#005E50] via-[#007B69] to-teal-700 bg-clip-text text-[15.5px] font-extrabold tracking-tight text-transparent"
                    >
                        {{ mobileHeaderMeta.title }}
                    </div>
                    <p class="truncate text-[11px] font-medium text-slate-500">
                        {{ mobileHeaderMeta.subtitle }}
                    </p>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-1.5">
                <a
                    v-if="!authSession.loggedIn"
                    :href="eventMeta.venueMapsUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    title="Lokasi Venue di Google Maps"
                    aria-label="Lokasi Venue di Google Maps"
                    class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-100/90 text-[#007B69] transition-transform active:scale-90"
                >
                    <MapPin class="h-[18px] w-[18px]" />
                </a>
                <button
                    v-else
                    type="button"
                    :disabled="notifBusy"
                    @click="toggleNavbarNotif"
                    :title="notifEnabled ? 'Notifikasi Aktif (Ketuk untuk nonaktifkan)' : 'Aktifkan Notifikasi'"
                    aria-label="Notifikasi"
                    :class="[
                        'relative flex h-9 w-9 cursor-pointer items-center justify-center rounded-full transition-all active:scale-90 disabled:opacity-60',
                        notifEnabled ? 'bg-[#E6F4F0] text-[#007B69] ring-1 ring-[#007B69]/30' : 'bg-slate-100/90 text-slate-500',
                    ]"
                >
                    <BellRing v-if="notifEnabled" class="h-[18px] w-[18px] text-[#007B69]" />
                    <BellOff v-else class="h-[18px] w-[18px] text-slate-500" />
                    <span v-if="notifEnabled" class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-emerald-500 ring-2 ring-white" />
                </button>

                <button
                    v-if="authSession.loggedIn"
                    type="button"
                    @click="showMobileSheet = true"
                    aria-label="Akun &amp; Menu"
                    class="shadow-xs flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-[#064E3B] text-[#F2C24E] transition-transform active:scale-90"
                >
                    <UserRound class="h-[18px] w-[18px]" />
                </button>
                <Link
                    v-else-if="isLoginPage"
                    href="/register"
                    prefetch
                    aria-label="Daftar Akun"
                    class="inline-flex h-9 items-center rounded-full bg-[#007B69] px-3.5 text-xs font-extrabold text-white transition-transform active:scale-95"
                >
                    Daftar
                </Link>
                <Link
                    v-else
                    href="/masuk"
                    prefetch
                    aria-label="Masuk Akun"
                    class="inline-flex h-9 items-center gap-1.5 rounded-full bg-[#007B69] px-3.5 text-xs font-extrabold text-white transition-transform active:scale-95"
                >
                    <UserRound class="h-3.5 w-3.5" />
                    <span>Masuk</span>
                </Link>
            </div>
        </header>

        <!-- Persistent Desktop Header (>= 1024px) -->
        <header
            :class="[
                'sticky top-0 z-40 hidden w-full transition-colors duration-200 lg:block',
                isScrolled ? 'border-b border-black/[0.05] bg-white/90 shadow-[0_4px_24px_rgba(0,0,0,0.04)] backdrop-blur-xl' : 'bg-transparent',
            ]"
        >
            <div class="mx-auto flex w-full max-w-[1520px] items-center justify-between gap-4 px-14 py-3.5">
                <Link :href="homeHref" prefetch class="flex min-w-0 items-center gap-3">
                    <img
                        src="/images/logo-galaksi.webp"
                        alt="Logo GALAKSI"
                        width="40"
                        height="40"
                        decoding="async"
                        fetchpriority="high"
                        class="h-10 w-10 shrink-0 object-contain"
                    />
                    <div class="min-w-0">
                        <div class="truncate text-lg font-extrabold tracking-tight text-[#005E50]">{{ eventMeta.name }}</div>
                        <div class="truncate text-[10px] font-bold uppercase tracking-[0.14em] text-[#9A701B]">
                            {{ eventMeta.organizerName }}
                        </div>
                    </div>
                </Link>

                <nav class="flex items-center gap-7 text-[13px] font-semibold text-[#3F514E]">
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

                    <div v-if="authSession.loggedIn" ref="moreMenuRef" class="relative">
                        <button
                            type="button"
                            @click.stop="showMoreMenu = !showMoreMenu"
                            :class="[
                                'relative flex cursor-pointer items-center gap-1 py-1 transition-colors',
                                secondaryPublicLinks.some((s) => isNavActive(s.href))
                                    ? 'text-[#007B69]'
                                    : 'text-[#3F514E] hover:text-[#006858]',
                            ]"
                        >
                            <span>Publik &amp; Info</span>
                            <ChevronDown class="h-3.5 w-3.5 opacity-75" />
                        </button>
                        <div
                            v-if="showMoreMenu"
                            class="absolute left-0 mt-2 w-48 origin-top-left rounded-2xl bg-white p-1.5 shadow-[0_18px_48px_rgba(16,42,35,0.14)] ring-1 ring-black/[0.08]"
                        >
                            <Link
                                v-for="sec in secondaryPublicLinks"
                                :key="sec.href"
                                :href="sec.href"
                                @click="showMoreMenu = false"
                                :class="[
                                    'flex items-center justify-between rounded-xl px-3 py-2 text-xs font-bold transition',
                                    isNavActive(sec.href)
                                        ? 'bg-[#EBF6F3] text-[#005E50]'
                                        : 'text-[#14201E] hover:bg-[#FAFBF9] hover:text-[#005E50]',
                                ]"
                            >
                                <span>{{ sec.label }}</span>
                            </Link>
                        </div>
                    </div>
                </nav>

                <div class="flex shrink-0 items-center gap-2">
                    <a
                        v-if="!authSession.loggedIn"
                        :href="eventMeta.venueMapsUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        title="Buka lokasi di Google Maps"
                        class="shadow-2xs inline-flex items-center gap-1.5 rounded-full bg-white/90 px-3.5 py-1.5 text-[11px] font-bold text-[#243532] ring-1 ring-black/[0.06] backdrop-blur-sm transition hover:bg-white hover:text-[#007B69]"
                    >
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-[#007B69]" />
                        <span>{{ eventMeta.venueName }}</span>
                    </a>
                    <button
                        v-else
                        type="button"
                        :disabled="notifBusy"
                        @click="toggleNavbarNotif"
                        :title="notifEnabled ? 'Klik untuk nonaktifkan notifikasi' : 'Aktifkan notifikasi pesanan & tiket'"
                        class="shadow-2xs inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3.5 py-1.5 text-[11px] font-bold backdrop-blur-sm transition disabled:opacity-70"
                        :class="
                            notifEnabled
                                ? 'bg-[#007B69] text-white ring-1 ring-[#006153] hover:bg-[#006153]'
                                : 'bg-slate-100 text-slate-600 ring-1 ring-slate-200 hover:bg-slate-200/80'
                        "
                    >
                        <BellRing v-if="notifEnabled" class="h-3.5 w-3.5 shrink-0 text-[#F2C24E]" />
                        <BellOff v-else class="h-3.5 w-3.5 shrink-0 text-slate-400" />
                        <span>{{ notifBusy ? 'Mengaktifkan...' : notifEnabled ? 'Notifikasi Aktif' : 'Notifikasi Mati' }}</span>
                    </button>

                    <!-- Logged-in Account Pill + Dropdown -->
                    <div v-if="authSession.loggedIn" ref="accountMenuRef" class="relative">
                        <button
                            type="button"
                            @click.stop="showAccountMenu = !showAccountMenu"
                            class="shadow-xs inline-flex max-w-[190px] cursor-pointer items-center gap-1.5 rounded-full bg-[#064E3B] px-3.5 py-1.5 text-xs font-bold text-white transition hover:bg-[#053D2F]"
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
                                    :href="authSession.portalHref"
                                    @click="showAccountMenu = false"
                                    class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-[#14201E] transition hover:bg-[#EBF6F3] hover:text-[#005E50]"
                                >
                                    <LayoutDashboard class="h-3.5 w-3.5 text-[#007B69]" />
                                    <span>Home Portal</span>
                                </Link>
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
                                    <span>Logout</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- On Login Pages -> Show Register Button -->
                    <Link
                        v-else-if="isLoginPage"
                        href="/register"
                        prefetch
                        class="shadow-xs inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#007B69] px-5 py-1.5 text-xs font-bold text-white transition hover:bg-[#006153]"
                    >
                        <span>Register</span>
                    </Link>

                    <!-- Default Guest -> Show Login Role Selector Button -->
                    <Link
                        v-else
                        href="/masuk"
                        prefetch
                        class="shadow-xs inline-flex shrink-0 rounded-full bg-[#007B69] px-5 py-1.5 text-xs font-bold text-white transition hover:bg-[#006153]"
                    >
                        Login
                    </Link>
                </div>
            </div>
        </header>

        <!-- Floating Toast (Notification Activation & Flash Messages) -->
        <Teleport to="body">
            <div
                v-if="notifToast"
                role="status"
                class="fixed inset-x-4 top-[64px] z-[90] flex items-start gap-2.5 rounded-2xl px-4 py-3 text-xs font-bold shadow-lg ring-1 backdrop-blur-md transition sm:inset-x-auto sm:right-4 sm:top-[72px] sm:w-full sm:max-w-sm"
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
        </Teleport>

        <!-- Content Area Only: Shows Tailored Skeleton During Navigation -->
        <div
            :class="[
                'relative z-10 w-full',
                isAuthFocusedPage ? 'flex flex-1 flex-col justify-center' : 'min-h-[calc(100vh-140px)]',
            ]"
        >
            <!-- Mobile Play-Store Style Skeleton (< 1024px) -->
            <main
                v-if="isNavigating"
                aria-busy="true"
                aria-label="Memuat konten halaman"
                class="galaksi-app-enter mx-auto max-w-xl space-y-4 p-4 pb-24 lg:hidden"
            >
                <div class="h-36 w-full animate-pulse rounded-3xl bg-[#007B69]/15" />
                <div class="grid animate-pulse grid-cols-2 gap-3">
                    <div class="h-24 rounded-3xl border border-slate-200/70 bg-white" />
                    <div class="h-24 rounded-3xl border border-slate-200/70 bg-white" />
                </div>
                <div class="flex animate-pulse gap-2 overflow-hidden">
                    <div class="h-8 w-20 shrink-0 rounded-full bg-white" />
                    <div class="h-8 w-24 shrink-0 rounded-full bg-white" />
                    <div class="h-8 w-16 shrink-0 rounded-full bg-white" />
                    <div class="h-8 w-24 shrink-0 rounded-full bg-white" />
                </div>
                <div class="animate-pulse space-y-2.5">
                    <div v-for="n in 4" :key="n" class="flex items-center gap-3.5 rounded-2xl border border-slate-200/70 bg-white p-4">
                        <div class="h-11 w-11 shrink-0 rounded-2xl bg-[#EEF3F1]" />
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="h-3.5 w-3/4 rounded-full bg-[#E6ECEA]" />
                            <div class="h-2.5 w-1/2 rounded-full bg-[#F1F4F3]" />
                        </div>
                    </div>
                </div>
            </main>

            <!-- Desktop Tailored Skeleton (>= 1024px) -->
            <main
                v-if="isNavigating"
                aria-busy="true"
                aria-label="Memuat konten halaman"
                class="mx-auto hidden min-h-[calc(100vh-140px)] w-full max-w-[1520px] animate-pulse px-14 pb-16 pt-8 lg:block"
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

            <div v-else :class="['galaksi-app-enter', isAuthFocusedPage ? 'flex flex-1 flex-col justify-center' : '']">
                <slot />
            </div>
        </div>

        <!-- Seamless Footer (Desktop Web Only — Mobile uses App Menu Sheet) -->
        <footer
            :class="[
                'relative z-10 hidden w-full border-t border-[#F0EFEA] px-14 text-center text-xs text-[#6E7C79] lg:block',
                isAuthFocusedPage ? 'py-4' : 'pb-10 pt-8',
            ]"
        >
            <div class="mx-auto flex w-full max-w-[1520px] flex-col items-center justify-between gap-4 sm:flex-row">
                <img src="/images/logo-saans-hijau.png" alt="SAANS — Sekolah Alam Anak Saleh" class="h-8 object-contain sm:h-9" />
                <div v-if="eventMeta.socialLinks.length > 0" class="flex flex-wrap items-center justify-center gap-3 text-[11px] font-semibold">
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

        <!-- Mobile & Tablet Slide-Up "Menu Lainnya" Bottom Sheet -->
        <Teleport to="body">
            <div
                v-if="showMobileSheet"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 lg:hidden"
                @click.self="showMobileSheet = false"
            >
                <div
                    class="galaksi-sheet-enter max-h-[86dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white px-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-3 text-[#14201E] shadow-2xl"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#DCE3E0]" />

                    <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-3.5">
                        <div class="flex items-center gap-2.5">
                            <img
                                src="/images/logo-galaksi.webp"
                                alt="GALAKSI"
                                width="32"
                                height="32"
                                decoding="async"
                                class="h-8 w-8 object-contain"
                            />
                            <div>
                                <div class="text-sm font-extrabold text-[#005E50]">{{ eventMeta.name }}</div>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-[#9A701B]">{{ eventMeta.organizerName }}</div>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="showMobileSheet = false"
                            aria-label="Tutup menu"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-[#4D5E5A] active:scale-95"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <!-- Account Status / Quick Auth Card -->
                    <div v-if="authSession.loggedIn" class="mt-4 rounded-2xl bg-[#EBF6F3] p-4 ring-1 ring-[#007B69]/15">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="truncate text-sm font-extrabold text-[#005E50]">{{ authSession.name }}</div>
                                <div class="truncate text-[11px] font-semibold text-[#3F514E]">{{ authSession.roleLabel }}</div>
                            </div>
                            <Link
                                :href="authSession.portalHref"
                                @click="showMobileSheet = false"
                                class="shrink-0 rounded-full bg-[#064E3B] px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] active:scale-95"
                            >
                                Buka Portal
                            </Link>
                        </div>
                        <div class="mt-3 grid grid-cols-3 gap-2">
                            <Link
                                :href="authSession.profileHref"
                                @click="showMobileSheet = false"
                                class="flex items-center justify-center gap-1.5 rounded-xl bg-white py-2 text-[11px] font-bold text-[#14201E] ring-1 ring-black/[0.06] active:scale-95"
                            >
                                <Settings class="h-3.5 w-3.5 text-[#007B69]" />
                                <span>Profil</span>
                            </Link>
                            <button
                                type="button"
                                @click="toggleNavbarNotif"
                                :class="[
                                    'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl py-2 text-[11px] font-bold ring-1 transition active:scale-95',
                                    notifEnabled ? 'bg-[#007B69] text-white ring-[#006153]' : 'bg-white text-slate-600 ring-black/[0.06]',
                                ]"
                            >
                                <BellRing v-if="notifEnabled" class="h-3.5 w-3.5 text-[#F2C24E]" />
                                <BellOff v-else class="h-3.5 w-3.5 text-slate-400" />
                                <span>{{ notifEnabled ? 'Notif ON' : 'Notif OFF' }}</span>
                            </button>
                            <button
                                type="button"
                                @click="handleLogout"
                                class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-rose-50 py-2 text-[11px] font-bold text-rose-600 ring-1 ring-rose-200/70 active:scale-95"
                            >
                                <LogOut class="h-3.5 w-3.5" />
                                <span>Logout</span>
                            </button>
                        </div>
                    </div>

                    <div v-else class="mt-4 rounded-2xl bg-[#FAF8F1] p-4 ring-1 ring-[#EAE3CE]">
                        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">Akses Akun GALAKSI</div>
                        <p class="mt-1 text-[11px] text-[#5C6B68]">1 pintu masuk untuk Pengunjung Umum &amp; Wali Murid SAANS (PAUD, SD, SMP).</p>
                        <div class="mt-2.5 grid grid-cols-2 gap-2">
                            <Link
                                href="/masuk"
                                @click="showMobileSheet = false"
                                class="flex items-center justify-center gap-1.5 rounded-xl bg-[#007B69] py-2.5 text-xs font-extrabold text-white active:scale-95"
                            >
                                <UserRound class="h-3.5 w-3.5" />
                                <span>Login</span>
                            </Link>
                            <Link
                                href="/register"
                                @click="showMobileSheet = false"
                                class="flex items-center justify-center gap-1.5 rounded-xl bg-white py-2.5 text-xs font-extrabold text-[#005E50] ring-1 ring-[#007B69]/25 active:scale-95"
                            >
                                <UserPlus class="h-3.5 w-3.5" />
                                <span>Daftar Akun</span>
                            </Link>
                        </div>
                    </div>

                    <!-- Explore Menus Grid -->
                    <div class="mt-4">
                        <div class="mb-2 text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#7D8A87]">
                            {{ authSession.loggedIn ? 'Halaman Acara & Informasi' : 'Semua Menu Acara' }}
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <Link
                                v-if="authSession.loggedIn"
                                href="/"
                                @click="showMobileSheet = false"
                                :class="[
                                    'flex items-center gap-3 rounded-2xl p-3.5 ring-1 transition active:scale-95',
                                    activePath === '/' ? 'bg-[#EBF6F3] ring-[#007B69]/35' : 'bg-[#FAFBF9] ring-black/[0.06]',
                                ]"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                                    <Home class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Beranda Publik</div>
                                    <div class="truncate text-[10px] text-[#60706D]">Rundown &amp; Acara</div>
                                </div>
                            </Link>

                            <Link
                                v-if="authSession.loggedIn && authSession.isParent && publicVisibility.pages.parent_portal && homeHref !== '/parent/dashboard'"
                                href="/parent/dashboard"
                                @click="showMobileSheet = false"
                                :class="[
                                    'flex items-center gap-3 rounded-2xl p-3.5 ring-1 transition active:scale-95',
                                    isNavActive('/parent/dashboard') ? 'bg-[#EBF6F3] ring-[#007B69]/35' : 'bg-[#FAFBF9] ring-black/[0.06]',
                                ]"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#FAF3DF] text-[#9A6E14]">
                                    <KeyRound class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Klaim &amp; VVIP</div>
                                    <div class="truncate text-[10px] text-[#60706D]">Gratis &amp; Kursi</div>
                                </div>
                            </Link>

                            <Link
                                v-if="publicVisibility.pages.informasi"
                                href="/informasi"
                                @click="showMobileSheet = false"
                                :class="[
                                    'flex items-center gap-3 rounded-2xl p-3.5 ring-1 transition active:scale-95',
                                    activePath.startsWith('/informasi') ? 'bg-[#EBF6F3] ring-[#007B69]/35' : 'bg-[#FAFBF9] ring-black/[0.06]',
                                ]"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                                    <LayoutGrid class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Info Acara</div>
                                    <div class="truncate text-[10px] text-[#60706D]">Venue &amp; Zona</div>
                                </div>
                            </Link>

                            <Link
                                v-if="publicVisibility.pages.liputan"
                                href="/liputan"
                                @click="showMobileSheet = false"
                                :class="[
                                    'flex items-center gap-3 rounded-2xl p-3.5 ring-1 transition active:scale-95',
                                    isNavActive('/liputan') ? 'bg-[#EBF6F3] ring-[#007B69]/35' : 'bg-[#FAFBF9] ring-black/[0.06]',
                                ]"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#E6F4F1] text-[#007B69]">
                                    <Camera class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Liputan</div>
                                    <div class="truncate text-[10px] text-[#60706D]">Live &amp; Galeri</div>
                                </div>
                            </Link>

                            <Link
                                v-if="publicVisibility.pages.sponsor"
                                href="/sponsor"
                                @click="showMobileSheet = false"
                                :class="[
                                    'flex items-center gap-3 rounded-2xl p-3.5 ring-1 transition active:scale-95',
                                    isNavActive('/sponsor') ? 'bg-[#EBF6F3] ring-[#007B69]/35' : 'bg-[#FAFBF9] ring-black/[0.06]',
                                ]"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#FAF3DF] text-[#9A6E14]">
                                    <Award class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Sponsor</div>
                                    <div class="truncate text-[10px] text-[#60706D]">Mitra &amp; Dukungan</div>
                                </div>
                            </Link>

                            <Link
                                v-if="authSession.loggedIn && publicVisibility.pages.info_booth"
                                href="/info-booth"
                                @click="showMobileSheet = false"
                                :class="[
                                    'flex items-center gap-3 rounded-2xl p-3.5 ring-1 transition active:scale-95',
                                    isNavActive('/info-booth') ? 'bg-[#EBF6F3] ring-[#007B69]/35' : 'bg-[#FAFBF9] ring-black/[0.06]',
                                ]"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#E8F3FC] text-[#155E95]">
                                    <Store class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Info Booth</div>
                                    <div class="truncate text-[10px] text-[#60706D]">Tenan &amp; Daftar</div>
                                </div>
                            </Link>
                            <Link
                                v-else-if="publicVisibility.pages.info_booth"
                                href="/info-booth#form-daftar-tenant"
                                @click="showMobileSheet = false"
                                class="flex items-center gap-3 rounded-2xl bg-[#FAFBF9] p-3.5 ring-1 ring-black/[0.06] transition active:scale-95"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#E8F3FC] text-[#155E95]">
                                    <Store class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Daftar Tenant</div>
                                    <div class="truncate text-[10px] text-[#60706D]">Buka Booth Bazar</div>
                                </div>
                            </Link>

                            <a
                                :href="eventMeta.venueMapsUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="flex items-center gap-3 rounded-2xl bg-[#FAFBF9] p-3.5 ring-1 ring-black/[0.06] transition active:scale-95"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#FDECEC] text-[#B91C1C]">
                                    <MapPin class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Peta Lokasi</div>
                                    <div class="truncate text-[10px] text-[#60706D]">Google Maps</div>
                                </div>
                            </a>
                        </div>
                    </div>

                    <div v-if="eventMeta.socialLinks.length > 0" class="mt-4 border-t border-[#F0EFEA] pt-3">
                        <div class="mb-2 text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#7D8A87]">Kanal Resmi</div>
                        <div class="grid grid-cols-2 gap-2">
                            <a
                                v-for="(soc, idx) in eventMeta.socialLinks"
                                :key="`sheet-${soc.platform}`"
                                :href="soc.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                :class="[
                                    'flex items-center justify-between gap-2 rounded-xl bg-[#FAFBF9] px-3 py-2.5 text-[11px] font-bold text-[#3F514E] ring-1 ring-black/[0.06] transition active:scale-[0.98]',
                                    eventMeta.socialLinks.length % 2 === 1 && idx === eventMeta.socialLinks.length - 1 ? 'col-span-2' : '',
                                ]"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <SocialBrandIcon :platform="soc.platform" :label="soc.label" :url="soc.url" size-class="h-4 w-4 shrink-0" />
                                    <span class="truncate">{{ soc.label }}</span>
                                </span>
                                <ExternalLink class="h-3 w-3 shrink-0 opacity-50" />
                            </a>
                        </div>
                    </div>

                    <!-- App Utilities: PWA Install & Notifications -->
                    <div class="mt-4 divide-y divide-slate-100 overflow-hidden rounded-2xl border border-slate-200/80 bg-[#FAFBF9]">
                        <button
                            v-if="shouldShowPwaTriggers"
                            type="button"
                            @click="
                                showMobileSheet = false;
                                openPwaInstallSheet();
                            "
                            class="flex w-full cursor-pointer items-center justify-between px-4 py-3 text-xs font-extrabold text-[#007B69] active:bg-slate-100"
                        >
                            <span class="flex items-center gap-2.5">
                                <Smartphone class="h-4 w-4" />
                                <span>Pasang Aplikasi di HP</span>
                            </span>
                            <span class="bg-[#007B69]/12 inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold">
                                <Download class="h-3 w-3" />
                                <span>Install</span>
                            </span>
                        </button>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="notifEnabled"
                            :disabled="notifBusy"
                            @click="toggleNavbarNotif"
                            :class="[
                                'flex w-full cursor-pointer items-center justify-between gap-3 px-4 py-3 text-left transition active:scale-[0.99] disabled:opacity-60',
                                notifEnabled ? 'bg-[#EBF6F3]' : 'bg-[#FAFBF9]',
                            ]"
                        >
                            <span class="flex min-w-0 items-center gap-3">
                                <span
                                    :class="[
                                        'flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition-colors',
                                        notifEnabled ? 'shadow-xs bg-[#007B69] text-white' : 'bg-slate-200/80 text-slate-500',
                                    ]"
                                >
                                    <BellRing v-if="notifEnabled" class="h-4 w-4 text-[#F2C24E]" />
                                    <BellOff v-else class="h-4 w-4" />
                                </span>
                                <span class="min-w-0">
                                    <span class="flex items-center gap-2">
                                        <span :class="['text-xs font-extrabold', notifEnabled ? 'text-[#005E50]' : 'text-slate-700']">
                                            {{ notifBusy ? 'Mengaktifkan...' : notifEnabled ? 'Notifikasi Aktif' : 'Notifikasi Nonaktif' }}
                                        </span>
                                        <span
                                            :class="[
                                                'rounded-full px-1.5 py-0.5 text-[9px] font-extrabold uppercase tracking-wider',
                                                notifEnabled ? 'bg-[#007B69] text-white' : 'bg-slate-200 text-slate-600',
                                            ]"
                                        >
                                            {{ notifEnabled ? 'ON' : 'OFF' }}
                                        </span>
                                    </span>
                                    <span class="mt-0.5 block truncate text-[10px] text-slate-500">
                                        {{
                                            notifEnabled
                                                ? 'Info e-Ticket & pesanan menyala · ketuk untuk matikan'
                                                : notifBlocked
                                                  ? 'Izin diblokir browser — cek pengaturan situs'
                                                  : 'Ketuk switch untuk menerima info e-Ticket & bazar'
                                        }}
                                    </span>
                                </span>
                            </span>

                            <!-- Tactile ON/OFF Toggle Switch -->
                            <span
                                :class="[
                                    'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full p-0.5 transition-colors duration-200',
                                    notifEnabled ? 'bg-[#007B69]' : 'bg-slate-300',
                                ]"
                            >
                                <span
                                    :class="[
                                        'inline-block h-5 w-5 transform rounded-full bg-white shadow-sm transition-transform duration-200',
                                        notifEnabled ? 'translate-x-5' : 'translate-x-0',
                                    ]"
                                />
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Mobile & Tablet App-Style Material You 5-Tab Bottom Navigation Bar -->
        <nav
            class="safe-pb-nav fixed inset-x-0 bottom-0 z-40 border-t border-slate-200/80 bg-white/95 shadow-[0_-4px_20px_rgba(0,0,0,0.04)] backdrop-blur-lg lg:hidden"
        >
            <div :class="['mx-auto grid max-w-xl gap-1 px-2 pb-1 pt-1.5', bottomNavGridClass]">
                <Link :href="homeHref" prefetch class="flex flex-col items-center justify-center rounded-2xl py-1 transition-all active:scale-95">
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition-colors',
                            isNavActive(homeHref) ? 'bg-[#007B69]/15 text-[#007B69]' : 'text-slate-500',
                        ]"
                    >
                        <Home :class="['h-[19px] w-[19px]', isNavActive(homeHref) ? 'stroke-[2.4]' : 'stroke-[1.9]']" />
                    </span>
                    <span
                        :class="[
                            'mt-0.5 text-[10px] leading-none',
                            isNavActive(homeHref) ? 'font-extrabold text-[#007B69]' : 'font-semibold text-slate-500',
                        ]"
                    >
                        Home
                    </span>
                </Link>

                <Link
                    v-if="publicVisibility.pages.eticket"
                    href="/e-ticket"
                    prefetch
                    class="flex flex-col items-center justify-center rounded-2xl py-1 transition-all active:scale-95"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition-colors',
                            isNavActive('/e-ticket') ? 'bg-[#007B69]/15 text-[#007B69]' : 'text-slate-500',
                        ]"
                    >
                        <ReceiptText :class="['h-[19px] w-[19px]', isNavActive('/e-ticket') ? 'stroke-[2.4]' : 'stroke-[1.9]']" />
                    </span>
                    <span
                        :class="[
                            'mt-0.5 text-[10px] leading-none',
                            isNavActive('/e-ticket') ? 'font-extrabold text-[#007B69]' : 'font-semibold text-slate-500',
                        ]"
                    >
                        e-Ticket
                    </span>
                </Link>

                <Link
                    v-if="publicVisibility.pages.bazar"
                    href="/bazar"
                    prefetch
                    class="flex flex-col items-center justify-center rounded-2xl py-1 transition-all active:scale-95"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition-colors',
                            isNavActive('/bazar') ? 'bg-[#007B69]/15 text-[#007B69]' : 'text-slate-500',
                        ]"
                    >
                        <UtensilsCrossed :class="['h-[19px] w-[19px]', isNavActive('/bazar') ? 'stroke-[2.4]' : 'stroke-[1.9]']" />
                    </span>
                    <span
                        :class="[
                            'mt-0.5 text-[10px] leading-none',
                            isNavActive('/bazar') ? 'font-extrabold text-[#007B69]' : 'font-semibold text-slate-500',
                        ]"
                    >
                        Bazar
                    </span>
                </Link>

                <Link
                    v-if="authSession.loggedIn && loggedInMobileFourthTab === 'parent'"
                    href="/parent/dashboard"
                    prefetch
                    class="flex flex-col items-center justify-center rounded-2xl py-1 transition-all active:scale-95"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition-colors',
                            isNavActive('/parent/dashboard') ? 'bg-[#007B69]/15 text-[#007B69]' : 'text-slate-500',
                        ]"
                    >
                        <KeyRound :class="['h-[19px] w-[19px]', isNavActive('/parent/dashboard') ? 'stroke-[2.4]' : 'stroke-[1.9]']" />
                    </span>
                    <span
                        :class="[
                            'mt-0.5 text-[10px] leading-none',
                            isNavActive('/parent/dashboard') ? 'font-extrabold text-[#007B69]' : 'font-semibold text-slate-500',
                        ]"
                    >
                        Klaim/VVIP
                    </span>
                </Link>

                <Link
                    v-else-if="authSession.loggedIn && loggedInMobileFourthTab === 'info'"
                    href="/informasi"
                    prefetch
                    class="flex flex-col items-center justify-center rounded-2xl py-1 transition-all active:scale-95"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition-colors',
                            isNavActive('/informasi') ? 'bg-[#007B69]/15 text-[#007B69]' : 'text-slate-500',
                        ]"
                    >
                        <Info :class="['h-[19px] w-[19px]', isNavActive('/informasi') ? 'stroke-[2.4]' : 'stroke-[1.9]']" />
                    </span>
                    <span
                        :class="[
                            'mt-0.5 text-[10px] leading-none',
                            isNavActive('/informasi') ? 'font-extrabold text-[#007B69]' : 'font-semibold text-slate-500',
                        ]"
                    >
                        Info Acara
                    </span>
                </Link>

                <Link
                    v-else-if="authSession.loggedIn && loggedInMobileFourthTab === 'profile'"
                    :href="authSession.profileHref"
                    prefetch
                    class="flex flex-col items-center justify-center rounded-2xl py-1 transition-all active:scale-95"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition-colors',
                            isNavActive(authSession.profileHref) ? 'bg-[#007B69]/15 text-[#007B69]' : 'text-slate-500',
                        ]"
                    >
                        <UserRound :class="['h-[19px] w-[19px]', isNavActive(authSession.profileHref) ? 'stroke-[2.4]' : 'stroke-[1.9]']" />
                    </span>
                    <span
                        :class="[
                            'mt-0.5 text-[10px] leading-none',
                            isNavActive(authSession.profileHref) ? 'font-extrabold text-[#007B69]' : 'font-semibold text-slate-500',
                        ]"
                    >
                        Profil
                    </span>
                </Link>

                <Link
                    v-else-if="!authSession.loggedIn && publicVisibility.pages.info_booth"
                    href="/info-booth"
                    prefetch
                    class="flex flex-col items-center justify-center rounded-2xl py-1 transition-all active:scale-95"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition-colors',
                            isNavActive('/info-booth') ? 'bg-[#007B69]/15 text-[#007B69]' : 'text-slate-500',
                        ]"
                    >
                        <LayoutGrid :class="['h-[19px] w-[19px]', isNavActive('/info-booth') ? 'stroke-[2.4]' : 'stroke-[1.9]']" />
                    </span>
                    <span
                        :class="[
                            'mt-0.5 text-[10px] leading-none',
                            isNavActive('/info-booth') ? 'font-extrabold text-[#007B69]' : 'font-semibold text-slate-500',
                        ]"
                    >
                        Booth
                    </span>
                </Link>

                <button
                    type="button"
                    @click="showMobileSheet = true"
                    class="flex cursor-pointer flex-col items-center justify-center rounded-2xl py-1 transition-all active:scale-95"
                >
                    <span
                        :class="[
                            'relative flex h-7 w-12 items-center justify-center rounded-full transition-colors',
                            showMobileSheet ? 'bg-[#007B69]/15 text-[#007B69]' : 'text-slate-500',
                        ]"
                    >
                        <Menu :class="['h-[19px] w-[19px]', showMobileSheet ? 'stroke-[2.4]' : 'stroke-[1.9]']" />
                    </span>
                    <span
                        :class="[
                            'mt-0.5 text-[10px] leading-none',
                            showMobileSheet ? 'font-extrabold text-[#007B69]' : 'font-semibold text-slate-500',
                        ]"
                    >
                        Menu
                    </span>
                </button>
            </div>
        </nav>
    </div>
</template>
