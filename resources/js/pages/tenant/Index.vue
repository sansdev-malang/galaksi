<script setup lang="ts">
import FloatingSelect from '@/components/FloatingSelect.vue';
import { ROLE_THEMES } from '@/composables/useRoleTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import { playAlertChime, showBrowserNotification, subscribeToWebPush } from '@/lib/galaksiAudio';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import {
    Bell,
    BellRing,
    Camera,
    CheckCircle2,
    Clock,
    Flame,
    Inbox,
    MapPin,
    PackageCheck,
    Pencil,
    Plus,
    Power,
    Search,
    Store,
    Trash2,
    Truck,
    UtensilsCrossed,
    X,
    XCircle,
} from 'lucide-vue-next';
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
    reserved_qty?: number;
    available_stock?: number | null;
    image_path: string | null;
    is_available: boolean;
}

interface SalesHistoryRow {
    id: number;
    order_number: string;
    pickup_pin: string;
    status: string;
    status_label: string;
    subtotal_amount: number;
    commission_amount: number;
    tenant_net_amount: number;
    buyer_name: string | null;
    hub_name: string | null;
    runner_name: string | null;
    rejection_reason: string | null;
    paid_at: string | null;
    completed_at: string | null;
    items: Array<{
        id: number;
        name: string;
        qty: number;
        unit_price: number;
        line_total: number;
    }>;
}

interface MenuSaleRow {
    menu_name: string;
    qty_sold: number;
    gross_sales: number;
}

interface Props {
    tenant: {
        id: number;
        event_id: number;
        name: string;
        category: string | null;
        booth_number: string | null;
        logo_path: string | null;
        description: string | null;
        is_open: boolean;
        is_active: boolean;
    };
    stats?: {
        incoming_count: number;
        preparing_count: number;
        completed_count?: number;
        paid_orders_count: number;
        gross_revenue: number;
        commission_total: number;
        net_revenue: number;
    };
    orders: TenantOrder[];
    salesHistory?: SalesHistoryRow[];
    menuSales?: MenuSaleRow[];
    menuItems: MenuItemRow[];
    allTenants: Array<{ id: number; name: string; booth_number: string | null }>;
}

const props = withDefaults(defineProps<Props>(), {
    salesHistory: () => [],
    menuSales: () => [],
});

const page = usePage<{ vapidPublicKey?: string | null; errors?: Record<string, string> }>();
const activeTab = ref<'incoming' | 'preparing' | 'dispatch' | 'history' | 'menu'>('incoming');
const historyFilter = ref<'all' | 'active' | 'completed' | 'cancelled'>('all');
const historySearch = ref('');
const notifEnabled = ref(typeof Notification !== 'undefined' && Notification.permission === 'granted');
const pushSynced = ref(false);
const rejectingOrder = ref<TenantOrder | null>(null);
const rejectReason = ref('Stok menu habis');
const rejectPresets = ['Stok menu habis', 'Bahan sedang kosong', 'Booth tutup sementara'];
const wsStatus = useConnectionStatus();

async function enableNotif() {
    playAlertChime('tenant_new_order');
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

useEcho(`tenant.${props.tenant.id}`, '.food-order.updated', (payload: { status?: string; order_number?: string; hub_name?: string }) => {
    if (payload?.status === 'waiting_tenant') {
        playAlertChime('tenant_new_order');
        showBrowserNotification(
            `Pesanan Baru ${payload.order_number}!`,
            `Kirim ke ${payload.hub_name || 'Hub'} — segera konfirmasi di layar Tenant.`,
        );
    }
    router.reload({ only: ['orders', 'salesHistory', 'menuSales', 'stats'] });
});

let pollTimer: number | null = null;
onMounted(() => {
    pollTimer = window.setInterval(() => {
        if (wsStatus.value === 'connected') return;
        router.reload({ only: ['orders', 'salesHistory', 'menuSales', 'stats'] });
    }, 10000);
});
onBeforeUnmount(() => {
    if (pollTimer) window.clearInterval(pollTimer);
});

const incomingOrders = computed(() => props.orders.filter((o) => o.status === 'waiting_tenant'));
const preparingOrders = computed(() => props.orders.filter((o) => o.status === 'preparing'));
const dispatchOrders = computed(() =>
    props.orders.filter((o) => ['ready_for_pickup', 'claimed_by_runner', 'on_delivery', 'arrived_at_hub'].includes(o.status)),
);

const filteredSalesHistory = computed(() => {
    const q = historySearch.value.trim().toLowerCase();
    return props.salesHistory.filter((row) => {
        if (historyFilter.value === 'completed' && row.status !== 'completed') return false;
        if (historyFilter.value === 'cancelled' && !['rejected_by_tenant', 'cancelled'].includes(row.status)) return false;
        if (historyFilter.value === 'active' && ['completed', 'rejected_by_tenant', 'cancelled'].includes(row.status)) return false;
        if (!q) return true;
        const itemText = row.items
            .map((i) => i.name)
            .join(' ')
            .toLowerCase();
        return row.order_number.toLowerCase().includes(q) || (row.buyer_name || '').toLowerCase().includes(q) || itemText.includes(q);
    });
});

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
    image: null as File | null,
});
const newMenuPreviewUrl = ref<string | null>(null);
const newMenuFileInputRef = ref<HTMLInputElement | null>(null);

function handleNewMenuImageChange(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (newMenuPreviewUrl.value) URL.revokeObjectURL(newMenuPreviewUrl.value);
    newMenuForm.image = file;
    newMenuPreviewUrl.value = file ? URL.createObjectURL(file) : null;
}

function clearNewMenuImage() {
    if (newMenuPreviewUrl.value) URL.revokeObjectURL(newMenuPreviewUrl.value);
    newMenuPreviewUrl.value = null;
    newMenuForm.image = null;
    if (newMenuFileInputRef.value) newMenuFileInputRef.value.value = '';
}

function createMenuItem() {
    newMenuForm.tenant_id = props.tenant.id;
    newMenuForm.post('/tenant/menu-items', {
        preserveScroll: true,
        onSuccess: () => {
            newMenuForm.reset('name', 'description', 'stock_qty', 'image');
            newMenuForm.price = 20000;
            clearNewMenuImage();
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
    image: null as File | null,
    remove_image: false,
});
const editMenuFilePreviewUrl = ref<string | null>(null);
const editMenuFileInputRef = ref<HTMLInputElement | null>(null);

const editMenuDisplayImage = computed(() => {
    if (editMenuFilePreviewUrl.value) return editMenuFilePreviewUrl.value;
    if (editMenuForm.remove_image) return null;
    return editingMenu.value?.image_path ?? null;
});

function handleEditMenuImageChange(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (editMenuFilePreviewUrl.value) URL.revokeObjectURL(editMenuFilePreviewUrl.value);
    editMenuForm.image = file;
    editMenuForm.remove_image = false;
    editMenuFilePreviewUrl.value = file ? URL.createObjectURL(file) : null;
}

function removeEditMenuImage() {
    if (editMenuFilePreviewUrl.value) URL.revokeObjectURL(editMenuFilePreviewUrl.value);
    editMenuFilePreviewUrl.value = null;
    editMenuForm.image = null;
    editMenuForm.remove_image = true;
    if (editMenuFileInputRef.value) editMenuFileInputRef.value.value = '';
}

function openEditMenu(m: MenuItemRow) {
    if (editMenuFilePreviewUrl.value) URL.revokeObjectURL(editMenuFilePreviewUrl.value);
    editMenuFilePreviewUrl.value = null;
    editingMenu.value = m;
    editMenuForm.name = m.name;
    editMenuForm.description = m.description || '';
    editMenuForm.price = m.price;
    editMenuForm.stock_qty = m.stock_qty ?? '';
    editMenuForm.is_available = m.is_available;
    editMenuForm.image = null;
    editMenuForm.remove_image = false;
}

function submitEditMenu() {
    if (!editingMenu.value) return;
    editMenuForm.post(`/tenant/menu-items/${editingMenu.value.id}/update`, {
        preserveScroll: true,
        onSuccess: () => {
            if (editMenuFilePreviewUrl.value) URL.revokeObjectURL(editMenuFilePreviewUrl.value);
            editMenuFilePreviewUrl.value = null;
            editingMenu.value = null;
        },
    });
}

const deletingMenu = ref<MenuItemRow | null>(null);
const isDeletingMenu = ref(false);

function confirmDeleteMenu() {
    if (!deletingMenu.value || isDeletingMenu.value) return;
    isDeletingMenu.value = true;
    router.delete(`/tenant/menu-items/${deletingMenu.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deletingMenu.value = null;
        },
        onFinish: () => {
            isDeletingMenu.value = false;
        },
    });
}

const showProfileModal = ref(false);
const profileForm = useForm({
    tenant_id: props.tenant.id,
    name: props.tenant.name,
    category: props.tenant.category || 'Kuliner',
    description: props.tenant.description || '',
    logo: null as File | null,
    remove_logo: false,
});
const profileLogoPreviewUrl = ref<string | null>(null);
const profileLogoInputRef = ref<HTMLInputElement | null>(null);

const profileDisplayLogo = computed(() => {
    if (profileLogoPreviewUrl.value) return profileLogoPreviewUrl.value;
    if (profileForm.remove_logo) return null;
    return props.tenant.logo_path ?? null;
});

function openProfileModal() {
    if (profileLogoPreviewUrl.value) URL.revokeObjectURL(profileLogoPreviewUrl.value);
    profileLogoPreviewUrl.value = null;
    profileForm.tenant_id = props.tenant.id;
    profileForm.name = props.tenant.name;
    profileForm.category = props.tenant.category || 'Kuliner';
    profileForm.description = props.tenant.description || '';
    profileForm.logo = null;
    profileForm.remove_logo = false;
    showProfileModal.value = true;
}

function handleProfileLogoChange(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (profileLogoPreviewUrl.value) URL.revokeObjectURL(profileLogoPreviewUrl.value);
    profileForm.logo = file;
    profileForm.remove_logo = false;
    profileLogoPreviewUrl.value = file ? URL.createObjectURL(file) : null;
}

function removeProfileLogo() {
    if (profileLogoPreviewUrl.value) URL.revokeObjectURL(profileLogoPreviewUrl.value);
    profileLogoPreviewUrl.value = null;
    profileForm.logo = null;
    profileForm.remove_logo = true;
    if (profileLogoInputRef.value) profileLogoInputRef.value.value = '';
}

function submitTenantProfile() {
    profileForm.post('/tenant/profile', {
        preserveScroll: true,
        onSuccess: () => {
            if (profileLogoPreviewUrl.value) URL.revokeObjectURL(profileLogoPreviewUrl.value);
            profileLogoPreviewUrl.value = null;
            showProfileModal.value = false;
        },
    });
}

onBeforeUnmount(() => {
    if (newMenuPreviewUrl.value) URL.revokeObjectURL(newMenuPreviewUrl.value);
    if (editMenuFilePreviewUrl.value) URL.revokeObjectURL(editMenuFilePreviewUrl.value);
    if (profileLogoPreviewUrl.value) URL.revokeObjectURL(profileLogoPreviewUrl.value);
});
const portalTheme = ROLE_THEMES.tenant;
</script>

<template>
    <Head :title="`Kasir Tenant - ${tenant.name}`" />

    <AppLayout :breadcrumbs="[{ title: 'Portal Tenant F&B', href: '/tenant' }]">
        <div class="min-h-full w-full bg-[#F8F9FB] pb-[calc(6rem+env(safe-area-inset-bottom))] dark:bg-background lg:bg-transparent lg:p-6 lg:pb-6">
            <!-- Mobile Visitor-style Pastel Hero (< lg, flush with header) -->
            <div :class="['px-4 pb-5 pt-3.5 lg:hidden', portalTheme.heroPastelBgClass]">
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="inline-flex max-w-[140px] shrink-0 items-center gap-1 rounded-full bg-[#BE123C] px-3 py-1 text-[10px] font-black uppercase tracking-wider text-white"
                    >
                        <Store class="h-3 w-3 shrink-0" />
                        <span class="truncate">{{ tenant.booth_number || 'BOOTH F&B' }}</span>
                    </span>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <button
                            type="button"
                            @click="openProfileModal"
                            aria-label="Profil & Logo Usaha"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] transition active:scale-90 dark:bg-card dark:text-foreground dark:ring-border"
                        >
                            <Camera class="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="button"
                            @click="enableNotif"
                            :aria-label="notifEnabled ? 'Tes suara notifikasi' : 'Aktifkan alarm & push'"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] transition active:scale-90 dark:bg-card dark:text-foreground dark:ring-border"
                        >
                            <BellRing v-if="pushSynced || notifEnabled" class="h-3.5 w-3.5 text-[#BE123C]" />
                            <Bell v-else class="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="button"
                            @click="toggleBoothOpen"
                            :class="[
                                'shadow-xs inline-flex h-8 cursor-pointer items-center gap-1 rounded-full px-3 text-[11px] font-black text-white transition active:scale-95',
                                tenant.is_open ? 'bg-emerald-600' : 'bg-[#1E242B]',
                            ]"
                        >
                            <Power class="h-3 w-3" />
                            <span>{{ tenant.is_open ? 'BUKA' : 'TUTUP' }}</span>
                        </button>
                    </div>
                </div>

                <div class="mt-3 flex items-center gap-2.5">
                    <img
                        v-if="tenant.logo_path"
                        :src="tenant.logo_path"
                        :alt="tenant.name"
                        class="h-10 w-10 shrink-0 rounded-full object-cover ring-1 ring-black/[0.08]"
                    />
                    <div class="min-w-0">
                        <h1 class="truncate text-[22px] font-black leading-tight tracking-tight text-[#1E242B] dark:text-foreground">
                            {{ tenant.name }}
                        </h1>
                        <p class="mt-0.5 flex items-center gap-1.5 text-xs font-medium text-[#5A626A] dark:text-muted-foreground">
                            <span>Kasir Tenant Bazar F&amp;B</span>
                            <span>·</span>
                            <span :class="['font-bold', wsStatus === 'connected' ? 'text-[#BE123C]' : 'text-amber-700']">
                                {{ wsStatus === 'connected' ? 'Live' : 'Auto' }}
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Admin Tenant Switcher on Mobile -->
                <div v-if="allTenants.length > 0" class="mt-3">
                    <FloatingSelect
                        :model-value="tenant.id"
                        compact
                        theme="admin"
                        :icon="Store"
                        :options="allTenants.map((t) => ({ value: t.id, label: `${t.name} (${t.booth_number})` }))"
                        @change="(val) => router.get('/tenant', { tenant_id: val }, { preserveState: false })"
                    />
                </div>

                <!-- 3-Column Summary Metric Strip (Same pattern as Visitor Portal) -->
                <div v-if="stats" class="mt-4 grid grid-cols-3 gap-2.5">
                    <div
                        class="rounded-2xl bg-white px-2.5 py-2.5 text-center shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] dark:bg-card dark:ring-border"
                    >
                        <div class="text-[11px] font-semibold text-[#5A626A] dark:text-muted-foreground">Terbayar</div>
                        <div class="mt-0.5 text-base font-black tabular-nums text-[#1E242B] dark:text-foreground">
                            {{ stats.paid_orders_count }}
                        </div>
                    </div>
                    <div
                        class="rounded-2xl bg-white px-2.5 py-2.5 text-center shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] dark:bg-card dark:ring-border"
                    >
                        <div class="text-[11px] font-semibold text-[#5A626A] dark:text-muted-foreground">Omzet</div>
                        <div class="mt-0.5 truncate text-[13px] font-black tabular-nums text-[#1E242B] dark:text-foreground">
                            {{ formatRupiah(stats.gross_revenue) }}
                        </div>
                    </div>
                    <div
                        class="rounded-2xl bg-white px-2.5 py-2.5 text-center shadow-[0_1px_2px_rgba(15,23,42,0.04)] ring-1 ring-black/[0.06] dark:bg-card dark:ring-border"
                    >
                        <div class="text-[11px] font-semibold text-[#5A626A] dark:text-muted-foreground">Hak Bersih</div>
                        <div class="mt-0.5 truncate text-[13px] font-black tabular-nums text-[#BE123C]">
                            {{ formatRupiah(stats.net_revenue) }}
                        </div>
                    </div>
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
                        <img
                            v-if="tenant.logo_path"
                            :src="tenant.logo_path"
                            :alt="tenant.name"
                            class="h-11 w-11 shrink-0 rounded-xl border object-cover"
                        />
                        <div v-else :class="['flex h-11 w-11 items-center justify-center rounded-xl', portalTheme.desktopIconBoxClass]">
                            <Store class="h-5 w-5" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h1 class="text-base font-black text-foreground">{{ tenant.name }}</h1>
                                <span
                                    :class="['rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider', portalTheme.badgeClass]"
                                >
                                    {{ portalTheme.badgeLabel }}
                                </span>
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ tenant.booth_number || 'Booth F&B' }} <span v-if="tenant.category">· {{ tenant.category }}</span>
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
                            <span>{{ wsStatus === 'connected' ? 'Reverb Live' : 'Polling' }}</span>
                        </span>

                        <div v-if="allTenants.length > 0" class="w-52">
                            <FloatingSelect
                                :model-value="tenant.id"
                                compact
                                theme="admin"
                                :icon="Store"
                                :options="allTenants.map((t) => ({ value: t.id, label: `${t.name} (${t.booth_number})` }))"
                                @change="(val) => router.get('/tenant', { tenant_id: val }, { preserveState: false })"
                            />
                        </div>

                        <button
                            type="button"
                            @click="openProfileModal"
                            class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 text-xs font-bold hover:bg-muted"
                        >
                            <Camera class="h-3.5 w-3.5 text-primary" />
                            <span>Profil &amp; Logo</span>
                        </button>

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
                    class="rounded-3xl border border-amber-500/40 bg-amber-500/10 p-4 text-xs font-semibold text-amber-900 dark:text-amber-200 lg:rounded-2xl"
                >
                    Pendaftaran booth <strong>{{ tenant.name }}</strong> sedang menunggu verifikasi &amp; penempatan nomor booth oleh panitia di Admin
                    Panel.
                </div>

                <!-- Desktop KPI Summary Cards (>= lg) -->
                <div v-if="stats" class="hidden grid-cols-2 gap-3 lg:grid lg:grid-cols-4">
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

                <!-- Desktop Tabs (>= lg) -->
                <div class="hidden grid-cols-2 gap-2 rounded-2xl border bg-muted/40 p-1.5 sm:grid-cols-5 lg:grid">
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
                        @click="activeTab = 'history'"
                        :class="[
                            'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-extrabold transition',
                            activeTab === 'history' ? 'shadow-xs bg-background text-foreground' : 'text-muted-foreground',
                        ]"
                    >
                        <span>Riwayat Penjualan</span>
                        <span class="rounded-full bg-muted px-2 py-0.5 text-[10px]">{{ salesHistory.length }}</span>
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
                <div v-if="activeTab === 'incoming'" class="space-y-3.5 lg:space-y-4">
                    <div
                        v-if="incomingOrders.length === 0"
                        class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                    >
                        <Inbox class="mx-auto mb-2 h-7 w-7 opacity-35" />
                        Belum ada pesanan baru masuk.
                    </div>
                    <div
                        v-for="o in incomingOrders"
                        :key="o.id"
                        class="rounded-3xl border-2 border-rose-500/40 bg-card p-4 shadow-sm sm:p-5 lg:rounded-2xl"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-2 border-b pb-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-mono text-sm font-black text-primary">{{ o.order_number }}</span>
                                    <span class="rounded-full bg-rose-500/15 px-2.5 py-0.5 text-[10px] font-bold text-rose-600 dark:text-rose-400">
                                        Order Baru · {{ o.paid_at }}
                                    </span>
                                </div>
                                <div class="mt-1 text-xs font-bold">
                                    {{ o.buyer_name }} · <span class="text-cyan-600 dark:text-cyan-400">{{ o.hub_name }}</span>
                                </div>
                            </div>
                            <div
                                class="shrink-0 rounded-2xl bg-amber-50 px-3 py-1.5 text-right ring-1 ring-amber-200 dark:bg-amber-950/30 dark:ring-amber-900/40"
                            >
                                <div class="text-xs font-black tabular-nums text-foreground sm:text-sm">{{ formatRupiah(o.subtotal_amount) }}</div>
                                <div class="font-mono text-[11px] font-black text-amber-700 dark:text-amber-300">PIN {{ o.pickup_pin }}</div>
                            </div>
                        </div>

                        <div class="my-3 space-y-1.5 text-sm">
                            <div v-for="item in o.items" :key="item.id" class="flex items-center gap-2 font-bold">
                                <span
                                    class="inline-flex h-6 min-w-6 items-center justify-center rounded-lg bg-primary/10 px-1.5 text-xs font-black text-primary"
                                >
                                    {{ item.qty }}×
                                </span>
                                <span>{{ item.name }}</span>
                            </div>
                            <div
                                v-if="o.buyer_note"
                                class="rounded-xl bg-amber-500/10 px-3 py-2 text-xs font-medium text-amber-800 dark:text-amber-300"
                            >
                                Catatan: {{ o.buyer_note }}
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2">
                            <button
                                type="button"
                                @click="rejectingOrder = o"
                                class="flex cursor-pointer items-center justify-center gap-1 rounded-2xl border border-destructive/40 px-3 py-3 text-xs font-bold text-destructive transition hover:bg-destructive/10 active:scale-95 lg:rounded-xl"
                            >
                                <XCircle class="h-4 w-4 shrink-0" />
                                <span>Tolak</span>
                            </button>
                            <button
                                type="button"
                                @click="confirmOrder(o.id)"
                                class="col-span-2 flex cursor-pointer items-center justify-center gap-1.5 rounded-2xl bg-emerald-600 px-4 py-3 text-xs font-black text-white shadow-sm transition hover:bg-emerald-500 active:scale-[0.99] lg:rounded-xl"
                            >
                                <CheckCircle2 class="h-4 w-4 shrink-0" />
                                <span>Konfirmasi &amp; Buat</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Preparing Orders -->
                <div v-else-if="activeTab === 'preparing'" class="space-y-3.5 lg:space-y-4">
                    <div
                        v-if="preparingOrders.length === 0"
                        class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                    >
                        <Flame class="mx-auto mb-2 h-7 w-7 opacity-35" />
                        Tidak ada pesanan yang sedang dimasak.
                    </div>
                    <div
                        v-for="o in preparingOrders"
                        :key="o.id"
                        class="rounded-3xl border-2 border-amber-500/40 bg-card p-4 shadow-sm sm:p-5 lg:rounded-2xl"
                    >
                        <div class="flex items-start justify-between gap-2 border-b pb-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <Flame class="h-4 w-4 shrink-0 text-amber-500" />
                                    <span class="font-mono text-sm font-black">{{ o.order_number }}</span>
                                    <span class="text-xs text-muted-foreground">· {{ o.confirmed_at }}</span>
                                </div>
                                <div class="mt-1 flex items-center gap-1 text-xs font-bold text-cyan-600 dark:text-cyan-400">
                                    <MapPin class="h-3.5 w-3.5 shrink-0" />
                                    <span class="truncate">{{ o.hub_name }} ({{ o.buyer_name }})</span>
                                </div>
                            </div>
                            <div class="shrink-0 rounded-2xl bg-muted px-3 py-1.5 text-center">
                                <div class="text-[9px] font-bold uppercase text-muted-foreground">PIN</div>
                                <div class="font-mono text-sm font-black">{{ o.pickup_pin }}</div>
                            </div>
                        </div>

                        <div class="my-3 space-y-1.5 text-sm font-bold">
                            <div v-for="item in o.items" :key="item.id" class="flex items-center gap-2">
                                <span
                                    class="inline-flex h-6 min-w-6 items-center justify-center rounded-lg bg-amber-500/15 px-1.5 text-xs font-black text-amber-700"
                                >
                                    {{ item.qty }}×
                                </span>
                                <span>{{ item.name }}</span>
                            </div>
                            <div
                                v-if="o.buyer_note"
                                class="rounded-xl bg-amber-500/10 px-3 py-2 text-xs font-normal text-amber-700 dark:text-amber-300"
                            >
                                Catatan: {{ o.buyer_note }}
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="markReady(o.id)"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-primary px-4 py-3.5 text-xs font-black text-primary-foreground shadow-sm transition hover:opacity-95 active:scale-[0.99] sm:text-sm lg:rounded-xl"
                        >
                            <Truck class="h-4 w-4 shrink-0" />
                            <span>Selesai Dibuat — Panggil Runner</span>
                        </button>
                    </div>
                </div>

                <!-- Ready / Dispatch Tab -->
                <div v-else-if="activeTab === 'dispatch'" class="space-y-3">
                    <div
                        v-if="dispatchOrders.length === 0"
                        class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                    >
                        <Truck class="mx-auto mb-2 h-7 w-7 opacity-35" />
                        Belum ada pesanan siap kirim / selesai.
                    </div>
                    <div
                        v-for="o in dispatchOrders"
                        :key="o.id"
                        class="flex flex-col justify-between gap-2.5 rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:flex-row sm:items-center lg:rounded-2xl"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-black">{{ o.order_number }}</span>
                                <span class="rounded-full bg-primary/10 px-2.5 py-0.5 text-[10px] font-bold text-primary">{{ o.status_label }}</span>
                            </div>
                            <div class="mt-1 text-xs font-semibold">{{ o.items.map((i) => `${i.qty}x ${i.name}`).join(', ') }}</div>
                            <div class="mt-0.5 text-[11px] text-muted-foreground">
                                Tujuan: {{ o.hub_name }} · PIN: <strong class="font-mono">{{ o.pickup_pin }}</strong>
                                <span v-if="o.runner_name">
                                    · Runner: <strong>{{ o.runner_name }}</strong></span
                                >
                            </div>
                        </div>
                        <div class="flex items-center justify-between border-t pt-2 text-xs font-bold sm:border-t-0 sm:pt-0">
                            <span class="text-[11px] font-semibold text-muted-foreground sm:hidden">Hak Bersih Booth</span>
                            <span class="inline-flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400">
                                <PackageCheck class="h-4 w-4" />
                                <span class="font-black tabular-nums">{{ formatRupiah(o.tenant_net_amount) }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Sales History Tab -->
                <div v-else-if="activeTab === 'history'" class="space-y-4">
                    <!-- Rekap Penjualan Per Menu -->
                    <div
                        v-if="menuSales.length > 0"
                        class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border lg:rounded-2xl"
                    >
                        <div class="mb-3 flex items-center justify-between">
                            <h2 class="text-xs font-black uppercase tracking-wider text-muted-foreground">Ringkasan Penjualan per Menu</h2>
                            <span class="text-[11px] font-bold text-muted-foreground">{{ menuSales.length }} menu terjual</span>
                        </div>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            <div
                                v-for="ms in menuSales"
                                :key="ms.menu_name"
                                class="flex items-center justify-between gap-2 rounded-2xl border bg-background px-3.5 py-2.5 text-xs"
                            >
                                <div class="min-w-0">
                                    <div class="truncate font-extrabold text-foreground">{{ ms.menu_name }}</div>
                                    <div class="text-[11px] font-semibold text-muted-foreground">{{ ms.qty_sold }} porsi terjual</div>
                                </div>
                                <span class="shrink-0 font-mono text-xs font-black tabular-nums text-[#BE123C]">
                                    {{ formatRupiah(ms.gross_sales) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Filter & Search -->
                    <div
                        class="shadow-2xs flex flex-col gap-2.5 rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:flex-row sm:items-center sm:justify-between lg:rounded-2xl"
                    >
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="opt in [
                                    { key: 'all', label: 'Semua' },
                                    { key: 'active', label: 'Berjalan' },
                                    { key: 'completed', label: 'Selesai' },
                                    { key: 'cancelled', label: 'Ditolak / Batal' },
                                ]"
                                :key="opt.key"
                                type="button"
                                @click="historyFilter = opt.key as typeof historyFilter"
                                :class="[
                                    'cursor-pointer rounded-full px-3 py-1.5 text-[11px] font-extrabold transition',
                                    historyFilter === opt.key ? 'bg-[#BE123C] text-white' : 'bg-muted text-muted-foreground hover:text-foreground',
                                ]"
                            >
                                {{ opt.label }}
                            </button>
                        </div>
                        <div class="relative w-full sm:w-64">
                            <Search class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-muted-foreground" />
                            <input
                                v-model="historySearch"
                                type="text"
                                placeholder="Cari no. order, pembeli, atau menu..."
                                class="h-9 w-full rounded-full border bg-background pl-8 pr-3 text-xs font-semibold outline-none focus:border-primary lg:rounded-xl"
                            />
                        </div>
                    </div>

                    <div
                        v-if="filteredSalesHistory.length === 0"
                        class="rounded-3xl border border-dashed bg-card/50 p-10 text-center text-xs text-muted-foreground lg:rounded-2xl"
                    >
                        <Clock class="mx-auto mb-2 h-7 w-7 opacity-35" />
                        Belum ada riwayat transaksi sesuai filter.
                    </div>

                    <div v-else class="space-y-3">
                        <div
                            v-for="h in filteredSalesHistory"
                            :key="`hist-${h.id}`"
                            class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border lg:rounded-2xl"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-2 border-b pb-2.5">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-black text-foreground">{{ h.order_number }}</span>
                                        <span
                                            :class="[
                                                'rounded-full px-2.5 py-0.5 text-[10px] font-bold',
                                                h.status === 'completed'
                                                    ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                                    : ['rejected_by_tenant', 'cancelled'].includes(h.status)
                                                      ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300'
                                                      : 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                                            ]"
                                        >
                                            {{ h.status_label }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 text-[11px] font-medium text-muted-foreground">
                                        {{ h.buyer_name || 'Pembeli' }} · {{ h.paid_at || '-' }}
                                        <span v-if="h.hub_name"> · {{ h.hub_name }}</span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm font-black tabular-nums text-foreground">{{ formatRupiah(h.subtotal_amount) }}</div>
                                    <div class="text-[11px] font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                                        Bersih {{ formatRupiah(h.tenant_net_amount) }}
                                    </div>
                                </div>
                            </div>

                            <div class="mt-2.5 space-y-1 text-xs">
                                <div v-for="item in h.items" :key="item.id" class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-foreground">{{ item.qty }}× {{ item.name }}</span>
                                    <span class="font-mono text-[11px] text-muted-foreground">{{ formatRupiah(item.line_total) }}</span>
                                </div>
                            </div>
                            <div
                                v-if="h.rejection_reason"
                                class="mt-2 rounded-xl bg-rose-50 px-3 py-1.5 text-[11px] font-semibold text-rose-700 dark:bg-rose-950/30 dark:text-rose-300"
                            >
                                Alasan: {{ h.rejection_reason }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Menu Management Tab -->
                <div v-else class="space-y-4">
                    <div
                        v-if="page.props.errors?.menu"
                        class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-700 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-300"
                    >
                        {{ page.props.errors.menu }}
                    </div>
                    <form
                        v-if="tenant.is_active"
                        @submit.prevent="createMenuItem"
                        class="shadow-2xs space-y-3 rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border lg:rounded-2xl"
                    >
                        <div class="flex items-center justify-between">
                            <h2 class="flex items-center gap-1.5 text-xs font-black uppercase tracking-wider text-muted-foreground">
                                <Plus class="h-4 w-4 text-primary" /> Tambah Menu Baru
                            </h2>
                            <button
                                type="submit"
                                :disabled="newMenuForm.processing"
                                class="hidden cursor-pointer rounded-xl bg-primary px-4 py-1.5 text-xs font-black text-primary-foreground sm:inline-flex"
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
                                class="rounded-2xl border bg-background px-3 py-2.5 text-xs font-bold lg:rounded-xl lg:py-2"
                            />
                            <input
                                v-model="newMenuForm.description"
                                type="text"
                                placeholder="Deskripsi singkat (opsional)"
                                class="rounded-2xl border bg-background px-3 py-2.5 text-xs lg:rounded-xl lg:py-2"
                            />
                            <div class="grid grid-cols-2 gap-2 sm:col-span-2">
                                <input
                                    v-model.number="newMenuForm.price"
                                    type="number"
                                    min="1000"
                                    step="500"
                                    required
                                    placeholder="Harga (Rp)"
                                    class="rounded-2xl border bg-background px-3 py-2.5 text-xs font-bold lg:rounded-xl lg:py-2"
                                />
                                <input
                                    v-model="newMenuForm.stock_qty"
                                    type="number"
                                    min="0"
                                    placeholder="Stok (kosong = bebas)"
                                    class="rounded-2xl border bg-background px-3 py-2.5 text-xs lg:rounded-xl lg:py-2"
                                />
                            </div>
                        </div>

                        <!-- Optional Food Photo Upload -->
                        <div class="flex flex-wrap items-center justify-between gap-2.5 rounded-2xl border border-dashed bg-muted/25 px-3.5 py-2.5">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <img
                                    v-if="newMenuPreviewUrl"
                                    :src="newMenuPreviewUrl"
                                    alt="Preview Foto Menu"
                                    class="h-11 w-11 shrink-0 rounded-xl object-cover ring-1 ring-black/10"
                                />
                                <span
                                    v-else
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-background text-muted-foreground ring-1 ring-border"
                                >
                                    <Camera class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-foreground">
                                        {{ newMenuForm.image ? newMenuForm.image.name : 'Foto Menu (Opsional)' }}
                                    </div>
                                    <div class="text-[10px] text-muted-foreground">JPG/PNG/WebP maks. 4MB · kosongkan jika pakai foto otomatis</div>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <label
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 py-1.5 text-[11px] font-bold hover:bg-muted active:scale-95"
                                >
                                    <Camera class="h-3.5 w-3.5 text-primary" />
                                    <span>{{ newMenuPreviewUrl ? 'Ganti' : 'Pilih Foto' }}</span>
                                    <input
                                        ref="newMenuFileInputRef"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="hidden"
                                        @change="handleNewMenuImageChange"
                                    />
                                </label>
                                <button
                                    v-if="newMenuPreviewUrl"
                                    type="button"
                                    @click="clearNewMenuImage"
                                    class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-xl bg-rose-50 text-rose-600 hover:bg-rose-100"
                                    title="Hapus pilihan foto"
                                >
                                    <X class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                        <p v-if="newMenuForm.errors.image" class="text-xs font-semibold text-rose-600">{{ newMenuForm.errors.image }}</p>
                        <button
                            type="submit"
                            :disabled="newMenuForm.processing"
                            class="w-full cursor-pointer rounded-2xl bg-primary px-4 py-2.5 text-xs font-black text-primary-foreground sm:hidden"
                        >
                            {{ newMenuForm.processing ? 'Menyimpan...' : '+ Tambah Menu Baru' }}
                        </button>
                    </form>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div
                            v-for="m in menuItems"
                            :key="m.id"
                            class="shadow-2xs flex items-center justify-between gap-2.5 rounded-3xl border border-slate-200/80 bg-card p-3.5 dark:border-border sm:p-4 lg:rounded-2xl"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <img
                                    v-if="m.image_path"
                                    :src="m.image_path"
                                    :alt="m.name"
                                    class="h-12 w-12 shrink-0 rounded-2xl object-cover ring-1 ring-black/10"
                                />
                                <span v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                                    <UtensilsCrossed class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-bold">{{ m.name }}</div>
                                    <div class="text-xs font-semibold text-muted-foreground">
                                        {{ formatRupiah(m.price) }}
                                        <span v-if="m.stock_qty !== null">
                                            · Stok {{ m.available_stock ?? m.stock_qty }}
                                            <span v-if="(m.reserved_qty || 0) > 0" class="text-[10px] text-amber-600">
                                                ({{ m.reserved_qty }} dipesan)
                                            </span>
                                        </span>
                                        <span v-else class="text-[10px]">· Stok Bebas</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <button
                                    v-if="tenant.is_active"
                                    type="button"
                                    @click="openEditMenu(m)"
                                    class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-2xl border text-xs font-bold hover:bg-muted active:scale-95 lg:h-auto lg:w-auto lg:rounded-xl lg:px-2.5 lg:py-1.5"
                                    title="Edit Menu & Stok"
                                >
                                    <Pencil class="h-3.5 w-3.5" />
                                </button>
                                <button
                                    v-if="tenant.is_active"
                                    type="button"
                                    @click="deletingMenu = m"
                                    class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-2xl border border-rose-200 text-xs font-bold text-rose-600 hover:bg-rose-50 active:scale-95 dark:border-rose-900/40 dark:hover:bg-rose-950/30 lg:h-auto lg:w-auto lg:rounded-xl lg:px-2.5 lg:py-1.5"
                                    title="Hapus Menu"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                                <button
                                    type="button"
                                    @click="toggleMenu(m.id)"
                                    :class="[
                                        'h-9 cursor-pointer rounded-2xl px-3.5 text-xs font-black active:scale-95 lg:h-auto lg:rounded-xl lg:py-1.5',
                                        m.is_available && (m.stock_qty === null || (m.available_stock ?? m.stock_qty) > 0)
                                            ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300'
                                            : 'bg-rose-500/15 text-rose-500',
                                    ]"
                                >
                                    {{ m.is_available && (m.stock_qty === null || (m.available_stock ?? m.stock_qty) > 0) ? 'Tersedia' : 'Habis' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Profil & Logo Booth Modal (Bottom Sheet on Mobile) -->
        <Teleport to="body">
            <div
                v-if="showProfileModal"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 p-0 sm:items-center sm:p-4"
                @click.self="showProfileModal = false"
            >
                <div
                    class="galaksi-sheet-enter w-full max-w-md rounded-t-3xl border-t border-slate-200 bg-card p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-2xl dark:border-border sm:rounded-3xl sm:border sm:p-6"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted-foreground/25 sm:hidden" />
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-black">Profil &amp; Logo Usaha Booth</h3>
                        <button
                            type="button"
                            @click="showProfileModal = false"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-muted text-muted-foreground"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                    <form @submit.prevent="submitTenantProfile" class="mt-3.5 space-y-3">
                        <div class="flex items-center justify-between gap-2.5 rounded-2xl border border-dashed bg-muted/25 p-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <img
                                    v-if="profileDisplayLogo"
                                    :src="profileDisplayLogo"
                                    :alt="profileForm.name"
                                    class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-black/10"
                                />
                                <span
                                    v-else
                                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-background text-muted-foreground ring-1 ring-border"
                                >
                                    <Store class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold">Logo / Foto Booth</div>
                                    <div class="text-[10px] text-muted-foreground">Tampil di Katalog Bazar Publik</div>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <label
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-xl border bg-background px-2.5 py-1.5 text-[11px] font-bold hover:bg-muted"
                                >
                                    <Camera class="h-3.5 w-3.5 text-primary" />
                                    <span>{{ profileDisplayLogo ? 'Ubah' : 'Upload' }}</span>
                                    <input
                                        ref="profileLogoInputRef"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="hidden"
                                        @change="handleProfileLogoChange"
                                    />
                                </label>
                                <button
                                    v-if="profileDisplayLogo"
                                    type="button"
                                    @click="removeProfileLogo"
                                    class="cursor-pointer rounded-xl bg-rose-50 px-2.5 py-1.5 text-[11px] font-bold text-rose-600 hover:bg-rose-100"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>
                        <p v-if="profileForm.errors.logo" class="text-xs font-semibold text-rose-600">{{ profileForm.errors.logo }}</p>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Nama Usaha / Booth</label>
                            <input
                                v-model="profileForm.name"
                                type="text"
                                required
                                class="w-full rounded-2xl border bg-background px-3.5 py-2.5 text-xs font-bold lg:rounded-xl lg:py-2"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Kategori Usaha</label>
                            <input
                                v-model="profileForm.category"
                                type="text"
                                placeholder="Mis: Makanan Berat / Minuman & Pastry"
                                class="w-full rounded-2xl border bg-background px-3.5 py-2.5 text-xs lg:rounded-xl lg:py-2"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Deskripsi Singkat Booth</label>
                            <textarea
                                v-model="profileForm.description"
                                rows="2"
                                placeholder="Cerita singkat usaha atau promo spesial di booth..."
                                class="w-full rounded-2xl border bg-background px-3.5 py-2 text-xs lg:rounded-xl"
                            />
                        </div>
                        <button
                            type="submit"
                            :disabled="profileForm.processing"
                            class="w-full cursor-pointer rounded-2xl bg-primary px-4 py-3 text-xs font-black text-primary-foreground active:scale-[0.99] lg:rounded-xl lg:py-2.5"
                        >
                            {{ profileForm.processing ? 'Menyimpan...' : 'Simpan Profil Booth' }}
                        </button>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Edit Menu Modal (Bottom Sheet on Mobile) -->
        <Teleport to="body">
            <div
                v-if="editingMenu"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 p-0 sm:items-center sm:p-4"
                @click.self="editingMenu = null"
            >
                <div
                    class="galaksi-sheet-enter w-full max-w-md rounded-t-3xl border-t border-slate-200 bg-card p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-2xl dark:border-border sm:rounded-3xl sm:border sm:p-6"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted-foreground/25 sm:hidden" />
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-black">Edit Menu Booth</h3>
                        <button
                            type="button"
                            @click="editingMenu = null"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-muted text-muted-foreground"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                    <form @submit.prevent="submitEditMenu" class="mt-3.5 space-y-3">
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Nama Menu</label>
                            <input
                                v-model="editMenuForm.name"
                                type="text"
                                required
                                class="w-full rounded-2xl border bg-background px-3.5 py-2.5 text-xs font-bold lg:rounded-xl lg:py-2"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Deskripsi</label>
                            <input
                                v-model="editMenuForm.description"
                                type="text"
                                class="w-full rounded-2xl border bg-background px-3.5 py-2.5 text-xs lg:rounded-xl lg:py-2"
                            />
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Harga (Rp)</label>
                                <input
                                    v-model.number="editMenuForm.price"
                                    type="number"
                                    min="1000"
                                    step="500"
                                    required
                                    class="w-full rounded-2xl border bg-background px-3.5 py-2.5 text-xs font-bold lg:rounded-xl lg:py-2"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Stok</label>
                                <input
                                    v-model.number="editMenuForm.stock_qty"
                                    type="number"
                                    min="0"
                                    placeholder="Bebas"
                                    class="w-full rounded-2xl border bg-background px-3.5 py-2.5 text-xs lg:rounded-xl lg:py-2"
                                />
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-2.5 rounded-2xl border border-dashed bg-muted/25 p-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <img
                                    v-if="editMenuDisplayImage"
                                    :src="editMenuDisplayImage"
                                    :alt="editMenuForm.name"
                                    class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-black/10"
                                />
                                <span
                                    v-else
                                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-background text-muted-foreground ring-1 ring-border"
                                >
                                    <Camera class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold">Foto Menu (Opsional)</div>
                                    <div class="text-[10px] text-muted-foreground">
                                        {{ editMenuDisplayImage ? 'Ditampilkan di Katalog Bazar' : 'Pakai foto default kategori' }}
                                    </div>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <label
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-xl border bg-background px-2.5 py-1.5 text-[11px] font-bold hover:bg-muted"
                                >
                                    <Camera class="h-3.5 w-3.5 text-primary" />
                                    <span>{{ editMenuDisplayImage ? 'Ubah' : 'Upload' }}</span>
                                    <input
                                        ref="editMenuFileInputRef"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="hidden"
                                        @change="handleEditMenuImageChange"
                                    />
                                </label>
                                <button
                                    v-if="editMenuDisplayImage"
                                    type="button"
                                    @click="removeEditMenuImage"
                                    class="cursor-pointer rounded-xl bg-rose-50 px-2.5 py-1.5 text-[11px] font-bold text-rose-600 hover:bg-rose-100"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>
                        <p v-if="editMenuForm.errors.image" class="text-xs font-semibold text-rose-600">{{ editMenuForm.errors.image }}</p>
                        <label class="flex cursor-pointer items-center gap-2 text-xs font-bold">
                            <input v-model="editMenuForm.is_available" type="checkbox" class="rounded" /> Menu Tersedia
                        </label>
                        <button
                            type="submit"
                            :disabled="editMenuForm.processing"
                            class="w-full cursor-pointer rounded-2xl bg-primary px-4 py-3 text-xs font-black text-primary-foreground active:scale-[0.99] lg:rounded-xl lg:py-2.5"
                        >
                            {{ editMenuForm.processing ? 'Menyimpan...' : 'Simpan Perubahan Menu' }}
                        </button>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Reject Reason Modal (Bottom Sheet on Mobile) -->
        <Teleport to="body">
            <div
                v-if="rejectingOrder"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 p-0 sm:items-center sm:p-4"
                @click.self="rejectingOrder = null"
            >
                <div
                    class="galaksi-sheet-enter w-full max-w-md rounded-t-3xl border-t border-slate-200 bg-card p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-2xl dark:border-border sm:rounded-3xl sm:border sm:p-6"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted-foreground/25 sm:hidden" />
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-black">Tolak Pesanan {{ rejectingOrder.order_number }}</h3>
                        <button
                            type="button"
                            @click="rejectingOrder = null"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-muted text-muted-foreground"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                    <form @submit.prevent="submitReject" class="mt-3 space-y-3">
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="preset in rejectPresets"
                                :key="preset"
                                type="button"
                                @click="rejectReason = preset"
                                :class="[
                                    'cursor-pointer rounded-full px-3 py-1 text-[11px] font-bold transition',
                                    rejectReason === preset ? 'bg-destructive text-white' : 'bg-muted text-muted-foreground hover:text-foreground',
                                ]"
                            >
                                {{ preset }}
                            </button>
                        </div>
                        <input
                            v-model="rejectReason"
                            type="text"
                            required
                            class="w-full rounded-2xl border bg-background px-3.5 py-2.5 text-xs lg:rounded-xl lg:py-2"
                            placeholder="Alasan penolakan"
                        />
                        <button
                            type="submit"
                            class="w-full cursor-pointer rounded-2xl bg-destructive px-4 py-3 text-xs font-black text-white active:scale-[0.99] lg:rounded-xl lg:py-2.5"
                        >
                            Konfirmasi Tolak Pesanan
                        </button>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Delete Menu Confirmation Modal -->
        <Teleport to="body">
            <div
                v-if="deletingMenu"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 p-0 sm:items-center sm:p-4"
                @click.self="deletingMenu = null"
            >
                <div
                    class="galaksi-sheet-enter w-full max-w-sm rounded-t-3xl border-t border-slate-200 bg-card p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-2xl dark:border-border sm:rounded-3xl sm:border sm:p-6"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted-foreground/25 sm:hidden" />
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-black text-foreground">Hapus Menu?</h3>
                            <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                                Menu <strong class="text-foreground">{{ deletingMenu.name }}</strong> akan dihapus dari katalog Bazar F&amp;B. Riwayat
                                transaksi lama tetap aman.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="deletingMenu = null"
                            class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full bg-muted text-muted-foreground"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            @click="deletingMenu = null"
                            class="cursor-pointer rounded-2xl border bg-background py-2.5 text-xs font-bold text-foreground lg:rounded-xl"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="isDeletingMenu"
                            @click="confirmDeleteMenu"
                            class="cursor-pointer rounded-2xl bg-destructive py-2.5 text-xs font-black text-white disabled:opacity-50 lg:rounded-xl"
                        >
                            {{ isDeletingMenu ? 'Menghapus...' : 'Ya, Hapus' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Floating Glass Pill Bottom Navigation Bar (< lg, matching Visitor style) -->
        <div class="pointer-events-none fixed inset-x-0 bottom-0 z-40 px-4 pb-[max(1rem,env(safe-area-inset-bottom))] lg:hidden">
            <nav
                aria-label="Navigasi Kasir Tenant Mobile"
                class="pointer-events-auto mx-auto max-w-[420px] rounded-full border border-white/60 bg-white/75 p-1.5 shadow-[0_10px_34px_rgba(15,23,42,0.12),inset_0_1px_0_rgba(255,255,255,0.85)] ring-1 ring-black/[0.05] backdrop-blur-2xl backdrop-saturate-150 dark:border-white/15 dark:bg-card/85"
            >
                <div class="grid grid-cols-5 items-center gap-0.5">
                    <button
                        type="button"
                        @click="activeTab = 'incoming'"
                        :class="[
                            'relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                            activeTab === 'incoming'
                                ? portalTheme.publicMobileNavActivePillClass
                                : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                        ]"
                    >
                        <span class="relative inline-flex">
                            <Inbox
                                :class="['h-[18px] w-[18px] transition', activeTab === 'incoming' ? portalTheme.publicMobileNavActiveIconClass : '']"
                            />
                            <span
                                v-if="incomingOrders.length > 0"
                                class="absolute -right-2.5 -top-1 rounded-full bg-rose-500 px-1 text-[9px] font-black leading-tight text-white"
                            >
                                {{ incomingOrders.length }}
                            </span>
                        </span>
                        <span>Masuk</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'preparing'"
                        :class="[
                            'relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                            activeTab === 'preparing'
                                ? portalTheme.publicMobileNavActivePillClass
                                : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                        ]"
                    >
                        <span class="relative inline-flex">
                            <Flame
                                :class="['h-[18px] w-[18px] transition', activeTab === 'preparing' ? portalTheme.publicMobileNavActiveIconClass : '']"
                            />
                            <span
                                v-if="preparingOrders.length > 0"
                                class="absolute -right-2.5 -top-1 rounded-full bg-amber-500 px-1 text-[9px] font-black leading-tight text-slate-950"
                            >
                                {{ preparingOrders.length }}
                            </span>
                        </span>
                        <span>Dibuat</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'dispatch'"
                        :class="[
                            'relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                            activeTab === 'dispatch'
                                ? portalTheme.publicMobileNavActivePillClass
                                : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                        ]"
                    >
                        <span class="relative inline-flex">
                            <Truck
                                :class="['h-[18px] w-[18px] transition', activeTab === 'dispatch' ? portalTheme.publicMobileNavActiveIconClass : '']"
                            />
                            <span
                                v-if="dispatchOrders.length > 0"
                                class="absolute -right-2.5 -top-1 rounded-full bg-slate-700 px-1 text-[9px] font-black leading-tight text-white"
                            >
                                {{ dispatchOrders.length }}
                            </span>
                        </span>
                        <span>Kirim</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'history'"
                        :class="[
                            'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                            activeTab === 'history'
                                ? portalTheme.publicMobileNavActivePillClass
                                : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                        ]"
                    >
                        <Clock :class="['h-[18px] w-[18px] transition', activeTab === 'history' ? portalTheme.publicMobileNavActiveIconClass : '']" />
                        <span>Riwayat</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'menu'"
                        :class="[
                            'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-full py-2 text-[10px] font-bold transition active:scale-95',
                            activeTab === 'menu'
                                ? portalTheme.publicMobileNavActivePillClass
                                : 'text-[#4A5158] hover:bg-black/[0.04] dark:text-muted-foreground',
                        ]"
                    >
                        <UtensilsCrossed
                            :class="['h-[18px] w-[18px] transition', activeTab === 'menu' ? portalTheme.publicMobileNavActiveIconClass : '']"
                        />
                        <span>Menu</span>
                    </button>
                </div>
            </nav>
        </div>
    </AppLayout>
</template>
