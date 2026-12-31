<script setup lang="ts">
import PwaInstallManager from '@/components/PwaInstallManager.vue';
import SocialBrandIcon from '@/components/SocialBrandIcon.vue';
import TicketScheduleFlyerModal, { type TicketScheduleFlyerPayload } from '@/components/TicketScheduleFlyerModal.vue';
import { useFlashToast, type FlashPayload } from '@/composables/useFlashToast';
import { usePresenceHeartbeat } from '@/composables/usePresenceHeartbeat';
import { useRoleTheme } from '@/composables/useRoleTheme';
import { playAlertChime, showBrowserNotification, subscribeToWebPush } from '@/lib/galaksiAudio';
import { openPwaInstallSheet, usePwaInstallState } from '@/lib/galaksiPwa';
import { SCHEDULE_FLYER_OPEN_EVENT } from '@/lib/scheduleFlyer';
import { Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    Bell,
    BellOff,
    BellRing,
    CheckCheck,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    ClipboardList,
    Download,
    Home,
    LoaderCircle,
    LogIn,
    LogOut,
    MapPin,
    ReceiptText,
    Settings,
    Smartphone,
    Ticket,
    TriangleAlert,
    UserPlus,
    UserRound,
    UtensilsCrossed,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface NotificationFeedItem {
    id: string;
    title: string;
    body: string;
    url: string;
    category: 'ticket' | 'bazar' | 'system';
    time_label: string;
}

const { shouldShowPwaTriggers } = usePwaInstallState();
const { roleTheme } = useRoleTheme();

const browserNotifGranted = ref(typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted');
const notifEnabled = computed(() => browserNotifGranted.value);
const notifBusy = ref(false);
const notifToast = ref<{ tone: 'success' | 'warn' | 'error'; text: string } | null>(null);
const showNotifPanel = ref(false);
const notifFeed = ref<NotificationFeedItem[]>([]);
const notifLoading = ref(false);
const notifMenuRef = ref<HTMLElement | null>(null);
const seenNotifIds = ref<string[]>(loadSeenNotifIds());
let notifToastTimer: number | null = null;

function loadSeenNotifIds(): string[] {
    if (typeof window === 'undefined') return [];
    try {
        const raw = window.localStorage.getItem('galaksi_notif_seen_ids');
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed.filter((v): v is string => typeof v === 'string') : [];
    } catch {
        return [];
    }
}

function persistSeenNotifIds(ids: string[]) {
    seenNotifIds.value = ids.slice(-80);
    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem('galaksi_notif_seen_ids', JSON.stringify(seenNotifIds.value));
        } catch {
            // Ignore storage quota errors
        }
    }
}

const unreadNotifFeed = computed(() => notifFeed.value.filter((item) => !seenNotifIds.value.includes(item.id)));
const unreadNotifCount = computed(() => unreadNotifFeed.value.length);

function markAllNotificationsRead() {
    if (notifFeed.value.length === 0) return;
    const merged = Array.from(new Set([...seenNotifIds.value, ...notifFeed.value.map((i) => i.id)]));
    persistSeenNotifIds(merged);
}

function openNotificationTarget(item: NotificationFeedItem) {
    if (!seenNotifIds.value.includes(item.id)) {
        persistSeenNotifIds([...seenNotifIds.value, item.id]);
    }
    showNotifPanel.value = false;
    if (!item.url) return;

    if (typeof window !== 'undefined') {
        try {
            const target = new URL(item.url, window.location.origin);
            const currentPath = normalizePath(window.location.pathname);
            const targetPathName = normalizePath(target.pathname);

            if (target.origin === window.location.origin && targetPathName === currentPath && target.hash) {
                window.history.replaceState(window.history.state, '', `${target.pathname}${target.search}${target.hash}`);
                window.dispatchEvent(new CustomEvent('galaksi:focus-section', { detail: { hash: target.hash } }));
                window.setTimeout(() => {
                    document.getElementById(target.hash.slice(1))?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 80);
                return;
            }

            if (target.origin === window.location.origin) {
                router.visit(`${target.pathname}${target.search}${target.hash}`);
                return;
            }
        } catch {
            // Fall back to direct Inertia visit below
        }
    }

    router.visit(item.url);
}

async function fetchNotificationFeed(silent = false) {
    if (!authSession.value.loggedIn) {
        notifFeed.value = [];
        return;
    }
    if (!silent) {
        notifLoading.value = true;
    }
    try {
        const res = await axios.get<{ items?: NotificationFeedItem[] }>('/notifications/feed', {
            headers: { Accept: 'application/json' },
        });
        notifFeed.value = Array.isArray(res.data?.items) ? res.data.items : [];
    } catch {
        // Ignore silent background fetch failures
    } finally {
        notifLoading.value = false;
    }
}

function pushNotifToast(tone: 'success' | 'warn' | 'error', text: string) {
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
    if (typeof window !== 'undefined') {
        window.localStorage.removeItem('galaksi_notif_muted');
    }
    playAlertChime('navbar_test');

    try {
        const portalToken = page.props.auth?.buyer?.portal_token ?? null;
        const vapidKey = (page.props as { vapidPublicKey?: string | null }).vapidPublicKey ?? null;
        const res = await subscribeToWebPush(vapidKey, portalToken);
        browserNotifGranted.value = res.granted;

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
        void fetchNotificationFeed(true);
    } finally {
        notifBusy.value = false;
    }
}

function handleNavbarBellClick() {
    if (notifBusy.value) return;
    if (!notifEnabled.value) {
        void activateNavbarNotif();
        return;
    }

    showAccountMenu.value = false;
    showNotifPanel.value = !showNotifPanel.value;
    if (showNotifPanel.value) {
        void fetchNotificationFeed(false);
    }
}

function openNotificationsFromSheet() {
    if (notifBusy.value) return;
    showMobileSheet.value = false;
    if (!notifEnabled.value) {
        void activateNavbarNotif();
        return;
    }

    showNotifPanel.value = true;
    void fetchNotificationFeed(false);
}

const page = usePage<{
    flash?: FlashPayload;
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
    if (notifMenuRef.value && !notifMenuRef.value.contains(e.target as Node)) {
        showNotifPanel.value = false;
    }
}

function handleRefreshNotifications() {
    void fetchNotificationFeed(true);
}

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.localStorage.removeItem('galaksi_notif_muted');
    }
    window.addEventListener('scroll', handleScroll, { passive: true });
    document.addEventListener('click', handleDocumentClick);
    window.addEventListener('galaksi:refresh-notifications', handleRefreshNotifications);
    if (authSession.value.loggedIn) {
        void fetchNotificationFeed(true);
    }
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
            showNotifPanel.value = false;
            showMobileSheet.value = false;
            stopNavigating();
            if (authSession.value.loggedIn) {
                void fetchNotificationFeed(true);
            }
        }),
    );
    cleanups.push(router.on('invalid', stopNavigating));
    cleanups.push(router.on('error', stopNavigating));
    cleanups.push(router.on('exception', stopNavigating));
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    document.removeEventListener('click', handleDocumentClick);
    window.removeEventListener('galaksi:refresh-notifications', handleRefreshNotifications);
    cleanups.forEach((off) => off());
    if (safetyTimer !== null) window.clearTimeout(safetyTimer);
});

const showAccountMenu = ref(false);
const showMobileSheet = ref(false);
const accountMenuRef = ref<HTMLElement | null>(null);

const activePath = computed(() => {
    if (isNavigating.value) return targetPath.value;
    return normalizePath(page.url || '/');
});

const isHomePage = computed(() => activePath.value === '/');
const isTicketDetailPage = computed(() => activePath.value === '/e-ticket' || activePath.value === '/tickets/public');
const isBazarPage = computed(() => activePath.value === '/bazar');
const isInfoPage = computed(() => activePath.value === '/informasi' || activePath.value.startsWith('/informasi/'));
const isInfoBoothPage = computed(() => activePath.value === '/info-booth');
const isSponsorPage = computed(() => activePath.value === '/sponsor');
const isBuyerPortalPage = computed(
    () => activePath.value.startsWith('/my/') || activePath.value === '/profil' || activePath.value.startsWith('/parent/'),
);
const isAuthModalRoute = computed(
    () =>
        activePath.value === '/register' ||
        activePath.value === '/verifikasi-wali' ||
        activePath.value === '/login' ||
        activePath.value === '/forgot-password' ||
        activePath.value.startsWith('/reset-password'),
);
const isLoginHeroPage = computed(() => activePath.value === '/masuk' || isAuthModalRoute.value);

function syncThemeColor() {
    if (typeof document === 'undefined' || !document.head) return;
    if (document.getElementById('galaksi-splash')) return;
    const target =
        isHomePage.value ||
        isBazarPage.value ||
        isInfoPage.value ||
        isInfoBoothPage.value ||
        isSponsorPage.value ||
        isBuyerPortalPage.value ||
        isLoginHeroPage.value
            ? '#FBF0CE'
            : isTicketDetailPage.value
              ? '#F4EFE9'
              : '#ffffff';
    document.querySelectorAll('meta[name="theme-color"]').forEach((node) => node.remove());
    const meta = document.createElement('meta');
    meta.name = 'theme-color';
    meta.content = target;
    document.head.appendChild(meta);
}

watch(
    [isHomePage, isTicketDetailPage, isBazarPage, isInfoPage, isInfoBoothPage, isSponsorPage, isBuyerPortalPage, isLoginHeroPage],
    syncThemeColor,
);
onMounted(() => {
    syncThemeColor();
    window.addEventListener('galaksi:splash-dismissed', syncThemeColor);
});
onBeforeUnmount(() => {
    window.removeEventListener('galaksi:splash-dismissed', syncThemeColor);
});
const isLoginPage = computed(
    () =>
        activePath.value === '/masuk' || activePath.value === '/login' || activePath.value === '/parent/login' || activePath.value === '/buyer/login',
);
const isAuthFocusedPage = computed(
    () =>
        isLoginPage.value ||
        activePath.value === '/register' ||
        activePath.value === '/verifikasi-wali' ||
        activePath.value === '/forgot-password' ||
        activePath.value.startsWith('/reset-password'),
);
const isCompactPortalPage = computed(() => activePath.value.startsWith('/my/') || activePath.value === '/profil');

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
            portalHref: buyer?.portal_token ? `/my/${buyer.portal_token}` : parentFamily ? '/parent/vvip' : '/dashboard',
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
            portalHref: buyer?.portal_token ? `/my/${buyer.portal_token}` : '/parent/vvip',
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

usePresenceHeartbeat(() => {
    if (typeof window !== 'undefined' && window.location.pathname.startsWith('/my/')) {
        return true;
    }
    return authSession.value.loggedIn;
});

useFlashToast(
    () => page.props.flash,
    (tone, message) => pushNotifToast(tone, message),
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
            social_links_enabled?: boolean;
            social_links?: Array<{ platform: string; label: string; url: string; is_active?: boolean }>;
        };
        publicShell?: {
            event_name?: string;
            tagline?: string;
            venue_name?: string;
            venue_address?: string;
            organizer_name?: string;
            social_links?: Array<{ platform: string; label: string; url: string }>;
            ticket_schedule_flyer?: TicketScheduleFlyerPayload | null;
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

    const rawSocialLinks =
        props.cms?.social_links && props.cms.social_links.length > 0 ? props.cms.social_links : props.publicShell?.social_links || [];

    return {
        name: props.event?.name || props.publicShell?.event_name || 'GALAKSI 2027',
        tagline: props.event?.tagline || props.publicShell?.tagline || 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
        venueName,
        venueMapsUrl: `https://www.google.com/maps/search/?api=1&query=${mapsQuery}`,
        organizerName: props.cms?.organizer_name || props.publicShell?.organizer_name || 'Sekolah Alam Anak Saleh',
        socialLinks: rawSocialLinks.filter((soc) => soc.is_active !== false),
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
            { label: 'Beranda', href: homeHref.value, visible: true },
            {
                label: 'Kursi VVIP',
                href: '/parent/vvip',
                visible: authSession.value.isParent && pages.parent_portal,
            },
            { label: 'e-Ticket', href: '/e-ticket', visible: pages.eticket },
            { label: 'Bazar F&B', href: '/bazar', visible: pages.bazar },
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

const bottomNavGridClass = computed(() => {
    const pages = publicVisibility.value.pages;
    const count = 2 + (pages.eticket ? 1 : 0) + (pages.bazar ? 1 : 0);

    switch (count) {
        case 2:
            return 'grid-cols-2';
        case 3:
            return 'grid-cols-3';
        default:
            return 'grid-cols-4';
    }
});

function isNavActive(href: string): boolean {
    if (href === homeHref.value && authSession.value.loggedIn) {
        const portalPath = normalizePath(homeHref.value);
        return activePath.value === portalPath || activePath.value.startsWith('/my/');
    }
    if (href === '/') return activePath.value === '/';
    if (href === '/e-ticket') return activePath.value === '/e-ticket' || activePath.value === '/tickets/public';
    if (href === '/parent/vvip') return activePath.value === '/parent/vvip';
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
            backHref: homeHref.value,
            title: 'Denah Kursi VVIP',
            subtitle: 'Paket 2 Kursi Baris Depan',
        };
    }
    if (p === '/profil') {
        return {
            showBack: false,
            title: 'Profil Akun',
            subtitle: authSession.value.roleLabel || 'Pengaturan Akun',
        };
    }
    if (p === '/masuk') {
        return {
            showBack: true,
            backHref: '/',
            title: 'Login',
            subtitle: 'Pengunjung & Wali Murid SAANS',
        };
    }
    if (p === '/login') {
        return {
            showBack: true,
            backHref: '/',
            title: 'Login Petugas & Panitia',
            subtitle: 'Akses Portal Operasional',
        };
    }
    if (p === '/buyer/login') {
        return {
            showBack: true,
            backHref: '/',
            title: 'Login Pengunjung',
            subtitle: 'Cek Tiket atau Akun Umum',
        };
    }
    if (p === '/parent/login') {
        return {
            showBack: true,
            backHref: '/',
            title: 'Login Wali Murid',
            subtitle: 'Masuk dengan Nomor KK',
        };
    }
    if (p === '/register') {
        return {
            showBack: true,
            backHref: '/masuk',
            title: 'Daftar Akun',
            subtitle: 'Pilih Pengunjung Umum atau Wali Murid',
        };
    }
    if (p === '/verifikasi-wali') {
        return {
            showBack: false,
            title: 'Verifikasi Siswa SAANS',
            subtitle: 'Langkah 2 dari 2 · Wali Murid',
        };
    }
    if (p === '/forgot-password') {
        return {
            showBack: true,
            backHref: '/masuk',
            title: 'Lupa Kata Sandi',
            subtitle: 'Pemulihan via WhatsApp & Email',
        };
    }
    if (p.startsWith('/reset-password')) {
        return {
            showBack: true,
            backHref: '/masuk',
            title: 'Atur Ulang Sandi',
            subtitle: 'Buat Kata Sandi Baru',
        };
    }
    if (p.startsWith('/payments/')) {
        return {
            showBack: true,
            backHref: homeHref.value,
            title: 'Pembayaran QRIS',
            subtitle: 'Checkout Otomatis & Instan',
        };
    }

    return {
        showBack: true,
        backHref: homeHref.value,
        title: eventMeta.value.name,
        subtitle: eventMeta.value.organizerName,
    };
});

function scrollToPortalOrders() {
    if (typeof document === 'undefined') return;
    document.getElementById('pesanan-bazar-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function goMobileBack() {
    const fallbackHref = mobileHeaderMeta.value.backHref || homeHref.value;
    if (typeof window !== 'undefined' && window.history.length > 1) {
        const beforeLocation = window.location.pathname + window.location.search;
        window.history.back();
        window.setTimeout(() => {
            if (window.location.pathname + window.location.search === beforeLocation) {
                router.visit(fallbackHref);
            }
        }, 160);
        return;
    }
    router.visit(fallbackHref);
}

const showScheduleFlyer = ref(false);
let flyerAutoTimer: number | null = null;

const scheduleFlyer = computed<TicketScheduleFlyerPayload | null>(() => {
    const shell = page.props.publicShell as { ticket_schedule_flyer?: TicketScheduleFlyerPayload | null } | undefined;
    return shell?.ticket_schedule_flyer ?? null;
});

const flyerAudience = computed<'guest' | 'parent' | 'public'>(() => {
    if (!authSession.value.loggedIn) return 'guest';
    return authSession.value.isParent ? 'parent' : 'public';
});

const flyerEligibleForViewer = computed(() => {
    const flyer = scheduleFlyer.value;
    if (!flyer || !flyer.enabled) return false;
    if (authSession.value.isStaff) return false;
    if (isAuthFocusedPage.value || activePath.value.startsWith('/parent/vvip') || activePath.value.startsWith('/payments/')) {
        return false;
    }

    if (flyerAudience.value === 'parent') {
        return flyer.parent_status?.reason === 'upcoming';
    }
    if (flyerAudience.value === 'public') {
        return flyer.public_status?.reason === 'upcoming';
    }

    return flyer.parent_status?.reason === 'upcoming' || flyer.public_status?.reason === 'upcoming';
});

function flyerStorageKeys(audience: string, signature: string) {
    return {
        sessionKey: `galaksi_flyer_session_${audience}_${signature}`,
        dailyKey: `galaksi_flyer_daily_${audience}_${signature}`,
    };
}

function isFlyerSuppressed(audience: string, signature: string): boolean {
    if (typeof window === 'undefined') return true;
    const { sessionKey, dailyKey } = flyerStorageKeys(audience, signature);
    try {
        if (window.sessionStorage.getItem(sessionKey) === '1') {
            return true;
        }
        const dailyRaw = window.localStorage.getItem(dailyKey);
        if (dailyRaw && Number(dailyRaw) > Date.now()) {
            return true;
        }
    } catch {
        // Ignore storage errors
    }
    return false;
}

function evaluateAutoScheduleFlyer() {
    if (typeof window === 'undefined') return;
    if (flyerAutoTimer !== null) {
        window.clearTimeout(flyerAutoTimer);
        flyerAutoTimer = null;
    }

    if (!flyerEligibleForViewer.value || !scheduleFlyer.value) {
        showScheduleFlyer.value = false;
        return;
    }

    const audience = flyerAudience.value;
    const signature = scheduleFlyer.value.signature;
    if (isFlyerSuppressed(audience, signature)) {
        return;
    }

    flyerAutoTimer = window.setTimeout(() => {
        if (flyerEligibleForViewer.value && scheduleFlyer.value && !isFlyerSuppressed(flyerAudience.value, scheduleFlyer.value.signature)) {
            showScheduleFlyer.value = true;
        }
    }, 350);
}

function closeScheduleFlyer(suppressToday = false) {
    showScheduleFlyer.value = false;
    if (typeof window === 'undefined' || !scheduleFlyer.value) return;
    const { sessionKey, dailyKey } = flyerStorageKeys(flyerAudience.value, scheduleFlyer.value.signature);
    try {
        window.sessionStorage.setItem(sessionKey, '1');
        if (suppressToday) {
            window.localStorage.setItem(dailyKey, String(Date.now() + 86400000));
        }
    } catch {
        // Ignore storage errors
    }
}

function handleManualOpenScheduleFlyer() {
    if (scheduleFlyer.value) {
        showScheduleFlyer.value = true;
    }
}

watch([flyerEligibleForViewer, flyerAudience, activePath], () => {
    evaluateAutoScheduleFlyer();
});

onMounted(() => {
    evaluateAutoScheduleFlyer();
    window.addEventListener(SCHEDULE_FLYER_OPEN_EVENT, handleManualOpenScheduleFlyer);
});

onBeforeUnmount(() => {
    if (flyerAutoTimer !== null) {
        window.clearTimeout(flyerAutoTimer);
    }
    window.removeEventListener(SCHEDULE_FLYER_OPEN_EVENT, handleManualOpenScheduleFlyer);
});
</script>

<template>
    <PwaInstallManager :app-name="eventMeta.name" />
    <TicketScheduleFlyerModal
        v-if="scheduleFlyer"
        :open="showScheduleFlyer"
        :flyer="scheduleFlyer"
        :audience="flyerAudience"
        @close="closeScheduleFlyer(false)"
        @dismiss-today="closeScheduleFlyer(true)"
    />
    <div
        :class="[
            'galaksi-public-shell relative flex min-h-dvh w-full flex-col overflow-x-clip text-[#1E242B] selection:bg-[#FFEFE4] selection:text-[#C85A17]',
            isHomePage || isBazarPage || isInfoPage || isInfoBoothPage || isSponsorPage || isBuyerPortalPage
                ? 'bg-[#F8F9FB] lg:bg-white'
                : isTicketDetailPage || isLoginHeroPage
                  ? 'bg-white'
                  : 'bg-[#f8f9fb] lg:bg-white',
        ]"
    >
        <!-- Continuous Soft Atmospheric Top Glow (Subpages on Desktop Only) -->
        <template v-if="!isHomePage && !isTicketDetailPage">
            <div :class="['pointer-events-none absolute inset-x-0 top-0 hidden h-[680px] bg-gradient-to-b lg:block', roleTheme.publicGlowTopClass]" />
            <div
                :class="[
                    'pointer-events-none absolute -top-24 left-1/4 hidden h-[360px] w-[500px] rounded-full lg:block',
                    roleTheme.publicGlowLeftStyle,
                ]"
            />
            <div
                :class="[
                    'pointer-events-none absolute right-[-6%] top-0 hidden h-[400px] w-[440px] rounded-full lg:block',
                    roleTheme.publicGlowRightStyle,
                ]"
            />
        </template>

        <!-- NATIVE TOP APP BAR (Mobile & Tablet Subpages Only — Home, e-Ticket, Bazar, & Auth use full-bleed hero) -->
        <header
            v-if="
                !isHomePage &&
                !isTicketDetailPage &&
                !isLoginHeroPage &&
                !isBazarPage &&
                !isInfoPage &&
                !isInfoBoothPage &&
                !isSponsorPage &&
                activePath !== '/profil'
            "
            :class="[
                'sticky top-0 z-40 flex h-14 w-full items-center justify-between gap-3 border-b px-4 backdrop-blur-md lg:hidden',
                authSession.isStaff ? 'border-slate-200/70 bg-white/95' : 'border-[#EEDFB4]/70 bg-[#FBF0CE]/95',
            ]"
        >
            <div
                v-if="authSession.loggedIn && authSession.isStaff"
                :class="['pointer-events-none absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r', roleTheme.accentStripeGradient]"
            />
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
                    <div :class="['truncate text-[15.5px] font-extrabold tracking-tight', roleTheme.publicBrandTitleClass]">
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
                    class="flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-[#D96B27] ring-1 ring-black/[0.06] transition-transform active:scale-90"
                >
                    <MapPin class="h-[18px] w-[18px]" />
                </a>
                <button
                    v-else
                    type="button"
                    :disabled="notifBusy"
                    @click.stop="handleNavbarBellClick"
                    :title="notifEnabled ? 'Buka daftar notifikasi' : 'Aktifkan notifikasi pesanan & tiket'"
                    aria-label="Notifikasi"
                    :class="[
                        'relative flex h-9 w-9 cursor-pointer items-center justify-center rounded-full transition-all active:scale-90 disabled:opacity-60',
                        notifEnabled
                            ? 'bg-[var(--galaksi-soft-bg)] text-[var(--galaksi-accent)] ring-1 ring-[var(--galaksi-soft-border)]'
                            : 'bg-slate-100/90 text-slate-500',
                    ]"
                >
                    <BellRing v-if="notifEnabled" class="h-[18px] w-[18px] text-[var(--galaksi-accent)]" />
                    <BellOff v-else class="h-[18px] w-[18px] text-slate-500" />
                    <span
                        v-if="notifEnabled && unreadNotifCount > 0"
                        class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-[#F47B25] px-1 text-[9px] font-extrabold text-white ring-2 ring-white"
                    >
                        {{ unreadNotifCount > 9 ? '9+' : unreadNotifCount }}
                    </span>
                    <span v-else-if="notifEnabled" class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-emerald-500 ring-2 ring-white" />
                </button>

                <button
                    v-if="authSession.loggedIn && activePath.startsWith('/my/')"
                    type="button"
                    @click="scrollToPortalOrders"
                    title="List Pesanan"
                    aria-label="List Pesanan"
                    :class="[
                        'shadow-xs flex h-9 w-9 cursor-pointer items-center justify-center rounded-full transition-transform active:scale-90',
                        roleTheme.pillBgClass,
                    ]"
                >
                    <ClipboardList :class="['h-[18px] w-[18px]', roleTheme.pillIconClass]" />
                </button>
                <button
                    v-else-if="authSession.loggedIn"
                    type="button"
                    @click="showMobileSheet = true"
                    aria-label="Akun &amp; Menu"
                    :class="[
                        'shadow-xs flex h-9 w-9 cursor-pointer items-center justify-center rounded-full transition-transform active:scale-90',
                        roleTheme.pillBgClass,
                    ]"
                >
                    <UserRound :class="['h-[18px] w-[18px]', roleTheme.pillIconClass]" />
                </button>
                <Link
                    v-else-if="isLoginPage"
                    href="/register"
                    prefetch
                    aria-label="Daftar Akun"
                    class="inline-flex h-9 items-center rounded-full bg-[#F47B25] px-3.5 text-xs font-extrabold text-white transition-transform hover:bg-[#E06A18] active:scale-95"
                >
                    Daftar
                </Link>
                <Link
                    v-else
                    href="/masuk"
                    prefetch
                    aria-label="Masuk Akun"
                    class="inline-flex h-9 items-center gap-1.5 rounded-full bg-[#F47B25] px-3.5 text-xs font-extrabold text-white transition-transform hover:bg-[#E06A18] active:scale-95"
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
            <div
                v-if="authSession.loggedIn && authSession.isStaff"
                :class="['pointer-events-none h-[3px] w-full bg-gradient-to-r', roleTheme.accentStripeGradient]"
            />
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
                        <div :class="['truncate text-lg font-extrabold tracking-tight', roleTheme.publicBrandTitleClass]">{{ eventMeta.name }}</div>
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
                                ? `${roleTheme.publicNavActiveClass} after:absolute after:inset-x-0 after:bottom-0 after:h-0.5 after:rounded-full`
                                : 'text-[#3F514E] hover:text-[#14201E]',
                        ]"
                    >
                        {{ item.label }}
                    </Link>
                </nav>

                <div class="flex shrink-0 items-center gap-2">
                    <a
                        v-if="!authSession.loggedIn"
                        :href="eventMeta.venueMapsUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        title="Buka lokasi di Google Maps"
                        class="shadow-2xs inline-flex items-center gap-1.5 rounded-full bg-white/90 px-3.5 py-1.5 text-[11px] font-bold text-[#243532] ring-1 ring-black/[0.06] backdrop-blur-sm transition hover:bg-white hover:text-[#D96B27]"
                    >
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-[#D96B27]" />
                        <span>{{ eventMeta.venueName }}</span>
                    </a>
                    <div v-else ref="notifMenuRef" class="relative">
                        <button
                            type="button"
                            :disabled="notifBusy"
                            @click.stop="handleNavbarBellClick"
                            :title="notifEnabled ? 'Buka daftar notifikasi' : 'Aktifkan notifikasi pesanan & tiket'"
                            class="shadow-2xs inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3.5 py-1.5 text-[11px] font-bold backdrop-blur-sm transition disabled:opacity-70"
                            :class="
                                notifEnabled
                                    ? 'bg-[var(--galaksi-accent)] text-white ring-1 ring-[var(--galaksi-accent-hover)] hover:bg-[var(--galaksi-accent-hover)]'
                                    : 'bg-slate-100 text-slate-600 ring-1 ring-slate-200 hover:bg-slate-200/80'
                            "
                        >
                            <BellRing v-if="notifEnabled" :class="['h-3.5 w-3.5 shrink-0', roleTheme.pillIconClass]" />
                            <BellOff v-else class="h-3.5 w-3.5 shrink-0 text-slate-400" />
                            <span>{{ notifBusy ? 'Mengaktifkan...' : notifEnabled ? 'Notifikasi' : 'Notifikasi Mati' }}</span>
                            <span
                                v-if="notifEnabled && unreadNotifCount > 0"
                                class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-white px-1 text-[10px] font-extrabold text-[#D96B27]"
                            >
                                {{ unreadNotifCount > 9 ? '9+' : unreadNotifCount }}
                            </span>
                        </button>

                        <!-- Desktop Notification List Dropdown -->
                        <div
                            v-if="showNotifPanel"
                            class="absolute right-0 z-50 mt-2 hidden w-96 origin-top-right overflow-hidden rounded-2xl bg-white shadow-[0_20px_54px_rgba(15,23,42,0.18)] ring-1 ring-black/[0.08] lg:block"
                        >
                            <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-extrabold text-[#1E242B]">Notifikasi</span>
                                    <span
                                        v-if="unreadNotifCount > 0"
                                        class="rounded-full bg-[#FFF7EF] px-2 py-0.5 text-[10px] font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/25"
                                    >
                                        {{ unreadNotifCount }} baru
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        v-if="unreadNotifCount > 0"
                                        type="button"
                                        @click="markAllNotificationsRead"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-full px-2.5 py-1 text-[10.5px] font-bold text-[#D96B27] hover:bg-[#FFF7EF]"
                                    >
                                        <CheckCheck class="h-3 w-3" />
                                        <span>Baca semua</span>
                                    </button>
                                </div>
                            </div>

                            <div class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
                                <div v-if="notifLoading" class="flex items-center justify-center gap-2 py-10 text-xs font-semibold text-slate-500">
                                    <LoaderCircle class="h-4 w-4 animate-spin text-[#F47B25]" />
                                    <span>Memuat notifikasi...</span>
                                </div>
                                <div v-else-if="unreadNotifFeed.length === 0" class="px-5 py-9 text-center">
                                    <Bell class="mx-auto h-7 w-7 text-slate-300" />
                                    <div class="mt-2 text-xs font-bold text-[#1E242B]">
                                        {{ notifFeed.length > 0 ? 'Semua notifikasi sudah dibaca' : 'Belum ada notifikasi' }}
                                    </div>
                                    <p class="mt-1 text-[11px] leading-relaxed text-[#5F6B7A]">
                                        {{
                                            notifFeed.length > 0
                                                ? 'Notifikasi baru terkait e-Ticket, upgrade kursi, atau Bazar akan muncul di sini.'
                                                : 'Pembaruan e-Ticket, upgrade kursi, dan status pesanan Bazar akan muncul di sini.'
                                        }}
                                    </p>
                                </div>
                                <button
                                    v-else
                                    v-for="item in unreadNotifFeed"
                                    :key="item.id"
                                    type="button"
                                    @click="openNotificationTarget(item)"
                                    class="flex w-full cursor-pointer items-start gap-3 bg-[#FFF7EF]/60 px-4 py-3 text-left transition hover:bg-[#FFF7EF]"
                                >
                                    <span
                                        :class="[
                                            'mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl',
                                            item.category === 'ticket'
                                                ? 'bg-[#FFF3E8] text-[#D96B27]'
                                                : item.category === 'bazar'
                                                  ? 'bg-[#FFF7EF] text-[#9A4E16]'
                                                  : 'bg-slate-100 text-slate-600',
                                        ]"
                                    >
                                        <Ticket v-if="item.category === 'ticket'" class="h-4 w-4" />
                                        <UtensilsCrossed v-else-if="item.category === 'bazar'" class="h-4 w-4" />
                                        <BellRing v-else class="h-4 w-4" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-start justify-between gap-2">
                                            <span class="truncate text-xs font-extrabold text-[#1E242B]">{{ item.title }}</span>
                                            <span v-if="!seenNotifIds.includes(item.id)" class="mt-1 h-2 w-2 shrink-0 rounded-full bg-[#F47B25]" />
                                        </div>
                                        <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-[#5F6B7A]">{{ item.body }}</p>
                                        <div class="mt-1 text-[10px] font-semibold text-slate-400">{{ item.time_label }}</div>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Logged-in Account Pill + Dropdown -->
                    <div v-if="authSession.loggedIn" ref="accountMenuRef" class="relative">
                        <button
                            type="button"
                            @click.stop="showAccountMenu = !showAccountMenu"
                            :class="[
                                'shadow-xs inline-flex max-w-[240px] cursor-pointer items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold transition',
                                roleTheme.pillBgClass,
                            ]"
                        >
                            <UserRound :class="['h-3.5 w-3.5 shrink-0', roleTheme.pillIconClass]" />
                            <span class="truncate">{{ authSession.name }}</span>
                            <ChevronDown class="h-3.5 w-3.5 shrink-0 opacity-80" />
                        </button>

                        <div
                            v-if="showAccountMenu"
                            class="absolute right-0 mt-2 w-60 origin-top-right rounded-2xl bg-white p-2 shadow-[0_18px_48px_rgba(16,42,35,0.16)] ring-1 ring-black/[0.08]"
                        >
                            <div class="border-b border-[#F0EFEA] px-3 py-2">
                                <div class="truncate text-xs font-extrabold text-[#14201E]">{{ authSession.name }}</div>
                            </div>
                            <div class="mt-1.5 space-y-1">
                                <Link
                                    :href="authSession.profileHref"
                                    @click="showAccountMenu = false"
                                    class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-[#14201E] transition hover:bg-slate-100"
                                >
                                    <Settings :class="['h-3.5 w-3.5', roleTheme.publicSoftTextClass]" />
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
                        class="shadow-xs inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#F47B25] px-5 py-1.5 text-xs font-bold text-white transition hover:bg-[#E06A18]"
                    >
                        <span>Register</span>
                    </Link>

                    <!-- Default Guest -> Show Login Role Selector Button -->
                    <Link
                        v-else
                        href="/masuk"
                        prefetch
                        class="shadow-xs inline-flex shrink-0 rounded-full bg-[#F47B25] px-5 py-1.5 text-xs font-bold text-white transition hover:bg-[#E06A18]"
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
                class="fixed inset-x-4 top-[64px] z-[90] flex items-start gap-2.5 rounded-2xl border px-4 py-3 text-xs font-bold shadow-lg backdrop-blur-md transition sm:inset-x-auto sm:right-4 sm:top-[72px] sm:w-full sm:max-w-sm"
                :class="
                    notifToast.tone === 'success'
                        ? 'border-emerald-500/35 bg-emerald-50/95 text-emerald-900'
                        : notifToast.tone === 'error'
                          ? 'border-rose-500/35 bg-rose-50/95 text-rose-900'
                          : 'border-amber-400/60 bg-amber-50/95 text-amber-900'
                "
            >
                <CheckCircle2 v-if="notifToast.tone === 'success'" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                <TriangleAlert v-else :class="['mt-0.5 h-4 w-4 shrink-0', notifToast.tone === 'error' ? 'text-rose-600' : 'text-amber-600']" />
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
        <div :class="['relative z-10 flex w-full flex-1 flex-col', isAuthFocusedPage ? 'justify-center' : '']">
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

            <div
                v-else
                :class="[
                    'galaksi-app-enter',
                    isAuthFocusedPage
                        ? isLoginHeroPage
                            ? 'flex flex-1 flex-col justify-start lg:justify-center'
                            : 'flex flex-1 flex-col justify-center'
                        : '',
                ]"
            >
                <slot />
            </div>
        </div>

        <!-- Seamless Footer (Desktop Web Only — Mobile uses App Menu Sheet) -->
        <footer
            :class="[
                'relative z-10 hidden w-full border-t border-[#EFE7D4] bg-[#FFFDF8] px-14 text-center text-xs text-[#6E7C79] lg:block',
                isAuthFocusedPage || isCompactPortalPage ? 'py-4' : 'pb-8 pt-6',
            ]"
        >
            <div class="mx-auto flex w-full max-w-[1520px] flex-col items-center justify-between gap-4 sm:flex-row">
                <img src="/images/logo-saans-hijau.png" alt="SAANS — Sekolah Alam Anak Saleh" class="h-8 shrink-0 object-contain sm:h-9" />
                <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1.5 text-[11px] font-semibold">
                    <a
                        v-for="soc in eventMeta.socialLinks"
                        :key="soc.platform"
                        :href="soc.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        :title="`${soc.platform}: ${soc.label}`"
                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[#4D5E5A] transition hover:bg-[#FFF7EF] hover:text-[#D96B27]"
                    >
                        <SocialBrandIcon :platform="soc.platform" :label="soc.label" :url="soc.url" size-class="h-4 w-4 shrink-0" />
                        <span>{{ soc.label }}</span>
                    </a>
                </div>
                <span class="shrink-0 text-[11px]">{{ eventMeta.name }} · {{ eventMeta.tagline }}</span>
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
                                <div class="text-sm font-extrabold text-[#1E242B]">{{ eventMeta.name }}</div>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-[#9A4E16]">{{ eventMeta.organizerName }}</div>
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
                    <div v-if="authSession.loggedIn" class="mt-4 space-y-3">
                        <div
                            class="flex items-center gap-3.5 rounded-2xl border border-[#EEDFB4]/80 bg-gradient-to-br from-[#FFFDF7] to-[#FBF0CE]/55 p-4"
                        >
                            <div class="h-12 w-12 shrink-0 overflow-hidden rounded-full bg-white shadow-sm ring-2 ring-white">
                                <img
                                    src="/images/avatar-login.png"
                                    :alt="authSession.name"
                                    width="48"
                                    height="48"
                                    class="h-full w-full object-cover object-center"
                                />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div :class="['truncate text-[15px] font-extrabold leading-tight', roleTheme.publicBrandTitleClass]">
                                    {{ authSession.name }}
                                </div>
                                <span
                                    class="mt-1 inline-flex items-center rounded-full bg-white/90 px-2.5 py-0.5 text-[11px] font-bold text-[#9A4E16] ring-1 ring-[#EEDFB4]"
                                >
                                    {{ authSession.roleLabel }}
                                </span>
                            </div>
                        </div>

                        <div
                            class="divide-y divide-slate-100 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_2px_12px_rgba(15,23,42,0.03)]"
                        >
                            <Link
                                :href="authSession.profileHref"
                                @click="showMobileSheet = false"
                                class="flex items-center justify-between gap-3 px-4 py-3.5 transition hover:bg-slate-50 active:bg-slate-100"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#FFF5EC] text-[#D96B27]">
                                        <Settings class="h-5 w-5" />
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-[13.5px] font-bold text-[#1E242B]">Profil Akun</div>
                                        <div class="truncate text-xs text-[#64748B]">Kelola informasi &amp; pengaturan akun</div>
                                    </div>
                                </div>
                                <ChevronRight class="h-4 w-4 shrink-0 text-slate-400" />
                            </Link>

                            <button
                                type="button"
                                @click="openNotificationsFromSheet"
                                class="flex w-full cursor-pointer items-center justify-between gap-3 px-4 py-3.5 text-left transition hover:bg-slate-50 active:bg-slate-100"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <span
                                        :class="[
                                            'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl',
                                            notifEnabled ? 'bg-[#FFF5EC] text-[#D96B27]' : 'bg-slate-100 text-slate-500',
                                        ]"
                                    >
                                        <BellRing v-if="notifEnabled" class="h-5 w-5" />
                                        <BellOff v-else class="h-5 w-5" />
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-[13.5px] font-bold text-[#1E242B]">
                                            {{ notifEnabled ? 'Notifikasi' : 'Aktifkan Notifikasi' }}
                                        </div>
                                        <div class="truncate text-xs text-[#64748B]">
                                            {{ notifEnabled ? 'Update tiket & pesanan aktif' : 'Info status tiket & pesanan real-time' }}
                                        </div>
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'shrink-0 rounded-full px-2.5 py-1 text-[11px] font-extrabold',
                                        notifEnabled ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-[#FFF5EC] text-[#D96B27]',
                                    ]"
                                >
                                    {{ notifEnabled ? 'Aktif' : 'Aktifkan' }}
                                </span>
                            </button>
                        </div>

                        <button
                            type="button"
                            @click="handleLogout"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-rose-50 px-4 py-3.5 text-sm font-extrabold text-rose-600 ring-1 ring-rose-200/80 transition hover:bg-rose-100 active:scale-[0.98]"
                        >
                            <LogOut class="h-4 w-4" />
                            <span>Logout</span>
                        </button>
                    </div>

                    <div v-else class="mt-4 rounded-2xl bg-[#FFF7EF] p-4 ring-1 ring-[#F47B25]/20">
                        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A4E16]">Akses Akun GALAKSI</div>
                        <p class="mt-1 text-[11px] text-[#5F6B7A]">1 pintu masuk untuk Pengunjung Umum &amp; Wali Murid SAANS (PAUD, SD, SMP).</p>
                        <div class="mt-2.5 grid grid-cols-2 gap-2">
                            <Link
                                href="/masuk"
                                @click="showMobileSheet = false"
                                class="flex items-center justify-center gap-1.5 rounded-xl bg-[#F47B25] py-2.5 text-xs font-extrabold text-white active:scale-95"
                            >
                                <UserRound class="h-3.5 w-3.5" />
                                <span>Login</span>
                            </Link>
                            <Link
                                href="/register"
                                @click="showMobileSheet = false"
                                class="flex items-center justify-center gap-1.5 rounded-xl bg-white py-2.5 text-xs font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/25 active:scale-95"
                            >
                                <UserPlus class="h-3.5 w-3.5" />
                                <span>Daftar Akun</span>
                            </Link>
                        </div>
                    </div>

                    <!-- App Utilities: PWA Install -->
                    <div v-if="shouldShowPwaTriggers" class="mt-4 overflow-hidden rounded-2xl border border-slate-200/80 bg-[#FAFBF9]">
                        <button
                            type="button"
                            @click="
                                showMobileSheet = false;
                                openPwaInstallSheet();
                            "
                            class="flex w-full cursor-pointer items-center justify-between px-4 py-3 text-xs font-extrabold text-[#D96B27] active:bg-slate-100"
                        >
                            <span class="flex items-center gap-2.5">
                                <Smartphone class="h-4 w-4" />
                                <span>Pasang Aplikasi di HP</span>
                            </span>
                            <span class="bg-[#F47B25]/12 inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold">
                                <Download class="h-3 w-3" />
                                <span>Install</span>
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Mobile Notification Center Bottom Sheet (< 1024px) -->
        <Teleport to="body">
            <div
                v-if="showNotifPanel"
                class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:hidden"
                @click.self="showNotifPanel = false"
            >
                <div
                    class="galaksi-sheet-enter flex max-h-[82dvh] w-full max-w-xl flex-col overflow-hidden rounded-t-[28px] bg-white text-[#1E242B] shadow-2xl"
                >
                    <div class="mx-auto mt-2.5 h-1 w-10 rounded-full bg-slate-200" />

                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-5 pb-3 pt-2.5">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-extrabold text-[#1E242B]">Notifikasi</span>
                            <span
                                v-if="unreadNotifCount > 0"
                                class="rounded-full bg-[#FFF7EF] px-2 py-0.5 text-[10px] font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/25"
                            >
                                {{ unreadNotifCount }} baru
                            </span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button
                                v-if="unreadNotifCount > 0"
                                type="button"
                                @click="markAllNotificationsRead"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-bold text-[#D96B27] active:bg-[#FFF7EF]"
                            >
                                <CheckCheck class="h-3.5 w-3.5" />
                                <span>Baca semua</span>
                            </button>
                            <button
                                type="button"
                                @click="showNotifPanel = false"
                                aria-label="Tutup daftar notifikasi"
                                class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-600"
                            >
                                <X class="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    <div class="flex-1 divide-y divide-slate-100 overflow-y-auto pb-[calc(1rem+env(safe-area-inset-bottom))]">
                        <div v-if="notifLoading" class="flex items-center justify-center gap-2 py-12 text-xs font-semibold text-slate-500">
                            <LoaderCircle class="h-4 w-4 animate-spin text-[#F47B25]" />
                            <span>Memuat notifikasi...</span>
                        </div>
                        <div v-else-if="unreadNotifFeed.length === 0" class="px-6 py-12 text-center">
                            <Bell class="mx-auto h-8 w-8 text-slate-300" />
                            <div class="mt-2.5 text-sm font-bold text-[#1E242B]">
                                {{ notifFeed.length > 0 ? 'Semua notifikasi sudah dibaca' : 'Belum ada notifikasi' }}
                            </div>
                            <p class="mt-1 text-xs leading-relaxed text-[#5F6B7A]">
                                {{
                                    notifFeed.length > 0
                                        ? 'Notifikasi baru terkait e-Ticket, upgrade kursi, atau Bazar akan muncul di sini.'
                                        : 'Pembaruan e-Ticket, upgrade kursi, dan status pesanan Bazar akan muncul di sini.'
                                }}
                            </p>
                        </div>
                        <button
                            v-else
                            v-for="item in unreadNotifFeed"
                            :key="`mob-${item.id}`"
                            type="button"
                            @click="openNotificationTarget(item)"
                            class="flex w-full cursor-pointer items-start gap-3 bg-[#FFF7EF]/65 px-5 py-3.5 text-left transition active:bg-[#FFF7EF]"
                        >
                            <span
                                :class="[
                                    'mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl',
                                    item.category === 'ticket'
                                        ? 'bg-[#FFF3E8] text-[#D96B27]'
                                        : item.category === 'bazar'
                                          ? 'bg-[#FFF7EF] text-[#9A4E16]'
                                          : 'bg-slate-100 text-slate-600',
                                ]"
                            >
                                <Ticket v-if="item.category === 'ticket'" class="h-4 w-4" />
                                <UtensilsCrossed v-else-if="item.category === 'bazar'" class="h-4 w-4" />
                                <BellRing v-else class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <span class="truncate text-xs font-extrabold text-[#1E242B]">{{ item.title }}</span>
                                    <span v-if="!seenNotifIds.includes(item.id)" class="mt-1 h-2 w-2 shrink-0 rounded-full bg-[#F47B25]" />
                                </div>
                                <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-[#5F6B7A]">{{ item.body }}</p>
                                <div class="mt-1 text-[10px] font-semibold text-slate-400">{{ item.time_label }}</div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Mobile & Tablet Floating Pill Bottom Navigation Bar (hidden on focused ticket detail, bazar, & auth modal screens) -->
        <div
            v-if="!isTicketDetailPage && !isAuthModalRoute && !isBazarPage"
            class="pointer-events-none fixed inset-x-0 bottom-0 z-40 px-4 pb-[max(1rem,env(safe-area-inset-bottom))] lg:hidden"
        >
            <nav
                aria-label="Navigasi utama"
                class="pointer-events-auto mx-auto max-w-[396px] rounded-full border border-white/60 bg-white/65 p-1.5 shadow-[0_10px_34px_rgba(15,23,42,0.12),inset_0_1px_0_rgba(255,255,255,0.85)] ring-1 ring-black/[0.05] backdrop-blur-2xl backdrop-saturate-150"
            >
                <div :class="['grid items-center gap-1', bottomNavGridClass]">
                    <Link
                        :href="homeHref"
                        prefetch
                        :class="[
                            'flex flex-col items-center justify-center rounded-full py-2.5 transition-all active:scale-95',
                            isNavActive(homeHref) ? roleTheme.publicMobileNavActivePillClass : 'text-[#5F6B7A]',
                        ]"
                    >
                        <Home :class="['h-[21px] w-[21px]', isNavActive(homeHref) ? roleTheme.publicMobileNavActiveIconClass : 'stroke-[1.8]']" />
                        <span
                            :class="[
                                'mt-1 text-[12px] leading-none',
                                isNavActive(homeHref) ? 'font-bold text-[#1E242B]' : 'font-medium text-[#5F6B7A]',
                            ]"
                        >
                            {{ authSession.loggedIn ? 'Beranda' : 'Home' }}
                        </span>
                    </Link>

                    <Link
                        v-if="publicVisibility.pages.eticket"
                        href="/e-ticket"
                        prefetch
                        :class="[
                            'flex flex-col items-center justify-center rounded-full py-2.5 transition-all active:scale-95',
                            isNavActive('/e-ticket') ? roleTheme.publicMobileNavActivePillClass : 'text-[#5F6B7A]',
                        ]"
                    >
                        <ReceiptText
                            :class="['h-[21px] w-[21px]', isNavActive('/e-ticket') ? roleTheme.publicMobileNavActiveIconClass : 'stroke-[1.8]']"
                        />
                        <span
                            :class="[
                                'mt-1 text-[12px] leading-none',
                                isNavActive('/e-ticket') ? 'font-bold text-[#1E242B]' : 'font-medium text-[#5F6B7A]',
                            ]"
                        >
                            Tiket
                        </span>
                    </Link>

                    <Link
                        v-if="publicVisibility.pages.bazar"
                        href="/bazar"
                        prefetch
                        :class="[
                            'flex flex-col items-center justify-center rounded-full py-2.5 transition-all active:scale-95',
                            isNavActive('/bazar') ? roleTheme.publicMobileNavActivePillClass : 'text-[#5F6B7A]',
                        ]"
                    >
                        <UtensilsCrossed
                            :class="['h-[21px] w-[21px]', isNavActive('/bazar') ? roleTheme.publicMobileNavActiveIconClass : 'stroke-[1.8]']"
                        />
                        <span
                            :class="[
                                'mt-1 text-[12px] leading-none',
                                isNavActive('/bazar') ? 'font-bold text-[#1E242B]' : 'font-medium text-[#5F6B7A]',
                            ]"
                        >
                            Bazar
                        </span>
                    </Link>

                    <button
                        v-if="authSession.loggedIn"
                        type="button"
                        @click="showMobileSheet = true"
                        :class="[
                            'flex cursor-pointer flex-col items-center justify-center rounded-full py-2.5 transition-all active:scale-95',
                            showMobileSheet ? roleTheme.publicMobileNavActivePillClass : 'text-[#5F6B7A]',
                        ]"
                    >
                        <UserRound :class="['h-[21px] w-[21px]', showMobileSheet ? 'stroke-[2.2]' : 'stroke-[1.8]']" />
                        <span :class="['mt-1 text-[12px] leading-none', showMobileSheet ? 'font-bold text-[#1E242B]' : 'font-medium text-[#5F6B7A]']">
                            Profil
                        </span>
                    </button>

                    <Link
                        v-else
                        href="/masuk"
                        prefetch
                        :class="[
                            'flex flex-col items-center justify-center rounded-full py-2.5 transition-all active:scale-95',
                            isNavActive('/masuk') || isNavActive('/login') || isNavActive('/parent/login') || isNavActive('/buyer/login')
                                ? 'bg-[#FFEFE4] text-[#D96B27]'
                                : 'text-[#5F6B7A]',
                        ]"
                    >
                        <LogIn
                            :class="[
                                'h-[21px] w-[21px]',
                                isNavActive('/masuk') || isNavActive('/login') || isNavActive('/parent/login') || isNavActive('/buyer/login')
                                    ? 'stroke-[2.2]'
                                    : 'stroke-[1.8]',
                            ]"
                        />
                        <span
                            :class="[
                                'mt-1 text-[12px] leading-none',
                                isNavActive('/masuk') || isNavActive('/login') || isNavActive('/parent/login') || isNavActive('/buyer/login')
                                    ? 'font-bold text-[#1E242B]'
                                    : 'font-medium text-[#5F6B7A]',
                            ]"
                        >
                            Login
                        </span>
                    </Link>
                </div>
            </nav>
        </div>
    </div>
</template>
