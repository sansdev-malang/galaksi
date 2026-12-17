<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { formatRupiah } from '@/lib/galaksiFormat';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import {
    Award,
    Coins,
    Crown,
    ExternalLink,
    FileText,
    LayoutDashboard,
    ScanLine,
    Sliders,
    Sparkles,
    Store,
    Ticket,
    Users,
    UtensilsCrossed,
} from 'lucide-vue-next';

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

defineProps<{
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
    };
    tiers?: TierSummary[];
    integrations?: {
        payment_driver: string;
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
        <div class="w-full space-y-5 p-4 sm:p-6">
            <!-- Executive Welcome Header -->
            <div class="shadow-xs relative overflow-hidden rounded-3xl border bg-card p-6 sm:p-7">
                <div class="pointer-events-none absolute -right-12 -top-12 h-48 w-48 rounded-full bg-amber-400/10 blur-3xl" />
                <div class="relative flex flex-wrap items-center justify-between gap-4">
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

                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            href="/admin"
                            class="shadow-xs inline-flex items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-extrabold text-primary-foreground transition hover:brightness-110"
                        >
                            <LayoutDashboard class="h-3.5 w-3.5 text-amber-300" />
                            <span>Monitor Live Order</span>
                        </Link>
                        <a
                            href="/"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 rounded-full border bg-background px-4 py-2 text-xs font-bold text-foreground transition hover:bg-muted"
                        >
                            <ExternalLink class="h-3.5 w-3.5" />
                            <span>Lihat Situs Publik</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Primary KPI Grid -->
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-6">
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Ticket class="h-3.5 w-3.5 text-primary" /> Tiket Terisi
                    </div>
                    <div class="mt-1 text-2xl font-black">{{ summary?.tickets_sold ?? 0 }}</div>
                    <div class="text-[11px] text-muted-foreground">Check-in: {{ summary?.tickets_checked_in ?? 0 }}</div>
                </div>

                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Crown class="h-3.5 w-3.5 text-amber-500" /> Kursi VVIP Sisa
                    </div>
                    <div class="mt-1 text-2xl font-black text-amber-600">
                        {{ summary?.vvip_available ?? 0 }}
                        <span class="text-xs font-semibold text-muted-foreground">/ {{ summary?.vvip_total ?? 0 }}</span>
                    </div>
                </div>

                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Coins class="h-3.5 w-3.5 text-emerald-600" /> Pemasukan Tiket
                    </div>
                    <div class="mt-1 text-lg font-black text-primary">{{ formatRupiah(summary?.ticket_revenue ?? 0) }}</div>
                </div>

                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <UtensilsCrossed class="h-3.5 w-3.5 text-cyan-600" /> Order F&amp;B Aktif
                    </div>
                    <div class="mt-1 text-2xl font-black text-cyan-600">{{ summary?.fb_orders_active ?? 0 }}</div>
                    <div class="text-[11px] text-muted-foreground">Omzet: {{ formatRupiah(summary?.fb_gross ?? 0) }}</div>
                </div>

                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Store class="h-3.5 w-3.5 text-primary" /> Tenant Bazar
                    </div>
                    <div class="mt-1 text-2xl font-black">{{ summary?.active_tenants ?? 0 }}</div>
                    <div class="text-[11px] font-semibold text-amber-600">Menunggu Verifikasi: {{ summary?.pending_tenants ?? 0 }}</div>
                </div>

                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                        <Award class="h-3.5 w-3.5 text-amber-500" /> Sponsor &amp; Mitra
                    </div>
                    <div class="mt-1 text-2xl font-black">{{ summary?.active_sponsors ?? 0 }}</div>
                    <div class="text-[11px] text-muted-foreground">Pengajuan Baru: {{ summary?.new_sponsor_inquiries ?? 0 }}</div>
                </div>
            </div>

            <!-- Middle Grid: Quota Progress + Integration Health -->
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5 lg:col-span-7">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-black">Status Kuota &amp; Check-in per Kelas</h2>
                        <Link href="/admin?tab=eticket" class="text-xs font-bold text-primary hover:underline">Kelola Kelas →</Link>
                    </div>
                    <div class="space-y-3">
                        <div v-for="t in tiers || []" :key="t.id" class="space-y-1.5">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold">{{ t.name }}</span>
                                <span class="text-muted-foreground">
                                    Terjual <strong class="text-foreground">{{ t.sold_count }}</strong> / {{ t.quota }} · Check-in:
                                    <strong class="text-emerald-600">{{ t.checked_in_count }}</strong> · Sisa:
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
                        <div class="flex items-center justify-between rounded-xl border bg-muted/20 px-3.5 py-2.5">
                            <span class="font-semibold">Payment Gateway</span>
                            <span class="rounded-full bg-amber-500/15 px-2.5 py-0.5 font-mono text-[11px] font-bold text-amber-700">
                                {{ integrations?.payment_driver || 'manual_sim' }}
                            </span>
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
                    </div>
                </div>
            </div>

            <!-- Quick Shortcuts -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Link
                    href="/admin?tab=landing"
                    class="shadow-xs flex items-start gap-3 rounded-2xl border bg-card p-4 transition hover:border-primary"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <FileText class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="text-sm font-bold">Beranda &amp; Konten</div>
                        <p class="mt-0.5 text-xs text-muted-foreground">Edit jadwal, promo card, rundown, &amp; venue.</p>
                    </div>
                </Link>

                <Link href="/gate" class="shadow-xs flex items-start gap-3 rounded-2xl border bg-card p-4 transition hover:border-primary">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-600">
                        <ScanLine class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="text-sm font-bold">Meja Resepsionis / Gate</div>
                        <p class="mt-0.5 text-xs text-muted-foreground">Scan QR check-in &amp; tukar gelang upgrade.</p>
                    </div>
                </Link>

                <Link
                    href="/admin?tab=families"
                    class="shadow-xs flex items-start gap-3 rounded-2xl border bg-card p-4 transition hover:border-primary"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sky-500/15 text-sky-600">
                        <Users class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="text-sm font-bold">Wali Murid (KK)</div>
                        <p class="mt-0.5 text-xs text-muted-foreground">Kelola data KK &amp; kuota 2 tiket gratis.</p>
                    </div>
                </Link>

                <Link
                    href="/admin?tab=integrations"
                    class="shadow-xs flex items-start gap-3 rounded-2xl border bg-card p-4 transition hover:border-primary"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600">
                        <Sliders class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="text-sm font-bold">Integrasi &amp; .env</div>
                        <p class="mt-0.5 text-xs text-muted-foreground">Atur WINPAY, Fonnte WA, &amp; Reverb.</p>
                    </div>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
