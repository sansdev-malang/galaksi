<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { playAlertChime } from '@/lib/galaksiAudio';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, router } from '@inertiajs/vue3';
import { useConnectionStatus, useEchoPublic } from '@laravel/echo-vue';
import { CheckCircle2, Clock, MapPin, PackageCheck, Phone, Search, Store, Truck, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface HubOrder {
    id: number;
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
const wsStatus = useConnectionStatus();

const handoverTarget = ref<HubOrder | null>(null);
const pinInput = ref('');
const pinError = ref('');
const submittingHandover = ref(false);

useEchoPublic(`runners.event.${props.event.id}`, '.food-order.updated', (payload: { status?: string }) => {
    if (payload?.status === 'arrived_at_hub') {
        playAlertChime('arrived');
    }
    router.reload({ only: ['readyForPickup', 'incomingFromRunners', 'completedOrders'] });
});

let pollTimer: number | null = null;
onMounted(() => {
    pollTimer = window.setInterval(() => {
        router.reload({ only: ['readyForPickup', 'incomingFromRunners', 'completedOrders'] });
    }, 8000);
});
onBeforeUnmount(() => {
    if (pollTimer) window.clearInterval(pollTimer);
});

const selectedHub = computed(() => props.hubs.find((h) => h.id === props.selectedHubId) ?? props.hubs[0]);

function filterList(list: HubOrder[]): HubOrder[] {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return list;

    return list.filter(
        (o) =>
            o.order_number.toLowerCase().includes(q) ||
            o.pickup_pin.toLowerCase().includes(q) ||
            (o.buyer_name || '').toLowerCase().includes(q) ||
            (o.buyer_phone || '').toLowerCase().includes(q) ||
            (o.tenant_name || '').toLowerCase().includes(q),
    );
}

const filteredReady = computed(() => filterList(props.readyForPickup));
const filteredIncoming = computed(() => filterList(props.incomingFromRunners));
const filteredCompleted = computed(() => filterList(props.completedOrders));

function switchHub(e: Event) {
    const id = (e.target as HTMLSelectElement).value;
    router.get('/hub', { hub_id: id });
}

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
</script>

<template>
    <Head :title="`Portal Petugas Hub — ${event.name}`" />

    <AppLayout :breadcrumbs="[{ title: 'Portal Hub Bazar', href: '/hub' }]">
        <div class="w-full space-y-5 p-4 sm:p-6">
            <!-- Header Card -->
            <div class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-600">
                        <MapPin class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-base font-black text-foreground">{{ selectedHub?.name || 'Hub Bazar Utama' }}</h1>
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

                    <select
                        v-if="hubs.length > 1"
                        :value="selectedHubId"
                        @change="switchHub"
                        class="h-9 rounded-xl border bg-background px-3 text-xs font-bold"
                    >
                        <option v-for="h in hubs" :key="h.id" :value="h.id">{{ h.name }}</option>
                    </select>
                </div>
            </div>

            <!-- KPI Strip -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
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

            <!-- Search & Tab Bar -->
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="grid grid-cols-3 gap-1 rounded-2xl border bg-muted/40 p-1 sm:inline-grid sm:gap-1.5 sm:p-1.5">
                    <button
                        type="button"
                        @click="activeTab = 'ready'"
                        :class="[
                            'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl px-2 py-2 text-[11px] font-extrabold transition sm:flex-row sm:gap-1.5 sm:px-4 sm:text-xs',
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
                            'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl px-2 py-2 text-[11px] font-extrabold transition sm:flex-row sm:gap-1.5 sm:px-4 sm:text-xs',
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
                            'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl px-2 py-2 text-[11px] font-extrabold transition sm:flex-row sm:gap-1.5 sm:px-4 sm:text-xs',
                            activeTab === 'completed' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                        ]"
                    >
                        <span>Selesai</span>
                    </button>
                </div>

                <div class="relative w-full sm:w-72">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari PIN, No. Order, atau Pembeli..."
                        class="w-full rounded-xl border bg-card py-2.5 pl-9 pr-3 text-xs font-semibold outline-none focus:border-primary"
                    />
                </div>
            </div>

            <!-- TAB 1: READY FOR PICKUP (ARRIVED_AT_HUB) -->
            <div v-if="activeTab === 'ready'" class="space-y-4">
                <div v-if="filteredReady.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Belum ada pesanan yang menunggu diambil di meja Hub saat ini.
                </div>
                <div v-for="o in filteredReady" :key="o.id" class="shadow-xs rounded-2xl border-2 border-emerald-500/40 bg-card p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b pb-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-sm font-black text-primary">{{ o.order_number }}</span>
                                <span class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">
                                    Tiba jam {{ o.arrived_at || '-' }}
                                </span>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-3 text-xs font-bold">
                                <span>Pemesan: {{ o.buyer_name }}</span>
                                <a
                                    v-if="o.buyer_phone"
                                    :href="`tel:${o.buyer_phone}`"
                                    class="inline-flex items-center gap-1 text-primary hover:underline"
                                >
                                    <Phone class="h-3 w-3" /> {{ o.buyer_phone }}
                                </a>
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <div class="rounded-xl bg-amber-500/15 px-3.5 py-1.5 text-center">
                                <div class="text-[9px] font-bold uppercase text-amber-800">PIN Ambil</div>
                                <div class="font-mono text-base font-black text-amber-900">{{ o.pickup_pin }}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-[11px] text-muted-foreground">{{ o.tenant_name }} ({{ o.booth_number }})</div>
                                <div class="text-xs font-black">{{ formatRupiah(o.subtotal_amount) }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="my-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="font-bold">Item: {{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}</div>
                        <div class="text-[11px] text-muted-foreground">
                            Runner: <strong>{{ o.runner_name || '-' }}</strong>
                            <span v-if="o.auto_complete_at"> • Auto-selesai {{ o.auto_complete_at }}</span>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="openHandoverModal(o)"
                        class="shadow-xs flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-xs font-black text-white transition hover:bg-emerald-500 sm:text-sm"
                    >
                        <CheckCircle2 class="h-4 w-4" />
                        <span>Verifikasi PIN &amp; Serahkan ke Pembeli</span>
                    </button>
                </div>
            </div>

            <!-- TAB 2: INCOMING FROM RUNNERS -->
            <div v-else-if="activeTab === 'incoming'" class="space-y-3">
                <div v-if="filteredIncoming.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Tidak ada pesanan dalam perjalanan dari tenant ke Hub saat ini.
                </div>
                <div
                    v-for="o in filteredIncoming"
                    :key="o.id"
                    class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4 text-xs"
                >
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="font-mono font-black text-primary">{{ o.order_number }}</span>
                            <span class="rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[10px] font-bold text-amber-700">{{ o.status_label }}</span>
                            <span class="font-mono text-[11px] font-bold text-muted-foreground">PIN: {{ o.pickup_pin }}</span>
                        </div>
                        <div class="font-semibold">{{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}</div>
                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                            <span class="inline-flex items-center gap-1"><Store class="h-3 w-3" /> {{ o.tenant_name }} ({{ o.booth_number }})</span>
                            <span
                                >• Pembeli: <strong>{{ o.buyer_name }}</strong></span
                            >
                            <span v-if="o.runner_name" class="inline-flex items-center gap-1 text-emerald-700"
                                ><Truck class="h-3 w-3" /> {{ o.runner_name }}</span
                            >
                        </div>
                    </div>
                    <div class="inline-flex items-center gap-1 rounded-xl bg-muted px-3 py-1.5 text-[11px] font-bold text-muted-foreground">
                        <Clock class="h-3.5 w-3.5" /> Menuju Hub
                    </div>
                </div>
            </div>

            <!-- TAB 3: COMPLETED HISTORY -->
            <div v-else class="space-y-3">
                <div v-if="filteredCompleted.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Belum ada riwayat serah terima pesanan di Hub.
                </div>
                <div
                    v-for="o in filteredCompleted"
                    :key="o.id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4 text-xs"
                >
                    <div>
                        <div class="font-mono font-black">{{ o.order_number }} · {{ o.buyer_name }}</div>
                        <div class="text-muted-foreground">
                            {{ o.tenant_name }} ({{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}) · Selesai {{ o.completed_at || '-' }}
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-1 text-[10px] font-bold text-emerald-700">
                        <PackageCheck class="h-3.5 w-3.5" /> Selesai Diambil
                    </span>
                </div>
            </div>
        </div>

        <!-- PIN Handover Verification Modal -->
        <div
            v-if="handoverTarget"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4"
            @click.self="handoverTarget = null"
        >
            <div class="w-full max-w-sm rounded-2xl border bg-card p-5 shadow-xl">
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
                            maxlength="10"
                            autofocus
                            :placeholder="`Contoh: ${handoverTarget.pickup_pin} (kosongkan jika sudah dicocokkan manual)`"
                            class="w-full rounded-xl border bg-background px-3 py-2.5 font-mono text-sm font-black tracking-widest outline-none focus:border-primary"
                        />
                        <p v-if="pinError" class="mt-1 text-xs font-bold text-rose-600">{{ pinError }}</p>
                    </div>
                    <button
                        type="submit"
                        :disabled="submittingHandover"
                        class="w-full cursor-pointer rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-black text-white hover:bg-emerald-500 disabled:opacity-50"
                    >
                        {{ submittingHandover ? 'Memproses...' : 'Konfirmasi Sudah Diterima Pembeli' }}
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
