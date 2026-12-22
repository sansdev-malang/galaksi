<script setup lang="ts">
import DigitalTicketPass from '@/components/DigitalTicketPass.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import { calculateQrisFee, formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Calendar,
    Check,
    CheckCircle2,
    Clock,
    Crown,
    KeyRound,
    LoaderCircle,
    MapPin,
    Minus,
    Plus,
    QrCode,
    Search,
    ShoppingBag,
    Sparkles,
    Ticket,
    TriangleAlert,
    UserPlus,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

defineOptions({ layout: PublicLayout });

interface DbTier {
    id: number;
    code: string;
    name: string;
    public_price: number;
    kk_upgrade_price: number;
    min_price: number;
    is_public_purchasable?: boolean;
    quota: number;
    available_quota: number;
    wristband_color: string | null;
    benefits: string[];
}

interface SeatPreview {
    id: number;
    seat_code: string;
    status: 'AVAILABLE' | 'HELD' | 'SOLD';
}

interface DemoBuyerAccount {
    name: string;
    email: string;
}

interface Props {
    initialTab?: 'order' | 'my';
    initialTier?: string;
    initialQuery?: string;
    isParentLoggedIn?: boolean;
    myTickets?: StaticDigitalTicket[];
    searchedTickets?: StaticDigitalTicket[];
    activeCartCount?: number;
    portalUrl?: string | null;
    demoBuyerAccounts?: DemoBuyerAccount[];
    event?: {
        id: number;
        name: string;
        tagline?: string | null;
        venue_name?: string | null;
        ticket_sales_open: boolean;
    };
    tiers?: DbTier[];
    vvipSeatsPreview?: SeatPreview[];
    cms?: {
        organizer_name?: string;
        open_gate_label?: string;
        event_date_label?: string;
        eticket_headline?: string;
        eticket_subheadline?: string;
        tier_notes?: Record<string, string>;
    };
    feeSettings?: { qris_fee_percent: number; fb_runner_fee: number };
}

const props = withDefaults(defineProps<Props>(), {
    initialTab: 'order',
    initialTier: '',
    initialQuery: '',
    isParentLoggedIn: false,
    myTickets: () => [],
    searchedTickets: () => [],
    activeCartCount: 0,
    portalUrl: null,
    demoBuyerAccounts: () => [],
    feeSettings: () => ({ qris_fee_percent: 0.7, fb_runner_fee: 2000 }),
});

interface StaticTier {
    id: number;
    code: 'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP';
    name: string;
    subtitle: string;
    zoneLabel: string;
    price: number;
    parentPrice?: number;
    minPrice?: number;
    isPublicPurchasable: boolean;
    wristbandColor: 'emerald' | 'sky' | 'violet' | 'amber';
    available: number;
    total: number;
    benefits: string[];
}

interface StaticDigitalTicket {
    code: string;
    qrToken?: string | null;
    holderName: string;
    holderPhone: string;
    tierCode: 'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP' | string;
    tierName: string;
    wristbandColor: string | null;
    seatLabel: string;
    gateLabel: string;
    status: 'active' | 'checked_in' | 'pending_payment' | string;
    checkedInAt?: string | null;
    hasVoucher?: boolean;
    voucherCode?: string | null;
    paidAmount: number;
    issuedAt: string;
}

const eventMeta = computed(() => ({
    name: props.event?.name || 'GALAKSI 2027',
    tagline: props.event?.tagline || 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
    organizerName: props.cms?.organizer_name || 'Sekolah Alam Anak Saleh',
    dateLabel: props.cms?.event_date_label || 'Sabtu, 16 Januari 2027',
    openGate: props.cms?.open_gate_label || 'Open Gate 07.30 WIB',
    headline: props.cms?.eticket_headline || 'Pesan & Kelola e-Ticket Anda',
    venueName: props.event?.venue_name || 'Graha Cakrawala UM',
    ticketSalesOpen: props.event?.ticket_sales_open ?? true,
}));

const fallbackTiers: StaticTier[] = [
    {
        id: 1,
        code: 'FESTIVAL',
        name: 'Festival',
        subtitle: 'Tiket Festival terbuka untuk Umum. Wali Murid SAANS sudah otomatis mendapat 2 tiket gratis.',
        zoneLabel: 'Zona Utama Festival',
        price: 50000,
        parentPrice: 0,
        isPublicPurchasable: true,
        wristbandColor: 'emerald',
        available: 597,
        total: 600,
        benefits: ['Bisa Dibeli Umum (Rp50.000/kursi)', 'Wali Murid Otomatis 2 Tiket Gratis', 'Gelang Hijau Zamrud'],
    },
    {
        id: 2,
        code: 'VIP2',
        name: 'VIP 2 (Biru Safir)',
        subtitle: 'Zona Sayap VIP dengan sudut pandang luas ke seluruh panggung utama.',
        zoneLabel: 'Sayap Kanan & Kiri VIP',
        price: 100000,
        parentPrice: 75000,
        isPublicPurchasable: true,
        wristbandColor: 'sky',
        available: 198,
        total: 200,
        benefits: ['Gelang Biru Safir', 'Zona Sayap VIP 2', 'Akses Jalur Masuk VIP'],
    },
    {
        id: 3,
        code: 'VIP1',
        name: 'VIP 1 (Merah Marun)',
        subtitle: 'Barisan Depan VIP menghadap langsung ke pusat pertunjukan.',
        zoneLabel: 'Barisan Depan Sayap & Tengah',
        price: 125000,
        parentPrice: 100000,
        isPublicPurchasable: true,
        wristbandColor: 'violet',
        available: 200,
        total: 200,
        benefits: ['Gelang Merah Marun', 'Posisi Dekat Panggung Utama', 'Prioritas Check-in Gate'],
    },
    {
        id: 4,
        code: 'VVIP',
        name: 'VVIP',
        subtitle: 'Kursi pilihan khusus Wali Murid SAANS langsung di zona terdepan panggung.',
        zoneLabel: 'Zona Tengah Depan Panggung (Khusus Wali Murid)',
        price: 500000,
        minPrice: 500000,
        isPublicPurchasable: false,
        wristbandColor: 'amber',
        available: 104,
        total: 104,
        benefits: ['Khusus Wali Murid SAANS', 'Bonus Voucher Bazar Rp25.000/tiket', 'Akses Lounge & Jamuan Spesial'],
    },
];

const purchasableTiers = computed<StaticTier[]>(() => {
    if (!props.tiers || props.tiers.length === 0) return fallbackTiers;
    return fallbackTiers.map((fb) => {
        const db = props.tiers?.find((t) => t.code === fb.code);
        if (!db) return fb;
        return {
            ...fb,
            id: db.id,
            name: db.name,
            subtitle: props.cms?.tier_notes?.[fb.code] || fb.subtitle,
            price: db.public_price > 0 ? db.public_price : fb.price,
            parentPrice: db.kk_upgrade_price >= 0 ? db.kk_upgrade_price : fb.parentPrice,
            minPrice: db.min_price > 0 ? db.min_price : fb.minPrice,
            isPublicPurchasable: db.is_public_purchasable ?? fb.isPublicPurchasable,
            available: db.available_quota,
            total: db.quota,
            benefits: db.benefits && db.benefits.length > 0 ? db.benefits : fb.benefits,
        };
    });
});

const sampleVvipSeats = computed(() => {
    if (props.vvipSeatsPreview && props.vvipSeatsPreview.length > 0) {
        return props.vvipSeatsPreview.map((s) => s.seat_code);
    }
    return ['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'B1', 'B2', 'B3', 'B4', 'B5', 'B6'];
});

const takenStaticSeats = computed(() => {
    if (props.vvipSeatsPreview && props.vvipSeatsPreview.length > 0) {
        return new Set(props.vvipSeatsPreview.filter((s) => s.status !== 'AVAILABLE').map((s) => s.seat_code));
    }
    return new Set(['A3', 'A4', 'B2']);
});

const activeTab = ref<'order' | 'my'>(props.initialTab);

const hasExplicitInitialTier = props.initialTier === 'FESTIVAL' || props.initialTier === 'VIP1' || props.initialTier === 'VIP2';

const defaultTierCode: 'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP' =
    props.initialTier === 'FESTIVAL' || props.initialTier === 'VIP1' || props.initialTier === 'VVIP' || props.initialTier === 'VIP2'
        ? props.initialTier
        : 'FESTIVAL';

const selectedTierCode = ref<'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP'>(defaultTierCode);

const tierQuantities = ref<Record<string, number>>({
    FESTIVAL: hasExplicitInitialTier && props.initialTier === 'FESTIVAL' ? 1 : 0,
    VIP2: hasExplicitInitialTier && props.initialTier === 'VIP2' ? 1 : 0,
    VIP1: hasExplicitInitialTier && props.initialTier === 'VIP1' ? 1 : 0,
});
const vvipNominal = ref(500000);
const selectedVvipSeats = ref<string[]>(['A1', 'A2']);

function toggleVvipSeat(seat: string) {
    if (takenStaticSeats.value.has(seat)) return;
    if (selectedVvipSeats.value.includes(seat)) {
        selectedVvipSeats.value = selectedVvipSeats.value.filter((s) => s !== seat);
        return;
    }
    if (selectedVvipSeats.value.length >= 2) {
        selectedVvipSeats.value = [selectedVvipSeats.value[1], seat];
        return;
    }
    selectedVvipSeats.value = [...selectedVvipSeats.value, seat];
}

const page = usePage<{
    auth?: {
        user?: { name: string; email?: string; phone?: string } | null;
        parentFamily?: { parent_name: string; kk_number: string } | null;
        buyer?: { name: string; phone: string; email?: string | null; portal_token: string } | null;
    };
}>();

const isVisitorLoggedIn = computed(() => Boolean(page.props.auth?.user || page.props.auth?.parentFamily || page.props.auth?.buyer));
const isParentAuth = computed(() => Boolean(props.isParentLoggedIn || page.props.auth?.parentFamily));
const isGeneralBuyerSession = computed(() => isVisitorLoggedIn.value && !isParentAuth.value);
const waliMuridHref = computed(() => {
    if (isParentAuth.value) return '/parent/dashboard';
    const token = page.props.auth?.buyer?.portal_token;
    if (page.props.auth?.user && token) return `/my/${token}?link_family=1`;
    return '/masuk';
});
const vvipHref = computed(() => (isParentAuth.value ? '/parent/vvip' : waliMuridHref.value));
const visibleTiers = computed(() => (isGeneralBuyerSession.value ? purchasableTiers.value.filter((t) => t.code !== 'VVIP') : purchasableTiers.value));
const selectedTier = computed(() => visibleTiers.value.find((t) => t.code === selectedTierCode.value) ?? visibleTiers.value[0]);

const buyerName = ref(page.props.auth?.buyer?.name || page.props.auth?.parentFamily?.parent_name || page.props.auth?.user?.name || '');
const buyerPhone = ref(page.props.auth?.buyer?.phone || page.props.auth?.user?.phone || '');
const buyerEmail = ref(page.props.auth?.buyer?.email || page.props.auth?.user?.email || '');
const formError = ref('');

const publicCheckoutForm = useForm({
    quantities: {} as Record<number, number>,
    name: '',
    phone: '',
    email: '',
});

const vvipCheckoutForm = useForm({
    tier_id: 0,
    qty: 1,
    donation_amount: 500000,
    name: '',
    phone: '',
    email: '',
});

const isSubmittingOrder = computed(() => publicCheckoutForm.processing || vvipCheckoutForm.processing);

const publicOrderTiers = computed(() => visibleTiers.value.filter((t) => t.isPublicPurchasable && t.code !== 'VVIP'));

const totalTicketQty = computed(() => publicOrderTiers.value.reduce((sum, t) => sum + (tierQuantities.value[t.code] || 0), 0));

const selectedLineItems = computed(() =>
    publicOrderTiers.value
        .map((tier) => ({
            tier,
            qty: tierQuantities.value[tier.code] || 0,
            subtotal: tier.price * (tierQuantities.value[tier.code] || 0),
        }))
        .filter((item) => item.qty > 0),
);

const checkoutQuantitiesPayload = computed<Record<number, number>>(() => {
    const out: Record<number, number> = {};
    for (const item of selectedLineItems.value) {
        out[item.tier.id] = item.qty;
    }
    return out;
});

function selectTierFromCatalog(code: 'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP') {
    selectedTierCode.value = code;
    if (code !== 'VVIP' && totalTicketQty.value === 0) {
        const tier = publicOrderTiers.value.find((t) => t.code === code);
        if (tier && tier.available > 0) {
            tierQuantities.value[code] = 1;
        }
    }
}

function adjustTierQty(code: string, delta: number) {
    formError.value = '';
    const tier = publicOrderTiers.value.find((t) => t.code === code);
    if (!tier) return;
    const current = tierQuantities.value[code] || 0;
    const next = Math.max(0, current + delta);
    if (delta > 0 && totalTicketQty.value >= 5) {
        formError.value = 'Maksimal gabungan 5 tiket dalam 1 transaksi.';
        return;
    }
    if (next > tier.available) {
        formError.value = `Sisa kuota ${tier.name} tinggal ${tier.available} kursi.`;
        return;
    }
    tierQuantities.value[code] = next;
    if (next > 0) {
        selectedTierCode.value = tier.code;
    }
}

const totalAmount = computed(() => {
    if (selectedTier.value.code === 'VVIP') {
        return Math.max(selectedTier.value.minPrice ?? 500000, Number(vvipNominal.value || 0));
    }
    return selectedLineItems.value.reduce((sum, item) => sum + item.subtotal, 0);
});
const qrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const qrisFeeAmount = computed(() => calculateQrisFee(totalAmount.value, qrisFeePercent.value));
const payableAmount = computed(() => totalAmount.value + qrisFeeAmount.value);

const hasSearchQuery = computed(() => props.initialQuery.trim() !== '');

const displayedTickets = computed<StaticDigitalTicket[]>(() => (hasSearchQuery.value ? props.searchedTickets : props.myTickets));

const activeTicketCode = ref<string>((hasSearchQuery.value ? props.searchedTickets[0]?.code : props.myTickets[0]?.code) || '');
const lookupForm = useForm({
    query: props.initialQuery,
});
const searchError = ref('');
const justIssuedMessage = ref('');

watch(
    () => props.initialQuery,
    (val) => {
        lookupForm.query = val || '';
    },
);

watch(
    () => [props.initialQuery, props.searchedTickets, props.myTickets] as const,
    () => {
        const list = hasSearchQuery.value ? props.searchedTickets : props.myTickets;
        if (!list.some((t) => t.code === activeTicketCode.value)) {
            activeTicketCode.value = list[0]?.code || '';
        }
    },
);

const currentTicket = computed<StaticDigitalTicket | null>(
    () => displayedTickets.value.find((t) => t.code === activeTicketCode.value) ?? displayedTickets.value[0] ?? null,
);

// Guest Auth Modal (Login / Register before creating QRIS)
const showAuthModal = ref(false);
const authModalTab = ref<'login' | 'register'>('login');

const modalLoginForm = useForm({
    email: '',
    password: '',
    remember: true,
    intended_role: 'buyer',
    pending_cart: null as { quantities: Record<number, number>; name?: string; phone?: string } | null,
});

const modalRegisterForm = useForm({
    name: '',
    phone: '',
    email: '',
    password: '',
    password_confirmation: '',
    pending_cart: null as { quantities: Record<number, number>; name?: string; phone?: string } | null,
});

function openGuestAuthModal() {
    formError.value = '';
    if (selectedTier.value.code === 'VVIP') {
        formError.value = 'Kursi VVIP hanya tersedia untuk Wali Murid SAANS melalui Login Wali Murid.';
        return;
    }
    if (totalTicketQty.value < 1) {
        formError.value = 'Pilih minimal 1 tiket (maksimal gabungan 5 tiket).';
        return;
    }
    for (const item of selectedLineItems.value) {
        if (item.tier.available < item.qty) {
            formError.value = `Sisa kuota ${item.tier.name} tinggal ${item.tier.available} kursi.`;
            return;
        }
    }
    if (buyerName.value.trim()) {
        modalRegisterForm.name = buyerName.value.trim();
    }
    if (buyerPhone.value.trim()) {
        modalRegisterForm.phone = buyerPhone.value.trim();
    }
    if (buyerEmail.value.trim()) {
        modalLoginForm.email = buyerEmail.value.trim();
        modalRegisterForm.email = buyerEmail.value.trim();
    }
    showAuthModal.value = true;
}

function submitModalLogin() {
    modalLoginForm.pending_cart = {
        quantities: checkoutQuantitiesPayload.value,
        name: buyerName.value.trim() || undefined,
        phone: buyerPhone.value.trim() || undefined,
    };
    modalLoginForm.post(route('login'), {
        onFinish: () => modalLoginForm.reset('password'),
    });
}

function submitModalRegister() {
    modalRegisterForm.pending_cart = {
        quantities: checkoutQuantitiesPayload.value,
        name: modalRegisterForm.name.trim() || buyerName.value.trim() || undefined,
        phone: modalRegisterForm.phone.trim() || buyerPhone.value.trim() || undefined,
    };
    modalRegisterForm.post(route('register'), {
        onFinish: () => modalRegisterForm.reset('password', 'password_confirmation'),
    });
}

function saveToCart() {
    formError.value = '';
    if (!isVisitorLoggedIn.value) {
        openGuestAuthModal();
        return;
    }
    if (totalTicketQty.value < 1) {
        formError.value = 'Pilih minimal 1 tiket (maksimal gabungan 5 tiket).';
        return;
    }
    publicCheckoutForm.quantities = checkoutQuantitiesPayload.value;
    publicCheckoutForm.name = buyerName.value.trim();
    publicCheckoutForm.phone = buyerPhone.value.trim();
    publicCheckoutForm.email = buyerEmail.value.trim();
    publicCheckoutForm.post('/tickets/public/cart', {
        onError: (errs) => {
            formError.value = Object.values(errs)[0] || 'Gagal menyimpan tiket ke keranjang.';
        },
    });
}

function submitRealOrder() {
    formError.value = '';
    if (!isVisitorLoggedIn.value) {
        openGuestAuthModal();
        return;
    }
    if (totalTicketQty.value < 1) {
        formError.value = 'Pilih minimal 1 tiket (maksimal gabungan 5 tiket).';
        return;
    }
    if (buyerName.value.trim().length < 2) {
        formError.value = 'Mohon lengkapi nama pemegang e-Ticket.';
        return;
    }
    if (buyerPhone.value.trim().length < 9) {
        formError.value = 'Mohon masukkan nomor telepon aktif minimal 9 digit.';
        return;
    }

    publicCheckoutForm.quantities = checkoutQuantitiesPayload.value;
    publicCheckoutForm.name = buyerName.value.trim();
    publicCheckoutForm.phone = buyerPhone.value.trim();
    publicCheckoutForm.email = buyerEmail.value.trim();
    publicCheckoutForm.post('/tickets/public/checkout', {
        onError: (errs) => {
            formError.value = Object.values(errs)[0] || 'Gagal memproses checkout tiket.';
        },
    });
}

function submitLookup() {
    searchError.value = '';
    const q = lookupForm.query.trim();
    if (!q) {
        searchError.value = 'Silakan masukkan kode e-Ticket atau nomor HP.';
        return;
    }
    router.get('/e-ticket', { tab: 'my', q }, { preserveState: true, preserveScroll: true });
}

function clearLookup() {
    searchError.value = '';
    lookupForm.query = '';
    lookupForm.clearErrors();
    if (hasSearchQuery.value) {
        router.get('/e-ticket', { tab: 'my' }, { preserveState: true, preserveScroll: true });
    }
}

function normalizeTierColor(color: string | null | undefined): 'emerald' | 'sky' | 'violet' | 'amber' {
    const c = (color || '').toLowerCase();
    if (c === 'sky' || c === 'blue') return 'sky';
    if (c === 'violet' || c === 'maroon' || c === 'purple' || c === 'crimson') return 'violet';
    if (c === 'amber' || c === 'gold') return 'amber';
    return 'emerald';
}

function tierDotColor(color: string | null | undefined): string {
    switch (normalizeTierColor(color)) {
        case 'sky':
            return 'bg-[#155E95]';
        case 'violet':
            return 'bg-[#B91C1C]';
        case 'amber':
            return 'bg-[#D4A024]';
        default:
            return 'bg-[#007B69]';
    }
}

const showMobileCheckoutSheet = ref(false);
const showMobileTicketSheet = ref(props.initialTab === 'my');
const descExpanded = ref(false);

watch(selectedTierCode, () => {
    descExpanded.value = false;
    formError.value = '';
});

function shortTierName(tier: StaticTier): string {
    if (tier.code === 'FESTIVAL') return 'Tiket Festival';
    if (tier.code === 'VIP2') return 'Tiket VIP 2';
    if (tier.code === 'VIP1') return 'Tiket VIP 1';
    return 'Kursi VVIP';
}

function shortPillLabel(tier: StaticTier): string {
    if (tier.code === 'FESTIVAL') return 'Festival';
    if (tier.code === 'VIP2') return 'VIP 2';
    if (tier.code === 'VIP1') return 'VIP 1';
    return 'VVIP';
}

function tierHeroStripBg(code: StaticTier['code']): string {
    switch (code) {
        case 'VIP2':
            return 'bg-[#1D3B66]';
        case 'VIP1':
            return 'bg-[#5E1D24]';
        case 'VVIP':
            return 'bg-[#4E3412]';
        default:
            return 'bg-[#4D2A12]';
    }
}

function tierThumbImage(code: StaticTier['code']): string {
    if (code === 'VVIP' || code === 'VIP1') return '/images/nav-acara.jpg';
    return '/images/nav-tiket.jpg';
}

function tierCategoryPill(tier: StaticTier): string {
    if (tier.code === 'VVIP') return 'Wali Murid • Baris Depan';
    if (tier.code === 'VIP1') return 'Tiket Umum • Depan VIP';
    if (tier.code === 'VIP2') return 'Tiket Umum • Sayap VIP';
    return 'Tiket Umum • Zona Utama';
}

function goBackFromTicket() {
    router.visit('/');
}

function handlePrimaryMobileCta() {
    formError.value = '';
    if (selectedTier.value.code === 'VVIP') {
        router.visit(vvipHref.value);
        return;
    }
    if (totalTicketQty.value < 1) {
        const tier = publicOrderTiers.value.find((t) => t.code === selectedTier.value.code);
        if (!tier || tier.available < 1) {
            formError.value = `Maaf, kuota ${selectedTier.value.name} sudah habis.`;
            return;
        }
        tierQuantities.value[tier.code] = 1;
    }
    if (!isVisitorLoggedIn.value) {
        openGuestAuthModal();
        return;
    }
    showMobileCheckoutSheet.value = true;
}

const handleMobileCheckoutClick = handlePrimaryMobileCta;
void handleMobileCheckoutClick;
</script>

<template>
    <Head title="e-Ticket GALAKSI 2027 - SAANS" />

    <main class="relative z-10 mx-auto w-full max-w-xl bg-white lg:max-w-[1520px] lg:bg-transparent lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Desktop Hero Intro & Mode Switcher (>= 1024px) -->
        <div class="hidden flex-row items-end justify-between gap-6 border-b border-[#EFECE4] pb-7 lg:flex">
            <div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]"> Pusat e-Ticket Resmi </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">
                    {{ eventMeta.headline }}
                </h1>
                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs font-medium text-[#546460] sm:text-sm">
                    <span class="inline-flex items-center gap-1.5">
                        <Calendar class="h-3.5 w-3.5 text-[#007B69]" />
                        {{ eventMeta.dateLabel }}
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <Clock class="h-3.5 w-3.5 text-[#007B69]" />
                        {{ eventMeta.openGate }}
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <MapPin class="h-3.5 w-3.5 text-[#007B69]" />
                        {{ eventMeta.venueName }}
                    </span>
                </div>
            </div>

            <!-- Segmented Switcher -->
            <div class="inline-flex w-full rounded-full bg-[#F2F5F4] p-1 ring-1 ring-black/[0.04] sm:w-auto">
                <button
                    type="button"
                    @click="activeTab = 'order'"
                    :class="[
                        'flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-full px-5 py-2 text-xs font-bold transition sm:flex-initial sm:text-[13px]',
                        activeTab === 'order'
                            ? 'bg-white text-[#005E50] shadow-[0_4px_14px_rgba(0,94,80,0.10)]'
                            : 'text-[#5C6B68] hover:text-[#14201E]',
                    ]"
                >
                    <Ticket class="h-4 w-4" />
                    <span>Pesan Tiket</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'my'"
                    :class="[
                        'flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-full px-5 py-2 text-xs font-bold transition sm:flex-initial sm:text-[13px]',
                        activeTab === 'my' ? 'bg-white text-[#005E50] shadow-[0_4px_14px_rgba(0,94,80,0.10)]' : 'text-[#5C6B68] hover:text-[#14201E]',
                    ]"
                >
                    <QrCode class="h-4 w-4" />
                    <span>e-Ticket Saya</span>
                </button>
            </div>
        </div>

        <!-- TAB 1: PESAN TIKET — MOBILE DETAIL VIEW (< 1024px, Wandr-inspired) -->
        <div class="min-h-dvh bg-white pb-28 lg:hidden">
            <!-- Full-Bleed Illustrated Hero -->
            <section class="relative h-[272px] w-full overflow-hidden bg-[#83C2E8] sm:h-[300px]">
                <img
                    src="/images/hero-eticket.jpg"
                    alt="Suasana Gerbang Festival GALAKSI 2027"
                    width="1200"
                    height="675"
                    decoding="sync"
                    fetchpriority="high"
                    class="h-full w-full object-cover object-center"
                />
                <div class="pointer-events-none absolute inset-x-0 top-0 h-16 bg-gradient-to-b from-[#69B1E0]/45 to-transparent" />

                <!-- Floating Top Circular Navigation Button -->
                <div class="absolute inset-x-0 top-0 z-10 flex items-center justify-start px-4 pt-[max(1rem,calc(env(safe-area-inset-top)+0.5rem))]">
                    <Link
                        href="/"
                        aria-label="Kembali ke Beranda"
                        class="flex h-11 w-11 items-center justify-center rounded-full bg-white/95 text-[#1E242B] shadow-[0_6px_18px_rgba(15,23,42,0.14)] backdrop-blur-sm transition active:scale-95"
                    >
                        <ArrowLeft class="h-5 w-5 stroke-[2.2]" />
                    </Link>
                </div>
            </section>

            <!-- Warm Dark Status Bar Strip (matching Wandr "55 min wait | 60 in queue") -->
            <div
                :class="[
                    'relative z-10 -mt-6 flex items-center justify-center gap-4 rounded-t-[26px] px-5 pb-10 pt-3.5 text-[14px] text-white transition-colors duration-200',
                    tierHeroStripBg(selectedTier.code),
                ]"
            >
                <span class="tabular-nums">
                    <strong class="font-bold">{{ selectedTier.available }}</strong>
                    <span class="ml-1 text-white/80">sisa kursi</span>
                </span>
                <span class="h-3.5 w-px bg-white/25" aria-hidden="true" />
                <span class="tabular-nums">
                    <strong class="font-bold">{{
                        selectedTier.code === 'VVIP' ? formatRupiah(selectedTier.minPrice ?? 500000) : formatRupiah(selectedTier.price)
                    }}</strong>
                    <span class="ml-1 text-white/80">{{ selectedTier.code === 'VVIP' ? 'min. 2 kursi' : '/ tiket' }}</span>
                </span>
            </div>

            <!-- Main White Rounded-Top Sheet -->
            <div class="relative z-20 -mt-6 rounded-t-[28px] bg-white px-5 pt-5">
                <!-- Title Row with Circular Scenic Illustration + Soft Peach Pill -->
                <div class="flex items-center gap-3.5">
                    <div
                        class="h-[62px] w-[62px] shrink-0 overflow-hidden rounded-full bg-[#EAF4FF] shadow-[0_6px_16px_rgba(30,58,95,0.1)] ring-2 ring-white"
                    >
                        <img
                            :src="tierThumbImage(selectedTier.code)"
                            :alt="shortTierName(selectedTier)"
                            width="62"
                            height="62"
                            class="h-full w-full scale-[1.06] object-cover object-center"
                        />
                    </div>
                    <div class="min-w-0 flex-1">
                        <h1 class="truncate text-[22px] font-bold leading-tight tracking-[-0.02em] text-[#1E242B]">
                            {{ shortTierName(selectedTier) }}
                        </h1>
                        <div class="mt-1.5 inline-flex items-center rounded-full bg-[#FDEEE2] px-3 py-1 text-[12.5px] font-medium text-[#7D4D2B]">
                            {{ tierCategoryPill(selectedTier) }}
                        </div>
                    </div>
                </div>

                <!-- Compact Tier Selector Pills -->
                <div class="no-scrollbar mt-5 flex gap-2 overflow-x-auto pb-0.5">
                    <button
                        v-for="tier in visibleTiers"
                        :key="`pill-tier-${tier.code}`"
                        type="button"
                        @click="selectedTierCode = tier.code"
                        :class="[
                            'relative flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full px-4 py-2 text-[13px] font-semibold transition active:scale-95',
                            selectedTierCode === tier.code
                                ? 'bg-[#1E242B] text-white shadow-sm'
                                : 'bg-[#F3F4F6] text-[#4B5563] hover:bg-[#E5E7EB]',
                        ]"
                    >
                        <span>{{ shortPillLabel(tier) }}</span>
                        <span
                            v-if="tier.code !== 'VVIP' && (tierQuantities[tier.code] || 0) > 0"
                            :class="[
                                'flex h-4 min-w-[16px] items-center justify-center rounded-full px-1 text-[10px] font-bold tabular-nums',
                                selectedTierCode === tier.code ? 'bg-[#F47B25] text-white' : 'bg-[#F47B25]/15 text-[#D96B27]',
                            ]"
                        >
                            {{ tierQuantities[tier.code] }}
                        </span>
                    </button>
                </div>

                <!-- Deskripsi Section -->
                <section class="mt-5">
                    <h2 class="text-[16px] font-bold tracking-[-0.015em] text-[#1E242B]">Deskripsi</h2>
                    <p class="mt-1.5 text-[14px] leading-relaxed text-[#6E7782]">
                        {{ selectedTier.subtitle }}
                        <template v-if="descExpanded">
                            Acara berlangsung {{ eventMeta.dateLabel }} di {{ eventMeta.venueName }}. Setelah pembayaran terkonfirmasi, QR e-Ticket
                            langsung aktif dan dapat ditukarkan menjadi gelang akses saat {{ eventMeta.openGate }}.
                        </template>
                        <button
                            type="button"
                            @click="descExpanded = !descExpanded"
                            class="ml-1 cursor-pointer whitespace-nowrap font-semibold text-[#E87122]"
                        >
                            {{ descExpanded ? 'ringkas' : 'baca selengkapnya...' }}
                        </button>
                    </p>
                </section>

                <!-- Soft Warm Blush Card (matching Wandr "Smart Alerts" card) -->
                <section class="mt-5 rounded-[20px] bg-[#F7F2EE] p-4">
                    <div v-if="selectedTier.code === 'VVIP'" class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-white text-[#D96B27] shadow-sm">
                                <Crown class="h-5 w-5" />
                            </span>
                            <div class="min-w-0">
                                <div class="text-[14.5px] font-bold text-[#1E242B]">Khusus Wali Murid</div>
                                <div class="mt-0.5 text-[12.5px] text-[#6E7782]">Paket 2 kursi &amp; Voucher Bazar Rp25rb</div>
                            </div>
                        </div>
                        <Link
                            :href="vvipHref"
                            class="shrink-0 rounded-full bg-[#1F9D5B] px-4 py-2 text-[12.5px] font-bold text-white transition active:scale-95"
                        >
                            {{ isParentAuth ? 'Pilih Kursi' : 'Klaim' }}
                        </Link>
                    </div>

                    <div v-else class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-white text-[#1E242B] shadow-sm">
                                <Ticket class="h-5 w-5 stroke-[1.9]" />
                            </span>
                            <div class="min-w-0">
                                <div class="text-[14.5px] font-bold text-[#1E242B]">Jumlah Tiket</div>
                                <div class="mt-0.5 text-[12.5px] tabular-nums text-[#6E7782]">
                                    <template v-if="totalTicketQty > 0">
                                        {{ totalTicketQty }} / 5 dipilih • {{ formatRupiah(payableAmount) }}
                                    </template>
                                    <template v-else>Maks. 5 tiket per transaksi</template>
                                </div>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-2 rounded-full bg-white p-1 shadow-sm">
                            <button
                                type="button"
                                @click="adjustTierQty(selectedTier.code, -1)"
                                :disabled="(tierQuantities[selectedTier.code] || 0) <= 0"
                                aria-label="Kurangi jumlah"
                                class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full text-[#1E242B] transition hover:bg-slate-100 active:scale-90 disabled:opacity-35"
                            >
                                <Minus class="h-4 w-4" />
                            </button>
                            <span class="w-5 text-center text-[14px] font-bold tabular-nums text-[#1E242B]">
                                {{ tierQuantities[selectedTier.code] || 0 }}
                            </span>
                            <button
                                type="button"
                                @click="adjustTierQty(selectedTier.code, 1)"
                                :disabled="totalTicketQty >= 5 || (tierQuantities[selectedTier.code] || 0) >= selectedTier.available"
                                aria-label="Tambah jumlah"
                                class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#1F9D5B] text-white transition active:scale-90 disabled:opacity-40"
                            >
                                <Plus class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </section>

                <!-- Inline Error Feedback -->
                <div
                    v-if="formError"
                    class="mt-4 flex items-center justify-between gap-2 rounded-2xl bg-[#FFF2E8] px-4 py-2.5 text-[12.5px] font-semibold text-[#9A4D10]"
                >
                    <div class="flex min-w-0 items-center gap-2">
                        <TriangleAlert class="h-4 w-4 shrink-0 text-[#D97706]" />
                        <span>{{ formError }}</span>
                    </div>
                    <button type="button" @click="formError = ''" class="shrink-0 p-0.5 text-[#9A4D10]">
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <!-- Ketentuan & Fasilitas (matching Wandr "Requirements" list) -->
                <section class="mt-6">
                    <h2 class="text-[16px] font-bold tracking-[-0.015em] text-[#1E242B]">Ketentuan &amp; Fasilitas</h2>
                    <div class="mt-2 divide-y divide-black/[0.06]">
                        <div class="flex items-center gap-3.5 py-3.5 text-[14px]">
                            <Ticket class="h-[19px] w-[19px] shrink-0 text-[#E87122]" />
                            <span class="text-[#5C6570]">Jenis Tiket</span>
                            <span class="text-[#B8BFC7]">•</span>
                            <strong class="font-bold text-[#1E242B]">{{
                                selectedTier.code === 'VVIP' ? 'Paket 2 Kursi' : 'Per Kursi'
                            }}</strong>
                        </div>
                        <div class="flex items-center gap-3.5 py-3.5 text-[14px]">
                            <Sparkles class="h-[19px] w-[19px] shrink-0 text-[#E87122]" />
                            <span class="text-[#5C6570]">Gelang Akses</span>
                            <span class="text-[#B8BFC7]">•</span>
                            <strong class="font-bold text-[#1E242B]">{{ wristbandLabel(selectedTier.wristbandColor) }}</strong>
                        </div>
                        <div class="flex items-center gap-3.5 py-3.5 text-[14px]">
                            <Clock class="h-[19px] w-[19px] shrink-0 text-[#E87122]" />
                            <span class="text-[#5C6570]">Open Gate</span>
                            <span class="text-[#B8BFC7]">•</span>
                            <strong class="font-bold text-[#1E242B]">{{ eventMeta.openGate.replace(/^Open Gate\s*/i, '') }}</strong>
                        </div>
                        <div class="flex items-center gap-3.5 py-3.5 text-[14px]">
                            <MapPin class="h-[19px] w-[19px] shrink-0 text-[#E87122]" />
                            <span class="text-[#5C6570]">Zona</span>
                            <span class="text-[#B8BFC7]">•</span>
                            <strong class="truncate font-bold text-[#1E242B]">{{ selectedTier.zoneLabel }}</strong>
                        </div>
                        <div v-for="b in selectedTier.benefits" :key="`mob-b-${selectedTier.code}-${b}`" class="flex items-center gap-3.5 py-3.5 text-[14px]">
                            <CheckCircle2 class="h-[19px] w-[19px] shrink-0 text-[#1F9D5B]" />
                            <span class="font-medium text-[#2A323D]">{{ b }}</span>
                        </div>
                    </div>
                </section>

                <!-- Subtle Wali Murid Invite -->
                <Link
                    v-if="!isParentAuth && selectedTier.code !== 'VVIP'"
                    :href="waliMuridHref"
                    class="mt-5 flex items-center justify-between gap-3 rounded-[20px] bg-[#FFF6EC] px-4 py-3.5 transition active:scale-[0.985]"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white text-[#D96B27] shadow-sm">
                            <KeyRound class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <div class="text-[13px] font-bold text-[#1E242B]">Wali Murid SAANS?</div>
                            <p class="truncate text-[12px] text-[#6E5C4E]">Gratis 2 tiket Festival &amp; tarif VIP khusus</p>
                        </div>
                    </div>
                    <span class="shrink-0 text-[12.5px] font-bold text-[#E87122]">
                        {{ isVisitorLoggedIn ? 'Tautkan →' : 'Klaim →' }}
                    </span>
                </Link>
            </div>
        </div>

        <!-- TAB 1: PESAN TIKET — DESKTOP EDITORIAL SPLIT (>= 1024px) -->
        <div v-if="activeTab === 'order'" class="mt-8 hidden gap-12 lg:grid lg:grid-cols-12">
            <!-- Left Column: Tier Selection & Auditorium Zone Map -->
            <div class="space-y-9 lg:col-span-7">
                <!-- Pilihan Kategori Kursi -->
                <div>
                    <div class="mb-4 flex items-baseline justify-between">
                        <h2 class="text-xs font-extrabold uppercase tracking-[0.15em] text-[#006858]">Pilih Kategori Kursi</h2>
                        <span class="text-xs font-medium text-[#7D8A87]">Maks. 5 tiket per transaksi</span>
                    </div>

                    <div class="space-y-2.5 sm:space-y-3">
                        <button
                            v-for="tier in visibleTiers"
                            :key="tier.code"
                            type="button"
                            @click="selectTierFromCatalog(tier.code)"
                            :class="[
                                'group flex w-full cursor-pointer flex-col gap-3 rounded-2xl p-4 text-left ring-1 transition active:scale-[0.995] sm:flex-row sm:items-start sm:justify-between sm:gap-4 sm:p-5',
                                selectedTierCode === tier.code
                                    ? 'bg-[#F3FAF8] ring-2 ring-[#007B69]/40'
                                    : 'bg-white/80 ring-black/[0.06] hover:bg-[#FAFBF9]',
                            ]"
                        >
                            <div class="flex min-w-0 items-start gap-3">
                                <span
                                    :class="[
                                        'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border transition',
                                        selectedTierCode === tier.code ? 'border-[#007B69] bg-[#007B69] text-white' : 'border-[#CBD4D1] bg-white',
                                    ]"
                                >
                                    <Check v-if="selectedTierCode === tier.code" class="h-3 w-3 stroke-[3]" />
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center justify-between gap-2 sm:justify-start">
                                        <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                            <span :class="['h-2.5 w-2.5 shrink-0 rounded-full', tierDotColor(tier.wristbandColor)]" />
                                            <span class="text-sm font-extrabold text-[#14201E] sm:text-base">
                                                {{ tier.name }}
                                            </span>
                                            <Crown v-if="tier.code === 'VVIP'" class="h-3.5 w-3.5 text-[#D4A024]" />
                                            <span
                                                v-if="tier.code === 'VVIP'"
                                                class="rounded-full bg-[#FCF2DC] px-2 py-0.5 text-[10px] font-extrabold text-[#9A6E14]"
                                            >
                                                Khusus Wali Murid
                                            </span>
                                        </div>

                                        <span class="text-[11px] font-semibold text-[#7D8A87]">Sisa {{ tier.available }} kursi</span>
                                    </div>
                                    <p class="mt-1 text-xs leading-relaxed text-[#546460]">
                                        {{ tier.subtitle }}
                                    </p>
                                    <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[11px] font-semibold text-[#006858]">
                                        <span v-for="b in tier.benefits" :key="b" class="inline-flex items-center gap-1">
                                            <CheckCircle2 class="h-3 w-3 shrink-0" />
                                            {{ b }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="flex items-baseline justify-between border-t border-black/[0.05] pl-8 pt-2.5 sm:block sm:shrink-0 sm:border-t-0 sm:pl-0 sm:pt-0 sm:text-right"
                            >
                                <div class="text-[11px] text-[#7D8A87] sm:hidden">
                                    {{
                                        tier.code === 'VVIP'
                                            ? 'paket 2 kursi · Wali Murid'
                                            : tier.code === 'FESTIVAL'
                                              ? 'Umum · 2 Gratis Wali Murid'
                                              : 'per kursi'
                                    }}
                                </div>
                                <div>
                                    <div v-if="tier.code === 'VVIP'" class="text-sm font-extrabold tabular-nums text-[#9A6E14] sm:text-base">
                                        Min. {{ formatRupiah(tier.minPrice ?? 500000) }}
                                    </div>
                                    <div v-else class="text-sm font-extrabold tabular-nums text-[#14201E] sm:text-base">
                                        {{ formatRupiah(tier.price) }}
                                    </div>
                                    <div class="hidden text-[11px] text-[#7D8A87] sm:block">
                                        {{
                                            tier.code === 'VVIP'
                                                ? 'paket 2 kursi · Wali Murid'
                                                : tier.code === 'FESTIVAL'
                                                  ? 'Umum · 2 Gratis Wali Murid'
                                                  : 'per kursi'
                                        }}
                                    </div>
                                </div>
                            </div>
                        </button>
                    </div>

                    <!-- Wali Murid Subtle Info Strip -->
                    <div
                        v-if="!isParentAuth"
                        class="mt-4 flex flex-col justify-between gap-3 rounded-2xl bg-[#FAF8F1] px-4 py-3.5 ring-1 ring-[#EAE3CE] sm:flex-row sm:items-center sm:px-5"
                    >
                        <div class="flex items-start gap-3">
                            <KeyRound class="mt-0.5 h-4 w-4 shrink-0 text-[#9A6E14]" />
                            <div class="text-xs leading-relaxed text-[#465552]">
                                <strong class="text-[#14201E]">Wali Murid SAANS?</strong> Otomatis mendapat 2 tiket Festival gratis, tarif khusus VIP
                                2 (Rp 75.000) &amp; VIP 1 (Rp 100.000), serta hak pesan Kursi VVIP melalui akun Anda.
                            </div>
                        </div>
                        <Link
                            :href="waliMuridHref"
                            class="inline-flex w-fit shrink-0 items-center rounded-full bg-[#007B69] px-4 py-1.5 text-[11px] font-bold text-white transition hover:bg-[#006153]"
                        >
                            {{ isVisitorLoggedIn ? 'Tautkan Data Siswa' : 'Masuk / Klaim' }}
                        </Link>
                    </div>
                </div>

                <!-- Peta Pilih 2 Kursi VVIP (Khusus saat kategori VVIP dipilih) -->
                <div v-if="selectedTierCode === 'VVIP'" class="rounded-3xl bg-[#FAFBF9] p-5 ring-1 ring-black/[0.04] sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-xs font-extrabold uppercase tracking-[0.15em] text-[#006858]">Pilih 2 Kursi VVIP (Preview Denah)</h2>
                            <p class="mt-0.5 text-xs text-[#60706D]">Klik 2 kursi pilihan Anda di baris terdepan panggung.</p>
                        </div>
                        <Link href="/parent/vvip" class="text-[11px] font-bold text-[#007B69] hover:underline"> Buka Seat Map Lengkap → </Link>
                    </div>

                    <div class="mt-5 space-y-2.5">
                        <div
                            class="shadow-xs mx-auto max-w-md rounded-b-2xl bg-gradient-to-b from-[#064E3B] to-[#007B69] py-2 text-center text-[11px] font-extrabold uppercase tracking-[0.28em] text-[#F2C24E]"
                        >
                            Panggung Utama GALAKSI 2027
                        </div>

                        <div class="pt-3">
                            <div class="mx-auto grid max-w-md grid-cols-6 gap-2">
                                <button
                                    v-for="seat in sampleVvipSeats"
                                    :key="seat"
                                    type="button"
                                    :disabled="takenStaticSeats.has(seat)"
                                    @click="toggleVvipSeat(seat)"
                                    :class="[
                                        'flex h-10 cursor-pointer items-center justify-center rounded-xl text-xs font-extrabold transition',
                                        takenStaticSeats.has(seat)
                                            ? 'cursor-not-allowed bg-[#EAECEB] text-[#A2ADA9]'
                                            : selectedVvipSeats.includes(seat)
                                              ? 'bg-[#D4A024] text-[#14201E] shadow-sm ring-2 ring-[#B57710]'
                                              : 'bg-white text-[#14201E] ring-1 ring-[#D7E2DE] hover:bg-[#FCF6E4] hover:ring-[#D4A024]',
                                    ]"
                                >
                                    {{ seat }}
                                </button>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-center gap-4 text-[11px] font-semibold text-[#60706D]">
                                <span class="inline-flex items-center gap-1.5"
                                    ><span class="h-3 w-3 rounded bg-white ring-1 ring-[#D7E2DE]" /> Tersedia</span
                                >
                                <span class="inline-flex items-center gap-1.5"
                                    ><span class="h-3 w-3 rounded bg-[#D4A024]" /> Dipilih ({{ selectedVvipSeats.join(', ') || '-' }})</span
                                >
                                <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-[#EAECEB]" /> Terisi</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Sticky Checkout Summary OR VVIP Parent-Only Gate -->
            <div id="ticket-checkout-card" class="lg:col-span-5">
                <div
                    v-if="selectedTier.code === 'VVIP'"
                    class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-7 lg:sticky lg:top-24"
                >
                    <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-4">
                        <div>
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]"> Khusus Wali Murid SAANS </span>
                            <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">
                                {{ selectedTier.name }}
                            </h3>
                        </div>
                        <span class="rounded-full bg-[#FCF2DC] px-3 py-1 text-[11px] font-bold text-[#9A6E14]">
                            {{ wristbandLabel(selectedTier.wristbandColor) }}
                        </span>
                    </div>

                    <div class="mt-5 space-y-4">
                        <div class="rounded-2xl bg-[#FDF9EE] p-4 ring-1 ring-[#EFE2BD]">
                            <div class="flex items-start gap-3">
                                <Crown class="mt-0.5 h-5 w-5 shrink-0 text-[#B87D14]" />
                                <div class="text-xs leading-relaxed text-[#4E4226]">
                                    <p class="font-bold text-[#14201E]">Kursi VVIP hanya tersedia untuk Wali Murid SAANS.</p>
                                    <p class="mt-1">
                                        Sekali transaksi langsung mendapat <strong>2 tiket (pilih 2 kursi VVIP)</strong> dengan nominal total minimal
                                        <strong>{{ formatRupiah(selectedTier.minPrice ?? 500000) }}</strong> melalui Cinema Seat Map setelah menautkan
                                        data siswa Wali Murid. Bonus <strong>2× Voucher Bazar Rp 25.000</strong>.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-baseline justify-between border-t border-[#F0EFEA] pt-4 text-xs">
                            <span class="font-medium text-[#60706D]">Sisa Kursi VVIP</span>
                            <span class="font-extrabold tabular-nums text-[#9A6E14]"
                                >{{ selectedTier.available }} / {{ selectedTier.total }} kursi</span
                            >
                        </div>

                        <Link
                            :href="vvipHref"
                            class="flex w-full items-center justify-center gap-2 rounded-full bg-[#007B69] px-6 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.22)] transition hover:bg-[#006153]"
                        >
                            <KeyRound class="h-4 w-4" />
                            <span>{{
                                isParentAuth
                                    ? 'Pilih 2 Kursi VVIP Sekarang →'
                                    : isVisitorLoggedIn
                                      ? 'Tautkan Data Wali Murid untuk VVIP →'
                                      : 'Masuk untuk Pesan Kursi VVIP →'
                            }}</span>
                        </Link>
                    </div>
                </div>

                <form
                    v-else
                    @submit.prevent="submitRealOrder"
                    class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-7 lg:sticky lg:top-24"
                >
                    <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-4">
                        <div>
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]"> Ringkasan Pesanan </span>
                            <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">Pilih Jumlah per Kelas</h3>
                        </div>
                        <span class="rounded-full bg-[#E6F4F1] px-3 py-1 text-[11px] font-extrabold tabular-nums text-[#006858]">
                            {{ totalTicketQty }} / 5 Tiket
                        </span>
                    </div>

                    <!-- Multi-tier Quantity Stepper (combine Festival + VIP 2 + VIP 1 up to 5 tickets) -->
                    <div class="mt-4 space-y-2.5">
                        <div
                            v-for="tier in publicOrderTiers"
                            :key="tier.code"
                            :class="[
                                'flex items-center justify-between gap-3 rounded-2xl p-3 ring-1 transition',
                                (tierQuantities[tier.code] || 0) > 0 ? 'bg-[#F3FAF8] ring-[#007B69]/30' : 'bg-[#FAFBF9] ring-black/[0.05]',
                            ]"
                        >
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span :class="['h-2 w-2 shrink-0 rounded-full', tierDotColor(tier.wristbandColor)]" />
                                    <span class="truncate text-xs font-extrabold text-[#14201E]">{{ tier.name }}</span>
                                </div>
                                <div class="mt-0.5 text-[11px] font-semibold text-[#60706D]">
                                    {{ formatRupiah(tier.price) }} · Sisa {{ tier.available }} kursi
                                </div>
                            </div>

                            <div class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white p-1 ring-1 ring-black/[0.06]">
                                <button
                                    type="button"
                                    @click="adjustTierQty(tier.code, -1)"
                                    :disabled="(tierQuantities[tier.code] || 0) <= 0"
                                    class="flex h-7 w-7 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-[#14201E] transition hover:bg-[#007B69] hover:text-white disabled:opacity-35"
                                >
                                    <Minus class="h-3 w-3" />
                                </button>
                                <span class="w-6 text-center text-xs font-extrabold tabular-nums text-[#14201E]">
                                    {{ tierQuantities[tier.code] || 0 }}
                                </span>
                                <button
                                    type="button"
                                    @click="adjustTierQty(tier.code, 1)"
                                    :disabled="totalTicketQty >= 5 || (tierQuantities[tier.code] || 0) >= tier.available"
                                    class="flex h-7 w-7 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-[#14201E] transition hover:bg-[#007B69] hover:text-white disabled:opacity-35"
                                >
                                    <Plus class="h-3 w-3" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <p class="mt-2.5 text-[11px] text-[#7D8A87]">
                        Anda dapat menggabungkan beberapa kelas (mis. Festival + VIP 1 / VIP 2) hingga maksimal 5 tiket per transaksi.
                    </p>

                    <!-- Pemesan Form (hanya tampil setelah login; tamu memakai data akun saat login/daftar) -->
                    <div v-if="isVisitorLoggedIn" class="mt-5 space-y-3 border-t border-[#F0EFEA] pt-5">
                        <div>
                            <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nama Pemegang e-Ticket</label>
                            <input
                                v-model="buyerName"
                                type="text"
                                placeholder="Nama lengkap Anda"
                                class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                            />
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nomor Telepon</label>
                                <input
                                    v-model="buyerPhone"
                                    type="tel"
                                    placeholder="0812xxxxxxxx"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Email (Opsional)</label>
                                <input
                                    v-model="buyerEmail"
                                    type="email"
                                    placeholder="email@contoh.com"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                />
                            </div>
                        </div>
                    </div>

                    <div v-if="isParentAuth" class="mt-4 rounded-2xl bg-[#EBF6F3] p-3.5 text-xs ring-1 ring-[#007B69]/20">
                        <div class="font-extrabold text-[#005E50]">Akun Wali Murid SAANS Terdeteksi</div>
                        <p class="mt-0.5 text-[#546460]">
                            Anda punya hak <strong>2 tiket Festival gratis</strong> dan akses Kursi VVIP di Dashboard Wali Murid.
                        </p>
                        <Link
                            href="/parent/dashboard"
                            class="mt-2 inline-flex rounded-full bg-[#064E3B] px-3.5 py-1.5 text-[11px] font-bold text-[#F2C24E]"
                        >
                            Buka Dashboard Klaim &amp; VVIP →
                        </Link>
                    </div>

                    <div
                        v-if="formError"
                        class="mt-4 flex items-center gap-2 rounded-xl bg-[#FFF7ED] px-3.5 py-2.5 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                    >
                        <TriangleAlert class="h-4 w-4 shrink-0 text-[#D97706]" />
                        <span>{{ formError }}</span>
                    </div>

                    <div class="mt-6 space-y-2 border-t border-[#F0EFEA] pt-5">
                        <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-xs text-[#60706D]">
                            <span>Harga Tiket</span>
                            <span class="font-semibold tabular-nums text-[#14201E]">{{ formatRupiah(totalAmount) }}</span>
                        </div>
                        <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-xs text-[#60706D]">
                            <span>Biaya Layanan</span>
                            <span class="font-semibold tabular-nums text-[#14201E]">{{ formatRupiah(qrisFeeAmount) }}</span>
                        </div>
                        <div class="flex items-end justify-between pt-1">
                            <div>
                                <div class="text-xs font-medium text-[#60706D]">Total Pembayaran</div>
                                <div class="mt-0.5 text-2xl font-extrabold tabular-nums text-[#005E50]">
                                    {{ formatRupiah(payableAmount) }}
                                </div>
                            </div>
                            <span class="text-[11px] font-bold text-[#7D8A87]">QRIS Instan</span>
                        </div>
                    </div>

                    <button
                        v-if="!isVisitorLoggedIn"
                        type="button"
                        @click="openGuestAuthModal"
                        :disabled="!eventMeta.ticketSalesOpen || totalTicketQty < 1"
                        class="mt-4 flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-6 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                        <span>Lanjut ke Pembayaran →</span>
                    </button>
                    <div v-else class="mt-4 space-y-2.5">
                        <button
                            type="submit"
                            :disabled="!eventMeta.ticketSalesOpen || isSubmittingOrder || totalTicketQty < 1"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-6 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                            <span>{{ isSubmittingOrder ? 'Menyiapkan QRIS...' : 'Lanjut ke Pembayaran QRIS' }}</span>
                        </button>
                        <button
                            type="button"
                            @click="saveToCart"
                            :disabled="!eventMeta.ticketSalesOpen || isSubmittingOrder || totalTicketQty < 1"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#FAF6EC] px-5 py-2.5 text-xs font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] transition hover:bg-[#F5ECD5] disabled:opacity-50"
                        >
                            <ShoppingBag class="h-3.5 w-3.5" />
                            <span>Simpan ke Keranjang (Tahan Kuota 5 Menit)</span>
                        </button>
                    </div>
                    <p class="mt-2.5 text-center text-[11px] text-[#7D8A87]">Setelah pembayaran lunas, QR e-Ticket resmi Anda langsung aktif.</p>
                </form>
            </div>
        </div>

        <!-- TAB 2: E-TICKET SAYA (QR DIGITAL PASS — Desktop View) -->
        <div v-else class="hidden px-4 pb-16 pt-4 lg:mt-8 lg:block lg:px-0 lg:pb-0 lg:pt-0">
            <div class="mx-auto max-w-3xl">
                <!-- Lookup Bar -->
                <form @submit.prevent="submitLookup">
                    <div
                        class="flex h-12 items-center gap-1.5 rounded-full border border-[#DCE5E2] bg-white pl-2 pr-1.5 shadow-[0_8px_24px_rgba(16,42,35,0.06)] transition-all focus-within:border-[#007B69] focus-within:shadow-[0_10px_28px_rgba(0,123,105,0.12)] focus-within:ring-2 focus-within:ring-[#007B69]/15"
                    >
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#EBF6F3] text-[#007B69]">
                            <Search class="h-4 w-4" />
                        </span>
                        <input
                            v-model="lookupForm.query"
                            type="text"
                            @input="searchError = ''"
                            placeholder="Cari kode GLK, No. HP, atau email..."
                            class="h-full min-w-0 flex-1 border-0 bg-transparent px-1.5 text-xs font-semibold text-[#14201E] placeholder-slate-400 outline-none focus:ring-0 sm:text-sm"
                        />
                        <button
                            v-if="hasSearchQuery || lookupForm.query.trim().length > 0 || searchError !== ''"
                            type="button"
                            @click="clearLookup"
                            aria-label="Reset pencarian"
                            class="flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 transition hover:bg-slate-200 hover:text-slate-800 active:scale-90"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="submit"
                            :disabled="lookupForm.processing || lookupForm.query.trim().length === 0"
                            class="shadow-xs flex h-9 shrink-0 cursor-pointer items-center justify-center rounded-full bg-[#007B69] px-4 text-xs font-extrabold text-white transition hover:bg-[#006153] active:scale-95 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400 disabled:shadow-none sm:px-5"
                        >
                            Cari
                        </button>
                    </div>
                </form>

                <div v-if="searchError" class="mt-2.5 flex justify-center">
                    <div
                        class="inline-flex items-center gap-2 rounded-full bg-[#FFF7ED] py-1.5 pl-3.5 pr-2 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                    >
                        <TriangleAlert class="h-3.5 w-3.5 text-[#D97706]" />
                        <span>{{ searchError }}</span>
                        <button type="button" @click="searchError = ''" class="cursor-pointer rounded-full p-0.5 hover:bg-[#FDE6CC]">
                            <X class="h-3 w-3" />
                        </button>
                    </div>
                </div>

                <div
                    v-if="justIssuedMessage"
                    class="mt-4 flex items-center justify-between gap-2 rounded-2xl bg-[#E6F4F1] px-4 py-3 text-xs font-bold text-[#005E50]"
                >
                    <span class="inline-flex items-center gap-2">
                        <CheckCircle2 class="h-4 w-4 text-[#007B69]" />
                        {{ justIssuedMessage }}
                    </span>
                    <button type="button" @click="justIssuedMessage = ''" class="cursor-pointer rounded-full p-1 hover:bg-black/5">
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <!-- Real Ticket Selector -->
                <div v-if="displayedTickets.length > 0" class="mt-5 flex flex-wrap items-center justify-center gap-2">
                    <span class="text-[11px] font-bold text-[#7D8A87]">
                        {{ hasSearchQuery ? 'Hasil Pencarian' : 'Daftar e-Ticket' }} ({{ displayedTickets.length }}):
                    </span>
                    <button
                        v-for="(t, idx) in displayedTickets"
                        :key="t.code"
                        type="button"
                        @click="
                            activeTicketCode = t.code;
                            justIssuedMessage = '';
                        "
                        :class="[
                            'inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3.5 py-1.5 text-[11px] font-bold transition',
                            currentTicket?.code === t.code
                                ? 'shadow-xs bg-[#064E3B] text-[#F2C24E]'
                                : 'bg-[#F3F5F4] text-[#3F514E] hover:bg-[#E8ECEB]',
                        ]"
                    >
                        <span :class="['h-2 w-2 rounded-full', tierDotColor(t.wristbandColor)]" />
                        <span>
                            <template v-if="displayedTickets.length > 1">#{{ idx + 1 }} · </template>
                            {{ t.code }} · {{ t.tierCode }}
                        </span>
                    </button>
                </div>

                <!-- Empty state when no search result / no active tickets -->
                <div
                    v-if="!currentTicket"
                    class="mt-6 rounded-3xl bg-white p-8 text-center shadow-[0_14px_40px_rgba(16,42,35,0.06)] ring-1 ring-black/[0.06]"
                >
                    <Ticket class="mx-auto h-10 w-10 text-[#9AA6A3]" />
                    <div class="mt-2.5 text-base font-extrabold text-[#14201E]">
                        {{
                            hasSearchQuery
                                ? 'e-Ticket Tidak Ditemukan'
                                : isVisitorLoggedIn
                                  ? 'Belum Ada e-Ticket Aktif di Akun Anda'
                                  : 'Masukkan Kode Tiket atau No. HP di Atas'
                        }}
                    </div>
                    <p class="mx-auto mt-1 max-w-md text-xs leading-relaxed text-[#546460]">
                        <template v-if="hasSearchQuery">
                            Tidak ditemukan e-Ticket untuk kata kunci <strong>{{ initialQuery }}</strong
                            >. Periksa kembali kode tiket atau nomor HP Anda.
                        </template>
                        <template v-else-if="!isVisitorLoggedIn">
                            Cari e-Ticket Anda langsung tanpa perlu login menggunakan kode tiket (<span class="font-mono font-bold">GLK-...</span>),
                            No. HP, email, atau nomor order.
                        </template>
                        <template v-else-if="activeCartCount > 0">
                            Anda memiliki <strong>{{ activeCartCount }} keranjang tiket</strong> yang menunggu checkout di Home Portal.
                        </template>
                        <template v-else>
                            Pesan tiket Festival, VIP 2, atau VIP 1 di tab Pesan Tiket agar QR Gate Pass muncul otomatis di sini.
                        </template>
                    </p>
                    <div class="mt-4 flex flex-wrap justify-center gap-2.5">
                        <button
                            v-if="hasSearchQuery"
                            type="button"
                            @click="clearLookup"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#F3F5F4] px-5 py-2.5 text-xs font-bold text-[#2E3C39] transition hover:bg-[#E7ECEA]"
                        >
                            Reset Pencarian
                        </button>
                        <Link
                            v-else-if="isVisitorLoggedIn && activeCartCount > 0 && portalUrl"
                            :href="portalUrl"
                            class="shadow-xs inline-flex items-center gap-1.5 rounded-full bg-[#064E3B] px-5 py-2.5 text-xs font-extrabold text-[#F2C24E]"
                        >
                            <ShoppingBag class="h-3.5 w-3.5" />
                            <span>Buka Keranjang di Portal →</span>
                        </Link>
                        <button
                            type="button"
                            @click="activeTab = 'order'"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#007B69] px-5 py-2.5 text-xs font-extrabold text-white transition hover:bg-[#006153]"
                        >
                            <Ticket class="h-3.5 w-3.5 text-[#F2C24E]" />
                            <span>Pesan Tiket Sekarang</span>
                        </button>
                    </div>
                </div>

                <!-- Refined Boarding-Pass Style Digital Ticket -->
                <DigitalTicketPass
                    v-if="currentTicket"
                    class="mt-6"
                    :ticket-code="currentTicket.code"
                    :qr-token="currentTicket.qrToken"
                    :holder-name="currentTicket.holderName"
                    :tier-code="currentTicket.tierCode"
                    :tier-name="currentTicket.tierName"
                    :wristband-color="currentTicket.wristbandColor"
                    :seat-label="currentTicket.seatLabel"
                    :gate-label="currentTicket.gateLabel"
                    :status="currentTicket.status"
                    :checked-in-at="currentTicket.checkedInAt"
                    :paid-amount="currentTicket.paidAmount"
                    :purchased-at="currentTicket.issuedAt"
                    :event-name="eventMeta.name"
                    :event-date-label="eventMeta.dateLabel"
                    :open-gate-label="eventMeta.openGate"
                    :venue-name="eventMeta.venueName"
                    :show-vvip-voucher-note="currentTicket.tierCode === 'VVIP'"
                >
                    <template #footer-links>
                        <Link v-if="portalUrl && !hasSearchQuery" :href="portalUrl" class="font-extrabold text-[#9A6E14] transition hover:underline">
                            Kelola di Home Portal →
                        </Link>
                        <Link href="/bazar" class="font-extrabold text-[#007B69] transition hover:text-[#005E50] hover:underline">
                            Pesan Bazar Kuliner →
                        </Link>
                    </template>
                </DigitalTicketPass>
            </div>
        </div>
    </main>

    <!-- Mobile Sticky Bottom Primary CTA Dock (< 1024px, matching Wandr "Add to Plan") -->
    <div
        class="fixed inset-x-0 bottom-0 z-30 border-t border-black/[0.04] bg-white/95 px-5 pb-[max(0.9rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur-md lg:hidden"
    >
        <div class="mx-auto flex w-full max-w-xl items-center gap-3">
            <button
                type="button"
                @click="handlePrimaryMobileCta"
                :disabled="selectedTier.code !== 'VVIP' && !eventMeta.ticketSalesOpen"
                class="flex h-[52px] flex-1 cursor-pointer items-center justify-center rounded-full bg-[#F47B25] px-6 text-[15.5px] font-bold text-white shadow-[0_8px_22px_rgba(244,123,37,0.28)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-50"
            >
                <template v-if="selectedTier.code === 'VVIP'">
                    {{ isParentAuth ? 'Pilih Kursi VVIP' : 'Masuk Wali Murid' }}
                </template>
                <template v-else-if="totalTicketQty > 0">
                    Checkout • {{ formatRupiah(payableAmount) }}
                </template>
                <template v-else>
                    Pesan {{ shortTierName(selectedTier) }}
                </template>
            </button>

            <button
                type="button"
                @click="showMobileTicketSheet = true"
                aria-label="Lihat e-Ticket Saya"
                class="relative flex h-[52px] w-[52px] shrink-0 cursor-pointer items-center justify-center rounded-full border-[1.5px] border-[#F47B25]/45 bg-white text-[#F47B25] shadow-sm transition hover:bg-[#FFF5EC] active:scale-95"
            >
                <QrCode class="h-5 w-5 stroke-[2.2]" />
                <span
                    v-if="displayedTickets.length > 0 || activeCartCount > 0"
                    class="absolute right-2.5 top-2.5 h-2 w-2 rounded-full bg-[#1F9D5B] ring-2 ring-white"
                />
            </button>
        </div>
    </div>

    <!-- Mobile Logged-in Checkout Bottom Sheet (< 1024px) -->
    <Teleport to="body">
        <div
            v-if="showMobileCheckoutSheet"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/55 lg:hidden"
            @click.self="showMobileCheckoutSheet = false"
        >
            <div
                class="galaksi-sheet-enter max-h-[90dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[#14201E] shadow-2xl"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-slate-200" />
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">Ringkasan &amp; Data Pemegang</span>
                        <h3 class="mt-0.5 text-base font-extrabold text-slate-900">Checkout e-Ticket ({{ totalTicketQty }} Tiket)</h3>
                    </div>
                    <button
                        type="button"
                        @click="showMobileCheckoutSheet = false"
                        aria-label="Tutup"
                        class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 active:scale-90"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Summary Items -->
                <div class="mt-3 space-y-1.5 rounded-2xl bg-[#F8FAF9] p-3.5 text-xs ring-1 ring-slate-200/70">
                    <div v-for="item in selectedLineItems" :key="`sheet-${item.tier.code}`" class="flex items-center justify-between font-bold">
                        <span>{{ item.qty }}× {{ item.tier.name }}</span>
                        <span class="tabular-nums">{{ formatRupiah(item.subtotal) }}</span>
                    </div>
                    <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-[11px] text-slate-500">
                        <span>Biaya Layanan</span>
                        <span class="tabular-nums">{{ formatRupiah(qrisFeeAmount) }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-slate-200 pt-2 text-sm font-extrabold text-[#005E50]">
                        <span>Total Bayar</span>
                        <span class="tabular-nums">{{ formatRupiah(payableAmount) }}</span>
                    </div>
                </div>

                <form @submit.prevent="submitRealOrder" class="mt-4 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-bold text-slate-700">Nama Pemegang e-Ticket</label>
                        <input
                            v-model="buyerName"
                            type="text"
                            required
                            placeholder="Nama lengkap Anda"
                            class="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-sm text-slate-900 outline-none focus:border-[#007B69] focus:bg-white"
                        />
                    </div>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold text-slate-700">Nomor Telepon / WA</label>
                            <input
                                v-model="buyerPhone"
                                type="tel"
                                required
                                placeholder="0812xxxxxxxx"
                                class="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-sm text-slate-900 outline-none focus:border-[#007B69] focus:bg-white"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold text-slate-700">Email (Opsional)</label>
                            <input
                                v-model="buyerEmail"
                                type="email"
                                placeholder="email@contoh.com"
                                class="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-sm text-slate-900 outline-none focus:border-[#007B69] focus:bg-white"
                            />
                        </div>
                    </div>

                    <div
                        v-if="formError"
                        class="flex items-center gap-2 rounded-xl bg-[#FFF7ED] px-3 py-2 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                    >
                        <TriangleAlert class="h-4 w-4 shrink-0 text-[#D97706]" />
                        <span>{{ formError }}</span>
                    </div>

                    <div class="space-y-2 pt-1">
                        <button
                            type="submit"
                            :disabled="!eventMeta.ticketSalesOpen || isSubmittingOrder || totalTicketQty < 1"
                            class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] text-xs font-extrabold text-white shadow-sm transition active:scale-95 disabled:opacity-50"
                        >
                            <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                            <span>{{ isSubmittingOrder ? 'Menyiapkan QRIS...' : `Bayar QRIS ${formatRupiah(payableAmount)}` }}</span>
                        </button>
                        <button
                            type="button"
                            @click="saveToCart"
                            :disabled="!eventMeta.ticketSalesOpen || isSubmittingOrder || totalTicketQty < 1"
                            class="flex h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl border border-[#EAE0C8] bg-[#FAF6EC] text-xs font-extrabold text-[#9A6E14] transition active:scale-95 disabled:opacity-50"
                        >
                            <ShoppingBag class="h-3.5 w-3.5" />
                            <span>Simpan ke Keranjang (5 Menit)</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Guest Login / Register Popup Modal before QRIS Checkout -->
    <div
        v-if="showAuthModal"
        class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 p-0 sm:items-center sm:p-4"
        @click.self="showAuthModal = false"
    >
        <div
            class="galaksi-sheet-enter max-h-[92dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[#14201E] shadow-2xl sm:max-w-md sm:rounded-3xl sm:p-7"
        >
            <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#DCE3E0] sm:hidden" />
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]"> Konfirmasi Akun Pembeli </span>
                    <h3 class="mt-0.5 text-lg font-extrabold text-[#14201E]">Masuk atau Daftar Terlebih Dahulu</h3>
                </div>
                <button type="button" @click="showAuthModal = false" class="cursor-pointer rounded-full p-1 text-[#6E7C79] hover:bg-[#F3F5F4]">
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Summary of Selected Tickets to Hold -->
            <div class="mt-3 rounded-2xl bg-[#EBF6F3] px-4 py-3 text-xs ring-1 ring-[#007B69]/15">
                <div class="space-y-1 font-extrabold text-[#005E50]">
                    <div v-for="item in selectedLineItems" :key="item.tier.code" class="flex items-center justify-between">
                        <span>{{ item.qty }}× {{ item.tier.name }}</span>
                        <span class="tabular-nums">{{ formatRupiah(item.subtotal) }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-[#007B69]/15 pt-1 text-[11px]">
                        <span>Total (termasuk biaya QRIS)</span>
                        <span class="tabular-nums">{{ formatRupiah(payableAmount) }}</span>
                    </div>
                </div>
                <p class="mt-1.5 text-[11px] leading-relaxed text-[#45615B]">
                    Setelah login/daftar, pilihan ini masuk <strong>Keranjang Home Portal</strong> Anda dan kuota kursi ditahan selama
                    <strong>5 menit</strong> sebelum bayar QRIS.
                </p>
            </div>

            <!-- Login / Register Switcher -->
            <div class="mt-4 grid grid-cols-2 rounded-full bg-[#F2F5F4] p-1 text-xs font-bold">
                <button
                    type="button"
                    @click="authModalTab = 'login'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-full py-2 transition',
                        authModalTab === 'login' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                    ]"
                >
                    <KeyRound class="h-3.5 w-3.5" />
                    <span>Sudah Punya Akun</span>
                </button>
                <button
                    type="button"
                    @click="authModalTab = 'register'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-full py-2 transition',
                        authModalTab === 'register' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                    ]"
                >
                    <UserPlus class="h-3.5 w-3.5" />
                    <span>Daftar Akun Baru</span>
                </button>
            </div>

            <!-- Tab 1: Login -->
            <form v-if="authModalTab === 'login'" @submit.prevent="submitModalLogin" class="mt-4 space-y-3">
                <div v-if="demoBuyerAccounts && demoBuyerAccounts.length > 0" class="rounded-2xl bg-[#FAF6EC] p-3 ring-1 ring-[#EAE0C8]">
                    <div class="text-[10px] font-extrabold uppercase tracking-wider text-[#9A6E14]">Akun Demo Pengunjung (1x Klik)</div>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <button
                            v-for="acc in demoBuyerAccounts"
                            :key="acc.email"
                            type="button"
                            @click="
                                modalLoginForm.email = acc.email;
                                modalLoginForm.password = 'password';
                            "
                            class="cursor-pointer rounded-full bg-white px-2.5 py-1 text-[11px] font-bold text-[#14201E] ring-1 ring-black/[0.08] hover:border-[#007B69]"
                        >
                            {{ acc.name }}
                        </button>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Email</label>
                    <input
                        v-model="modalLoginForm.email"
                        type="email"
                        required
                        placeholder="email@contoh.com"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm outline-none focus:border-[#007B69] focus:bg-white"
                    />
                    <p v-if="modalLoginForm.errors.email" class="mt-1 text-xs font-semibold text-rose-600">
                        {{ modalLoginForm.errors.email }}
                    </p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Kata Sandi</label>
                    <input
                        v-model="modalLoginForm.password"
                        type="password"
                        required
                        placeholder="••••••••"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm outline-none focus:border-[#007B69] focus:bg-white"
                    />
                </div>
                <button
                    type="submit"
                    :disabled="modalLoginForm.processing"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-[#006153] disabled:opacity-50"
                >
                    <LoaderCircle v-if="modalLoginForm.processing" class="h-4 w-4 animate-spin" />
                    <span>{{ modalLoginForm.processing ? 'Memproses Login...' : 'Login Sekarang' }}</span>
                </button>
            </form>

            <!-- Tab 2: Register -->
            <form v-else @submit.prevent="submitModalRegister" class="mt-4 space-y-2.5">
                <div>
                    <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nama Lengkap</label>
                    <input
                        v-model="modalRegisterForm.name"
                        type="text"
                        required
                        placeholder="Nama lengkap Anda"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2 text-sm outline-none focus:border-[#007B69] focus:bg-white"
                    />
                    <p v-if="modalRegisterForm.errors.name" class="mt-1 text-xs font-semibold text-rose-600">
                        {{ modalRegisterForm.errors.name }}
                    </p>
                </div>
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">No. HP / WA</label>
                        <input
                            v-model="modalRegisterForm.phone"
                            type="tel"
                            required
                            placeholder="0812xxxxxxxx"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3 py-2 text-sm outline-none focus:border-[#007B69] focus:bg-white"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Email</label>
                        <input
                            v-model="modalRegisterForm.email"
                            type="email"
                            required
                            placeholder="email@contoh.com"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3 py-2 text-sm outline-none focus:border-[#007B69] focus:bg-white"
                        />
                    </div>
                </div>
                <p v-if="modalRegisterForm.errors.email" class="text-xs font-semibold text-rose-600">
                    {{ modalRegisterForm.errors.email }}
                </p>
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Kata Sandi</label>
                        <input
                            v-model="modalRegisterForm.password"
                            type="password"
                            required
                            placeholder="Min. 8 karakter"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3 py-2 text-sm outline-none focus:border-[#007B69] focus:bg-white"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Ulangi Sandi</label>
                        <input
                            v-model="modalRegisterForm.password_confirmation"
                            type="password"
                            required
                            placeholder="Konfirmasi"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3 py-2 text-sm outline-none focus:border-[#007B69] focus:bg-white"
                        />
                    </div>
                </div>
                <p v-if="modalRegisterForm.errors.password" class="text-xs font-semibold text-rose-600">
                    {{ modalRegisterForm.errors.password }}
                </p>
                <button
                    type="submit"
                    :disabled="modalRegisterForm.processing"
                    class="mt-1 flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#064E3B] px-5 py-3 text-sm font-extrabold text-[#F2C24E] shadow-sm transition hover:brightness-110 disabled:opacity-50"
                >
                    <LoaderCircle v-if="modalRegisterForm.processing" class="h-4 w-4 animate-spin" />
                    <span>{{ modalRegisterForm.processing ? 'Mendaftarkan Akun...' : 'Daftar Sekarang' }}</span>
                </button>
            </form>

            <div class="mt-4 border-t border-[#F0EFEA] pt-3 text-center text-[11px] text-[#60706D]">
                Wali Murid SAANS?
                <Link :href="waliMuridHref" class="font-extrabold text-[#007B69] hover:underline"> Masuk / Klaim Wali Murid → </Link>
            </div>
        </div>
    </div>

    <!-- Mobile e-Ticket Bottom Sheet (< 1024px, replaces separate e-Ticket page) -->
    <Teleport to="body">
        <div
            v-if="showMobileTicketSheet"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:hidden"
            @click.self="showMobileTicketSheet = false"
        >
            <div
                class="galaksi-sheet-enter max-h-[88dvh] w-full max-w-xl overflow-y-auto rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-6 text-center text-[#1E242B] shadow-2xl"
            >
                <!-- Title -->
                <h2 class="text-[20px] font-bold tracking-[-0.02em] text-[#1E242B]">
                    {{ currentTicket ? currentTicket.tierName : 'e-Ticket Saya' }}
                </h2>

                <!-- Multi-ticket selector if user has > 1 ticket -->
                <div v-if="displayedTickets.length > 1" class="mt-3 flex flex-wrap items-center justify-center gap-1.5">
                    <button
                        v-for="(t, idx) in displayedTickets"
                        :key="`mob-sheet-t-${t.code}`"
                        type="button"
                        @click="activeTicketCode = t.code"
                        :class="[
                            'inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold transition',
                            currentTicket?.code === t.code
                                ? 'bg-[#1E242B] text-white'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
                        ]"
                    >
                        <span :class="['h-1.5 w-1.5 rounded-full', tierDotColor(t.wristbandColor)]" />
                        <span>#{{ idx + 1 }} · {{ t.tierCode }}</span>
                    </button>
                </div>

                <!-- Centered e-Ticket QR / Illustration -->
                <div class="mt-5 flex flex-col items-center">
                    <template v-if="currentTicket">
                        <div class="rounded-3xl border border-slate-200/80 bg-[#F8FAFC] p-3.5 shadow-[0_6px_22px_rgba(15,23,42,0.06)]">
                            <QrCodeCanvas
                                :value="currentTicket.qrToken || currentTicket.code"
                                :size="172"
                                :with-logo="true"
                                :zoomable="true"
                                :zoom-title="currentTicket.code"
                            />
                        </div>

                        <div class="mt-3.5 flex flex-wrap items-center justify-center gap-2">
                            <span class="rounded-full bg-[#F1F5F9] px-3 py-1 font-mono text-[12px] font-bold text-[#1E242B]">
                                {{ currentTicket.code }}
                            </span>
                            <span
                                :class="[
                                    'rounded-full px-2.5 py-1 text-[11px] font-bold',
                                    currentTicket.status === 'checked_in'
                                        ? 'bg-[#DCF4DD] text-[#236B2F]'
                                        : 'bg-[#FFF5EC] text-[#D96B27]',
                                ]"
                            >
                                {{ currentTicket.status === 'checked_in' ? 'Sudah Check-in' : 'Aktif' }}
                            </span>
                        </div>

                        <p class="mt-2.5 text-[13.5px] font-medium text-[#5F6B7A]">
                            {{ currentTicket.holderName }} · {{ currentTicket.gateLabel || 'Gate Utama' }}
                        </p>
                    </template>

                    <template v-else>
                        <div
                            class="flex h-28 w-28 items-center justify-center rounded-full bg-gradient-to-br from-[#FFF5EC] to-[#FFE7D1] text-[#F47B25] ring-4 ring-[#FFF9F4]"
                        >
                            <QrCode class="h-12 w-12 stroke-[1.8]" />
                        </div>
                        <p class="mt-4 max-w-[280px] text-[13.5px] leading-relaxed text-[#5F6B7A]">
                            Belum ada e-Ticket aktif di akun Anda. Pesan tiket atau masuk akun untuk menampilkan QR Gate Pass.
                        </p>
                    </template>
                </div>

                <!-- Stacked Pill Action Buttons (matching screenshot) -->
                <div class="mt-6 space-y-3">
                    <Link
                        v-if="currentTicket && portalUrl"
                        :href="portalUrl"
                        class="flex h-12 w-full items-center justify-center rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985]"
                    >
                        Buka Portal e-Ticket
                    </Link>
                    <Link
                        v-else-if="!currentTicket && isVisitorLoggedIn && activeCartCount > 0 && portalUrl"
                        :href="portalUrl"
                        class="flex h-12 w-full items-center justify-center rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985]"
                    >
                        Buka Keranjang di Portal
                    </Link>
                    <Link
                        v-else-if="!currentTicket && !isVisitorLoggedIn"
                        href="/masuk"
                        class="flex h-12 w-full items-center justify-center rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985]"
                    >
                        Masuk Akun GALAKSI
                    </Link>
                    <button
                        v-else
                        type="button"
                        @click="showMobileTicketSheet = false"
                        class="flex h-12 w-full cursor-pointer items-center justify-center rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985]"
                    >
                        Pesan Tiket Sekarang
                    </button>

                    <button
                        type="button"
                        @click="showMobileTicketSheet = false"
                        class="flex h-12 w-full cursor-pointer items-center justify-center rounded-full border border-[#F47B25]/45 bg-white px-6 text-[15px] font-bold text-[#F47B25] transition hover:bg-[#FFF5EC] active:scale-[0.985]"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
