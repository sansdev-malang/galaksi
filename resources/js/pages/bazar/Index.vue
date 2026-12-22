<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { calculateQrisFee, formatRupiah } from '@/lib/galaksiFormat';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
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
import { computed, onMounted, ref, watch } from 'vue';

defineOptions({ layout: PublicLayout });

interface DbHub {
    id: number;
    code: string;
    name: string;
    zone_note: string | null;
}

interface DbTenant {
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

interface Props {
    event?: {
        id: number;
        name: string;
        venue_name?: string | null;
        fb_sales_open: boolean;
    };
    hubs?: DbHub[];
    tenants?: DbTenant[];
    activeBuyer?: { id: number; name: string; phone: string; portal_token: string } | null;
    vouchers?: Array<{ id: number; code: string; amount: number; ticket_code: string | null; seat_code: string | null }>;
    cms?: {
        organizer_name?: string;
        bazar_eyebrow?: string;
        bazar_heading?: string;
        bazar_subheading?: string;
        bazar_zones?: Array<{ code: string; title: string; booths: string; dotClass: string }>;
    };
    feeSettings?: { qris_fee_percent: number; fb_runner_fee: number };
}

const props = withDefaults(defineProps<Props>(), {
    feeSettings: () => ({ qris_fee_percent: 0.7, fb_runner_fee: 2000 }),
});

interface MenuItemPreview {
    id: number;
    name: string;
    price: number;
    image: string;
    note: string;
    stock_qty?: number | null;
    is_available?: boolean;
}

interface BoothTenant {
    id: number;
    name: string;
    category: string;
    boothNumber: string;
    zone: string;
    avatar: string;
    isOpen: boolean;
    menuItems: MenuItemPreview[];
    highlight?: string;
}

function tenantAvatar(name: string): string {
    const lower = name.toLowerCase();
    if (lower.includes('kopi') || lower.includes('matcha') || lower.includes('cafe')) return '/images/galaksi/tenant-kopi.jpg';
    if (lower.includes('bakmie') || lower.includes('dapur') || lower.includes('nasi') || lower.includes('dimsum'))
        return '/images/galaksi/tenant-bakmie.jpg';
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

const mainHub = computed<DbHub>(() => {
    if (!props.hubs || props.hubs.length === 0) {
        return {
            id: 1,
            code: 'HUB-UTAMA',
            name: 'Hub Bazar Utama',
            zone_note: 'Lobby Selatan Graha Cakrawala',
        };
    }
    return props.hubs.find((h) => h.code === 'HUB-UTAMA' || h.code === 'HUB-PLAZA') ?? props.hubs[props.hubs.length - 1];
});

const eventMeta = computed(() => ({
    name: props.event?.name || 'GALAKSI 2027',
    tagline: 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
    venueName: props.event?.venue_name || 'Graha Cakrawala UM',
    hubName: mainHub.value.name,
    hubNote: mainHub.value.zone_note || 'Lobby Selatan Graha Cakrawala',
    fbSalesOpen: props.event?.fb_sales_open ?? true,
}));

const fallbackBoothList: BoothTenant[] = [
    {
        id: 1,
        name: 'Kopi & Matcha Bintang',
        category: 'Minuman & Pastry',
        boothNumber: 'Booth A-01',
        zone: 'Zona A · Lobby Barat',
        avatar: '/images/galaksi/tenant-kopi.jpg',
        isOpen: true,
        menuItems: [
            {
                id: 1,
                name: 'Es Kopi Susu Galaksi',
                price: 22000,
                image: '/images/galaksi/menu-kopi-susu.jpg',
                note: 'Gula aren · Dingin',
            },
            {
                id: 2,
                name: 'Croissant Cokelat',
                price: 25000,
                image: '/images/galaksi/menu-croissant.jpg',
                note: 'Hangat · Renyah',
            },
        ],
    },
    {
        id: 2,
        name: 'Dapur Bakmie Nusantara',
        category: 'Makanan Berat',
        boothNumber: 'Booth B-04',
        zone: 'Zona B · Selasar Tengah',
        avatar: '/images/galaksi/tenant-bakmie.jpg',
        isOpen: true,
        menuItems: [
            {
                id: 3,
                name: 'Rice Bowl Chicken Teriyaki',
                price: 35000,
                image: '/images/galaksi/menu-ricebowl.jpg',
                note: 'Porsi lengkap · Favorit',
            },
            {
                id: 4,
                name: 'Dimsum Ayam Udang (4 pcs)',
                price: 28000,
                image: '/images/galaksi/menu-dimsum.jpg',
                note: 'Kukus hangat · Saus spesial',
            },
        ],
    },
    {
        id: 3,
        name: 'Kantin Jajanan Anak Saleh',
        category: 'Dessert & Camilan',
        boothNumber: 'Booth C-02',
        zone: 'Zona C · Lobby Timur',
        avatar: '/images/galaksi/promo-bazar.jpg',
        isOpen: true,
        menuItems: [
            {
                id: 5,
                name: 'Es Buah Segar Nusantara',
                price: 18000,
                image: '/images/galaksi/menu-es-buah.jpg',
                note: 'Buah segar · Susu creamy',
            },
            {
                id: 6,
                name: 'Kue Lumpur & Risoles',
                price: 15000,
                image: '/images/galaksi/menu-kue-risoles.jpg',
                note: 'Jajanan hangat keluarga',
            },
        ],
    },
];

const boothList = computed<BoothTenant[]>(() => {
    if (!props.tenants || props.tenants.length === 0) return fallbackBoothList;
    return props.tenants.map((t) => ({
        id: t.id,
        name: t.name,
        category: t.category || 'Kuliner',
        boothNumber: t.booth_number || 'Booth Bazar',
        zone: t.category || 'Area Bazar Utama',
        avatar: t.logo_path || tenantAvatar(t.name),
        isOpen: t.is_open,
        highlight: t.description || undefined,
        menuItems: (t.menu_items || []).map((m) => ({
            id: m.id,
            name: m.name,
            price: m.price,
            image: m.image || menuPhoto(m.name, t.name),
            note: m.description || (m.stock_qty !== null ? `Stok: ${m.stock_qty}` : 'Tersedia di booth'),
            stock_qty: m.stock_qty,
            is_available: m.is_available,
        })),
    }));
});

const categories = computed(() => {
    const set = new Set<string>(['Semua']);
    boothList.value.forEach((b) => set.add(b.category));
    return Array.from(set);
});
const selectedCategory = ref<string>('Semua');
const searchQuery = ref('');

const filteredBooths = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return boothList.value.filter((booth) => {
        const matchCat = selectedCategory.value === 'Semua' || booth.category === selectedCategory.value;
        if (!matchCat) return false;
        if (!q) return true;
        return (
            booth.name.toLowerCase().includes(q) ||
            booth.boothNumber.toLowerCase().includes(q) ||
            booth.menuItems.some((m) => m.name.toLowerCase().includes(q))
        );
    });
});

// Cart State
const cartQty = ref<Record<number, number>>({});

function addMenu(id: number, maxStock: number | null = null) {
    const next = (cartQty.value[id] || 0) + 1;
    if (maxStock !== null && next > maxStock) return;
    cartQty.value[id] = next;
}

function decMenu(id: number) {
    const next = (cartQty.value[id] || 0) - 1;
    if (next <= 0) {
        delete cartQty.value[id];
    } else {
        cartQty.value[id] = next;
    }
}

const allMenuFlat = computed(() =>
    boothList.value.flatMap((b) =>
        b.menuItems.map((m) => ({
            ...m,
            boothName: b.name,
            boothNumber: b.boothNumber,
        })),
    ),
);

const cartLines = computed(() =>
    allMenuFlat.value
        .filter((m) => (cartQty.value[m.id] || 0) > 0)
        .map((m) => ({
            ...m,
            qty: cartQty.value[m.id],
            lineTotal: m.price * cartQty.value[m.id],
        })),
);

const cartTotalQty = computed(() => cartLines.value.reduce((acc, l) => acc + l.qty, 0));
const cartSubtotal = computed(() => cartLines.value.reduce((acc, l) => acc + l.lineTotal, 0));

const page = usePage<{
    auth?: {
        user?: { name: string; email?: string; phone?: string } | null;
        parentFamily?: { parent_name: string; phone?: string } | null;
        buyer?: { name: string; phone: string; portal_token: string } | null;
    };
}>();
const isVisitorLoggedIn = computed(() =>
    Boolean(page.props.auth?.user || page.props.auth?.parentFamily || page.props.auth?.buyer || props.activeBuyer),
);

const buyerName = ref(
    props.activeBuyer?.name || page.props.auth?.buyer?.name || page.props.auth?.parentFamily?.parent_name || page.props.auth?.user?.name || '',
);
const buyerNameError = ref('');
const accountPhone = computed(
    () => props.activeBuyer?.phone || page.props.auth?.buyer?.phone || page.props.auth?.parentFamily?.phone || page.props.auth?.user?.phone || '',
);
const buyerNote = ref('');
const initialVoucher = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('voucher')?.trim().toUpperCase() || '' : '';
const voucherCode = ref(initialVoucher);
const checkoutError = ref('');
const previewOrder = ref<{ orderNo: string; pin: string; total: number; itemsCount: number } | null>(null);

const BAZAR_DRAFT_KEY = 'galaksi_bazar_draft_v1';
const draftReady = ref(false);

function saveBazarDraft() {
    if (typeof window === 'undefined') return;
    try {
        if (Object.keys(cartQty.value).length === 0 && !buyerNote.value.trim() && !voucherCode.value.trim()) {
            window.sessionStorage.removeItem(BAZAR_DRAFT_KEY);
            return;
        }
        window.sessionStorage.setItem(
            BAZAR_DRAFT_KEY,
            JSON.stringify({
                cartQty: cartQty.value,
                buyerNote: buyerNote.value,
                voucherCode: voucherCode.value,
            }),
        );
    } catch {
        // Ignore storage quota errors
    }
}

function clearBazarDraft() {
    if (typeof window === 'undefined') return;
    try {
        window.sessionStorage.removeItem(BAZAR_DRAFT_KEY);
    } catch {
        // Ignore storage errors
    }
}

onMounted(() => {
    try {
        const raw = window.sessionStorage.getItem(BAZAR_DRAFT_KEY);
        if (raw) {
            const parsed = JSON.parse(raw) as {
                cartQty?: Record<string, number>;
                buyerNote?: string;
                voucherCode?: string;
            };
            if (parsed.cartQty && typeof parsed.cartQty === 'object') {
                const validIds = new Set(allMenuFlat.value.map((m) => m.id));
                const restored: Record<number, number> = {};
                Object.entries(parsed.cartQty).forEach(([idStr, qty]) => {
                    const id = Number(idStr);
                    const n = Number(qty);
                    if (validIds.has(id) && Number.isFinite(n) && n > 0) {
                        restored[id] = Math.min(50, Math.floor(n));
                    }
                });
                if (Object.keys(restored).length > 0) {
                    cartQty.value = restored;
                }
            }
            if (typeof parsed.buyerNote === 'string' && parsed.buyerNote && !buyerNote.value) {
                buyerNote.value = parsed.buyerNote;
            }
            if (typeof parsed.voucherCode === 'string' && parsed.voucherCode && !voucherCode.value) {
                voucherCode.value = parsed.voucherCode;
            }
        }
    } catch {
        // Ignore invalid draft JSON
    } finally {
        draftReady.value = true;
    }
});

watch(
    [cartQty, buyerNote, voucherCode],
    () => {
        if (!draftReady.value) return;
        saveBazarDraft();
    },
    { deep: true },
);

watch(buyerName, () => {
    if (buyerNameError.value) buyerNameError.value = '';
    if (checkoutError.value) checkoutError.value = '';
});

watch(isVisitorLoggedIn, (loggedIn) => {
    if (loggedIn && !buyerName.value.trim()) {
        buyerName.value =
            props.activeBuyer?.name ||
            page.props.auth?.buyer?.name ||
            page.props.auth?.parentFamily?.parent_name ||
            page.props.auth?.user?.name ||
            '';
    }
});

const availableVouchers = computed(() => props.vouchers || []);
const runnerFeeAmount = computed(() => (cartSubtotal.value > 0 ? Math.max(0, Number(props.feeSettings?.fb_runner_fee ?? 0)) : 0));
const activeVoucherDiscount = computed(() => {
    const code = voucherCode.value.trim().toUpperCase();
    if (!code || cartSubtotal.value <= 0) return 0;
    const found = availableVouchers.value.find((v) => v.code.toUpperCase() === code);
    const amount = found ? found.amount : 25000;
    return Math.min(cartSubtotal.value + runnerFeeAmount.value, amount);
});
const basePayable = computed(() => Math.max(0, cartSubtotal.value + runnerFeeAmount.value - activeVoucherDiscount.value));
const qrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const qrisFeeAmount = computed(() => (basePayable.value > 0 ? calculateQrisFee(basePayable.value, qrisFeePercent.value) : 0));
const cartPayableTotal = computed(() => basePayable.value + qrisFeeAmount.value);

const checkoutForm = useForm({
    hub_id: 0,
    voucher_code: '',
    name: '',
    phone: '',
    buyer_note: '',
    items: [] as Array<{ menu_item_id: number; qty: number }>,
});

function submitOrder() {
    checkoutError.value = '';
    buyerNameError.value = '';
    if (!isVisitorLoggedIn.value) {
        saveBazarDraft();
        router.visit('/masuk');
        return;
    }
    if (!eventMeta.value.fbSalesOpen) {
        checkoutError.value = 'Pemesanan Bazar F&B sedang ditutup oleh panitia.';
        return;
    }
    if (cartLines.value.length === 0) {
        checkoutError.value = 'Pilih minimal 1 menu bazar terlebih dahulu.';
        return;
    }
    if (buyerName.value.trim().length < 2) {
        buyerNameError.value = 'Nama pemesan wajib diisi minimal 2 huruf.';
        checkoutError.value = 'Mohon isi nama pemesan terlebih dahulu.';
        return;
    }

    checkoutForm.hub_id = mainHub.value.id;
    checkoutForm.voucher_code = voucherCode.value.trim().toUpperCase();
    checkoutForm.name = buyerName.value.trim();
    checkoutForm.phone = accountPhone.value.trim();
    checkoutForm.buyer_note = buyerNote.value.trim();
    checkoutForm.items = cartLines.value.map((l) => ({ menu_item_id: l.id, qty: l.qty }));
    checkoutForm.post('/bazar/checkout', {
        onSuccess: () => clearBazarDraft(),
        onError: (errs) => {
            checkoutError.value = Object.values(errs)[0] || 'Gagal membuat pesanan.';
        },
    });
}
</script>

<template>
    <Head title="Bazar F&amp;B GALAKSI 2027 - SAANS" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-36 pt-4 lg:max-w-[1520px] lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Mobile App Search & Hub Info (< 1024px) -->
        <div class="space-y-3 lg:hidden">
            <div class="no-scrollbar flex items-center gap-2 overflow-x-auto pb-0.5 text-[11px] font-bold">
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-3 py-1 text-[#005E50] ring-1 ring-slate-200/80">
                    <MapPin class="h-3.5 w-3.5 text-[#007B69]" />
                    {{ eventMeta.hubName }}
                </span>
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-3 py-1 text-slate-600 ring-1 ring-slate-200/80">
                    <Clock class="h-3.5 w-3.5 text-[#007B69]" />
                    07.30 – 15.00 WIB
                </span>
            </div>

            <div class="relative flex h-11 items-center gap-2 rounded-2xl border border-slate-200 bg-white px-3.5 focus-within:border-[#007B69]">
                <Search class="h-4 w-4 shrink-0 text-slate-400" />
                <input
                    v-model="searchQuery"
                    type="text"
                    placeholder="Cari nama booth atau menu kuliner..."
                    class="h-full w-full border-0 bg-transparent p-0 text-xs font-medium text-slate-800 placeholder-slate-400 outline-none focus:ring-0"
                />
                <button
                    v-if="searchQuery"
                    type="button"
                    @click="searchQuery = ''"
                    class="cursor-pointer rounded-full p-1 text-slate-400 hover:bg-slate-100"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>

        <!-- Desktop Hero Intro (>= 1024px) -->
        <div class="hidden flex-row items-end justify-between gap-6 border-b border-[#EFECE4] pb-7 lg:flex">
            <div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#C84B31]">
                    {{ cms?.bazar_eyebrow || 'Expo Kuliner GALAKSI' }}
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-4xl font-extrabold tracking-tight">
                    {{ cms?.bazar_heading || 'Bazar F&B & Kuliner' }}
                </h1>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-[#546460]">
                    {{
                        cms?.bazar_subheading ||
                        'Jelajahi booth kuliner keluarga & UMKM SAANS, lalu pesan langsung lewat HP menuju titik pengantaran.'
                    }}
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-2.5">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#EBF6F3] px-3.5 py-1.5 text-xs font-bold text-[#005E50]">
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-[#007B69]" />
                        {{ eventMeta.hubName }} · {{ eventMeta.hubNote }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#60706D]">
                        <Clock class="h-3.5 w-3.5 text-[#007B69]" />
                        Buka 07.30 – 15.00 WIB
                    </span>
                </div>
            </div>

            <!-- Search Booth / Menu -->
            <div class="w-full max-w-sm">
                <div
                    class="flex h-11 items-center gap-2 rounded-full border border-black/[0.08] bg-white px-4 shadow-[0_4px_16px_rgba(16,42,35,0.04)] focus-within:border-[#007B69]/40"
                >
                    <Search class="h-4 w-4 shrink-0 text-[#7A8885]" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari nama booth atau menu..."
                        class="h-full w-full border-0 bg-transparent p-0 text-[13px] font-medium text-[#14201E] placeholder-[#8E9A97] outline-none focus:ring-0"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''"
                        class="cursor-pointer rounded-full p-1 text-[#7D8A87] hover:bg-[#F3F5F4]"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
        </div>

        <!-- Category Filter Pills -->
        <div class="no-scrollbar mt-3.5 flex gap-2 overflow-x-auto pb-1 lg:mt-6">
            <button
                v-for="cat in categories"
                :key="cat"
                type="button"
                @click="selectedCategory = cat"
                :class="[
                    'h-8 shrink-0 cursor-pointer rounded-full px-3.5 text-[11px] font-extrabold transition active:scale-95 lg:h-auto lg:px-4 lg:py-1.5 lg:text-xs',
                    selectedCategory === cat
                        ? 'shadow-xs bg-[#007B69] text-white'
                        : 'border border-slate-200/80 bg-white text-slate-600 lg:border-0 lg:bg-[#F3F5F4] lg:text-[#3F514E] lg:hover:bg-[#E7ECEA]',
                ]"
            >
                {{ cat }}
            </button>
        </div>

        <!-- Main Content Split: Tenant Directory & Order Summary -->
        <div class="mt-4 grid grid-cols-1 gap-5 lg:mt-8 lg:grid-cols-12 lg:gap-12">
            <!-- Left: Tenants & Menu -->
            <div class="space-y-4 lg:col-span-8 lg:space-y-9">
                <div
                    v-if="filteredBooths.length === 0"
                    class="rounded-3xl border border-slate-200/80 bg-white py-12 text-center lg:border-0 lg:bg-transparent"
                >
                    <Store class="mx-auto h-9 w-9 text-[#9AA6A3]" />
                    <div class="mt-2 text-sm font-bold text-[#14201E]">Booth atau menu tidak ditemukan</div>
                    <p class="mt-1 text-xs text-[#6E7C79]">Coba ubah kata kunci pencarian atau pilih kategori Semua.</p>
                </div>

                <div
                    v-for="booth in filteredBooths"
                    :key="booth.id"
                    class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 lg:rounded-none lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none"
                >
                    <!-- Tenant Header -->
                    <div class="flex items-center justify-between gap-3 border-b border-[#EEF1EF] pb-3.5">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <img
                                :src="booth.avatar"
                                :alt="booth.name"
                                class="h-12 w-12 shrink-0 rounded-xl bg-[#F5F4F0] object-cover ring-1 ring-black/[0.06]"
                            />
                            <div class="min-w-0">
                                <div class="truncate text-sm font-extrabold text-[#14201E] sm:text-base">{{ booth.name }}</div>
                                <div class="text-xs font-medium text-[#6E7C79]">{{ booth.boothNumber }} · {{ booth.zone }}</div>
                            </div>
                        </div>

                        <span
                            :class="[
                                'inline-flex shrink-0 items-center gap-1.5 rounded-lg border px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide',
                                booth.isOpen ? 'border-slate-200 bg-slate-50 text-slate-600' : 'border-rose-200 bg-rose-50/70 text-rose-600',
                            ]"
                        >
                            <span :class="['h-1.5 w-1.5 rounded-full', booth.isOpen ? 'bg-emerald-500' : 'bg-rose-500']" />
                            {{ booth.isOpen ? 'Buka' : 'Tutup' }}
                        </span>
                    </div>

                    <!-- Menu Items Indented Cleanly -->
                    <div v-if="booth.menuItems.length > 0" class="divide-y divide-[#F2F4F3] pl-0 sm:pl-16">
                        <div v-for="menu in booth.menuItems" :key="menu.id" class="flex items-center justify-between gap-3 py-3.5 sm:gap-4">
                            <div class="flex min-w-0 items-center gap-3 sm:gap-3.5">
                                <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-[#F5F4F0] ring-1 ring-black/[0.05] sm:h-16 sm:w-16">
                                    <img :src="menu.image" :alt="menu.name" class="h-full w-full object-cover" />
                                </div>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-[#14201E] sm:text-sm">{{ menu.name }}</div>
                                    <div class="mt-0.5 truncate text-[11px] text-[#7D8A87]">{{ menu.note }}</div>
                                    <div class="mt-1 flex items-center gap-2">
                                        <span class="text-xs font-extrabold tabular-nums text-[#006858]">
                                            {{ formatRupiah(menu.price) }}
                                        </span>
                                        <span
                                            v-if="
                                                menu.is_available === false ||
                                                (menu.stock_qty !== null && menu.stock_qty !== undefined && menu.stock_qty <= 0)
                                            "
                                            class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-bold text-rose-600"
                                        >
                                            Habis
                                        </span>
                                        <span
                                            v-else-if="menu.stock_qty !== null && menu.stock_qty !== undefined"
                                            class="text-[10px] font-medium text-[#7D8A87]"
                                        >
                                            · Stok {{ menu.stock_qty }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Stepper -->
                            <div
                                v-if="
                                    booth.isOpen &&
                                    menu.is_available !== false &&
                                    (menu.stock_qty === null || menu.stock_qty === undefined || menu.stock_qty > 0)
                                "
                                class="shrink-0"
                            >
                                <div
                                    v-if="(cartQty[menu.id] || 0) > 0"
                                    class="inline-flex items-center gap-1.5 rounded-full bg-[#F3F5F4] p-1 sm:gap-2"
                                >
                                    <button
                                        type="button"
                                        @click="decMenu(menu.id)"
                                        class="shadow-2xs flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-white text-[#14201E] transition hover:bg-[#007B69] hover:text-white active:scale-95 sm:h-7 sm:w-7"
                                    >
                                        <Minus class="h-3.5 w-3.5" />
                                    </button>
                                    <span class="w-5 text-center text-xs font-extrabold tabular-nums text-[#14201E]">
                                        {{ cartQty[menu.id] }}
                                    </span>
                                    <button
                                        type="button"
                                        :disabled="
                                            menu.stock_qty !== null && menu.stock_qty !== undefined && (cartQty[menu.id] || 0) >= menu.stock_qty
                                        "
                                        @click="addMenu(menu.id, menu.stock_qty ?? null)"
                                        class="shadow-2xs flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-white text-[#14201E] transition hover:bg-[#007B69] hover:text-white active:scale-95 disabled:cursor-not-allowed disabled:opacity-40 sm:h-7 sm:w-7"
                                    >
                                        <Plus class="h-3.5 w-3.5" />
                                    </button>
                                </div>

                                <button
                                    v-else
                                    type="button"
                                    @click="addMenu(menu.id, menu.stock_qty ?? null)"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#EBF6F3] px-3.5 py-2 text-xs font-bold text-[#006858] transition hover:bg-[#007B69] hover:text-white active:scale-95 sm:px-4 sm:py-1.5"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Tambah</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-else class="py-3.5 pl-0 text-xs leading-relaxed text-[#5C6B68] sm:pl-16">
                        {{ booth.highlight }}
                    </div>
                </div>
            </div>

            <!-- Right: Sticky Order Summary -->
            <div id="checkout-bazar" class="scroll-mt-20 lg:col-span-4">
                <div class="rounded-3xl bg-white/95 p-5 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-7 lg:sticky lg:top-24">
                    <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-4">
                        <div>
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                                Pengambilan {{ eventMeta.hubName }}
                            </span>
                            <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">Keranjang Pesanan</h3>
                        </div>
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#EBF6F3] text-[#007B69]">
                            <ShoppingBag class="h-4 w-4" />
                        </span>
                    </div>

                    <!-- Order Confirmation Simulation Result -->
                    <div v-if="previewOrder" class="mt-5 rounded-2xl bg-[#EBF6F3] p-4 ring-1 ring-[#007B69]/20">
                        <div class="flex items-center justify-between">
                            <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-[#005E50]">
                                <CheckCircle2 class="h-4 w-4 text-[#007B69]" />
                                Pesanan Preview Dibuat
                            </span>
                            <button
                                type="button"
                                @click="previewOrder = null"
                                class="cursor-pointer rounded-full p-1 text-[#005E50]/70 hover:bg-black/5"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-3 text-xs">
                            <div>
                                <div class="text-[10px] font-semibold text-[#546460]">Nomor Order</div>
                                <div class="font-mono font-extrabold text-[#14201E]">{{ previewOrder.orderNo }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] font-semibold text-[#546460]">PIN Ambil di Hub</div>
                                <div class="font-mono text-sm font-extrabold text-[#007B69]">{{ previewOrder.pin }}</div>
                            </div>
                        </div>
                        <p class="mt-2.5 text-[11px] leading-relaxed text-[#465552]">
                            Status akan berpindah otomatis dari tenant → runner → siap diambil di <strong>{{ eventMeta.hubName }}</strong
                            >.
                        </p>
                    </div>

                    <!-- Cart Lines -->
                    <div v-if="cartLines.length === 0 && !previewOrder" class="py-8 text-center">
                        <UtensilsCrossed class="mx-auto h-8 w-8 text-[#B5C0BD]" />
                        <p class="mt-2 text-xs font-semibold text-[#60706D]">Belum ada menu dipilih.</p>
                        <p class="mt-0.5 text-[11px] text-[#8E9A97]">Klik tombol <strong>+ Tambah</strong> di menu untuk mencoba pemesanan.</p>
                    </div>

                    <div v-else-if="cartLines.length > 0" class="mt-4 space-y-4">
                        <div class="max-h-56 space-y-2.5 overflow-y-auto pr-1">
                            <div v-for="line in cartLines" :key="line.id" class="flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0">
                                    <div class="truncate font-bold text-[#14201E]">{{ line.qty }}× {{ line.name }}</div>
                                    <div class="text-[10px] text-[#7D8A87]">{{ line.boothNumber }} · {{ line.boothName }}</div>
                                </div>
                                <span class="shrink-0 font-extrabold tabular-nums text-[#14201E]">
                                    {{ formatRupiah(line.lineTotal) }}
                                </span>
                            </div>
                        </div>

                        <form @submit.prevent="submitOrder" novalidate class="space-y-3.5 border-t border-[#F0EFEA] pt-4">
                            <div v-if="isVisitorLoggedIn">
                                <FloatingInput
                                    id="bazar_buyer_name"
                                    v-model="buyerName"
                                    label="Nama Pemesan"
                                    type="text"
                                    autocomplete="name"
                                    :icon="User"
                                    :has-error="Boolean(buyerNameError)"
                                />
                                <InputError class="mt-1 px-1" :message="buyerNameError" />
                            </div>
                            <FloatingInput
                                id="bazar_buyer_note"
                                v-model="buyerNote"
                                label="Catatan Pesanan (Opsional)"
                                type="text"
                                :icon="MessageSquare"
                            />

                            <div class="space-y-2 rounded-2xl bg-[#FDF9EE] p-3.5 ring-1 ring-[#EFE2BD]">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                                        Voucher Bazar VVIP (Rp 25.000)
                                    </span>
                                    <span class="text-[10px] font-semibold text-[#9A6E14]/75">Opsional</span>
                                </div>
                                <div v-if="availableVouchers.length > 0" class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="v in availableVouchers"
                                        :key="v.id"
                                        type="button"
                                        @click="voucherCode = voucherCode.toUpperCase() === v.code ? '' : v.code"
                                        :class="[
                                            'cursor-pointer rounded-full px-2.5 py-1 font-mono text-[10px] font-bold transition',
                                            voucherCode.toUpperCase() === v.code
                                                ? 'bg-[#064E3B] text-[#F2C24E]'
                                                : 'bg-white text-[#9A6E14] ring-1 ring-[#E4D5AA]',
                                        ]"
                                    >
                                        {{ v.code }} · {{ formatRupiah(v.amount) }}
                                    </button>
                                </div>
                                <FloatingInput
                                    id="bazar_voucher_code"
                                    v-model="voucherCode"
                                    label="Kode Voucher VVIP"
                                    type="text"
                                    :icon="Ticket"
                                    input-class="font-mono font-bold uppercase"
                                />
                            </div>

                            <div
                                v-if="checkoutError"
                                class="flex items-center gap-2 rounded-xl bg-[#FFF7ED] px-3 py-2 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                            >
                                <TriangleAlert class="h-3.5 w-3.5 shrink-0 text-[#D97706]" />
                                <span>{{ checkoutError }}</span>
                            </div>

                            <div class="space-y-1 border-t border-[#F0EFEA] pt-4">
                                <div
                                    v-if="activeVoucherDiscount > 0 || runnerFeeAmount > 0 || qrisFeeAmount > 0"
                                    class="flex justify-between text-xs text-[#60706D]"
                                >
                                    <span>Subtotal ({{ cartTotalQty }} item)</span>
                                    <span class="tabular-nums">{{ formatRupiah(cartSubtotal) }}</span>
                                </div>
                                <div v-if="runnerFeeAmount > 0" class="flex justify-between text-xs text-[#60706D]">
                                    <span>Biaya Layanan</span>
                                    <span class="tabular-nums">{{ formatRupiah(runnerFeeAmount) }}</span>
                                </div>
                                <div v-if="activeVoucherDiscount > 0" class="flex justify-between text-xs font-bold text-[#9A6E14]">
                                    <span>Voucher VVIP</span>
                                    <span class="tabular-nums">-{{ formatRupiah(activeVoucherDiscount) }}</span>
                                </div>
                                <div v-if="qrisFeeAmount > 0" class="flex justify-between text-xs text-[#60706D]">
                                    <span>Biaya Transaksi</span>
                                    <span class="tabular-nums">{{ formatRupiah(qrisFeeAmount) }}</span>
                                </div>
                                <div class="flex items-center justify-between border-t border-dashed border-[#E6ECE9] pt-2.5">
                                    <span class="text-xs font-extrabold text-[#14201E]">
                                        {{
                                            activeVoucherDiscount > 0 || runnerFeeAmount > 0 || qrisFeeAmount > 0
                                                ? 'Total Bayar'
                                                : `Subtotal (${cartTotalQty} item)`
                                        }}
                                    </span>
                                    <span class="text-lg font-extrabold tabular-nums text-[var(--galaksi-soft-text)]">
                                        {{ cartPayableTotal === 0 && activeVoucherDiscount > 0 ? 'Rp 0 (Gratis)' : formatRupiah(cartPayableTotal) }}
                                    </span>
                                </div>
                            </div>

                            <button
                                type="submit"
                                :disabled="checkoutForm.processing"
                                class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[var(--galaksi-accent)] px-5 py-3 text-xs font-extrabold text-white shadow-md transition hover:bg-[var(--galaksi-accent-hover)] disabled:opacity-50 sm:text-sm"
                            >
                                <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                                <span>
                                    {{
                                        checkoutForm.processing
                                            ? 'Memproses Pesanan...'
                                            : cartPayableTotal === 0 && activeVoucherDiscount > 0
                                              ? 'Pesan Gratis Pakai Voucher'
                                              : 'Pesan Sekarang'
                                    }}
                                </span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <!-- Mobile Floating Cart Jump Bar -->
        <div
            v-if="cartTotalQty > 0"
            class="pointer-events-none fixed inset-x-0 bottom-[calc(4.4rem+env(safe-area-inset-bottom))] z-30 px-4 lg:hidden"
        >
            <a
                href="#checkout-bazar"
                class="pointer-events-auto mx-auto flex w-full max-w-xl items-center justify-between rounded-2xl border border-[#E6D6A6] bg-[#FDF9EE]/95 px-4 py-2.5 text-[#14201E] shadow-[0_12px_30px_rgba(16,42,35,0.14)] backdrop-blur-md transition active:scale-[0.98]"
            >
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#F2C24E]/25 text-[#9A6E14]">
                        <ShoppingBag class="h-4 w-4" />
                    </span>
                    <div>
                        <div class="text-xs font-extrabold text-[#14201E]">{{ cartTotalQty }} Item di Keranjang</div>
                        <div class="text-[10px] font-medium text-[#6E5438]">Tap untuk lanjut checkout</div>
                    </div>
                </div>
                <span class="shadow-xs rounded-xl bg-[#F2C24E] px-3 py-1 text-xs font-extrabold tabular-nums text-[#052920]">
                    {{ formatRupiah(cartPayableTotal) }} ↓
                </span>
            </a>
        </div>
    </main>
</template>
