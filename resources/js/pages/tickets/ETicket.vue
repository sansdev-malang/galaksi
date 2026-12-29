<script setup lang="ts">
import AuditoriumSeatPicker, { type VipSeatMapPayload } from '@/components/AuditoriumSeatPicker.vue';
import DigitalTicketPass from '@/components/DigitalTicketPass.vue';
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import { useTicketPriceDisplay } from '@/composables/useTicketPriceDisplay';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { wristbandLabel } from '@/lib/galaksiFormat';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Armchair,
    ArrowLeft,
    Calendar,
    CheckCircle2,
    ChevronLeft,
    Clock,
    Crown,
    KeyRound,
    LoaderCircle,
    Lock,
    Mail,
    MapPin,
    Minus,
    Phone,
    Plus,
    QrCode,
    Search,
    Send,
    ShoppingBag,
    Sparkles,
    Ticket,
    TriangleAlert,
    User,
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
    wristband_label?: string | null;
    ticket_type_label?: string | null;
    open_gate_label?: string | null;
    zone_label?: string | null;
    benefits: string[];
}

interface DemoBuyerAccount {
    name: string;
    email: string;
    phone?: string | null;
    role?: string;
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
    demoPasswordHint?: string;
    canResetPassword?: boolean;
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
    demoPasswordHint: '',
    canResetPassword: true,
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
    ticketTypeLabel: string;
    zoneLabel: string;
    price: number;
    parentPrice?: number;
    minPrice?: number;
    isPublicPurchasable: boolean;
    wristbandColor: 'emerald' | 'sky' | 'violet' | 'amber';
    wristbandLabel?: string | null;
    openGateLabel?: string | null;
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
    wristbandLabel?: string | null;
    openGateLabel?: string | null;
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
        ticketTypeLabel: 'Per Kursi',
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
        subtitle: 'Barisan Belakang VVIP & VIP 1 dengan sudut pandang luas ke seluruh panggung utama.',
        ticketTypeLabel: 'Per Kursi',
        zoneLabel: 'Baris Belakang Zona VIP',
        price: 100000,
        parentPrice: 75000,
        isPublicPurchasable: true,
        wristbandColor: 'sky',
        available: 240,
        total: 240,
        benefits: ['Gelang Biru Safir', 'Zona Baris Belakang VIP 2', 'Akses Jalur Masuk VIP'],
    },
    {
        id: 3,
        code: 'VIP1',
        name: 'VIP 1 (Merah Marun)',
        subtitle: 'Barisan Depan VIP menghadap langsung ke pusat pertunjukan.',
        ticketTypeLabel: 'Per Kursi',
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
        ticketTypeLabel: 'Paket 2 Kursi',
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
            ticketTypeLabel: db.ticket_type_label?.trim() || fb.ticketTypeLabel,
            zoneLabel: db.zone_label?.trim() || fb.zoneLabel,
            price: db.public_price > 0 ? db.public_price : fb.price,
            parentPrice: db.kk_upgrade_price >= 0 ? db.kk_upgrade_price : fb.parentPrice,
            minPrice: db.min_price > 0 ? db.min_price : fb.minPrice,
            isPublicPurchasable: db.is_public_purchasable ?? fb.isPublicPurchasable,
            wristbandColor: normalizeTierColor(db.wristband_color ?? fb.wristbandColor),
            wristbandLabel: db.wristband_label?.trim() || null,
            openGateLabel: db.open_gate_label?.trim() || null,
            available: db.available_quota,
            total: db.quota,
            benefits: db.benefits && db.benefits.length > 0 ? db.benefits : fb.benefits,
        };
    });
});

const activeTab = ref<'order' | 'my'>(props.initialTab);

const defaultTierCode: 'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP' =
    props.initialTier === 'FESTIVAL' || props.initialTier === 'VIP1' || props.initialTier === 'VVIP' || props.initialTier === 'VIP2'
        ? props.initialTier
        : 'FESTIVAL';

const selectedTierCode = ref<'FESTIVAL' | 'VIP2' | 'VIP1' | 'VVIP'>(defaultTierCode);

const tierQuantities = ref<Record<string, number>>({
    FESTIVAL: 0,
    VIP2: 0,
    VIP1: 0,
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
const { isTicketPriceMasked, formatTicketPrice, maskTicketBenefit } = useTicketPriceDisplay();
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
const draftSeatCodes = ref<string[]>([]);
const draftVip1Qty = ref(0);
const draftVip2Qty = ref(0);
const draftVip1MinFloor = ref(0);
const draftVip2MinFloor = ref(0);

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
            draftSeatCodes.value = draftSeatCodes.value.filter((code) => availableCodes.has(code));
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

function computeSyncedVipSelection(nextCodes: string[], prevCodes: string[], curV1Qty: number, curV2Qty: number, minV1Floor = 0, minV2Floor = 0) {
    const prevV1 = prevCodes.filter((c) => c.startsWith('VIP1-')).length;
    const prevV2 = prevCodes.filter((c) => c.startsWith('VIP2-')).length;
    const nextV1Raw = nextCodes.filter((c) => c.startsWith('VIP1-'));
    const nextV2Raw = nextCodes.filter((c) => c.startsWith('VIP2-'));

    const festivalQty = tierQuantities.value.FESTIVAL || 0;
    const vip1Avail = publicOrderTiers.value.find((t) => t.code === 'VIP1')?.available ?? 0;
    const vip2Avail = publicOrderTiers.value.find((t) => t.code === 'VIP2')?.available ?? 0;

    const maxV1 = Math.max(0, Math.min(5 - festivalQty, vip1Avail));
    const clampedV1 = nextV1Raw.slice(0, maxV1);
    let nextV1Qty = curV1Qty;
    if (clampedV1.length > curV1Qty) {
        nextV1Qty = clampedV1.length;
    } else if (clampedV1.length < prevV1) {
        nextV1Qty = Math.max(minV1Floor, clampedV1.length, curV1Qty - (prevV1 - clampedV1.length));
    }

    const maxV2 = Math.max(0, Math.min(5 - festivalQty - nextV1Qty, vip2Avail));
    const clampedV2 = nextV2Raw.slice(0, maxV2);
    let nextV2Qty = curV2Qty;
    if (clampedV2.length > curV2Qty) {
        nextV2Qty = clampedV2.length;
    } else if (clampedV2.length < prevV2) {
        nextV2Qty = Math.max(minV2Floor, clampedV2.length, curV2Qty - (prevV2 - clampedV2.length));
    }

    return {
        vip1Qty: nextV1Qty,
        vip2Qty: nextV2Qty,
        seatCodes: [...clampedV1, ...clampedV2],
    };
}

function handleSeatCodesUpdate(nextCodes: string[]) {
    if (!eventMeta.value.ticketSalesOpen) {
        selectedSeatCodes.value = [];
        return;
    }

    const synced = computeSyncedVipSelection(nextCodes, selectedSeatCodes.value, tierQuantities.value.VIP1 || 0, tierQuantities.value.VIP2 || 0);
    tierQuantities.value.VIP1 = synced.vip1Qty;
    tierQuantities.value.VIP2 = synced.vip2Qty;
    selectedSeatCodes.value = synced.seatCodes;
    formError.value = '';
}

function removeSelectedSeatCode(code: string) {
    handleSeatCodesUpdate(selectedSeatCodes.value.filter((c) => c !== code));
}

const draftVip1SelectedCodes = computed(() => draftSeatCodes.value.filter((c) => c.startsWith('VIP1-')));
const draftVip2SelectedCodes = computed(() => draftSeatCodes.value.filter((c) => c.startsWith('VIP2-')));
const draftNeedsSeatSelection = computed(() => draftVip1Qty.value + draftVip2Qty.value > 0);
const draftAllRequiredSeatsPicked = computed(
    () => draftVip1SelectedCodes.value.length === draftVip1Qty.value && draftVip2SelectedCodes.value.length === draftVip2Qty.value,
);
const draftTotalTicketQty = computed(() => (tierQuantities.value.FESTIVAL || 0) + draftVip1Qty.value + draftVip2Qty.value);
const sheetFocusTier = computed<'VIP1' | 'VIP2' | null>(() =>
    selectedTier.value.code === 'VIP1' || selectedTier.value.code === 'VIP2' ? selectedTier.value.code : null,
);
const draftDisplaySeatCodes = computed(() => {
    if (sheetFocusTier.value === 'VIP1') return draftVip1SelectedCodes.value;
    if (sheetFocusTier.value === 'VIP2') return draftVip2SelectedCodes.value;
    return draftSeatCodes.value;
});

function openMobileSeatSheet() {
    draftSeatCodes.value = [...selectedSeatCodes.value];
    draftVip1Qty.value = vip1Qty.value;
    draftVip2Qty.value = vip2Qty.value;
    draftVip1MinFloor.value = vip1Qty.value;
    draftVip2MinFloor.value = vip2Qty.value;
    showMobileSeatSheet.value = true;
}

function handleDraftSeatCodesUpdate(nextCodes: string[]) {
    if (!eventMeta.value.ticketSalesOpen) {
        draftSeatCodes.value = [];
        return;
    }

    const synced = computeSyncedVipSelection(
        nextCodes,
        draftSeatCodes.value,
        draftVip1Qty.value,
        draftVip2Qty.value,
        draftVip1MinFloor.value,
        draftVip2MinFloor.value,
    );
    draftVip1Qty.value = synced.vip1Qty;
    draftVip2Qty.value = synced.vip2Qty;
    draftSeatCodes.value = synced.seatCodes;
}

function removeDraftSeatCode(code: string) {
    handleDraftSeatCodesUpdate(draftSeatCodes.value.filter((c) => c !== code));
}

function closeMobileSeatSheetWithoutSaving() {
    showMobileSeatSheet.value = false;
}

function commitMobileSeatSheet() {
    if (eventMeta.value.ticketSalesOpen) {
        tierQuantities.value.VIP1 = draftVip1Qty.value;
        tierQuantities.value.VIP2 = draftVip2Qty.value;
        selectedSeatCodes.value = [...draftSeatCodes.value];
        formError.value = '';
    }
    showMobileSeatSheet.value = false;
}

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

// Guest Auth Modal (Login / Register / Forgot Password before creating QRIS)
const showAuthModal = ref(false);
const authModalTab = ref<'login' | 'register' | 'forgot'>('login');
const modalForgotSentMessage = ref('');
const isAuthModalTyping = ref(false);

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

const modalForgotForm = useForm({
    email: '',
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
    modalLoginForm.clearErrors();
    modalRegisterForm.clearErrors();
    modalForgotForm.clearErrors();
    modalForgotSentMessage.value = '';
    modalLoginForm.email = buyerEmail.value.trim();
    modalLoginForm.password = '';
    modalRegisterForm.name = buyerName.value.trim();
    modalRegisterForm.phone = buyerPhone.value.trim();
    modalRegisterForm.email = buyerEmail.value.trim();
    modalRegisterForm.password = '';
    modalRegisterForm.password_confirmation = '';
    modalForgotForm.email = '';
    authModalTab.value = 'login';
    isAuthModalTyping.value = false;
    showAuthModal.value = true;
}

function switchAuthModalTab(tab: 'login' | 'register' | 'forgot') {
    isAuthModalTyping.value = false;
    authModalTab.value = tab;
    modalForgotSentMessage.value = '';
    modalLoginForm.clearErrors();
    modalRegisterForm.clearErrors();
    modalForgotForm.clearErrors();
    if (tab === 'forgot') {
        modalForgotForm.email = '';
    }
}

function handleAuthModalBack() {
    if (authModalTab.value === 'login') {
        showAuthModal.value = false;
        return;
    }
    switchAuthModalTab('login');
}

function fillCheckoutDemo(acc: DemoBuyerAccount) {
    modalLoginForm.email = acc.phone || acc.email;
    if (props.demoPasswordHint) {
        modalLoginForm.password = props.demoPasswordHint;
    }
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

function submitModalForgotPassword() {
    modalForgotSentMessage.value = '';
    modalForgotForm.post(route('password.email'), {
        preserveScroll: true,
        onSuccess: () => {
            modalForgotSentMessage.value = 'Tautan atur ulang kata sandi telah dikirim jika email atau nomor WhatsApp terdaftar.';
        },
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

function tierAccent(color: string | null | undefined) {
    switch (normalizeTierColor(color)) {
        case 'sky':
            return {
                heroStrip: 'bg-[#1D3B66]',
                pillBadge: 'bg-[#E0F2FE] text-[#075985]',
                solidBg: 'bg-[#155E95] text-white hover:bg-[#114B78]',
                solidShadow: 'shadow-[0_8px_22px_rgba(21,94,149,0.28)]',
                qtyBtnHover: 'hover:bg-[#155E95] hover:text-white',
                activeCard: 'bg-[#F2F8FD] ring-2 ring-[#155E95]/45',
                softBox: 'bg-[#F2F8FD] ring-1 ring-[#155E95]/20',
                softSurface: 'bg-[#F1F7FC]',
                text: 'text-[#155E95]',
                iconText: 'text-[#155E95]',
                dot: 'bg-[#155E95]',
                outlineBtn: 'border-[#155E95]/40 text-[#155E95] hover:bg-[#F2F8FD]',
            };
        case 'violet':
            return {
                heroStrip: 'bg-[#5E1D24]',
                pillBadge: 'bg-[#FEE2E2] text-[#991B1B]',
                solidBg: 'bg-[#991B1B] text-white hover:bg-[#7F1D1D]',
                solidShadow: 'shadow-[0_8px_22px_rgba(153,27,27,0.28)]',
                qtyBtnHover: 'hover:bg-[#991B1B] hover:text-white',
                activeCard: 'bg-[#FDF4F4] ring-2 ring-[#B91C1C]/40',
                softBox: 'bg-[#FDF4F4] ring-1 ring-[#B91C1C]/20',
                softSurface: 'bg-[#FDF3F3]',
                text: 'text-[#991B1B]',
                iconText: 'text-[#B91C1C]',
                dot: 'bg-[#B91C1C]',
                outlineBtn: 'border-[#B91C1C]/40 text-[#991B1B] hover:bg-[#FDF4F4]',
            };
        case 'amber':
            return {
                heroStrip: 'bg-[#4E3412]',
                pillBadge: 'bg-[#FEF3C7] text-[#92400E]',
                solidBg: 'bg-[#B87D14] text-white hover:bg-[#9A670E]',
                solidShadow: 'shadow-[0_8px_22px_rgba(184,125,20,0.28)]',
                qtyBtnHover: 'hover:bg-[#B87D14] hover:text-white',
                activeCard: 'bg-[#FDF9EE] ring-2 ring-[#D4A024]/55',
                softBox: 'bg-[#FDF9EE] ring-1 ring-[#D4A024]/30',
                softSurface: 'bg-[#FDF8EC]',
                text: 'text-[#9A6E14]',
                iconText: 'text-[#B87D14]',
                dot: 'bg-[#D4A024]',
                outlineBtn: 'border-[#D4A024]/45 text-[#9A6E14] hover:bg-[#FDF9EE]',
            };
        default:
            return {
                heroStrip: 'bg-[#064E3B]',
                pillBadge: 'bg-[#D1FAE5] text-[#065F46]',
                solidBg: 'bg-[#007B69] text-white hover:bg-[#006153]',
                solidShadow: 'shadow-[0_8px_22px_rgba(0,123,105,0.28)]',
                qtyBtnHover: 'hover:bg-[#007B69] hover:text-white',
                activeCard: 'bg-[#F3FAF8] ring-2 ring-[#007B69]/45',
                softBox: 'bg-[#F3FAF8] ring-1 ring-[#007B69]/20',
                softSurface: 'bg-[#F2F9F6]',
                text: 'text-[#006858]',
                iconText: 'text-[#007B69]',
                dot: 'bg-[#007B69]',
                outlineBtn: 'border-[#007B69]/40 text-[#006858] hover:bg-[#F3FAF8]',
            };
    }
}

const showMobileCheckoutSheet = ref(false);
const showMobileSeatSheet = ref(false);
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
            return 'bg-[#064E3B]';
    }
}

const TIER_THUMB_IMAGES: Record<StaticTier['code'], string> = {
    FESTIVAL: '/images/icon-tiket/festival.png',
    VIP2: '/images/icon-tiket/vip2.png',
    VIP1: '/images/icon-tiket/vip1.png',
    VVIP: '/images/icon-tiket/vvip.png',
};

function tierThumbImage(code: StaticTier['code']): string {
    return TIER_THUMB_IMAGES[code] ?? '/images/icon-tiket/festival.png';
}

function tierCategoryPill(tier: StaticTier): string {
    if (tier.code === 'VVIP') return 'Wali Murid • Baris Depan';
    if (tier.code === 'VIP1') return 'Tiket Umum • Depan VIP';
    if (tier.code === 'VIP2') return 'Tiket Umum • Baris Belakang VIP';
    return 'Tiket Umum • Zona Utama';
}

const backFallbackHref = computed(() => {
    if (isParentAuth.value) return '/parent/dashboard';
    const token = page.props.auth?.buyer?.portal_token;
    if (token) return `/my/${token}`;
    if (props.portalUrl) return props.portalUrl;
    return '/';
});

function goBackFromTicket() {
    if (typeof window !== 'undefined' && window.history.length > 1) {
        try {
            const refUrl = document.referrer ? new URL(document.referrer) : null;
            if (refUrl && refUrl.origin === window.location.origin && refUrl.pathname !== window.location.pathname) {
                const beforeHref = window.location.href;
                window.history.back();
                window.setTimeout(() => {
                    if (window.location.href === beforeHref) {
                        router.visit(backFallbackHref.value);
                    }
                }, 180);
                return;
            }
        } catch {
            // Invalid referrer URL: fall through to explicit route visit
        }
    }
    router.visit(backFallbackHref.value);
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
        showMobileSeatSheet.value = true;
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
        <div class="min-h-dvh bg-white lg:hidden">
            <!-- Fixed Back Button (stays accessible while scrolling) -->
            <div
                class="pointer-events-none fixed inset-x-0 top-0 z-30 mx-auto flex max-w-xl items-center justify-start px-4 pt-[max(1rem,calc(env(safe-area-inset-top)+0.5rem))]"
            >
                <button
                    type="button"
                    @click="goBackFromTicket"
                    aria-label="Kembali ke Beranda"
                    class="pointer-events-auto flex h-11 w-11 cursor-pointer items-center justify-center rounded-full bg-white/95 text-[#1E242B] shadow-[0_6px_18px_rgba(15,23,42,0.14)] backdrop-blur-sm transition active:scale-95"
                >
                    <ArrowLeft class="h-5 w-5 stroke-[2.2]" />
                </button>
            </div>

            <!-- Fixed Full-Bleed Illustrated Hero -->
            <section class="fixed inset-x-0 top-0 z-0 mx-auto h-[272px] w-full max-w-xl overflow-hidden bg-[#fbf0ce] sm:h-[300px]">
                <img
                    src="/images/hero-eticket.png"
                    alt="Suasana Gerbang Festival GALAKSI 2027"
                    width="864"
                    height="562"
                    decoding="sync"
                    fetchpriority="high"
                    class="h-full w-full object-contain object-center pb-6 pt-2"
                />
                <div class="pointer-events-none absolute inset-x-0 top-0 h-16" />
            </section>

            <!-- Spacer for fixed hero height -->
            <div class="h-[272px] sm:h-[300px]" aria-hidden="true" />

            <!-- Sticky Sheet Wrapper: stops scrolling at top-[...] so hero top & back button remain visible, while inner white sheet scrolls independently -->
            <div
                class="sticky top-[max(1.25rem,calc(env(safe-area-inset-top)+0.75rem))] z-10 -mt-6 flex h-[calc(100dvh-max(1.25rem,calc(env(safe-area-inset-top)+0.75rem)))] flex-col"
            >
                <!-- Warm Dark Status Bar Strip (matching Wandr "55 min wait | 60 in queue") -->
                <div
                    :class="[
                        'relative z-10 flex shrink-0 items-center justify-center gap-4 rounded-t-[26px] px-5 pb-10 pt-3.5 text-[14px] text-white transition-colors duration-200',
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
                            selectedTier.code === 'VVIP' ? formatTicketPrice(selectedTier.minPrice ?? 1000000) : formatTicketPrice(selectedTier.price)
                        }}</strong>
                        <span class="ml-1 text-white/80">{{ selectedTier.code === 'VVIP' ? 'min. 2 kursi' : '/ tiket' }}</span>
                    </span>
                </div>

                <!-- Main White Rounded-Top Sheet (scrolls independently when content overflows) -->
                <div class="relative z-20 -mt-6 min-h-0 flex-1 overflow-y-auto rounded-t-[28px] bg-white px-5 pb-28 pt-5">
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
                            <div
                                :class="[
                                    'mt-1.5 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[12.5px] font-semibold transition-colors',
                                    tierAccent(selectedTier.wristbandColor).pillBadge,
                                ]"
                            >
                                <span :class="['h-2 w-2 shrink-0 rounded-full', tierAccent(selectedTier.wristbandColor).dot]" />
                                <span>{{ tierCategoryPill(selectedTier) }}</span>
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
                                    ? [tierAccent(tier.wristbandColor).solidBg, 'shadow-sm']
                                    : 'bg-[#F3F4F6] text-[#4B5563] hover:bg-[#E5E7EB]',
                            ]"
                        >
                            <span
                                :class="[
                                    'h-2 w-2 shrink-0 rounded-full',
                                    selectedTierCode === tier.code ? 'bg-white/90' : tierAccent(tier.wristbandColor).dot,
                                ]"
                            />
                            <span>{{ shortPillLabel(tier) }}</span>
                            <span
                                v-if="tier.code !== 'VVIP' && (tierQuantities[tier.code] || 0) > 0"
                                :class="[
                                    'flex h-4 min-w-[16px] items-center justify-center rounded-full px-1 text-[10px] font-bold tabular-nums',
                                    selectedTierCode === tier.code ? 'bg-white/25 text-white' : tierAccent(tier.wristbandColor).pillBadge,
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
                                Acara berlangsung {{ eventMeta.dateLabel }} di {{ eventMeta.venueName }}. Setelah pembayaran terkonfirmasi, QR
                                e-Ticket langsung aktif dan dapat ditukarkan menjadi gelang akses saat {{ eventMeta.openGate }}.
                            </template>
                            <button
                                type="button"
                                @click="descExpanded = !descExpanded"
                                :class="['ml-1 cursor-pointer whitespace-nowrap font-semibold', tierAccent(selectedTier.wristbandColor).text]"
                            >
                                {{ descExpanded ? 'ringkas' : 'baca selengkapnya...' }}
                            </button>
                        </p>
                    </section>

                    <!-- Soft Tier-Tinted Card: Quantity Stepper (shown for non-VVIP when sales schedule is open) -->
                    <section
                        v-if="selectedTier.code !== 'VVIP' && eventMeta.ticketSalesOpen"
                        :class="['mt-5 rounded-[20px] px-3.5 py-3.5 transition-colors', tierAccent(selectedTier.wristbandColor).softSurface]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    :class="[
                                        'flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white shadow-sm',
                                        tierAccent(selectedTier.wristbandColor).iconText,
                                    ]"
                                >
                                    <Ticket class="h-[18px] w-[18px] stroke-[1.9]" />
                                </span>
                                <div class="min-w-0">
                                    <div class="text-[14px] font-bold leading-tight text-[#1E242B]">Jumlah Tiket</div>
                                    <div class="mt-0.5 whitespace-nowrap text-[11.5px] tabular-nums tracking-[-0.01em] text-[#6E7782]">
                                        <template v-if="totalTicketQty > 0">
                                            {{ totalTicketQty }} / 5 dipilih • {{ formatTicketPrice(payableAmount) }}
                                        </template>
                                        <template v-else>Maks. 5 tiket per transaksi</template>
                                    </div>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-1 rounded-full bg-white p-1 shadow-sm">
                                <button
                                    type="button"
                                    @click="adjustTierQty(selectedTier.code, -1)"
                                    :disabled="(tierQuantities[selectedTier.code] || 0) <= 0"
                                    aria-label="Kurangi jumlah"
                                    class="flex h-[30px] w-[30px] cursor-pointer items-center justify-center rounded-full text-[#1E242B] transition hover:bg-slate-100 active:scale-90 disabled:opacity-35"
                                >
                                    <Minus class="h-3.5 w-3.5" />
                                </button>
                                <span class="w-[18px] text-center text-[13.5px] font-bold tabular-nums text-[#1E242B]">
                                    {{ tierQuantities[selectedTier.code] || 0 }}
                                </span>
                                <button
                                    type="button"
                                    @click="adjustTierQty(selectedTier.code, 1)"
                                    :disabled="totalTicketQty >= 5 || (tierQuantities[selectedTier.code] || 0) >= selectedTier.available"
                                    aria-label="Tambah jumlah"
                                    :class="[
                                        'flex h-[30px] w-[30px] cursor-pointer items-center justify-center rounded-full transition active:scale-90 disabled:opacity-40',
                                        tierAccent(selectedTier.wristbandColor).solidBg,
                                    ]"
                                >
                                    <Plus class="h-3.5 w-3.5" />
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

                    <!-- Mobile Seat Selection Card (Opens Fullscreen Sheet) -->
                    <div
                        v-if="(eventMeta.ticketSalesOpen && needsSeatSelection) || selectedTier.code === 'VIP1' || selectedTier.code === 'VIP2'"
                        id="mobile-vip-seat-picker"
                        :class="[
                            'mt-5 rounded-2xl border p-4 transition-colors',
                            eventMeta.ticketSalesOpen && needsSeatSelection && !allRequiredSeatsPicked
                                ? 'border-amber-300 bg-amber-50/55'
                                : eventMeta.ticketSalesOpen && needsSeatSelection && allRequiredSeatsPicked
                                  ? 'border-[#007B69]/35 bg-[#EBF6F3]/60'
                                  : 'border-slate-200 bg-[#F8FAF9]',
                        ]"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <h3 class="text-[13px] font-extrabold text-[#1E242B]">Kursi Auditorium</h3>
                                <p
                                    :class="[
                                        'mt-0.5 text-[11.5px] leading-snug text-[#5C6570]',
                                        eventMeta.ticketSalesOpen && needsSeatSelection ? '' : 'truncate whitespace-nowrap',
                                    ]"
                                >
                                    <template v-if="eventMeta.ticketSalesOpen && needsSeatSelection">
                                        Pilih kursi per sayap (Kiri / Kanan) pada tampilan penuh agar lebih lega.
                                    </template>
                                    <template v-else-if="eventMeta.ticketSalesOpen">
                                        Buka denah &amp; klik kursi langsung (jumlah tiket otomatis bertambah).
                                    </template>
                                    <template v-else> Lihat pratinjau posisi &amp; ketersediaan kursi. </template>
                                </p>
                            </div>
                            <span
                                v-if="eventMeta.ticketSalesOpen && needsSeatSelection"
                                :class="[
                                    'shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-extrabold tabular-nums',
                                    allRequiredSeatsPicked ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800',
                                ]"
                            >
                                {{ selectedSeatCodes.length }}/{{ vip1Qty + vip2Qty }}
                            </span>
                        </div>

                        <div v-if="eventMeta.ticketSalesOpen && selectedSeatCodes.length > 0" class="mt-2.5 flex flex-wrap gap-1.5">
                            <button
                                v-for="code in selectedSeatCodes"
                                :key="`mob-trigger-chip-${code}`"
                                type="button"
                                @click="removeSelectedSeatCode(code)"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-white px-2.5 py-1 font-mono text-[11px] font-extrabold text-[#064E3B] ring-1 ring-[#007B69]/30 active:scale-95"
                            >
                                <span>{{ code }}</span>
                                <X class="h-3 w-3 text-[#60706D]" />
                            </button>
                        </div>

                        <button
                            type="button"
                            @click="openMobileSeatSheet"
                            :class="[
                                'mt-3 flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl text-[13px] font-extrabold transition active:scale-[0.99]',
                                eventMeta.ticketSalesOpen && needsSeatSelection && !allRequiredSeatsPicked
                                    ? 'bg-[#007B69] text-white shadow-sm hover:bg-[#006153]'
                                    : 'border border-[#007B69]/30 bg-white text-[#005E50] hover:bg-[#EBF6F3]',
                            ]"
                        >
                            <Armchair class="h-4 w-4" />
                            <span v-if="eventMeta.ticketSalesOpen && needsSeatSelection && !allRequiredSeatsPicked">
                                Pilih Kursi di Denah Auditorium →
                            </span>
                            <span v-else-if="eventMeta.ticketSalesOpen && needsSeatSelection && allRequiredSeatsPicked">
                                Ubah Nomor Kursi ({{ selectedSeatCodes.length }}/{{ vip1Qty + vip2Qty }}) →
                            </span>
                            <span v-else-if="eventMeta.ticketSalesOpen">Pilih Kursi di Denah Auditorium →</span>
                            <span v-else>Lihat Denah Kursi Auditorium →</span>
                        </button>
                    </div>

                    <!-- Ketentuan & Fasilitas (aligned spec grid + facilities checklist) -->
                    <section class="mt-6">
                        <h2 class="text-[16px] font-bold tracking-[-0.015em] text-[#1E242B]">Ketentuan &amp; Fasilitas</h2>
                        <div class="mt-2.5 divide-y divide-black/[0.06] rounded-2xl border border-black/[0.06] bg-[#FAFBFB] px-3.5">
                            <div class="grid grid-cols-[18px_94px_minmax(0,1fr)] items-start gap-x-2.5 py-3 text-[13.5px]">
                                <Ticket :class="['mt-[1px] h-[18px] w-[18px]', tierAccent(selectedTier.wristbandColor).iconText]" />
                                <span class="text-[#5C6570]">Jenis Tiket</span>
                                <strong class="font-bold leading-snug text-[#1E242B]">{{ selectedTier.ticketTypeLabel }}</strong>
                            </div>
                            <div class="grid grid-cols-[18px_94px_minmax(0,1fr)] items-start gap-x-2.5 py-3 text-[13.5px]">
                                <Sparkles :class="['mt-[1px] h-[18px] w-[18px]', tierAccent(selectedTier.wristbandColor).iconText]" />
                                <span class="text-[#5C6570]">Gelang Akses</span>
                                <strong class="font-bold leading-snug text-[#1E242B]">
                                    {{ wristbandLabel(selectedTier.wristbandColor, selectedTier.wristbandLabel)
                                    }}<span
                                        :class="['ml-1.5 inline-block h-2 w-2 rounded-full align-[1px]', tierAccent(selectedTier.wristbandColor).dot]"
                                    />
                                </strong>
                            </div>
                            <div class="grid grid-cols-[18px_94px_minmax(0,1fr)] items-start gap-x-2.5 py-3 text-[13.5px]">
                                <Clock :class="['mt-[1px] h-[18px] w-[18px]', tierAccent(selectedTier.wristbandColor).iconText]" />
                                <span class="text-[#5C6570]">Open Gate</span>
                                <strong class="font-bold leading-snug text-[#1E242B]">{{
                                    (selectedTier.openGateLabel || eventMeta.openGate).replace(/^Open Gate\s*/i, '')
                                }}</strong>
                            </div>
                            <div class="grid grid-cols-[18px_94px_minmax(0,1fr)] items-start gap-x-2.5 py-3 text-[13.5px]">
                                <MapPin :class="['mt-[1px] h-[18px] w-[18px]', tierAccent(selectedTier.wristbandColor).iconText]" />
                                <span class="text-[#5C6570]">Zona</span>
                                <strong class="font-bold leading-snug text-[#1E242B]">{{ selectedTier.zoneLabel }}</strong>
                            </div>
                        </div>

                        <div
                            v-if="selectedTier.benefits.length > 0"
                            class="mt-2.5 divide-y divide-black/[0.05] rounded-2xl border border-black/[0.06] bg-white px-3.5"
                        >
                            <div
                                v-for="b in selectedTier.benefits"
                                :key="`mob-b-${selectedTier.code}-${b}`"
                                class="flex items-start gap-2.5 py-3 text-[13.5px]"
                            >
                                <CheckCircle2 :class="['mt-[2px] h-[18px] w-[18px] shrink-0', tierAccent(selectedTier.wristbandColor).iconText]" />
                                <span class="font-medium leading-snug text-[#2A323D]">{{ maskTicketBenefit(b) }}</span>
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
        </div>

        <!-- TAB 1: PESAN TIKET — DESKTOP EDITORIAL SPLIT + FULL-WIDTH SEAT MAP (>= 1024px) -->
        <div v-if="activeTab === 'order'" class="mt-8 hidden space-y-7 lg:block">
            <div class="grid items-stretch gap-8 lg:grid-cols-12">
                <!-- Left Column: Tier Selection -->
                <div class="flex flex-col lg:col-span-7">
                    <div class="mb-3.5 flex items-baseline justify-between">
                        <h2 class="text-xs font-extrabold uppercase tracking-[0.15em] text-[#006858]">Pilih Kategori Kursi</h2>
                        <span class="text-xs font-medium text-[#7D8A87]">Maks. 5 tiket per transaksi</span>
                    </div>

                    <div class="space-y-2.5">
                        <div
                            v-for="tier in visibleTiers"
                            :key="tier.code"
                            role="button"
                            tabindex="0"
                            @click="selectTierFromCatalog(tier.code)"
                            @keydown.enter.prevent="selectTierFromCatalog(tier.code)"
                            @keydown.space.prevent="selectTierFromCatalog(tier.code)"
                            :class="[
                                'group flex w-full cursor-pointer flex-col gap-3 rounded-2xl p-4 text-left ring-1 transition sm:flex-row sm:items-center sm:justify-between sm:gap-4',
                                selectedTierCode === tier.code || (tierQuantities[tier.code] || 0) > 0
                                    ? tierAccent(tier.wristbandColor).activeCard
                                    : 'bg-white/85 ring-black/[0.06] hover:bg-[#FAFBF9]',
                            ]"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span :class="['h-2.5 w-2.5 shrink-0 rounded-full', tierDotColor(tier.wristbandColor)]" />
                                    <span class="text-sm font-extrabold text-[#14201E] sm:text-[15px]">
                                        {{ tier.name }}
                                    </span>
                                    <Crown v-if="tier.code === 'VVIP'" class="h-3.5 w-3.5 text-[#D4A024]" />
                                    <span
                                        v-if="tier.code === 'VVIP'"
                                        class="rounded-full bg-[#FCF2DC] px-2 py-0.5 text-[10px] font-extrabold text-[#9A6E14]"
                                    >
                                        Khusus Wali Murid
                                    </span>
                                    <span class="text-[11px] font-semibold text-[#7D8A87]">· Sisa {{ tier.available }} kursi</span>
                                </div>
                                <p class="mt-1 text-xs leading-relaxed text-[#546460]">
                                    {{ tier.subtitle }}
                                </p>
                                <div
                                    v-if="tier.benefits.length > 0"
                                    :class="['mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-[11px] font-semibold', tierAccent(tier.wristbandColor).text]"
                                >
                                    <span v-for="b in tier.benefits" :key="b" class="inline-flex items-center gap-1">
                                        <CheckCircle2 class="h-3 w-3 shrink-0" />
                                        {{ maskTicketBenefit(b) }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center justify-between gap-4 border-t border-black/[0.05] pt-2.5 sm:border-t-0 sm:pt-0">
                                <div class="sm:text-right">
                                    <div v-if="tier.code === 'VVIP'" class="text-sm font-extrabold tabular-nums text-[#9A6E14] sm:text-base">
                                        Min. {{ formatTicketPrice(tier.minPrice ?? 1000000) }}
                                    </div>
                                    <div v-else :class="['text-sm font-extrabold tabular-nums sm:text-base', tierAccent(tier.wristbandColor).text]">
                                        {{ formatTicketPrice(tier.price) }}
                                    </div>
                                    <div class="text-[10.5px] text-[#7D8A87]">
                                        {{
                                            tier.code === 'FESTIVAL'
                                                ? `${tier.ticketTypeLabel} · 2 Gratis Wali Murid`
                                                : tier.ticketTypeLabel.toLowerCase()
                                        }}
                                    </div>
                                </div>

                                <div
                                    v-if="tier.code !== 'VVIP' && eventMeta.ticketSalesOpen"
                                    @click.stop
                                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white p-1 ring-1 ring-black/[0.08]"
                                >
                                    <button
                                        type="button"
                                        @click="adjustTierQty(tier.code, -1)"
                                        :disabled="(tierQuantities[tier.code] || 0) <= 0"
                                        aria-label="Kurangi jumlah tiket"
                                        :class="[
                                            'flex h-7 w-7 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-[#14201E] transition disabled:opacity-35',
                                            tierAccent(tier.wristbandColor).qtyBtnHover,
                                        ]"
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
                                        aria-label="Tambah jumlah tiket"
                                        :class="[
                                            'flex h-7 w-7 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-[#14201E] transition disabled:opacity-35',
                                            tierAccent(tier.wristbandColor).qtyBtnHover,
                                        ]"
                                    >
                                        <Plus class="h-3 w-3" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Wali Murid Subtle Info Strip -->
                    <div
                        v-if="!isParentAuth"
                        class="mt-3.5 flex flex-col justify-between gap-3 rounded-2xl bg-[#FAF8F1] px-4 py-3 ring-1 ring-[#EAE3CE] sm:flex-row sm:items-center sm:px-5"
                    >
                        <div class="flex items-start gap-2.5">
                            <KeyRound class="mt-0.5 h-4 w-4 shrink-0 text-[#9A6E14]" />
                            <div class="text-xs leading-relaxed text-[#465552]">
                                <strong class="text-[#14201E]">Wali Murid SAANS?</strong> Otomatis mendapat 2 tiket Festival gratis, tarif khusus VIP
                                2 ({{ isTicketPriceMasked ? 'Rp ?K' : 'Rp 75.000' }}) &amp; VIP 1 ({{
                                    isTicketPriceMasked ? 'Rp ?K' : 'Rp 100.000'
                                }}), serta hak pesan Kursi VVIP melalui akun Anda.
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

                <!-- Right Column: Minimalist Checkout Summary (Equal height with left column) -->
                <div id="ticket-checkout-card" class="flex flex-col lg:col-span-5">
                    <div
                        v-if="selectedTier.code === 'VVIP'"
                        class="flex h-full flex-col justify-between rounded-3xl bg-white/95 p-5 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-6"
                    >
                        <div>
                            <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-3.5">
                                <div>
                                    <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                                        Khusus Wali Murid SAANS
                                    </span>
                                    <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">
                                        {{ selectedTier.name }}
                                    </h3>
                                </div>
                                <span class="rounded-full bg-[#FCF2DC] px-3 py-1 text-[11px] font-bold text-[#9A6E14]">
                                    {{ wristbandLabel(selectedTier.wristbandColor, selectedTier.wristbandLabel) }}
                                </span>
                            </div>

                            <div class="mt-4 rounded-2xl bg-[#FDF9EE] p-4 ring-1 ring-[#EFE2BD]">
                                <div class="flex items-start gap-3">
                                    <Crown class="mt-0.5 h-5 w-5 shrink-0 text-[#B87D14]" />
                                    <div class="text-xs leading-relaxed text-[#4E4226]">
                                        <p class="font-bold text-[#14201E]">Kursi VVIP hanya tersedia untuk Wali Murid SAANS.</p>
                                        <p class="mt-1">
                                            Sekali transaksi langsung mendapat <strong>2 tiket VVIP</strong> (posisi kursi terbaik ditentukan oleh
                                            panitia) dengan nominal total minimal
                                            <strong>{{ formatTicketPrice(selectedTier.minPrice ?? 1000000) }}</strong> setelah menautkan data siswa
                                            Wali Murid. Bonus <strong>2× Voucher Bazar Rp 25.000</strong>.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 space-y-3 border-t border-[#F0EFEA] pt-4">
                            <div class="flex items-baseline justify-between text-xs">
                                <span class="font-medium text-[#60706D]">Sisa Kursi VVIP</span>
                                <span class="font-extrabold tabular-nums text-[#9A6E14]">
                                    {{ selectedTier.available }} / {{ selectedTier.total }} kursi
                                </span>
                            </div>

                            <Link
                                :href="vvipHref"
                                class="flex w-full items-center justify-center gap-2 rounded-full bg-[var(--galaksi-accent)] px-6 py-3 text-sm font-extrabold text-white shadow-md transition hover:bg-[var(--galaksi-accent-hover)]"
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

                    <!-- Schedule Closed / Upcoming Notice Card -->
                    <div
                        v-else-if="!eventMeta.ticketSalesOpen"
                        class="flex h-full flex-col justify-between rounded-3xl bg-white/95 p-5 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-6"
                    >
                        <div>
                            <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-3.5">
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
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                                    <Clock class="h-4 w-4" />
                                </span>
                            </div>

                            <div class="mt-4 space-y-3">
                                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs leading-relaxed text-amber-950">
                                    <p class="font-bold">{{ ticketPurchaseStatus.message }}</p>
                                    <p
                                        v-if="ticketPurchaseStatus.starts_at_label || ticketPurchaseStatus.ends_at_label"
                                        class="mt-1.5 text-[11px] text-amber-900"
                                    >
                                        <span v-if="ticketPurchaseStatus.starts_at_label" class="block">
                                            Mulai: <strong>{{ ticketPurchaseStatus.starts_at_label }}</strong>
                                        </span>
                                        <span v-if="ticketPurchaseStatus.ends_at_label" class="block">
                                            Berakhir: <strong>{{ ticketPurchaseStatus.ends_at_label }}</strong>
                                        </span>
                                    </p>
                                </div>

                                <div
                                    v-if="!isParentAuth && scheduleOverview?.parent?.is_open"
                                    class="rounded-2xl bg-[#EBF6F3] p-3.5 text-xs ring-1 ring-[#007B69]/20"
                                >
                                    <div class="font-extrabold text-[#005E50]">Pembelian Wali Murid SAANS Sudah Dibuka</div>
                                    <p class="mt-0.5 text-[#546460]">Tautkan akun keluarga untuk akses pembelian &amp; upgrade lebih awal.</p>
                                    <Link
                                        :href="waliMuridHref"
                                        class="mt-2 inline-flex items-center rounded-full bg-[#007B69] px-4 py-1.5 text-[11px] font-bold text-white transition hover:bg-[#006153]"
                                    >
                                        {{ isVisitorLoggedIn ? 'Tautkan Data Wali Murid →' : 'Masuk Wali Murid →' }}
                                    </Link>
                                </div>

                                <div v-if="isParentAuth" class="rounded-2xl bg-[#FAF8F1] p-3.5 text-xs ring-1 ring-[#EAE3CE]">
                                    <div class="font-extrabold text-[#9A6E14]">Hak Wali Murid Tetap Aktif Kapan Saja</div>
                                    <p class="mt-0.5 text-[#546460]">
                                        Klaim tiket Festival gratis &amp; pemesanan Kursi VVIP dapat dilakukan kapan saja.
                                    </p>
                                    <Link
                                        :href="vvipHref"
                                        class="mt-2 inline-flex items-center rounded-full bg-[#064E3B] px-4 py-1.5 text-[11px] font-extrabold text-[#F2C24E] transition hover:brightness-110"
                                    >
                                        Pesan Kursi VVIP →
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form
                        v-else
                        @submit.prevent="submitRealOrder"
                        class="flex h-full flex-col justify-between rounded-3xl bg-white/95 p-5 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-6"
                    >
                        <div class="space-y-3.5">
                            <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-3">
                                <div>
                                    <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Ringkasan Pesanan</span>
                                    <h3 class="text-sm font-extrabold text-[#14201E]">Tiket Dipilih</h3>
                                </div>
                                <span class="rounded-full bg-[#E6F4F1] px-2.5 py-0.5 text-[11px] font-extrabold tabular-nums text-[#006858]">
                                    {{ totalTicketQty }} / 5 Tiket
                                </span>
                            </div>

                            <!-- Selected Ticket Summary Only -->
                            <div
                                v-if="selectedLineItems.length === 0"
                                class="rounded-2xl border border-dashed border-[#D8E2DD] bg-[#FAFBF9] px-3.5 py-3.5 text-center"
                            >
                                <p class="text-xs font-bold text-[#3F514E]">Belum ada tiket dipilih</p>
                                <p class="mt-0.5 text-[11px] text-[#7D8A87]">
                                    Tekan <strong>+</strong> pada kategori kursi di sebelah kiri (maks. 5 tiket).
                                </p>
                            </div>

                            <div v-else class="space-y-1.5">
                                <div
                                    v-for="item in selectedLineItems"
                                    :key="item.tier.code"
                                    :class="[
                                        'flex items-center justify-between gap-2 rounded-xl px-3 py-2 text-xs',
                                        tierAccent(item.tier.wristbandColor).softBox,
                                    ]"
                                >
                                    <div class="flex min-w-0 items-center gap-1.5">
                                        <span :class="['h-2 w-2 shrink-0 rounded-full', tierDotColor(item.tier.wristbandColor)]" />
                                        <span class="truncate font-extrabold text-[#14201E]">{{ item.qty }}× {{ item.tier.name }}</span>
                                    </div>
                                    <span :class="['shrink-0 font-extrabold tabular-nums', tierAccent(item.tier.wristbandColor).text]">
                                        {{ formatTicketPrice(item.subtotal) }}
                                    </span>
                                </div>
                            </div>

                            <div
                                v-if="needsSeatSelection"
                                :class="[
                                    'rounded-xl border px-3 py-2 text-[11px] transition-colors',
                                    allRequiredSeatsPicked ? 'border-[#DCE5E2] bg-[#F8FAF9]' : 'border-amber-300/90 bg-amber-50/60',
                                ]"
                            >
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
                                        :class="[
                                            'rounded-full px-2 py-0.5 font-mono text-[10px] font-extrabold',
                                            code.startsWith('VIP1-')
                                                ? tierAccent('violet').pillBadge
                                                : code.startsWith('VIP2-')
                                                  ? tierAccent('sky').pillBadge
                                                  : 'bg-white text-[#005E50] ring-1 ring-[#007B69]/25',
                                        ]"
                                    >
                                        {{ code }}
                                    </span>
                                </div>
                                <p v-if="!allRequiredSeatsPicked" class="mt-1 text-[10.5px] font-medium text-[#9A6E14]">
                                    Pilih kursi Anda pada denah auditorium di bawah untuk lanjut bayar.
                                </p>
                            </div>

                            <!-- Compact Pemesan Form -->
                            <div v-if="isVisitorLoggedIn" class="space-y-2 border-t border-[#F0EFEA] pt-3">
                                <div>
                                    <label class="mb-1 block text-[11px] font-bold text-[#2E3C39]">Pemegang e-Ticket</label>
                                    <input
                                        v-model="buyerName"
                                        type="text"
                                        placeholder="Nama lengkap Anda"
                                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3 py-1.5 text-xs font-semibold text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                    />
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <input
                                        v-model="buyerPhone"
                                        type="tel"
                                        placeholder="No. HP (0812xxx)"
                                        aria-label="Nomor Telepon"
                                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3 py-1.5 text-xs font-medium text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                    />
                                    <input
                                        v-model="buyerEmail"
                                        type="email"
                                        placeholder="Email (opsional)"
                                        aria-label="Email"
                                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3 py-1.5 text-xs font-medium text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="isParentAuth && parentRemainingQuota > 0"
                                class="flex items-center justify-between gap-2 rounded-xl bg-[#EBF6F3] px-3 py-2 text-[11px] ring-1 ring-[#007B69]/20"
                            >
                                <span class="font-semibold text-[#005E50]">
                                    Ada <strong>{{ parentRemainingQuota }} tiket Festival gratis</strong>
                                </span>
                                <Link
                                    href="/parent/dashboard"
                                    class="shrink-0 rounded-full bg-[#064E3B] px-2.5 py-1 text-[10px] font-bold text-[#F2C24E]"
                                >
                                    Klaim →
                                </Link>
                            </div>

                            <div
                                v-if="formError"
                                class="flex items-center gap-2 rounded-xl bg-[#FFF7ED] px-3 py-2 text-[11px] font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                            >
                                <TriangleAlert class="h-3.5 w-3.5 shrink-0 text-[#D97706]" />
                                <span>{{ formError }}</span>
                            </div>

                            <PaymentMethodSelector
                                v-if="isVisitorLoggedIn"
                                :mode="paymentModeOption"
                                :va-channels="vaChannels"
                                v-model:payment-method="paymentMethod"
                                v-model:payment-channel="paymentChannel"
                                :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                                :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                                :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
                                compact
                            />
                        </div>

                        <div class="mt-4 border-t border-[#F0EFEA] pt-3.5">
                            <div v-if="qrisFeeAmount > 0" class="mb-1.5 space-y-0.5 text-[11px] text-[#60706D]">
                                <div class="flex items-center justify-between">
                                    <span>Harga Tiket</span>
                                    <span class="font-semibold tabular-nums text-[#14201E]">{{ formatTicketPrice(totalAmount) }}</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span>Biaya Transaksi</span>
                                    <span class="font-semibold tabular-nums text-[#14201E]">{{ formatTicketPrice(qrisFeeAmount) }}</span>
                                </div>
                            </div>
                            <div class="flex items-baseline justify-between">
                                <span class="text-xs font-medium text-[#60706D]">Total Bayar</span>
                                <div class="text-right">
                                    <span class="text-xl font-extrabold tabular-nums text-[#005E50]">{{ formatTicketPrice(payableAmount) }}</span>
                                    <span class="ml-1.5 text-[10px] font-bold text-[#7D8A87]">{{ methodBadgeLabel }}</span>
                                </div>
                            </div>

                            <button
                                v-if="!isVisitorLoggedIn"
                                type="button"
                                @click="openGuestAuthModal"
                                :disabled="!eventMeta.ticketSalesOpen || totalTicketQty < 1 || (needsSeatSelection && !allRequiredSeatsPicked)"
                                class="mt-3 flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-5 py-3 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                                <span>{{
                                    eventMeta.ticketSalesOpen && needsSeatSelection && !allRequiredSeatsPicked
                                        ? 'Pilih Kursi Terlebih Dahulu'
                                        : 'Lanjut ke Pembayaran →'
                                }}</span>
                            </button>
                            <div v-else class="mt-3 space-y-2">
                                <button
                                    type="submit"
                                    :disabled="
                                        !eventMeta.ticketSalesOpen ||
                                        isSubmittingOrder ||
                                        totalTicketQty < 1 ||
                                        (needsSeatSelection && !allRequiredSeatsPicked)
                                    "
                                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[var(--galaksi-accent)] px-5 py-2.5 text-sm font-extrabold text-white shadow-md transition hover:bg-[var(--galaksi-accent-hover)] disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                                    <span>{{
                                        isSubmittingOrder
                                            ? 'Menyiapkan Pembayaran...'
                                            : eventMeta.ticketSalesOpen && needsSeatSelection && !allRequiredSeatsPicked
                                              ? 'Pilih Kursi Terlebih Dahulu'
                                              : `Lanjut ${paymentActionLabel}`
                                    }}</span>
                                </button>
                                <button
                                    type="button"
                                    @click="saveToCart"
                                    :disabled="
                                        !eventMeta.ticketSalesOpen ||
                                        isSubmittingOrder ||
                                        totalTicketQty < 1 ||
                                        (needsSeatSelection && !allRequiredSeatsPicked)
                                    "
                                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#FAF6EC] px-4 py-2 text-[11px] font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] transition hover:bg-[#F5ECD5] disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <ShoppingBag class="h-3.5 w-3.5" />
                                    <span>Simpan ke Keranjang (5 Menit)</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Full-Width Interactive / Read-only Auditorium Seat Picker (No horizontal clipping!) -->
            <AuditoriumSeatPicker
                v-if="(eventMeta.ticketSalesOpen && needsSeatSelection) || selectedTierCode === 'VIP1' || selectedTierCode === 'VIP2'"
                :seat-map="liveVipSeatMap"
                :vip1-target-count="eventMeta.ticketSalesOpen ? vip1Qty : 0"
                :vip2-target-count="eventMeta.ticketSalesOpen ? vip2Qty : 0"
                :readonly="!eventMeta.ticketSalesOpen"
                :auto-sync-quantity="eventMeta.ticketSalesOpen"
                :remaining-add-quota="Math.max(0, 5 - totalTicketQty)"
                :vip1-available-quota="publicOrderTiers.find((t) => t.code === 'VIP1')?.available ?? 0"
                :vip2-available-quota="publicOrderTiers.find((t) => t.code === 'VIP2')?.available ?? 0"
                :focus-tier="selectedTierCode === 'VIP1' || selectedTierCode === 'VIP2' ? selectedTierCode : null"
                :selected-seat-codes="selectedSeatCodes"
                @update:selected-seat-codes="handleSeatCodesUpdate"
                show-refresh-button
                :loading-refresh="refreshingSeats"
                @refresh="refreshVipSeatMap"
            />

            <!-- Full-Width Preview Denah Segitiga Terbalik VVIP -->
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
                        class="shadow-xs mx-auto max-w-2xl rounded-b-2xl bg-gradient-to-b from-[#064E3B] to-[#007B69] py-2 text-center text-[11px] font-extrabold uppercase tracking-[0.28em] text-[#F2C24E]"
                    >
                        Panggung Utama GALAKSI 2027
                    </div>

                    <div class="mx-auto max-w-2xl space-y-1.5 pt-2">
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
                            ZONA VIP 2 · Baris Belakang Zona VVIP &amp; Sayap VIP 1
                        </div>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center justify-center gap-4 text-[11px] font-semibold text-[#60706D]">
                        <span class="inline-flex items-center gap-1.5"
                            ><span class="h-3 w-3 rounded border border-[#D4A024] bg-[#FDF9EE]" /> VVIP ({{ vvipPreviewLayout.total }} Kursi · Baris
                            {{ vvipPreviewLayout.firstRow }}–{{ vvipPreviewLayout.lastRow }})</span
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
                    :wristband-label="currentTicket.wristbandLabel"
                    :seat-label="currentTicket.seatLabel"
                    :gate-label="currentTicket.gateLabel"
                    :status="currentTicket.status"
                    :checked-in-at="currentTicket.checkedInAt"
                    :paid-amount="currentTicket.paidAmount"
                    :purchased-at="currentTicket.issuedAt"
                    :event-name="eventMeta.name"
                    :event-date-label="eventMeta.dateLabel"
                    :open-gate-label="currentTicket.openGateLabel || eventMeta.openGate"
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
        v-if="selectedTier.code === 'VVIP' || eventMeta.ticketSalesOpen || !isVisitorLoggedIn"
        class="fixed inset-x-0 bottom-0 z-30 border-t border-black/[0.04] bg-white/95 px-5 pb-[max(0.9rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur-md lg:hidden"
    >
        <div class="mx-auto flex w-full max-w-xl items-center gap-3">
            <button
                v-if="selectedTier.code === 'VVIP' || eventMeta.ticketSalesOpen"
                type="button"
                @click="handlePrimaryMobileCta"
                :disabled="selectedTier.code !== 'VVIP' && eventMeta.ticketSalesOpen && needsSeatSelection && !allRequiredSeatsPicked"
                :class="[
                    'flex h-[52px] flex-1 cursor-pointer items-center justify-center rounded-full px-6 text-[15.5px] font-bold transition active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-50',
                    tierAccent(selectedTier.wristbandColor).solidBg,
                    tierAccent(selectedTier.wristbandColor).solidShadow,
                ]"
            >
                <template v-if="selectedTier.code === 'VVIP'">
                    {{ isParentAuth ? 'Pilih Kursi VVIP' : 'Masuk Wali Murid' }}
                </template>
                <template v-else-if="needsSeatSelection && !allRequiredSeatsPicked">
                    Pilih Kursi Dulu ({{ selectedSeatCodes.length }}/{{ vip1Qty + vip2Qty }})
                </template>
                <template v-else-if="totalTicketQty > 0"> Checkout • {{ formatTicketPrice(payableAmount) }} </template>
                <template v-else> Pesan {{ shortTierName(selectedTier) }} </template>
            </button>

            <button
                type="button"
                @click="showMobileTicketSheet = true"
                aria-label="Lihat e-Ticket Saya"
                :class="[
                    'relative flex h-[52px] w-[52px] shrink-0 cursor-pointer items-center justify-center rounded-full border-[1.5px] bg-white shadow-sm transition active:scale-95',
                    tierAccent(selectedTier.wristbandColor).outlineBtn,
                ]"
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
                        <span class="tabular-nums">{{ formatTicketPrice(item.subtotal) }}</span>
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
                        <span class="tabular-nums">{{ formatTicketPrice(qrisFeeAmount) }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-slate-200 pt-2 text-sm font-extrabold text-[#005E50]">
                        <span>Total Bayar</span>
                        <span class="tabular-nums">{{ formatTicketPrice(payableAmount) }}</span>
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
                            :disabled="
                                !eventMeta.ticketSalesOpen ||
                                isSubmittingOrder ||
                                totalTicketQty < 1 ||
                                (needsSeatSelection && !allRequiredSeatsPicked)
                            "
                            class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] text-xs font-extrabold text-white shadow-sm transition active:scale-95 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                            <span>{{
                                isSubmittingOrder
                                    ? 'Menyiapkan Pembayaran...'
                                    : eventMeta.ticketSalesOpen && needsSeatSelection && !allRequiredSeatsPicked
                                      ? 'Pilih Kursi Terlebih Dahulu'
                                      : `${paymentActionLabel} ${formatTicketPrice(payableAmount)}`
                            }}</span>
                        </button>
                        <button
                            type="button"
                            @click="saveToCart"
                            :disabled="
                                !eventMeta.ticketSalesOpen ||
                                isSubmittingOrder ||
                                totalTicketQty < 1 ||
                                (needsSeatSelection && !allRequiredSeatsPicked)
                            "
                            class="flex h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl border border-[#EAE0C8] bg-[#FAF6EC] text-xs font-extrabold text-[#9A6E14] transition active:scale-95 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <ShoppingBag class="h-3.5 w-3.5" />
                            <span>Simpan ke Keranjang (5 Menit)</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Mobile Bottom-Sheet Auditorium Seat Picker Modal (< 1024px) -->
    <Teleport to="body">
        <Transition name="galaksi-bottom-sheet">
            <div
                v-if="showMobileSeatSheet"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/55 lg:hidden"
                @click.self="closeMobileSeatSheetWithoutSaving"
            >
                <div
                    class="galaksi-bottom-sheet-panel flex h-[92dvh] max-h-[92dvh] w-full max-w-xl flex-col overflow-hidden rounded-t-3xl border-t border-slate-200 bg-white text-[#14201E] shadow-2xl"
                >
                    <div class="mx-auto mt-2.5 h-1 w-10 shrink-0 rounded-full bg-slate-200" />
                    <!-- Sticky Modal Header -->
                    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-[#EEF1EF] bg-white px-4 py-3">
                        <div class="min-w-0">
                            <h3 class="truncate text-sm font-extrabold text-[#14201E]">
                                {{
                                    !eventMeta.ticketSalesOpen
                                        ? 'Denah Kursi Auditorium'
                                        : sheetFocusTier === 'VIP1'
                                          ? 'Pilih Kursi VIP 1'
                                          : sheetFocusTier === 'VIP2'
                                            ? 'Pilih Kursi VIP 2'
                                            : 'Pilih Kursi Auditorium'
                                }}
                            </h3>
                            <div v-if="eventMeta.ticketSalesOpen && draftNeedsSeatSelection" class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                <span
                                    v-if="draftVip1Qty > 0 && (!sheetFocusTier || sheetFocusTier === 'VIP1')"
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-extrabold tabular-nums',
                                        draftVip1SelectedCodes.length === draftVip1Qty
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-rose-100 text-rose-800',
                                    ]"
                                >
                                    VIP 1: {{ draftVip1SelectedCodes.length }}/{{ draftVip1Qty }}
                                </span>
                                <span
                                    v-if="draftVip2Qty > 0 && (!sheetFocusTier || sheetFocusTier === 'VIP2')"
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-extrabold tabular-nums',
                                        draftVip2SelectedCodes.length === draftVip2Qty
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-sky-100 text-sky-800',
                                    ]"
                                >
                                    VIP 2: {{ draftVip2SelectedCodes.length }}/{{ draftVip2Qty }}
                                </span>
                            </div>
                            <p v-else-if="eventMeta.ticketSalesOpen" class="text-[11px] text-[#60706D]">
                                Klik langsung kursi {{ sheetFocusTier === 'VIP1' ? 'VIP 1' : sheetFocusTier === 'VIP2' ? 'VIP 2' : 'VIP' }} lalu tekan
                                Simpan Kursi
                            </p>
                            <p v-else class="text-[11px] text-[#60706D]">Pratinjau posisi kursi (hanya baca)</p>
                        </div>

                        <div class="flex shrink-0 items-center gap-1.5">
                            <button
                                type="button"
                                @click="closeMobileSeatSheetWithoutSaving"
                                aria-label="Tutup denah kursi"
                                class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full border border-[#DCE3E0] bg-[#FAFBF9] text-[#2E3C39] transition hover:bg-slate-100 active:scale-90"
                            >
                                <X class="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Scrollable Seat Picker Canvas -->
                    <div class="flex-1 overflow-y-auto px-3 py-3">
                        <AuditoriumSeatPicker
                            :seat-map="liveVipSeatMap"
                            :vip1-target-count="eventMeta.ticketSalesOpen ? draftVip1Qty : 0"
                            :vip2-target-count="eventMeta.ticketSalesOpen ? draftVip2Qty : 0"
                            :readonly="!eventMeta.ticketSalesOpen"
                            :auto-sync-quantity="eventMeta.ticketSalesOpen"
                            :remaining-add-quota="Math.max(0, 5 - draftTotalTicketQty)"
                            :vip1-available-quota="publicOrderTiers.find((t) => t.code === 'VIP1')?.available ?? 0"
                            :vip2-available-quota="publicOrderTiers.find((t) => t.code === 'VIP2')?.available ?? 0"
                            :focus-tier="sheetFocusTier"
                            :selected-seat-codes="draftSeatCodes"
                            @update:selected-seat-codes="handleDraftSeatCodesUpdate"
                            embedded-fullscreen
                            compact
                        />
                    </div>

                    <!-- Sticky Modal Footer -->
                    <div class="shrink-0 border-t border-[#EEF1EF] bg-white px-4 pb-[max(0.9rem,env(safe-area-inset-bottom))] pt-3">
                        <div v-if="eventMeta.ticketSalesOpen && draftDisplaySeatCodes.length > 0" class="mb-2.5 flex flex-wrap items-center gap-1.5">
                            <span class="text-[11px] font-bold text-[#60706D]">Dipilih:</span>
                            <button
                                v-for="code in draftDisplaySeatCodes"
                                :key="`sheet-chip-${code}`"
                                type="button"
                                @click="removeDraftSeatCode(code)"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-[#EBF6F3] px-2.5 py-0.5 font-mono text-[11px] font-extrabold text-[#064E3B] ring-1 ring-[#007B69]/25"
                            >
                                <span>{{ code }}</span>
                                <X class="h-3 w-3" />
                            </button>
                        </div>

                        <button
                            v-if="eventMeta.ticketSalesOpen"
                            type="button"
                            :disabled="!draftNeedsSeatSelection || !draftAllRequiredSeatsPicked"
                            @click="commitMobileSeatSheet"
                            class="flex h-12 w-full cursor-pointer items-center justify-center rounded-full bg-[#007B69] text-sm font-extrabold text-white shadow-sm transition active:scale-[0.99] disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500"
                        >
                            <template v-if="!draftNeedsSeatSelection">
                                Pilih Kursi {{ sheetFocusTier === 'VIP1' ? 'VIP 1' : sheetFocusTier === 'VIP2' ? 'VIP 2' : '' }} di Denah
                            </template>
                            <template v-else-if="draftAllRequiredSeatsPicked">
                                Simpan Kursi ({{ draftSeatCodes.length }}/{{ draftVip1Qty + draftVip2Qty }})
                            </template>
                            <template v-else> Pilih {{ draftVip1Qty + draftVip2Qty - draftSeatCodes.length }} Kursi Lagi di Denah </template>
                        </button>
                        <button
                            v-else
                            type="button"
                            @click="closeMobileSeatSheetWithoutSaving"
                            class="flex h-11 w-full cursor-pointer items-center justify-center rounded-full bg-slate-100 text-sm font-extrabold text-slate-700 active:scale-[0.99]"
                        >
                            Tutup Pratinjau
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>

    <!-- Guest Login / Register / Forgot Modal before QRIS Checkout (Unified with /masuk theme) -->
    <Teleport to="body">
        <div
            v-if="showAuthModal"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
            @click.self="showAuthModal = false"
        >
            <div
                :class="[
                    'galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:rounded-3xl lg:p-8',
                    authModalTab === 'register' ? 'lg:max-w-[460px]' : 'lg:max-w-[440px]',
                ]"
            >
                <!-- Top-Left Circular Back Button -->
                <div class="flex items-center justify-between gap-3">
                    <button
                        type="button"
                        @click="handleAuthModalBack"
                        :aria-label="authModalTab === 'login' ? 'Kembali' : 'Kembali ke Masuk'"
                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95"
                    >
                        <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                    </button>
                    <div
                        v-if="isAuthModalTyping && authModalTab === 'login'"
                        class="flex h-10 w-10 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-[#FFF3E8] to-[#FFE2C8] text-[#F47B25] shadow-sm ring-2 ring-white lg:hidden"
                        aria-hidden="true"
                    >
                        <img src="/images/avatar-login.png" alt="Avatar" width="40" height="40" class="h-full w-full object-cover object-center" />
                    </div>
                    <div
                        v-else-if="isAuthModalTyping"
                        class="h-10 w-10 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white lg:hidden"
                    >
                        <img
                            src="/images/avatar-login.png"
                            alt="GALAKSI 2027"
                            width="40"
                            height="40"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>
                </div>

                <!-- Circular Avatar Badge + Heading -->
                <div :class="isAuthModalTyping ? 'mt-2.5 lg:mt-5' : 'mt-5'">
                    <div
                        v-if="authModalTab === 'login'"
                        :class="[
                            'h-16 w-16 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-[#FFF3E8] to-[#FFE2C8] text-[#F47B25] shadow-sm ring-2 ring-white',
                            isAuthModalTyping ? 'hidden lg:flex' : 'flex',
                        ]"
                        aria-hidden="true"
                    >
                        <img src="/images/avatar-login.png" alt="Avatar" width="64" height="64" class="h-full w-full object-cover object-center" />
                    </div>
                    <div
                        v-else
                        :class="[
                            'h-16 w-16 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white',
                            isAuthModalTyping ? 'hidden lg:block' : 'block',
                        ]"
                    >
                        <img
                            src="/images/avatar-login.png"
                            alt="GALAKSI 2027"
                            width="64"
                            height="64"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>

                    <h2
                        :class="[
                            'font-bold leading-tight tracking-[-0.02em] text-[#1E242B]',
                            isAuthModalTyping ? 'text-[20px] lg:mt-4 lg:text-[24px]' : 'mt-4 text-[24px]',
                        ]"
                    >
                        <template v-if="authModalTab === 'login'">Masuk ke akun</template>
                        <template v-else-if="authModalTab === 'register'">Buat akun</template>
                        <template v-else>Lupa kata sandi</template>
                    </h2>
                    <p :class="['text-[14px] leading-relaxed text-[#6B7280]', isAuthModalTyping ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                        <template v-if="authModalTab === 'login'">
                            Masuk terlebih dahulu untuk menyimpan pilihan tiket Anda dan lanjut ke pembayaran.
                        </template>
                        <template v-else-if="authModalTab === 'register'">
                            Buat akun baru untuk menyimpan pesanan tiket ini dan mendapatkan e-Ticket QR Anda.
                        </template>
                        <template v-else>
                            Masukkan <strong>Email</strong> atau <strong>Nomor WhatsApp</strong> terdaftar untuk menerima tautan atur ulang sandi via
                            WhatsApp &amp; Email.
                        </template>
                    </p>
                </div>

                <!-- Held Cart Summary Pill (when Login / Register) -->
                <div
                    v-if="authModalTab !== 'forgot' && selectedLineItems.length > 0"
                    :class="[
                        'rounded-2xl bg-[#FFF7EF] px-3.5 py-2.5 text-xs ring-1 ring-[#F47B25]/20',
                        isAuthModalTyping ? 'mt-2.5 lg:mt-4' : 'mt-4',
                    ]"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 font-bold text-[#9A4D10]">
                        <span>
                            {{ selectedLineItems.map((i) => `${i.qty}× ${i.tier.name}`).join(', ') }}
                            <template v-if="selectedSeatCodes.length > 0"> ({{ selectedSeatCodes.join(', ') }}) </template>
                        </span>
                        <span class="tabular-nums text-[#D96B27]">{{ formatTicketPrice(payableAmount) }}</span>
                    </div>
                    <p :class="['mt-0.5 text-[11px] text-[#6B7280]', isAuthModalTyping ? 'hidden lg:block' : 'block']">
                        Pilihan tiket &amp; kursi ditahan 5 menit di keranjang setelah Anda masuk.
                    </p>
                </div>

                <!-- Tab 1: Login -->
                <form
                    v-if="authModalTab === 'login'"
                    @submit.prevent="submitModalLogin"
                    @focusin="isAuthModalTyping = true"
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isAuthModalTyping ? 'mt-3.5 gap-4 lg:mt-5 lg:gap-5' : 'mt-5 gap-5']"
                >
                    <div class="space-y-3.5">
                        <div>
                            <FloatingInput
                                id="checkout-login-email"
                                v-model="modalLoginForm.email"
                                label="Email atau Nomor WhatsApp"
                                type="text"
                                inputmode="email"
                                autocomplete="off"
                                prevent-autofill
                                required
                                :icon="Mail"
                                :has-error="Boolean(modalLoginForm.errors.email)"
                            />
                            <InputError class="mt-1 px-1" :message="modalLoginForm.errors.email" />
                        </div>

                        <div>
                            <FloatingInput
                                id="checkout-login-password"
                                v-model="modalLoginForm.password"
                                label="Kata Sandi"
                                type="password"
                                autocomplete="off"
                                prevent-autofill
                                required
                                :icon="Lock"
                                :has-error="Boolean(modalLoginForm.errors.password)"
                            />
                            <InputError class="mt-1 px-1" :message="modalLoginForm.errors.password" />
                        </div>

                        <div class="flex items-center justify-between pt-0.5 text-xs">
                            <label class="flex cursor-pointer items-center gap-2 font-medium text-[#4D5E5A]">
                                <input
                                    v-model="modalLoginForm.remember"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-[#F47B25] focus:ring-[#F47B25]/30"
                                />
                                <span>Ingat saya</span>
                            </label>
                            <button
                                v-if="canResetPassword"
                                type="button"
                                @click="switchAuthModalTab('forgot')"
                                class="cursor-pointer font-bold text-[#D96B27] hover:underline"
                            >
                                Lupa sandi?
                            </button>
                        </div>

                        <!-- Demo Quick-Fill -->
                        <div
                            v-if="demoBuyerAccounts && demoBuyerAccounts.length > 0"
                            class="rounded-2xl border border-dashed border-[#007B69]/25 bg-[#F4FAF8] p-2.5"
                        >
                            <div
                                class="mb-1.5 flex items-center justify-between gap-2 text-[10px] font-extrabold uppercase tracking-wider text-[#006858]"
                            >
                                <span>Akun Demo Pengunjung (1x Klik)</span>
                                <span v-if="demoPasswordHint" class="font-mono lowercase text-[#60706D]">pass: {{ demoPasswordHint }}</span>
                            </div>
                            <div class="flex max-h-24 flex-wrap gap-1.5 overflow-y-auto">
                                <button
                                    v-for="acc in demoBuyerAccounts"
                                    :key="acc.email"
                                    type="button"
                                    @click="fillCheckoutDemo(acc)"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-[11px] font-bold text-[#005E50] ring-1 ring-[#007B69]/20 transition hover:bg-[#007B69] hover:text-white"
                                >
                                    <span>{{ acc.name }}</span>
                                    <span v-if="acc.role" class="rounded bg-[#EBF6F3] px-1.5 py-0.5 text-[9px] font-extrabold text-[#007B69]">{{
                                        acc.role
                                    }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 pt-1">
                        <button
                            type="submit"
                            :disabled="modalLoginForm.processing"
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-60"
                        >
                            <LoaderCircle v-if="modalLoginForm.processing" class="h-4 w-4 animate-spin" />
                            <span>{{ modalLoginForm.processing ? 'Memverifikasi...' : 'Masuk' }}</span>
                        </button>
                        <p class="text-center text-[13px] font-medium text-[#5F6B7A]">
                            Belum punya akun?
                            <button
                                type="button"
                                @click="switchAuthModalTab('register')"
                                class="cursor-pointer font-bold text-[#D96B27] hover:underline"
                            >
                                Daftar
                            </button>
                        </p>
                        <p class="text-center text-[12px] text-[#6B7280]">
                            Wali Murid SAANS?
                            <Link :href="waliMuridHref" class="font-bold text-[#D96B27] hover:underline">Masuk di sini</Link>
                        </p>
                    </div>
                </form>

                <!-- Tab 2: Register -->
                <form
                    v-else-if="authModalTab === 'register'"
                    @submit.prevent="submitModalRegister"
                    @focusin="isAuthModalTyping = true"
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isAuthModalTyping ? 'mt-3.5 gap-4 lg:mt-5 lg:gap-5' : 'mt-5 gap-5']"
                >
                    <div class="space-y-3.5">
                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <FloatingInput
                                    id="checkout-reg-name"
                                    v-model="modalRegisterForm.name"
                                    label="Nama Lengkap"
                                    type="text"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    :icon="User"
                                    :has-error="Boolean(modalRegisterForm.errors.name)"
                                />
                                <InputError class="mt-1 px-1" :message="modalRegisterForm.errors.name" />
                            </div>

                            <div>
                                <FloatingInput
                                    id="checkout-reg-phone"
                                    v-model="modalRegisterForm.phone"
                                    label="Nomor WhatsApp"
                                    type="tel"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    inputmode="tel"
                                    :icon="Phone"
                                    :has-error="Boolean(modalRegisterForm.errors.phone)"
                                />
                                <InputError class="mt-1 px-1" :message="modalRegisterForm.errors.phone" />
                            </div>
                        </div>

                        <div>
                            <FloatingInput
                                id="checkout-reg-email"
                                v-model="modalRegisterForm.email"
                                label="Alamat Email"
                                type="email"
                                required
                                autocomplete="off"
                                prevent-autofill
                                inputmode="email"
                                :icon="Mail"
                                :has-error="Boolean(modalRegisterForm.errors.email)"
                            />
                            <InputError class="mt-1 px-1" :message="modalRegisterForm.errors.email" />
                        </div>

                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <FloatingInput
                                    id="checkout-reg-password"
                                    v-model="modalRegisterForm.password"
                                    label="Kata Sandi"
                                    type="password"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    :icon="Lock"
                                    :has-error="Boolean(modalRegisterForm.errors.password)"
                                />
                                <InputError class="mt-1 px-1" :message="modalRegisterForm.errors.password" />
                            </div>

                            <div>
                                <FloatingInput
                                    id="checkout-reg-password-confirmation"
                                    v-model="modalRegisterForm.password_confirmation"
                                    label="Konfirmasi Sandi"
                                    type="password"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    :icon="Lock"
                                    :has-error="Boolean(modalRegisterForm.errors.password_confirmation)"
                                />
                                <InputError class="mt-1 px-1" :message="modalRegisterForm.errors.password_confirmation" />
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 pt-1">
                        <button
                            type="submit"
                            :disabled="modalRegisterForm.processing"
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-60"
                        >
                            <LoaderCircle v-if="modalRegisterForm.processing" class="h-4 w-4 animate-spin" />
                            <span>{{ modalRegisterForm.processing ? 'Membuat Akun...' : 'Daftar' }}</span>
                        </button>
                        <p class="text-center text-[13px] font-medium text-[#5F6B7A]">
                            Sudah punya akun?
                            <button
                                type="button"
                                @click="switchAuthModalTab('login')"
                                class="cursor-pointer font-bold text-[#D96B27] hover:underline"
                            >
                                Masuk
                            </button>
                        </p>
                    </div>
                </form>

                <!-- Tab 3: Forgot Password -->
                <div v-else class="mt-4">
                    <div
                        v-if="modalForgotSentMessage"
                        class="mb-4 rounded-2xl bg-[#EBF6F3] px-4 py-2.5 text-center text-xs font-bold text-[#005E50] ring-1 ring-[#007B69]/20"
                    >
                        {{ modalForgotSentMessage }}
                    </div>

                    <form
                        @submit.prevent="submitModalForgotPassword"
                        @focusin="isAuthModalTyping = true"
                        autocomplete="off"
                        class="galaksi-auth-orange flex flex-col gap-4 lg:gap-5"
                    >
                        <div>
                            <FloatingInput
                                id="checkout-forgot-email"
                                v-model="modalForgotForm.email"
                                label="Email atau Nomor WhatsApp"
                                type="text"
                                required
                                autocomplete="off"
                                prevent-autofill
                                inputmode="email"
                                :icon="Mail"
                                :has-error="Boolean(modalForgotForm.errors.email)"
                            />
                            <InputError class="mt-1 px-1" :message="modalForgotForm.errors.email" />
                        </div>

                        <div class="space-y-3 pt-1">
                            <button
                                type="submit"
                                :disabled="modalForgotForm.processing"
                                class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-60"
                            >
                                <LoaderCircle v-if="modalForgotForm.processing" class="h-4 w-4 animate-spin" />
                                <Send v-else class="h-4 w-4" />
                                <span>{{ modalForgotForm.processing ? 'Mengirim Tautan...' : 'Kirim Tautan Atur Ulang' }}</span>
                            </button>

                            <p class="text-center text-[13px] font-medium text-[#5F6B7A]">
                                Sudah ingat kata sandi?
                                <button
                                    type="button"
                                    @click="switchAuthModalTab('login')"
                                    class="cursor-pointer font-bold text-[#D96B27] hover:underline"
                                >
                                    Kembali masuk
                                </button>
                            </p>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </Teleport>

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
                            currentTicket?.code === t.code ? 'bg-[#1E242B] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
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
                                    currentTicket.status === 'checked_in' ? 'bg-[#DCF4DD] text-[#236B2F]' : 'bg-[#FFF5EC] text-[#D96B27]',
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

                <!-- Stacked Pill Action Buttons -->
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
