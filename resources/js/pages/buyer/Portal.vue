<script setup lang="ts">
import AuditoriumSeatPicker, { type VipSeatMapPayload } from '@/components/AuditoriumSeatPicker.vue';
import type { BazarVoucherOption, HubOption, TenantCatalogItem } from '@/components/BazarCatalogCart.vue';
import CheckInPassModal from '@/components/CheckInPassModal.vue';
import FloatingInput from '@/components/FloatingInput.vue';
import FloatingSelect from '@/components/FloatingSelect.vue';
import InputError from '@/components/InputError.vue';
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import PwaInstallCard from '@/components/PwaInstallCard.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import { useRoleTheme } from '@/composables/useRoleTheme';
import { useTicketPriceDisplay } from '@/composables/useTicketPriceDisplay';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { playAlertChime, showBrowserNotification } from '@/lib/galaksiAudio';
import { formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
import { downloadTicketQrPng } from '@/lib/qrDownload';
import { openScheduleFlyer } from '@/lib/scheduleFlyer';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useConnectionStatus, useEchoPublic } from '@laravel/echo-vue';
import {
    ArrowUpCircle,
    Calendar,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    Clock,
    Copy,
    CreditCard,
    Download,
    GraduationCap,
    KeyRound,
    LoaderCircle,
    MapPin,
    PackageCheck,
    QrCode,
    ReceiptText,
    ShoppingBag,
    Ticket,
    Trash2,
    Truck,
    Users,
    UtensilsCrossed,
    Wallet,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

defineOptions({ layout: PublicLayout });

interface UpgradeTarget {
    rule_id: number;
    to_tier_id: number;
    to_tier_name: string;
    to_tier_code: string;
    to_tier_level: number;
    wristband_color: string | null;
    wristband_label?: string | null;
    is_donation: boolean;
    available_quota: number;
    calculation_mode: string;
    base_diff: number;
    upgrade_fee: number;
    min_total: number;
}

interface TicketItem {
    id: number;
    ticket_code: string;
    qr_token: string;
    holder_name: string;
    holder_phone: string | null;
    status: string;
    seat_code: string | null;
    channel: string;
    checked_in_at: string | null;
    purchased_at?: string | null;
    initial_tier_name: string | null;
    total_paid_amount: number;
    bazar_voucher?: {
        id: number;
        code: string;
        amount: number;
        status: string;
        used_at: string | null;
    } | null;
    current_tier: {
        id: number;
        code: string;
        name: string;
        level: number;
        wristband_color: string | null;
        wristband_label?: string | null;
        open_gate_label?: string | null;
        benefits: string[];
        allow_checkin_upgrade: boolean;
    };
    upgrade_targets: UpgradeTarget[];
    pending_upgrade_payment_code: string | null;
    paid_upgrades: Array<{
        id: number;
        upgrade_number: string;
        from_tier: string | null;
        to_tier: string | null;
        total_amount: number;
        paid_at: string | null;
        fulfilled_at: string | null;
    }>;
}

interface FoodOrderCard {
    id: number;
    order_number: string;
    pickup_pin: string;
    status: string;
    status_label: string;
    subtotal_amount: number;
    buyer_note: string | null;
    rejection_reason: string | null;
    tenant_name: string | null;
    booth_number: string | null;
    hub_name: string | null;
    runner_name: string | null;
    pending_payment_code: string | null;
    created_at: string | null;
    arrived_at_hub_at: string | null;
    completed_at: string | null;
    items: Array<{
        id: number;
        name: string;
        qty: number;
        unit_price: number;
        line_total: number;
    }>;
}

interface CartOrderSummary {
    id: number;
    order_number: string;
    ticket_count: number;
    total_amount: number;
    qris_fee_amount: number;
    payable_amount: number;
    expires_at: string | null;
    items: Array<{
        tier_name: string;
        tier_code: string;
        qty: number;
        unit_price: number;
        subtotal: number;
    }>;
}

interface PaymentSummary {
    id: number;
    payment_code: string;
    is_ticket?: boolean;
    type_label: string;
    amount: number;
    status: string;
    expires_at: string;
    paid_at: string;
    created_at: string;
}

interface RundownItem {
    time: string;
    title: string;
    desc: string;
}

interface VenueGuideItem {
    key: string;
    title: string;
    desc: string;
    badgeClass: string;
}

interface FamilyChildItem {
    name: string;
    unit: string;
    class_name?: string;
    nis?: string;
    birth_date?: string;
}

interface MatchingFamilyHint {
    id: number;
    parent_name: string;
    masked_kk: string;
    children_count: number;
    units: string[];
    has_birth_dates: boolean;
    remaining_quota: number;
}

interface Props {
    buyer: {
        name: string;
        phone: string;
        email: string | null;
        portal_token: string;
        default_hub_id: number | null;
    };
    linkedFamily?: {
        id?: number;
        parent_name: string;
        kk_number: string;
        max_free_tickets: number;
        claimed_count: number;
        remaining_quota: number;
        children?: FamilyChildItem[];
        is_parent_session: boolean;
    } | null;
    canLinkFamily?: boolean;
    matchingFamilies?: MatchingFamilyHint[];
    showParentPrompt?: boolean;
    autoOpenFamilyModal?: boolean;
    event: {
        id: number;
        name: string;
        tagline?: string | null;
        start_at?: string | null;
        end_at?: string | null;
        venue_name?: string | null;
        venue_address?: string | null;
        venue_maps_url?: string | null;
        event_date_label?: string | null;
        open_gate_label?: string | null;
        ticket_sales_open?: boolean;
        fb_sales_open: boolean;
    } | null;
    rundown?: RundownItem[];
    venueGuides?: VenueGuideItem[];
    initialTab: string;
    tickets: TicketItem[];
    vouchers?: BazarVoucherOption[];
    hubs: HubOption[];
    tenants: TenantCatalogItem[];
    foodOrders: FoodOrderCard[];
    bazarEligibility?: {
        can_order: boolean;
        require_checkin: boolean;
        sales_open: boolean;
        has_ticket: boolean;
        has_checked_in: boolean;
        reason: string;
        message: string;
    };
    cartOrders?: CartOrderSummary[];
    pendingPayments?: PaymentSummary[];
    recentPayments?: PaymentSummary[];
    vipSeatMap?: VipSeatMapPayload;
    ticketPurchaseStatus?: {
        is_open: boolean;
        reason: string;
        audience_label: string;
        message: string;
    };
    feeSettings?: { qris_fee_percent: number; fb_runner_fee: number };
}

const props = withDefaults(defineProps<Props>(), {
    vouchers: () => [],
    rundown: () => [],
    venueGuides: () => [],
    cartOrders: () => [],
    pendingPayments: () => [],
    recentPayments: () => [],
    canLinkFamily: false,
    matchingFamilies: () => [],
    showParentPrompt: false,
    autoOpenFamilyModal: false,
    vipSeatMap: () => ({ vip1Rows: [], vip2Rows: [], vvipTotal: 200 }),
    bazarEligibility: () => ({
        can_order: true,
        require_checkin: true,
        sales_open: true,
        has_ticket: true,
        has_checked_in: true,
        reason: 'open',
        message: '',
    }),
    ticketPurchaseStatus: () => ({ is_open: true, reason: 'open', audience_label: 'Pengunjung', message: '' }),
    feeSettings: () => ({ qris_fee_percent: 0.7, fb_runner_fee: 2000 }),
});
function useVoucherInBazar(code: string) {
    router.visit(`/bazar?voucher=${encodeURIComponent(code)}`);
}

function formatChildDisplayName(name: string): string {
    return (name || '')
        .trim()
        .toLowerCase()
        .replace(/(^|\s)\S/g, (char) => char.toUpperCase());
}

function formatChildLine(children?: FamilyChildItem[]): string {
    if (!children || children.length === 0) return '';
    return children
        .map((c) => {
            const name = formatChildDisplayName(c.name);
            const cls = c.class_name && c.class_name !== '-' ? `${c.unit} · ${c.class_name}` : c.unit;
            return cls ? `${name} (${cls})` : name;
        })
        .join(', ');
}

function scrollToOrdersSection() {
    if (typeof document === 'undefined') return;
    document.getElementById('pesanan-bazar-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const wsStatus = useConnectionStatus();

useEchoPublic(`buyer.${props.buyer.portal_token}`, '.ticket.upgraded', () => {
    router.reload({ only: ['tickets'] });
    window.dispatchEvent(new CustomEvent('galaksi:refresh-notifications'));
});

useEchoPublic(
    `buyer.${props.buyer.portal_token}`,
    '.food-order.updated',
    (payload: { status?: string; order_number?: string; hub_name?: string }) => {
        if (payload?.status === 'arrived_at_hub') {
            playAlertChime('visitor_ready');
            showBrowserNotification(
                `Pesanan ${payload.order_number} Tiba di ${payload.hub_name || 'Hub'}!`,
                'Buka portal untuk melihat PIN Ambil & klik Konfirmasi Selesai.',
            );
        }
        router.reload({ only: ['foodOrders'] });
        window.dispatchEvent(new CustomEvent('galaksi:refresh-notifications'));
    },
);

let pollTimer: number | null = null;
let countdownTimer: number | null = null;
let expiredReloadSent = false;
const nowTick = ref(Date.now());
const cartBusyId = ref<number | null>(null);

onMounted(() => {
    if (props.initialTab === 'orders') {
        window.setTimeout(() => scrollToOrdersSection(), 120);
    }
    pollTimer = window.setInterval(() => {
        if (wsStatus.value === 'connected') return;
        if (props.foodOrders.some((o) => !['completed', 'rejected_by_tenant', 'cancelled'].includes(o.status))) {
            router.reload({ only: ['foodOrders', 'pendingPayments', 'recentPayments'] });
        }
    }, 10000);
    countdownTimer = window.setInterval(() => {
        nowTick.value = Date.now();
        if (!expiredReloadSent && props.cartOrders.some((c) => c.expires_at && new Date(c.expires_at).getTime() <= nowTick.value)) {
            expiredReloadSent = true;
            router.reload({ only: ['cartOrders', 'tickets'] });
        }
    }, 1000);
});
onBeforeUnmount(() => {
    if (pollTimer) window.clearInterval(pollTimer);
    if (countdownTimer) window.clearInterval(countdownTimer);
});

function cartRemainingLabel(expiresAt: string | null): string {
    if (!expiresAt) return '05:00';
    const diffSec = Math.max(0, Math.floor((new Date(expiresAt).getTime() - nowTick.value) / 1000));
    const mins = Math.floor(diffSec / 60);
    const secs = diffSec % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

function checkoutCartOrder(orderId: number) {
    cartBusyId.value = orderId;
    router.post(
        `/my/${props.buyer.portal_token}/cart/${orderId}/checkout`,
        {
            payment_method: cartPaymentMethod.value,
            payment_channel: cartPaymentMethod.value === 'va' ? cartPaymentChannel.value : '',
        },
        {
            onFinish: () => {
                cartBusyId.value = null;
            },
        },
    );
}

function cancelCartOrder(orderId: number) {
    cartBusyId.value = orderId;
    router.post(
        `/my/${props.buyer.portal_token}/cart/${orderId}/cancel`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                cartBusyId.value = null;
            },
        },
    );
}

function gateLabelForTier(code: string): string {
    if (code === 'VVIP') return 'Lounge VVIP Selatan';
    if (code === 'VIP1' || code === 'VIP2') return 'Gate VIP Selatan';
    return 'Gate Utama Timur';
}

const countdownSummary = computed(() => {
    if (!props.event?.start_at) return null;
    const diff = new Date(props.event.start_at).getTime() - nowTick.value;
    if (Number.isNaN(diff)) return null;
    if (diff <= 0) return { label: 'Acara Berlangsung', isToday: true };
    const days = Math.floor(diff / 86400000);
    const hours = Math.floor((diff % 86400000) / 3600000);
    if (days > 0) return { label: `H-${days} (${hours} jam lagi)`, isToday: false };
    const mins = Math.floor((diff % 3600000) / 60000);
    return { label: `Hari Ini · ${hours}j ${mins}m lagi`, isToday: true };
});

const availableVouchers = computed(() => (props.vouchers || []).filter((v) => v.status === 'available'));
const availableVoucherTotal = computed(() => availableVouchers.value.reduce((acc, v) => acc + v.amount, 0));
const arrivedHubOrder = computed(() => props.foodOrders.find((o) => o.status === 'arrived_at_hub') ?? null);
const visibleRecentPayments = computed(() => (props.recentPayments || []).filter((p) => p.status === 'paid'));

function paymentStatusBadge(status: string): { label: string; classes: string } {
    if (status === 'paid') return { label: 'Lunas', classes: 'bg-[#E6F4F1] text-[#006858]' };
    if (status === 'pending') return { label: 'Menunggu Bayar', classes: 'bg-[#FEF3C7] text-[#92400E]' };
    if (status === 'expired') return { label: 'Kedaluwarsa', classes: 'bg-[#F3F5F4] text-[#60706D]' };
    return { label: status, classes: 'bg-rose-50 text-rose-700' };
}

const claimingFestivalQuota = ref(false);

function claimFamilyFestivalTickets() {
    if (claimingFestivalQuota.value) return;
    const qty = Math.min(2, Math.max(0, Number(props.linkedFamily?.remaining_quota ?? 0)));
    if (qty < 1) return;

    claimingFestivalQuota.value = true;
    router.post(
        '/parent/redeem-festival',
        { slots: Array.from({ length: qty }, () => 'FESTIVAL') },
        {
            preserveScroll: true,
            onFinish: () => {
                claimingFestivalQuota.value = false;
            },
        },
    );
}

// Wali Murid SAANS linking & post-registration confirmation prompt
const isFamilyPromptOpen = ref(Boolean(props.showParentPrompt || props.autoOpenFamilyModal));
const isTypingFamily = ref(false);
const familyPromptStep = ref<'ask' | 'verify'>(
    props.autoOpenFamilyModal || (props.matchingFamilies && props.matchingFamilies.length > 0) ? 'verify' : 'ask',
);
const selectedHintFamilyId = ref<number | null>(props.matchingFamilies?.[0]?.id ?? null);

const linkFamilyForm = useForm({
    family_id: props.matchingFamilies?.[0]?.id ?? (null as number | null),
    identifier: '',
    birth_date: '',
    access_code: '',
    relationship_label: 'Ayah / Ibu',
});

const selectedMatchingHint = computed(() => (props.matchingFamilies || []).find((f) => f.id === selectedHintFamilyId.value) ?? null);

function openFamilyLinkModal(preferHint = true) {
    isTypingFamily.value = false;
    linkFamilyForm.clearErrors();
    if (preferHint && props.matchingFamilies && props.matchingFamilies.length > 0) {
        selectedHintFamilyId.value = props.matchingFamilies[0].id;
        linkFamilyForm.family_id = props.matchingFamilies[0].id;
        familyPromptStep.value = 'verify';
    } else {
        selectedHintFamilyId.value = null;
        linkFamilyForm.family_id = null;
        familyPromptStep.value = 'verify';
    }
    isFamilyPromptOpen.value = true;
}

function chooseManualKkEntry() {
    isTypingFamily.value = false;
    selectedHintFamilyId.value = null;
    linkFamilyForm.family_id = null;
    linkFamilyForm.clearErrors();
    familyPromptStep.value = 'verify';
}

function dismissFamilyPromptModal(choice: 'later' | 'general' = 'later') {
    isTypingFamily.value = false;
    isFamilyPromptOpen.value = false;
    router.post('/portal/dismiss-family-prompt', { choice }, { preserveScroll: true });
}

function submitLinkFamily() {
    linkFamilyForm.family_id = selectedHintFamilyId.value;
    linkFamilyForm.post('/portal/link-family', {
        preserveScroll: true,
        onSuccess: () => {
            isFamilyPromptOpen.value = false;
            linkFamilyForm.reset('identifier', 'birth_date', 'access_code');
        },
    });
}

// Upgrade modal
const upgradingTicket = ref<TicketItem | null>(null);
const selectedTarget = ref<UpgradeTarget | null>(null);
const liveVipSeatMap = ref<VipSeatMapPayload>(props.vipSeatMap);
watch(
    () => props.vipSeatMap,
    (val) => {
        if (val) liveVipSeatMap.value = val;
    },
);
const refreshingUpgradeSeats = ref(false);
const selectedUpgradeSeats = ref<string[]>([]);
const upgradeForm = useForm({
    to_tier_id: 0,
    custom_amount: 0,
    seat_code: '',
    payment_method: 'qris' as 'qris' | 'va',
    payment_channel: '',
});

watch(selectedUpgradeSeats, (codes) => {
    upgradeForm.seat_code = codes[0] || '';
    upgradeForm.clearErrors('seat_code');
});

async function refreshUpgradeSeatMap() {
    refreshingUpgradeSeats.value = true;
    try {
        const res = await fetch('/tickets/seats', { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const payload = (await res.json()) as VipSeatMapPayload;
            liveVipSeatMap.value = payload;
            const available = new Set<string>();
            for (const row of payload.vip1Rows) {
                for (const s of [...row.leftSeats, ...row.rightSeats]) {
                    if (s.status === 'AVAILABLE') available.add(s.seat_code);
                }
            }
            for (const row of payload.vip2Rows) {
                for (const s of [...row.leftSeats, ...row.rightSeats]) {
                    if (s.status === 'AVAILABLE') available.add(s.seat_code);
                }
            }
            selectedUpgradeSeats.value = selectedUpgradeSeats.value.filter((c) => available.has(c));
        }
    } finally {
        refreshingUpgradeSeats.value = false;
    }
}

function openUpgradeModal(ticket: TicketItem) {
    upgradingTicket.value = ticket;
    selectTarget(ticket.upgrade_targets[0] ?? null);
    void refreshUpgradeSeatMap();
}

function selectTarget(target: UpgradeTarget | null) {
    selectedTarget.value = target;
    selectedUpgradeSeats.value = [];
    upgradeForm.clearErrors();
    if (target) {
        upgradeForm.to_tier_id = target.to_tier_id;
        upgradeForm.custom_amount = target.min_total;
        upgradeForm.seat_code = '';
    }
}

const upgradeTargetNeedsSeat = computed(() => selectedTarget.value?.to_tier_code === 'VIP1' || selectedTarget.value?.to_tier_code === 'VIP2');
const upgradeSeatError = computed(() => (upgradeForm.errors as Record<string, string | undefined>).seat_code || '');

const finalUpgradePay = computed(() => {
    if (!selectedTarget.value) return 0;
    return selectedTarget.value.is_donation ? Number(upgradeForm.custom_amount || 0) : selectedTarget.value.min_total;
});
const upgradeQrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const {
    mode: ticketingPaymentMode,
    vaChannels: ticketingVaChannels,
    options: ticketingPaymentOptions,
    paymentMethod: cartPaymentMethod,
    paymentChannel: cartPaymentChannel,
    serviceFee: cartPaymentFeePreview,
    paymentActionLabel: cartPaymentActionLabel,
} = usePaymentMethodOptions('ticketing', () => Number(props.cartOrders[0]?.total_amount ?? 0), upgradeQrisFeePercent);
void cartPaymentFeePreview;

const {
    mode: upgradePaymentMode,
    paymentMethod: upgradePaymentMethod,
    paymentChannel: upgradePaymentChannel,
    serviceFee: upgradeQrisFee,
} = usePaymentMethodOptions(
    () => (selectedTarget.value?.is_donation || selectedTarget.value?.to_tier_code === 'VVIP' ? 'vvip_ticketing' : 'ticketing'),
    finalUpgradePay,
    upgradeQrisFeePercent,
);
const upgradeGrandTotal = computed(() => finalUpgradePay.value + upgradeQrisFee.value);

function submitUpgrade() {
    if (!upgradingTicket.value || !selectedTarget.value) return;
    if (upgradeTargetNeedsSeat.value && !upgradeForm.seat_code) return;
    upgradeForm.payment_method = upgradePaymentMethod.value;
    upgradeForm.payment_channel = upgradePaymentMethod.value === 'va' ? upgradePaymentChannel.value : '';
    upgradeForm.post(`/my/${props.buyer.portal_token}/tickets/${upgradingTicket.value.id}/upgrade`, {
        onError: () => {
            void refreshUpgradeSeatMap();
        },
    });
}

function confirmFoodReceived(orderId: number) {
    router.post(`/my/${props.buyer.portal_token}/orders/${orderId}/complete`, {}, { preserveScroll: true });
}

const activeOrderCount = computed(() => props.foodOrders.filter((o) => !['completed', 'rejected_by_tenant', 'cancelled'].includes(o.status)).length);

function isTicketReadyForScan(t: TicketItem): boolean {
    return t.status !== 'checked_in' || t.paid_upgrades.some((u) => !u.fulfilled_at);
}

function ticketSeatLabel(t: TicketItem): string | null {
    if (t.seat_code) return `Kursi ${t.seat_code}`;
    return t.current_tier.code === 'VVIP' ? 'Kursi Diatur Panitia' : null;
}

function wristbandDotColor(color?: string | null): string {
    const c = (color || '').toLowerCase();
    if (c === 'sky' || c === 'blue') return '#1D70B8';
    if (c === 'violet' || c === 'maroon' || c === 'purple' || c === 'crimson') return '#BE123C';
    if (c === 'amber' || c === 'gold') return '#D4A024';
    return '#007B69';
}

const showCheckinModal = ref(false);
const checkinInitialTicketId = ref<number | null>(null);
const checkinInitialShowGuide = ref(false);
const pendingCheckinCount = computed(() => props.tickets.filter(isTicketReadyForScan).length);
const checkedInTicketsCount = computed(() => props.tickets.filter((t) => !isTicketReadyForScan(t)).length);

const ticketFilter = ref<'all' | 'ready' | 'checked_in'>('all');
const filteredTickets = computed(() => {
    if (ticketFilter.value === 'ready') return props.tickets.filter(isTicketReadyForScan);
    if (ticketFilter.value === 'checked_in') return props.tickets.filter((t) => !isTicketReadyForScan(t));
    return props.tickets;
});
const hasClosedUpgradeTargets = computed(
    () => !props.ticketPurchaseStatus.is_open && props.tickets.some((t) => !t.pending_upgrade_payment_code && t.upgrade_targets.length > 0),
);

const copiedTicketId = ref<number | null>(null);
const downloadingTicketId = ref<number | null>(null);
const expandedTicketIds = ref<number[]>([]);

function isTicketExpanded(ticketId: number): boolean {
    return expandedTicketIds.value.includes(ticketId);
}

function toggleTicketExpand(ticketId: number) {
    if (isTicketExpanded(ticketId)) {
        expandedTicketIds.value = expandedTicketIds.value.filter((id) => id !== ticketId);
    } else {
        expandedTicketIds.value = [...expandedTicketIds.value, ticketId];
    }
}

async function copyPortalTicketCode(ticketId: number, ticketCode: string) {
    try {
        await navigator.clipboard.writeText(ticketCode);
    } catch {
        // Fallback diabaikan jika clipboard diblokir browser
    }
    copiedTicketId.value = ticketId;
    window.setTimeout(() => {
        if (copiedTicketId.value === ticketId) {
            copiedTicketId.value = null;
        }
    }, 1800);
}

async function downloadPortalTicketQr(t: TicketItem) {
    if (!t.qr_token || downloadingTicketId.value === t.id) return;
    downloadingTicketId.value = t.id;
    try {
        await downloadTicketQrPng({
            value: t.qr_token,
            withLogo: true,
            fitCover: true,
            downloadLabel: `${t.ticket_code} · ${t.current_tier.code}`,
            fileName: `e-ticket-${t.ticket_code}.png`,
        });
    } finally {
        downloadingTicketId.value = null;
    }
}

function openCheckinModal(ticketId: number | null = null, withGuide = false) {
    checkinInitialTicketId.value = ticketId;
    checkinInitialShowGuide.value = withGuide;
    showCheckinModal.value = true;
}

function orderStepRank(status: string): number {
    const rank: Record<string, number> = {
        pending_payment: 0,
        waiting_tenant: 1,
        preparing: 2,
        ready_for_pickup: 2,
        claimed_by_runner: 3,
        on_delivery: 3,
        arrived_at_hub: 4,
        completed: 5,
    };
    return rank[status] ?? 0;
}

function stepReached(status: string, stepIndex: number): boolean {
    return orderStepRank(status) >= stepIndex;
}

function orderProgressWidth(status: string): string {
    const step = orderStepRank(status);
    if (step <= 1) return '0%';
    return `${Math.min(100, (step - 1) * 25)}%`;
}

const { roleTheme } = useRoleTheme();
const { isTicketPriceMasked, formatTicketPrice } = useTicketPriceDisplay();
</script>

<template>
    <Head :title="linkedFamily ? `Beranda Wali Murid — ${buyer.name}` : `Beranda — ${buyer.name}`" />

    <main class="relative z-10 mx-auto w-full max-w-xl bg-[#F8F9FB] pb-24 lg:max-w-[1520px] lg:bg-transparent lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Mobile Compact Portal Header & Hero (< 1024px) — matches Home, Bazar & Info -->
        <div class="lg:hidden">
            <section class="border-b border-[#EEDFB4]/70 bg-[#FBF0CE] px-4 pb-4 pt-[max(1rem,calc(env(safe-area-inset-top)+0.5rem))]">
                <div class="flex items-center justify-between gap-2">
                    <span
                        :class="[
                            'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-extrabold uppercase tracking-wider shadow-[0_3px_10px_rgba(15,23,42,0.05)]',
                            linkedFamily ? 'bg-[#F47B25] text-white' : 'bg-white text-[#9A4E16] ring-1 ring-black/[0.05]',
                        ]"
                    >
                        {{ linkedFamily ? 'Wali Murid SAANS' : 'Pengunjung GALAKSI' }}
                    </span>

                    <div v-if="countdownSummary" class="flex shrink-0 items-center">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-xs font-bold text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.06)] ring-1 ring-black/[0.05]"
                        >
                            <Calendar class="h-3.5 w-3.5 text-[#D96B27]" />
                            <span>{{ countdownSummary.label }}</span>
                        </span>
                    </div>
                </div>

                <div class="mt-3 min-w-0">
                    <h1 class="truncate text-[21px] font-bold leading-tight tracking-[-0.015em] text-[#1E242B]">{{ buyer.name }}</h1>
                    <p class="mt-1 text-[13.5px] font-medium leading-relaxed text-[#5A5344]">
                        <span>{{ buyer.phone }}</span>
                        <template v-if="linkedFamily?.children && linkedFamily.children.length > 0">
                            <span class="mx-1.5 text-[#C8B88A]">·</span>
                            <span>Ananda: {{ formatChildLine(linkedFamily.children) }}</span>
                        </template>
                        <template v-if="linkedFamily && linkedFamily.remaining_quota > 0">
                            <span class="mx-1.5 text-[#C8B88A]">·</span>
                            <span class="font-bold text-[#D96B27]">
                                Kuota gratis {{ linkedFamily.remaining_quota }}/{{ linkedFamily.max_free_tickets }} tiket
                            </span>
                        </template>
                    </p>
                </div>

                <div class="mt-3.5 grid grid-cols-3 gap-2">
                    <div class="rounded-2xl bg-white/95 px-2.5 py-2.5 text-center shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.05]">
                        <span class="block text-xs font-semibold text-[#64748B]">e-Ticket</span>
                        <span class="mt-0.5 block font-mono text-base font-extrabold tabular-nums text-[#1E242B]">{{ tickets.length }}</span>
                    </div>
                    <div class="rounded-2xl bg-white/95 px-2.5 py-2.5 text-center shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.05]">
                        <span class="block text-xs font-semibold text-[#64748B]">Pesanan</span>
                        <span class="mt-0.5 block font-mono text-base font-extrabold tabular-nums text-[#D96B27]">{{ activeOrderCount }}</span>
                    </div>
                    <div class="rounded-2xl bg-white/95 px-2.5 py-2.5 text-center shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.05]">
                        <span class="block text-xs font-semibold text-[#64748B]">Voucher Bazar</span>
                        <span class="mt-0.5 block font-mono text-[15px] font-extrabold tabular-nums text-[#9A4E16]">
                            {{ formatRupiah(availableVoucherTotal) }}
                        </span>
                    </div>
                </div>
            </section>

            <div class="space-y-3.5 px-4 pt-3.5">
                <!-- Compact PWA Install Prompt (Auto-hides if already installed) -->
                <PwaInstallCard :app-name="event?.name || 'GALAKSI 2027'" compact />

                <div
                    v-if="!linkedFamily && canLinkFamily && tickets.length > 0"
                    class="flex items-center justify-between gap-3 rounded-[22px] border border-[#EAD8A6] bg-[#FFFBF0] p-3.5 shadow-[0_4px_16px_rgba(15,23,42,0.04)]"
                >
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold text-[#9A6E14]">Wali Murid SAANS?</div>
                        <p class="mt-0.5 text-xs leading-snug text-[#5F6B7A]">
                            {{
                                matchingFamilies.length > 0
                                    ? `Terdeteksi data keluarga (${matchingFamilies[0].units.join(' · ')}) cocok dengan WA Anda.`
                                    : 'Hubungkan No. KK / NIS & tgl lahir anak untuk klaim 2 tiket gratis.'
                            }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="openFamilyLinkModal(true)"
                        class="shrink-0 cursor-pointer rounded-full bg-[#F47B25] px-4 py-2 text-xs font-extrabold text-white shadow-sm transition hover:bg-[#E06A18] active:scale-95"
                    >
                        Hubungkan
                    </button>
                </div>

                <!-- Ready at Hub Quick Notification Banner (Mobile) -->
                <div
                    v-if="arrivedHubOrder"
                    class="flex items-center justify-between gap-3 rounded-[22px] border border-[#F47B25]/30 bg-[#FFF7EF] p-4 shadow-[0_4px_16px_rgba(15,23,42,0.04)]"
                >
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold uppercase tracking-wider text-[#D96B27]">Pesanan Siap Diambil di Hub</div>
                        <div class="mt-0.5 truncate text-sm font-extrabold text-[#1E242B]">
                            {{ arrivedHubOrder.tenant_name }} · {{ arrivedHubOrder.hub_name }}
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="scrollToOrdersSection"
                        class="shrink-0 cursor-pointer rounded-2xl bg-[#F47B25] px-3 py-2 text-center text-white active:scale-95"
                    >
                        <span class="block text-[10px] font-bold uppercase text-white/85">PIN Ambil</span>
                        <span class="font-mono text-base font-extrabold text-white">{{ arrivedHubOrder.pickup_pin }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Desktop Editorial Header (>= 1024px) -->
        <div class="hidden items-end justify-between gap-6 border-b border-slate-200/80 pb-5 lg:flex">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <span
                        :class="[
                            'inline-flex items-center rounded-full px-3 py-1 text-[10.5px] font-extrabold uppercase tracking-[0.14em]',
                            linkedFamily
                                ? 'bg-[#FFF3E8] text-[#D96B27] ring-1 ring-[#F47B25]/25'
                                : 'bg-[#FFF5EC] text-[#9A4E16] ring-1 ring-[#D96B27]/15',
                        ]"
                    >
                        {{ linkedFamily ? 'Wali Murid SAANS' : 'Pengunjung GALAKSI' }}
                    </span>
                </div>
                <h1 class="mt-1.5 inline-block truncate text-2xl font-extrabold tracking-tight text-[#1E242B] lg:text-[28px]">
                    {{ buyer.name }}
                </h1>
                <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-[#5F6B7A]">
                    <span class="font-medium">{{ buyer.phone }}</span>
                    <template v-if="linkedFamily?.children && linkedFamily.children.length > 0">
                        <span class="text-slate-300">·</span>
                        <span
                            >Ananda: <strong class="font-bold text-[#1E242B]">{{ formatChildLine(linkedFamily.children) }}</strong></span
                        >
                    </template>
                    <template v-if="linkedFamily && linkedFamily.remaining_quota > 0">
                        <span class="text-slate-300">·</span>
                        <span>
                            Kuota gratis tersisa:
                            <strong class="text-[#D96B27]">{{ linkedFamily.remaining_quota }}/{{ linkedFamily.max_free_tickets }} tiket</strong>
                        </span>
                    </template>
                    <template v-if="!linkedFamily && canLinkFamily && tickets.length > 0">
                        <span class="text-slate-300">·</span>
                        <button
                            type="button"
                            @click="openFamilyLinkModal(true)"
                            class="cursor-pointer font-bold text-[#D96B27] underline-offset-2 hover:underline"
                        >
                            Hubungkan Data Siswa SAANS
                        </button>
                    </template>
                </p>
            </div>

            <span
                v-if="countdownSummary"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.06]"
            >
                <Calendar class="h-3.5 w-3.5 text-[#D96B27]" />
                <span>{{ countdownSummary.label }}</span>
            </span>
        </div>

        <div class="px-4 lg:px-0">
            <!-- Pending Payment Alert Banner -->
            <div
                v-if="pendingPayments.length > 0"
                class="mt-3.5 flex flex-col justify-between gap-3.5 rounded-3xl border border-[#EAD8A6] bg-[#FFFBF0] p-4 shadow-sm sm:flex-row sm:items-center sm:p-5 lg:mt-5 lg:border-0 lg:ring-1 lg:ring-[#EAD8A6]"
            >
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#FBF0D1] text-[#9A6E14]">
                        <CreditCard class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14] lg:text-xs">
                            {{ pendingPayments.length }} Pembayaran Menunggu Penyelesaian
                        </div>
                        <div class="mt-0.5 text-sm font-extrabold text-[#14201E]">
                            {{ pendingPayments[0].type_label }} ·
                            {{
                                pendingPayments[0].is_ticket ? formatTicketPrice(pendingPayments[0].amount) : formatRupiah(pendingPayments[0].amount)
                            }}
                        </div>
                        <div class="mt-0.5 text-[11px] text-[#546460]">
                            Kode: <span class="font-mono font-bold">{{ pendingPayments[0].payment_code }}</span>
                            <span v-if="pendingPayments[0].expires_at"> · Batas bayar {{ pendingPayments[0].expires_at }}</span>
                        </div>
                    </div>
                </div>
                <Link
                    :href="`/payments/${pendingPayments[0].payment_code}`"
                    class="inline-flex h-10 w-full shrink-0 items-center justify-center rounded-full bg-[#F47B25] px-5 text-xs font-extrabold text-white shadow-sm transition hover:bg-[#E06A18] active:scale-[0.98] sm:h-auto sm:w-auto sm:py-2.5"
                >
                    Lanjut Bayar →
                </Link>
            </div>

            <!-- Active Cart Hold (5-Minute Reservation Ready for QRIS Checkout or Cancel) -->
            <section v-if="cartOrders.length > 0" class="mt-3.5 space-y-3.5 lg:mt-6 lg:space-y-4">
                <div
                    v-for="cart in cartOrders"
                    :key="cart.id"
                    class="rounded-3xl border border-[var(--galaksi-soft-border)] bg-white p-4 shadow-sm sm:p-6 lg:border-0 lg:shadow-[0_16px_44px_rgba(15,23,42,0.08)] lg:ring-2 lg:ring-[var(--galaksi-soft-border)]"
                >
                    <div class="flex flex-col justify-between gap-4 border-b border-[#F0EFEA] pb-4 sm:flex-row sm:items-center">
                        <div class="flex items-start gap-3">
                            <div
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[var(--galaksi-soft-bg)] text-[var(--galaksi-accent)]"
                            >
                                <ShoppingBag class="h-5 w-5" />
                            </div>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-[var(--galaksi-accent)]">
                                        Keranjang Tiket Siap Checkout
                                    </span>
                                    <span class="rounded-full bg-[#FAF3DF] px-2.5 py-0.5 font-mono text-[11px] font-extrabold text-[#9A6E14]">
                                        {{ cart.order_number }}
                                    </span>
                                </div>
                                <p class="mt-0.5 text-xs text-[#546460]">
                                    Kuota kursi ditahan sementara untuk Anda. Otomatis dibatalkan dan kembali ke stok jika lewat 5 menit.
                                </p>
                            </div>
                        </div>

                        <div
                            class="inline-flex shrink-0 items-center gap-2 rounded-2xl bg-[#FFF8EB] px-4 py-2 text-xs font-extrabold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                        >
                            <Clock class="h-4 w-4 text-[#D97706]" />
                            <span
                                >Sisa Waktu: <span class="font-mono text-sm tabular-nums">{{ cartRemainingLabel(cart.expires_at) }}</span></span
                            >
                        </div>
                    </div>

                    <div class="mt-4 flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                        <div class="flex-1 space-y-1.5 text-xs">
                            <div
                                v-for="(item, idx) in cart.items"
                                :key="idx"
                                class="flex items-center justify-between rounded-xl bg-[#FAFBF9] px-3.5 py-2 ring-1 ring-black/[0.04]"
                            >
                                <span class="font-bold text-[#14201E]">
                                    {{ item.qty }}× {{ item.tier_name }}
                                    <span class="font-normal text-[#60706D]">({{ formatTicketPrice(item.unit_price) }}/tiket)</span>
                                </span>
                                <span class="font-extrabold tabular-nums text-[#14201E]">{{ formatTicketPrice(item.subtotal) }}</span>
                            </div>
                            <div v-if="cart.qris_fee_amount > 0" class="flex items-center justify-between px-1 text-[11px] text-[#60706D]">
                                <span>Biaya Transaksi</span>
                                <span class="font-bold tabular-nums text-[#14201E]">{{ formatTicketPrice(cart.qris_fee_amount) }}</span>
                            </div>
                            <PaymentMethodSelector
                                :mode="ticketingPaymentMode"
                                :va-channels="ticketingVaChannels"
                                v-model:payment-method="cartPaymentMethod"
                                v-model:payment-channel="cartPaymentChannel"
                                :qris-fee-percent="ticketingPaymentOptions.qris_fee_percent"
                                :va-fee-amount="ticketingPaymentOptions.va_fee_amount"
                                :va-fee-charged-to-buyer="ticketingPaymentOptions.va_fee_charged_to_buyer"
                                compact
                            />
                        </div>

                        <div
                            class="flex w-full flex-wrap items-center justify-between gap-3 rounded-2xl bg-[var(--galaksi-soft-bg-alt)] px-4 py-3 lg:w-auto lg:min-w-[330px]"
                        >
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-[#60706D]">Total Bayar</div>
                                <div class="text-lg font-extrabold tabular-nums text-[var(--galaksi-soft-text)]">
                                    {{ formatTicketPrice(cart.payable_amount) }}
                                </div>
                            </div>
                            <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:items-center">
                                <button
                                    type="button"
                                    :disabled="cartBusyId === cart.id"
                                    @click="cancelCartOrder(cart.id)"
                                    class="inline-flex h-10 cursor-pointer items-center justify-center gap-1.5 rounded-2xl bg-white px-4 text-xs font-bold text-rose-700 ring-1 ring-rose-200 transition hover:bg-rose-50 active:scale-95 disabled:opacity-50 lg:h-auto lg:rounded-full lg:py-2"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                    <span>Batalkan</span>
                                </button>
                                <button
                                    type="button"
                                    :disabled="cartBusyId === cart.id"
                                    @click="checkoutCartOrder(cart.id)"
                                    :class="[
                                        'inline-flex h-10 cursor-pointer items-center justify-center gap-1.5 rounded-2xl px-5 text-xs font-extrabold shadow-sm transition active:scale-95 disabled:opacity-50 lg:h-auto lg:rounded-full lg:py-2',
                                        roleTheme.publicHeaderBtnClass,
                                    ]"
                                >
                                    <span>{{ cartBusyId === cart.id ? 'Memproses...' : `${cartPaymentActionLabel} →` }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Main Content Area (Unified Flow — No Tabs) -->
            <div class="mt-4 grid min-w-0 items-start gap-5 lg:mt-5 lg:grid-cols-12 lg:gap-6">
                <!-- Left Main Column: Tickets -->
                <div class="w-full min-w-0 space-y-5 lg:col-span-7 xl:col-span-8">
                    <!-- SECTION 1: E-TICKET SAYA -->
                    <section class="space-y-3">
                        <div
                            v-if="tickets.length === 0"
                            class="relative overflow-hidden rounded-3xl border border-[var(--galaksi-soft-border)] bg-gradient-to-br from-white via-[#FAFDFB] to-[var(--galaksi-soft-bg)] p-6 shadow-[0_18px_48px_rgba(15,23,42,0.06)] sm:p-8"
                        >
                            <div
                                class="pointer-events-none absolute -right-14 -top-14 h-44 w-44 rounded-full bg-[var(--galaksi-soft-bg)] opacity-70"
                            />
                            <div class="pointer-events-none absolute -bottom-16 -left-12 h-40 w-40 rounded-full bg-[#D4A024]/[0.08]" />

                            <template v-if="linkedFamily">
                                <div class="relative flex flex-col justify-between gap-6 sm:flex-row sm:items-center">
                                    <div class="flex items-start gap-4">
                                        <div
                                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-[#F47B25] to-[#D96B27] text-white shadow-md shadow-[#F47B25]/25"
                                        >
                                            <KeyRound class="h-5 w-5" />
                                        </div>
                                        <div class="min-w-0">
                                            <span
                                                class="inline-flex items-center rounded-full bg-[#FFEFE4] px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#D96B27]"
                                            >
                                                Hak Wali Murid SAANS
                                            </span>
                                            <h2 class="mt-2 text-lg font-extrabold tracking-tight text-[#14201E] sm:text-xl">
                                                {{
                                                    linkedFamily.remaining_quota > 0
                                                        ? `${linkedFamily.remaining_quota} Tiket Festival Gratis Siap Diklaim`
                                                        : 'Belum Ada e-Ticket Aktif di Akun Ini'
                                                }}
                                            </h2>
                                            <p class="mt-1 max-w-xl text-xs leading-relaxed text-[#546460] sm:text-[13px]">
                                                <template v-if="linkedFamily.remaining_quota > 0">
                                                    Klaim kuota gratis keluarga Anda ({{ linkedFamily.remaining_quota }}/{{
                                                        linkedFamily.max_free_tickets
                                                    }}
                                                    tiket) atau pesan Kursi VVIP bernomor beserta bonus voucher bazar.
                                                </template>
                                                <template v-else>
                                                    Kuota tiket Festival gratis keluarga sudah terpakai ({{ linkedFamily.claimed_count }}/{{
                                                        linkedFamily.max_free_tickets
                                                    }}). Anda masih dapat memesan tiket tambahan atau Kursi VVIP.
                                                </template>
                                            </p>
                                            <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] font-bold text-[#9A4E16]">
                                                <span class="rounded-full bg-white/90 px-3 py-1 ring-1 ring-[#F47B25]/20">
                                                    Kuota Gratis: {{ linkedFamily.remaining_quota }}/{{ linkedFamily.max_free_tickets }}
                                                </span>
                                                <span class="rounded-full bg-white/90 px-3 py-1 ring-1 ring-[#F47B25]/20"> Akses Kursi VVIP </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 flex-col gap-2 sm:items-end">
                                        <button
                                            v-if="linkedFamily.remaining_quota > 0"
                                            type="button"
                                            :disabled="claimingFestivalQuota"
                                            @click="claimFamilyFestivalTickets"
                                            class="inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-xs font-extrabold text-white shadow-md shadow-[#F47B25]/25 transition hover:bg-[#E06A18] active:scale-[0.98] disabled:opacity-60"
                                        >
                                            <Ticket class="h-4 w-4" />
                                            <span>{{
                                                claimingFestivalQuota
                                                    ? 'Menerbitkan...'
                                                    : `Klaim ${Math.min(2, linkedFamily.remaining_quota)} Tiket Festival Gratis →`
                                            }}</span>
                                        </button>
                                        <Link
                                            href="/parent/vvip"
                                            :class="[
                                                'inline-flex h-11 items-center justify-center gap-2 rounded-full px-6 text-xs font-extrabold transition active:scale-[0.98]',
                                                linkedFamily.remaining_quota > 0
                                                    ? 'border border-[#D4A024]/45 bg-[#FDF9EE] text-[#9A6E14] hover:bg-[#FAF0D7]'
                                                    : 'bg-[#F47B25] text-white shadow-md shadow-[#F47B25]/25 hover:bg-[#E06A18]',
                                            ]"
                                        >
                                            <KeyRound class="h-4 w-4" />
                                            <span>Pesan Paket VVIP →</span>
                                        </Link>
                                    </div>
                                </div>
                            </template>

                            <template v-else>
                                <div class="relative flex flex-col justify-between gap-6 sm:flex-row sm:items-center">
                                    <div class="flex items-start gap-4">
                                        <div
                                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#FFF5EC] text-[#D96B27] ring-1 ring-[#D96B27]/15"
                                        >
                                            <Ticket class="h-5 w-5" />
                                        </div>
                                        <div class="min-w-0">
                                            <span
                                                class="inline-flex items-center rounded-full bg-[#FFF5EC] px-3 py-1 text-[11px] font-extrabold uppercase tracking-wider text-[#9A4E16]"
                                            >
                                                e-Ticket GALAKSI
                                            </span>
                                            <h2 class="mt-2 text-[20px] font-extrabold tracking-tight text-[#1E242B] sm:text-xl">
                                                Belum Ada e-Ticket Aktif
                                            </h2>
                                            <p class="mt-1.5 max-w-xl text-[13.5px] leading-relaxed text-[#5F6B7A] sm:text-sm">
                                                Pesan tiket Festival, VIP 2, atau VIP 1 dengan mudah. QR check-in akan tampil otomatis di sini setelah
                                                pembayaran terkonfirmasi.
                                            </p>
                                            <div class="mt-3 flex flex-wrap items-center gap-2 text-xs font-bold text-[#5F6B7A]">
                                                <span class="rounded-full bg-white/90 px-3 py-1.5 ring-1 ring-black/[0.06]">Check-in QR Instan</span>
                                                <span class="rounded-full bg-white/90 px-3 py-1.5 ring-1 ring-black/[0.06]"
                                                    >QRIS &amp; Virtual Account</span
                                                >
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 flex-col gap-2.5 sm:items-end">
                                        <Link
                                            href="/e-ticket"
                                            class="inline-flex h-12 items-center justify-center gap-2 rounded-2xl bg-[#F47B25] px-6 text-sm font-extrabold text-white shadow-[0_8px_20px_rgba(244,123,37,0.25)] transition hover:bg-[#E06816] active:scale-[0.98] sm:h-11 sm:rounded-full"
                                        >
                                            <Ticket class="h-4 w-4" />
                                            <span>Beli e-Ticket →</span>
                                        </Link>
                                        <button
                                            v-if="canLinkFamily"
                                            type="button"
                                            @click="openFamilyLinkModal(true)"
                                            class="inline-flex h-10 cursor-pointer items-center justify-center gap-1.5 rounded-full border border-[#EAD8A6] bg-[#FFFBF0] px-4 text-[13px] font-extrabold text-[#9A6E14] transition hover:bg-[#FAF0D7]"
                                        >
                                            <GraduationCap class="h-4 w-4" />
                                            <span>Saya Wali Murid SAANS</span>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- Integrated e-Ticket Header -->
                        <div v-if="tickets.length > 0" class="flex items-center justify-between gap-2.5">
                            <div class="flex min-w-0 items-center gap-2">
                                <h2 class="text-sm font-extrabold text-[#14201E] sm:text-base">e-Ticket Saya ({{ tickets.length }})</h2>
                                <span
                                    :class="[
                                        'rounded-full px-2.5 py-0.5 text-[10.5px] font-extrabold',
                                        pendingCheckinCount > 0 ? roleTheme.badgeClass : 'bg-emerald-100 text-emerald-700',
                                    ]"
                                >
                                    {{ pendingCheckinCount > 0 ? `${pendingCheckinCount} siap check-in` : 'Semua check-in ✓' }}
                                </span>
                            </div>
                            <button
                                type="button"
                                @click="openCheckinModal(null, true)"
                                class="shrink-0 cursor-pointer whitespace-nowrap rounded-full border border-slate-200 bg-white px-3 py-1.5 text-[11px] font-bold text-[#3F514E] transition hover:bg-slate-50 active:scale-95"
                            >
                                Cara Check-in
                            </button>
                        </div>

                        <!-- Compact e-Ticket List (Opsi 1 - Clean Card) -->
                        <div
                            v-if="tickets.length > 0"
                            class="overflow-hidden rounded-3xl border border-black/[0.06] bg-white shadow-[0_8px_24px_rgba(16,42,35,0.04)] lg:shadow-[0_14px_40px_rgba(16,42,35,0.06)]"
                        >
                            <!-- Integrated Status Tabs inside card top bar -->
                            <div
                                v-if="tickets.length > 1"
                                class="flex items-center gap-1.5 overflow-x-auto border-b border-[#F0EFEA] bg-[#FAF9F5]/80 px-4 py-2.5 sm:px-5"
                            >
                                <button
                                    type="button"
                                    @click="ticketFilter = 'all'"
                                    :class="[
                                        'shrink-0 cursor-pointer rounded-full px-3 py-1 text-[11px] font-bold transition',
                                        ticketFilter === 'all' ? 'shadow-xs bg-[#14201E] text-white' : 'text-[#546460] hover:bg-black/[0.04]',
                                    ]"
                                >
                                    Semua ({{ tickets.length }})
                                </button>
                                <button
                                    type="button"
                                    @click="ticketFilter = 'ready'"
                                    :class="[
                                        'shrink-0 cursor-pointer rounded-full px-3 py-1 text-[11px] font-bold transition',
                                        ticketFilter === 'ready' ? 'shadow-xs bg-[#F47B25] text-white' : 'text-[#546460] hover:bg-black/[0.04]',
                                    ]"
                                >
                                    Siap Scan ({{ pendingCheckinCount }})
                                </button>
                                <button
                                    type="button"
                                    @click="ticketFilter = 'checked_in'"
                                    :class="[
                                        'shrink-0 cursor-pointer rounded-full px-3 py-1 text-[11px] font-bold transition',
                                        ticketFilter === 'checked_in'
                                            ? 'shadow-xs bg-emerald-600 text-white'
                                            : 'text-[#546460] hover:bg-black/[0.04]',
                                    ]"
                                >
                                    Sudah Check-in ({{ checkedInTicketsCount }})
                                </button>
                            </div>

                            <div v-if="filteredTickets.length === 0" class="px-5 py-8 text-center text-xs font-medium text-[#60706D]">
                                Tidak ada e-Ticket pada filter status ini.
                            </div>

                            <div v-else class="divide-y divide-[#F0EFEA]">
                                <div v-for="t in filteredTickets" :key="t.id" class="px-4 py-3 transition hover:bg-[#FCFBF8] sm:px-5 sm:py-3.5">
                                    <div class="flex items-center justify-between gap-3 sm:gap-4">
                                        <!-- Ticket Core Identity (Clean 2-Line Row) -->
                                        <div class="min-w-0 flex-1 cursor-pointer" @click="toggleTicketExpand(t.id)">
                                            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                                <span
                                                    class="h-2.5 w-2.5 shrink-0 rounded-full"
                                                    :style="{ backgroundColor: wristbandDotColor(t.current_tier.wristband_color) }"
                                                />
                                                <span class="text-[13.5px] font-extrabold text-[#14201E]">
                                                    {{ t.current_tier.name }}
                                                </span>
                                                <span
                                                    v-if="ticketSeatLabel(t)"
                                                    class="rounded-md bg-[#F4F3EC] px-1.5 py-0.5 text-[10px] font-bold text-[#3F514E]"
                                                >
                                                    {{ ticketSeatLabel(t) }}
                                                </span>
                                                <span
                                                    v-if="isTicketReadyForScan(t)"
                                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700 ring-1 ring-emerald-200/70"
                                                >
                                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                                                    Siap Scan
                                                </span>
                                                <span
                                                    v-else
                                                    class="inline-flex items-center gap-1 rounded-full bg-[#F3F5F4] px-2 py-0.5 text-[10px] font-bold text-[#546460]"
                                                >
                                                    <CheckCircle2 class="h-3 w-3 text-emerald-600" />
                                                    Check-in
                                                </span>
                                            </div>

                                            <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11.5px] text-[#546460]">
                                                <span class="max-w-full truncate font-semibold text-[#2E3C39]">{{ t.holder_name }}</span>
                                                <button
                                                    type="button"
                                                    @click.stop="copyPortalTicketCode(t.id, t.ticket_code)"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded px-1 py-0.5 font-mono text-[10.5px] font-bold text-[#7D8A87] transition hover:bg-[#F3F2EC] hover:text-[#14201E]"
                                                    title="Salin kode tiket"
                                                >
                                                    <span>{{ copiedTicketId === t.id ? 'Tersalin' : t.ticket_code }}</span>
                                                    <Check v-if="copiedTicketId === t.id" class="h-2.5 w-2.5 text-emerald-600" />
                                                    <Copy v-else class="h-2.5 w-2.5 text-[#9AA6A3]" />
                                                </button>
                                                <Link
                                                    v-if="t.pending_upgrade_payment_code"
                                                    :href="`/payments/${t.pending_upgrade_payment_code}`"
                                                    @click.stop
                                                    class="inline-flex items-center rounded-full bg-[#F47B25] px-2 py-0.5 text-[10px] font-extrabold text-white sm:hidden"
                                                >
                                                    Lanjut Bayar →
                                                </Link>
                                                <button
                                                    v-else-if="t.upgrade_targets.length > 0 && ticketPurchaseStatus.is_open"
                                                    type="button"
                                                    @click.stop="openUpgradeModal(t)"
                                                    class="inline-flex cursor-pointer items-center gap-0.5 rounded-full bg-[#FAF6EC] px-2 py-0.5 text-[10px] font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] sm:hidden"
                                                >
                                                    <ArrowUpCircle class="h-2.5 w-2.5" />
                                                    <span>Upgrade</span>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Compact Single-Line Actions -->
                                        <div class="flex shrink-0 items-center gap-1.5">
                                            <button
                                                v-if="t.qr_token"
                                                type="button"
                                                @click="openCheckinModal(t.id, false)"
                                                :class="[
                                                    'inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-full px-3 text-[11px] font-extrabold transition active:scale-95 sm:px-3.5',
                                                    isTicketReadyForScan(t)
                                                        ? roleTheme.publicHeaderBtnClass
                                                        : 'border border-slate-200 bg-white text-[#3F514E] hover:bg-slate-50',
                                                ]"
                                            >
                                                <QrCode class="h-3.5 w-3.5" />
                                                <span class="hidden sm:inline">Lihat QR</span>
                                                <span class="sm:hidden">QR</span>
                                            </button>

                                            <button
                                                v-if="t.qr_token"
                                                type="button"
                                                :disabled="downloadingTicketId === t.id"
                                                @click="downloadPortalTicketQr(t)"
                                                class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full border border-slate-200 bg-white text-[#3F514E] transition hover:bg-slate-50 active:scale-95 disabled:opacity-60"
                                                title="Unduh gambar PNG QR Gate Pass"
                                                aria-label="Unduh QR"
                                            >
                                                <LoaderCircle v-if="downloadingTicketId === t.id" class="h-3.5 w-3.5 animate-spin" />
                                                <Download v-else class="h-3.5 w-3.5" />
                                            </button>

                                            <Link
                                                v-if="t.pending_upgrade_payment_code"
                                                :href="`/payments/${t.pending_upgrade_payment_code}`"
                                                class="hidden h-8 items-center gap-1 rounded-full bg-[#F47B25] px-3 text-[11px] font-extrabold text-white transition hover:bg-[#E06A18] sm:inline-flex"
                                            >
                                                <span>Lanjut Bayar</span>
                                            </Link>

                                            <button
                                                v-else-if="t.upgrade_targets.length > 0"
                                                type="button"
                                                :disabled="!ticketPurchaseStatus.is_open"
                                                @click="openUpgradeModal(t)"
                                                class="hidden h-8 cursor-pointer items-center gap-1 rounded-full bg-[#FAF6EC] px-3 text-[11px] font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] transition hover:bg-[#F5ECD5] active:scale-95 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400 disabled:ring-slate-200 sm:inline-flex"
                                                :title="ticketPurchaseStatus.is_open ? 'Upgrade kelas tiket' : ticketPurchaseStatus.message"
                                            >
                                                <ArrowUpCircle class="h-3.5 w-3.5" />
                                                <span>Upgrade</span>
                                            </button>

                                            <button
                                                type="button"
                                                @click="toggleTicketExpand(t.id)"
                                                class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full text-[#7D8A87] transition hover:bg-[#F3F2EC] hover:text-[#14201E]"
                                                :title="isTicketExpanded(t.id) ? 'Tutup detail' : 'Lihat detail tiket'"
                                                :aria-expanded="isTicketExpanded(t.id)"
                                            >
                                                <ChevronDown
                                                    :class="['h-4 w-4 transition-transform duration-200', isTicketExpanded(t.id) ? 'rotate-180' : '']"
                                                />
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Important Callouts (Voucher / Upgrade Gelang) -->
                                    <div
                                        v-if="t.bazar_voucher || t.paid_upgrades.some((u) => !u.fulfilled_at)"
                                        class="mt-2.5 flex flex-wrap items-center gap-2"
                                    >
                                        <div
                                            v-if="t.bazar_voucher"
                                            class="inline-flex flex-wrap items-center gap-2 rounded-xl bg-[#FDF9EE] px-2.5 py-1 text-[10.5px] ring-1 ring-[#EFE2BD]"
                                        >
                                            <span class="font-extrabold text-[#14201E]">
                                                Voucher <span class="font-mono text-[#D96B27]">{{ t.bazar_voucher.code }}</span> ·
                                                {{ formatRupiah(t.bazar_voucher.amount) }}
                                            </span>
                                            <button
                                                v-if="t.bazar_voucher.status === 'active'"
                                                type="button"
                                                @click="useVoucherInBazar(t.bazar_voucher.code)"
                                                class="cursor-pointer rounded-full bg-[#F47B25] px-2.5 py-0.5 text-[10px] font-extrabold text-white transition hover:bg-[#E06A18]"
                                            >
                                                Pakai →
                                            </button>
                                            <span v-else class="rounded-full bg-[#EFECE4] px-2 py-0.5 text-[9.5px] font-bold text-[#60706D]">
                                                {{ t.bazar_voucher.status === 'used' ? 'Terpakai' : 'Diproses' }}
                                            </span>
                                        </div>

                                        <div
                                            v-for="u in t.paid_upgrades.filter((x) => !x.fulfilled_at)"
                                            :key="u.id"
                                            class="rounded-xl bg-[#FAF6EC] px-2.5 py-1 text-[10.5px] text-[#9A6E14] ring-1 ring-[#EAE0C8]"
                                        >
                                            <span class="font-extrabold">Upgrade {{ u.from_tier }} → {{ u.to_tier }}:</span> tunjukkan QR ke petugas
                                            untuk tukar gelang baru.
                                        </div>
                                    </div>

                                    <!-- Expandable Detail Panel -->
                                    <div
                                        v-if="isTicketExpanded(t.id)"
                                        class="mt-2.5 grid grid-cols-2 gap-2.5 rounded-2xl bg-[#FAF9F5] px-3.5 py-2.5 text-[11px] ring-1 ring-black/[0.04] sm:grid-cols-4"
                                    >
                                        <div>
                                            <div class="text-[10px] font-semibold text-[#7D8A87]">Gate &amp; Open Gate</div>
                                            <div class="mt-0.5 font-bold text-[#14201E]">
                                                {{ gateLabelForTier(t.current_tier.code) }} ·
                                                {{ t.current_tier.open_gate_label || event?.open_gate_label || '07.30 WIB' }}
                                            </div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-semibold text-[#7D8A87]">Gelang Akses</div>
                                            <div class="mt-0.5 flex items-center gap-1.5 font-bold text-[#14201E]">
                                                <span
                                                    class="h-2 w-2 shrink-0 rounded-full"
                                                    :style="{ backgroundColor: wristbandDotColor(t.current_tier.wristband_color) }"
                                                />
                                                <span>{{ wristbandLabel(t.current_tier.wristband_color, t.current_tier.wristband_label) }}</span>
                                            </div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-semibold text-[#7D8A87]">Nominal Tiket</div>
                                            <div class="mt-0.5 font-bold tabular-nums text-[#14201E]">
                                                {{ t.total_paid_amount > 0 ? formatTicketPrice(t.total_paid_amount) : 'Gratis' }}
                                            </div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-semibold text-[#7D8A87]">Status Check-in</div>
                                            <div class="mt-0.5 font-bold text-[#14201E]">
                                                {{ t.status === 'checked_in' ? t.checked_in_at || 'Sudah Check-in' : 'Belum Check-in' }}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="hasClosedUpgradeTargets"
                                class="flex flex-wrap items-center justify-between gap-2 border-t border-amber-200/70 bg-amber-50/90 px-4 py-2.5 text-[11px] font-semibold text-amber-900 sm:px-5"
                            >
                                <div class="flex items-start gap-2">
                                    <Clock class="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-600" />
                                    <span>Upgrade kelas tiket sementara nonaktif: {{ ticketPurchaseStatus.message }}</span>
                                </div>
                                <button
                                    v-if="ticketPurchaseStatus.reason === 'upcoming'"
                                    type="button"
                                    @click="openScheduleFlyer"
                                    class="shrink-0 cursor-pointer rounded-full bg-white px-3 py-1 text-[10.5px] font-extrabold text-[#9A6E14] ring-1 ring-amber-300 transition hover:bg-amber-100/60"
                                >
                                    Lihat Jadwal &amp; VVIP →
                                </button>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Right Companion Column: Pesanan Bazar (Top), Riwayat Transaksi, & Dompet Voucher -->
                <aside class="w-full min-w-0 space-y-4 lg:col-span-5 xl:col-span-4">
                    <!-- 1. PESANAN BAZAR F&B -->
                    <section id="pesanan-bazar-section" class="space-y-3">
                        <!-- Slim single-line strip when no active orders so home stays compact without scroll -->
                        <div
                            v-if="foodOrders.length === 0"
                            class="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5 lg:border-0 lg:shadow-[0_12px_32px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
                        >
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#FAF3DF] text-[#9A6E14]">
                                    <UtensilsCrossed class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-sm font-extrabold text-[#14201E]">Pesanan Bazar F&amp;B</span>
                                        <span
                                            v-if="!bazarEligibility.can_order"
                                            class="rounded-full bg-[#FAF6EC] px-2.5 py-0.5 text-[10.5px] font-bold text-[#9A6E14] ring-1 ring-[#EAE0C8]"
                                        >
                                            {{
                                                bazarEligibility.reason === 'sales_closed'
                                                    ? 'Ditutup'
                                                    : bazarEligibility.reason === 'not_checked_in'
                                                      ? 'Menunggu Check-in'
                                                      : 'Khusus Peserta Check-in'
                                            }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-xs leading-relaxed text-[#546460]">
                                        <template v-if="bazarEligibility.can_order">
                                            Belum ada pesanan · Pesan menu dari {{ tenants.length }} tenant resmi tanpa antre.
                                        </template>
                                        <template v-else-if="bazarEligibility.reason === 'sales_closed'">
                                            Pemesanan Bazar F&amp;B saat ini sedang ditutup oleh panitia.
                                        </template>
                                        <template v-else>
                                            Pemesanan menu dibuka otomatis setelah e-Ticket berstatus Check-in di gerbang acara.
                                        </template>
                                    </p>
                                </div>
                            </div>
                            <Link
                                v-if="bazarEligibility.can_order"
                                href="/bazar"
                                class="inline-flex w-full shrink-0 items-center justify-center gap-1.5 rounded-full bg-[#F47B25] px-4 py-2 text-xs font-extrabold text-white shadow-[0_6px_14px_rgba(244,123,37,0.22)] transition hover:bg-[#E06816] active:scale-95"
                            >
                                <span>Pesan Menu →</span>
                            </Link>
                            <Link
                                v-else
                                href="/bazar"
                                class="inline-flex w-full shrink-0 items-center justify-center gap-1.5 rounded-full border border-slate-200 bg-[#F8F9FB] px-4 py-2 text-xs font-bold text-[#1E242B] transition hover:bg-slate-100 active:scale-95"
                            >
                                <span>Lihat Katalog →</span>
                            </Link>
                        </div>

                        <template v-else>
                            <div class="flex items-center justify-between gap-2.5">
                                <h2 class="text-sm font-extrabold text-[#14201E] sm:text-base">Pesanan Bazar F&amp;B ({{ foodOrders.length }})</h2>
                                <Link
                                    href="/bazar"
                                    class="inline-flex shrink-0 items-center gap-1 rounded-full bg-[#FFF7EF] px-3 py-1 text-[11px] font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/20 transition hover:bg-[#FFEFE4]"
                                >
                                    <span>Pesan Lagi</span>
                                    <span>→</span>
                                </Link>
                            </div>

                            <div class="space-y-3">
                                <div
                                    v-for="o in foodOrders"
                                    :key="o.id"
                                    class="rounded-3xl border border-black/[0.06] bg-white p-4 shadow-[0_8px_24px_rgba(16,42,35,0.04)] sm:p-5 lg:shadow-[0_12px_32px_rgba(16,42,35,0.04)]"
                                >
                                    <div class="flex items-start justify-between gap-3 border-b border-[#F0EFEA] pb-3.5">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                                <span :class="['font-mono text-[11px] font-extrabold', roleTheme.publicSoftTextClass]">{{
                                                    o.order_number
                                                }}</span>
                                                <span class="text-[11px] text-[#B4BEBB]">·</span>
                                                <span class="text-[11px] font-medium text-[#7D8A87]">{{ o.created_at }}</span>
                                            </div>
                                            <div class="mt-1 text-[14.5px] font-extrabold leading-snug text-[#14201E]">
                                                {{ o.tenant_name }}
                                            </div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-[#546460]">
                                                <span
                                                    v-if="o.booth_number"
                                                    class="inline-flex items-center rounded-md bg-[#FAF6EC] px-1.5 py-0.5 text-[10px] font-bold text-[#9A4E16] ring-1 ring-[#F47B25]/15"
                                                >
                                                    {{ o.booth_number }}
                                                </span>
                                                <span v-if="o.hub_name" class="inline-flex min-w-0 items-center gap-1">
                                                    <MapPin :class="['h-3 w-3 shrink-0', roleTheme.publicSoftTextClass]" />
                                                    <span class="truncate">{{ o.hub_name }}</span>
                                                </span>
                                            </div>
                                        </div>
                                        <div :class="['shrink-0 rounded-2xl px-3 py-1.5 text-center ring-1 ring-black/[0.06]', roleTheme.badgeClass]">
                                            <div class="text-[9px] font-extrabold uppercase tracking-wider opacity-80">PIN Ambil</div>
                                            <div class="font-mono text-base font-extrabold leading-tight tracking-wide">{{ o.pickup_pin }}</div>
                                        </div>
                                    </div>

                                    <!-- Rejection Alert -->
                                    <div
                                        v-if="o.status === 'rejected_by_tenant'"
                                        class="mt-3.5 rounded-2xl bg-rose-50 p-3 text-xs text-rose-700 ring-1 ring-rose-200"
                                    >
                                        <strong>Pesanan Ditolak Tenant:</strong> {{ o.rejection_reason || 'Stok habis' }}
                                    </div>

                                    <!-- 5-Step Progress Bar -->
                                    <div v-else class="relative mt-4">
                                        <!-- Connecting Track -->
                                        <div class="pointer-events-none absolute left-[10%] right-[10%] top-[13px] h-[2px] rounded-full bg-[#ECEEEB]">
                                            <div
                                                class="h-full rounded-full bg-[#F47B25] transition-all duration-300"
                                                :style="{ width: orderProgressWidth(o.status) }"
                                            />
                                        </div>

                                        <div class="relative z-10 grid grid-cols-5 gap-1 text-center text-[10px] leading-tight">
                                            <div :class="stepReached(o.status, 1) ? 'font-bold text-[#D96B27]' : 'font-medium text-[#8E9A97]'">
                                                <div
                                                    :class="[
                                                        'mx-auto mb-1.5 flex h-7 w-7 items-center justify-center rounded-full border transition-colors',
                                                        stepReached(o.status, 1)
                                                            ? 'border-[#F47B25] bg-[#FFF7EF] text-[#D96B27]'
                                                            : 'border-[#E2E7E5] bg-white text-[#9AA6A3]',
                                                    ]"
                                                >
                                                    <CheckCircle2 class="h-3.5 w-3.5" />
                                                </div>
                                                Dibayar
                                            </div>
                                            <div :class="stepReached(o.status, 2) ? 'font-bold text-[#D96B27]' : 'font-medium text-[#8E9A97]'">
                                                <div
                                                    :class="[
                                                        'mx-auto mb-1.5 flex h-7 w-7 items-center justify-center rounded-full border transition-colors',
                                                        stepReached(o.status, 2)
                                                            ? 'border-[#F47B25] bg-[#FFF7EF] text-[#D96B27]'
                                                            : 'border-[#E2E7E5] bg-white text-[#9AA6A3]',
                                                    ]"
                                                >
                                                    <UtensilsCrossed class="h-3.5 w-3.5" />
                                                </div>
                                                Dibuat
                                            </div>
                                            <div :class="stepReached(o.status, 3) ? 'font-bold text-[#D96B27]' : 'font-medium text-[#8E9A97]'">
                                                <div
                                                    :class="[
                                                        'mx-auto mb-1.5 flex h-7 w-7 items-center justify-center rounded-full border transition-colors',
                                                        stepReached(o.status, 3)
                                                            ? 'border-[#F47B25] bg-[#FFF7EF] text-[#D96B27]'
                                                            : 'border-[#E2E7E5] bg-white text-[#9AA6A3]',
                                                    ]"
                                                >
                                                    <Truck class="h-3.5 w-3.5" />
                                                </div>
                                                Diantar
                                            </div>
                                            <div :class="stepReached(o.status, 4) ? 'font-bold text-[#9A6E14]' : 'font-medium text-[#8E9A97]'">
                                                <div
                                                    :class="[
                                                        'mx-auto mb-1.5 flex h-7 w-7 items-center justify-center rounded-full border transition-colors',
                                                        stepReached(o.status, 4)
                                                            ? 'border-[#D4A024] bg-[#FCF2DC] text-[#9A6E14]'
                                                            : 'border-[#E2E7E5] bg-white text-[#9AA6A3]',
                                                    ]"
                                                >
                                                    <PackageCheck class="h-3.5 w-3.5" />
                                                </div>
                                                Di Hub
                                            </div>
                                            <div :class="stepReached(o.status, 5) ? 'font-bold text-[#059669]' : 'font-medium text-[#8E9A97]'">
                                                <div
                                                    :class="[
                                                        'mx-auto mb-1.5 flex h-7 w-7 items-center justify-center rounded-full border transition-colors',
                                                        stepReached(o.status, 5)
                                                            ? 'border-emerald-500 bg-emerald-50 text-emerald-600'
                                                            : 'border-[#E2E7E5] bg-white text-[#9AA6A3]',
                                                    ]"
                                                >
                                                    <CheckCircle2 class="h-3.5 w-3.5" />
                                                </div>
                                                Selesai
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        :class="[
                                            'mt-3.5 flex items-center justify-between gap-2 rounded-2xl px-3.5 py-2.5 text-xs ring-1',
                                            o.status === 'arrived_at_hub'
                                                ? 'bg-[#FCF6E6] text-[#9A6E14] ring-[#EAD8A6]'
                                                : o.status === 'completed'
                                                  ? 'bg-emerald-50/80 text-emerald-800 ring-emerald-200/70'
                                                  : o.status === 'rejected_by_tenant'
                                                    ? 'bg-rose-50/70 text-rose-800 ring-rose-200/70'
                                                    : 'bg-[#FAFBF9] text-[#2E3C39] ring-black/[0.05]',
                                        ]"
                                    >
                                        <span class="flex min-w-0 items-center gap-2 font-bold">
                                            <span
                                                :class="[
                                                    'h-2 w-2 shrink-0 rounded-full',
                                                    o.status === 'arrived_at_hub'
                                                        ? 'animate-pulse bg-[#D4A024]'
                                                        : o.status === 'completed'
                                                          ? 'bg-emerald-500'
                                                          : o.status === 'rejected_by_tenant'
                                                            ? 'bg-rose-500'
                                                            : o.status === 'pending_payment'
                                                              ? 'bg-slate-400'
                                                              : 'animate-pulse bg-[#F47B25]',
                                                ]"
                                            />
                                            <span class="truncate">{{ o.status_label }}</span>
                                        </span>
                                        <span v-if="o.runner_name" class="shrink-0 text-[11px] font-bold text-[#D96B27]">
                                            Runner: {{ o.runner_name }}
                                        </span>
                                    </div>

                                    <div class="mt-3.5 space-y-2 text-xs text-[#546460]">
                                        <div v-for="item in o.items" :key="item.id" class="flex items-start justify-between gap-3">
                                            <span class="min-w-0 flex-1 leading-snug">
                                                <span class="font-bold text-[#1E242B]">{{ item.qty }}×</span> {{ item.name }}
                                            </span>
                                            <span class="shrink-0 font-semibold tabular-nums text-[#14201E]">{{
                                                formatRupiah(item.line_total)
                                            }}</span>
                                        </div>
                                        <div
                                            class="flex items-center justify-between border-t border-dashed border-[#E8E6DF] pt-2.5 text-[13px] font-extrabold text-[#14201E]"
                                        >
                                            <span>Subtotal</span>
                                            <span class="tabular-nums text-[var(--galaksi-soft-text)]">{{ formatRupiah(o.subtotal_amount) }}</span>
                                        </div>
                                    </div>

                                    <!-- Pay pending or Confirm Arrived CTA -->
                                    <div v-if="o.pending_payment_code || o.status === 'arrived_at_hub' || o.status === 'completed'" class="mt-3.5">
                                        <Link
                                            v-if="o.pending_payment_code"
                                            :href="`/payments/${o.pending_payment_code}`"
                                            :class="[
                                                'flex w-full items-center justify-center rounded-full px-4 py-2.5 text-xs font-extrabold transition',
                                                roleTheme.pillBgClass,
                                            ]"
                                        >
                                            Lanjutkan Pembayaran
                                        </Link>

                                        <button
                                            v-else-if="o.status === 'arrived_at_hub'"
                                            type="button"
                                            @click="confirmFoodReceived(o.id)"
                                            :class="[
                                                'flex w-full cursor-pointer items-center justify-center gap-2 rounded-full px-4 py-3 text-xs font-extrabold shadow-sm transition',
                                                roleTheme.publicHeaderBtnClass,
                                            ]"
                                        >
                                            <CheckCircle2 class="h-4 w-4" />
                                            <span>Pesanan Sudah Saya Ambil — Konfirmasi &amp; Selesai</span>
                                        </button>

                                        <div
                                            v-else-if="o.status === 'completed'"
                                            class="flex items-center justify-center gap-1.5 rounded-full bg-[var(--galaksi-soft-bg)] py-2.5 text-xs font-bold text-[var(--galaksi-accent)]"
                                        >
                                            <CheckCircle2 class="h-4 w-4" />
                                            <span>Pesanan Selesai ({{ o.completed_at }})</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </section>

                    <!-- 2. Riwayat Transaksi Terakhir -->
                    <div
                        v-if="visibleRecentPayments.length > 0"
                        class="rounded-3xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5 lg:border-0 lg:shadow-[0_12px_32px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
                    >
                        <div class="flex items-center gap-2.5 border-b border-[#F0EFEA] pb-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#F3F5F4] text-[#2E3C39]">
                                <ReceiptText class="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <div class="truncate text-xs font-extrabold text-[#14201E]">Riwayat Transaksi</div>
                                <div class="text-[11px] text-[#60706D]">5 transaksi berhasil terbaru</div>
                            </div>
                        </div>

                        <div class="mt-3.5 space-y-2">
                            <div
                                v-for="p in visibleRecentPayments"
                                :key="p.id"
                                class="flex items-center justify-between gap-2 rounded-2xl bg-[#FAFBF9] px-3.5 py-2.5 text-xs ring-1 ring-black/[0.04]"
                            >
                                <div class="min-w-0">
                                    <div class="truncate font-bold text-[#14201E]">{{ p.type_label }}</div>
                                    <div class="truncate font-mono text-[10px] text-[#60706D]">{{ p.payment_code }} · {{ p.created_at }}</div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <div class="font-extrabold tabular-nums text-[#14201E]">
                                        {{ p.is_ticket ? formatTicketPrice(p.amount) : formatRupiah(p.amount) }}
                                    </div>
                                    <Link
                                        v-if="p.status === 'pending'"
                                        :href="`/payments/${p.payment_code}`"
                                        class="mt-0.5 inline-block rounded-full bg-[#FEF3C7] px-2 py-0.5 text-[10px] font-extrabold text-[#92400E] hover:underline"
                                    >
                                        Bayar →
                                    </Link>
                                    <span
                                        v-else
                                        :class="[
                                            'mt-0.5 inline-block rounded-full px-2 py-0.5 text-[10px] font-bold',
                                            paymentStatusBadge(p.status).classes,
                                        ]"
                                    >
                                        {{ paymentStatusBadge(p.status).label }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Dompet Voucher Bazar (Ditampilkan hanya jika ada voucher) -->
                    <div
                        v-if="(vouchers || []).length > 0"
                        class="rounded-3xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5 lg:border-0 lg:shadow-[0_12px_32px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
                    >
                        <div class="flex items-center justify-between gap-2 border-b border-[#F0EFEA] pb-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#FAF3DF] text-[#9A6E14]">
                                    <Wallet class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-extrabold text-[#14201E]">Dompet Voucher Bazar</div>
                                    <div class="text-[11px] text-[#60706D]">{{ availableVouchers.length }} voucher aktif</div>
                                </div>
                            </div>
                            <span class="shrink-0 rounded-full bg-[#FAF3DF] px-2.5 py-1 text-xs font-extrabold tabular-nums text-[#9A6E14]">
                                {{ formatRupiah(availableVoucherTotal) }}
                            </span>
                        </div>

                        <div class="mt-3 space-y-2">
                            <div
                                v-for="v in vouchers"
                                :key="v.id"
                                class="flex items-center justify-between gap-3 rounded-2xl px-3.5 py-2.5 text-xs ring-1"
                                :class="v.status === 'available' ? 'bg-[#FDF9EE] ring-[#EFE2BD]' : 'bg-[#FAFBF9] opacity-70 ring-black/[0.05]'"
                            >
                                <div class="min-w-0">
                                    <div class="font-mono font-extrabold text-[#14201E]">{{ v.code }}</div>
                                    <div class="text-[11px] text-[#546460]">
                                        Senilai <strong class="text-[#9A6E14]">{{ formatRupiah(v.amount) }}</strong>
                                        <span v-if="v.ticket_code"> · {{ v.ticket_code }}</span>
                                    </div>
                                </div>
                                <button
                                    v-if="v.status === 'available'"
                                    type="button"
                                    @click="useVoucherInBazar(v.code)"
                                    class="shrink-0 cursor-pointer rounded-full bg-[#F47B25] px-3 py-1.5 text-[11px] font-extrabold text-white transition hover:bg-[#E06A18]"
                                >
                                    Pakai
                                </button>
                                <span v-else class="shrink-0 rounded-full bg-[#E6ECEA] px-2.5 py-1 text-[10px] font-bold text-[#60706D]">
                                    Terpakai
                                </span>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>

        <!-- Light Modal: Ganti Kelas -->
        <Teleport to="body">
            <div
                v-if="upgradingTicket"
                class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 p-0 backdrop-blur-sm sm:items-center sm:p-4"
                @click.self="upgradingTicket = null"
            >
                <div
                    :class="[
                        'galaksi-sheet-enter flex max-h-[90dvh] w-full flex-col overflow-hidden rounded-t-3xl border-t border-slate-200 bg-white text-[#14201E] shadow-2xl sm:rounded-3xl sm:border-t-0',
                        upgradeTargetNeedsSeat ? 'max-w-6xl' : 'max-w-xl sm:max-w-md',
                    ]"
                >
                    <div class="shrink-0 px-5 pt-4 sm:px-6 sm:pt-5">
                        <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#DCE3E0] sm:hidden" />
                        <div class="flex items-start justify-between border-b border-[#F0EFEA] pb-3">
                            <div>
                                <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Pindah Kelas Tiket</span>
                                <h3 class="mt-0.5 text-lg font-extrabold text-[#14201E]">
                                    {{ upgradingTicket.ticket_code }} ({{ upgradingTicket.current_tier.name }})
                                </h3>
                            </div>
                            <button
                                type="button"
                                @click="upgradingTicket = null"
                                class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-[#6E7C79] transition hover:bg-slate-200"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>
                    </div>

                    <div
                        class="galaksi-scrollbar min-h-0 flex-1 overflow-y-auto px-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-3 sm:px-6 sm:pb-6"
                    >
                        <p class="rounded-2xl bg-[var(--galaksi-soft-bg)] px-3.5 py-2.5 text-[11px] font-medium text-[var(--galaksi-soft-text)]">
                            Setelah pembayaran lunas, kursi kelas <strong>{{ upgradingTicket.current_tier.name }}</strong> Anda sebelumnya akan
                            otomatis tersedia kembali untuk peserta lain.
                        </p>

                        <div
                            v-if="!ticketPurchaseStatus.is_open"
                            class="mt-3 flex items-start gap-2 rounded-2xl bg-amber-50 px-3.5 py-2.5 text-[11px] font-semibold text-amber-900 ring-1 ring-amber-200"
                        >
                            <Clock class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                            <span>{{ ticketPurchaseStatus.message }}</span>
                        </div>

                        <div class="mt-4 space-y-2.5">
                            <button
                                v-for="target in upgradingTicket.upgrade_targets"
                                :key="target.to_tier_id"
                                type="button"
                                :disabled="target.available_quota < 1"
                                @click="selectTarget(target)"
                                :class="[
                                    'flex w-full cursor-pointer items-center justify-between rounded-2xl p-3.5 text-left ring-1 transition disabled:opacity-40',
                                    selectedTarget?.to_tier_id === target.to_tier_id
                                        ? 'bg-[var(--galaksi-soft-bg)] ring-2 ring-[var(--galaksi-accent)]'
                                        : 'bg-[#FAFBF9] ring-black/[0.06] hover:bg-[var(--galaksi-soft-bg-alt)]',
                                ]"
                            >
                                <div>
                                    <div class="text-sm font-extrabold text-[#14201E]">{{ target.to_tier_name }}</div>
                                    <div class="text-[11px] text-[#60706D]">
                                        Sisa {{ target.available_quota }} kursi · {{ wristbandLabel(target.wristband_color, target.wristband_label) }}
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm font-extrabold tabular-nums text-[var(--galaksi-soft-text)]">
                                        {{ target.is_donation ? 'Min. ' : '' }}{{ formatTicketPrice(target.min_total) }}
                                    </div>
                                    <div v-if="target.upgrade_fee > 0" class="text-[10px] text-[#7D8A87]">
                                        termasuk biaya {{ formatTicketPrice(target.upgrade_fee) }}
                                    </div>
                                </div>
                            </button>
                        </div>

                        <form v-if="selectedTarget" @submit.prevent="submitUpgrade" class="mt-4 space-y-3">
                            <div v-if="selectedTarget.is_donation" class="rounded-2xl bg-[#FAF8F1] p-3.5 ring-1 ring-[#EAE3CE]">
                                <label class="mb-1 block text-xs font-bold text-[#9A6E14]">
                                    Nominal Pilihan VVIP (Min. {{ formatTicketPrice(selectedTarget.min_total) }})
                                </label>
                                <div
                                    v-if="isTicketPriceMasked"
                                    class="flex items-center justify-between rounded-xl border border-[#DCE3E0] bg-white px-3 py-2 text-sm font-extrabold tabular-nums text-[#14201E]"
                                >
                                    <span>Paket Standar VVIP (Min. Rp ?K)</span>
                                    <span class="font-mono text-xs text-[#9A6E14]">Rp ?K</span>
                                </div>
                                <input
                                    v-else
                                    v-model.number="upgradeForm.custom_amount"
                                    type="number"
                                    :min="selectedTarget.min_total"
                                    step="5000"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-white px-3 py-2 text-sm font-extrabold tabular-nums text-[#14201E] outline-none focus:border-[#007B69]"
                                />
                                <p v-if="upgradeForm.errors.custom_amount" class="mt-1 text-xs font-semibold text-rose-600">
                                    {{ upgradeForm.errors.custom_amount }}
                                </p>
                            </div>

                            <div v-if="upgradeTargetNeedsSeat" class="space-y-2">
                                <AuditoriumSeatPicker
                                    :seat-map="liveVipSeatMap"
                                    :vip1-target-count="selectedTarget.to_tier_code === 'VIP1' ? 1 : 0"
                                    :vip2-target-count="selectedTarget.to_tier_code === 'VIP2' ? 1 : 0"
                                    :focus-tier="
                                        selectedTarget.to_tier_code === 'VIP1' ? 'VIP1' : selectedTarget.to_tier_code === 'VIP2' ? 'VIP2' : null
                                    "
                                    v-model:selected-seat-codes="selectedUpgradeSeats"
                                    compact
                                    show-refresh-button
                                    :loading-refresh="refreshingUpgradeSeats"
                                    @refresh="refreshUpgradeSeatMap"
                                />
                                <p v-if="upgradeSeatError" class="text-xs font-semibold text-rose-600">
                                    {{ upgradeSeatError }}
                                </p>
                            </div>

                            <PaymentMethodSelector
                                :mode="upgradePaymentMode"
                                :va-channels="ticketingVaChannels"
                                v-model:payment-method="upgradePaymentMethod"
                                v-model:payment-channel="upgradePaymentChannel"
                                :qris-fee-percent="ticketingPaymentOptions.qris_fee_percent"
                                :va-fee-amount="ticketingPaymentOptions.va_fee_amount"
                                :va-fee-charged-to-buyer="ticketingPaymentOptions.va_fee_charged_to_buyer"
                                compact
                            />

                            <div
                                v-if="upgradeQrisFee > 0"
                                class="flex items-center justify-between rounded-xl bg-[#FAFBF9] px-3 py-2 text-xs text-[#60706D]"
                            >
                                <span>Biaya Transaksi</span>
                                <span class="font-bold tabular-nums text-[#14201E]">{{ formatTicketPrice(upgradeQrisFee) }}</span>
                            </div>

                            <button
                                type="submit"
                                :disabled="
                                    !ticketPurchaseStatus.is_open ||
                                    upgradeForm.processing ||
                                    selectedTarget.available_quota < 1 ||
                                    (upgradeTargetNeedsSeat && !upgradeForm.seat_code)
                                "
                                :class="[
                                    'w-full cursor-pointer rounded-2xl px-4 py-3 text-sm font-extrabold shadow-sm transition disabled:cursor-not-allowed disabled:opacity-50 lg:rounded-full',
                                    roleTheme.publicHeaderBtnClass,
                                ]"
                            >
                                {{
                                    !ticketPurchaseStatus.is_open
                                        ? 'Jadwal Upgrade Belum Dibuka / Tutup'
                                        : upgradeForm.processing
                                          ? 'Menyiapkan Pembayaran...'
                                          : upgradeTargetNeedsSeat && !upgradeForm.seat_code
                                            ? `Pilih 1 Kursi ${selectedTarget.to_tier_name} Terlebih Dahulu`
                                            : `Lanjut Bayar ${formatTicketPrice(upgradeGrandTotal)}`
                                }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Responsive Modal / Bottom Sheet: Konfirmasi & Tautkan Wali Murid SAANS (Unified Auth Theme) -->
        <Teleport to="body">
            <div
                v-if="isFamilyPromptOpen"
                class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
                @click.self="dismissFamilyPromptModal('later')"
            >
                <div
                    class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[460px] lg:rounded-3xl lg:p-8"
                >
                    <div class="flex items-center justify-between gap-3">
                        <button
                            type="button"
                            @click="
                                familyPromptStep === 'verify' && !autoOpenFamilyModal && !canLinkFamily
                                    ? (familyPromptStep = 'ask')
                                    : dismissFamilyPromptModal('later')
                            "
                            :aria-label="familyPromptStep === 'verify' ? 'Tutup verifikasi' : 'Tutup popup'"
                            class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95"
                        >
                            <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                        </button>
                        <div
                            v-if="isTypingFamily && familyPromptStep === 'verify'"
                            class="flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br from-[#FFF3E8] to-[#FFE2C8] text-[#F47B25] shadow-sm ring-2 ring-white lg:hidden"
                            aria-hidden="true"
                        >
                            <GraduationCap class="h-5 w-5" />
                        </div>
                    </div>

                    <div :class="isTypingFamily && familyPromptStep === 'verify' ? 'mt-2.5 lg:mt-5' : 'mt-5'">
                        <div
                            :class="[
                                'h-16 w-16 items-center justify-center rounded-full bg-gradient-to-br from-[#FFF3E8] to-[#FFE2C8] text-[#F47B25] shadow-sm ring-2 ring-white',
                                isTypingFamily && familyPromptStep === 'verify' ? 'hidden lg:flex' : 'flex',
                            ]"
                            aria-hidden="true"
                        >
                            <GraduationCap class="h-7 w-7 stroke-[2.1]" />
                        </div>
                        <h3
                            :class="[
                                'font-bold leading-tight tracking-[-0.02em] text-[#1E242B]',
                                isTypingFamily && familyPromptStep === 'verify' ? 'text-[20px] lg:mt-4 lg:text-[24px]' : 'mt-4 text-[24px]',
                            ]"
                        >
                            {{ familyPromptStep === 'ask' ? 'Apakah Anda Wali Murid SAANS?' : 'Verifikasi Data Siswa SAANS' }}
                        </h3>
                        <p v-if="familyPromptStep === 'ask'" class="mt-1.5 text-[14px] leading-relaxed text-[#6B7280]">
                            Verifikasi data putra/putri Anda untuk <strong>otomatis mengklaim 2 tiket Festival gratis</strong> per keluarga serta
                            membuka akses kursi <strong>VVIP</strong>.
                        </p>
                        <p v-else :class="['text-[14px] leading-relaxed text-[#6B7280]', isTypingFamily ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                            Masukkan <strong>Nomor KK atau NIS anak</strong> beserta <strong>Tanggal Lahir</strong> untuk menautkan akun keluarga.
                        </p>
                    </div>

                    <!-- Step 1: Post-Register Confirmation Question -->
                    <div v-if="familyPromptStep === 'ask'" class="mt-6 flex flex-col gap-3">
                        <button
                            type="button"
                            @click="
                                isTypingFamily = false;
                                familyPromptStep = 'verify';
                            "
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985]"
                        >
                            <Users class="h-4 w-4" />
                            <span>Ya, Saya Wali Murid SAANS</span>
                        </button>
                        <button
                            type="button"
                            @click="dismissFamilyPromptModal('general')"
                            class="flex h-11 w-full cursor-pointer items-center justify-center rounded-full border border-slate-200 bg-white px-5 text-[13px] font-bold text-[#5F6B7A] transition hover:bg-slate-50 active:scale-[0.985]"
                        >
                            Bukan, Saya Pengunjung Umum
                        </button>
                    </div>

                    <!-- Step 2: Verify Auto-Detected Family OR Manual KK / NIS + Child DOB -->
                    <form
                        v-else
                        @submit.prevent="submitLinkFamily"
                        @focusin="isTypingFamily = true"
                        autocomplete="off"
                        :class="['galaksi-auth-orange flex flex-col', isTypingFamily ? 'mt-3.5 gap-3.5 lg:mt-5 lg:gap-4' : 'mt-5 gap-4']"
                    >
                        <!-- Auto-Detected Family Box (Matching Phone/Email) -->
                        <div v-if="selectedMatchingHint" class="rounded-2xl border border-[#F47B25]/25 bg-[#FFF7EF] p-3.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] font-extrabold uppercase tracking-wider text-[#D96B27]"> Keluarga Terdeteksi </span>
                                <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-extrabold text-[#9A4E16] ring-1 ring-[#F47B25]/20">
                                    {{ selectedMatchingHint.units.join(' · ') }}
                                </span>
                            </div>
                            <div class="mt-1 font-extrabold text-[#1E242B]">{{ selectedMatchingHint.parent_name }}</div>
                            <div class="text-[11px] text-[#5F6B7A]">
                                KK <span class="font-mono font-bold">{{ selectedMatchingHint.masked_kk }}</span> ·
                                {{ selectedMatchingHint.children_count }} anak · Sisa kuota
                                <strong>{{ selectedMatchingHint.remaining_quota }} tiket</strong>
                            </div>
                            <button
                                type="button"
                                @click="chooseManualKkEntry"
                                class="mt-1.5 cursor-pointer text-[11px] font-bold text-[#D96B27] underline"
                            >
                                Input No. KK / NIS manual →
                            </button>
                        </div>

                        <div v-else>
                            <FloatingInput
                                id="link-family-identifier"
                                v-model="linkFamilyForm.identifier"
                                label="Nomor KK atau NIS Anak"
                                type="text"
                                required
                                autocomplete="off"
                                prevent-autofill
                                :icon="KeyRound"
                                :has-error="Boolean(linkFamilyForm.errors.identifier)"
                            />
                            <InputError class="mt-1 px-1" :message="linkFamilyForm.errors.identifier" />
                        </div>

                        <div v-if="!selectedMatchingHint || selectedMatchingHint.has_birth_dates">
                            <FloatingInput
                                id="link-family-dob"
                                v-model="linkFamilyForm.birth_date"
                                label="Tanggal Lahir Salah Satu Anak"
                                type="date"
                                required
                                :icon="Calendar"
                                :has-error="Boolean(linkFamilyForm.errors.birth_date)"
                            />
                            <InputError class="mt-1 px-1" :message="linkFamilyForm.errors.birth_date" />
                        </div>

                        <div v-else>
                            <FloatingInput
                                id="link-family-code"
                                v-model="linkFamilyForm.access_code"
                                label="Kode Akses KK (Jika Tgl Lahir Belum Terisi)"
                                type="text"
                                autocomplete="off"
                                prevent-autofill
                                :icon="KeyRound"
                                :has-error="Boolean(linkFamilyForm.errors.access_code)"
                            />
                            <InputError class="mt-1 px-1" :message="linkFamilyForm.errors.access_code" />
                        </div>

                        <FloatingSelect
                            id="link-family-relationship"
                            v-model="linkFamilyForm.relationship_label"
                            label="Status Wali (Opsional)"
                            :icon="Users"
                            :options="[
                                { value: 'Ayah', label: 'Ayah' },
                                { value: 'Ibu', label: 'Ibu' },
                                { value: 'Ayah / Ibu', label: 'Ayah / Ibu' },
                                { value: 'Wali Murid', label: 'Wali Murid' },
                            ]"
                        />

                        <div class="space-y-2.5 pt-1">
                            <button
                                type="submit"
                                :disabled="linkFamilyForm.processing"
                                class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-60"
                            >
                                <LoaderCircle v-if="linkFamilyForm.processing" class="h-4 w-4 animate-spin" />
                                <span>Verifikasi &amp; Klaim 2 Tiket</span>
                            </button>
                            <button
                                type="button"
                                @click="dismissFamilyPromptModal('later')"
                                class="flex h-11 w-full cursor-pointer items-center justify-center rounded-full border border-slate-200 bg-white px-5 text-[13px] font-bold text-[#5F6B7A] transition hover:bg-slate-50 active:scale-[0.985]"
                            >
                                Lewati
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
        <CheckInPassModal
            :open="showCheckinModal"
            :tickets="tickets"
            :initial-ticket-id="checkinInitialTicketId"
            :initial-show-guide="checkinInitialShowGuide"
            :event-name="event?.name || 'GALAKSI 2027'"
            :venue-name="event?.venue_name || 'Graha Cakrawala, Universitas Negeri Malang'"
            :is-parent-family="Boolean(linkedFamily)"
            @close="showCheckinModal = false"
        />
    </main>
</template>
