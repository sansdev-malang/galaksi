<script setup lang="ts">
import FloatingSelect from '@/components/FloatingSelect.vue';
import { ROLE_THEMES } from '@/composables/useRoleTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import { playAlertChime, showBrowserNotification, subscribeToWebPush } from '@/lib/galaksiAudio';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import {
    AlertTriangle,
    ArrowRight,
    Bell,
    BellRing,
    Bike,
    CheckCircle2,
    Clock,
    MapPin,
    MessageCircle,
    PackageCheck,
    Phone,
    Power,
    RefreshCw,
    Search,
    Store,
    Truck,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface RunnerOrder {
    id: number;
    batch_id?: number;
    batch_number?: string | null;
    order_number: string;
    pickup_pin: string;
    status: string;
    status_label: string;
    subtotal_amount?: number;
    tenant_name: string | null;
    booth_number: string | null;
    hub_name: string | null;
    hub_zone_note: string | null;
    buyer_name: string | null;
    buyer_phone: string | null;
    buyer_note: string | null;
    ready_at: string | null;
    claimed_at?: string | null;
    picked_up_at?: string | null;
    arrived_at: string | null;
    is_delayed?: boolean;
    items: Array<{ id: number; name: string; qty: number; notes?: string | null }>;
}

interface RunnerBatchGroup {
    batch_id: number;
    batch_number: string;
    runner_fee_amount: number;
    hub_name: string | null;
    hub_zone_note: string | null;
    buyer_name: string | null;
    buyer_phone: string | null;
    buyer_note: string | null;
    ready_at: string | null;
    claimed_at: string | null;
    arrived_at: string | null;
    is_delayed?: boolean;
    total_booths_count: number;
    ready_count: number;
    claimed_count: number;
    on_delivery_count: number;
    waiting_count: number;
    arrived_count: number;
    rejected_count: number;
    total_items_qty: number;
    orders: RunnerOrder[];
}

interface RunnerOption {
    id: number;
    code: string;
    name: string;
    availability_status: string;
}

interface Props {
    event: { id: number; name: string; fb_runner_fee?: number };
    runner: {
        id: number;
        code: string;
        name: string;
        zone_note: string | null;
        availability_status: string;
    } | null;
    allRunners?: RunnerOption[];
    stats?: {
        available_count: number;
        active_count: number;
        completed_count: number;
        estimated_earnings: number;
    };
    availableBatches?: RunnerBatchGroup[];
    myActiveBatches?: RunnerBatchGroup[];
    historyBatches?: RunnerBatchGroup[];
    availableOrders: RunnerOrder[];
    myActiveOrders: RunnerOrder[];
    historyOrders: RunnerOrder[];
}

const props = withDefaults(defineProps<Props>(), {
    allRunners: () => [],
    availableBatches: () => [],
    myActiveBatches: () => [],
    historyBatches: () => [],
});

const page = usePage<{ vapidPublicKey?: string | null }>();
const activeTab = ref<'available' | 'active' | 'history'>(
    props.myActiveBatches.length > 0 || props.myActiveOrders.length > 0 ? 'active' : 'available',
);
const searchQuery = ref('');
const notifEnabled = ref(typeof Notification !== 'undefined' && Notification.permission === 'granted');
const pushSynced = ref(false);
const isRefreshing = ref(false);
const processingOrderId = ref<number | null>(null);
const processingBatchId = ref<number | null>(null);
const wsStatus = useConnectionStatus();

async function enableNotif() {
    playAlertChime('runner_job');
    const result = await subscribeToWebPush(page.props.vapidPublicKey ?? null);
    notifEnabled.value = result.granted;
    pushSynced.value = result.subscribed;
}

const reloadKeys = ['availableBatches', 'myActiveBatches', 'historyBatches', 'availableOrders', 'myActiveOrders', 'historyOrders', 'runner', 'stats'];

function reloadPortalData() {
    isRefreshing.value = true;
    router.reload({
        only: reloadKeys,
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

useEcho(
    `runners.event.${props.event.id}`,
    '.food-order.updated',
    (payload: { status?: string; order_number?: string; tenant_name?: string; hub_name?: string; runner_id?: number | null }) => {
        const isUnclaimedReady = payload?.status === 'ready_for_pickup';
        const isAssignedReady = payload?.status === 'claimed_by_runner' && props.runner?.id && payload?.runner_id === props.runner.id;
        if (isUnclaimedReady || isAssignedReady) {
            playAlertChime('runner_job');
            showBrowserNotification(
                isAssignedReady
                    ? `Booth Siap Ambil: ${payload.tenant_name || payload.order_number}!`
                    : `Transaksi Siap Ambil: ${payload.order_number}!`,
                `${payload.tenant_name || 'Tenant'} → ${payload.hub_name || 'Hub'}`,
            );
        }
        router.reload({ only: reloadKeys });
    },
);

let pollTimer: number | null = null;
onMounted(() => {
    if (notifEnabled.value) {
        subscribeToWebPush(page.props.vapidPublicKey ?? null).then((res) => {
            pushSynced.value = res.subscribed;
        });
    }
    pollTimer = window.setInterval(() => {
        if (wsStatus.value === 'connected') return;
        router.reload({ only: reloadKeys });
    }, 8000);
});
onBeforeUnmount(() => {
    if (pollTimer) window.clearInterval(pollTimer);
});

const statusMeta = computed(() => {
    const status = props.runner?.availability_status || 'offline';
    if (status === 'busy') {
        return { label: 'SEDANG ANTAR', pillClass: 'bg-amber-400 text-[#052920]', dotClass: 'bg-[#052920]' };
    }
    if (status === 'online') {
        return { label: 'ONLINE', pillClass: 'bg-emerald-500 text-white', dotClass: 'bg-white' };
    }
    return { label: 'OFFLINE', pillClass: 'bg-slate-600 text-white', dotClass: 'bg-slate-300' };
});

function filterBatchList(list: RunnerBatchGroup[]): RunnerBatchGroup[] {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return list;
    return list.filter(
        (b) =>
            b.batch_number.toLowerCase().includes(q) ||
            (b.hub_name || '').toLowerCase().includes(q) ||
            (b.buyer_name || '').toLowerCase().includes(q) ||
            b.orders.some(
                (o) =>
                    o.order_number.toLowerCase().includes(q) ||
                    o.pickup_pin.toLowerCase().includes(q) ||
                    (o.tenant_name || '').toLowerCase().includes(q) ||
                    (o.booth_number || '').toLowerCase().includes(q),
            ),
    );
}

const filteredAvailableBatches = computed(() => filterBatchList(props.availableBatches));
const filteredHistoryBatches = computed(() => filterBatchList(props.historyBatches));

const isBusy = computed(() => processingOrderId.value !== null || processingBatchId.value !== null);

function orderStatusBadge(status: string): { label: string; classes: string } {
    switch (status) {
        case 'ready_for_pickup':
            return { label: 'Siap Diambil', classes: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' };
        case 'claimed_by_runner':
            return { label: 'Siap Ambil di Booth', classes: 'bg-amber-500/15 text-amber-800 dark:text-amber-300' };
        case 'on_delivery':
            return { label: 'OTW ke Hub', classes: 'bg-sky-500/15 text-sky-700 dark:text-sky-300' };
        case 'arrived_at_hub':
        case 'completed':
            return { label: 'Sudah di Hub', classes: 'bg-emerald-600/15 text-emerald-700 dark:text-emerald-300' };
        case 'rejected_by_tenant':
            return { label: 'Ditolak Tenant', classes: 'bg-rose-500/15 text-rose-700 dark:text-rose-300' };
        default:
            return { label: 'Sedang Dimasak Tenant', classes: 'bg-slate-200/80 text-slate-700 dark:bg-slate-800 dark:text-slate-300' };
    }
}

function whatsappUrl(rawPhone?: string | null, orderNumber?: string): string {
    const digits = (rawPhone || '').replace(/\D+/g, '');
    if (!digits) return '#';
    const intl = digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
    const text = encodeURIComponent(`Halo Kak, saya Runner GALAKSI mengantar transaksi ${orderNumber || ''}.`);
    return `https://wa.me/${intl}?text=${text}`;
}

function toggleOnline() {
    router.post('/runner/toggle-status', { runner_id: props.runner?.id }, { preserveScroll: true });
}

function claimBatch(batchId: number) {
    if (isBusy.value) return;
    processingBatchId.value = batchId;
    router.post(
        `/runner/batches/${batchId}/claim`,
        { runner_id: props.runner?.id },
        {
            preserveScroll: true,
            onSuccess: () => {
                activeTab.value = 'active';
            },
            onFinish: () => {
                processingBatchId.value = null;
            },
        },
    );
}

function pickupBatch(batchId: number) {
    if (isBusy.value) return;
    processingBatchId.value = batchId;
    router.post(
        `/runner/batches/${batchId}/pickup`,
        { runner_id: props.runner?.id },
        {
            preserveScroll: true,
            onFinish: () => {
                processingBatchId.value = null;
            },
        },
    );
}

function arriveBatch(batchId: number) {
    if (isBusy.value) return;
    processingBatchId.value = batchId;
    router.post(
        `/runner/batches/${batchId}/arrive`,
        { runner_id: props.runner?.id },
        {
            preserveScroll: true,
            onFinish: () => {
                processingBatchId.value = null;
            },
        },
    );
}

function pickupOrder(id: number) {
    if (isBusy.value) return;
    processingOrderId.value = id;
    router.post(
        `/runner/orders/${id}/pickup`,
        { runner_id: props.runner?.id },
        {
            preserveScroll: true,
            onFinish: () => {
                processingOrderId.value = null;
            },
        },
    );
}

function arriveAtHub(id: number) {
    if (isBusy.value) return;
    processingOrderId.value = id;
    router.post(
        `/runner/orders/${id}/arrive`,
        { runner_id: props.runner?.id },
        {
            preserveScroll: true,
            onFinish: () => {
                processingOrderId.value = null;
            },
        },
    );
}
const portalTheme = ROLE_THEMES.runner;
</script>

<template>
    <Head :title="`Portal Runner - ${event.name}`" />

    <AppLayout :breadcrumbs="[{ title: 'Portal Runner / Kurir', href: '/runner' }]">
        <div class="w-full space-y-4 p-3.5 pb-[calc(5.5rem+env(safe-area-inset-bottom))] sm:p-5 lg:space-y-5 lg:p-6">
            <!-- Mobile Android Courier Hero Card (< lg) -->
            <div :class="['rounded-3xl bg-gradient-to-br p-4 text-white shadow-md lg:hidden', portalTheme.heroGradient]">
                <div class="flex items-start justify-between gap-2.5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                :class="[
                                    'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold tracking-wide',
                                    portalTheme.heroBadgeClass,
                                ]"
                            >
                                <Bike class="h-3 w-3 shrink-0" />
                                <span>{{ runner?.code || 'RUNNER' }}</span>
                            </span>
                            <span
                                :class="[
                                    'inline-flex items-center gap-1 rounded-full bg-black/20 px-2 py-0.5 text-[10px] font-bold',
                                    portalTheme.heroSecondaryTextClass,
                                ]"
                            >
                                <span :class="['h-1.5 w-1.5 rounded-full', wsStatus === 'connected' ? 'bg-emerald-400' : 'bg-amber-300']" />
                                <span>{{ wsStatus === 'connected' ? 'Live' : 'Auto' }}</span>
                            </span>
                        </div>
                        <h1 class="mt-1.5 truncate text-lg font-black tracking-tight">{{ runner?.name || 'Runner Event' }}</h1>
                        <p :class="['truncate text-[11px]', portalTheme.heroSubtextClass]">{{ runner?.zone_note || 'Area Event GALAKSI' }}</p>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <button
                            type="button"
                            @click="reloadPortalData"
                            :disabled="isRefreshing"
                            aria-label="Muat ulang daftar pengantaran"
                            class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-2xl bg-white/15 text-white transition active:scale-90 disabled:opacity-50"
                        >
                            <RefreshCw :class="['h-4 w-4', isRefreshing ? 'animate-spin' : '']" />
                        </button>
                        <button
                            type="button"
                            @click="enableNotif"
                            :aria-label="notifEnabled ? 'Tes bunyi notifikasi' : 'Aktifkan notifikasi'"
                            class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-2xl bg-white/15 text-white transition active:scale-90"
                        >
                            <BellRing v-if="pushSynced || notifEnabled" :class="['h-4 w-4', portalTheme.heroAccentTextClass]" />
                            <Bell v-else class="h-4 w-4" />
                        </button>
                        <button
                            v-if="runner"
                            type="button"
                            @click="toggleOnline"
                            :class="[
                                'inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-2xl px-3 text-[11px] font-black shadow-sm transition active:scale-95',
                                statusMeta.pillClass,
                            ]"
                        >
                            <Power class="h-3.5 w-3.5" />
                            <span>{{ statusMeta.label }}</span>
                        </button>
                    </div>
                </div>

                <!-- Admin Runner Switcher on Mobile -->
                <div v-if="allRunners.length > 1" class="mt-3">
                    <FloatingSelect
                        :model-value="runner?.id"
                        compact
                        theme="hero"
                        :icon="Bike"
                        :options="
                            allRunners.map((r) => ({
                                value: r.id,
                                label: `${r.name} (${r.code})`,
                                description: r.availability_status.toUpperCase(),
                            }))
                        "
                        @change="(val) => router.get('/runner', { runner_id: val }, { preserveState: false })"
                    />
                </div>

                <!-- Compact Courier KPI Strip -->
                <div v-if="stats" class="mt-3.5 space-y-2">
                    <div class="grid grid-cols-3 gap-2 rounded-2xl bg-black/20 p-2.5 text-center">
                        <div>
                            <div :class="['text-[10px] font-semibold', portalTheme.heroSubtextClass]">Siap Ambil</div>
                            <div :class="['mt-0.5 text-sm font-black tabular-nums', portalTheme.heroAccentTextClass]">
                                {{ stats.available_count }}
                            </div>
                        </div>
                        <div class="border-x border-white/10 px-1">
                            <div :class="['text-[10px] font-semibold', portalTheme.heroSubtextClass]">Tugas Aktif</div>
                            <div class="mt-0.5 text-sm font-black tabular-nums">{{ stats.active_count }}</div>
                        </div>
                        <div>
                            <div :class="['text-[10px] font-semibold', portalTheme.heroSubtextClass]">Selesai</div>
                            <div class="mt-0.5 text-sm font-black tabular-nums text-emerald-300">{{ stats.completed_count }}</div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between rounded-2xl bg-white/10 px-3.5 py-2 text-xs">
                        <span :class="['font-semibold', portalTheme.heroSubtextClass]">
                            Jasa Runner <span v-if="event.fb_runner_fee">({{ formatRupiah(event.fb_runner_fee) }}/tx)</span>
                        </span>
                        <span :class="['font-black tabular-nums', portalTheme.heroAccentTextClass]">{{
                            formatRupiah(stats.estimated_earnings)
                        }}</span>
                    </div>
                </div>
            </div>

            <!-- Desktop Driver Header (>= lg) -->
            <div
                :class="[
                    'shadow-xs hidden flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4 lg:flex',
                    portalTheme.desktopBorderAccentClass,
                ]"
            >
                <div class="flex items-center gap-3">
                    <div :class="['flex h-11 w-11 items-center justify-center rounded-xl', portalTheme.desktopIconBoxClass]">
                        <Bike class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-black text-foreground">{{ runner?.name || 'Runner' }} ({{ runner?.code || '-' }})</span>
                            <span :class="['rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider', portalTheme.badgeClass]">
                                {{ portalTheme.badgeLabel }}
                            </span>
                        </div>
                        <div class="text-[11px] text-muted-foreground">{{ runner?.zone_note || 'Area Event GALAKSI' }}</div>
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
                        <span>{{ wsStatus === 'connected' ? 'Reverb Live' : 'Polling' }}</span>
                    </span>
                    <div v-if="allRunners.length > 1" class="w-48">
                        <FloatingSelect
                            :model-value="runner?.id"
                            compact
                            theme="admin"
                            :icon="Bike"
                            :options="allRunners.map((r) => ({ value: r.id, label: `${r.name} (${r.code})` }))"
                            @change="(val) => router.get('/runner', { runner_id: val }, { preserveState: false })"
                        />
                    </div>
                    <button
                        type="button"
                        @click="reloadPortalData"
                        :disabled="isRefreshing"
                        class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 text-xs font-bold hover:bg-muted disabled:opacity-50"
                    >
                        <RefreshCw :class="['h-3.5 w-3.5', isRefreshing ? 'animate-spin' : '']" />
                        <span>Muat Ulang</span>
                    </button>
                    <button
                        type="button"
                        @click="enableNotif"
                        class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 text-xs font-bold hover:bg-muted"
                    >
                        <Bell class="h-3.5 w-3.5 text-amber-500" />
                        <span>{{ pushSynced ? 'Push PWA Aktif (Tes)' : notifEnabled ? 'Tes Bunyi' : 'Aktifkan Notif & Push' }}</span>
                    </button>

                    <button
                        v-if="runner"
                        type="button"
                        @click="toggleOnline"
                        :class="['inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 text-xs font-black', statusMeta.pillClass]"
                    >
                        <Power class="h-3.5 w-3.5" />
                        <span>{{ statusMeta.label }}</span>
                    </button>
                </div>
            </div>

            <!-- Offline Reminder Banner -->
            <div
                v-if="runner && runner.availability_status === 'offline'"
                class="flex flex-wrap items-center justify-between gap-2 rounded-3xl border border-amber-400/50 bg-amber-50 px-4 py-3 text-xs text-amber-950 dark:bg-amber-950/30 dark:text-amber-200 lg:rounded-2xl"
            >
                <div class="flex items-center gap-2 font-semibold">
                    <AlertTriangle class="h-4 w-4 shrink-0 text-amber-600" />
                    <span>Status Anda masih OFFLINE. Aktifkan ONLINE untuk menerima notifikasi order baru.</span>
                </div>
                <button
                    type="button"
                    @click="toggleOnline"
                    class="cursor-pointer rounded-full bg-emerald-600 px-3.5 py-1.5 text-[11px] font-black text-white active:scale-95"
                >
                    Aktifkan ONLINE
                </button>
            </div>

            <!-- Desktop Runner Stats Strip (>= lg) -->
            <div v-if="stats" class="hidden grid-cols-2 gap-3 lg:grid lg:grid-cols-4">
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="text-[11px] font-semibold text-muted-foreground">Order Siap Ambil</div>
                    <div class="mt-1 text-xl font-black tabular-nums text-amber-600">{{ stats.available_count }}</div>
                </div>
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="text-[11px] font-semibold text-muted-foreground">Tugas Sedang Diantar</div>
                    <div class="mt-1 text-xl font-black tabular-nums text-primary">{{ stats.active_count }}</div>
                </div>
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="text-[11px] font-semibold text-muted-foreground">Total Antar Selesai</div>
                    <div class="mt-1 text-xl font-black tabular-nums text-emerald-600">{{ stats.completed_count }}</div>
                </div>
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="text-[11px] font-semibold text-muted-foreground">
                        Jasa Runner <span v-if="event.fb_runner_fee">({{ formatRupiah(event.fb_runner_fee) }}/tx)</span>
                    </div>
                    <div class="mt-1 text-xl font-black tabular-nums">{{ formatRupiah(stats.estimated_earnings) }}</div>
                </div>
            </div>

            <!-- Desktop Tabs (>= lg) -->
            <div class="hidden grid-cols-3 gap-1.5 rounded-2xl border bg-muted/40 p-1.5 lg:grid">
                <button
                    type="button"
                    @click="activeTab = 'available'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-extrabold transition',
                        activeTab === 'available' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                    ]"
                >
                    <span>Siap Ambil</span>
                    <span v-if="availableBatches.length > 0" class="rounded-full bg-amber-500 px-2 py-0.5 text-[10px] text-slate-950">{{
                        availableBatches.length
                    }}</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'active'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-extrabold transition',
                        activeTab === 'active' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                    ]"
                >
                    <span>Tugas Saya</span>
                    <span v-if="myActiveBatches.length > 0" class="rounded-full bg-primary px-2 py-0.5 text-[10px] text-primary-foreground">{{
                        myActiveBatches.length
                    }}</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'history'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-extrabold transition',
                        activeTab === 'history' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                    ]"
                >
                    <span>Riwayat ({{ historyBatches.length }})</span>
                </button>
            </div>

            <!-- Search Filter Bar (when viewing Available or History with items) -->
            <div
                v-if="(activeTab === 'available' && availableBatches.length > 1) || (activeTab === 'history' && historyBatches.length > 2)"
                class="relative"
            >
                <Search class="pointer-events-none absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                <input
                    v-model="searchQuery"
                    type="text"
                    placeholder="Cari kode transaksi, booth, hub, nama pembeli, atau PIN..."
                    class="h-10 w-full rounded-2xl border bg-card pl-10 pr-9 text-xs font-semibold outline-none focus:border-primary lg:rounded-xl"
                />
                <button
                    v-if="searchQuery"
                    type="button"
                    @click="searchQuery = ''"
                    aria-label="Hapus pencarian"
                    class="absolute right-3 top-3 cursor-pointer text-muted-foreground hover:text-foreground"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- Available Transactions (Per Batch, 1 Runner holds whole transaction) -->
            <div v-if="activeTab === 'available'" class="space-y-3.5 lg:space-y-4">
                <div
                    v-if="filteredAvailableBatches.length === 0"
                    class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                >
                    <Truck class="mx-auto mb-2 h-7 w-7 opacity-35" />
                    {{ searchQuery ? 'Tidak ada transaksi siap ambil yang cocok.' : 'Belum ada pesanan siap kirim dari tenant saat ini.' }}
                </div>
                <div
                    v-for="b in filteredAvailableBatches"
                    :key="`avail-batch-${b.batch_id}`"
                    class="rounded-3xl border-2 border-amber-500/45 bg-card p-4 shadow-sm sm:p-5 lg:rounded-2xl"
                >
                    <div class="flex items-start justify-between gap-2 border-b pb-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-mono text-sm font-black text-primary">{{ b.batch_number }}</span>
                                <span
                                    v-if="b.total_booths_count > 1"
                                    class="rounded-full bg-indigo-500/15 px-2 py-0.5 text-[10px] font-extrabold text-indigo-700 dark:text-indigo-300"
                                >
                                    {{ b.total_booths_count }} Booth · 1 Transaksi
                                </span>
                                <span
                                    v-if="b.is_delayed"
                                    class="inline-flex items-center gap-1 rounded-full bg-rose-500/15 px-2 py-0.5 text-[10px] font-extrabold text-rose-600"
                                >
                                    <AlertTriangle class="h-3 w-3" /> Prioritas (&gt;5m)
                                </span>
                            </div>
                            <div class="mt-0.5 text-[11px] font-medium text-muted-foreground">
                                Siap jam {{ b.ready_at || '-' }} · {{ b.buyer_name }} · {{ b.total_items_qty }} Item
                            </div>
                        </div>
                        <div
                            v-if="b.runner_fee_amount > 0"
                            class="shrink-0 rounded-2xl bg-emerald-50 px-3 py-1.5 text-center ring-1 ring-emerald-200 dark:bg-emerald-950/30 dark:ring-emerald-900/40"
                        >
                            <div class="text-[9px] font-extrabold uppercase text-emerald-700 dark:text-emerald-300">Fee Runner</div>
                            <div class="text-xs font-black tabular-nums text-emerald-900 dark:text-emerald-200">
                                {{ formatRupiah(b.runner_fee_amount) }}
                            </div>
                        </div>
                    </div>

                    <!-- Booth List inside Transaction + Hub Destination -->
                    <div class="my-3 space-y-2 rounded-2xl bg-muted/40 p-3 text-xs">
                        <div v-for="o in b.orders" :key="`avail-ord-${o.id}`" class="rounded-xl bg-background/80 p-2.5 ring-1 ring-border/60">
                            <div class="flex flex-wrap items-center justify-between gap-1.5">
                                <div class="flex items-center gap-1.5 font-extrabold text-foreground">
                                    <span
                                        :class="[
                                            'h-2 w-2 shrink-0 rounded-full',
                                            o.status === 'ready_for_pickup' ? 'bg-emerald-500' : 'bg-amber-400',
                                        ]"
                                    />
                                    <span>{{ o.tenant_name }} ({{ o.booth_number }})</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-[10px] font-bold text-muted-foreground">PIN {{ o.pickup_pin }}</span>
                                    <span :class="['rounded-full px-2 py-0.5 text-[10px] font-extrabold', orderStatusBadge(o.status).classes]">
                                        {{ orderStatusBadge(o.status).label }}
                                    </span>
                                </div>
                            </div>
                            <div class="mt-1 text-[11px] font-semibold text-muted-foreground">
                                {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}
                            </div>
                        </div>

                        <div class="flex items-start gap-2.5 border-t border-dashed border-border pt-2">
                            <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-cyan-600 dark:text-cyan-400" />
                            <div class="min-w-0 flex-1">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Antar Semua ke Hub</div>
                                <div class="font-extrabold text-cyan-700 dark:text-cyan-400">
                                    {{ b.hub_name }}
                                    <span v-if="b.hub_zone_note" class="font-normal text-muted-foreground">· {{ b.hub_zone_note }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="b.buyer_note"
                        class="mb-3.5 rounded-xl bg-amber-500/10 px-3 py-1.5 text-xs font-medium text-amber-800 dark:text-amber-300"
                    >
                        Catatan Pembeli: {{ b.buyer_note }}
                    </div>

                    <button
                        type="button"
                        :disabled="isBusy"
                        @click="claimBatch(b.batch_id)"
                        class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-amber-500 px-4 py-3.5 text-xs font-black text-slate-950 shadow-sm transition hover:bg-amber-400 active:scale-[0.99] disabled:opacity-50 sm:text-sm lg:rounded-xl lg:py-3"
                    >
                        <Bike class="h-4 w-4" />
                        <span>
                            {{
                                processingBatchId === b.batch_id
                                    ? 'Mengambil Transaksi...'
                                    : b.total_booths_count > 1
                                      ? `Ambil Transaksi Ini (${b.total_booths_count} Booth)`
                                      : 'Ambil Pengantaran Ini'
                            }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- My Active Deliveries (Grouped 1 Card per Transaction) -->
            <div v-else-if="activeTab === 'active'" class="space-y-3.5 lg:space-y-4">
                <div
                    v-if="myActiveBatches.length === 0"
                    class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                >
                    <Bike class="mx-auto mb-2 h-7 w-7 opacity-35" />
                    <div>Tidak ada tugas antar aktif saat ini.</div>
                    <button
                        v-if="availableBatches.length > 0"
                        type="button"
                        @click="activeTab = 'available'"
                        class="mt-3 inline-flex cursor-pointer items-center gap-1 rounded-full bg-amber-500 px-4 py-2 text-xs font-black text-slate-950 active:scale-95"
                    >
                        <span>Lihat {{ availableBatches.length }} Transaksi Siap Ambil</span>
                        <ArrowRight class="h-3.5 w-3.5" />
                    </button>
                </div>

                <div
                    v-for="b in myActiveBatches"
                    :key="`active-batch-${b.batch_id}`"
                    class="rounded-3xl border-2 border-primary/45 bg-card p-4 shadow-sm sm:p-5 lg:rounded-2xl"
                >
                    <div class="flex items-start justify-between gap-2 border-b pb-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-mono text-sm font-black">{{ b.batch_number }}</span>
                                <span
                                    v-if="b.total_booths_count > 1"
                                    class="rounded-full bg-indigo-500/15 px-2 py-0.5 text-[10px] font-extrabold text-indigo-700 dark:text-indigo-300"
                                >
                                    {{ b.total_booths_count }} Booth
                                </span>
                            </div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs font-bold text-primary">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-primary" />
                                <span>
                                    {{ b.claimed_count + b.on_delivery_count }} siap/OTW
                                    <template v-if="b.waiting_count > 0"> · {{ b.waiting_count }} sedang dimasak</template>
                                    <template v-if="b.arrived_count > 0"> · {{ b.arrived_count }} di Hub</template>
                                </span>
                                <span v-if="b.claimed_at" class="font-normal text-muted-foreground">· Ambil {{ b.claimed_at }}</span>
                            </div>
                        </div>
                        <div v-if="b.runner_fee_amount > 0" class="shrink-0 rounded-2xl bg-muted px-3 py-1.5 text-center">
                            <div class="text-[9px] font-bold uppercase text-muted-foreground">Fee Tx</div>
                            <div class="text-xs font-black tabular-nums">{{ formatRupiah(b.runner_fee_amount) }}</div>
                        </div>
                    </div>

                    <!-- Per-Booth Steps inside Transaction -->
                    <div class="my-3 space-y-2">
                        <div v-for="o in b.orders" :key="`act-ord-${o.id}`" class="rounded-2xl border bg-muted/30 p-3 text-xs">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-extrabold text-foreground">{{ o.tenant_name }} ({{ o.booth_number }})</span>
                                        <span :class="['rounded-full px-2 py-0.5 text-[10px] font-extrabold', orderStatusBadge(o.status).classes]">
                                            {{ orderStatusBadge(o.status).label }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 font-mono text-[10.5px] text-muted-foreground">
                                        {{ o.order_number }} · PIN <strong class="text-foreground">{{ o.pickup_pin }}</strong>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-1.5 font-semibold text-foreground">
                                {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}
                            </div>

                            <div
                                v-if="o.status === 'waiting_tenant' || o.status === 'preparing'"
                                class="mt-2 rounded-xl bg-amber-500/10 px-2.5 py-1.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300"
                            >
                                Dikunci untuk Anda — notif akan masuk otomatis saat booth ini selesai masak.
                            </div>

                            <div v-else-if="o.status === 'claimed_by_runner' || o.status === 'on_delivery'" class="mt-2.5 flex flex-wrap gap-2">
                                <button
                                    v-if="o.status === 'claimed_by_runner'"
                                    type="button"
                                    :disabled="isBusy"
                                    @click="pickupOrder(o.id)"
                                    class="shadow-xs flex-1 cursor-pointer rounded-xl bg-primary px-3 py-2 text-[11px] font-black text-primary-foreground transition active:scale-95 disabled:opacity-50"
                                >
                                    {{ processingOrderId === o.id ? 'Memproses...' : 'Ambil di Booth → OTW' }}
                                </button>
                                <button
                                    type="button"
                                    :disabled="isBusy"
                                    @click="arriveAtHub(o.id)"
                                    :class="[
                                        'flex flex-1 cursor-pointer items-center justify-center gap-1 rounded-xl px-3 py-2 text-[11px] font-black transition active:scale-95 disabled:opacity-50',
                                        o.status === 'on_delivery'
                                            ? 'shadow-xs bg-emerald-600 text-white hover:bg-emerald-500'
                                            : 'border border-emerald-600/40 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300',
                                    ]"
                                >
                                    <CheckCircle2 class="h-3.5 w-3.5" />
                                    <span>Tiba di Hub</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Destination Hub & Buyer Contact -->
                    <div class="my-3 space-y-2 rounded-2xl bg-muted/35 p-3 text-xs">
                        <div>
                            <span class="text-muted-foreground">Antar ke:</span>
                            <strong class="ml-1 text-cyan-700 dark:text-cyan-400">{{ b.hub_name }}</strong>
                            <span v-if="b.hub_zone_note" class="text-muted-foreground"> — {{ b.hub_zone_note }}</span>
                        </div>
                        <div v-if="b.buyer_note" class="rounded-xl bg-amber-500/10 px-2.5 py-1.5 font-medium text-amber-800 dark:text-amber-300">
                            Catatan: {{ b.buyer_note }}
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-2">
                            <div class="min-w-0">
                                <span class="text-muted-foreground">Pemesan:</span>
                                <strong class="ml-1">{{ b.buyer_name }}</strong>
                            </div>
                            <div v-if="b.buyer_phone" class="flex shrink-0 items-center gap-1.5">
                                <a
                                    :href="`tel:${b.buyer_phone}`"
                                    class="inline-flex items-center gap-1 rounded-xl border bg-background px-2.5 py-1 text-[11px] font-bold text-foreground hover:bg-muted"
                                >
                                    <Phone class="h-3 w-3 text-primary" />
                                    <span>Telpon</span>
                                </a>
                                <a
                                    :href="whatsappUrl(b.buyer_phone, b.batch_number)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 rounded-xl bg-emerald-600/15 px-2.5 py-1 text-[11px] font-bold text-emerald-700 hover:bg-emerald-600/25 dark:text-emerald-300"
                                >
                                    <MessageCircle class="h-3 w-3" />
                                    <span>WA</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Batch-level Bulk Actions when >= 2 booths ready -->
                    <div v-if="b.claimed_count + b.on_delivery_count >= 2" class="space-y-2 border-t pt-3">
                        <button
                            v-if="b.claimed_count >= 2"
                            type="button"
                            :disabled="isBusy"
                            @click="pickupBatch(b.batch_id)"
                            class="w-full cursor-pointer rounded-2xl bg-primary px-4 py-3 text-xs font-black text-primary-foreground shadow-sm transition active:scale-[0.99] disabled:opacity-50 sm:text-sm lg:rounded-xl"
                        >
                            {{ processingBatchId === b.batch_id ? 'Memproses...' : `Ambil Semua yang Siap (${b.claimed_count} Booth) → OTW Hub` }}
                        </button>
                        <button
                            type="button"
                            :disabled="isBusy"
                            @click="arriveBatch(b.batch_id)"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-4 py-3 text-xs font-black text-white shadow-sm transition hover:bg-emerald-500 active:scale-[0.99] disabled:opacity-50 sm:text-sm lg:rounded-xl"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                            <span>Semua Tiba di {{ b.hub_name }} ({{ b.claimed_count + b.on_delivery_count }} Booth)</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- History (Per Transaction) -->
            <div v-else class="space-y-3">
                <div
                    v-if="filteredHistoryBatches.length === 0"
                    class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                >
                    <Clock class="mx-auto mb-2 h-7 w-7 opacity-35" />
                    {{ searchQuery ? 'Tidak ada riwayat yang cocok.' : 'Belum ada riwayat pengantaran.' }}
                </div>
                <div
                    v-for="b in filteredHistoryBatches"
                    :key="`hist-batch-${b.batch_id}`"
                    class="flex flex-col justify-between gap-2 rounded-3xl border border-slate-200/80 bg-card p-4 text-xs dark:border-border sm:flex-row sm:items-center lg:rounded-2xl"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-black">{{ b.batch_number }}</span>
                            <span
                                v-if="b.total_booths_count > 1"
                                class="rounded-full bg-indigo-500/15 px-2 py-0.5 text-[10px] font-bold text-indigo-700"
                            >
                                {{ b.total_booths_count }} Booth
                            </span>
                            <span class="font-bold text-foreground">{{ b.buyer_name }}</span>
                        </div>
                        <div class="mt-0.5 text-[11px] text-muted-foreground">
                            Ke {{ b.hub_name }} · Tiba {{ b.arrived_at || '-' }}
                            <span v-if="b.runner_fee_amount > 0">
                                · Fee <strong class="text-emerald-700">{{ formatRupiah(b.runner_fee_amount) }}</strong></span
                            >
                        </div>
                        <div class="mt-1 space-y-0.5 text-[11px] text-muted-foreground">
                            <div v-for="o in b.orders" :key="`hist-ord-${o.id}`" class="truncate">
                                <strong>{{ o.tenant_name }}</strong> (PIN <span class="font-mono">{{ o.pickup_pin }}</span
                                >):
                                {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}
                            </div>
                        </div>
                    </div>
                    <span
                        class="inline-flex w-fit shrink-0 items-center gap-1 rounded-full bg-emerald-500/15 px-3 py-1 text-[10px] font-bold text-emerald-700 dark:text-emerald-300"
                    >
                        <PackageCheck class="h-3 w-3" /> Selesai Antar
                    </span>
                </div>
            </div>
        </div>

        <!-- Android-style Bottom Navigation Bar (< lg) -->
        <nav
            aria-label="Navigasi Runner Android"
            class="safe-pb-nav fixed inset-x-0 bottom-0 z-40 border-t border-slate-200/80 bg-white/95 backdrop-blur-lg dark:border-border dark:bg-card/95 lg:hidden"
        >
            <div class="mx-auto grid max-w-md grid-cols-3 items-center px-3 pt-1.5">
                <button
                    type="button"
                    @click="activeTab = 'available'"
                    :class="[
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-2xl py-1.5 text-[10px] font-bold transition active:scale-95',
                        activeTab === 'available' ? portalTheme.bottomNavActiveTextClass : 'text-muted-foreground',
                    ]"
                >
                    <span
                        :class="[
                            'relative flex h-7 w-14 items-center justify-center rounded-full transition',
                            activeTab === 'available' ? portalTheme.bottomNavActivePillClass : '',
                        ]"
                    >
                        <Store class="h-4 w-4" />
                        <span
                            v-if="availableBatches.length > 0"
                            class="py-0.2 absolute -top-0.5 right-0.5 rounded-full bg-amber-500 px-1.5 text-[9px] font-black leading-tight text-slate-950"
                        >
                            {{ availableBatches.length }}
                        </span>
                    </span>
                    <span>Siap Ambil</span>
                </button>

                <button
                    type="button"
                    @click="activeTab = 'active'"
                    :class="[
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-2xl py-1.5 text-[10px] font-bold transition active:scale-95',
                        activeTab === 'active' ? portalTheme.bottomNavActiveTextClass : 'text-muted-foreground',
                    ]"
                >
                    <span
                        :class="[
                            'relative flex h-7 w-14 items-center justify-center rounded-full transition',
                            activeTab === 'active' ? portalTheme.bottomNavActivePillClass : '',
                        ]"
                    >
                        <Bike class="h-4 w-4" />
                        <span
                            v-if="myActiveBatches.length > 0"
                            class="py-0.2 absolute -top-0.5 right-0.5 rounded-full bg-emerald-600 px-1.5 text-[9px] font-black leading-tight text-white"
                        >
                            {{ myActiveBatches.length }}
                        </span>
                    </span>
                    <span>Tugas Saya</span>
                </button>

                <button
                    type="button"
                    @click="activeTab = 'history'"
                    :class="[
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-2xl py-1.5 text-[10px] font-bold transition active:scale-95',
                        activeTab === 'history' ? portalTheme.bottomNavActiveTextClass : 'text-muted-foreground',
                    ]"
                >
                    <span
                        :class="[
                            'relative flex h-7 w-14 items-center justify-center rounded-full transition',
                            activeTab === 'history' ? portalTheme.bottomNavActivePillClass : '',
                        ]"
                    >
                        <Clock class="h-4 w-4" />
                        <span
                            v-if="historyBatches.length > 0"
                            class="py-0.2 absolute -top-0.5 right-0.5 rounded-full bg-slate-700 px-1.5 text-[9px] font-black leading-tight text-white"
                        >
                            {{ historyBatches.length }}
                        </span>
                    </span>
                    <span>Riwayat</span>
                </button>
            </div>
        </nav>
    </AppLayout>
</template>
