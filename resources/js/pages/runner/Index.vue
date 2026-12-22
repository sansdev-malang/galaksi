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
    availableOrders: RunnerOrder[];
    myActiveOrders: RunnerOrder[];
    historyOrders: RunnerOrder[];
}

const props = withDefaults(defineProps<Props>(), {
    allRunners: () => [],
});

const page = usePage<{ vapidPublicKey?: string | null }>();
const activeTab = ref<'available' | 'active' | 'history'>(props.myActiveOrders.length > 0 ? 'active' : 'available');
const searchQuery = ref('');
const notifEnabled = ref(typeof Notification !== 'undefined' && Notification.permission === 'granted');
const pushSynced = ref(false);
const isRefreshing = ref(false);
const processingOrderId = ref<number | null>(null);
const wsStatus = useConnectionStatus();

async function enableNotif() {
    playAlertChime('runner_job');
    const result = await subscribeToWebPush(page.props.vapidPublicKey ?? null);
    notifEnabled.value = result.granted;
    pushSynced.value = result.subscribed;
}

function reloadPortalData() {
    isRefreshing.value = true;
    router.reload({
        only: ['availableOrders', 'myActiveOrders', 'historyOrders', 'runner', 'stats'],
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

useEcho(
    `runners.event.${props.event.id}`,
    '.food-order.updated',
    (payload: { status?: string; order_number?: string; tenant_name?: string; hub_name?: string }) => {
        if (payload?.status === 'ready_for_pickup') {
            playAlertChime('runner_job');
            showBrowserNotification(
                `Order Siap Ambil: ${payload.order_number}!`,
                `${payload.tenant_name || 'Tenant'} → ${payload.hub_name || 'Hub'}`,
            );
        }
        router.reload({ only: ['availableOrders', 'myActiveOrders', 'historyOrders', 'runner', 'stats'] });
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
        router.reload({ only: ['availableOrders', 'myActiveOrders', 'historyOrders', 'stats'] });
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

function filterOrderList(list: RunnerOrder[]): RunnerOrder[] {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return list;
    return list.filter(
        (o) =>
            o.order_number.toLowerCase().includes(q) ||
            o.pickup_pin.toLowerCase().includes(q) ||
            (o.tenant_name || '').toLowerCase().includes(q) ||
            (o.booth_number || '').toLowerCase().includes(q) ||
            (o.hub_name || '').toLowerCase().includes(q) ||
            (o.buyer_name || '').toLowerCase().includes(q),
    );
}

const filteredAvailableOrders = computed(() => filterOrderList(props.availableOrders));
const filteredHistoryOrders = computed(() => filterOrderList(props.historyOrders));

function whatsappUrl(rawPhone?: string | null, orderNumber?: string): string {
    const digits = (rawPhone || '').replace(/\D+/g, '');
    if (!digits) return '#';
    const intl = digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
    const text = encodeURIComponent(`Halo Kak, saya Runner GALAKSI mengantar pesanan ${orderNumber || ''}.`);
    return `https://wa.me/${intl}?text=${text}`;
}

function toggleOnline() {
    router.post('/runner/toggle-status', { runner_id: props.runner?.id }, { preserveScroll: true });
}

function claimOrder(id: number) {
    if (processingOrderId.value !== null) return;
    processingOrderId.value = id;
    router.post(
        `/runner/orders/${id}/claim`,
        { runner_id: props.runner?.id },
        {
            preserveScroll: true,
            onSuccess: () => {
                activeTab.value = 'active';
            },
            onFinish: () => {
                processingOrderId.value = null;
            },
        },
    );
}

function pickupOrder(id: number) {
    if (processingOrderId.value !== null) return;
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
    if (processingOrderId.value !== null) return;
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
                    <span v-if="availableOrders.length > 0" class="rounded-full bg-amber-500 px-2 py-0.5 text-[10px] text-slate-950">{{
                        availableOrders.length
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
                    <span v-if="myActiveOrders.length > 0" class="rounded-full bg-primary px-2 py-0.5 text-[10px] text-primary-foreground">{{
                        myActiveOrders.length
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
                    <span>Riwayat ({{ historyOrders.length }})</span>
                </button>
            </div>

            <!-- Search Filter Bar (when viewing Available or History with items) -->
            <div
                v-if="(activeTab === 'available' && availableOrders.length > 1) || (activeTab === 'history' && historyOrders.length > 2)"
                class="relative"
            >
                <Search class="pointer-events-none absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                <input
                    v-model="searchQuery"
                    type="text"
                    placeholder="Cari nomor order, booth, hub, nama pembeli, atau PIN..."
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

            <!-- Available Jobs -->
            <div v-if="activeTab === 'available'" class="space-y-3.5 lg:space-y-4">
                <div
                    v-if="filteredAvailableOrders.length === 0"
                    class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                >
                    <Truck class="mx-auto mb-2 h-7 w-7 opacity-35" />
                    {{ searchQuery ? 'Tidak ada order siap ambil yang cocok.' : 'Belum ada pesanan siap kirim dari tenant saat ini.' }}
                </div>
                <div
                    v-for="o in filteredAvailableOrders"
                    :key="o.id"
                    class="rounded-3xl border-2 border-amber-500/45 bg-card p-4 shadow-sm sm:p-5 lg:rounded-2xl"
                >
                    <div class="flex items-start justify-between gap-2 border-b pb-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-mono text-sm font-black text-primary">{{ o.order_number }}</span>
                                <span
                                    v-if="o.is_delayed"
                                    class="inline-flex items-center gap-1 rounded-full bg-rose-500/15 px-2 py-0.5 text-[10px] font-extrabold text-rose-600"
                                >
                                    <AlertTriangle class="h-3 w-3" /> Prioritas (&gt;5m)
                                </span>
                            </div>
                            <div class="mt-0.5 text-[11px] font-medium text-muted-foreground">
                                Siap diambil jam {{ o.ready_at || '-' }} · {{ o.buyer_name }}
                            </div>
                        </div>
                        <div
                            class="shrink-0 rounded-2xl bg-amber-50 px-3 py-1.5 text-center ring-1 ring-amber-200 dark:bg-amber-950/30 dark:ring-amber-900/40"
                        >
                            <div class="text-[9px] font-extrabold uppercase text-amber-700 dark:text-amber-300">PIN Ambil</div>
                            <div class="font-mono text-sm font-black text-amber-900 dark:text-amber-200">{{ o.pickup_pin }}</div>
                        </div>
                    </div>

                    <!-- Pickup to Dropoff Route Rail -->
                    <div class="my-3 rounded-2xl bg-muted/40 p-3 text-xs">
                        <div class="flex items-start gap-2.5">
                            <span class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-[#007B69] ring-4 ring-[#007B69]/15" />
                            <div class="min-w-0 flex-1">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Ambil di Booth Tenant</div>
                                <div class="font-extrabold text-foreground">{{ o.tenant_name }} ({{ o.booth_number }})</div>
                            </div>
                        </div>
                        <div class="my-1 ml-[4px] h-3.5 border-l-2 border-dashed border-muted-foreground/30" />
                        <div class="flex items-start gap-2.5">
                            <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-cyan-600 dark:text-cyan-400" />
                            <div class="min-w-0 flex-1">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Antar ke Hub Tujuan</div>
                                <div class="font-extrabold text-cyan-700 dark:text-cyan-400">
                                    {{ o.hub_name }}
                                    <span v-if="o.hub_zone_note" class="font-normal text-muted-foreground">· {{ o.hub_zone_note }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3.5 space-y-1.5 text-xs">
                        <div class="font-bold text-foreground">
                            {{ o.items.reduce((a, b) => a + b.qty, 0) }} Item:
                            <span class="font-semibold text-muted-foreground">{{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}</span>
                        </div>
                        <div
                            v-if="o.buyer_note"
                            class="rounded-xl bg-amber-500/10 px-3 py-1.5 text-xs font-medium text-amber-800 dark:text-amber-300"
                        >
                            Catatan Pembeli: {{ o.buyer_note }}
                        </div>
                    </div>

                    <button
                        type="button"
                        :disabled="processingOrderId !== null"
                        @click="claimOrder(o.id)"
                        class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-amber-500 px-4 py-3.5 text-xs font-black text-slate-950 shadow-sm transition hover:bg-amber-400 active:scale-[0.99] disabled:opacity-50 sm:text-sm lg:rounded-xl lg:py-3"
                    >
                        <Bike class="h-4 w-4" />
                        <span>{{ processingOrderId === o.id ? 'Mengambil Order...' : 'Ambil Pengantaran Ini' }}</span>
                    </button>
                </div>
            </div>

            <!-- My Active Deliveries -->
            <div v-else-if="activeTab === 'active'" class="space-y-3.5 lg:space-y-4">
                <div
                    v-if="myActiveOrders.length === 0"
                    class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                >
                    <Bike class="mx-auto mb-2 h-7 w-7 opacity-35" />
                    <div>Tidak ada tugas antar aktif saat ini.</div>
                    <button
                        v-if="availableOrders.length > 0"
                        type="button"
                        @click="activeTab = 'available'"
                        class="mt-3 inline-flex cursor-pointer items-center gap-1 rounded-full bg-amber-500 px-4 py-2 text-xs font-black text-slate-950 active:scale-95"
                    >
                        <span>Lihat {{ availableOrders.length }} Order Siap Ambil</span>
                        <ArrowRight class="h-3.5 w-3.5" />
                    </button>
                </div>

                <div
                    v-for="o in myActiveOrders"
                    :key="o.id"
                    class="rounded-3xl border-2 border-primary/45 bg-card p-4 shadow-sm sm:p-5 lg:rounded-2xl"
                >
                    <div class="flex items-start justify-between gap-2 border-b pb-3">
                        <div>
                            <div class="font-mono text-sm font-black">{{ o.order_number }}</div>
                            <div class="mt-0.5 flex items-center gap-1.5 text-xs font-bold text-primary">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-primary" />
                                <span>{{ o.status_label }}</span>
                                <span v-if="o.claimed_at" class="font-normal text-muted-foreground">· Ambil {{ o.claimed_at }}</span>
                            </div>
                        </div>
                        <div class="shrink-0 rounded-2xl bg-muted px-3 py-1.5 text-center">
                            <div class="text-[9px] font-bold uppercase text-muted-foreground">PIN</div>
                            <div class="font-mono text-sm font-black">{{ o.pickup_pin }}</div>
                        </div>
                    </div>

                    <!-- Delivery Step Indicator -->
                    <div class="mt-3 grid grid-cols-3 gap-1.5 text-center text-[10px] font-bold">
                        <div class="rounded-xl bg-emerald-500/15 px-2 py-1.5 text-emerald-700 dark:text-emerald-300">1. Diambil</div>
                        <div
                            :class="[
                                'rounded-xl px-2 py-1.5',
                                o.status === 'on_delivery' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground',
                            ]"
                        >
                            2. OTW ke Hub
                        </div>
                        <div class="rounded-xl bg-muted px-2 py-1.5 text-muted-foreground">3. Tiba Hub</div>
                    </div>

                    <!-- Route & Buyer Contact -->
                    <div class="my-3 space-y-2 rounded-2xl bg-muted/35 p-3 text-xs">
                        <div>
                            <span class="text-muted-foreground">Ambil di:</span>
                            <strong class="ml-1 text-foreground">{{ o.tenant_name }} ({{ o.booth_number }})</strong>
                        </div>
                        <div>
                            <span class="text-muted-foreground">Antar ke:</span>
                            <strong class="ml-1 text-cyan-700 dark:text-cyan-400">{{ o.hub_name }}</strong>
                            <span v-if="o.hub_zone_note" class="text-muted-foreground"> — {{ o.hub_zone_note }}</span>
                        </div>
                        <div class="border-t pt-2 font-semibold text-foreground">
                            {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}
                        </div>
                        <div v-if="o.buyer_note" class="rounded-xl bg-amber-500/10 px-2.5 py-1.5 font-medium text-amber-800 dark:text-amber-300">
                            Catatan: {{ o.buyer_note }}
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-2">
                            <div class="min-w-0">
                                <span class="text-muted-foreground">Pemesan:</span>
                                <strong class="ml-1">{{ o.buyer_name }}</strong>
                            </div>
                            <div v-if="o.buyer_phone" class="flex shrink-0 items-center gap-1.5">
                                <a
                                    :href="`tel:${o.buyer_phone}`"
                                    class="inline-flex items-center gap-1 rounded-xl border bg-background px-2.5 py-1 text-[11px] font-bold text-foreground hover:bg-muted"
                                >
                                    <Phone class="h-3 w-3 text-primary" />
                                    <span>Telpon</span>
                                </a>
                                <a
                                    :href="whatsappUrl(o.buyer_phone, o.order_number)"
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

                    <div class="space-y-2">
                        <button
                            v-if="o.status === 'claimed_by_runner'"
                            type="button"
                            :disabled="processingOrderId !== null"
                            @click="pickupOrder(o.id)"
                            class="w-full cursor-pointer rounded-2xl bg-primary px-4 py-3.5 text-xs font-black text-primary-foreground shadow-sm transition active:scale-[0.99] disabled:opacity-50 sm:text-sm lg:rounded-xl lg:py-3"
                        >
                            {{ processingOrderId === o.id ? 'Memproses...' : 'Sudah Diambil di Booth → OTW ke Hub' }}
                        </button>
                        <button
                            type="button"
                            :disabled="processingOrderId !== null"
                            @click="arriveAtHub(o.id)"
                            :class="[
                                'flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl px-4 py-3.5 text-xs font-black transition active:scale-[0.99] disabled:opacity-50 sm:text-sm lg:rounded-xl lg:py-3',
                                o.status === 'on_delivery'
                                    ? 'bg-emerald-600 text-white shadow-sm hover:bg-emerald-500'
                                    : 'border border-emerald-600/40 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-950/30 dark:text-emerald-300',
                            ]"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                            <span>Sampai di {{ o.hub_name }} (Selesai Antar)</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- History -->
            <div v-else class="space-y-3">
                <div
                    v-if="filteredHistoryOrders.length === 0"
                    class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                >
                    <Clock class="mx-auto mb-2 h-7 w-7 opacity-35" />
                    {{ searchQuery ? 'Tidak ada riwayat yang cocok.' : 'Belum ada riwayat pengantaran.' }}
                </div>
                <div
                    v-for="o in filteredHistoryOrders"
                    :key="o.id"
                    class="flex flex-col justify-between gap-2 rounded-3xl border border-slate-200/80 bg-card p-4 text-xs dark:border-border sm:flex-row sm:items-center lg:rounded-2xl"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-black">{{ o.order_number }}</span>
                            <span class="font-bold text-foreground">{{ o.tenant_name }}</span>
                        </div>
                        <div class="mt-0.5 text-[11px] text-muted-foreground">
                            Ke {{ o.hub_name }} · Tiba {{ o.arrived_at || '-' }} · PIN <strong class="font-mono">{{ o.pickup_pin }}</strong>
                        </div>
                        <div class="mt-0.5 truncate text-[11px] text-muted-foreground">
                            {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}
                        </div>
                    </div>
                    <span
                        class="inline-flex w-fit shrink-0 items-center gap-1 rounded-full bg-emerald-500/15 px-3 py-1 text-[10px] font-bold text-emerald-700 dark:text-emerald-300"
                    >
                        <PackageCheck class="h-3 w-3" /> {{ o.status_label }}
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
                            v-if="availableOrders.length > 0"
                            class="py-0.2 absolute -top-0.5 right-0.5 rounded-full bg-amber-500 px-1.5 text-[9px] font-black leading-tight text-slate-950"
                        >
                            {{ availableOrders.length }}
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
                            v-if="myActiveOrders.length > 0"
                            class="py-0.2 absolute -top-0.5 right-0.5 rounded-full bg-emerald-600 px-1.5 text-[9px] font-black leading-tight text-white"
                        >
                            {{ myActiveOrders.length }}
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
                            v-if="historyOrders.length > 0"
                            class="py-0.2 absolute -top-0.5 right-0.5 rounded-full bg-slate-700 px-1.5 text-[9px] font-black leading-tight text-white"
                        >
                            {{ historyOrders.length }}
                        </span>
                    </span>
                    <span>Riwayat</span>
                </button>
            </div>
        </nav>
    </AppLayout>
</template>
