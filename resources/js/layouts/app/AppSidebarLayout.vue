<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { useFlashToast, type FlashPayload } from '@/composables/useFlashToast';
import { usePresenceHeartbeat } from '@/composables/usePresenceHeartbeat';
import { ROLE_THEMES, syncDocumentThemeColor, useRoleTheme } from '@/composables/useRoleTheme';
import type { BreadcrumbItemType } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    Award,
    Bike,
    BookOpenText,
    Camera,
    CheckCircle2,
    Coins,
    Eye,
    Home,
    LayoutDashboard,
    LayoutGrid,
    LogOut,
    MapPin,
    QrCode,
    Radio,
    ReceiptText,
    RotateCcw,
    ScanLine,
    Sliders,
    Sparkles,
    Store,
    Ticket,
    UserCog,
    Users,
    X,
    XCircle,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage<{
    auth?: { user?: { name?: string; email?: string; role?: string } };
    flash?: FlashPayload;
}>();
const toastItem = ref<{ id: number; tone: 'success' | 'error'; text: string } | null>(null);
let toastTimer: number | null = null;
let toastCounter = 0;

function showToast(tone: 'success' | 'error', text: string) {
    toastCounter += 1;
    toastItem.value = { id: toastCounter, tone, text };
    if (toastTimer !== null && typeof window !== 'undefined') {
        window.clearTimeout(toastTimer);
        toastTimer = null;
    }
    if (typeof window !== 'undefined') {
        toastTimer = window.setTimeout(
            () => {
                toastItem.value = null;
                toastTimer = null;
            },
            tone === 'error' ? 6000 : 4000,
        );
    }
}

function dismissToast() {
    if (toastTimer !== null && typeof window !== 'undefined') {
        window.clearTimeout(toastTimer);
        toastTimer = null;
    }
    toastItem.value = null;
}

onBeforeUnmount(() => {
    if (toastTimer !== null && typeof window !== 'undefined') {
        window.clearTimeout(toastTimer);
    }
});

const showAdminMobileMenu = ref(false);

const staffUser = computed(() => page.props.auth?.user ?? null);
const role = computed(() => staffUser.value?.role || '');
const isSuperAdmin = computed(() => role.value === 'super_admin');
const isAdmin = computed(() => role.value === 'super_admin' || role.value === 'admin');
const { roleTheme } = useRoleTheme();

usePresenceHeartbeat(() => Boolean(staffUser.value));

const currentUrl = computed(() => page.url || '');
const backofficeTheme = computed(() => {
    if (currentUrl.value.startsWith('/gate')) return ROLE_THEMES.gate_officer;
    if (currentUrl.value.startsWith('/hub')) return ROLE_THEMES.hub_officer;
    if (currentUrl.value.startsWith('/tenant')) return ROLE_THEMES.tenant;
    if (currentUrl.value.startsWith('/runner')) return ROLE_THEMES.runner;
    return roleTheme.value;
});

function syncBackofficeThemeColor() {
    syncDocumentThemeColor(backofficeTheme.value.themeColorHex);
}
const isDashboardActive = computed(() => currentUrl.value.startsWith('/dashboard'));
const isOnlineUsersActive = computed(() => currentUrl.value.startsWith('/admin/online-users'));
const hasDedicatedMobileNav = computed(
    () =>
        currentUrl.value.startsWith('/gate') ||
        currentUrl.value.startsWith('/tenant') ||
        currentUrl.value.startsWith('/runner') ||
        currentUrl.value.startsWith('/hub'),
);
const currentAdminTab = computed(() => {
    if (!currentUrl.value.startsWith('/admin') || isOnlineUsersActive.value) return '';
    const q = currentUrl.value.split('?')[1] || '';
    const params = new URLSearchParams(q);
    return params.get('tab') || 'overview';
});

const isTicketBottomActive = computed(() => ['ticket-sales', 'eticket', 'families'].includes(currentAdminTab.value));
const isBazarBottomActive = computed(() => ['bazar', 'logistics', 'finance', 'sponsors'].includes(currentAdminTab.value));
const isMoreBottomActive = computed(
    () =>
        showAdminMobileMenu.value ||
        isOnlineUsersActive.value ||
        [
            'users',
            'visibility',
            'landing',
            'info-pages',
            'coverages',
            'payment-tests',
            ...(isSuperAdmin.value ? ['data-reset', 'integrations'] : []),
        ].includes(currentAdminTab.value),
);

const adminMenuGroups = computed(() => [
    {
        title: 'Ringkasan & Gate',
        items: [
            { title: 'Dashboard', desc: 'KPI & Status', href: '/dashboard', icon: Home, match: 'dashboard' },
            { title: 'Live Order', desc: 'Monitor F&B', href: '/admin', icon: LayoutDashboard, match: 'overview' },
            { title: 'User Online', desc: 'Aktivitas Real-Time', href: '/admin/online-users', icon: Radio, match: 'online-users' },
            { title: 'Keuangan', desc: 'Bazar & Ticketing', href: '/admin?tab=finance', icon: Coins, match: 'finance' },
            { title: 'Gate Check-in', desc: 'Scan QR Tiket', href: '/gate', icon: ScanLine, match: 'gate' },
            { title: 'Hub Bazar', desc: 'Pickup Runner', href: '/hub', icon: MapPin, match: 'hub' },
        ],
    },
    {
        title: 'Tiket & Wali Murid',
        items: [
            { title: 'Transaksi & Kursi', desc: 'Order & VVIP', href: '/admin?tab=ticket-sales', icon: ReceiptText, match: 'ticket-sales' },
            { title: 'Kelas & Kuota', desc: 'Harga & Tier', href: '/admin?tab=eticket', icon: Ticket, match: 'eticket' },
            { title: 'Wali Murid KK', desc: 'Kuota Gratis', href: '/admin?tab=families', icon: Users, match: 'families' },
        ],
    },
    {
        title: 'Bazar, Konten & Sistem',
        items: [
            { title: 'Tenant & Menu', desc: 'Bazar & Booth', href: '/admin?tab=bazar', icon: Store, match: 'bazar' },
            { title: 'Hub & Runner', desc: 'Komisi & Kurir', href: '/admin?tab=logistics', icon: Bike, match: 'logistics' },
            { title: 'Sponsor & Mitra', desc: 'Logo & Inquiry', href: '/admin?tab=sponsors', icon: Award, match: 'sponsors' },
            { title: 'Menu & Visibilitas', desc: 'Tampil/Sembunyi', href: '/admin?tab=visibility', icon: Eye, match: 'visibility' },
            { title: 'Beranda & Rundown', desc: 'Konten Acara', href: '/admin?tab=landing', icon: Sparkles, match: 'landing' },
            { title: 'Info Acara & Venue', desc: 'Kartu & Halaman', href: '/admin?tab=info-pages', icon: BookOpenText, match: 'info-pages' },
            { title: 'Liputan & Live', desc: 'Foto & Video', href: '/admin?tab=coverages', icon: Camera, match: 'coverages' },
            { title: 'Manajemen User', desc: 'Akun & Role', href: '/admin?tab=users', icon: UserCog, match: 'users' },
            { title: 'Uji Bayar & Reimburse', desc: 'Tes QRIS Terisolasi', href: '/admin?tab=payment-tests', icon: QrCode, match: 'payment-tests' },
            ...(isSuperAdmin.value
                ? [
                      { title: 'Reset Data', desc: 'Pilih Per Modul', href: '/admin?tab=data-reset', icon: RotateCcw, match: 'data-reset' },
                      { title: 'Integrasi & .env', desc: 'WINPAY & WA', href: '/admin?tab=integrations', icon: Sliders, match: 'integrations' },
                  ]
                : []),
        ],
    },
]);

const activeMobileMenuGroups = computed(() => {
    if (isAdmin.value) return adminMenuGroups.value;

    const r = role.value;
    const portalItems: Array<{ title: string; desc: string; href: string; icon: unknown; match: string }> = [];

    if (r === 'gate_officer') {
        portalItems.push({ title: 'Meja Resepsionis', desc: 'Scan QR & Check-in', href: '/gate', icon: ScanLine, match: 'gate' });
        portalItems.push({ title: 'Hub Bazar', desc: 'Serah-terima F&B', href: '/hub', icon: MapPin, match: 'hub' });
    } else if (r === 'hub_officer') {
        portalItems.push({ title: 'Hub Bazar', desc: 'Serah-terima F&B', href: '/hub', icon: MapPin, match: 'hub' });
        portalItems.push({ title: 'Meja Resepsionis', desc: 'Scan QR & Check-in', href: '/gate', icon: ScanLine, match: 'gate' });
    } else if (r === 'tenant') {
        portalItems.push({ title: 'Portal Tenant', desc: 'Pesanan & Menu', href: '/tenant', icon: Store, match: 'tenant' });
    } else if (r === 'runner') {
        portalItems.push({ title: 'Portal Runner', desc: 'Antar Pesanan', href: '/runner', icon: Bike, match: 'runner' });
    }

    return portalItems.length > 0 ? [{ title: 'Portal Petugas', items: portalItems }] : [];
});

function isAdminMenuItemActive(match: string): boolean {
    if (match === 'dashboard') return isDashboardActive.value;
    if (match === 'online-users') return isOnlineUsersActive.value;
    if (match === 'gate') return currentUrl.value.startsWith('/gate');
    if (match === 'hub') return currentUrl.value.startsWith('/hub');
    if (match === 'tenant') return currentUrl.value.startsWith('/tenant');
    if (match === 'runner') return currentUrl.value.startsWith('/runner');
    return currentAdminTab.value === match;
}

onMounted(() => {
    syncBackofficeThemeColor();
});

watch(backofficeTheme, () => {
    syncBackofficeThemeColor();
});

watch(currentUrl, () => {
    showAdminMobileMenu.value = false;
    syncBackofficeThemeColor();
});

useFlashToast(
    () => page.props.flash,
    (tone, message) => showToast(tone, message),
);
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent
            variant="sidebar"
            :class="[
                'bg-[#F8F9FB] dark:bg-background md:bg-background',
                isAdmin && !hasDedicatedMobileNav ? 'pb-[calc(5.75rem+env(safe-area-inset-bottom))] md:pb-0' : '',
            ]"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" @open-mobile-menu="showAdminMobileMenu = true">
                <template v-if="$slots['header-mobile-actions']" #mobile-actions>
                    <slot name="header-mobile-actions" />
                </template>
            </AppSidebarHeader>
            <slot />
        </AppContent>
    </AppShell>

    <!-- Floating Toast Notification -->
    <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="translate-y-2 opacity-0 sm:translate-x-4 sm:translate-y-0"
        enter-to-class="translate-y-0 opacity-100 sm:translate-x-0"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div
            v-if="toastItem"
            :key="toastItem.id"
            role="status"
            aria-live="polite"
            class="fixed inset-x-4 top-[64px] z-50 flex items-start gap-2.5 rounded-2xl border px-4 py-3 text-xs font-bold shadow-lg backdrop-blur-md sm:inset-x-auto sm:right-5 sm:top-[68px] sm:w-full sm:max-w-sm"
            :class="
                toastItem.tone === 'success'
                    ? 'border-emerald-500/40 bg-emerald-50/95 text-emerald-900 dark:border-emerald-700/60 dark:bg-emerald-950/95 dark:text-emerald-100'
                    : 'border-rose-500/40 bg-rose-50/95 text-rose-900 dark:border-rose-700/60 dark:bg-rose-950/95 dark:text-rose-100'
            "
        >
            <CheckCircle2 v-if="toastItem.tone === 'success'" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
            <XCircle v-else class="mt-0.5 h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400" />
            <div class="flex-1 leading-relaxed">{{ toastItem.text }}</div>
            <button
                type="button"
                @click="dismissToast"
                aria-label="Tutup notifikasi"
                class="cursor-pointer rounded-lg p-0.5 opacity-60 transition hover:bg-muted hover:opacity-100"
            >
                <X class="h-3.5 w-3.5" />
            </button>
        </div>
    </Transition>

    <!-- Floating Glass Pill Mobile Bottom Navigation Bar (Admin & Super Admin outside dedicated portals) -->
    <div
        v-if="isAdmin && !hasDedicatedMobileNav"
        class="pointer-events-none fixed inset-x-0 bottom-0 z-40 px-4 pb-[max(1rem,env(safe-area-inset-bottom))] md:hidden"
    >
        <nav
            aria-label="Navigasi Admin Mobile"
            class="pointer-events-auto mx-auto max-w-[396px] rounded-full border border-white/60 bg-white/75 p-1.5 shadow-[0_10px_34px_rgba(15,23,42,0.12),inset_0_1px_0_rgba(255,255,255,0.85)] ring-1 ring-black/[0.05] backdrop-blur-2xl backdrop-saturate-150 dark:border-white/15 dark:bg-card/85"
        >
            <div class="grid grid-cols-5 items-center gap-1">
                <Link
                    href="/dashboard"
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                        isDashboardActive
                            ? roleTheme.publicMobileNavActivePillClass
                            : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                    ]"
                >
                    <Home :class="['h-4 w-4 transition', isDashboardActive ? roleTheme.publicMobileNavActiveIconClass : '']" />
                    <span>Ringkas</span>
                </Link>

                <Link
                    href="/admin"
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                        currentAdminTab === 'overview'
                            ? roleTheme.publicMobileNavActivePillClass
                            : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                    ]"
                >
                    <LayoutDashboard
                        :class="['h-4 w-4 transition', currentAdminTab === 'overview' ? roleTheme.publicMobileNavActiveIconClass : '']"
                    />
                    <span>Order</span>
                </Link>

                <Link
                    href="/admin?tab=ticket-sales"
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                        isTicketBottomActive
                            ? roleTheme.publicMobileNavActivePillClass
                            : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                    ]"
                >
                    <ReceiptText :class="['h-4 w-4 transition', isTicketBottomActive ? roleTheme.publicMobileNavActiveIconClass : '']" />
                    <span>Tiket</span>
                </Link>

                <Link
                    href="/admin?tab=bazar"
                    :class="[
                        'flex flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                        isBazarBottomActive
                            ? roleTheme.publicMobileNavActivePillClass
                            : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                    ]"
                >
                    <Store :class="['h-4 w-4 transition', isBazarBottomActive ? roleTheme.publicMobileNavActiveIconClass : '']" />
                    <span>Bazar</span>
                </Link>

                <button
                    type="button"
                    @click="showAdminMobileMenu = true"
                    :class="[
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                        isMoreBottomActive
                            ? roleTheme.publicMobileNavActivePillClass
                            : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                    ]"
                >
                    <LayoutGrid :class="['h-4 w-4 transition', isMoreBottomActive ? roleTheme.publicMobileNavActiveIconClass : '']" />
                    <span>Menu</span>
                </button>
            </div>
        </nav>
    </div>

    <!-- Bottom Sheet Drawer: Semua Menu Panel & Portal Petugas -->
    <Teleport to="body">
        <div
            v-if="showAdminMobileMenu"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 md:hidden"
            @click.self="showAdminMobileMenu = false"
        >
            <div
                class="galaksi-sheet-enter max-h-[88dvh] w-full overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-background p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-2xl dark:border-border"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted-foreground/25" />
                <div class="flex items-center justify-between gap-2 border-b pb-3.5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="truncate text-sm font-black text-foreground">{{ staffUser?.name || 'Admin Panitia' }}</span>
                            <span :class="['rounded-full px-2 py-0.5 text-[9.5px] font-extrabold uppercase tracking-wider', roleTheme.badgeClass]">
                                {{ roleTheme.badgeLabel }}
                            </span>
                        </div>
                        <div class="truncate text-[11px] font-medium text-muted-foreground">{{ staffUser?.email || 'GALAKSI 2027' }}</div>
                    </div>
                    <button
                        type="button"
                        @click="showAdminMobileMenu = false"
                        class="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-full bg-muted text-muted-foreground"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="mt-4 space-y-4">
                    <div v-for="group in activeMobileMenuGroups" :key="group.title">
                        <div class="mb-2 text-[10px] font-extrabold uppercase tracking-[0.16em] text-muted-foreground">{{ group.title }}</div>
                        <div class="grid grid-cols-2 gap-2">
                            <Link
                                v-for="item in group.items"
                                :key="item.href"
                                :href="item.href"
                                @click="showAdminMobileMenu = false"
                                :class="[
                                    'flex items-center gap-2.5 rounded-2xl border p-3 transition active:scale-95',
                                    isAdminMenuItemActive(item.match)
                                        ? 'border-primary/40 bg-primary/5 text-primary'
                                        : 'border-slate-200/80 bg-card text-foreground dark:border-border',
                                ]"
                            >
                                <span
                                    :class="[
                                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-xl',
                                        isAdminMenuItemActive(item.match) ? 'bg-primary text-primary-foreground' : 'bg-muted text-foreground/80',
                                    ]"
                                >
                                    <component :is="item.icon" class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold">{{ item.title }}</div>
                                    <div class="truncate text-[10px] text-muted-foreground">{{ item.desc }}</div>
                                </div>
                            </Link>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 border-t pt-3.5">
                        <Link
                            href="/settings/profile"
                            @click="showAdminMobileMenu = false"
                            class="flex items-center justify-center gap-1.5 rounded-2xl border bg-card py-2.5 text-[11px] font-bold text-foreground active:scale-95"
                        >
                            <UserCog class="h-3.5 w-3.5 text-primary" />
                            <span>Akun</span>
                        </Link>
                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            class="flex cursor-pointer items-center justify-center gap-1.5 rounded-2xl border border-rose-200 bg-rose-50 py-2.5 text-[11px] font-bold text-rose-600 active:scale-95 dark:border-rose-900/40 dark:bg-rose-950/30"
                        >
                            <LogOut class="h-3.5 w-3.5" />
                            <span>Keluar</span>
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
