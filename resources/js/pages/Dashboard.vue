<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { formatRupiah } from '@/lib/galaksiFormat';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Award,
    Coins,
    Crown,
    ExternalLink,
    FileText,
    FlaskConical,
    LayoutDashboard,
    MapPin,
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
    };
}>();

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
            return 'bg-rose-700';
        case 'sky':
            return 'bg-sky-600';
        default:
            return 'bg-emerald-600';
    }
}
</script>

<template>
    <Head title="Dashboard Admin - GALAKSI" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-full space-y-4 p-3.5 sm:space-y-5 sm:p-6">
            <!-- Mobile Android Executive Header (< md) -->
            <div class="rounded-3xl bg-gradient-to-br from-[#064E3B] via-[#045E48] to-[#007B69] p-4 text-white shadow-md md:hidden">
                <div class="flex items-start justify-between gap-2.5">
                    <div class="min-w-0">
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#F2C24E]"
                        >
                            <Sparkles class="h-3 w-3 shrink-0" />
                            <span>{{ role === 'super_admin' ? 'Super Admin' : 'Admin Panitia' }}</span>
                        </span>
                        <h1 class="mt-1.5 truncate text-lg font-black tracking-tight">{{ event?.name || 'GALAKSI 2027' }}</h1>
                        <p class="truncate text-[11px] text-emerald-100/80">{{ event?.venue_name || 'Graha Cakrawala UM' }}</p>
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
                    <span :class="['rounded-full px-2.5 py-0.5', activePaymentBadge.pillClass]">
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
                        <ScanLine class="h-3.5 w-3.5 text-[#F2C24E]" />
                        <span>Gate Scan</span>
                    </Link>
                </div>
            </div>

            <!-- Desktop Executive Welcome Header (>= md) -->
            <div
                class="shadow-2xs p-4.5 relative hidden overflow-hidden rounded-3xl border border-slate-200/80 bg-card dark:border-border sm:p-7 md:block"
            >
                <div class="pointer-events-none absolute -right-12 -top-12 h-48 w-48 rounded-full bg-amber-400/10 blur-3xl" />
                <div class="relative flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                    <div>
                        <div
                            class="inline-flex items-center gap-1.5 rounded-full bg-[#FDF6E4] px-3 py-1 text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14] ring-1 ring-[#EFE2BD]"
                        >
                            <Sparkles class="h-3.5 w-3.5" />
                            <span>Dashboard {{ role === 'super_admin' ? 'Super Admin' : 'Admin Panitia' }}</span>
                        </div>
                        <h1 class="text-galaksi-gold mt-2 inline-block text-xl font-black tracking-tight sm:text-2xl">
                            {{ event?.name || 'GALAKSI 2027' }} — Ringkasan Operasional
                        </h1>
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            <span class="font-medium">{{ event?.venue_name || 'Graha Cakrawala UM' }}</span>
                            <span>·</span>
                            <span
                                :class="[
                                    'rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                    event?.ticket_sales_open
                                        ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-200'
                                        : 'bg-rose-50 text-rose-700 ring-1 ring-rose-200',
                                ]"
                            >
                                Tiket: {{ event?.ticket_sales_open ? 'Buka' : 'Tutup' }}
                            </span>
                            <span
                                :class="[
                                    'rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                    event?.fb_sales_open
                                        ? 'bg-amber-50 text-amber-800 ring-1 ring-amber-200'
                                        : 'bg-rose-50 text-rose-700 ring-1 ring-rose-200',
                                ]"
                            >
                                Bazar F&amp;B: {{ event?.fb_sales_open ? 'Buka' : 'Tutup' }}
                            </span>
                        </div>
                    </div>

                    <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:flex-wrap sm:items-center">
                        <Link
                            href="/admin"
                            class="shadow-xs inline-flex items-center justify-center gap-1.5 rounded-2xl bg-primary px-3.5 py-2.5 text-xs font-extrabold text-primary-foreground transition hover:brightness-110 sm:rounded-full sm:px-4 sm:py-2"
                        >
                            <LayoutDashboard class="h-3.5 w-3.5 text-amber-300" />
                            <span>Live Order</span>
                        </Link>
                        <Link
                            href="/"
                            class="inline-flex items-center justify-center gap-1.5 rounded-2xl border bg-background px-3.5 py-2.5 text-xs font-bold text-foreground transition hover:bg-muted sm:rounded-full sm:px-4 sm:py-2"
                        >
                            <ExternalLink class="h-3.5 w-3.5" />
                            <span>Situs Publik</span>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Mobile Android App Launcher Grid (< md) -->
            <div class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-3.5 dark:border-border md:hidden">
                <div class="mb-2.5 flex items-center justify-between px-0.5">
                    <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-muted-foreground">Menu Utama Superadmin</span>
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
            <div class="grid grid-cols-2 gap-2.5 sm:gap-3 lg:grid-cols-6">
                <div class="shadow-2xs rounded-2xl border border-slate-200/80 bg-card p-3.5 dark:border-border sm:p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Ticket class="h-3.5 w-3.5 shrink-0 text-primary" /> <span class="truncate">Tiket Terisi</span>
                    </div>
                    <div class="mt-1 text-xl font-black tabular-nums sm:text-2xl">{{ summary?.tickets_sold ?? 0 }}</div>
                    <div class="text-[11px] text-muted-foreground">Check-in: {{ summary?.tickets_checked_in ?? 0 }}</div>
                </div>

                <div class="shadow-2xs rounded-2xl border border-slate-200/80 bg-card p-3.5 dark:border-border sm:p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Crown class="h-3.5 w-3.5 shrink-0 text-amber-500" /> <span class="truncate">Kursi VVIP Sisa</span>
                    </div>
                    <div class="mt-1 text-xl font-black tabular-nums text-amber-600 sm:text-2xl">
                        {{ summary?.vvip_available ?? 0 }}
                        <span class="text-xs font-semibold text-muted-foreground">/ {{ summary?.vvip_total ?? 0 }}</span>
                    </div>
                </div>

                <div class="shadow-2xs rounded-2xl border border-slate-200/80 bg-card p-3.5 dark:border-border sm:p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Coins class="h-3.5 w-3.5 shrink-0 text-emerald-600" /> <span class="truncate">Pemasukan Tiket</span>
                    </div>
                    <div class="mt-1 truncate text-base font-black tabular-nums text-primary sm:text-lg">
                        {{ formatRupiah(summary?.ticket_revenue ?? 0) }}
                    </div>
                </div>

                <div class="shadow-2xs rounded-2xl border border-slate-200/80 bg-card p-3.5 dark:border-border sm:p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <UtensilsCrossed class="h-3.5 w-3.5 shrink-0 text-cyan-600" /> <span class="truncate">Order F&amp;B Aktif</span>
                    </div>
                    <div class="mt-1 text-xl font-black tabular-nums text-cyan-600 sm:text-2xl">{{ summary?.fb_orders_active ?? 0 }}</div>
                    <div class="truncate text-[11px] text-muted-foreground">Omzet: {{ formatRupiah(summary?.fb_gross ?? 0) }}</div>
                </div>

                <div class="shadow-2xs rounded-2xl border border-slate-200/80 bg-card p-3.5 dark:border-border sm:p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Store class="h-3.5 w-3.5 shrink-0 text-primary" /> <span class="truncate">Tenant Bazar</span>
                    </div>
                    <div class="mt-1 text-xl font-black tabular-nums sm:text-2xl">{{ summary?.active_tenants ?? 0 }}</div>
                    <div class="text-[11px] font-semibold text-amber-600">Pending: {{ summary?.pending_tenants ?? 0 }}</div>
                </div>

                <div class="shadow-2xs rounded-2xl border border-slate-200/80 bg-card p-3.5 dark:border-border sm:p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Award class="h-3.5 w-3.5 shrink-0 text-amber-500" /> <span class="truncate">Sponsor &amp; Mitra</span>
                    </div>
                    <div class="mt-1 text-xl font-black tabular-nums sm:text-2xl">{{ summary?.active_sponsors ?? 0 }}</div>
                    <div class="text-[11px] text-muted-foreground">Pengajuan Baru: {{ summary?.new_sponsor_inquiries ?? 0 }}</div>
                </div>
            </div>

            <!-- Middle Grid: Quota Progress + Integration Health -->
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12 lg:gap-5">
                <div
                    class="shadow-2xs p-4.5 space-y-4 rounded-3xl border border-slate-200/80 bg-card dark:border-border sm:rounded-2xl sm:p-5 lg:col-span-7"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-black">Status Kuota &amp; Check-in per Kelas</h2>
                        <Link href="/admin?tab=eticket" class="shrink-0 text-xs font-bold text-primary hover:underline">Kelola →</Link>
                    </div>
                    <div class="space-y-3">
                        <div v-for="t in tiers || []" :key="t.id" class="space-y-1.5 rounded-xl bg-muted/30 p-2.5 sm:bg-transparent sm:p-0">
                            <div class="flex flex-col gap-0.5 text-xs sm:flex-row sm:items-center sm:justify-between">
                                <span class="font-bold">{{ t.name }}</span>
                                <span class="text-[11px] text-muted-foreground sm:text-xs">
                                    Terjual <strong class="text-foreground">{{ t.sold_count }}</strong
                                    >/{{ t.quota }} · Check-in: <strong class="text-emerald-600">{{ t.checked_in_count }}</strong> · Sisa:
                                    <strong class="text-primary">{{ t.available_quota }}</strong>
                                </span>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    :class="['h-full rounded-full transition-all', tierBarClass(t.wristband_color)]"
                                    :style="{
                                        width: `${Math.min(100, t.quota > 0 ? Math.round(((t.sold_count + t.reserved_count) / t.quota) * 100) : 0)}%`,
                                    }"
                                />
                            </div>
                        </div>
                        <div v-if="!tiers || tiers.length === 0" class="py-4 text-center text-xs text-muted-foreground">
                            Belum ada data kategori tiket aktif.
                        </div>
                    </div>
                </div>

                <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5 lg:col-span-5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-black">Status Integrasi &amp; Operasional</h2>
                        <Link href="/admin?tab=integrations" class="text-xs font-bold text-primary hover:underline">Ubah di Panel .env →</Link>
                    </div>
                    <div class="space-y-2.5 text-xs">
                        <div class="space-y-2 rounded-2xl border bg-muted/20 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold">Mode Transaksi Pembayaran</span>
                                <span
                                    :class="[
                                        'rounded-full px-2.5 py-0.5 font-mono text-[10px] font-extrabold',
                                        activePaymentMode === 'winpay_production'
                                            ? 'bg-emerald-500/15 text-emerald-700'
                                            : activePaymentMode === 'winpay_sandbox'
                                              ? 'bg-amber-500/15 text-amber-800'
                                              : 'bg-slate-200/80 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
                                    ]"
                                >
                                    {{
                                        activePaymentMode === 'winpay_production'
                                            ? 'LIVE WINPAY'
                                            : activePaymentMode === 'winpay_sandbox'
                                              ? 'SANDBOX'
                                              : 'SIMULASI LOKAL'
                                    }}
                                </span>
                            </div>

                            <div class="grid grid-cols-3 gap-1.5">
                                <button
                                    type="button"
                                    :disabled="switchingPaymentMode"
                                    @click="switchPaymentMode('manual_sim')"
                                    :class="[
                                        'flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border p-2 text-center transition active:scale-95 disabled:opacity-60',
                                        activePaymentMode === 'manual_sim'
                                            ? 'shadow-xs border-primary bg-primary text-primary-foreground'
                                            : 'bg-background text-foreground hover:bg-muted',
                                    ]"
                                >
                                    <Zap class="h-3.5 w-3.5" />
                                    <span class="text-[11px] font-extrabold leading-tight">Simulasi</span>
                                    <span
                                        :class="[
                                            'text-[9px] font-semibold',
                                            activePaymentMode === 'manual_sim' ? 'text-primary-foreground/80' : 'text-muted-foreground',
                                        ]"
                                    >
                                        Siap Uji
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    :disabled="switchingPaymentMode"
                                    @click="switchPaymentMode('winpay_sandbox')"
                                    :class="[
                                        'flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border p-2 text-center transition active:scale-95 disabled:opacity-60',
                                        activePaymentMode === 'winpay_sandbox'
                                            ? 'shadow-xs border-amber-500 bg-amber-500 text-slate-950'
                                            : 'bg-background text-foreground hover:bg-muted',
                                    ]"
                                >
                                    <FlaskConical class="h-3.5 w-3.5" />
                                    <span class="text-[11px] font-extrabold leading-tight">Sandbox</span>
                                    <span
                                        :class="[
                                            'text-[9px] font-bold',
                                            activePaymentMode === 'winpay_sandbox'
                                                ? 'text-slate-900'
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
                                        'flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border p-2 text-center transition active:scale-95 disabled:opacity-60',
                                        activePaymentMode === 'winpay_production'
                                            ? 'shadow-xs border-emerald-600 bg-emerald-600 text-white'
                                            : 'bg-background text-foreground hover:bg-muted',
                                    ]"
                                >
                                    <ShieldCheck class="h-3.5 w-3.5" />
                                    <span class="text-[11px] font-extrabold leading-tight">Production</span>
                                    <span
                                        :class="[
                                            'text-[9px] font-bold',
                                            activePaymentMode === 'winpay_production'
                                                ? 'text-emerald-100'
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
                        <div class="flex items-center justify-between rounded-xl border bg-muted/20 px-3.5 py-2.5">
                            <span class="font-semibold">Notifikasi WhatsApp</span>
                            <span class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 font-mono text-[11px] font-bold text-emerald-700">
                                {{ integrations?.whatsapp_driver || 'log' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between rounded-xl border bg-muted/20 px-3.5 py-2.5">
                            <span class="font-semibold">Real-Time Broadcast</span>
                            <span class="rounded-full bg-primary/10 px-2.5 py-0.5 font-mono text-[11px] font-bold text-primary">
                                {{ integrations?.broadcast_connection || 'reverb' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between rounded-xl border bg-muted/20 px-3.5 py-2.5">
                            <span class="font-semibold">Runner Siaga / Aktif</span>
                            <span class="font-bold text-foreground">{{ summary?.online_runners ?? 0 }} Runner</span>
                        </div>
                        <div class="flex items-center justify-between rounded-xl border bg-muted/20 px-3.5 py-2.5">
                            <span class="font-semibold">Total Akun Terdaftar</span>
                            <Link href="/admin?tab=users" class="font-bold text-primary hover:underline">
                                {{ summary?.active_users ?? 0 }} User Aktif →
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Shortcuts -->
            <div class="grid grid-cols-2 gap-2.5 sm:gap-4 lg:grid-cols-5">
                <Link
                    href="/admin?tab=landing"
                    class="shadow-2xs flex flex-col items-start gap-2.5 rounded-2xl border border-slate-200/80 bg-card p-3.5 transition hover:border-primary active:scale-[0.98] dark:border-border sm:flex-row sm:gap-3 sm:p-4"
                >
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary sm:h-10 sm:w-10">
                        <FileText class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div>
                        <div class="text-xs font-bold sm:text-sm">Beranda &amp; Konten</div>
                        <p class="mt-0.5 text-[11px] leading-snug text-muted-foreground sm:text-xs">Edit jadwal, promo card, rundown, &amp; venue.</p>
                    </div>
                </Link>

                <Link
                    href="/gate"
                    class="shadow-2xs flex flex-col items-start gap-2.5 rounded-2xl border border-slate-200/80 bg-card p-3.5 transition hover:border-primary active:scale-[0.98] dark:border-border sm:flex-row sm:gap-3 sm:p-4"
                >
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-600 sm:h-10 sm:w-10">
                        <ScanLine class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div>
                        <div class="text-xs font-bold sm:text-sm">Resepsionis / Gate</div>
                        <p class="mt-0.5 text-[11px] leading-snug text-muted-foreground sm:text-xs">Scan QR check-in &amp; tukar gelang upgrade.</p>
                    </div>
                </Link>

                <Link
                    href="/admin?tab=families"
                    class="shadow-2xs flex flex-col items-start gap-2.5 rounded-2xl border border-slate-200/80 bg-card p-3.5 transition hover:border-primary active:scale-[0.98] dark:border-border sm:flex-row sm:gap-3 sm:p-4"
                >
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-500/15 text-sky-600 sm:h-10 sm:w-10">
                        <Users class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div>
                        <div class="text-xs font-bold sm:text-sm">Wali Murid (KK)</div>
                        <p class="mt-0.5 text-[11px] leading-snug text-muted-foreground sm:text-xs">Kelola &amp; import KK lintas PAUD, SD, SMP.</p>
                    </div>
                </Link>

                <Link
                    href="/admin?tab=users"
                    class="shadow-2xs flex flex-col items-start gap-2.5 rounded-2xl border border-slate-200/80 bg-card p-3.5 transition hover:border-primary active:scale-[0.98] dark:border-border sm:flex-row sm:gap-3 sm:p-4"
                >
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-violet-500/15 text-violet-600 sm:h-10 sm:w-10">
                        <UserCog class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div>
                        <div class="text-xs font-bold sm:text-sm">Manajemen User</div>
                        <p class="mt-0.5 text-[11px] leading-snug text-muted-foreground sm:text-xs">
                            Kelola akun admin, petugas, tenant &amp; runner.
                        </p>
                    </div>
                </Link>

                <Link
                    href="/admin?tab=integrations"
                    class="shadow-2xs col-span-2 flex flex-col items-start gap-2.5 rounded-2xl border border-slate-200/80 bg-card p-3.5 transition hover:border-primary active:scale-[0.98] dark:border-border sm:flex-row sm:gap-3 sm:p-4 lg:col-span-1"
                >
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 sm:h-10 sm:w-10">
                        <Sliders class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div>
                        <div class="text-xs font-bold sm:text-sm">Integrasi &amp; .env</div>
                        <p class="mt-0.5 text-[11px] leading-snug text-muted-foreground sm:text-xs">Atur WINPAY, Fonnte WA, &amp; Reverb.</p>
                    </div>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
