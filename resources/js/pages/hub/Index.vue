<script setup lang="ts">
import FloatingSelect from '@/components/FloatingSelect.vue';
import { ROLE_THEMES } from '@/composables/useRoleTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import { playAlertChime } from '@/lib/galaksiAudio';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, router } from '@inertiajs/vue3';
import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import { CheckCircle2, Clock, MapPin, MessageCircle, PackageCheck, Phone, RefreshCw, Search, Store, Truck, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface HubOrder {
    id: number;
    batch_number?: string | null;
    order_number: string;
    pickup_pin: string;
    status: string;
    status_label: string;
    subtotal_amount: number;
    tenant_name: string | null;
    booth_number: string | null;
    hub_name: string | null;
    buyer_name: string | null;
    buyer_phone: string | null;
    buyer_note: string | null;
    runner_name: string | null;
    arrived_at: string | null;
    completed_at: string | null;
    auto_complete_at: string | null;
    items: Array<{ id: number; name: string; qty: number }>;
}

interface HubOption {
    id: number;
    code: string;
    name: string;
    zone_note: string | null;
}

interface Props {
    event: { id: number; name: string; auto_complete_hub_minutes: number };
    hubs: HubOption[];
    selectedHubId: number;
    readyForPickup: HubOrder[];
    incomingFromRunners: HubOrder[];
    completedOrders: HubOrder[];
}

const props = defineProps<Props>();

const activeTab = ref<'ready' | 'incoming' | 'completed'>('ready');
const searchQuery = ref('');
const isRefreshing = ref(false);
const wsStatus = useConnectionStatus();

const handoverTarget = ref<HubOrder | null>(null);
const pinInput = ref('');
const pinError = ref('');
const submittingHandover = ref(false);

useEcho(`runners.event.${props.event.id}`, '.food-order.updated', (payload: { status?: string }) => {
    if (payload?.status === 'arrived_at_hub') {
        playAlertChime('hub_arrived');
    }
    router.reload({ only: ['readyForPickup', 'incomingFromRunners', 'completedOrders'] });
});

let pollTimer: number | null = null;
onMounted(() => {
    pollTimer = window.setInterval(() => {
        if (wsStatus.value === 'connected') return;
        router.reload({ only: ['readyForPickup', 'incomingFromRunners', 'completedOrders'] });
    }, 8000);
});
onBeforeUnmount(() => {
    if (pollTimer) window.clearInterval(pollTimer);
});

const selectedHub = computed(() => props.hubs.find((h) => h.id === props.selectedHubId) ?? props.hubs[0]);

function reloadHubData() {
    if (isRefreshing.value) return;
    isRefreshing.value = true;
    router.reload({
        only: ['readyForPickup', 'incomingFromRunners', 'completedOrders'],
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function whatsappUrl(rawPhone?: string | null, orderNumber?: string, pin?: string): string {
    const digits = (rawPhone || '').replace(/\D+/g, '');
    if (!digits) return '#';
    const intl = digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
    const text = encodeURIComponent(
        `Halo Kak, pesanan ${orderNumber || ''} sudah tiba di ${selectedHub.value?.name || 'Hub Bazar Utama'}. Silakan diambil dengan PIN ${pin || '-'}.`,
    );
    return `https://wa.me/${intl}?text=${text}`;
}

function filterList(list: HubOrder[]): HubOrder[] {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return list;

    return list.filter(
        (o) =>
            o.order_number.toLowerCase().includes(q) ||
            (o.batch_number || '').toLowerCase().includes(q) ||
            o.pickup_pin.toLowerCase().includes(q) ||
            (o.buyer_name || '').toLowerCase().includes(q) ||
            (o.buyer_phone || '').toLowerCase().includes(q) ||
            (o.tenant_name || '').toLowerCase().includes(q) ||
            (o.booth_number || '').toLowerCase().includes(q),
    );
}

const filteredReady = computed(() => filterList(props.readyForPickup));
const filteredIncoming = computed(() => filterList(props.incomingFromRunners));
const filteredCompleted = computed(() => filterList(props.completedOrders));

function openHandoverModal(order: HubOrder) {
    handoverTarget.value = order;
    pinInput.value = '';
    pinError.value = '';
}

function submitHandover() {
    if (!handoverTarget.value) return;
    submittingHandover.value = true;
    pinError.value = '';
    router.post(
        `/hub/orders/${handoverTarget.value.id}/handover`,
        { pickup_pin: pinInput.value.trim() },
        {
            preserveScroll: true,
            onSuccess: () => {
                handoverTarget.value = null;
            },
            onError: (errs) => {
                pinError.value = errs.pickup_pin || errs.status || 'PIN tidak sesuai.';
            },
            onFinish: () => {
                submittingHandover.value = false;
            },
        },
    );
}
const portalTheme = ROLE_THEMES.hub_officer;
</script>

<template>
    <Head :title="`Portal Petugas Hub — ${event.name}`" />

    <AppLayout :breadcrumbs="[{ title: 'Portal Hub Bazar', href: '/hub' }]">
        <div class="min-h-full w-full bg-[#F8F9FB] pb-[calc(6rem+env(safe-area-inset-bottom))] dark:bg-background lg:bg-transparent lg:p-6 lg:pb-6">
            <!-- Mobile Visitor-style Pastel Hero (< lg, flush with header) -->
            <div :class="['px-4 pb-5 pt-3.5 lg:hidden', portalTheme.heroPastelBgClass]">
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-[#7C3AED] px-3 py-1 text-[10px] font-black uppercase tracking-wider text-white"
                    >
                        <MapPin class="h-3 w-3 shrink-0" />
                        <span>{{ selectedHub?.code || 'HUB BAZAR' }}</span>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <span
                            class="inline-flex h-8 items-center gap-1.5 rounded-full bg-white px-2.5 text-[11px] font-bold text-[#1E242B] shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] dark:bg-card dark:text-foreground dark:ring-border"
                        >
                            <span :class="['h-1.5 w-1.5 rounded-full', wsStatus === 'connected' ? 'animate-pulse bg-[#7C3AED]' : 'bg-amber-500']" />
                            <span>{{ wsStatus === 'connected' ? 'Live' : 'Auto' }}</span>
                        </span>
                        <button
                            type="button"
                            @click="reloadHubData"
                            :disabled="isRefreshing"
                            aria-label="Muat ulang data Hub"
                            class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] transition active:scale-90 disabled:opacity-60 dark:bg-card dark:text-foreground dark:ring-border"
                        >
                            <RefreshCw :class="['h-3.5 w-3.5', isRefreshing ? 'animate-spin' : '']" />
                        </button>
                    </div>
                </div>

                <div class="mt-3">
                    <h1 class="truncate text-[22px] font-black leading-tight tracking-tight text-[#1E242B] dark:text-foreground">
                        {{ selectedHub?.name || 'Hub Bazar Utama' }}
                    </h1>
                    <p class="mt-0.5 truncate text-xs font-medium text-[#5A626A] dark:text-muted-foreground">
                        {{ selectedHub?.zone_note || 'Meja serah-terima pesanan Bazar F&B ke pembeli' }}
                    </p>
                </div>

                <div v-if="hubs.length > 1" class="mt-3">
                    <FloatingSelect
                        :model-value="selectedHubId"
                        compact
                        theme="admin"
                        :icon="MapPin"
                        :options="hubs.map((h) => ({ value: h.id, label: h.name, description: h.zone_note || undefined }))"
                        @change="(val) => router.get('/hub', { hub_id: val }, { preserveState: false })"
                    />
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2.5">
                    <button
                        type="button"
                        @click="activeTab = 'ready'"
                        class="cursor-pointer rounded-2xl bg-white px-2.5 py-2.5 text-center shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] transition active:scale-[0.98] dark:bg-card dark:ring-border"
                    >
                        <div class="text-[11px] font-semibold text-[#5A626A] dark:text-muted-foreground">Siap Ambil</div>
                        <div class="mt-0.5 text-base font-black tabular-nums text-[#7C3AED]">{{ readyForPickup.length }}</div>
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'incoming'"
                        class="cursor-pointer rounded-2xl bg-white px-2.5 py-2.5 text-center shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] transition active:scale-[0.98] dark:bg-card dark:ring-border"
                    >
                        <div class="text-[11px] font-semibold text-[#5A626A] dark:text-muted-foreground">Menuju Hub</div>
                        <div class="mt-0.5 text-base font-black tabular-nums text-[#1E242B] dark:text-foreground">
                            {{ incomingFromRunners.length }}
                        </div>
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'completed'"
                        class="cursor-pointer rounded-2xl bg-white px-2.5 py-2.5 text-center shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] transition active:scale-[0.98] dark:bg-card dark:ring-border"
                    >
                        <div class="text-[11px] font-semibold text-[#5A626A] dark:text-muted-foreground">Selesai</div>
                        <div class="mt-0.5 text-base font-black tabular-nums text-emerald-700 dark:text-emerald-400">
                            {{ completedOrders.length }}
                        </div>
                    </button>
                </div>
            </div>

            <div class="space-y-4 px-4 pt-4 sm:px-5 lg:space-y-5 lg:p-0">
                <!-- Desktop Header Card (>= lg) -->
                <div
                    :class="[
                        'shadow-xs hidden flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4 lg:flex',
                        portalTheme.desktopBorderAccentClass,
                    ]"
                >
                    <div class="flex items-center gap-3">
                        <div :class="['flex h-11 w-11 items-center justify-center rounded-xl', portalTheme.desktopIconBoxClass]">
                            <MapPin class="h-5 w-5" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h1 class="text-base font-black text-foreground">{{ selectedHub?.name || 'Hub Bazar Utama' }}</h1>
                                <span
                                    :class="['rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider', portalTheme.badgeClass]"
                                >
                                    {{ portalTheme.badgeLabel }}
                                </span>
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ selectedHub?.zone_note || 'Meja serah-terima pesanan Bazar F&B ke pembeli' }}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            :class="[
                                'inline-flex h-9 items-center gap-1.5 rounded-xl border px-3 text-[11px] font-bold',
                                wsStatus === 'connected'
                                    ? 'border-emerald-500/35 bg-emerald-500/10 text-emerald-700'
                                    : 'border-border bg-muted text-muted-foreground',
                            ]"
                        >
                            <span :class="['h-2 w-2 rounded-full', wsStatus === 'connected' ? 'bg-emerald-500' : 'bg-amber-400']" />
                            <span>{{ wsStatus === 'connected' ? 'Reverb Live' : 'Auto Sync' }}</span>
                        </span>

                        <button
                            type="button"
                            @click="reloadHubData"
                            :disabled="isRefreshing"
                            class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 text-xs font-bold text-foreground transition hover:bg-muted disabled:opacity-60"
                        >
                            <RefreshCw :class="['h-3.5 w-3.5', isRefreshing ? 'animate-spin' : '']" />
                            <span>Muat Ulang</span>
                        </button>

                        <div v-if="hubs.length > 1" class="w-48">
                            <FloatingSelect
                                :model-value="selectedHubId"
                                compact
                                theme="admin"
                                :icon="MapPin"
                                :options="hubs.map((h) => ({ value: h.id, label: h.name }))"
                                @change="(val) => router.get('/hub', { hub_id: val }, { preserveState: false })"
                            />
                        </div>
                    </div>
                </div>

                <!-- Desktop KPI Strip (>= lg) -->
                <div class="hidden grid-cols-3 gap-3 lg:grid">
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="text-[11px] font-semibold text-muted-foreground">Siap Diambil Pembeli di Hub</div>
                        <div class="mt-1 text-2xl font-black tabular-nums text-emerald-600">{{ readyForPickup.length }}</div>
                    </div>
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="text-[11px] font-semibold text-muted-foreground">Sedang Diantar Runner ke Hub</div>
                        <div class="mt-1 text-2xl font-black tabular-nums text-amber-600">{{ incomingFromRunners.length }}</div>
                    </div>
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="text-[11px] font-semibold text-muted-foreground">Selesai Diserahkan Hari Ini</div>
                        <div class="mt-1 text-2xl font-black tabular-nums text-foreground">{{ completedOrders.length }}</div>
                    </div>
                </div>

                <!-- Search & Desktop Tab Bar -->
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="hidden grid-cols-3 gap-1.5 rounded-2xl border bg-muted/40 p-1.5 lg:inline-grid">
                        <button
                            type="button"
                            @click="activeTab = 'ready'"
                            :class="[
                                'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                                activeTab === 'ready' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                            ]"
                        >
                            <span>Siap Ambil</span>
                            <span v-if="readyForPickup.length > 0" class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] text-white">{{
                                readyForPickup.length
                            }}</span>
                        </button>
                        <button
                            type="button"
                            @click="activeTab = 'incoming'"
                            :class="[
                                'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                                activeTab === 'incoming' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                            ]"
                        >
                            <span>Dari Tenant</span>
                            <span v-if="incomingFromRunners.length > 0" class="rounded-full bg-amber-500 px-2 py-0.5 text-[10px] text-slate-950">{{
                                incomingFromRunners.length
                            }}</span>
                        </button>
                        <button
                            type="button"
                            @click="activeTab = 'completed'"
                            :class="[
                                'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                                activeTab === 'completed' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                            ]"
                        >
                            <span>Selesai</span>
                        </button>
                    </div>

                    <div class="relative w-full lg:w-80">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari PIN, No. Order, Tenant, atau Pembeli..."
                            class="w-full rounded-2xl border bg-card py-2.5 pl-9 pr-9 text-xs font-semibold outline-none focus:border-primary lg:rounded-xl"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            aria-label="Hapus pencarian"
                            class="absolute right-2.5 top-1/2 flex h-6 w-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full text-muted-foreground hover:bg-muted"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <!-- TAB 1: READY FOR PICKUP (ARRIVED_AT_HUB) -->
                <div v-if="activeTab === 'ready'" class="space-y-3.5">
                    <div
                        v-if="filteredReady.length === 0"
                        class="rounded-2xl border border-dashed bg-card p-10 text-center text-xs text-muted-foreground"
                    >
                        Belum ada pesanan yang menunggu diambil di meja Hub saat ini.
                    </div>
                    <div v-for="o in filteredReady" :key="o.id" class="shadow-xs rounded-2xl border-2 border-emerald-500/40 bg-card p-4 sm:p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3 border-b pb-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-sm font-black text-primary">{{ o.order_number }}</span>
                                    <span
                                        v-if="o.batch_number"
                                        class="rounded-full bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                                    >
                                        {{ o.batch_number }}
                                    </span>
                                    <span class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">
                                        Tiba {{ o.arrived_at || '-' }}
                                    </span>
                                    <span v-if="o.auto_complete_at" class="text-[10px] font-semibold text-muted-foreground">
                                        Auto-selesai {{ o.auto_complete_at }}
                                    </span>
                                </div>
                                <div class="mt-1.5 text-xs font-extrabold text-foreground">Pemesan: {{ o.buyer_name || '-' }}</div>
                                <div class="mt-0.5 text-[11px] font-semibold text-muted-foreground">
                                    <Store class="mr-1 inline h-3 w-3" />{{ o.tenant_name }} ({{ o.booth_number }})
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-2.5">
                                <div class="rounded-xl bg-amber-500/15 px-3 py-1.5 text-center">
                                    <div class="text-[9px] font-bold uppercase text-amber-800">PIN Ambil</div>
                                    <div class="font-mono text-base font-black text-amber-900">{{ o.pickup_pin }}</div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[10px] font-semibold text-muted-foreground">Subtotal</div>
                                    <div class="text-xs font-black tabular-nums">{{ formatRupiah(o.subtotal_amount) }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="my-3 space-y-2 text-xs">
                            <div class="rounded-xl bg-muted/40 px-3 py-2 font-bold">
                                {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}
                            </div>
                            <div
                                v-if="o.buyer_note"
                                class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-3 py-1.5 text-[11px] text-amber-900 dark:text-amber-200"
                            >
                                Catatan Pembeli: <strong>{{ o.buyer_note }}</strong>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground">
                                <span>
                                    Runner: <strong class="text-foreground">{{ o.runner_name || '-' }}</strong>
                                </span>
                                <div v-if="o.buyer_phone" class="flex items-center gap-1.5">
                                    <a
                                        :href="`tel:${o.buyer_phone}`"
                                        class="inline-flex items-center gap-1 rounded-lg border px-2 py-1 text-[11px] font-bold text-foreground transition hover:bg-muted"
                                    >
                                        <Phone class="h-3 w-3 text-primary" />
                                        <span>Telepon</span>
                                    </a>
                                    <a
                                        :href="whatsappUrl(o.buyer_phone, o.order_number, o.pickup_pin)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-2 py-1 text-[11px] font-bold text-emerald-700 transition hover:bg-emerald-500/20"
                                    >
                                        <MessageCircle class="h-3 w-3" />
                                        <span>WhatsApp</span>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="openHandoverModal(o)"
                            class="shadow-xs flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-xs font-black text-white transition hover:bg-emerald-500 active:scale-[0.99] sm:text-sm"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                            <span>Verifikasi PIN &amp; Serahkan ke Pembeli</span>
                        </button>
                    </div>
                </div>

                <!-- TAB 2: INCOMING FROM RUNNERS -->
                <div v-else-if="activeTab === 'incoming'" class="space-y-3">
                    <div
                        v-if="filteredIncoming.length === 0"
                        class="rounded-2xl border border-dashed bg-card p-10 text-center text-xs text-muted-foreground"
                    >
                        Tidak ada pesanan dalam perjalanan dari tenant ke Hub saat ini.
                    </div>
                    <div
                        v-for="o in filteredIncoming"
                        :key="o.id"
                        class="shadow-xs flex flex-col justify-between gap-2.5 rounded-2xl border bg-card p-4 text-xs sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-black text-primary">{{ o.order_number }}</span>
                                <span
                                    v-if="o.batch_number"
                                    class="rounded-full bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                                >
                                    {{ o.batch_number }}
                                </span>
                                <span class="rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[10px] font-bold text-amber-700">{{
                                    o.status_label
                                }}</span>
                                <span class="font-mono text-[11px] font-bold text-muted-foreground">PIN: {{ o.pickup_pin }}</span>
                            </div>
                            <div class="font-semibold">{{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}</div>
                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[11px] text-muted-foreground">
                                <span class="inline-flex items-center gap-1"
                                    ><Store class="h-3 w-3" /> {{ o.tenant_name }} ({{ o.booth_number }})</span
                                >
                                <span
                                    >• Pembeli: <strong>{{ o.buyer_name }}</strong></span
                                >
                                <span v-if="o.runner_name" class="inline-flex items-center gap-1 font-bold text-emerald-700">
                                    <Truck class="h-3 w-3" /> {{ o.runner_name }}
                                </span>
                            </div>
                        </div>
                        <div
                            class="inline-flex w-fit shrink-0 items-center gap-1 rounded-xl bg-muted px-3 py-1.5 text-[11px] font-bold text-muted-foreground"
                        >
                            <Clock class="h-3.5 w-3.5" /> {{ o.runner_name ? 'Menuju Hub' : 'Menunggu Runner' }}
                        </div>
                    </div>
                </div>

                <!-- TAB 3: COMPLETED HISTORY -->
                <div v-else class="space-y-3">
                    <div
                        v-if="filteredCompleted.length === 0"
                        class="rounded-2xl border border-dashed bg-card p-10 text-center text-xs text-muted-foreground"
                    >
                        Belum ada riwayat serah terima pesanan di Hub.
                    </div>
                    <div
                        v-for="o in filteredCompleted"
                        :key="o.id"
                        class="flex flex-col justify-between gap-2 rounded-2xl border bg-card p-4 text-xs sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0">
                            <div class="font-mono font-black">{{ o.order_number }} · {{ o.buyer_name }}</div>
                            <div class="mt-0.5 text-muted-foreground">
                                {{ o.tenant_name }} ({{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}) · Selesai {{ o.completed_at || '-' }}
                            </div>
                        </div>
                        <span
                            class="inline-flex w-fit shrink-0 items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-1 text-[10px] font-bold text-emerald-700"
                        >
                            <PackageCheck class="h-3.5 w-3.5" /> Selesai Diambil
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- PIN Handover Verification Modal / Bottom Sheet on Mobile -->
        <div
            v-if="handoverTarget"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-0 sm:items-center sm:p-4"
            @click.self="handoverTarget = null"
        >
            <div
                class="galaksi-sheet-enter w-full max-w-sm rounded-t-3xl border bg-card p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-xl sm:rounded-2xl sm:pb-5"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted-foreground/25 sm:hidden" />
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Serah Terima Hub</div>
                        <h3 class="font-mono text-sm font-black">{{ handoverTarget.order_number }}</h3>
                    </div>
                    <button type="button" @click="handoverTarget = null" class="cursor-pointer rounded-full p-1 hover:bg-muted">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="mt-3 rounded-xl bg-muted/50 p-3 text-xs">
                    <div class="font-bold">{{ handoverTarget.buyer_name }}</div>
                    <div class="mt-0.5 text-muted-foreground">{{ handoverTarget.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}</div>
                </div>

                <form @submit.prevent="submitHandover" class="mt-4 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-bold">Masukkan 4 Digit PIN Pengambilan Pembeli</label>
                        <input
                            v-model="pinInput"
                            type="text"
                            inputmode="numeric"
                            maxlength="10"
                            autofocus
                            :placeholder="`Contoh: ${handoverTarget.pickup_pin} (kosongkan jika manual)`"
                            class="w-full rounded-xl border bg-background px-3 py-2.5 font-mono text-sm font-black tracking-widest outline-none focus:border-primary"
                        />
                        <p v-if="pinError" class="mt-1 text-xs font-bold text-rose-600">{{ pinError }}</p>
                    </div>
                    <button
                        type="submit"
                        :disabled="submittingHandover"
                        class="w-full cursor-pointer rounded-xl bg-emerald-600 px-4 py-3 text-xs font-black text-white hover:bg-emerald-500 disabled:opacity-50"
                    >
                        {{ submittingHandover ? 'Memproses...' : 'Konfirmasi Sudah Diterima Pembeli' }}
                    </button>
                </form>
            </div>
        </div>

        <!-- Floating Glass Pill Bottom Navigation Bar (< lg, matching Visitor style) -->
        <div class="pointer-events-none fixed inset-x-0 bottom-0 z-40 px-4 pb-[max(1rem,env(safe-area-inset-bottom))] lg:hidden">
            <nav
                aria-label="Navigasi Hub Mobile"
                class="pointer-events-auto mx-auto max-w-[396px] rounded-full border border-white/60 bg-white/75 p-1.5 shadow-[0_10px_34px_rgba(15,23,42,0.12),inset_0_1px_0_rgba(255,255,255,0.85)] ring-1 ring-black/[0.05] backdrop-blur-2xl backdrop-saturate-150 dark:border-white/15 dark:bg-card/85"
            >
                <div class="grid grid-cols-3 items-center gap-1">
                    <button
                        type="button"
                        @click="activeTab = 'ready'"
                        :class="[
                            'relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2.5 text-[11px] font-bold transition active:scale-95',
                            activeTab === 'ready'
                                ? portalTheme.publicMobileNavActivePillClass
                                : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                        ]"
                    >
                        <span class="relative inline-flex">
                            <PackageCheck
                                :class="['h-[18px] w-[18px] transition', activeTab === 'ready' ? portalTheme.publicMobileNavActiveIconClass : '']"
                            />
                            <span
                                v-if="readyForPickup.length > 0"
                                class="absolute -right-2.5 -top-1 rounded-full bg-[#7C3AED] px-1 text-[9px] font-black leading-tight text-white"
                            >
                                {{ readyForPickup.length }}
                            </span>
                        </span>
                        <span>Siap Ambil</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'incoming'"
                        :class="[
                            'relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2.5 text-[11px] font-bold transition active:scale-95',
                            activeTab === 'incoming'
                                ? portalTheme.publicMobileNavActivePillClass
                                : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                        ]"
                    >
                        <span class="relative inline-flex">
                            <Truck
                                :class="['h-[18px] w-[18px] transition', activeTab === 'incoming' ? portalTheme.publicMobileNavActiveIconClass : '']"
                            />
                            <span
                                v-if="incomingFromRunners.length > 0"
                                class="absolute -right-2.5 -top-1 rounded-full bg-amber-500 px-1 text-[9px] font-black leading-tight text-slate-950"
                            >
                                {{ incomingFromRunners.length }}
                            </span>
                        </span>
                        <span>Dari Tenant</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'completed'"
                        :class="[
                            'relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2.5 text-[11px] font-bold transition active:scale-95',
                            activeTab === 'completed'
                                ? portalTheme.publicMobileNavActivePillClass
                                : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                        ]"
                    >
                        <span class="relative inline-flex">
                            <CheckCircle2
                                :class="['h-[18px] w-[18px] transition', activeTab === 'completed' ? portalTheme.publicMobileNavActiveIconClass : '']"
                            />
                            <span
                                v-if="completedOrders.length > 0"
                                class="absolute -right-2.5 -top-1 rounded-full bg-slate-700 px-1 text-[9px] font-black leading-tight text-white"
                            >
                                {{ completedOrders.length }}
                            </span>
                        </span>
                        <span>Selesai</span>
                    </button>
                </div>
            </nav>
        </div>
    </AppLayout>
</template>
