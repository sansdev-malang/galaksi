<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { playAlertChime, showBrowserNotification, subscribeToWebPush } from '@/lib/galaksiAudio';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useConnectionStatus, useEchoPublic } from '@laravel/echo-vue';
import { ArrowRight, Bell, Bike, CheckCircle2, MapPin, PackageCheck, Phone, Power, Store } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';

interface RunnerOrder {
    id: number;
    order_number: string;
    pickup_pin: string;
    status: string;
    status_label: string;
    tenant_name: string | null;
    booth_number: string | null;
    hub_name: string | null;
    hub_zone_note: string | null;
    buyer_name: string | null;
    buyer_phone: string | null;
    buyer_note: string | null;
    ready_at: string | null;
    arrived_at: string | null;
    items: Array<{ id: number; name: string; qty: number }>;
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

const props = defineProps<Props>();

const page = usePage<{ vapidPublicKey?: string | null }>();
const activeTab = ref<'available' | 'active' | 'history'>(props.myActiveOrders.length > 0 ? 'active' : 'available');
const notifEnabled = ref(typeof Notification !== 'undefined' && Notification.permission === 'granted');
const pushSynced = ref(false);
const wsStatus = useConnectionStatus();

async function enableNotif() {
    playAlertChime('runner_job');
    const result = await subscribeToWebPush(page.props.vapidPublicKey ?? null);
    notifEnabled.value = result.granted;
    pushSynced.value = result.subscribed;
}

useEchoPublic(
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
        router.reload({ only: ['availableOrders', 'myActiveOrders', 'historyOrders', 'runner'] });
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
        router.reload({ only: ['availableOrders', 'myActiveOrders', 'historyOrders'] });
    }, 8000);
});
onBeforeUnmount(() => {
    if (pollTimer) window.clearInterval(pollTimer);
});

function toggleOnline() {
    router.post('/runner/toggle-status', {}, { preserveScroll: true });
}

function claimOrder(id: number) {
    router.post(
        `/runner/orders/${id}/claim`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                activeTab.value = 'active';
            },
        },
    );
}

function pickupOrder(id: number) {
    router.post(`/runner/orders/${id}/pickup`, {}, { preserveScroll: true });
}

function arriveAtHub(id: number) {
    router.post(`/runner/orders/${id}/arrive`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Portal Runner - ${event.name}`" />

    <AppLayout :breadcrumbs="[{ title: 'Portal Runner / Kurir', href: '/runner' }]">
        <div class="w-full space-y-5 p-4 sm:p-6">
            <!-- Driver Header -->
            <div class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-amber-500/15 text-amber-500">
                        <Bike class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="text-sm font-black text-foreground">{{ runner?.name || 'Runner' }} ({{ runner?.code || '-' }})</div>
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
                    <button
                        type="button"
                        @click="enableNotif"
                        class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 text-xs font-bold"
                    >
                        <Bell class="h-3.5 w-3.5 text-amber-500" />
                        <span>{{ pushSynced ? 'Push PWA Aktif (Tes)' : notifEnabled ? 'Tes Bunyi' : 'Aktifkan Notif & Push' }}</span>
                    </button>

                    <button
                        v-if="runner"
                        type="button"
                        @click="toggleOnline"
                        :class="[
                            'inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 text-xs font-black text-white',
                            runner.availability_status === 'offline' ? 'bg-slate-600' : 'bg-emerald-600',
                        ]"
                    >
                        <Power class="h-3.5 w-3.5" />
                        <span class="uppercase">{{ runner.availability_status }}</span>
                    </button>
                </div>
            </div>

            <!-- Runner Stats Strip -->
            <div v-if="stats" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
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

            <!-- Tabs -->
            <div class="grid grid-cols-3 gap-1 rounded-2xl border bg-muted/40 p-1 sm:gap-1.5 sm:p-1.5">
                <button
                    type="button"
                    @click="activeTab = 'available'"
                    :class="[
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl px-2 py-2 text-[11px] font-extrabold sm:flex-row sm:gap-1.5 sm:px-3 sm:py-2.5 sm:text-xs',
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
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl px-2 py-2 text-[11px] font-extrabold sm:flex-row sm:gap-1.5 sm:px-3 sm:py-2.5 sm:text-xs',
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
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl px-2 py-2 text-[11px] font-extrabold sm:flex-row sm:gap-1.5 sm:px-3 sm:py-2.5 sm:text-xs',
                        activeTab === 'history' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                    ]"
                >
                    <span>Riwayat</span>
                </button>
            </div>

            <!-- Available Jobs -->
            <div v-if="activeTab === 'available'" class="space-y-4">
                <div v-if="availableOrders.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Belum ada pesanan siap kirim dari tenant saat ini.
                </div>
                <div v-for="o in availableOrders" :key="o.id" class="rounded-2xl border-2 border-amber-500/40 bg-card p-5 shadow-sm">
                    <div class="flex items-start justify-between border-b pb-3">
                        <div>
                            <span class="font-mono text-sm font-black text-primary">{{ o.order_number }}</span>
                            <span class="ml-2 text-xs text-muted-foreground">Siap jam {{ o.ready_at }}</span>
                        </div>
                        <div class="rounded-xl bg-amber-500/15 px-3 py-1 text-xs font-black text-amber-600 dark:text-amber-300">
                            PIN: {{ o.pickup_pin }}
                        </div>
                    </div>

                    <div class="my-3 flex flex-col gap-2 rounded-xl bg-muted/40 p-3 text-xs sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-center gap-2 font-bold">
                            <Store class="h-4 w-4 text-primary" />
                            <span>{{ o.tenant_name }} ({{ o.booth_number }})</span>
                        </div>
                        <ArrowRight class="hidden h-4 w-4 text-muted-foreground sm:block" />
                        <div class="flex items-center gap-2 font-bold text-cyan-600 dark:text-cyan-400">
                            <MapPin class="h-4 w-4" />
                            <span>{{ o.hub_name }}</span>
                        </div>
                    </div>

                    <div class="mb-4 text-xs text-muted-foreground">
                        Item ({{ o.items.reduce((a, b) => a + b.qty, 0) }}): {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}
                    </div>

                    <button
                        type="button"
                        @click="claimOrder(o.id)"
                        class="w-full cursor-pointer rounded-xl bg-amber-500 px-4 py-3 text-sm font-black text-slate-950 shadow-sm hover:bg-amber-400"
                    >
                        Ambil Pengantaran Ini
                    </button>
                </div>
            </div>

            <!-- My Active Deliveries -->
            <div v-else-if="activeTab === 'active'" class="space-y-4">
                <div v-if="myActiveOrders.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Tidak ada tugas antar aktif. Cek tab "Siap Ambil".
                </div>
                <div v-for="o in myActiveOrders" :key="o.id" class="rounded-2xl border-2 border-primary/50 bg-card p-5 shadow-sm">
                    <div class="flex items-start justify-between border-b pb-3">
                        <div>
                            <div class="font-mono text-sm font-black">{{ o.order_number }}</div>
                            <div class="text-xs font-bold text-primary">{{ o.status_label }}</div>
                        </div>
                        <div class="rounded-xl bg-muted px-3 py-1 text-center">
                            <div class="text-[9px] font-bold uppercase text-muted-foreground">PIN</div>
                            <div class="font-mono text-sm font-black">{{ o.pickup_pin }}</div>
                        </div>
                    </div>

                    <div class="my-3 space-y-1.5 text-xs">
                        <div><strong>Ambil di:</strong> {{ o.tenant_name }} ({{ o.booth_number }})</div>
                        <div>
                            <strong>Antar ke:</strong> <span class="font-bold text-cyan-600 dark:text-cyan-400">{{ o.hub_name }}</span>
                            {{ o.hub_zone_note ? `— ${o.hub_zone_note}` : '' }}
                        </div>
                        <div>
                            <strong>Pemesan:</strong> {{ o.buyer_name }} (<a
                                v-if="o.buyer_phone"
                                :href="`tel:${o.buyer_phone}`"
                                class="inline-flex items-center gap-1 font-bold text-primary hover:underline"
                                ><Phone class="h-3 w-3" />{{ o.buyer_phone }}</a
                            >)
                        </div>
                        <div class="rounded-lg bg-muted/40 p-2 font-semibold">
                            {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}
                        </div>
                    </div>

                    <div class="space-y-2">
                        <button
                            v-if="o.status === 'claimed_by_runner'"
                            type="button"
                            @click="pickupOrder(o.id)"
                            class="w-full cursor-pointer rounded-xl bg-primary px-4 py-3 text-sm font-black text-primary-foreground"
                        >
                            Sudah Diambil di Booth → OTW ke Hub
                        </button>
                        <button
                            type="button"
                            @click="arriveAtHub(o.id)"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-black text-white hover:bg-emerald-500"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                            <span>Sampai di {{ o.hub_name }} (Selesai Antar)</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- History -->
            <div v-else class="space-y-3">
                <div v-if="historyOrders.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Belum ada riwayat pengantaran.
                </div>
                <div v-for="o in historyOrders" :key="o.id" class="flex items-center justify-between rounded-2xl border bg-card p-4 text-xs">
                    <div>
                        <div class="font-mono font-black">{{ o.order_number }} • {{ o.tenant_name }}</div>
                        <div class="text-muted-foreground">Ke {{ o.hub_name }} • Tiba {{ o.arrived_at }}</div>
                    </div>
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-1 text-[10px] font-bold text-emerald-600 dark:text-emerald-300"
                    >
                        <PackageCheck class="h-3 w-3" /> {{ o.status_label }}
                    </span>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
