<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import FloatingSelect, { type SelectOption } from '@/components/FloatingSelect.vue';
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import { formatRupiah } from '@/lib/galaksiFormat';
import { useForm } from '@inertiajs/vue3';
import {
    Clock,
    MapPin,
    MessageSquare,
    Minus,
    Plus,
    Search,
    ShoppingBag,
    Sparkles,
    Store,
    Ticket,
    TriangleAlert,
    User,
    UtensilsCrossed,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

export interface HubOption {
    id: number;
    code: string;
    name: string;
    zone_note: string | null;
}

export interface TenantCatalogItem {
    id: number;
    name: string;
    category: string | null;
    booth_number: string | null;
    logo_path?: string | null;
    description: string | null;
    is_open: boolean;
    menu_items: Array<{
        id: number;
        name: string;
        description: string | null;
        image?: string | null;
        price: number;
        stock_qty: number | null;
        is_available: boolean;
    }>;
}

export interface BazarVoucherOption {
    id: number;
    code: string;
    amount: number;
    status?: string;
    ticket_code?: string | null;
    seat_code?: string | null;
}

interface Props {
    hubs: HubOption[];
    tenants: TenantCatalogItem[];
    fbSalesOpen: boolean;
    portalToken?: string | null;
    defaultHubId?: number | null;
    vouchers?: BazarVoucherOption[];
    preselectedVoucherCode?: string;
    feeSettings?: { qris_fee_percent: number; fb_runner_fee: number };
}

const props = withDefaults(defineProps<Props>(), {
    vouchers: () => [],
    preselectedVoucherCode: '',
    feeSettings: () => ({ qris_fee_percent: 0.7, fb_runner_fee: 2000 }),
});

const selectedHubId = ref<number>(props.defaultHubId || props.hubs[0]?.id || 0);
const cart = ref<Record<number, number>>({});
const searchQuery = ref('');
const selectedCategory = ref<string>('Semua');
const showMobileCheckout = ref(false);
const voucherInput = ref(props.preselectedVoucherCode || '');

const form = useForm({
    portal_token: props.portalToken || '',
    hub_id: selectedHubId.value,
    voucher_code: '',
    name: '',
    phone: '',
    email: '',
    buyer_note: '',
    payment_method: 'qris' as 'qris' | 'va',
    payment_channel: '',
    items: [] as Array<{ menu_item_id: number; qty: number }>,
});

const categories = computed(() => {
    const unique = new Set<string>();
    props.tenants.forEach((t) => {
        if (t.category) unique.add(t.category);
    });
    return ['Semua', ...Array.from(unique)];
});

const filteredTenants = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return props.tenants.filter((t) => {
        const matchCat = selectedCategory.value === 'Semua' || t.category === selectedCategory.value;
        if (!matchCat) return false;
        if (!q) return true;
        return (
            t.name.toLowerCase().includes(q) ||
            (t.booth_number && t.booth_number.toLowerCase().includes(q)) ||
            t.menu_items.some((m) => m.name.toLowerCase().includes(q))
        );
    });
});

function addQty(menuId: number, delta: number, maxStock: number | null) {
    const next = Math.max(0, (cart.value[menuId] || 0) + delta);
    if (maxStock !== null && next > maxStock) return;
    if (next === 0) {
        const copy = { ...cart.value };
        delete copy[menuId];
        cart.value = copy;
    } else {
        cart.value = { ...cart.value, [menuId]: next };
    }
}

const menuMap = computed(() => {
    const map = new Map<number, { name: string; price: number; tenantName: string; boothNumber: string | null }>();
    for (const t of props.tenants) {
        for (const m of t.menu_items) {
            map.set(m.id, {
                name: m.name,
                price: m.price,
                tenantName: t.name,
                boothNumber: t.booth_number,
            });
        }
    }
    return map;
});

const cartItemsList = computed(() =>
    Object.entries(cart.value).map(([idStr, qty]) => {
        const id = Number(idStr);
        const info = menuMap.value.get(id);
        return {
            menu_item_id: id,
            qty,
            name: info?.name || 'Menu',
            tenantName: info?.tenantName || '',
            boothNumber: info?.boothNumber || '',
            price: info?.price || 0,
            lineTotal: (info?.price || 0) * qty,
        };
    }),
);

const cartCount = computed(() => cartItemsList.value.reduce((acc, i) => acc + i.qty, 0));
const cartTotal = computed(() => cartItemsList.value.reduce((acc, i) => acc + i.lineTotal, 0));
const activeVouchers = computed(() => props.vouchers.filter((v) => !v.status || v.status === 'active'));
const matchedVoucher = computed(() => {
    const code = voucherInput.value.trim().toUpperCase();
    if (!code) return null;
    return (
        activeVouchers.value.find((v) => v.code.toUpperCase() === code) ?? {
            id: 0,
            code,
            amount: 25000,
        }
    );
});
const runnerFeeAmount = computed(() => (cartTotal.value > 0 ? Math.max(0, Number(props.feeSettings?.fb_runner_fee ?? 0)) : 0));
const voucherDiscount = computed(() => {
    if (!matchedVoucher.value || cartTotal.value <= 0) return 0;
    return Math.min(cartTotal.value + runnerFeeAmount.value, matchedVoucher.value.amount);
});
const basePayable = computed(() => Math.max(0, cartTotal.value + runnerFeeAmount.value - voucherDiscount.value));
const qrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const {
    mode: paymentModeOption,
    vaChannels,
    options: paymentOptionsConfig,
    paymentMethod,
    paymentChannel,
    serviceFee: qrisFeeAmount,
    paymentActionLabel,
} = usePaymentMethodOptions('bazar', basePayable, qrisFeePercent);
const payableTotal = computed(() => basePayable.value + qrisFeeAmount.value);
const activeHub = computed(() => props.hubs.find((h) => h.id === selectedHubId.value) ?? props.hubs[0]);

function submitOrder() {
    form.portal_token = props.portalToken || '';
    form.hub_id = selectedHubId.value;
    form.voucher_code = voucherInput.value.trim().toUpperCase();
    form.payment_method = paymentMethod.value;
    form.payment_channel = paymentMethod.value === 'va' ? paymentChannel.value : '';
    form.items = cartItemsList.value.map((i) => ({ menu_item_id: i.menu_item_id, qty: i.qty }));
    form.post('/bazar/checkout');
}

function tenantAvatar(name: string): string {
    const lower = name.toLowerCase();
    if (lower.includes('kopi') || lower.includes('matcha') || lower.includes('cafe')) {
        return '/images/galaksi/tenant-kopi.jpg';
    }
    if (lower.includes('bakmie') || lower.includes('dapur') || lower.includes('nasi') || lower.includes('dimsum')) {
        return '/images/galaksi/tenant-bakmie.jpg';
    }
    return '/images/galaksi/promo-bazar.jpg';
}

function menuPhoto(name: string, tenantName: string): string {
    const lower = name.toLowerCase();
    if (lower.includes('kopi') || lower.includes('latte') || lower.includes('matcha')) return '/images/galaksi/menu-kopi-susu.jpg';
    if (lower.includes('croissant') || lower.includes('pastry') || lower.includes('roti')) return '/images/galaksi/menu-croissant.jpg';
    if (lower.includes('rice') || lower.includes('teriyaki') || lower.includes('bakmie') || lower.includes('nasi'))
        return '/images/galaksi/menu-ricebowl.jpg';
    if (lower.includes('dimsum') || lower.includes('siomay')) return '/images/galaksi/menu-dimsum.jpg';
    if (lower.includes('buah') || lower.includes('jus') || lower.includes('es ')) return '/images/galaksi/menu-es-buah.jpg';
    if (lower.includes('risol') || lower.includes('kue') || lower.includes('lumpur') || lower.includes('snack'))
        return '/images/galaksi/menu-kue-risoles.jpg';
    return tenantAvatar(tenantName);
}
</script>

<template>
    <div class="space-y-6 pb-24 lg:pb-6">
        <!-- Filter & Hub Row -->
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <!-- Hub Pickup Display -->
            <div class="flex flex-wrap items-center gap-2.5">
                <div
                    v-if="hubs.length <= 1 && activeHub"
                    class="inline-flex items-center gap-1.5 rounded-full bg-[#EBF6F3] px-3.5 py-1.5 text-xs font-bold text-[#005E50]"
                >
                    <MapPin class="h-3.5 w-3.5 shrink-0 text-[#007B69]" />
                    <span>{{ activeHub.name }}{{ activeHub.zone_note ? ` · ${activeHub.zone_note}` : '' }}</span>
                </div>
                <div v-else-if="hubs.length > 1" class="w-full max-w-xs">
                    <FloatingSelect
                        v-model="selectedHubId"
                        compact
                        :icon="MapPin"
                        :options="
                            hubs.map(
                                (h): SelectOption => ({
                                    value: h.id,
                                    label: `Ambil di: ${h.name}`,
                                    description: h.zone_note || undefined,
                                }),
                            )
                        "
                    />
                </div>
                <span class="inline-flex items-center gap-1 text-xs font-medium text-[#60706D]">
                    <Clock class="h-3.5 w-3.5 text-[#007B69]" />
                    Gratis antar runner ke titik Hub
                </span>
            </div>

            <!-- Search Bar -->
            <div class="w-full max-w-xs">
                <div
                    class="shadow-2xs flex h-10 items-center gap-2 rounded-full border border-black/[0.08] bg-white px-3.5 focus-within:border-[#007B69]/40"
                >
                    <Search class="h-3.5 w-3.5 shrink-0 text-[#7A8885]" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari menu atau booth..."
                        class="h-full w-full border-0 bg-transparent p-0 text-xs font-medium text-[#14201E] placeholder-[#8E9A97] outline-none focus:ring-0"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''"
                        class="cursor-pointer rounded-full p-0.5 text-[#7D8A87] hover:bg-[#F3F5F4]"
                    >
                        <X class="h-3 w-3" />
                    </button>
                </div>
            </div>
        </div>

        <!-- Category Chips -->
        <div v-if="categories.length > 1" class="no-scrollbar flex gap-2 overflow-x-auto pb-1">
            <button
                v-for="cat in categories"
                :key="cat"
                type="button"
                @click="selectedCategory = cat"
                :class="[
                    'shrink-0 cursor-pointer rounded-full px-4 py-1.5 text-xs font-bold transition',
                    selectedCategory === cat ? 'shadow-xs bg-[#007B69] text-white' : 'bg-[#F3F5F4] text-[#3F514E] hover:bg-[#E7ECEA]',
                ]"
            >
                {{ cat }}
            </button>
        </div>

        <div
            v-if="!fbSalesOpen"
            class="flex items-center gap-2 rounded-2xl bg-rose-50 px-4 py-3.5 text-xs font-bold text-rose-700 ring-1 ring-rose-200"
        >
            <TriangleAlert class="h-4 w-4 shrink-0" />
            <span>Pemesanan Bazar F&amp;B saat ini sedang ditutup oleh panitia.</span>
        </div>

        <!-- Main Split: Menu Directory & Sticky Checkout Summary -->
        <div class="grid grid-cols-1 gap-10 lg:grid-cols-12 lg:gap-12">
            <!-- Left: Tenants List -->
            <div class="space-y-9 lg:col-span-7 xl:col-span-8">
                <div v-if="filteredTenants.length === 0" class="rounded-3xl bg-white py-12 text-center ring-1 ring-black/[0.05]">
                    <Store class="mx-auto h-9 w-9 text-[#9AA6A3]" />
                    <div class="mt-2 text-sm font-bold text-[#14201E]">Menu atau booth belum ditemukan</div>
                    <p class="mt-1 text-xs text-[#6E7C79]">Coba ubah pencarian atau kategori booth di atas.</p>
                </div>

                <div
                    v-for="t in filteredTenants"
                    :key="t.id"
                    class="rounded-3xl bg-white p-5 text-[#14201E] shadow-[0_6px_26px_rgba(16,42,35,0.04)] ring-1 ring-black/[0.05] sm:p-6"
                >
                    <div class="flex items-center justify-between gap-3 border-b border-[#EEF1EF] pb-3.5">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <img
                                :src="t.logo_path || tenantAvatar(t.name)"
                                :alt="t.name"
                                class="h-12 w-12 shrink-0 rounded-xl bg-[#F5F4F0] object-cover ring-1 ring-black/[0.06]"
                            />
                            <div class="min-w-0">
                                <div class="truncate text-sm font-extrabold text-[#14201E] sm:text-base">{{ t.name }}</div>
                                <div class="text-xs font-medium text-[#6E7C79]">
                                    {{ t.booth_number || 'Booth Bazar' }} <span v-if="t.category">· {{ t.category }}</span>
                                </div>
                            </div>
                        </div>

                        <span
                            :class="[
                                'inline-flex shrink-0 items-center gap-1.5 rounded-lg border px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide',
                                t.is_open ? 'border-slate-200 bg-slate-50 text-slate-600' : 'border-rose-200 bg-rose-50/70 text-rose-600',
                            ]"
                        >
                            <span :class="['h-1.5 w-1.5 rounded-full', t.is_open ? 'bg-emerald-500' : 'bg-rose-500']" />
                            {{ t.is_open ? 'Buka' : 'Tutup' }}
                        </span>
                    </div>

                    <div class="divide-y divide-[#F2F4F3] pl-0 sm:pl-16">
                        <div v-for="m in t.menu_items" :key="m.id" class="flex items-center justify-between gap-3 py-3.5 sm:gap-3.5">
                            <div class="flex min-w-0 items-center gap-3.5">
                                <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-[#F5F4F0] ring-1 ring-black/[0.05] sm:h-16 sm:w-16">
                                    <img :src="m.image || menuPhoto(m.name, t.name)" :alt="m.name" class="h-full w-full object-cover" />
                                </div>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-[#14201E] sm:text-sm">{{ m.name }}</div>
                                    <div v-if="m.description" class="mt-0.5 truncate text-[11px] text-[#7D8A87]">{{ m.description }}</div>
                                    <div class="mt-1 flex flex-wrap items-center gap-2">
                                        <span class="text-xs font-extrabold tabular-nums text-[#006858]">
                                            {{ formatRupiah(m.price) }}
                                        </span>
                                        <span
                                            v-if="!m.is_available || (m.stock_qty !== null && m.stock_qty <= 0)"
                                            class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-bold text-rose-600"
                                        >
                                            Habis
                                        </span>
                                        <span v-else-if="m.stock_qty !== null" class="text-[10px] font-medium text-[#7D8A87]">
                                            · Stok {{ m.stock_qty }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div v-if="t.is_open && m.is_available && (m.stock_qty === null || m.stock_qty > 0) && fbSalesOpen" class="shrink-0">
                                <div v-if="(cart[m.id] || 0) > 0" class="inline-flex items-center gap-2 rounded-full bg-[#F3F5F4] p-1">
                                    <button
                                        type="button"
                                        @click="addQty(m.id, -1, m.stock_qty)"
                                        class="shadow-2xs flex h-7 w-7 cursor-pointer items-center justify-center rounded-full bg-white text-[#14201E] transition hover:bg-[#007B69] hover:text-white"
                                    >
                                        <Minus class="h-3.5 w-3.5" />
                                    </button>
                                    <span class="w-5 text-center text-xs font-extrabold tabular-nums text-[#14201E]">
                                        {{ cart[m.id] }}
                                    </span>
                                    <button
                                        type="button"
                                        :disabled="m.stock_qty !== null && (cart[m.id] || 0) >= m.stock_qty"
                                        @click="addQty(m.id, 1, m.stock_qty)"
                                        class="shadow-2xs flex h-7 w-7 cursor-pointer items-center justify-center rounded-full bg-white text-[#14201E] transition hover:bg-[#007B69] hover:text-white disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <Plus class="h-3.5 w-3.5" />
                                    </button>
                                </div>

                                <button
                                    v-else
                                    type="button"
                                    @click="addQty(m.id, 1, m.stock_qty)"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#EBF6F3] px-4 py-1.5 text-xs font-bold text-[#006858] transition hover:bg-[#007B69] hover:text-white"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Tambah</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right (Desktop Sticky): Checkout Panel -->
            <div class="hidden lg:col-span-5 lg:block xl:col-span-4">
                <div
                    class="sticky top-24 rounded-3xl bg-white/95 p-6 text-[#14201E] shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-7"
                >
                    <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-4">
                        <div>
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                                {{ activeHub ? `Kirim ke ${activeHub.name}` : 'Checkout Bazar' }}
                            </span>
                            <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">Keranjang Pesanan</h3>
                        </div>
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#EBF6F3] text-[#007B69]">
                            <ShoppingBag class="h-4 w-4" />
                        </span>
                    </div>

                    <div v-if="cartItemsList.length === 0" class="py-8 text-center">
                        <UtensilsCrossed class="mx-auto h-8 w-8 text-[#B5C0BD]" />
                        <p class="mt-2 text-xs font-semibold text-[#60706D]">Keranjang Anda masih kosong</p>
                        <p class="mt-0.5 text-[11px] text-[#8E9A97]">Klik <strong>+ Tambah</strong> di menu pilihan Anda.</p>
                    </div>

                    <form v-else @submit.prevent="submitOrder" class="mt-4 space-y-4">
                        <div class="max-h-52 space-y-2.5 overflow-y-auto pr-1">
                            <div v-for="item in cartItemsList" :key="item.menu_item_id" class="flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0">
                                    <div class="truncate font-bold text-[#14201E]">{{ item.qty }}× {{ item.name }}</div>
                                    <div class="text-[10px] text-[#7D8A87]">{{ item.boothNumber }} · {{ item.tenantName }}</div>
                                </div>
                                <span class="shrink-0 font-extrabold tabular-nums text-[#14201E]">
                                    {{ formatRupiah(item.lineTotal) }}
                                </span>
                            </div>
                        </div>

                        <div class="space-y-3 border-t border-[#F0EFEA] pt-4">
                            <template v-if="!portalToken">
                                <div>
                                    <FloatingInput
                                        id="cart_desktop_name"
                                        v-model="form.name"
                                        label="Nama Pemesan"
                                        type="text"
                                        required
                                        autocomplete="name"
                                        :icon="User"
                                        :has-error="Boolean(form.errors.name)"
                                    />
                                    <p v-if="form.errors.name" class="mt-1 text-xs font-semibold text-rose-600">{{ form.errors.name }}</p>
                                </div>
                            </template>

                            <FloatingInput
                                id="cart_desktop_note"
                                v-model="form.buyer_note"
                                label="Catatan Tambahan (Opsional)"
                                type="text"
                                :icon="MessageSquare"
                            />

                            <!-- Voucher Bazar VVIP -->
                            <div class="space-y-2 rounded-2xl bg-[#FDF9EE] p-3.5 ring-1 ring-[#EFE2BD]">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                                        Voucher Bazar VVIP (Rp 25.000)
                                    </span>
                                    <span class="text-[10px] font-semibold text-[#9A6E14]/75">Opsional</span>
                                </div>
                                <div v-if="activeVouchers.length > 0" class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="v in activeVouchers"
                                        :key="v.id"
                                        type="button"
                                        @click="voucherInput = voucherInput.toUpperCase() === v.code ? '' : v.code"
                                        :class="[
                                            'cursor-pointer rounded-full px-2.5 py-1 font-mono text-[11px] font-bold transition',
                                            voucherInput.toUpperCase() === v.code
                                                ? 'bg-[#064E3B] text-[#F2C24E]'
                                                : 'bg-white text-[#9A6E14] ring-1 ring-[#E4D5AA] hover:bg-[#FAF1D4]',
                                        ]"
                                    >
                                        {{ v.code }} · {{ formatRupiah(v.amount) }}
                                    </button>
                                </div>
                                <FloatingInput
                                    id="cart_desktop_voucher"
                                    v-model="voucherInput"
                                    label="Kode Voucher VVIP"
                                    type="text"
                                    :icon="Ticket"
                                    :has-error="Boolean(form.errors.voucher_code)"
                                    input-class="font-mono font-bold uppercase"
                                />
                                <p v-if="form.errors.voucher_code" class="mt-1 text-xs font-bold text-rose-600">{{ form.errors.voucher_code }}</p>
                            </div>
                        </div>

                        <PaymentMethodSelector
                            v-if="basePayable > 0"
                            :mode="paymentModeOption"
                            :va-channels="vaChannels"
                            v-model:payment-method="paymentMethod"
                            v-model:payment-channel="paymentChannel"
                            :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                            :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                            :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
                            compact
                        />

                        <p v-if="form.errors.items || form.errors.hub_id || (form.errors as Record<string, string>).payment_method" class="text-xs font-bold text-rose-600">
                            {{ form.errors.items || form.errors.hub_id || (form.errors as Record<string, string>).payment_method }}
                        </p>

                        <div class="space-y-1.5 border-t border-[#F0EFEA] pt-4">
                            <div
                                v-if="voucherDiscount > 0 || runnerFeeAmount > 0 || qrisFeeAmount > 0"
                                class="flex justify-between text-xs text-[#60706D]"
                            >
                                <span>Subtotal ({{ cartCount }} item)</span>
                                <span class="tabular-nums">{{ formatRupiah(cartTotal) }}</span>
                            </div>
                            <div v-if="runnerFeeAmount > 0" class="flex justify-between text-xs text-[#60706D]">
                                <span>Biaya Runner Bazar</span>
                                <span class="tabular-nums">{{ formatRupiah(runnerFeeAmount) }}</span>
                            </div>
                            <div v-if="voucherDiscount > 0" class="flex justify-between text-xs font-bold text-[#9A6E14]">
                                <span>Voucher VVIP ({{ voucherInput.trim().toUpperCase() }})</span>
                                <span class="tabular-nums">-{{ formatRupiah(voucherDiscount) }}</span>
                            </div>
                            <div v-if="qrisFeeAmount > 0" class="flex justify-between text-xs text-[#60706D]">
                                <span>Biaya Layanan</span>
                                <span class="tabular-nums">{{ formatRupiah(qrisFeeAmount) }}</span>
                            </div>
                            <div class="flex items-center justify-between border-t border-dashed border-[#E6ECE9] pt-2.5">
                                <span class="text-xs font-extrabold text-[#14201E]">
                                    {{
                                        voucherDiscount > 0 || runnerFeeAmount > 0 || qrisFeeAmount > 0 ? 'Total Bayar' : `Total (${cartCount} item)`
                                    }}
                                </span>
                                <span class="text-lg font-extrabold tabular-nums text-[#005E50]">
                                    {{ payableTotal === 0 && voucherDiscount > 0 ? 'Rp 0 (Gratis)' : formatRupiah(payableTotal) }}
                                </span>
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-6 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:opacity-50"
                        >
                            <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                            <span>
                                {{
                                    form.processing
                                        ? 'Memproses Pesanan...'
                                        : payableTotal === 0 && voucherDiscount > 0
                                          ? 'Pesan Sekarang (Lunas Voucher)'
                                          : `${paymentActionLabel} · ${formatRupiah(payableTotal)}`
                                }}
                            </span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Mobile & Tablet Floating Cart Bar -->
        <div v-if="cartCount > 0" class="fixed inset-x-0 bottom-[calc(4.4rem+env(safe-area-inset-bottom))] z-30 px-4 lg:hidden">
            <button
                type="button"
                @click="showMobileCheckout = true"
                class="mx-auto flex w-full max-w-xl cursor-pointer items-center justify-between rounded-2xl border border-[#E6D6A6] bg-[#FDF9EE]/95 px-4 py-2.5 text-[#14201E] shadow-[0_12px_30px_rgba(16,42,35,0.14)] backdrop-blur-md transition active:scale-[0.98]"
            >
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#F2C24E]/25 text-[#9A6E14]">
                        <ShoppingBag class="h-4 w-4" />
                    </span>
                    <div class="text-left">
                        <div class="text-xs font-extrabold text-[#14201E]">{{ cartCount }} Item di Keranjang</div>
                        <div v-if="activeHub" class="text-[10px] font-medium text-[#6E5438]">Tap untuk lanjut checkout</div>
                    </div>
                </div>
                <div class="shadow-xs rounded-xl bg-[#F2C24E] px-3 py-1 text-xs font-extrabold tabular-nums text-[#052920]">
                    {{ formatRupiah(cartTotal) }} →
                </div>
            </button>
        </div>

        <!-- Mobile Checkout Sheet Modal -->
        <div
            v-if="showMobileCheckout"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 p-0 sm:items-center sm:p-4 lg:hidden"
            @click.self="showMobileCheckout = false"
        >
            <div
                class="galaksi-sheet-enter max-h-[88dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[#14201E] shadow-2xl sm:max-w-md sm:rounded-3xl sm:p-6"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#DCE3E0] sm:hidden" />
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Ringkasan Pesanan</div>
                        <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">
                            {{ activeHub ? `Kirim ke ${activeHub.name}` : 'Checkout Bazar' }}
                        </h3>
                    </div>
                    <button
                        type="button"
                        @click="showMobileCheckout = false"
                        class="cursor-pointer rounded-full p-1 text-[#6E7C79] hover:bg-[#F3F5F4]"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="mt-4 max-h-48 space-y-2.5 overflow-y-auto rounded-2xl bg-[#FAFBF9] p-3.5 text-xs ring-1 ring-black/[0.04]">
                    <div v-for="item in cartItemsList" :key="item.menu_item_id" class="flex justify-between gap-2">
                        <div>
                            <span class="font-bold text-[#14201E]">{{ item.qty }}× {{ item.name }}</span>
                            <div class="text-[10px] text-[#7D8A87]">{{ item.tenantName }}</div>
                        </div>
                        <span class="font-extrabold tabular-nums text-[#14201E]">{{ formatRupiah(item.lineTotal) }}</span>
                    </div>
                    <div v-if="runnerFeeAmount > 0" class="flex justify-between text-xs text-[#60706D]">
                        <span>Biaya Runner Bazar</span>
                        <span class="tabular-nums">{{ formatRupiah(runnerFeeAmount) }}</span>
                    </div>
                    <div v-if="voucherDiscount > 0" class="flex justify-between text-xs font-bold text-[#9A6E14]">
                        <span>Voucher VVIP</span>
                        <span class="tabular-nums">-{{ formatRupiah(voucherDiscount) }}</span>
                    </div>
                    <div v-if="qrisFeeAmount > 0" class="flex justify-between text-xs text-[#60706D]">
                        <span>Biaya Layanan</span>
                        <span class="tabular-nums">{{ formatRupiah(qrisFeeAmount) }}</span>
                    </div>
                    <div class="flex justify-between border-t border-[#E6ECE9] pt-2 text-sm font-extrabold">
                        <span>Total Bayar</span>
                        <span class="text-[#006858]">{{ formatRupiah(payableTotal) }}</span>
                    </div>
                </div>

                <form @submit.prevent="submitOrder" class="mt-4 space-y-3">
                    <template v-if="!portalToken">
                        <FloatingInput
                            id="cart_mobile_name"
                            v-model="form.name"
                            label="Nama Pemesan"
                            type="text"
                            required
                            autocomplete="name"
                            :icon="User"
                            :has-error="Boolean(form.errors.name)"
                        />
                    </template>

                    <div class="space-y-2 rounded-2xl bg-[#FDF9EE] p-3.5 ring-1 ring-[#EFE2BD]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">Voucher Bazar VVIP (Opsional)</span>
                        </div>
                        <div v-if="activeVouchers.length > 0" class="flex flex-wrap gap-1.5">
                            <button
                                v-for="v in activeVouchers"
                                :key="v.id"
                                type="button"
                                @click="voucherInput = voucherInput.toUpperCase() === v.code ? '' : v.code"
                                :class="[
                                    'cursor-pointer rounded-full px-2.5 py-0.5 font-mono text-[10px] font-bold',
                                    voucherInput.toUpperCase() === v.code
                                        ? 'bg-[#064E3B] text-[#F2C24E]'
                                        : 'bg-white text-[#9A6E14] ring-1 ring-[#E4D5AA]',
                                ]"
                            >
                                {{ v.code }}
                            </button>
                        </div>
                        <FloatingInput
                            id="cart_mobile_voucher"
                            v-model="voucherInput"
                            label="Kode Voucher VVIP"
                            type="text"
                            :icon="Ticket"
                            :has-error="Boolean(form.errors.voucher_code)"
                            input-class="font-mono font-bold uppercase"
                        />
                        <p v-if="form.errors.voucher_code" class="mt-1 text-xs font-bold text-rose-600">{{ form.errors.voucher_code }}</p>
                    </div>

                    <FloatingInput
                        id="cart_mobile_note"
                        v-model="form.buyer_note"
                        label="Catatan Tambahan (Opsional)"
                        type="text"
                        :icon="MessageSquare"
                    />

                    <PaymentMethodSelector
                        v-if="basePayable > 0"
                        :mode="paymentModeOption"
                        :va-channels="vaChannels"
                        v-model:payment-method="paymentMethod"
                        v-model:payment-channel="paymentChannel"
                        :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                        :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                        :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
                        compact
                    />

                    <p v-if="form.errors.items || form.errors.hub_id" class="text-xs font-bold text-rose-600">
                        {{ form.errors.items || form.errors.hub_id }}
                    </p>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-[#006153] disabled:opacity-50"
                    >
                        <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                        <span>
                            {{
                                form.processing
                                    ? 'Memproses...'
                                    : payableTotal === 0 && voucherDiscount > 0
                                      ? 'Pesan Sekarang (Lunas Voucher)'
                                      : `Bayar ${formatRupiah(payableTotal)}`
                            }}
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>
