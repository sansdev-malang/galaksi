<script setup lang="ts">
import AuditoriumSeatPicker, { type VipSeatMapPayload } from '@/components/AuditoriumSeatPicker.vue';
import DigitalTicketPass from '@/components/DigitalTicketPass.vue';
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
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
    Share2,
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
    vipSeatMap?: VipSeatMapPayload;
    ticketPurchaseStatus?: {
        is_open: boolean;
        reason: 'open' | 'closed_by_admin' | 'upcoming' | 'ended';
        audience: 'parent' | 'public';
        audience_label: string;
        starts_at_label: string | null;
        ends_at_label: string | null;
        message: string;
    };
    scheduleOverview?: {
        parent?: { is_open: boolean; message: string; starts_at_label: string | null };
        public?: { is_open: boolean; message: string; starts_at_label: string | null };
    } | null;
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
    vipSeatMap: () => ({ vip1Rows: [], vip2Rows: [], vvipTotal: 200 }),
    ticketPurchaseStatus: () => ({
        is_open: true,
        reason: 'open' as const,
        audience: 'public' as const,
        audience_label: 'Pengunjung Umum',
        starts_at_label: null,
        ends_at_label: null,
        message: 'Pembelian tiket sedang dibuka.',
    }),
    scheduleOverview: null,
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
    ticketSalesOpen: props.ticketPurchaseStatus?.is_open ?? props.event?.ticket_sales_open ?? true,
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
        available: 240,
        total: 240,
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
        available: 240,
        total: 240,
        benefits: ['Gelang Merah Marun', 'Posisi Dekat Panggung Utama', 'Prioritas Check-in Gate'],
    },
    {
        id: 4,
        code: 'VVIP',
        name: 'VVIP',
        subtitle: 'Kursi pilihan khusus Wali Murid SAANS langsung di zona terdepan panggung.',
        zoneLabel: 'Zona Tengah Depan Panggung (Khusus Wali Murid)',
        price: 1000000,
        minPrice: 1000000,
        isPublicPurchasable: false,
        wristbandColor: 'amber',
        available: 200,
        total: 200,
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

const activeTab = ref<'order' | 'my'>(props.initialTab);

const hasExplicitInitialTier = props.initialTier === 'FESTIVAL' || props.initialTier === 'VIP1' || props.initialTier === 'VIP2';

const defaultTierCode: 'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP' =
    props.initialTier === 'FESTIVAL' || props.initialTier === 'VIP1' || props.initialTier === 'VVIP' || props.initialTier === 'VIP2'
        ? props.initialTier
        : 'FESTIVAL';

const selectedTierCode = ref<'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP'>(defaultTierCode);

const isTicketPurchaseOpen = computed(() => props.ticketPurchaseStatus?.is_open ?? props.event?.ticket_sales_open ?? true);

const tierQuantities = ref<Record<string, number>>({
    FESTIVAL: isTicketPurchaseOpen.value && hasExplicitInitialTier && props.initialTier === 'FESTIVAL' ? 1 : 0,
    VIP2: isTicketPurchaseOpen.value && hasExplicitInitialTier && props.initialTier === 'VIP2' ? 1 : 0,
    VIP1: isTicketPurchaseOpen.value && hasExplicitInitialTier && props.initialTier === 'VIP1' ? 1 : 0,
});
const vvipNominal = ref(1000000);

const page = usePage<{
    auth?: {
        user?: { name: string; email?: string; phone?: string } | null;
        parentFamily?: { parent_name: string; kk_number: string; remaining_quota?: number } | null;
        buyer?: { name: string; phone: string; email?: string | null; portal_token: string } | null;
    };
}>();

const isVisitorLoggedIn = computed(() => Boolean(page.props.auth?.user || page.props.auth?.parentFamily || page.props.auth?.buyer));
const isParentAuth = computed(() => Boolean(props.isParentLoggedIn || page.props.auth?.parentFamily));
const parentRemainingQuota = computed(() => Math.max(0, Number(page.props.auth?.parentFamily?.remaining_quota ?? 0)));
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

const vvipPreviewLayout = computed(() => {
    const vvipTier = visibleTiers.value.find((t) => t.code === 'VVIP');
    const total = Math.max(8, Number(vvipTier?.total || 200));
    const perSide = Math.max(4, Math.floor(total / 2));
    const pairsTotal = Math.floor(perSide / 2);
    const minPairs = pairsTotal >= 4 ? 2 : 1;
    const rowsCount = Math.max(2, Math.min(12, Math.round(Math.sqrt(pairsTotal * 2)), Math.floor(pairsTotal / minPairs)));
    const pairCounts = Array.from({ length: rowsCount }, () => minPairs);
    const remPairs = pairsTotal - rowsCount * minPairs;
    if (remPairs > 0 && rowsCount > 1) {
        const weights = Array.from({ length: rowsCount }, (_, i) => rowsCount - 1 - i);
        const weightSum = weights.reduce((a, b) => a + b, 0);
        const extras = weights.map((w) => Math.floor((w * remPairs) / weightSum));
        const leftover = remPairs - extras.reduce((a, b) => a + b, 0);
        const order = weights
            .map((w, idx) => ({ idx, frac: (w * remPairs) / weightSum - extras[idx] }))
            .sort((a, b) => b.frac - a.frac || a.idx - b.idx);
        for (let k = 0; k < leftover; k++) {
            extras[order[k].idx]++;
        }
        for (let i = 0; i < rowsCount; i++) {
            pairCounts[i] += extras[i];
        }
        pairCounts.sort((a, b) => b - a);
    }
    const sideCounts = pairCounts.map((p) => p * 2);
    const maxSeats = Math.max(1, sideCounts[0] * 2);
    const allRows = sideCounts.map((count, idx) => {
        const vvipSeats = count * 2;
        const vvipRatio = Math.max(22, Math.round((vvipSeats / maxSeats) * 84));
        const wingRatio = Math.max(8, Math.floor((100 - vvipRatio) / 2));
        return {
            row: String.fromCharCode(65 + idx),
            vvipCount: vvipSeats,
            wingWidthPct: `${wingRatio}%`,
            vvipWidthPct: `${vvipRatio}%`,
        };
    });
    const sampleIndices =
        allRows.length <= 5
            ? allRows.map((_, i) => i)
            : Array.from(
                  new Set([
                      0,
                      Math.floor(allRows.length * 0.25),
                      Math.floor(allRows.length * 0.5),
                      Math.floor(allRows.length * 0.75),
                      allRows.length - 1,
                  ]),
              );

    return {
        total,
        firstRow: allRows[0]?.row ?? 'A',
        lastRow: allRows[allRows.length - 1]?.row ?? 'A',
        rows: sampleIndices.map((idx) => allRows[idx]),
    };
});

const buyerName = ref(page.props.auth?.buyer?.name || page.props.auth?.parentFamily?.parent_name || page.props.auth?.user?.name || '');
const buyerPhone = ref(page.props.auth?.buyer?.phone || page.props.auth?.user?.phone || '');
const buyerEmail = ref(page.props.auth?.buyer?.email || page.props.auth?.user?.email || '');
const formError = ref('');

const liveVipSeatMap = ref<VipSeatMapPayload>(props.vipSeatMap);
watch(
    () => props.vipSeatMap,
    (val) => {
        if (val) liveVipSeatMap.value = val;
    },
);
const refreshingSeats = ref(false);
const selectedSeatCodes = ref<string[]>([]);

async function refreshVipSeatMap() {
    refreshingSeats.value = true;
    try {
        const res = await fetch('/tickets/seats', { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const payload = (await res.json()) as VipSeatMapPayload;
            liveVipSeatMap.value = payload;
            const availableCodes = new Set<string>();
            for (const row of payload.vip1Rows) {
                for (const s of [...row.leftSeats, ...row.rightSeats]) {
                    if (s.status === 'AVAILABLE') availableCodes.add(s.seat_code);
                }
            }
            for (const row of payload.vip2Rows) {
                for (const s of [...row.leftSeats, ...row.rightSeats]) {
                    if (s.status === 'AVAILABLE') availableCodes.add(s.seat_code);
                }
            }
            selectedSeatCodes.value = selectedSeatCodes.value.filter((code) => availableCodes.has(code));
        }
    } finally {
        refreshingSeats.value = false;
    }
}

const publicCheckoutForm = useForm({
    quantities: {} as Record<number, number>,
    seat_codes: [] as string[],
    name: '',
    phone: '',
    email: '',
    payment_method: 'qris' as 'qris' | 'va',
    payment_channel: '',
});

const vvipCheckoutForm = useForm({
    tier_id: 0,
    qty: 1,
    donation_amount: 1000000,
    name: '',
    phone: '',
    email: '',
});

const isSubmittingOrder = computed(() => publicCheckoutForm.processing || vvipCheckoutForm.processing);

const publicOrderTiers = computed(() => visibleTiers.value.filter((t) => t.isPublicPurchasable && t.code !== 'VVIP'));

const totalTicketQty = computed(() => publicOrderTiers.value.reduce((sum, t) => sum + (tierQuantities.value[t.code] || 0), 0));
const vip1Qty = computed(() => tierQuantities.value.VIP1 || 0);
const vip2Qty = computed(() => tierQuantities.value.VIP2 || 0);
const vip1SelectedCodes = computed(() => selectedSeatCodes.value.filter((c) => c.startsWith('VIP1-')));
const vip2SelectedCodes = computed(() => selectedSeatCodes.value.filter((c) => c.startsWith('VIP2-')));
const needsSeatSelection = computed(() => vip1Qty.value + vip2Qty.value > 0);
const allRequiredSeatsPicked = computed(() => vip1SelectedCodes.value.length === vip1Qty.value && vip2SelectedCodes.value.length === vip2Qty.value);

watch([vip1Qty, vip2Qty], ([v1, v2]) => {
    const keepV1 = selectedSeatCodes.value.filter((c) => c.startsWith('VIP1-')).slice(0, v1);
    const keepV2 = selectedSeatCodes.value.filter((c) => c.startsWith('VIP2-')).slice(0, v2);
    if (keepV1.length + keepV2.length !== selectedSeatCodes.value.length) {
        selectedSeatCodes.value = [...keepV1, ...keepV2];
    }
});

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
    if (eventMeta.value.ticketSalesOpen && code !== 'VVIP' && totalTicketQty.value === 0) {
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
        return Math.max(selectedTier.value.minPrice ?? 1000000, Number(vvipNominal.value || 0));
    }
    return selectedLineItems.value.reduce((sum, item) => sum + item.subtotal, 0);
});
const qrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const {
    mode: paymentModeOption,
    vaChannels,
    options: paymentOptionsConfig,
    paymentMethod,
    paymentChannel,
    serviceFee: qrisFeeAmount,
    methodBadgeLabel,
    paymentActionLabel,
} = usePaymentMethodOptions(() => (selectedTier.value.code === 'VVIP' ? 'vvip_ticketing' : 'ticketing'), totalAmount, qrisFeePercent);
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
    pending_cart: null as { quantities: Record<number, number>; seat_codes?: string[]; name?: string; phone?: string } | null,
});

const modalRegisterForm = useForm({
    name: '',
    phone: '',
    email: '',
    password: '',
    password_confirmation: '',
    pending_cart: null as { quantities: Record<number, number>; seat_codes?: string[]; name?: string; phone?: string } | null,
});

function validateSeatSelectionOrSetError(): boolean {
    if (!needsSeatSelection.value || allRequiredSeatsPicked.value) {
        return true;
    }
    const missingParts: string[] = [];
    if (vip1Qty.value > vip1SelectedCodes.value.length) {
        missingParts.push(`${vip1Qty.value - vip1SelectedCodes.value.length} kursi VIP 1`);
    }
    if (vip2Qty.value > vip2SelectedCodes.value.length) {
        missingParts.push(`${vip2Qty.value - vip2SelectedCodes.value.length} kursi VIP 2`);
    }
    formError.value = `Silakan pilih ${missingParts.join(' dan ')} pada denah kursi auditorium.`;
    return false;
}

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
    if (!validateSeatSelectionOrSetError()) {
        return;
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
        seat_codes: [...selectedSeatCodes.value],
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
        seat_codes: [...selectedSeatCodes.value],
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
    if (!validateSeatSelectionOrSetError()) {
        return;
    }
    publicCheckoutForm.quantities = checkoutQuantitiesPayload.value;
    publicCheckoutForm.seat_codes = [...selectedSeatCodes.value];
    publicCheckoutForm.name = buyerName.value.trim();
    publicCheckoutForm.phone = buyerPhone.value.trim();
    publicCheckoutForm.email = buyerEmail.value.trim();
    publicCheckoutForm.post('/tickets/public/cart', {
        onError: (errs) => {
            formError.value = Object.values(errs)[0] || 'Gagal menyimpan tiket ke keranjang.';
            void refreshVipSeatMap();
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
    if (!validateSeatSelectionOrSetError()) {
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
    publicCheckoutForm.seat_codes = [...selectedSeatCodes.value];
    publicCheckoutForm.name = buyerName.value.trim();
    publicCheckoutForm.phone = buyerPhone.value.trim();
    publicCheckoutForm.email = buyerEmail.value.trim();
    publicCheckoutForm.payment_method = paymentMethod.value;
    publicCheckoutForm.payment_channel = paymentMethod.value === 'va' ? paymentChannel.value : '';
    publicCheckoutForm.post('/tickets/public/checkout', {
        onError: (errs) => {
            formError.value = Object.values(errs)[0] || 'Gagal memproses checkout tiket.';
            void refreshVipSeatMap();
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
const descExpanded = ref(false);
const shareFeedback = ref(false);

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
    if (typeof window !== 'undefined' && window.history.length > 1) {
        window.history.back();
        return;
    }
    router.visit('/');
}

async function shareTicketPage() {
    const shareUrl = typeof window !== 'undefined' ? window.location.href : '';
    try {
        if (typeof navigator !== 'undefined' && navigator.share) {
            await navigator.share({
                title: `${shortTierName(selectedTier.value)} - ${eventMeta.value.name}`,
                text: `${selectedTier.value.subtitle}`,
                url: shareUrl,
            });
            return;
        }
        if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText && shareUrl) {
            await navigator.clipboard.writeText(shareUrl);
        }
    } catch {
        // Ignore cancelled share dialog
    }
    shareFeedback.value = true;
    window.setTimeout(() => {
        shareFeedback.value = false;
    }, 1800);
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
    if (!validateSeatSelectionOrSetError()) {
        document.getElementById('mobile-vip-seat-picker')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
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
        <!-- Mobile Compact Back Header when viewing 'e-Ticket Saya' (< 1024px) -->
        <header
            v-if="activeTab === 'my'"
            class="sticky top-0 z-30 flex h-14 items-center justify-between border-b border-black/[0.06] bg-white/95 px-4 backdrop-blur-md lg:hidden"
        >
            <button
                type="button"
                @click="activeTab = 'order'"
                aria-label="Kembali ke Pesan Tiket"
                class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-[#F5F5F5] text-[#1E242B] transition active:scale-95"
            >
                <ArrowLeft class="h-5 w-5" />
            </button>
            <h1 class="text-[16px] font-bold text-[#1E242B]">e-Ticket Saya</h1>
            <button
                type="button"
                @click="goBackFromTicket"
                aria-label="Kembali ke Home"
                class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-full text-xs font-bold text-[#D96B27]"
            >
                Home
            </button>
        </header>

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

            <!-- Segmented Switcher (Guest & explicit lookup only — logged-in users manage tickets in Beranda) -->
            <div
                v-if="!isVisitorLoggedIn || hasSearchQuery"
                class="inline-flex w-full rounded-full bg-[#F2F5F4] p-1 ring-1 ring-black/[0.04] sm:w-auto"
            >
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
        <div v-if="activeTab === 'order'" class="min-h-dvh bg-white pb-28 lg:hidden">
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

                <!-- Floating Top Circular Navigation Buttons -->
                <div
                    class="absolute inset-x-0 top-0 z-10 flex items-center justify-between px-4 pt-[max(1rem,calc(env(safe-area-inset-top)+0.5rem))]"
                >
                    <button
                        type="button"
                        @click="goBackFromTicket"
                        aria-label="Kembali"
                        class="flex h-11 w-11 cursor-pointer items-center justify-center rounded-full bg-white/95 text-[#1E242B] shadow-[0_6px_18px_rgba(15,23,42,0.14)] backdrop-blur-sm transition active:scale-95"
                    >
                        <ArrowLeft class="h-5 w-5 stroke-[2.2]" />
                    </button>

                    <div class="flex items-center gap-2.5">
                        <button
                            type="button"
                            @click="shareTicketPage"
                            aria-label="Bagikan halaman tiket"
                            class="flex h-11 w-11 cursor-pointer items-center justify-center rounded-full bg-white/95 text-[#1E242B] shadow-[0_6px_18px_rgba(15,23,42,0.14)] backdrop-blur-sm transition active:scale-95"
                        >
                            <Check v-if="shareFeedback" class="h-5 w-5 stroke-[2.4] text-[#1E8E5A]" />
                            <Share2 v-else class="h-[19px] w-[19px] stroke-[2]" />
                        </button>
                        <button
                            type="button"
                            @click="activeTab = 'my'"
                            aria-label="e-Ticket Saya"
                            class="relative flex h-11 w-11 cursor-pointer items-center justify-center rounded-full bg-white/95 text-[#1E242B] shadow-[0_6px_18px_rgba(15,23,42,0.14)] backdrop-blur-sm transition active:scale-95"
                        >
                            <QrCode class="h-[19px] w-[19px] stroke-[2]" />
                            <span
                                v-if="displayedTickets.length > 0 || activeCartCount > 0"
                                class="absolute right-2.5 top-2.5 h-2 w-2 rounded-full bg-[#F47B25] ring-2 ring-white"
                            />
                        </button>
                    </div>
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
                        selectedTier.code === 'VVIP' ? formatRupiah(selectedTier.minPrice ?? 1000000) : formatRupiah(selectedTier.price)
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
                            selectedTierCode === tier.code ? 'bg-[#1E242B] text-white shadow-sm' : 'bg-[#F3F4F6] text-[#4B5563] hover:bg-[#E5E7EB]',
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

                <!-- Soft Warm Blush Card (only shown when VVIP OR purchase schedule is open) -->
                <section v-if="selectedTier.code === 'VVIP' || eventMeta.ticketSalesOpen" class="mt-5 rounded-[20px] bg-[#F7F2EE] p-4">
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

                <!-- Schedule Closed / Upcoming Banner (Mobile, only for paid public/VIP tiers) -->
                <div
                    v-if="!eventMeta.ticketSalesOpen && selectedTier.code !== 'VVIP'"
                    class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900"
                >
                    <div class="flex items-start gap-2">
                        <Clock class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                        <div class="space-y-1">
                            <div class="font-extrabold">Jadwal Pembelian {{ ticketPurchaseStatus.audience_label }}</div>
                            <p class="leading-relaxed">{{ ticketPurchaseStatus.message }}</p>
                            <p v-if="!isParentAuth && scheduleOverview?.parent?.is_open" class="font-bold text-[#005E50]">
                                Pembelian untuk Wali Murid SAANS sudah dibuka — silakan tautkan data Wali Murid di bawah.
                            </p>
                        </div>
                    </div>
                </div>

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

                <!-- Mobile Interactive / Read-only VIP 1 / VIP 2 Seat Picker -->
                <div
                    v-if="(eventMeta.ticketSalesOpen && needsSeatSelection) || selectedTier.code === 'VIP1' || selectedTier.code === 'VIP2'"
                    id="mobile-vip-seat-picker"
                    class="mt-5"
                >
                    <AuditoriumSeatPicker
                        :seat-map="liveVipSeatMap"
                        :vip1-target-count="eventMeta.ticketSalesOpen ? vip1Qty : 0"
                        :vip2-target-count="eventMeta.ticketSalesOpen ? vip2Qty : 0"
                        :readonly="!eventMeta.ticketSalesOpen"
                        v-model:selected-seat-codes="selectedSeatCodes"
                        compact
                        show-refresh-button
                        :loading-refresh="refreshingSeats"
                        @refresh="refreshVipSeatMap"
                    />
                </div>

                <!-- Ketentuan & Fasilitas (matching Wandr "Requirements" list) -->
                <section class="mt-6">
                    <h2 class="text-[16px] font-bold tracking-[-0.015em] text-[#1E242B]">Ketentuan &amp; Fasilitas</h2>
                    <div class="mt-2 divide-y divide-black/[0.06]">
                        <div class="flex items-center gap-3.5 py-3.5 text-[14px]">
                            <Ticket class="h-[19px] w-[19px] shrink-0 text-[#E87122]" />
                            <span class="text-[#5C6570]">Jenis Tiket</span>
                            <span class="text-[#B8BFC7]">•</span>
                            <strong class="font-bold text-[#1E242B]">{{ selectedTier.code === 'VVIP' ? 'Paket 2 Kursi' : 'Per Kursi' }}</strong>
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
                        <div
                            v-for="b in selectedTier.benefits"
                            :key="`mob-b-${selectedTier.code}-${b}`"
                            class="flex items-center gap-3.5 py-3.5 text-[14px]"
                        >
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
                                        Min. {{ formatRupiah(tier.minPrice ?? 1000000) }}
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

                <!-- Interactive / Read-only Auditorium Seat Picker for VIP 1 & VIP 2 -->
                <AuditoriumSeatPicker
                    v-if="(eventMeta.ticketSalesOpen && needsSeatSelection) || selectedTierCode === 'VIP1' || selectedTierCode === 'VIP2'"
                    :seat-map="liveVipSeatMap"
                    :vip1-target-count="eventMeta.ticketSalesOpen ? vip1Qty : 0"
                    :vip2-target-count="eventMeta.ticketSalesOpen ? vip2Qty : 0"
                    :readonly="!eventMeta.ticketSalesOpen"
                    v-model:selected-seat-codes="selectedSeatCodes"
                    show-refresh-button
                    :loading-refresh="refreshingSeats"
                    @refresh="refreshVipSeatMap"
                />

                <!-- Preview Denah Segitiga Terbalik 200 VVIP + Sayap VIP 1 + Belakang VIP 2 -->
                <div v-if="selectedTierCode === 'VVIP'" class="rounded-3xl bg-[#FAFBF9] p-5 ring-1 ring-black/[0.04] sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-xs font-extrabold uppercase tracking-[0.15em] text-[#006858]">
                                Denah Auditorium VVIP Segitiga Terbalik ({{ vvipPreviewLayout.total }} Kursi)
                            </h2>
                            <p class="mt-0.5 text-xs text-[#60706D]">
                                Terdepan paling lebar (Baris {{ vvipPreviewLayout.firstRow }}: {{ vvipPreviewLayout.rows[0]?.vvipCount ?? 0 }} kursi)
                                mengerucut hingga Baris {{ vvipPreviewLayout.lastRow }} ({{
                                    vvipPreviewLayout.rows[vvipPreviewLayout.rows.length - 1]?.vvipCount ?? 0
                                }}
                                kursi), diapit Sayap VIP 1 &amp; Zona VIP 2 di belakang.
                            </p>
                        </div>
                        <Link href="/parent/vvip" class="text-[11px] font-bold text-[#007B69] hover:underline"> Lihat Denah Lengkap → </Link>
                    </div>

                    <div class="mt-5 space-y-2.5">
                        <div
                            class="shadow-xs mx-auto max-w-lg rounded-b-2xl bg-gradient-to-b from-[#064E3B] to-[#007B69] py-2 text-center text-[11px] font-extrabold uppercase tracking-[0.28em] text-[#F2C24E]"
                        >
                            Panggung Utama GALAKSI 2027
                        </div>

                        <div class="mx-auto max-w-lg space-y-1.5 pt-2">
                            <div
                                v-for="(previewRow, pIdx) in vvipPreviewLayout.rows"
                                :key="previewRow.row"
                                class="flex items-center gap-1.5 text-[10px] font-extrabold"
                            >
                                <div
                                    :style="{ width: previewRow.wingWidthPct }"
                                    class="flex h-7 items-center justify-center overflow-hidden rounded-l-lg border border-rose-200 bg-rose-50/90 text-rose-800"
                                >
                                    <span v-if="pIdx === Math.max(0, vvipPreviewLayout.rows.length - 2)">VIP 1</span>
                                </div>
                                <div
                                    :style="{ width: previewRow.vvipWidthPct }"
                                    class="flex h-7 items-center justify-center gap-1.5 rounded-lg border border-[#D4A024]/50 bg-[#FDF9EE] text-[#9A6E14]"
                                >
                                    <span>Baris {{ previewRow.row }}</span>
                                    <span class="rounded bg-white/80 px-1.5 py-0.5 text-[9px] text-[#064E3B] ring-1 ring-[#064E3B]/10">
                                        {{ previewRow.vvipCount }} kursi
                                    </span>
                                </div>
                                <div
                                    :style="{ width: previewRow.wingWidthPct }"
                                    class="flex h-7 items-center justify-center overflow-hidden rounded-r-lg border border-rose-200 bg-rose-50/90 text-rose-800"
                                >
                                    <span v-if="pIdx === Math.max(0, vvipPreviewLayout.rows.length - 2)">VIP 1</span>
                                </div>
                            </div>

                            <!-- Zona VIP 2 Belakang VVIP -->
                            <div class="rounded-xl border border-sky-200 bg-sky-50/90 py-2.5 text-center text-[11px] font-extrabold text-sky-900">
                                ZONA VIP 2 · Teras Belakang Zona VVIP &amp; Sayap VIP 1
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap items-center justify-center gap-4 text-[11px] font-semibold text-[#60706D]">
                            <span class="inline-flex items-center gap-1.5"
                                ><span class="h-3 w-3 rounded border border-[#D4A024] bg-[#FDF9EE]" /> VVIP ({{ vvipPreviewLayout.total }} Kursi ·
                                Baris {{ vvipPreviewLayout.firstRow }}–{{ vvipPreviewLayout.lastRow }})</span
                            >
                            <span class="inline-flex items-center gap-1.5"
                                ><span class="h-3 w-3 rounded border border-rose-300 bg-rose-50" /> Sayap Kiri/Kanan (VIP 1)</span
                            >
                            <span class="inline-flex items-center gap-1.5"
                                ><span class="h-3 w-3 rounded border border-sky-300 bg-sky-50" /> Belakang VVIP (VIP 2)</span
                            >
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
                                        Sekali transaksi langsung mendapat <strong>2 tiket VVIP</strong> (posisi kursi terbaik ditentukan oleh
                                        panitia) dengan nominal total minimal
                                        <strong>{{ formatRupiah(selectedTier.minPrice ?? 1000000) }}</strong> setelah menautkan data siswa Wali Murid.
                                        Bonus <strong>2× Voucher Bazar Rp 25.000</strong>.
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
                            class="flex w-full items-center justify-center gap-2 rounded-full bg-[var(--galaksi-accent)] px-6 py-3.5 text-sm font-extrabold text-white shadow-md transition hover:bg-[var(--galaksi-accent-hover)]"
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

                <!-- Schedule Closed / Upcoming Notice Card (Hides Ringkasan Pesanan when period not yet open) -->
                <div
                    v-else-if="!eventMeta.ticketSalesOpen"
                    class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-7 lg:sticky lg:top-24"
                >
                    <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-4">
                        <div>
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                                Jadwal {{ ticketPurchaseStatus.audience_label }}
                            </span>
                            <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">
                                {{
                                    ticketPurchaseStatus.reason === 'upcoming'
                                        ? 'Periode Pembelian Belum Dibuka'
                                        : ticketPurchaseStatus.reason === 'ended'
                                          ? 'Periode Pembelian Berakhir'
                                          : 'Pembelian Tiket Ditutup'
                                }}
                            </h3>
                        </div>
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                            <Clock class="h-5 w-5" />
                        </span>
                    </div>

                    <div class="mt-5 space-y-4">
                        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-950">
                            <p class="font-bold">{{ ticketPurchaseStatus.message }}</p>
                            <p
                                v-if="ticketPurchaseStatus.starts_at_label || ticketPurchaseStatus.ends_at_label"
                                class="mt-2 text-[11px] text-amber-900"
                            >
                                <span v-if="ticketPurchaseStatus.starts_at_label" class="block"
                                    >Mulai: <strong>{{ ticketPurchaseStatus.starts_at_label }}</strong></span
                                >
                                <span v-if="ticketPurchaseStatus.ends_at_label" class="block"
                                    >Berakhir: <strong>{{ ticketPurchaseStatus.ends_at_label }}</strong></span
                                >
                            </p>
                        </div>

                        <div
                            v-if="!isParentAuth && scheduleOverview?.parent?.is_open"
                            class="rounded-2xl bg-[#EBF6F3] p-4 text-xs ring-1 ring-[#007B69]/20"
                        >
                            <div class="font-extrabold text-[#005E50]">Pembelian Wali Murid SAANS Sudah Dibuka</div>
                            <p class="mt-0.5 text-[#546460]">
                                Jika Anda Wali Murid SAANS, tautkan akun keluarga untuk akses pembelian &amp; upgrade lebih awal.
                            </p>
                            <Link
                                :href="waliMuridHref"
                                class="mt-2.5 inline-flex items-center rounded-full bg-[#007B69] px-4 py-2 text-[11px] font-bold text-white transition hover:bg-[#006153]"
                            >
                                {{ isVisitorLoggedIn ? 'Tautkan Data Wali Murid →' : 'Masuk Wali Murid →' }}
                            </Link>
                        </div>

                        <div v-if="isParentAuth" class="rounded-2xl bg-[#FAF8F1] p-4 text-xs ring-1 ring-[#EAE3CE]">
                            <div class="font-extrabold text-[#9A6E14]">Hak Wali Murid Tetap Aktif Kapan Saja</div>
                            <p class="mt-0.5 text-[#546460]">
                                Klaim tiket Festival gratis &amp; pemesanan Kursi VVIP dapat dilakukan kapan saja di luar jadwal periode di atas.
                            </p>
                            <Link
                                :href="vvipHref"
                                class="mt-2.5 inline-flex items-center rounded-full bg-[#064E3B] px-4 py-2 text-[11px] font-extrabold text-[#F2C24E] transition hover:brightness-110"
                            >
                                Pesan Kursi VVIP →
                            </Link>
                        </div>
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

                    <div v-if="needsSeatSelection" class="mt-3 rounded-2xl border border-[#DCE5E2] bg-[#F8FAF9] px-3.5 py-2.5 text-[11px]">
                        <div class="flex items-center justify-between font-extrabold text-[#14201E]">
                            <span>Kursi VIP Pilihan</span>
                            <span :class="allRequiredSeatsPicked ? 'text-[#007B69]' : 'text-[#D97706]'">
                                {{ selectedSeatCodes.length }} / {{ vip1Qty + vip2Qty }} kursi
                            </span>
                        </div>
                        <div v-if="selectedSeatCodes.length > 0" class="mt-1.5 flex flex-wrap gap-1">
                            <span
                                v-for="code in selectedSeatCodes"
                                :key="`desk-chip-${code}`"
                                class="rounded-full bg-white px-2 py-0.5 font-mono text-[10px] font-extrabold text-[#005E50] ring-1 ring-[#007B69]/25"
                            >
                                {{ code }}
                            </span>
                        </div>
                        <p v-else class="mt-1 text-[10.5px] text-[#60706D]">
                            Pilih nomor kursi Anda pada denah auditorium di sebelah kiri sebelum melanjutkan pembayaran.
                        </p>
                    </div>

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

                    <div v-if="isParentAuth && parentRemainingQuota > 0" class="mt-4 rounded-2xl bg-[#EBF6F3] p-3.5 text-xs ring-1 ring-[#007B69]/20">
                        <div class="font-extrabold text-[#005E50]">Akun Wali Murid SAANS Terdeteksi</div>
                        <p class="mt-0.5 text-[#546460]">
                            Anda masih punya sisa hak <strong>{{ parentRemainingQuota }} tiket Festival gratis</strong> yang belum diklaim dan akses
                            Kursi VVIP di Dashboard Wali Murid.
                        </p>
                        <Link
                            href="/parent/dashboard"
                            class="mt-2 inline-flex rounded-full bg-[#064E3B] px-3.5 py-1.5 text-[11px] font-bold text-[#F2C24E]"
                        >
                            Buka Dashboard Klaim &amp; VVIP →
                        </Link>
                    </div>

                    <div v-if="!eventMeta.ticketSalesOpen" class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900">
                        <div class="flex items-start gap-2">
                            <Clock class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                            <div class="space-y-1">
                                <div class="font-extrabold">Jadwal Pembelian {{ ticketPurchaseStatus.audience_label }}</div>
                                <p class="leading-relaxed">{{ ticketPurchaseStatus.message }}</p>
                                <p v-if="!isParentAuth && scheduleOverview?.parent?.is_open" class="font-bold text-[#005E50]">
                                    Akses pembelian Wali Murid SAANS sudah dibuka —
                                    <Link :href="waliMuridHref" class="underline">Masuk / Tautkan Data Wali Murid</Link>.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="formError"
                        class="mt-4 flex items-center gap-2 rounded-xl bg-[#FFF7ED] px-3.5 py-2.5 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                    >
                        <TriangleAlert class="h-4 w-4 shrink-0 text-[#D97706]" />
                        <span>{{ formError }}</span>
                    </div>

                    <PaymentMethodSelector
                        v-if="isVisitorLoggedIn"
                        class="mt-4"
                        :mode="paymentModeOption"
                        :va-channels="vaChannels"
                        v-model:payment-method="paymentMethod"
                        v-model:payment-channel="paymentChannel"
                        :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                        :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                        :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
                        compact
                    />

                    <div class="mt-6 space-y-2 border-t border-[#F0EFEA] pt-5">
                        <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-xs text-[#60706D]">
                            <span>Harga Tiket</span>
                            <span class="font-semibold tabular-nums text-[#14201E]">{{ formatRupiah(totalAmount) }}</span>
                        </div>
                        <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-xs text-[#60706D]">
                            <span>Biaya Transaksi</span>
                            <span class="font-semibold tabular-nums text-[#14201E]">{{ formatRupiah(qrisFeeAmount) }}</span>
                        </div>
                        <div class="flex items-end justify-between pt-1">
                            <div>
                                <div class="text-xs font-medium text-[#60706D]">Total Pembayaran</div>
                                <div class="mt-0.5 text-2xl font-extrabold tabular-nums text-[#005E50]">
                                    {{ formatRupiah(payableAmount) }}
                                </div>
                            </div>
                            <span class="text-[11px] font-bold text-[#7D8A87]">{{ methodBadgeLabel }}</span>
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
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[var(--galaksi-accent)] px-6 py-3.5 text-sm font-extrabold text-white shadow-md transition hover:bg-[var(--galaksi-accent-hover)] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                            <span>{{ isSubmittingOrder ? 'Menyiapkan Pembayaran...' : `Lanjut ${paymentActionLabel}` }}</span>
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

        <!-- TAB 2: E-TICKET SAYA (QR DIGITAL PASS) -->
        <div v-else class="px-4 pb-16 pt-4 lg:mt-8 lg:px-0 lg:pb-0 lg:pt-0">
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
                            class="shadow-xs flex h-9 shrink-0 cursor-pointer items-center justify-center rounded-full bg-[var(--galaksi-accent)] px-4 text-xs font-extrabold text-white transition hover:bg-[var(--galaksi-accent-hover)] active:scale-95 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400 disabled:shadow-none sm:px-5"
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
                            Kelola di Beranda →
                        </Link>
                        <Link href="/bazar" class="font-extrabold text-[#007B69] transition hover:text-[#005E50] hover:underline">
                            Pesan Bazar Kuliner →
                        </Link>
                    </template>
                </DigitalTicketPass>
            </div>
        </div>
    </main>

    <!-- Mobile Sticky Bottom Primary CTA Dock (< 1024px, hidden when paid sales not open for paid tiers) -->
    <div
        v-if="activeTab === 'order' && (selectedTier.code === 'VVIP' || eventMeta.ticketSalesOpen || !isVisitorLoggedIn)"
        class="fixed inset-x-0 bottom-0 z-30 border-t border-black/[0.04] bg-white/95 px-5 pb-[max(0.9rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur-md lg:hidden"
    >
        <div class="mx-auto flex w-full max-w-xl items-center gap-3">
            <button
                v-if="selectedTier.code === 'VVIP' || eventMeta.ticketSalesOpen"
                type="button"
                @click="handlePrimaryMobileCta"
                class="flex h-[52px] flex-1 cursor-pointer items-center justify-center rounded-full bg-[#F47B25] px-6 text-[15.5px] font-bold text-white shadow-[0_8px_22px_rgba(244,123,37,0.28)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-50"
            >
                <template v-if="selectedTier.code === 'VVIP'">
                    {{ isParentAuth ? 'Pilih Kursi VVIP' : 'Masuk Wali Murid' }}
                </template>
                <template v-else-if="totalTicketQty > 0"> Checkout • {{ formatRupiah(payableAmount) }} </template>
                <template v-else> Pesan {{ shortTierName(selectedTier) }} </template>
            </button>

            <button
                v-if="!isVisitorLoggedIn"
                type="button"
                @click="activeTab = 'my'"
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
                    <div v-if="selectedSeatCodes.length > 0" class="flex flex-wrap items-center gap-1 pt-1 text-[10.5px]">
                        <span class="font-bold text-slate-600">Kursi:</span>
                        <span
                            v-for="code in selectedSeatCodes"
                            :key="`mob-chip-${code}`"
                            class="rounded-full bg-white px-2 py-0.5 font-mono font-extrabold text-[#005E50] ring-1 ring-[#007B69]/25"
                        >
                            {{ code }}
                        </span>
                    </div>
                    <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-[11px] text-slate-500">
                        <span>Biaya Transaksi</span>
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

                    <PaymentMethodSelector
                        :mode="paymentModeOption"
                        :va-channels="vaChannels"
                        v-model:payment-method="paymentMethod"
                        v-model:payment-channel="paymentChannel"
                        :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                        :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                        :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
                        compact
                    />

                    <div v-if="!eventMeta.ticketSalesOpen" class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900">
                        <div class="flex items-start gap-2">
                            <Clock class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                            <div class="space-y-1">
                                <div class="font-extrabold">Jadwal Pembelian {{ ticketPurchaseStatus.audience_label }}</div>
                                <p class="leading-relaxed">{{ ticketPurchaseStatus.message }}</p>
                                <p v-if="!isParentAuth && scheduleOverview?.parent?.is_open" class="font-bold text-[#005E50]">
                                    Akses pembelian Wali Murid SAANS sudah dibuka —
                                    <Link :href="waliMuridHref" class="underline">Masuk / Tautkan Data Wali Murid</Link>.
                                </p>
                            </div>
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
                            <span>{{ isSubmittingOrder ? 'Menyiapkan Pembayaran...' : `${paymentActionLabel} ${formatRupiah(payableAmount)}` }}</span>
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
                    <div v-if="selectedSeatCodes.length > 0" class="flex flex-wrap items-center gap-1 pt-0.5 text-[10.5px] font-bold">
                        <span>Kursi:</span>
                        <span
                            v-for="code in selectedSeatCodes"
                            :key="`auth-chip-${code}`"
                            class="rounded-full bg-white px-2 py-0.5 font-mono text-[#064E3B] ring-1 ring-[#007B69]/25"
                        >
                            {{ code }}
                        </span>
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
</template>
