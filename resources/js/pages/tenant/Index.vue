<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { playAlertChime, showBrowserNotification, subscribeToWebPush } from '@/lib/galaksiAudio';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { useConnectionStatus, useEchoPublic } from '@laravel/echo-vue';
import { Bell, CheckCircle2, Flame, MapPin, PackageCheck, Pencil, Plus, Power, Store, Truck, X, XCircle } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface OrderItem {
    id: number;
    name: string;
    qty: number;
    notes: string | null;
}

interface TenantOrder {
    id: number;
    order_number: string;
    pickup_pin: string;
    status: string;
    status_label: string;
    subtotal_amount: number;
    tenant_net_amount: number;
    buyer_name: string | null;
    buyer_phone: string | null;
    buyer_note: string | null;
    hub_name: string | null;
    runner_name: string | null;
    paid_at: string | null;
    confirmed_at: string | null;
    ready_at: string | null;
    items: OrderItem[];
}

interface MenuItemRow {
    id: number;
    name: string;
    description: string | null;
    price: number;
    stock_qty: number | null;
    is_available: boolean;
}

interface Props {
    tenant: {
        id: number;
        event_id: number;
        name: string;
        booth_number: string | null;
        is_open: boolean;
        is_active: boolean;
    };
    stats?: {
        incoming_count: number;
        preparing_count: number;
        paid_orders_count: number;
        gross_revenue: number;
        commission_total: number;
        net_revenue: number;
    };
    orders: TenantOrder[];
    menuItems: MenuItemRow[];
    allTenants: Array<{ id: number; name: string; booth_number: string | null }>;
}

const props = defineProps<Props>();

const page = usePage<{ vapidPublicKey?: string | null }>();
const activeTab = ref<'incoming' | 'preparing' | 'dispatch' | 'menu'>('incoming');
const notifEnabled = ref(typeof Notification !== 'undefined' && Notification.permission === 'granted');
const pushSynced = ref(false);
const rejectingOrder = ref<TenantOrder | null>(null);
const rejectReason = ref('Stok menu habis');
const wsStatus = useConnectionStatus();

async function enableNotif() {
    playAlertChime('new_order');
    const result = await subscribeToWebPush(page.props.vapidPublicKey ?? null);
    notifEnabled.value = result.granted;
    pushSynced.value = result.subscribed;
}

onMounted(() => {
    if (notifEnabled.value) {
        subscribeToWebPush(page.props.vapidPublicKey ?? null).then((res) => {
            pushSynced.value = res.subscribed;
        });
    }
});

useEchoPublic(`tenant.${props.tenant.id}`, '.food-order.updated', (payload: { status?: string; order_number?: string; hub_name?: string }) => {
    if (payload?.status === 'waiting_tenant') {
        playAlertChime('new_order');
        showBrowserNotification(
            `Pesanan Baru ${payload.order_number}!`,
            `Kirim ke ${payload.hub_name || 'Hub'} — segera konfirmasi di layar Tenant.`,
        );
    }
    router.reload({ only: ['orders'] });
});

let pollTimer: number | null = null;
onMounted(() => {
    pollTimer = window.setInterval(() => {
        router.reload({ only: ['orders'] });
    }, 10000);
});
onBeforeUnmount(() => {
    if (pollTimer) window.clearInterval(pollTimer);
});

const incomingOrders = computed(() => props.orders.filter((o) => o.status === 'waiting_tenant'));
const preparingOrders = computed(() => props.orders.filter((o) => o.status === 'preparing'));
const dispatchOrders = computed(() =>
    props.orders.filter((o) => ['ready_for_pickup', 'claimed_by_runner', 'on_delivery', 'arrived_at_hub', 'completed'].includes(o.status)),
);

function switchTenant(event: Event) {
    const id = (event.target as HTMLSelectElement).value;
    router.get('/tenant', { tenant_id: id });
}

function toggleBoothOpen() {
    router.post('/tenant/toggle-open', { tenant_id: props.tenant.id }, { preserveScroll: true });
}

function confirmOrder(orderId: number) {
    router.post(`/tenant/orders/${orderId}/confirm`, {}, { preserveScroll: true });
}

function submitReject() {
    if (!rejectingOrder.value) return;
    router.post(
        `/tenant/orders/${rejectingOrder.value.id}/reject`,
        { reason: rejectReason.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                rejectingOrder.value = null;
            },
        },
    );
}

function markReady(orderId: number) {
    router.post(`/tenant/orders/${orderId}/ready`, {}, { preserveScroll: true });
}

function toggleMenu(menuId: number) {
    router.post(`/tenant/menu-items/${menuId}/toggle`, {}, { preserveScroll: true });
}

const newMenuForm = useForm({
    tenant_id: props.tenant.id,
    name: '',
    description: '',
    price: 20000,
    stock_qty: '' as string | number,
});

function createMenuItem() {
    newMenuForm.tenant_id = props.tenant.id;
    newMenuForm.post('/tenant/menu-items', {
        preserveScroll: true,
        onSuccess: () => {
            newMenuForm.reset('name', 'description', 'stock_qty');
            newMenuForm.price = 20000;
        },
    });
}

const editingMenu = ref<MenuItemRow | null>(null);
const editMenuForm = useForm({
    name: '',
    description: '',
    price: 0,
    stock_qty: '' as string | number,
    is_available: true,
});

function openEditMenu(m: MenuItemRow) {
    editingMenu.value = m;
    editMenuForm.name = m.name;
    editMenuForm.description = m.description || '';
    editMenuForm.price = m.price;
    editMenuForm.stock_qty = m.stock_qty ?? '';
    editMenuForm.is_available = m.is_available;
}

function submitEditMenu() {
    if (!editingMenu.value) return;
    editMenuForm.post(`/tenant/menu-items/${editingMenu.value.id}/update`, {
        preserveScroll: true,
        onSuccess: () => {
            editingMenu.value = null;
        },
    });
}
</script>

<template>
    <Head :title="`Kasir Tenant - ${tenant.name}`" />

    <AppLayout :breadcrumbs="[{ title: 'Portal Tenant F&B', href: '/tenant' }]">
        <div class="w-full space-y-5 p-4 sm:p-6">
            <!-- Header Card -->
            <div class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Store class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-base font-black text-foreground">{{ tenant.name }}</h1>
                        <div class="text-xs text-muted-foreground">{{ tenant.booth_number || 'Booth F&B' }}</div>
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

                    <select
                        v-if="allTenants.length > 0"
                        :value="tenant.id"
                        @change="switchTenant"
                        class="h-9 rounded-xl border bg-background px-3 text-xs font-bold"
                    >
                        <option v-for="t in allTenants" :key="t.id" :value="t.id">{{ t.name }} ({{ t.booth_number }})</option>
                    </select>

                    <button
                        type="button"
                        @click="enableNotif"
                        class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 text-xs font-bold hover:bg-muted"
                    >
                        <Bell class="h-3.5 w-3.5 text-amber-500" />
                        <span>{{ pushSynced ? 'Push PWA Aktif (Tes)' : notifEnabled ? 'Tes Suara' : 'Aktifkan Alarm & Push' }}</span>
                    </button>

                    <button
                        type="button"
                        @click="toggleBoothOpen"
                        :class="[
                            'shadow-xs inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl px-3.5 text-xs font-black text-white',
                            tenant.is_open ? 'bg-emerald-600 hover:bg-emerald-500' : 'bg-rose-600 hover:bg-rose-500',
                        ]"
                    >
                        <Power class="h-3.5 w-3.5" />
                        <span>{{ tenant.is_open ? 'Booth BUKA' : 'Booth TUTUP' }}</span>
                    </button>
                </div>
            </div>

            <!-- Pending Approval Banner -->
            <div
                v-if="!tenant.is_active"
                class="rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-xs font-semibold text-amber-900 dark:text-amber-200"
            >
                Pendaftaran booth <strong>{{ tenant.name }}</strong> sedang menunggu verifikasi &amp; penempatan nomor booth oleh panitia di Admin
                Panel.
            </div>

            <!-- KPI Summary Cards -->
            <div v-if="stats" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="text-[11px] font-semibold text-muted-foreground">Order Terbayar</div>
                    <div class="mt-1 text-xl font-black tabular-nums">{{ stats.paid_orders_count }}</div>
                </div>
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="text-[11px] font-semibold text-muted-foreground">Omzet Kotor Booth</div>
                    <div class="mt-1 text-xl font-black tabular-nums">{{ formatRupiah(stats.gross_revenue) }}</div>
                </div>
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="text-[11px] font-semibold text-muted-foreground">Komisi Panitia</div>
                    <div class="mt-1 text-xl font-black tabular-nums text-amber-600">{{ formatRupiah(stats.commission_total) }}</div>
                </div>
                <div class="shadow-xs rounded-2xl border bg-card p-4">
                    <div class="text-[11px] font-semibold text-muted-foreground">Hak Bersih Tenant</div>
                    <div class="mt-1 text-xl font-black tabular-nums text-emerald-600">{{ formatRupiah(stats.net_revenue) }}</div>
                </div>
            </div>

            <!-- Tabs -->
            <div class="grid grid-cols-2 gap-2 rounded-2xl border bg-muted/40 p-1.5 sm:grid-cols-4">
                <button
                    type="button"
                    @click="activeTab = 'incoming'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-extrabold transition',
                        activeTab === 'incoming' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                    ]"
                >
                    <span>Masuk</span>
                    <span v-if="incomingOrders.length > 0" class="rounded-full bg-rose-500 px-2 py-0.5 text-[10px] text-white">{{
                        incomingOrders.length
                    }}</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'preparing'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-extrabold transition',
                        activeTab === 'preparing' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                    ]"
                >
                    <span>Dibuat</span>
                    <span v-if="preparingOrders.length > 0" class="rounded-full bg-amber-500 px-2 py-0.5 text-[10px] text-slate-950">{{
                        preparingOrders.length
                    }}</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'dispatch'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-extrabold transition',
                        activeTab === 'dispatch' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                    ]"
                >
                    <span>Siap / Diantar</span>
                    <span class="rounded-full bg-muted px-2 py-0.5 text-[10px]">{{ dispatchOrders.length }}</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'menu'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-extrabold transition',
                        activeTab === 'menu' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                    ]"
                >
                    <span>Kelola Menu</span>
                </button>
            </div>

            <!-- Incoming Orders -->
            <div v-if="activeTab === 'incoming'" class="space-y-4">
                <div v-if="incomingOrders.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Belum ada pesanan baru masuk.
                </div>
                <div v-for="o in incomingOrders" :key="o.id" class="rounded-2xl border-2 border-rose-500/40 bg-card p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2 border-b pb-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-sm font-black text-primary">{{ o.order_number }}</span>
                                <span class="rounded-full bg-rose-500/15 px-2.5 py-0.5 text-[10px] font-bold text-rose-500"
                                    >Order Baru • {{ o.paid_at }}</span
                                >
                            </div>
                            <div class="mt-1 text-xs font-bold">
                                {{ o.buyer_name }} • <span class="text-cyan-600 dark:text-cyan-400">{{ o.hub_name }}</span>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-sm font-black text-foreground">{{ formatRupiah(o.subtotal_amount) }}</div>
                            <div class="font-mono text-xs font-bold text-amber-600 dark:text-amber-300">PIN: {{ o.pickup_pin }}</div>
                        </div>
                    </div>

                    <div class="my-3 space-y-1.5 text-sm">
                        <div v-for="item in o.items" :key="item.id" class="flex justify-between font-bold">
                            <span>{{ item.qty }}x {{ item.name }}</span>
                        </div>
                        <div v-if="o.buyer_note" class="rounded-lg bg-amber-500/10 px-3 py-1.5 text-xs text-amber-700 dark:text-amber-300">
                            Catatan: {{ o.buyer_note }}
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <button
                            type="button"
                            @click="rejectingOrder = o"
                            class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-destructive/40 px-4 py-3 text-xs font-bold text-destructive hover:bg-destructive/10"
                        >
                            <XCircle class="h-4 w-4" />
                            <span>Tolak (Habis)</span>
                        </button>
                        <button
                            type="button"
                            @click="confirmOrder(o.id)"
                            class="flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-xs font-black text-white shadow-sm hover:bg-emerald-500 sm:col-span-2"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                            <span>Konfirmasi &amp; Buat Pesanan</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Preparing Orders -->
            <div v-else-if="activeTab === 'preparing'" class="space-y-4">
                <div v-if="preparingOrders.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Tidak ada pesanan yang sedang dimasak.
                </div>
                <div v-for="o in preparingOrders" :key="o.id" class="rounded-2xl border-2 border-amber-500/40 bg-card p-5 shadow-sm">
                    <div class="flex items-start justify-between border-b pb-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <Flame class="h-4 w-4 text-amber-500" />
                                <span class="font-mono text-sm font-black">{{ o.order_number }}</span>
                                <span class="text-xs text-muted-foreground">• Konfirmasi {{ o.confirmed_at }}</span>
                            </div>
                            <div class="mt-1 flex items-center gap-1 text-xs font-bold text-cyan-600 dark:text-cyan-400">
                                <MapPin class="h-3.5 w-3.5" /> {{ o.hub_name }} ({{ o.buyer_name }})
                            </div>
                        </div>
                        <div class="rounded-xl bg-muted px-3 py-1 text-center">
                            <div class="text-[9px] font-bold uppercase text-muted-foreground">PIN</div>
                            <div class="font-mono text-sm font-black">{{ o.pickup_pin }}</div>
                        </div>
                    </div>

                    <div class="my-3 space-y-1 text-sm font-bold">
                        <div v-for="item in o.items" :key="item.id">{{ item.qty }}x {{ item.name }}</div>
                        <div v-if="o.buyer_note" class="text-xs font-normal text-amber-600 dark:text-amber-300">Catatan: {{ o.buyer_note }}</div>
                    </div>

                    <button
                        type="button"
                        @click="markReady(o.id)"
                        class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3.5 text-sm font-black text-primary-foreground shadow-sm hover:opacity-95"
                    >
                        <Truck class="h-4 w-4" />
                        <span>Pesanan Selesai Dibuat — Siap Dikirim (Panggil Runner)</span>
                    </button>
                </div>
            </div>

            <!-- Ready / Dispatch Tab -->
            <div v-else-if="activeTab === 'dispatch'" class="space-y-3">
                <div v-if="dispatchOrders.length === 0" class="rounded-2xl border border-dashed p-10 text-center text-xs text-muted-foreground">
                    Belum ada pesanan siap kirim / selesai.
                </div>
                <div v-for="o in dispatchOrders" :key="o.id" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-black">{{ o.order_number }}</span>
                            <span class="rounded-full bg-primary/10 px-2.5 py-0.5 text-[10px] font-bold text-primary">{{ o.status_label }}</span>
                        </div>
                        <div class="mt-1 text-xs font-semibold">{{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}</div>
                        <div class="text-[11px] text-muted-foreground">
                            Tujuan: {{ o.hub_name }} • PIN: <strong class="font-mono">{{ o.pickup_pin }}</strong>
                            <span v-if="o.runner_name">
                                • Runner: <strong>{{ o.runner_name }}</strong></span
                            >
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 text-xs font-bold">
                        <PackageCheck class="h-4 w-4 text-emerald-500" />
                        <span>{{ formatRupiah(o.tenant_net_amount) }}</span>
                    </div>
                </div>
            </div>

            <!-- Menu Management Tab -->
            <div v-else class="space-y-4">
                <form v-if="tenant.is_active" @submit.prevent="createMenuItem" class="shadow-xs space-y-3 rounded-2xl border bg-card p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="flex items-center gap-1.5 text-xs font-black uppercase tracking-wider text-muted-foreground">
                            <Plus class="h-4 w-4 text-primary" /> Tambah Menu Baru
                        </h2>
                        <button
                            type="submit"
                            :disabled="newMenuForm.processing"
                            class="cursor-pointer rounded-xl bg-primary px-4 py-1.5 text-xs font-black text-primary-foreground"
                        >
                            {{ newMenuForm.processing ? 'Menyimpan...' : '+ Tambah Menu' }}
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-4">
                        <input
                            v-model="newMenuForm.name"
                            type="text"
                            required
                            placeholder="Nama Menu"
                            class="rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                        />
                        <input
                            v-model="newMenuForm.description"
                            type="text"
                            placeholder="Deskripsi singkat (opsional)"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <input
                            v-model.number="newMenuForm.price"
                            type="number"
                            min="1000"
                            step="500"
                            required
                            placeholder="Harga (Rp)"
                            class="rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                        />
                        <input
                            v-model="newMenuForm.stock_qty"
                            type="number"
                            min="0"
                            placeholder="Stok awal (kosong = bebas)"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                    </div>
                </form>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div v-for="m in menuItems" :key="m.id" class="shadow-xs flex items-center justify-between gap-2 rounded-2xl border bg-card p-4">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-bold">{{ m.name }}</div>
                            <div class="text-xs font-semibold text-muted-foreground">
                                {{ formatRupiah(m.price) }} <span v-if="m.stock_qty !== null">• Stok {{ m.stock_qty }}</span>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-1.5">
                            <button
                                v-if="tenant.is_active"
                                type="button"
                                @click="openEditMenu(m)"
                                class="cursor-pointer rounded-xl border px-2.5 py-1.5 text-xs font-bold hover:bg-muted"
                                title="Edit Menu"
                            >
                                <Pencil class="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                @click="toggleMenu(m.id)"
                                :class="[
                                    'cursor-pointer rounded-xl px-3 py-1.5 text-xs font-black',
                                    m.is_available ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300' : 'bg-rose-500/15 text-rose-500',
                                ]"
                            >
                                {{ m.is_available ? 'Tersedia' : 'Habis' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit Menu Modal -->
        <div v-if="editingMenu" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @click.self="editingMenu = null">
            <div class="w-full max-w-sm rounded-2xl border bg-card p-5 shadow-xl">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-black">Edit Menu Booth</h3>
                    <button type="button" @click="editingMenu = null"><X class="h-4 w-4" /></button>
                </div>
                <form @submit.prevent="submitEditMenu" class="mt-3 space-y-3">
                    <div>
                        <label class="mb-1 block text-[11px] font-bold">Nama Menu</label>
                        <input
                            v-model="editMenuForm.name"
                            type="text"
                            required
                            class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-bold">Deskripsi</label>
                        <input v-model="editMenuForm.description" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Harga (Rp)</label>
                            <input
                                v-model.number="editMenuForm.price"
                                type="number"
                                min="1000"
                                step="500"
                                required
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Stok</label>
                            <input
                                v-model="editMenuForm.stock_qty"
                                type="number"
                                min="0"
                                placeholder="Bebas"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                    </div>
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-bold">
                        <input v-model="editMenuForm.is_available" type="checkbox" class="rounded" /> Menu Tersedia
                    </label>
                    <button
                        type="submit"
                        :disabled="editMenuForm.processing"
                        class="w-full cursor-pointer rounded-xl bg-primary px-4 py-2.5 text-xs font-black text-primary-foreground"
                    >
                        {{ editMenuForm.processing ? 'Menyimpan...' : 'Simpan Perubahan Menu' }}
                    </button>
                </form>
            </div>
        </div>

        <!-- Reject Reason Modal -->
        <div v-if="rejectingOrder" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @click.self="rejectingOrder = null">
            <div class="w-full max-w-sm rounded-2xl border bg-card p-5 shadow-xl">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-black">Tolak Pesanan {{ rejectingOrder.order_number }}</h3>
                    <button type="button" @click="rejectingOrder = null"><X class="h-4 w-4" /></button>
                </div>
                <form @submit.prevent="submitReject" class="mt-3 space-y-3">
                    <input
                        v-model="rejectReason"
                        type="text"
                        required
                        class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                        placeholder="Alasan penolakan"
                    />
                    <button type="submit" class="w-full cursor-pointer rounded-xl bg-destructive px-4 py-2.5 text-xs font-black text-white">
                        Konfirmasi Tolak Pesanan
                    </button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
