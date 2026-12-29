<script setup lang="ts">
import TicketPriceMaskToggleCard from '@/components/TicketPriceMaskToggleCard.vue';
import { useRoleTheme } from '@/composables/useRoleTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatRupiah } from '@/lib/galaksiFormat';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowUpRight,
    Award,
    CheckCircle2,
    Coins,
    Crown,
    FileText,
    FlaskConical,
    LayoutDashboard,
    MapPin,
    MessageSquare,
    Radio,
    ReceiptText,
    RefreshCw,
    ScanLine,
    ShieldCheck,
    Sliders,
    Sparkles,
    Store,
    Ticket,
    UserCog,
    Users,
    UtensilsCrossed,
    Zap,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface TierSummary {
    id: number;
    code: string;
    name: string;
    wristband_color: string | null;
    quota: number;
    sold_count: number;
    reserved_count: number;
    available_quota: number;
    checked_in_count: number;
}

const props = defineProps<{
    role?: string;
    event?: {
        id: number;
        name: string;
        venue_name: string | null;
        ticket_sales_open: boolean;
        fb_sales_open: boolean;
    } | null;
    summary?: {
        tickets_sold: number;
        tickets_checked_in: number;
        ticket_revenue: number;
        vvip_available: number;
        vvip_total: number;
        fb_orders_active: number;
        fb_gross: number;
        fb_commission: number;
        pending_tenants: number;
        active_tenants: number;
        online_runners: number;
        new_sponsor_inquiries: number;
        active_sponsors: number;
        active_users?: number;
    };
    tiers?: TierSummary[];
    activePaymentMode?: 'manual_sim' | 'winpay_sandbox' | 'winpay_production';
    integrations?: {
        payment_driver: string;
        winpay_env?: 'sandbox' | 'production';
        active_mode?: 'manual_sim' | 'winpay_sandbox' | 'winpay_production';
        sandbox_ready?: boolean;
        production_ready?: boolean;
        sandbox_missing?: string[];
        production_missing?: string[];
        whatsapp_driver: string;
        broadcast_connection: string;
    } | null;
}>();

const isSuperAdmin = computed(() => props.role === 'super_admin');
const { roleTheme } = useRoleTheme();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

const isRefreshing = ref(false);
const switchingPaymentMode = ref(false);
const paymentModeError = ref('');

const activePaymentMode = computed<'manual_sim' | 'winpay_sandbox' | 'winpay_production'>(() => {
    if (props.integrations?.active_mode) return props.integrations.active_mode;
    if (props.activePaymentMode) return props.activePaymentMode;
    if (props.integrations?.payment_driver === 'winpay') {
        return props.integrations.winpay_env === 'production' ? 'winpay_production' : 'winpay_sandbox';
    }
    return 'manual_sim';
});

const activePaymentBadge = computed(() => {
    if (activePaymentMode.value === 'winpay_production') {
        return { label: 'QRIS: Production', pillClass: 'bg-emerald-400/25 text-emerald-100' };
    }
    if (activePaymentMode.value === 'winpay_sandbox') {
        return { label: 'QRIS: Sandbox', pillClass: 'bg-amber-400/25 text-amber-100' };
    }
    return { label: 'Bayar: Simulasi', pillClass: 'bg-white/15 text-white' };
});

function switchPaymentMode(mode: 'manual_sim' | 'winpay_sandbox' | 'winpay_production') {
    if (switchingPaymentMode.value || activePaymentMode.value === mode) return;
    if (
        mode === 'winpay_production' &&
        !window.confirm('Aktifkan mode WINPAY PRODUCTION (QRIS uang asli)? Pastikan Sandbox sudah lolos uji dan Callback URL terdaftar.')
    ) {
        return;
    }

    paymentModeError.value = '';
    switchingPaymentMode.value = true;
    router.post(
        '/admin/env-settings/payment-mode',
        { mode },
        {
            preserveScroll: true,
            onError: (errs) => {
                paymentModeError.value = errs.payment_mode || errs.mode || 'Gagal mengganti mode pembayaran.';
            },
            onFinish: () => {
                switchingPaymentMode.value = false;
            },
        },
    );
}

function refreshDashboard() {
    isRefreshing.value = true;
    router.reload({
        only: ['summary', 'tiers', 'event', 'integrations'],
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function tierBarClass(color: string | null): string {
    switch (color) {
        case 'amber':
            return 'bg-amber-500';
        case 'violet':
            return 'bg-rose-600';
        case 'sky':
            return 'bg-sky-600';
        default:
            return 'bg-emerald-600';
    }
}

function tierDotClass(color: string | null): string {
    switch (color) {
        case 'amber':
            return 'bg-amber-500';
        case 'violet':
            return 'bg-rose-600';
        case 'sky':
            return 'bg-sky-600';
        default:
            return 'bg-emerald-600';
    }
}

const totalQuotaSummary = computed(() => {
    const list = props.tiers || [];
    const quota = list.reduce((acc, t) => acc + (t.quota || 0), 0);
    const sold = list.reduce((acc, t) => acc + (t.sold_count || 0), 0);
    const checkedIn = list.reduce((acc, t) => acc + (t.checked_in_count || 0), 0);
    const available = list.reduce((acc, t) => acc + (t.available_quota || 0), 0);
    const percent = quota > 0 ? Math.round((sold / quota) * 1000) / 10 : 0;
    return { quota, sold, checkedIn, available, percent };
});

function tierOccupancyPercent(t: TierSummary): number {
    if (!t.quota || t.quota <= 0) return 0;
    return Math.min(100, Math.round(((t.sold_count + t.reserved_count) / t.quota) * 1000) / 10);
}
</script>

<template>
    <Head title="Dashboard Admin - GALAKSI" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-full space-y-4 p-3.5 sm:space-y-5 sm:p-6">
            <!-- Mobile Android Executive Header (< md) -->
            <div :class="['rounded-3xl bg-gradient-to-br p-4 shadow-md md:hidden', roleTheme.heroGradient, roleTheme.heroTextClass]">
                <div class="flex items-start justify-between gap-2.5">
                    <div class="min-w-0">
                        <span
                            :class="[
                                'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider',
                                roleTheme.heroBadgeClass,
                            ]"
                        >
                            <Sparkles class="h-3 w-3 shrink-0" />
                            <span>{{ role === 'super_admin' ? 'Super Admin' : 'Admin Panitia' }}</span>
                        </span>
                        <h1 class="mt-1.5 truncate text-lg font-black tracking-tight">{{ event?.name || 'GALAKSI 2027' }}</h1>
                        <p :class="['truncate text-[11px]', roleTheme.heroSubtextClass]">{{ event?.venue_name || 'Graha Cakrawala UM' }}</p>
                    </div>
                    <button
                        type="button"
                        @click="refreshDashboard"
                        :disabled="isRefreshing"
                        aria-label="Muat ulang ringkasan"
                        class="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-2xl bg-white/15 text-white transition active:scale-90 disabled:opacity-50"
                    >
                        <RefreshCw :class="['h-4 w-4', isRefreshing ? 'animate-spin' : '']" />
                    </button>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-1.5 text-[10px] font-bold">
                    <span
                        :class="[
                            'rounded-full px-2.5 py-0.5',
                            event?.ticket_sales_open ? 'bg-emerald-400/20 text-emerald-100' : 'bg-rose-500/30 text-rose-100',
                        ]"
                    >
                        Tiket: {{ event?.ticket_sales_open ? 'Buka' : 'Tutup' }}
                    </span>
                    <span
                        :class="[
                            'rounded-full px-2.5 py-0.5',
                            event?.fb_sales_open ? 'bg-[#F2C24E]/25 text-[#F2C24E]' : 'bg-rose-500/30 text-rose-100',
                        ]"
                    >
                        Bazar F&amp;B: {{ event?.fb_sales_open ? 'Buka' : 'Tutup' }}
                    </span>
                    <span v-if="isSuperAdmin" :class="['rounded-full px-2.5 py-0.5', activePaymentBadge.pillClass]">
                        {{ activePaymentBadge.label }}
                    </span>
                </div>

                <div class="mt-3 grid grid-cols-2 gap-2">
                    <Link
                        href="/admin"
                        class="flex h-9 items-center justify-center gap-1.5 rounded-2xl bg-[#F2C24E] px-3 text-xs font-black text-[#052920] active:scale-95"
                    >
                        <LayoutDashboard class="h-3.5 w-3.5" />
                        <span>Live Order</span>
                    </Link>
                    <Link
                        href="/gate"
                        class="flex h-9 items-center justify-center gap-1.5 rounded-2xl bg-white/15 px-3 text-xs font-extrabold text-white ring-1 ring-white/20 active:scale-95"
                    >
                        <ScanLine :class="['h-3.5 w-3.5', roleTheme.heroAccentTextClass]" />
                        <span>Gate Scan</span>
                    </Link>
                </div>
            </div>

            <!-- Desktop Executive Welcome Header (>= md) -->
            <div
                :class="[
                    'hidden rounded-2xl border border-slate-200/90 bg-card p-6 shadow-sm dark:border-border md:block',
                    roleTheme.desktopBorderAccentClass,
                ]"
            >
                <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                    <div>
                        <p :class="['text-[11px] font-extrabold uppercase tracking-[0.14em]', roleTheme.desktopEyebrowClass]">
                            {{ role === 'super_admin' ? 'Super Admin' : 'Admin Panitia' }}
                        </p>
                        <h1 class="mt-1 text-2xl font-black tracking-tight text-foreground">
                            {{ event?.name || 'GALAKSI 2027' }}
                        </h1>
                        <p class="mt-1 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                            <MapPin class="h-3.5 w-3.5 text-primary" />
                            <span>{{ event?.venue_name || 'Graha Cakrawala UM' }}</span>
                        </p>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="refreshDashboard"
                            :disabled="isRefreshing"
                            title="Muat ulang ringkasan"
                            class="inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-background px-3.5 text-xs font-bold text-foreground transition hover:bg-muted disabled:opacity-50 dark:border-border"
                        >
                            <RefreshCw :class="['h-3.5 w-3.5 text-muted-foreground', isRefreshing ? 'animate-spin' : '']" />
                            <span>Refresh</span>
                        </button>
                        <Link
                            href="/admin"
                            class="inline-flex h-9 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-extrabold text-primary-foreground shadow-sm transition hover:opacity-90"
                        >
                            <LayoutDashboard class="h-3.5 w-3.5" />
                            <span>Live Order</span>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Mobile Android App Launcher Grid (< md) -->
            <div class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-3.5 dark:border-border md:hidden">
                <div class="mb-2.5 flex items-center justify-between px-0.5">
                    <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-muted-foreground">
                        {{ isSuperAdmin ? 'Menu Utama Superadmin' : 'Menu Utama Admin' }}
                    </span>
                    <Link href="/admin?tab=finance" class="text-[11px] font-bold text-primary">Keuangan →</Link>
                </div>
                <div class="grid grid-cols-4 gap-2 text-center">
                    <Link href="/admin" class="flex flex-col items-center gap-1 rounded-2xl p-1.5 transition hover:bg-muted/60 active:scale-95">
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">
                            <LayoutDashboard class="h-5 w-5" />
                        </span>
                        <span class="line-clamp-1 text-[10px] font-bold text-foreground">Live Order</span>
                    </Link>

                    <Link
                        href="/admin?tab=ticket-sales"
                        class="flex flex-col items-center gap-1 rounded-2xl p-1.5 transition hover:bg-muted/60 active:scale-95"
                    >
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-sky-500/15 text-sky-700 dark:text-sky-300">
                            <ReceiptText class="h-5 w-5" />
                        </span>
                        <span class="line-clamp-1 text-[10px] font-bold text-foreground">Transaksi</span>
                    </Link>

                    <Link
                        href="/admin?tab=families"
                        class="flex flex-col items-center gap-1 rounded-2xl p-1.5 transition hover:bg-muted/60 active:scale-95"
                    >
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-amber-500/15 text-amber-700 dark:text-amber-300">
                            <Users class="h-5 w-5" />
                        </span>
                        <span class="line-clamp-1 text-[10px] font-bold text-foreground">Wali Murid</span>
                    </Link>

                    <Link
                        href="/admin?tab=users"
                        class="flex flex-col items-center gap-1 rounded-2xl p-1.5 transition hover:bg-muted/60 active:scale-95"
                    >
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-violet-500/15 text-violet-700 dark:text-violet-300">
                            <UserCog class="h-5 w-5" />
                        </span>
                        <span class="line-clamp-1 text-[10px] font-bold text-foreground">User</span>
                    </Link>

                    <Link href="/gate" class="flex flex-col items-center gap-1 rounded-2xl p-1.5 transition hover:bg-muted/60 active:scale-95">
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-teal-500/15 text-teal-700 dark:text-teal-300">
                            <ScanLine class="h-5 w-5" />
                        </span>
                        <span class="line-clamp-1 text-[10px] font-bold text-foreground">Gate Scan</span>
                    </Link>

                    <Link href="/hub" class="flex flex-col items-center gap-1 rounded-2xl p-1.5 transition hover:bg-muted/60 active:scale-95">
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-orange-500/15 text-orange-700 dark:text-orange-300">
                            <MapPin class="h-5 w-5" />
                        </span>
                        <span class="line-clamp-1 text-[10px] font-bold text-foreground">Hub Bazar</span>
                    </Link>

                    <Link
                        href="/admin?tab=bazar"
                        class="flex flex-col items-center gap-1 rounded-2xl p-1.5 transition hover:bg-muted/60 active:scale-95"
                    >
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-rose-500/15 text-rose-700 dark:text-rose-300">
                            <Store class="h-5 w-5" />
                        </span>
                        <span class="line-clamp-1 text-[10px] font-bold text-foreground">Tenant F&amp;B</span>
                    </Link>

                    <Link
                        v-if="isSuperAdmin"
                        href="/admin?tab=integrations"
                        class="flex flex-col items-center gap-1 rounded-2xl p-1.5 transition hover:bg-muted/60 active:scale-95"
                    >
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-500/15 text-slate-700 dark:text-slate-300">
                            <Sliders class="h-5 w-5" />
                        </span>
                        <span class="line-clamp-1 text-[10px] font-bold text-foreground">Sistem .env</span>
                    </Link>
                </div>
            </div>

            <!-- Primary KPI Grid -->
            <div class="grid grid-cols-2 gap-3 sm:gap-3.5 xl:grid-cols-6">
                <div
                    class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-slate-300 dark:border-border"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-[11px] font-semibold text-muted-foreground">Tiket Terisi</span>
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"
                        >
                            <Ticket class="h-3.5 w-3.5" />
                        </span>
                    </div>
                    <div class="mt-2 text-2xl font-black tabular-nums tracking-tight text-foreground">{{ summary?.tickets_sold ?? 0 }}</div>
                    <div class="mt-1.5 text-[11px] font-medium text-muted-foreground">
                        Check-in: <span class="font-bold text-emerald-600">{{ summary?.tickets_checked_in ?? 0 }}</span>
                    </div>
                </div>

                <div
                    class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-slate-300 dark:border-border"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-[11px] font-semibold text-muted-foreground">Kursi VVIP Sisa</span>
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-600 dark:text-amber-300">
                            <Crown class="h-3.5 w-3.5" />
                        </span>
                    </div>
                    <div class="mt-2 text-2xl font-black tabular-nums tracking-tight text-amber-600">
                        {{ summary?.vvip_available ?? 0 }}
                        <span class="text-xs font-semibold text-muted-foreground">/ {{ summary?.vvip_total ?? 0 }}</span>
                    </div>
                    <div class="mt-1.5 text-[11px] font-medium text-muted-foreground">
                        Terjual:
                        <span class="font-bold text-foreground">{{ Math.max(0, (summary?.vvip_total ?? 0) - (summary?.vvip_available ?? 0)) }}</span>
                        kursi
                    </div>
                </div>

                <div
                    class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-slate-300 dark:border-border"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-[11px] font-semibold text-muted-foreground">Pemasukan Tiket</span>
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"
                        >
                            <Coins class="h-3.5 w-3.5" />
                        </span>
                    </div>
                    <div class="mt-2 truncate text-lg font-black tabular-nums tracking-tight text-foreground sm:text-xl">
                        {{ formatRupiah(summary?.ticket_revenue ?? 0) }}
                    </div>
                    <div class="mt-1.5 text-[11px] font-medium text-muted-foreground">Total transaksi lunas</div>
                </div>

                <div
                    class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-slate-300 dark:border-border"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-[11px] font-semibold text-muted-foreground">Order F&amp;B Aktif</span>
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-cyan-500/10 text-cyan-600 dark:text-cyan-300">
                            <UtensilsCrossed class="h-3.5 w-3.5" />
                        </span>
                    </div>
                    <div class="mt-2 text-2xl font-black tabular-nums tracking-tight text-cyan-600">{{ summary?.fb_orders_active ?? 0 }}</div>
                    <div class="mt-1.5 truncate text-[11px] font-medium text-muted-foreground">
                        Omzet: <span class="font-bold text-foreground">{{ formatRupiah(summary?.fb_gross ?? 0) }}</span>
                    </div>
                </div>

                <div
                    class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-slate-300 dark:border-border"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-[11px] font-semibold text-muted-foreground">Tenant Bazar</span>
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-500/10 text-slate-700 dark:text-slate-300">
                            <Store class="h-3.5 w-3.5" />
                        </span>
                    </div>
                    <div class="mt-2 text-2xl font-black tabular-nums tracking-tight text-foreground">{{ summary?.active_tenants ?? 0 }}</div>
                    <div class="mt-1.5 text-[11px] font-semibold text-amber-600">Pending verifikasi: {{ summary?.pending_tenants ?? 0 }}</div>
                </div>

                <div
                    class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-slate-300 dark:border-border"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-[11px] font-semibold text-muted-foreground">Sponsor &amp; Mitra</span>
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-600 dark:text-amber-300">
                            <Award class="h-3.5 w-3.5" />
                        </span>
                    </div>
                    <div class="mt-2 text-2xl font-black tabular-nums tracking-tight text-foreground">{{ summary?.active_sponsors ?? 0 }}</div>
                    <div class="mt-1.5 text-[11px] font-medium text-muted-foreground">
                        Pengajuan Baru: <span class="font-bold text-foreground">{{ summary?.new_sponsor_inquiries ?? 0 }}</span>
                    </div>
                </div>
            </div>

            <!-- Middle Grid: Quota Progress + Integration Health -->
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12 lg:gap-5">
                <div
                    class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-card p-5 shadow-sm dark:border-border lg:col-span-7"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-black text-foreground">Status Kuota &amp; Check-in per Kelas</h2>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">
                                    Pantauan kapasitas tiket terjual dan kehadiran gate secara langsung.
                                </p>
                            </div>
                            <Link
                                href="/admin?tab=eticket"
                                class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-slate-200 bg-background px-2.5 py-1 text-[11px] font-bold text-foreground transition hover:border-primary hover:text-primary dark:border-border"
                            >
                                <span>Kelola</span>
                                <ArrowUpRight class="h-3 w-3" />
                            </Link>
                        </div>

                        <div class="mt-4 space-y-3">
                            <div
                                v-for="t in tiers || []"
                                :key="t.id"
                                class="rounded-xl border border-slate-200/70 bg-slate-50/60 p-3.5 transition hover:border-slate-300 dark:border-border dark:bg-muted/20"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <div class="flex items-center gap-2">
                                        <span :class="['h-2.5 w-2.5 rounded-full', tierDotClass(t.wristband_color)]" />
                                        <span class="font-extrabold text-foreground">{{ t.name }}</span>
                                        <span class="font-mono text-[11px] font-semibold text-muted-foreground"
                                            >({{ tierOccupancyPercent(t) }}%)</span
                                        >
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2.5 text-[11px] text-muted-foreground">
                                        <span
                                            >Terjual <strong class="tabular-nums text-foreground">{{ t.sold_count }}</strong
                                            >/{{ t.quota }}</span
                                        >
                                        <span class="text-slate-300 dark:text-slate-700">|</span>
                                        <span
                                            >Check-in <strong class="tabular-nums text-emerald-600">{{ t.checked_in_count }}</strong></span
                                        >
                                        <span class="text-slate-300 dark:text-slate-700">|</span>
                                        <span
                                            >Sisa <strong class="tabular-nums text-foreground">{{ t.available_quota }}</strong></span
                                        >
                                    </div>
                                </div>
                                <div class="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-slate-200/80 dark:bg-slate-800">
                                    <div
                                        :class="['h-full rounded-full transition-all duration-300', tierBarClass(t.wristband_color)]"
                                        :style="{
                                            width: `${t.sold_count + t.reserved_count > 0 ? Math.max(2, Math.round(tierOccupancyPercent(t))) : 0}%`,
                                        }"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="!tiers || tiers.length === 0"
                                class="rounded-xl border border-dashed py-8 text-center text-xs text-muted-foreground"
                            >
                                Belum ada data kategori tiket aktif.
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="tiers && tiers.length > 0"
                        class="mt-4 grid grid-cols-3 gap-2.5 rounded-xl border border-slate-200/70 bg-slate-50/70 p-3 text-xs dark:border-border dark:bg-muted/20"
                    >
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">Total Kapasitas</div>
                            <div class="mt-0.5 text-sm font-black tabular-nums text-foreground">{{ totalQuotaSummary.quota }} Kursi</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">Okupansi Penjualan</div>
                            <div class="mt-0.5 text-sm font-black tabular-nums text-emerald-600">
                                {{ totalQuotaSummary.sold }} ({{ totalQuotaSummary.percent }}%)
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">Total Sisa Kuota</div>
                            <div class="mt-0.5 text-sm font-black tabular-nums text-foreground">{{ totalQuotaSummary.available }} Kursi</div>
                        </div>
                    </div>
                </div>

                <div
                    class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-card p-5 shadow-sm dark:border-border lg:col-span-5"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-black text-foreground">
                                    {{ isSuperAdmin ? 'Status Integrasi & Operasional' : 'Status Operasional & Tim' }}
                                </h2>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">
                                    {{
                                        isSuperAdmin
                                            ? 'Pengaturan gateway pembayaran & kesiapan layanan.'
                                            : 'Ringkasan kesiapan operasional & jumlah akun aktif.'
                                    }}
                                </p>
                            </div>
                            <Link
                                v-if="isSuperAdmin"
                                href="/admin?tab=integrations"
                                class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-slate-200 bg-background px-2.5 py-1 text-[11px] font-bold text-foreground transition hover:border-primary hover:text-primary dark:border-border"
                            >
                                <span>Panel .env</span>
                                <ArrowUpRight class="h-3 w-3" />
                            </Link>
                        </div>

                        <div class="mt-4 space-y-3 text-xs">
                            <div
                                v-if="isSuperAdmin"
                                class="space-y-2.5 rounded-xl border border-slate-200/80 bg-slate-50/60 p-3.5 dark:border-border dark:bg-muted/20"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-foreground">Mode Transaksi Pembayaran</span>
                                    <span class="font-mono text-[11px] font-bold text-muted-foreground">
                                        {{
                                            activePaymentMode === 'winpay_production'
                                                ? 'LIVE WINPAY'
                                                : activePaymentMode === 'winpay_sandbox'
                                                  ? 'SANDBOX'
                                                  : 'SIMULASI LOKAL'
                                        }}
                                    </span>
                                </div>

                                <div class="grid grid-cols-3 gap-2">
                                    <button
                                        type="button"
                                        :disabled="switchingPaymentMode"
                                        @click="switchPaymentMode('manual_sim')"
                                        :class="[
                                            'relative flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border px-2 py-2.5 text-center transition active:scale-95 disabled:opacity-60',
                                            activePaymentMode === 'manual_sim'
                                                ? 'border-[#064E3B] bg-[#064E3B]/10 text-[#064E3B] ring-1 ring-[#064E3B]/30 dark:border-emerald-500 dark:bg-emerald-500/15 dark:text-emerald-300'
                                                : 'border-slate-200/80 bg-background text-foreground hover:bg-muted dark:border-border',
                                        ]"
                                    >
                                        <CheckCircle2 v-if="activePaymentMode === 'manual_sim'" class="absolute right-1.5 top-1.5 h-3 w-3" />
                                        <Zap class="h-3.5 w-3.5" />
                                        <span class="text-[11px] font-extrabold leading-tight">Simulasi</span>
                                        <span class="text-[9px] font-semibold opacity-80">Siap Uji</span>
                                    </button>

                                    <button
                                        type="button"
                                        :disabled="switchingPaymentMode"
                                        @click="switchPaymentMode('winpay_sandbox')"
                                        :class="[
                                            'relative flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border px-2 py-2.5 text-center transition active:scale-95 disabled:opacity-60',
                                            activePaymentMode === 'winpay_sandbox'
                                                ? 'border-amber-500 bg-amber-500/15 text-amber-800 ring-1 ring-amber-500/30 dark:text-amber-300'
                                                : 'border-slate-200/80 bg-background text-foreground hover:bg-muted dark:border-border',
                                        ]"
                                    >
                                        <CheckCircle2 v-if="activePaymentMode === 'winpay_sandbox'" class="absolute right-1.5 top-1.5 h-3 w-3" />
                                        <FlaskConical class="h-3.5 w-3.5" />
                                        <span class="text-[11px] font-extrabold leading-tight">Sandbox</span>
                                        <span
                                            :class="[
                                                'text-[9px] font-bold',
                                                activePaymentMode === 'winpay_sandbox'
                                                    ? 'text-amber-800 dark:text-amber-300'
                                                    : integrations?.sandbox_ready
                                                      ? 'text-emerald-600'
                                                      : 'text-amber-600',
                                            ]"
                                        >
                                            {{ integrations?.sandbox_ready ? 'Kunci Siap' : 'Perlu Setup' }}
                                        </span>
                                    </button>

                                    <button
                                        type="button"
                                        :disabled="switchingPaymentMode"
                                        @click="switchPaymentMode('winpay_production')"
                                        :class="[
                                            'relative flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border px-2 py-2.5 text-center transition active:scale-95 disabled:opacity-60',
                                            activePaymentMode === 'winpay_production'
                                                ? 'border-emerald-600 bg-emerald-600/15 text-emerald-800 ring-1 ring-emerald-600/30 dark:text-emerald-300'
                                                : 'border-slate-200/80 bg-background text-foreground hover:bg-muted dark:border-border',
                                        ]"
                                    >
                                        <CheckCircle2 v-if="activePaymentMode === 'winpay_production'" class="absolute right-1.5 top-1.5 h-3 w-3" />
                                        <ShieldCheck class="h-3.5 w-3.5" />
                                        <span class="text-[11px] font-extrabold leading-tight">Production</span>
                                        <span
                                            :class="[
                                                'text-[9px] font-bold',
                                                activePaymentMode === 'winpay_production'
                                                    ? 'text-emerald-800 dark:text-emerald-300'
                                                    : integrations?.production_ready
                                                      ? 'text-emerald-600'
                                                      : 'text-rose-600',
                                            ]"
                                        >
                                            {{ integrations?.production_ready ? 'Kunci Siap' : 'Perlu Setup' }}
                                        </span>
                                    </button>
                                </div>

                                <div
                                    v-if="paymentModeError"
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-rose-500/30 bg-rose-500/10 px-2.5 py-2 text-[11px] font-semibold text-rose-700 dark:text-rose-300"
                                >
                                    <span>{{ paymentModeError }}</span>
                                    <Link href="/admin?tab=integrations" class="underline">Lengkapi Key →</Link>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <div
                                    v-if="isSuperAdmin"
                                    class="flex items-center justify-between rounded-xl border border-slate-200/70 bg-slate-50/50 px-3 py-2.5 dark:border-border dark:bg-muted/20"
                                >
                                    <div class="flex items-center gap-2 font-semibold text-muted-foreground">
                                        <MessageSquare class="h-3.5 w-3.5 text-emerald-600" />
                                        <span>WhatsApp</span>
                                    </div>
                                    <span class="font-mono text-[11px] font-bold text-foreground">
                                        {{ integrations?.whatsapp_driver || 'log' }}
                                    </span>
                                </div>

                                <div
                                    v-if="isSuperAdmin"
                                    class="flex items-center justify-between rounded-xl border border-slate-200/70 bg-slate-50/50 px-3 py-2.5 dark:border-border dark:bg-muted/20"
                                >
                                    <div class="flex items-center gap-2 font-semibold text-muted-foreground">
                                        <Radio class="h-3.5 w-3.5 text-sky-600" />
                                        <span>Broadcast</span>
                                    </div>
                                    <span class="font-mono text-[11px] font-bold text-foreground">
                                        {{ integrations?.broadcast_connection || 'reverb' }}
                                    </span>
                                </div>

                                <div
                                    class="flex items-center justify-between rounded-xl border border-slate-200/70 bg-slate-50/50 px-3 py-2.5 dark:border-border dark:bg-muted/20"
                                >
                                    <div class="flex items-center gap-2 font-semibold text-muted-foreground">
                                        <Activity class="h-3.5 w-3.5 text-amber-600" />
                                        <span>Runner Aktif</span>
                                    </div>
                                    <span class="font-extrabold text-foreground">{{ summary?.online_runners ?? 0 }} Runner</span>
                                </div>

                                <Link
                                    href="/admin?tab=users"
                                    class="flex items-center justify-between rounded-xl border border-slate-200/70 bg-slate-50/50 px-3 py-2.5 transition hover:border-primary/40 hover:bg-muted/50 dark:border-border dark:bg-muted/20"
                                >
                                    <div class="flex items-center gap-2 font-semibold text-muted-foreground">
                                        <Users class="h-3.5 w-3.5 text-violet-600" />
                                        <span>Akun Terdaftar</span>
                                    </div>
                                    <span class="font-extrabold text-primary">{{ summary?.active_users ?? 0 }} User →</span>
                                </Link>
                            </div>

                            <TicketPriceMaskToggleCard :active-payment-mode="activePaymentMode" compact />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Shortcuts -->
            <div class="space-y-2.5">
                <div class="hidden items-center justify-between px-0.5 md:flex">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-muted-foreground">Akses Cepat Modul</h2>
                </div>
                <div :class="['grid grid-cols-2 gap-3 sm:gap-3.5', isSuperAdmin ? 'lg:grid-cols-5' : 'lg:grid-cols-4']">
                    <Link
                        href="/admin?tab=landing"
                        class="group flex flex-col justify-between gap-2 rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md active:scale-[0.98] dark:border-border"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <FileText class="h-4 w-4" />
                            </div>
                            <ArrowUpRight class="h-3.5 w-3.5 text-muted-foreground/50 transition group-hover:text-primary" />
                        </div>
                        <div>
                            <div class="text-xs font-extrabold text-foreground sm:text-sm">Beranda &amp; Konten</div>
                            <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-muted-foreground">
                                Edit jadwal, promo card, rundown &amp; venue.
                            </p>
                        </div>
                    </Link>

                    <Link
                        href="/gate"
                        class="group flex flex-col justify-between gap-2 rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md active:scale-[0.98] dark:border-border"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-600">
                                <ScanLine class="h-4 w-4" />
                            </div>
                            <ArrowUpRight class="h-3.5 w-3.5 text-muted-foreground/50 transition group-hover:text-emerald-600" />
                        </div>
                        <div>
                            <div class="text-xs font-extrabold text-foreground sm:text-sm">Resepsionis / Gate</div>
                            <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-muted-foreground">
                                Scan QR check-in &amp; tukar gelang upgrade.
                            </p>
                        </div>
                    </Link>

                    <Link
                        href="/admin?tab=families"
                        class="group flex flex-col justify-between gap-2 rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-sky-300 hover:shadow-md active:scale-[0.98] dark:border-border"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-500/15 text-sky-600">
                                <Users class="h-4 w-4" />
                            </div>
                            <ArrowUpRight class="h-3.5 w-3.5 text-muted-foreground/50 transition group-hover:text-sky-600" />
                        </div>
                        <div>
                            <div class="text-xs font-extrabold text-foreground sm:text-sm">Wali Murid</div>
                            <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-muted-foreground">
                                Kelola &amp; import data siswa lintas PAUD, SD, SMP.
                            </p>
                        </div>
                    </Link>

                    <Link
                        href="/admin?tab=users"
                        class="group flex flex-col justify-between gap-2 rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-violet-300 hover:shadow-md active:scale-[0.98] dark:border-border"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-violet-500/15 text-violet-600">
                                <UserCog class="h-4 w-4" />
                            </div>
                            <ArrowUpRight class="h-3.5 w-3.5 text-muted-foreground/50 transition group-hover:text-violet-600" />
                        </div>
                        <div>
                            <div class="text-xs font-extrabold text-foreground sm:text-sm">Manajemen User</div>
                            <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-muted-foreground">
                                Kelola akun admin, petugas, tenant &amp; runner.
                            </p>
                        </div>
                    </Link>

                    <Link
                        v-if="isSuperAdmin"
                        href="/admin?tab=integrations"
                        class="group col-span-2 flex flex-col justify-between gap-2 rounded-2xl border border-slate-200/80 bg-card p-4 shadow-sm transition hover:border-amber-300 hover:shadow-md active:scale-[0.98] dark:border-border lg:col-span-1"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600">
                                <Sliders class="h-4 w-4" />
                            </div>
                            <ArrowUpRight class="h-3.5 w-3.5 text-muted-foreground/50 transition group-hover:text-amber-600" />
                        </div>
                        <div>
                            <div class="text-xs font-extrabold text-foreground sm:text-sm">Integrasi &amp; .env</div>
                            <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-muted-foreground">Atur WINPAY, Fonnte WA &amp; Reverb.</p>
                        </div>
                    </Link>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
