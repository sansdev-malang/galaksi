<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { calculateQrisFee, formatRupiah } from '@/lib/galaksiFormat';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    Heart,
    Lock,
    MapPin,
    MessageSquare,
    Minus,
    Plus,
    ReceiptText,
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
        fb_require_checkin?: boolean;
    };
    hubs?: DbHub[];
    tenants?: DbTenant[];
    activeBuyer?: { id: number; name: string; phone: string; portal_token: string } | null;
    vouchers?: Array<{ id: number; code: string; amount: number; ticket_code: string | null; seat_code: string | null }>;
    bazarEligibility?: {
        can_order: boolean;
        require_checkin: boolean;
        sales_open: boolean;
        has_ticket: boolean;
        has_checked_in: boolean;
        reason: string;
        message: string;
    };
    portalHref?: string;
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
    bazarEligibility: () => ({
        can_order: true,
        require_checkin: true,
        sales_open: true,
        has_ticket: true,
        has_checked_in: true,
        reason: 'open',
        message: '',
    }),
    portalHref: '/',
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
    if (!bazarCanOrder.value) return;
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
const bazarCanOrder = computed(() => Boolean(props.bazarEligibility?.can_order ?? eventMeta.value.fbSalesOpen));
const bazarLockCta = computed(() => {
    const reason = props.bazarEligibility?.reason;
    if (reason === 'guest') {
        return { href: '/masuk', label: 'Masuk Akun GALAKSI →' };
    }
    if (reason === 'no_ticket') {
        return { href: '/e-ticket', label: 'Beli / Klaim e-Ticket →' };
    }
    if (reason === 'not_checked_in') {
        return { href: props.portalHref || '/e-ticket', label: 'Buka QR Check-in →' };
    }
    return null;
});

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
const showMobileCartSheet = ref(false);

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

const WISHLIST_STORAGE_KEY = 'galaksi_bazar_wishlist_v1';
const ORDER_HISTORY_STORAGE_KEY = 'galaksi_bazar_recent_orders_v1';

interface LocalOrderHistoryItem {
    id: string;
    createdAt: string;
    hubName: string;
    total: number;
    items: Array<{ name: string; qty: number; price: number }>;
}

const wishlistIds = ref<number[]>([]);
const recentOrders = ref<LocalOrderHistoryItem[]>([]);
const showWishlistModal = ref(false);
const showOrderHistoryModal = ref(false);

const wishlistedItems = computed(() => {
    const idSet = new Set(wishlistIds.value);
    return allMenuFlat.value.filter((m) => idSet.has(m.id));
});

function isWishlisted(menuId: number): boolean {
    return wishlistIds.value.includes(menuId);
}

function toggleWishlist(menuId: number) {
    if (isWishlisted(menuId)) {
        wishlistIds.value = wishlistIds.value.filter((id) => id !== menuId);
    } else {
        wishlistIds.value = [...wishlistIds.value, menuId];
    }
    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(WISHLIST_STORAGE_KEY, JSON.stringify(wishlistIds.value));
        } catch {
            // Ignore storage quota errors
        }
    }
}

function recordLocalOrderHistory() {
    if (typeof window === 'undefined' || cartLines.value.length === 0) return;
    const entry: LocalOrderHistoryItem = {
        id: `ORD-${Date.now().toString(36).toUpperCase()}`,
        createdAt: new Date().toLocaleString('id-ID', {
            day: '2-digit',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        }),
        hubName: mainHub.value.name,
        total: cartPayableTotal.value,
        items: cartLines.value.map((l) => ({ name: l.name, qty: l.qty, price: l.price })),
    };
    recentOrders.value = [entry, ...recentOrders.value].slice(0, 10);
    try {
        window.localStorage.setItem(ORDER_HISTORY_STORAGE_KEY, JSON.stringify(recentOrders.value));
    } catch {
        // Ignore storage quota errors
    }
}

onMounted(() => {
    try {
        const rawWishlist = window.localStorage.getItem(WISHLIST_STORAGE_KEY);
        if (rawWishlist) {
            const parsedWishlist = JSON.parse(rawWishlist);
            if (Array.isArray(parsedWishlist)) {
                wishlistIds.value = parsedWishlist.map((id) => Number(id)).filter((id) => Number.isFinite(id) && id > 0);
            }
        }
        const rawHistory = window.localStorage.getItem(ORDER_HISTORY_STORAGE_KEY);
        if (rawHistory) {
            const parsedHistory = JSON.parse(rawHistory);
            if (Array.isArray(parsedHistory)) {
                recentOrders.value = parsedHistory;
            }
        }
    } catch {
        // Ignore invalid localStorage JSON
    }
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
    if (!bazarCanOrder.value) {
        checkoutError.value = props.bazarEligibility?.message || 'Pemesanan Bazar F&B khusus peserta yang sudah melakukan check-in di gerbang acara.';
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
        onSuccess: () => {
            recordLocalOrderHistory();
            clearBazarDraft();
        },
        onError: (errs) => {
            checkoutError.value = Object.values(errs)[0] || 'Gagal membuat pesanan.';
        },
    });
}
</script>

<template>
    <Head title="Bazar F&amp;B GALAKSI 2027 - SAANS" />

    <main class="relative z-10 mx-auto w-full max-w-xl bg-[#F8F9FB] pb-24 lg:max-w-[1520px] lg:bg-transparent lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Mobile Top Bar (< 1024px): Back, Lokasi, Wishlist & Riwayat Pesanan + Search -->
        <div class="lg:hidden">
            <header
                class="fixed inset-x-0 top-0 z-30 mx-auto max-w-xl border-b border-[#EEDFB4]/70 bg-[#FBF0CE] px-4 pb-3 pt-[max(0.85rem,calc(env(safe-area-inset-top)+0.4rem))]"
            >
                <div class="flex items-center justify-between gap-2.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <Link
                            :href="isVisitorLoggedIn && portalHref ? portalHref : '/'"
                            aria-label="Kembali ke Beranda"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.07)] ring-1 ring-black/[0.05] transition active:scale-95"
                        >
                            <ArrowLeft class="h-5 w-5 stroke-[2.2]" />
                        </Link>

                        <span
                            class="inline-flex min-w-0 items-center gap-1.5 rounded-full bg-white px-3 py-2 text-[12px] font-bold text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.07)] ring-1 ring-black/[0.05]"
                        >
                            <MapPin class="h-3.5 w-3.5 shrink-0 text-[#D96B27]" />
                            <span class="truncate">{{ eventMeta.hubName }}</span>
                        </span>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            @click="showWishlistModal = true"
                            aria-label="Wishlist Menu Bazar"
                            class="relative flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.07)] ring-1 ring-black/[0.05] transition active:scale-95"
                        >
                            <Heart :class="['h-4 w-4', wishlistIds.length > 0 ? 'fill-rose-500 text-rose-500' : 'text-[#475569]']" />
                            <span
                                v-if="wishlistIds.length > 0"
                                class="absolute -right-0.5 -top-0.5 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold tabular-nums text-white"
                            >
                                {{ wishlistIds.length }}
                            </span>
                        </button>

                        <button
                            type="button"
                            @click="showOrderHistoryModal = true"
                            aria-label="Riwayat Pesanan Bazar"
                            class="relative flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.07)] ring-1 ring-black/[0.05] transition active:scale-95"
                        >
                            <ReceiptText class="h-4 w-4 text-[#475569]" />
                            <span
                                v-if="recentOrders.length > 0"
                                class="absolute -right-0.5 -top-0.5 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-[#D96B27] px-1 text-[10px] font-bold tabular-nums text-white"
                            >
                                {{ recentOrders.length }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Search Bar -->
                <div class="mt-2.5">
                    <div
                        class="flex h-11 items-center gap-2.5 rounded-full border border-black/[0.05] bg-white px-4 shadow-[0_3px_14px_rgba(15,23,42,0.04)] transition focus-within:border-[#D96B27]/45 focus-within:ring-2 focus-within:ring-[#FFEFE4]"
                    >
                        <Search class="h-4 w-4 shrink-0 text-[#86919E]" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nama booth atau menu kuliner..."
                            class="h-full w-full border-0 bg-transparent p-0 text-[13px] font-medium text-[#1E242B] placeholder-[#86919E] outline-none focus:ring-0"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            aria-label="Reset pencarian"
                            class="flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </header>
            <div class="h-[calc(116px+env(safe-area-inset-top))]" aria-hidden="true" />
        </div>

        <!-- Desktop Header Bar (>= 1024px) -->
        <div class="hidden flex-row items-center justify-between gap-6 border-b border-slate-200/80 pb-6 lg:flex">
            <div class="flex items-center gap-3">
                <Link
                    :href="isVisitorLoggedIn && portalHref ? portalHref : '/'"
                    aria-label="Kembali ke Beranda"
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.06)] ring-1 ring-black/[0.06] transition hover:bg-slate-50 active:scale-95"
                >
                    <ArrowLeft class="h-5 w-5 stroke-[2.2]" />
                </Link>
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF5EC] px-4 py-2 text-xs font-bold text-[#9A4E16] ring-1 ring-[#D96B27]/15"
                >
                    <MapPin class="h-3.5 w-3.5 shrink-0 text-[#D96B27]" />
                    {{ eventMeta.hubName }} · {{ eventMeta.hubNote }}
                </span>
            </div>

            <div class="flex flex-1 items-center justify-end gap-3">
                <button
                    type="button"
                    @click="showWishlistModal = true"
                    class="inline-flex h-11 cursor-pointer items-center gap-2 rounded-full bg-white px-4 text-xs font-bold text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.06] transition hover:bg-slate-50 active:scale-95"
                >
                    <Heart :class="['h-4 w-4', wishlistIds.length > 0 ? 'fill-rose-500 text-rose-500' : 'text-[#475569]']" />
                    <span>Wishlist</span>
                    <span
                        v-if="wishlistIds.length > 0"
                        class="flex h-5 min-w-[20px] items-center justify-center rounded-full bg-rose-500 px-1.5 text-[10px] font-bold tabular-nums text-white"
                    >
                        {{ wishlistIds.length }}
                    </span>
                </button>

                <button
                    type="button"
                    @click="showOrderHistoryModal = true"
                    class="inline-flex h-11 cursor-pointer items-center gap-2 rounded-full bg-white px-4 text-xs font-bold text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.06] transition hover:bg-slate-50 active:scale-95"
                >
                    <ReceiptText class="h-4 w-4 text-[#D96B27]" />
                    <span>Riwayat Pesanan</span>
                    <span
                        v-if="recentOrders.length > 0"
                        class="flex h-5 min-w-[20px] items-center justify-center rounded-full bg-[#D96B27] px-1.5 text-[10px] font-bold tabular-nums text-white"
                    >
                        {{ recentOrders.length }}
                    </span>
                </button>

                <!-- Search Booth / Menu -->
                <div class="w-full max-w-xs">
                    <div
                        class="flex h-11 items-center gap-2.5 rounded-full border border-black/[0.06] bg-white px-4 shadow-[0_4px_16px_rgba(15,23,42,0.04)] transition focus-within:border-[#D96B27]/50 focus-within:ring-2 focus-within:ring-[#FFEFE4]"
                    >
                        <Search class="h-4 w-4 shrink-0 text-[#86919E]" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nama booth atau menu..."
                            class="h-full w-full border-0 bg-transparent p-0 text-[13.5px] font-medium text-[#1E242B] placeholder-[#86919E] outline-none focus:ring-0"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            aria-label="Reset pencarian"
                            class="flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 hover:bg-slate-200"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Category Filter Pills (matches ETicket tier pills) -->
        <div class="no-scrollbar mt-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:mt-6 lg:px-0">
            <button
                v-for="cat in categories"
                :key="cat"
                type="button"
                @click="selectedCategory = cat"
                :class="[
                    'h-9 shrink-0 cursor-pointer rounded-full px-4 text-[12.5px] font-semibold transition active:scale-95',
                    selectedCategory === cat
                        ? 'bg-[#1E242B] text-white shadow-[0_4px_12px_rgba(30,36,43,0.16)]'
                        : 'bg-white text-[#5F6B7A] ring-1 ring-black/[0.06] hover:bg-slate-50',
                ]"
            >
                {{ cat }}
            </button>
        </div>

        <!-- Main Content Split: Tenant Directory & Order Summary -->
        <div class="mt-4 grid grid-cols-1 gap-5 px-4 lg:mt-8 lg:grid-cols-12 lg:gap-10 lg:px-0">
            <!-- Left: Tenants & Menu -->
            <div class="space-y-4 lg:col-span-8 lg:space-y-6">
                <div
                    v-if="filteredBooths.length === 0"
                    class="rounded-[24px] border border-slate-200/75 bg-white py-12 text-center shadow-[0_4px_20px_rgba(15,23,42,0.04)]"
                >
                    <Store class="mx-auto h-9 w-9 text-slate-300" />
                    <div class="mt-2.5 text-[15px] font-bold text-[#1E242B]">Booth atau menu tidak ditemukan</div>
                    <p class="mt-1 text-xs text-[#64748B]">Coba ubah kata kunci pencarian atau pilih kategori Semua.</p>
                </div>

                <div
                    v-for="booth in filteredBooths"
                    :key="booth.id"
                    class="rounded-[22px] border border-slate-200/75 bg-gradient-to-br from-white via-white to-[#F8FAFC] p-4 shadow-[0_4px_20px_rgba(15,23,42,0.045),0_1px_2px_rgba(15,23,42,0.03)] sm:p-5"
                >
                    <!-- Tenant Header -->
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <img
                                :src="booth.avatar"
                                :alt="booth.name"
                                class="h-12 w-12 shrink-0 rounded-2xl bg-slate-100 object-cover ring-1 ring-black/[0.06]"
                            />
                            <div class="min-w-0">
                                <div class="truncate text-[15px] font-bold tracking-[-0.01em] text-[#1E242B] sm:text-[16px]">
                                    {{ booth.name }}
                                </div>
                                <div class="mt-0.5 text-[12px] font-medium text-[#64748B]">{{ booth.boothNumber }} · {{ booth.zone }}</div>
                            </div>
                        </div>

                        <span
                            :class="[
                                'inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold',
                                booth.isOpen ? 'bg-[#DCF4DD] text-[#236B2F]' : 'bg-[#FBE5E5] text-[#A23535]',
                            ]"
                        >
                            <span :class="['h-1.5 w-1.5 rounded-full', booth.isOpen ? 'bg-[#236B2F]' : 'bg-[#A23535]']" />
                            {{ booth.isOpen ? 'Buka' : 'Tutup' }}
                        </span>
                    </div>

                    <!-- Menu Items -->
                    <div v-if="booth.menuItems.length > 0" class="divide-y divide-slate-100">
                        <div v-for="menu in booth.menuItems" :key="menu.id" class="flex items-center justify-between gap-3 py-3.5 sm:gap-4">
                            <div class="flex min-w-0 items-center gap-3 sm:gap-3.5">
                                <div class="h-16 w-16 shrink-0 overflow-hidden rounded-2xl bg-slate-100 ring-1 ring-black/[0.05]">
                                    <img :src="menu.image" :alt="menu.name" class="h-full w-full object-cover" />
                                </div>
                                <div class="min-w-0">
                                    <div class="truncate text-[14px] font-bold text-[#1E242B]">{{ menu.name }}</div>
                                    <div class="mt-0.5 truncate text-[12px] text-[#64748B]">{{ menu.note }}</div>
                                    <div class="mt-1 flex items-center gap-2">
                                        <span class="text-[13.5px] font-bold tabular-nums text-[#D96B27]">
                                            {{ formatRupiah(menu.price) }}
                                        </span>
                                        <span
                                            v-if="
                                                menu.is_available === false ||
                                                (menu.stock_qty !== null && menu.stock_qty !== undefined && menu.stock_qty <= 0)
                                            "
                                            class="rounded-full bg-[#FBE5E5] px-2 py-0.5 text-[10px] font-bold text-[#A23535]"
                                        >
                                            Habis
                                        </span>
                                        <span
                                            v-else-if="menu.stock_qty !== null && menu.stock_qty !== undefined"
                                            class="text-[11px] font-medium text-[#86919E]"
                                        >
                                            · Stok {{ menu.stock_qty }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Wishlist & Stepper -->
                            <div class="flex shrink-0 items-center gap-2">
                                <button
                                    type="button"
                                    @click="toggleWishlist(menu.id)"
                                    :aria-label="isWishlisted(menu.id) ? 'Hapus dari wishlist' : 'Simpan ke wishlist'"
                                    class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-slate-50 text-[#64748B] ring-1 ring-black/[0.05] transition hover:bg-rose-50 active:scale-90"
                                >
                                    <Heart :class="['h-3.5 w-3.5', isWishlisted(menu.id) ? 'fill-rose-500 text-rose-500' : 'text-[#86919E]']" />
                                </button>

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
                                        class="inline-flex items-center gap-1.5 rounded-full bg-white p-1 shadow-sm ring-1 ring-black/[0.06]"
                                    >
                                        <button
                                            type="button"
                                            @click="decMenu(menu.id)"
                                            aria-label="Kurangi"
                                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#F5F6F8] text-[#1E242B] transition hover:bg-slate-200 active:scale-95"
                                        >
                                            <Minus class="h-3.5 w-3.5" />
                                        </button>
                                        <span class="w-5 text-center text-[13px] font-bold tabular-nums text-[#1E242B]">
                                            {{ cartQty[menu.id] }}
                                        </span>
                                        <button
                                            type="button"
                                            :disabled="
                                                menu.stock_qty !== null && menu.stock_qty !== undefined && (cartQty[menu.id] || 0) >= menu.stock_qty
                                            "
                                            @click="addMenu(menu.id, menu.stock_qty ?? null)"
                                            aria-label="Tambah"
                                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#F47B25] text-white transition hover:bg-[#E06A18] active:scale-95 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <Plus class="h-3.5 w-3.5" />
                                        </button>
                                    </div>

                                    <button
                                        v-else-if="bazarCanOrder"
                                        type="button"
                                        @click="addMenu(menu.id, menu.stock_qty ?? null)"
                                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#FFF5EC] px-3.5 py-2 text-[12px] font-bold text-[#D96B27] ring-1 ring-[#D96B27]/20 transition hover:bg-[#F47B25] hover:text-white active:scale-95"
                                    >
                                        <Plus class="h-3.5 w-3.5" />
                                        <span>Tambah</span>
                                    </button>
                                    <span
                                        v-else
                                        title="Pemesanan dibuka setelah check-in di gerbang acara"
                                        class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1.5 text-[11px] font-bold text-slate-400"
                                    >
                                        <Lock class="h-3 w-3" />
                                        <span>Check-in dulu</span>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-else class="py-3.5 text-xs leading-relaxed text-[#64748B]">
                        {{ booth.highlight }}
                    </div>
                </div>
            </div>

            <!-- Right: Sticky Order Summary (Desktop) -->
            <div id="checkout-bazar" class="hidden scroll-mt-20 lg:col-span-4 lg:block">
                <div class="rounded-[24px] border border-slate-200/75 bg-white p-6 shadow-[0_12px_36px_rgba(15,23,42,0.06)] lg:sticky lg:top-24">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                        <div>
                            <span class="text-[10.5px] font-bold uppercase tracking-[0.14em] text-[#D96B27]">
                                Pengambilan {{ eventMeta.hubName }}
                            </span>
                            <h3 class="mt-0.5 text-[17px] font-bold text-[#1E242B]">Keranjang Pesanan</h3>
                        </div>
                        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-[#FFF5EC] text-[#D96B27]">
                            <ShoppingBag class="h-4 w-4" />
                        </span>
                    </div>

                    <!-- Order Confirmation Simulation Result -->
                    <div v-if="previewOrder" class="mt-5 rounded-2xl bg-[#FFF5EC] p-4 ring-1 ring-[#D96B27]/20">
                        <div class="flex items-center justify-between">
                            <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#9A4E16]">
                                <CheckCircle2 class="h-4 w-4 text-[#D96B27]" />
                                Pesanan Preview Dibuat
                            </span>
                            <button
                                type="button"
                                @click="previewOrder = null"
                                class="cursor-pointer rounded-full p-1 text-[#9A4E16]/70 hover:bg-black/5"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-3 text-xs">
                            <div>
                                <div class="text-[10px] font-semibold text-[#64748B]">Nomor Order</div>
                                <div class="font-mono font-bold text-[#1E242B]">{{ previewOrder.orderNo }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] font-semibold text-[#64748B]">PIN Ambil di Hub</div>
                                <div class="font-mono text-sm font-bold text-[#D96B27]">{{ previewOrder.pin }}</div>
                            </div>
                        </div>
                        <p class="mt-2.5 text-[11px] leading-relaxed text-[#5F6B7A]">
                            Status akan berpindah otomatis dari tenant → runner → siap diambil di <strong>{{ eventMeta.hubName }}</strong
                            >.
                        </p>
                    </div>

                    <!-- Locked / Empty Cart States -->
                    <div v-if="!bazarCanOrder && cartLines.length === 0" class="py-8 text-center">
                        <span
                            class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#FFF5EC] text-[#D96B27] ring-1 ring-[#F47B25]/20"
                        >
                            <Lock class="h-5 w-5" />
                        </span>
                        <p class="mt-3 text-[13.5px] font-bold text-[#1E242B]">
                            {{ bazarEligibility.reason === 'sales_closed' ? 'Pemesanan Ditutup' : 'Pemesanan Terkunci Sebelum Check-in' }}
                        </p>
                        <p class="mt-1 text-[12px] leading-relaxed text-[#64748B]">
                            {{ bazarEligibility.message }}
                        </p>
                        <Link
                            v-if="bazarLockCta"
                            :href="bazarLockCta.href"
                            class="mt-4 inline-flex h-10 items-center justify-center rounded-full bg-[#F47B25] px-5 text-xs font-bold text-white shadow-[0_6px_18px_rgba(244,123,37,0.24)] transition hover:bg-[#E06A18]"
                        >
                            {{ bazarLockCta.label }}
                        </Link>
                    </div>

                    <!-- Cart Lines -->
                    <div v-else-if="cartLines.length === 0 && !previewOrder" class="py-10 text-center">
                        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                            <UtensilsCrossed class="h-5 w-5" />
                        </span>
                        <p class="mt-3 text-[13.5px] font-semibold text-[#1E242B]">Belum ada menu dipilih</p>
                        <p class="mt-1 text-[12px] text-[#64748B]">Klik tombol <strong>+ Tambah</strong> di menu untuk mulai memesan.</p>
                    </div>

                    <div v-else-if="cartLines.length > 0" class="mt-4 space-y-4">
                        <div class="max-h-56 space-y-2.5 overflow-y-auto pr-1">
                            <div v-for="line in cartLines" :key="line.id" class="flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0">
                                    <div class="truncate font-bold text-[#1E242B]">{{ line.qty }}× {{ line.name }}</div>
                                    <div class="text-[10.5px] text-[#64748B]">{{ line.boothNumber }} · {{ line.boothName }}</div>
                                </div>
                                <span class="shrink-0 font-bold tabular-nums text-[#1E242B]">
                                    {{ formatRupiah(line.lineTotal) }}
                                </span>
                            </div>
                        </div>

                        <form @submit.prevent="submitOrder" novalidate class="galaksi-auth-orange space-y-3.5 border-t border-slate-100 pt-4">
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

                            <div class="space-y-2 rounded-2xl bg-[#FFF8F1] p-3.5 ring-1 ring-[#F47B25]/20">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-[#9A4E16]">
                                        Voucher Bazar VVIP (Rp 25.000)
                                    </span>
                                    <span class="text-[10px] font-semibold text-[#9A4E16]/75">Opsional</span>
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
                                                ? 'bg-[#1E242B] text-white'
                                                : 'bg-white text-[#9A4E16] ring-1 ring-[#F47B25]/25',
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

                            <div class="space-y-1.5 border-t border-slate-100 pt-4">
                                <div
                                    v-if="activeVoucherDiscount > 0 || runnerFeeAmount > 0 || qrisFeeAmount > 0"
                                    class="flex justify-between text-xs text-[#64748B]"
                                >
                                    <span>Subtotal ({{ cartTotalQty }} item)</span>
                                    <span class="tabular-nums">{{ formatRupiah(cartSubtotal) }}</span>
                                </div>
                                <div v-if="runnerFeeAmount > 0" class="flex justify-between text-xs text-[#64748B]">
                                    <span>Biaya Layanan</span>
                                    <span class="tabular-nums">{{ formatRupiah(runnerFeeAmount) }}</span>
                                </div>
                                <div v-if="activeVoucherDiscount > 0" class="flex justify-between text-xs font-bold text-[#D96B27]">
                                    <span>Voucher VVIP</span>
                                    <span class="tabular-nums">-{{ formatRupiah(activeVoucherDiscount) }}</span>
                                </div>
                                <div v-if="qrisFeeAmount > 0" class="flex justify-between text-xs text-[#64748B]">
                                    <span>Biaya Transaksi</span>
                                    <span class="tabular-nums">{{ formatRupiah(qrisFeeAmount) }}</span>
                                </div>
                                <div class="flex items-center justify-between border-t border-dashed border-slate-200 pt-2.5">
                                    <span class="text-xs font-bold text-[#1E242B]">
                                        {{
                                            activeVoucherDiscount > 0 || runnerFeeAmount > 0 || qrisFeeAmount > 0
                                                ? 'Total Bayar'
                                                : `Subtotal (${cartTotalQty} item)`
                                        }}
                                    </span>
                                    <span class="text-lg font-bold tabular-nums text-[#1E242B]">
                                        {{ cartPayableTotal === 0 && activeVoucherDiscount > 0 ? 'Rp 0 (Gratis)' : formatRupiah(cartPayableTotal) }}
                                    </span>
                                </div>
                            </div>

                            <button
                                type="submit"
                                :disabled="checkoutForm.processing || !bazarCanOrder"
                                class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-5 text-[14.5px] font-bold text-white shadow-[0_8px_22px_rgba(244,123,37,0.28)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <Sparkles class="h-4 w-4" />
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

        <!-- Mobile Floating Cart Bar above bottom navbar -->
        <div v-if="cartTotalQty > 0" class="pointer-events-none fixed inset-x-0 bottom-[max(1rem,env(safe-area-inset-bottom))] z-30 px-4 lg:hidden">
            <button
                type="button"
                @click="showMobileCartSheet = true"
                class="pointer-events-auto mx-auto flex w-full max-w-[396px] cursor-pointer items-center justify-between rounded-full bg-[#F47B25] py-2 pl-3 pr-2 text-white shadow-[0_10px_28px_rgba(244,123,37,0.34)] transition active:scale-[0.98]"
            >
                <span class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-white/20 text-white">
                        <ShoppingBag class="h-4 w-4" />
                    </span>
                    <span class="text-left">
                        <span class="block text-[12.5px] font-bold leading-tight">{{ cartTotalQty }} Item di Keranjang</span>
                        <span class="block text-[10.5px] text-white/85">Ketuk untuk checkout</span>
                    </span>
                </span>
                <span class="rounded-full bg-white px-3.5 py-1.5 text-[12.5px] font-bold tabular-nums text-[#D96B27]">
                    {{ formatRupiah(cartPayableTotal) }}
                </span>
            </button>
        </div>
    </main>

    <!-- Mobile Checkout Bottom Sheet (< 1024px, matches e-Ticket & Auth sheets) -->
    <Teleport to="body">
        <div
            v-if="showMobileCartSheet"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:hidden"
            @click.self="showMobileCartSheet = false"
        >
            <div
                class="galaksi-sheet-enter max-h-[90dvh] w-full max-w-xl overflow-y-auto rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-slate-200" />
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="text-[10.5px] font-bold uppercase tracking-[0.14em] text-[#D96B27]"> Pengambilan {{ eventMeta.hubName }} </span>
                        <h3 class="mt-0.5 text-[18px] font-bold text-[#1E242B]">Keranjang Bazar ({{ cartTotalQty }} Item)</h3>
                    </div>
                    <button
                        type="button"
                        @click="showMobileCartSheet = false"
                        aria-label="Tutup"
                        class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] active:scale-95"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="mt-4 max-h-44 space-y-2 overflow-y-auto rounded-2xl bg-[#F8FAFC] p-3.5 ring-1 ring-slate-200/75">
                    <div v-for="line in cartLines" :key="`mob-sheet-${line.id}`" class="flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="truncate font-bold text-[#1E242B]">{{ line.qty }}× {{ line.name }}</div>
                            <div class="text-[10.5px] text-[#64748B]">{{ line.boothNumber }} · {{ line.boothName }}</div>
                        </div>
                        <span class="shrink-0 font-bold tabular-nums text-[#1E242B]">
                            {{ formatRupiah(line.lineTotal) }}
                        </span>
                    </div>
                </div>

                <form @submit.prevent="submitOrder" novalidate class="galaksi-auth-orange mt-4 space-y-3.5">
                    <div v-if="isVisitorLoggedIn">
                        <FloatingInput
                            id="mob_bazar_buyer_name"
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
                        id="mob_bazar_buyer_note"
                        v-model="buyerNote"
                        label="Catatan Pesanan (Opsional)"
                        type="text"
                        :icon="MessageSquare"
                    />

                    <div class="space-y-2 rounded-2xl bg-[#FFF8F1] p-3.5 ring-1 ring-[#F47B25]/20">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-[#9A4E16]"> Voucher Bazar VVIP (Rp 25.000) </span>
                            <span class="text-[10px] font-semibold text-[#9A4E16]/75">Opsional</span>
                        </div>
                        <div v-if="availableVouchers.length > 0" class="flex flex-wrap gap-1.5">
                            <button
                                v-for="v in availableVouchers"
                                :key="`mob-v-${v.id}`"
                                type="button"
                                @click="voucherCode = voucherCode.toUpperCase() === v.code ? '' : v.code"
                                :class="[
                                    'cursor-pointer rounded-full px-2.5 py-1 font-mono text-[10px] font-bold transition',
                                    voucherCode.toUpperCase() === v.code
                                        ? 'bg-[#1E242B] text-white'
                                        : 'bg-white text-[#9A4E16] ring-1 ring-[#F47B25]/25',
                                ]"
                            >
                                {{ v.code }} · {{ formatRupiah(v.amount) }}
                            </button>
                        </div>
                        <FloatingInput
                            id="mob_bazar_voucher_code"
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

                    <div class="space-y-1.5 border-t border-slate-100 pt-3">
                        <div
                            v-if="activeVoucherDiscount > 0 || runnerFeeAmount > 0 || qrisFeeAmount > 0"
                            class="flex justify-between text-xs text-[#64748B]"
                        >
                            <span>Subtotal ({{ cartTotalQty }} item)</span>
                            <span class="tabular-nums">{{ formatRupiah(cartSubtotal) }}</span>
                        </div>
                        <div v-if="runnerFeeAmount > 0" class="flex justify-between text-xs text-[#64748B]">
                            <span>Biaya Layanan</span>
                            <span class="tabular-nums">{{ formatRupiah(runnerFeeAmount) }}</span>
                        </div>
                        <div v-if="activeVoucherDiscount > 0" class="flex justify-between text-xs font-bold text-[#D96B27]">
                            <span>Voucher VVIP</span>
                            <span class="tabular-nums">-{{ formatRupiah(activeVoucherDiscount) }}</span>
                        </div>
                        <div v-if="qrisFeeAmount > 0" class="flex justify-between text-xs text-[#64748B]">
                            <span>Biaya Transaksi</span>
                            <span class="tabular-nums">{{ formatRupiah(qrisFeeAmount) }}</span>
                        </div>
                        <div class="flex items-center justify-between border-t border-dashed border-slate-200 pt-2.5">
                            <span class="text-xs font-bold text-[#1E242B]">Total Bayar</span>
                            <span class="text-lg font-bold tabular-nums text-[#1E242B]">
                                {{ cartPayableTotal === 0 && activeVoucherDiscount > 0 ? 'Rp 0 (Gratis)' : formatRupiah(cartPayableTotal) }}
                            </span>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="checkoutForm.processing || !bazarCanOrder"
                        class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-5 text-[15px] font-bold text-white shadow-[0_8px_22px_rgba(244,123,37,0.28)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <Sparkles class="h-4 w-4" />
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

        <!-- Wishlist Modal -->
        <div
            v-if="showWishlistModal"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] sm:items-center sm:p-4"
            @click.self="showWishlistModal = false"
        >
            <div
                class="flex max-h-[82dvh] w-full max-w-lg flex-col rounded-t-[28px] bg-white px-5 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-5 shadow-2xl sm:rounded-3xl"
            >
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-rose-50 text-rose-500">
                            <Heart class="h-4 w-4 fill-rose-500" />
                        </span>
                        <div>
                            <h3 class="text-[16px] font-bold text-[#1E242B]">Wishlist Menu</h3>
                            <p class="text-[11.5px] text-[#64748B]">Menu favorit yang Anda simpan</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showWishlistModal = false"
                        class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 hover:bg-slate-200"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="mt-3 flex-1 overflow-y-auto">
                    <div v-if="wishlistedItems.length === 0" class="py-10 text-center">
                        <Heart class="mx-auto h-9 w-9 text-slate-300" />
                        <div class="mt-2.5 text-sm font-bold text-[#1E242B]">Wishlist masih kosong</div>
                        <p class="mt-1 text-xs text-[#64748B]">Ketuk ikon hati pada menu bazar untuk menyimpannya di sini.</p>
                    </div>

                    <div v-else class="divide-y divide-slate-100">
                        <div v-for="item in wishlistedItems" :key="`wish-${item.id}`" class="flex items-center justify-between gap-3 py-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <img :src="item.image" :alt="item.name" class="h-12 w-12 shrink-0 rounded-xl bg-slate-100 object-cover" />
                                <div class="min-w-0">
                                    <div class="truncate text-[13.5px] font-bold text-[#1E242B]">{{ item.name }}</div>
                                    <div class="truncate text-[11.5px] text-[#64748B]">{{ item.boothName }} · {{ item.boothNumber }}</div>
                                    <div class="mt-0.5 text-[12.5px] font-bold tabular-nums text-[#D96B27]">{{ formatRupiah(item.price) }}</div>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="
                                        addMenu(item.id, item.stock_qty ?? null);
                                        showWishlistModal = false;
                                    "
                                    class="cursor-pointer rounded-full bg-[#1F9D5B] px-3 py-1.5 text-[11.5px] font-bold text-white transition active:scale-95"
                                >
                                    + Keranjang
                                </button>
                                <button
                                    type="button"
                                    @click="toggleWishlist(item.id)"
                                    aria-label="Hapus dari wishlist"
                                    class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-rose-50 text-rose-500 transition active:scale-90"
                                >
                                    <X class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Riwayat Pesanan Modal -->
        <div
            v-if="showOrderHistoryModal"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] sm:items-center sm:p-4"
            @click.self="showOrderHistoryModal = false"
        >
            <div
                class="flex max-h-[82dvh] w-full max-w-lg flex-col rounded-t-[28px] bg-white px-5 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-5 shadow-2xl sm:rounded-3xl"
            >
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#FFF5EC] text-[#D96B27]">
                            <ReceiptText class="h-4 w-4" />
                        </span>
                        <div>
                            <h3 class="text-[16px] font-bold text-[#1E242B]">Riwayat Pesanan</h3>
                            <p class="text-[11.5px] text-[#64748B]">Catatan pesanan bazar terbaru Anda</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showOrderHistoryModal = false"
                        class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 hover:bg-slate-200"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="mt-3 flex-1 overflow-y-auto">
                    <div v-if="recentOrders.length === 0" class="py-8 text-center">
                        <ReceiptText class="mx-auto h-9 w-9 text-slate-300" />
                        <div class="mt-2.5 text-sm font-bold text-[#1E242B]">Belum ada riwayat di perangkat ini</div>
                        <p class="mt-1 text-xs text-[#64748B]">Pesanan yang baru dibuat akan muncul di sini, atau cek status live di portal Anda.</p>
                    </div>

                    <div v-else class="space-y-3 py-1">
                        <div v-for="order in recentOrders" :key="order.id" class="rounded-2xl border border-slate-200/80 bg-[#F8FAFC] p-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-bold text-[#1E242B]">{{ order.id }}</span>
                                <span class="text-[11px] font-medium text-[#64748B]">{{ order.createdAt }}</span>
                            </div>
                            <div class="mt-1 text-[11.5px] font-semibold text-[#D96B27]">{{ order.hubName }}</div>
                            <ul class="mt-2 space-y-1 border-t border-slate-200/70 pt-2 text-xs text-[#475569]">
                                <li v-for="(it, idx) in order.items" :key="`${order.id}-${idx}`" class="flex justify-between gap-2">
                                    <span class="truncate">{{ it.qty }}x {{ it.name }}</span>
                                    <span class="shrink-0 tabular-nums">{{ formatRupiah(it.price * it.qty) }}</span>
                                </li>
                            </ul>
                            <div
                                class="mt-2 flex items-center justify-between border-t border-dashed border-slate-200 pt-2 text-xs font-bold text-[#1E242B]"
                            >
                                <span>Total</span>
                                <span class="tabular-nums">{{ formatRupiah(order.total) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 border-t border-slate-100 pt-3.5">
                    <Link
                        :href="isVisitorLoggedIn && portalHref ? portalHref : '/masuk'"
                        class="flex h-11 w-full items-center justify-center gap-2 rounded-full bg-[#1E242B] px-5 text-[13.5px] font-bold text-white transition active:scale-[0.985]"
                    >
                        <span>{{ isVisitorLoggedIn ? 'Lihat Status Pesanan Live →' : 'Masuk untuk Lihat Status Live →' }}</span>
                    </Link>
                </div>
            </div>
        </div>
    </Teleport>
</template>
