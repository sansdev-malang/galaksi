<script setup lang="ts">
import type { BazarVoucherOption, HubOption, TenantCatalogItem } from '@/components/BazarCatalogCart.vue';
import CheckInPassModal from '@/components/CheckInPassModal.vue';
import DigitalTicketPass from '@/components/DigitalTicketPass.vue';
import FloatingInput from '@/components/FloatingInput.vue';
import FloatingSelect from '@/components/FloatingSelect.vue';
import InputError from '@/components/InputError.vue';
import PwaInstallCard from '@/components/PwaInstallCard.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { playAlertChime, showBrowserNotification } from '@/lib/galaksiAudio';
import { calculateQrisFee, formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useConnectionStatus, useEchoPublic } from '@laravel/echo-vue';
import {
    ArrowUpCircle,
    Calendar,
    CheckCircle2,
    Clock,
    CreditCard,
    ExternalLink,
    GraduationCap,
    KeyRound,
    LoaderCircle,
    MapPin,
    PackageCheck,
    QrCode,
    ReceiptText,
    ShoppingBag,
    Sparkles,
    Ticket,
    Trash2,
    Truck,
    Users,
    UtensilsCrossed,
    Wallet,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface UpgradeTarget {
    rule_id: number;
    to_tier_id: number;
    to_tier_name: string;
    to_tier_code: string;
    to_tier_level: number;
    wristband_color: string | null;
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
    cartOrders?: CartOrderSummary[];
    pendingPayments?: PaymentSummary[];
    recentPayments?: PaymentSummary[];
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

const activeTab = ref<'tickets' | 'orders' | 'info'>(props.initialTab === 'orders' ? 'orders' : 'tickets');
const wsStatus = useConnectionStatus();

useEchoPublic(`buyer.${props.buyer.portal_token}`, '.ticket.upgraded', () => {
    router.reload({ only: ['tickets'] });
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
    },
);

let pollTimer: number | null = null;
let countdownTimer: number | null = null;
let expiredReloadSent = false;
const nowTick = ref(Date.now());
const cartBusyId = ref<number | null>(null);
const selectedTicketId = ref<number | null>(null);
const showAllTickets = ref(false);

onMounted(() => {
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
        {},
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

const visibleTickets = computed(() => {
    if (props.tickets.length <= 1 || showAllTickets.value) {
        return props.tickets;
    }
    const picked = props.tickets.find((t) => t.id === selectedTicketId.value) ?? props.tickets[0];
    return picked ? [picked] : [];
});

function gateLabelForTier(code: string): string {
    if (code === 'VVIP') return 'Lounge VVIP Selatan · 07.30 WIB';
    if (code === 'VIP1' || code === 'VIP2') return 'Gate VIP Selatan · 07.30 WIB';
    return 'Gate Utama Timur · 07.30 WIB';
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

const highestTicketLabel = computed(() => {
    if (props.tickets.length === 0) return 'Belum memiliki e-Ticket';
    const sorted = [...props.tickets].sort((a, b) => (b.current_tier?.level ?? 0) - (a.current_tier?.level ?? 0));
    return sorted[0]?.current_tier?.name || 'Tiket Aktif';
});

const availableVouchers = computed(() => (props.vouchers || []).filter((v) => v.status === 'available'));
const availableVoucherTotal = computed(() => availableVouchers.value.reduce((acc, v) => acc + v.amount, 0));
const arrivedHubOrder = computed(() => props.foodOrders.find((o) => o.status === 'arrived_at_hub') ?? null);

function paymentStatusBadge(status: string): { label: string; classes: string } {
    if (status === 'paid') return { label: 'Lunas', classes: 'bg-[#E6F4F1] text-[#006858]' };
    if (status === 'pending') return { label: 'Menunggu QRIS', classes: 'bg-[#FEF3C7] text-[#92400E]' };
    if (status === 'expired') return { label: 'Kedaluwarsa', classes: 'bg-[#F3F5F4] text-[#60706D]' };
    return { label: status, classes: 'bg-rose-50 text-rose-700' };
}

const claimPortalHref = computed(() => '/parent/dashboard');

// Wali Murid SAANS linking & post-registration confirmation prompt
const isFamilyPromptOpen = ref(Boolean(props.showParentPrompt || props.autoOpenFamilyModal));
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
    selectedHintFamilyId.value = null;
    linkFamilyForm.family_id = null;
    linkFamilyForm.clearErrors();
    familyPromptStep.value = 'verify';
}

function dismissFamilyPromptModal(choice: 'later' | 'general' = 'later') {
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

function unlinkFamilyAccount() {
    if (!window.confirm('Lepas tautan akun Wali Murid SAANS dari akun login Anda?')) return;
    router.post('/portal/unlink-family', {}, { preserveScroll: true });
}

// Upgrade modal
const upgradingTicket = ref<TicketItem | null>(null);
const selectedTarget = ref<UpgradeTarget | null>(null);
const upgradeForm = useForm({
    to_tier_id: 0,
    custom_amount: 0,
});

function openUpgradeModal(ticket: TicketItem) {
    upgradingTicket.value = ticket;
    selectTarget(ticket.upgrade_targets[0] ?? null);
}

function selectTarget(target: UpgradeTarget | null) {
    selectedTarget.value = target;
    upgradeForm.clearErrors();
    if (target) {
        upgradeForm.to_tier_id = target.to_tier_id;
        upgradeForm.custom_amount = target.min_total;
    }
}

const finalUpgradePay = computed(() => {
    if (!selectedTarget.value) return 0;
    return selectedTarget.value.is_donation ? Number(upgradeForm.custom_amount || 0) : selectedTarget.value.min_total;
});
const upgradeQrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const upgradeQrisFee = computed(() => calculateQrisFee(finalUpgradePay.value, upgradeQrisFeePercent.value));
const upgradeGrandTotal = computed(() => finalUpgradePay.value + upgradeQrisFee.value);

function submitUpgrade() {
    if (!upgradingTicket.value || !selectedTarget.value) return;
    upgradeForm.post(`/my/${props.buyer.portal_token}/tickets/${upgradingTicket.value.id}/upgrade`);
}

function confirmFoodReceived(orderId: number) {
    router.post(`/my/${props.buyer.portal_token}/orders/${orderId}/complete`, {}, { preserveScroll: true });
}

const activeOrderCount = computed(() => props.foodOrders.filter((o) => !['completed', 'rejected_by_tenant', 'cancelled'].includes(o.status)).length);

const showCheckinModal = ref(false);
const checkinInitialTicketId = ref<number | null>(null);
const checkinInitialShowGuide = ref(false);
const pendingCheckinCount = computed(
    () => props.tickets.filter((t) => t.status !== 'checked_in' || t.paid_upgrades.some((u) => !u.fulfilled_at)).length,
);

function openCheckinModal(ticketId: number | null = null, withGuide = false) {
    checkinInitialTicketId.value = ticketId;
    checkinInitialShowGuide.value = withGuide;
    showCheckinModal.value = true;
}

function stepReached(status: string, stepIndex: number): boolean {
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
    return (rank[status] ?? 0) >= stepIndex;
}
</script>

<template>
    <Head :title="linkedFamily ? `Portal Wali Murid — ${buyer.name}` : `Portal Pengunjung — ${buyer.name}`" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-24 pt-4 lg:max-w-[1520px] lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Mobile Compact Portal Hero Card & Segmented Tabs (< 1024px) -->
        <div class="space-y-3.5 lg:hidden">
            <section
                class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#064E3B] via-[#006858] to-teal-700 p-5 text-white shadow-lg shadow-[#007B69]/20"
            >
                <div class="pointer-events-none absolute -right-8 -top-8 h-32 w-32 rounded-full bg-white/10" />
                <div class="relative flex items-center justify-between gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#F2C24E]"
                    >
                        {{ linkedFamily ? 'Wali Murid SAANS' : 'Akun Pengunjung GALAKSI' }}
                    </span>
                    <span
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-[10px] font-extrabold text-white ring-1 ring-white/15"
                    >
                        <span :class="['h-1.5 w-1.5 rounded-full', wsStatus === 'connected' ? 'bg-[#9FE870]' : 'bg-[#F2C24E]']" />
                        <span>{{ wsStatus === 'connected' ? 'Live' : 'Sync' }}</span>
                    </span>
                </div>
                <div class="relative mt-2.5 min-w-0">
                    <h1 class="truncate text-[15.5px] font-extrabold leading-tight tracking-tight text-white">{{ buyer.name }}</h1>
                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] font-medium text-emerald-100/90">
                        <span>{{ buyer.phone }}</span>
                        <template v-if="linkedFamily">
                            <span class="text-white/40">•</span>
                            <span class="font-bold text-[#F2C24E]">
                                Kuota Gratis {{ linkedFamily.remaining_quota }}/{{ linkedFamily.max_free_tickets }} Tiket
                            </span>
                        </template>
                    </div>
                </div>

                <div class="relative mt-4 grid grid-cols-3 gap-2 border-t border-white/15 pt-3 text-center">
                    <div>
                        <span class="block text-[10px] text-emerald-100/85">e-Ticket</span>
                        <span class="font-mono text-sm font-extrabold">{{ tickets.length }}</span>
                    </div>
                    <div>
                        <span class="block text-[10px] text-emerald-100/85">Pesanan</span>
                        <span class="font-mono text-sm font-extrabold">{{ activeOrderCount }}</span>
                    </div>
                    <div>
                        <span class="block text-[10px] text-emerald-100/85">Voucher</span>
                        <span class="font-mono text-sm font-extrabold">{{ formatRupiah(availableVoucherTotal) }}</span>
                    </div>
                </div>

                <div v-if="linkedFamily" class="relative mt-3.5 grid grid-cols-2 gap-2">
                    <button
                        v-if="tickets.length > 0 && linkedFamily.remaining_quota === 0"
                        type="button"
                        @click="openCheckinModal()"
                        class="flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-2xl bg-[#F2C24E] text-xs font-extrabold text-[#052920] active:scale-[0.98]"
                    >
                        <QrCode class="h-3.5 w-3.5" />
                        <span>QR Check-in ({{ tickets.length }})</span>
                    </button>
                    <Link
                        v-else
                        :href="claimPortalHref"
                        class="flex h-9 items-center justify-center gap-1.5 rounded-2xl bg-[#F2C24E] text-xs font-extrabold text-[#052920] active:scale-[0.98]"
                    >
                        <KeyRound class="h-3.5 w-3.5" />
                        <span>Klaim Tiket</span>
                    </Link>
                    <Link
                        href="/bazar"
                        class="flex h-9 items-center justify-center gap-1.5 rounded-2xl bg-white/15 text-xs font-extrabold text-white ring-1 ring-white/20 active:scale-[0.98]"
                    >
                        <UtensilsCrossed class="h-3.5 w-3.5 text-[#F2C24E]" />
                        <span>Pesan Bazar</span>
                    </Link>
                </div>
                <div v-else class="relative mt-3.5 grid grid-cols-2 gap-2">
                    <button
                        v-if="tickets.length > 0"
                        type="button"
                        @click="openCheckinModal()"
                        class="flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-2xl bg-[#F2C24E] text-xs font-extrabold text-[#052920] active:scale-[0.98]"
                    >
                        <QrCode class="h-3.5 w-3.5" />
                        <span>QR Check-in ({{ tickets.length }})</span>
                    </button>
                    <Link
                        v-else
                        href="/e-ticket"
                        class="flex h-9 items-center justify-center gap-1.5 rounded-2xl bg-[#F2C24E] text-xs font-extrabold text-[#052920] active:scale-[0.98]"
                    >
                        <Ticket class="h-3.5 w-3.5" />
                        <span>Beli e-Ticket</span>
                    </Link>
                    <Link
                        href="/bazar"
                        class="flex h-9 items-center justify-center gap-1.5 rounded-2xl bg-white/15 text-xs font-extrabold text-white ring-1 ring-white/20 active:scale-[0.98]"
                    >
                        <UtensilsCrossed class="h-3.5 w-3.5 text-[#F2C24E]" />
                        <span>Pesan Bazar</span>
                    </Link>
                </div>
            </section>

            <!-- Compact PWA Install Prompt (Auto-hides if already installed) -->
            <PwaInstallCard :app-name="event?.name || 'GALAKSI 2027'" compact />

            <!-- Mobile Linked Family Children Card -->
            <div v-if="linkedFamily" class="shadow-2xs rounded-3xl border border-[#007B69]/20 bg-white p-4">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                            <GraduationCap class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 text-xs font-extrabold text-[#14201E]">
                                <span class="truncate">Data Siswa Terhubung</span>
                                <span
                                    v-if="linkedFamily.children && linkedFamily.children.length > 0"
                                    class="shrink-0 rounded-full bg-[#EBF6F3] px-1.5 py-0.5 text-[10px] font-extrabold text-[#007B69]"
                                >
                                    {{ linkedFamily.children.length }} Anak
                                </span>
                            </div>
                            <div class="truncate text-[11px] font-medium text-[#546460]">
                                KK <span class="font-mono font-semibold">{{ linkedFamily.kk_number }}</span>
                            </div>
                        </div>
                    </div>
                    <button
                        v-if="!linkedFamily.is_parent_session || (linkedFamily.children && linkedFamily.children.length > 0)"
                        type="button"
                        @click="unlinkFamilyAccount"
                        class="shrink-0 cursor-pointer rounded-full border border-rose-200 bg-rose-50/70 px-2.5 py-1 text-[11px] font-bold text-rose-700 transition hover:bg-rose-100 active:scale-95"
                    >
                        Lepas
                    </button>
                </div>

                <div
                    v-if="linkedFamily.children && linkedFamily.children.length > 0"
                    class="mt-3 divide-y divide-[#E4EFEA] overflow-hidden rounded-2xl bg-[#F5F9F7] ring-1 ring-[#007B69]/10"
                >
                    <div
                        v-for="(c, idx) in linkedFamily.children"
                        :key="`mob-child-${idx}`"
                        class="flex items-center gap-2.5 px-3 py-2.5"
                    >
                        <span
                            class="inline-flex w-11 shrink-0 items-center justify-center rounded-lg bg-white py-0.5 text-[10px] font-extrabold tracking-wide text-[#007B69] ring-1 ring-[#007B69]/20"
                        >
                            {{ c.unit }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-xs font-extrabold leading-snug text-[#14201E]">
                                {{ formatChildDisplayName(c.name) }}
                            </div>
                            <div v-if="c.class_name && c.class_name !== '-'" class="truncate text-[10.5px] font-medium text-[#546460]">
                                Kelas {{ c.class_name }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div
                v-else-if="canLinkFamily"
                class="shadow-2xs flex items-center justify-between gap-3 rounded-3xl border border-[#EAD8A6] bg-[#FFFBF0] p-3.5"
            >
                <div class="min-w-0">
                    <div class="text-[11px] font-extrabold text-[#9A6E14]">Wali Murid SAANS?</div>
                    <p class="mt-0.5 text-[11px] leading-snug text-[#546460]">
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
                    class="shrink-0 cursor-pointer rounded-2xl bg-[#064E3B] px-3.5 py-2 text-[11px] font-extrabold text-[#F2C24E] active:scale-95"
                >
                    Hubungkan
                </button>
            </div>

            <!-- Ready at Hub Quick Notification Banner (Mobile) -->
            <div
                v-if="arrivedHubOrder"
                class="shadow-2xs flex items-center justify-between gap-3 rounded-3xl border border-[#007B69]/30 bg-[#EBF6F3] p-4"
            >
                <div class="min-w-0">
                    <div class="text-[10px] font-extrabold uppercase tracking-wider text-[#007B69]">Pesanan Siap Diambil di Hub</div>
                    <div class="mt-0.5 truncate text-xs font-extrabold text-[#14201E]">
                        {{ arrivedHubOrder.tenant_name }} · {{ arrivedHubOrder.hub_name }}
                    </div>
                </div>
                <button
                    type="button"
                    @click="activeTab = 'orders'"
                    class="shrink-0 cursor-pointer rounded-2xl bg-[#064E3B] px-3 py-2 text-center active:scale-95"
                >
                    <span class="block text-[9px] font-bold uppercase text-emerald-100/80">PIN Ambil</span>
                    <span class="font-mono text-sm font-extrabold text-[#F2C24E]">{{ arrivedHubOrder.pickup_pin }}</span>
                </button>
            </div>

            <!-- Mobile Segmented Switcher (3 Clean App Tabs) -->
            <div class="grid grid-cols-3 rounded-2xl bg-slate-200/70 p-1 text-xs font-extrabold">
                <button
                    type="button"
                    @click="activeTab = 'tickets'"
                    :class="[
                        'h-9 cursor-pointer rounded-xl transition',
                        activeTab === 'tickets' ? 'shadow-2xs bg-white text-[#007B69]' : 'text-slate-600',
                    ]"
                >
                    Tiket ({{ tickets.length }})
                </button>
                <button
                    type="button"
                    @click="activeTab = 'orders'"
                    :class="[
                        'flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-xl transition',
                        activeTab === 'orders' ? 'shadow-2xs bg-white text-[#007B69]' : 'text-slate-600',
                    ]"
                >
                    <span>Pesanan</span>
                    <span
                        v-if="activeOrderCount > 0"
                        class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#007B69] px-1 text-[10px] font-extrabold text-white"
                    >
                        {{ activeOrderCount }}
                    </span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'info'"
                    :class="[
                        'flex h-9 cursor-pointer items-center justify-center gap-1 rounded-xl transition',
                        activeTab === 'info' ? 'shadow-2xs bg-white text-[#9A6E14]' : 'text-slate-600',
                    ]"
                >
                    <span>Info &amp; QRIS</span>
                    <span
                        v-if="availableVouchers.length > 0"
                        class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#D4A024] px-1 text-[10px] font-extrabold text-[#14201E]"
                    >
                        {{ availableVouchers.length }}
                    </span>
                </button>
            </div>
        </div>

        <!-- Desktop Editorial Hero Intro (>= 1024px) -->
        <div class="hidden flex-row items-end justify-between gap-6 border-b border-[#EFECE4] pb-6 lg:flex">
            <div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                    {{ linkedFamily ? `Portal Wali Murid SAANS · KK ${linkedFamily.kk_number}` : 'Portal Pembeli & Pengunjung GALAKSI' }}
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">
                    {{ buyer.name }}
                </h1>
                <p class="mt-1.5 text-xs leading-relaxed text-[#546460] sm:text-sm">
                    <template v-if="linkedFamily">
                        Terhubung dengan akun keluarga SAANS · Sisa kuota gratis:
                        <strong class="text-[#005E50]">{{ linkedFamily.remaining_quota }}/{{ linkedFamily.max_free_tickets }} tiket</strong> · No. HP:
                        {{ buyer.phone }}
                    </template>
                    <template v-else>
                        Kelola e-Ticket QR aktif, voucher bazar, pemesanan kuliner ke Hub, dan lacak pesanan real-time · {{ buyer.phone }}
                    </template>
                </p>

                <!-- Portal Section Switcher -->
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-full bg-[#F2F5F4] p-1 ring-1 ring-black/[0.04]">
                        <button
                            type="button"
                            @click="activeTab = 'tickets'"
                            :class="[
                                'cursor-pointer rounded-full px-4 py-1.5 text-xs font-bold transition',
                                activeTab === 'tickets' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68] hover:text-[#14201E]',
                            ]"
                        >
                            e-Ticket ({{ tickets.length }})
                        </button>
                        <button
                            type="button"
                            @click="activeTab = 'orders'"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-full px-4 py-1.5 text-xs font-bold transition',
                                activeTab === 'orders' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68] hover:text-[#14201E]',
                            ]"
                        >
                            <span>Pesanan</span>
                            <span
                                v-if="activeOrderCount > 0"
                                class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#007B69] px-1 text-[10px] font-extrabold text-white"
                            >
                                {{ activeOrderCount }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Action Controls & Event Countdown -->
            <div class="flex flex-wrap items-center gap-2">
                <span
                    v-if="countdownSummary"
                    :class="[
                        'inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-[11px] font-extrabold ring-1',
                        countdownSummary.isToday ? 'bg-[#E6F4F1] text-[#005E50] ring-[#007B69]/20' : 'bg-[#FAF6EC] text-[#9A6E14] ring-[#EAE0C8]',
                    ]"
                >
                    <Calendar class="h-3.5 w-3.5" />
                    <span>{{ countdownSummary.label }}</span>
                </span>
                <span
                    :class="[
                        'inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-bold',
                        wsStatus === 'connected' ? 'bg-[#E6F4F1] text-[#006858]' : 'bg-[#F3F5F4] text-[#60706D]',
                    ]"
                >
                    <span :class="['h-1.5 w-1.5 rounded-full', wsStatus === 'connected' ? 'bg-[#007B69]' : 'bg-[#D4A024]']" />
                    <span>{{ wsStatus === 'connected' ? 'Live' : 'Auto Sync' }}</span>
                </span>
                <Link
                    v-if="linkedFamily"
                    :href="claimPortalHref"
                    class="shadow-xs inline-flex items-center gap-1.5 rounded-full bg-[#064E3B] px-4 py-1.5 text-xs font-extrabold text-[#F2C24E] transition hover:brightness-110"
                >
                    <KeyRound class="h-3.5 w-3.5" />
                    <span>Klaim Tiket Wali Murid</span>
                </Link>
                <button
                    v-else-if="canLinkFamily"
                    type="button"
                    @click="openFamilyLinkModal(true)"
                    class="shadow-xs inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#FAF6EC] px-4 py-1.5 text-xs font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] transition hover:bg-[#F5EBD2]"
                >
                    <GraduationCap class="h-3.5 w-3.5" />
                    <span>Hubungkan Wali Murid SAANS</span>
                </button>
            </div>
        </div>

        <!-- Desktop Linked Family Card / Prompt Banner (>= 1024px) -->
        <div
            v-if="linkedFamily"
            class="mt-5 hidden items-center justify-between gap-4 rounded-3xl border border-[#007B69]/20 bg-[#F4FAF8] px-5 py-4 lg:flex"
        >
            <div class="flex min-w-0 items-center gap-3.5">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-[#007B69] text-white">
                    <GraduationCap class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-extrabold text-[#005E50]">
                            Terhubung dengan Keluarga {{ linkedFamily.parent_name }} (KK {{ linkedFamily.kk_number }})
                        </span>
                        <span class="rounded-full bg-white px-2.5 py-0.5 text-[10px] font-extrabold text-[#007B69] ring-1 ring-[#007B69]/20">
                            Kuota Gratis Bersama: {{ linkedFamily.remaining_quota }}/{{ linkedFamily.max_free_tickets }} tiket
                        </span>
                    </div>
                    <div v-if="linkedFamily.children && linkedFamily.children.length > 0" class="mt-2 flex flex-wrap gap-1.5">
                        <span
                            v-for="(c, idx) in linkedFamily.children"
                            :key="`desk-child-${idx}`"
                            class="inline-flex items-center gap-1.5 rounded-full bg-white py-0.5 pl-1.5 pr-2.5 text-[11px] font-bold text-[#14201E] ring-1 ring-black/[0.06]"
                        >
                            <strong class="rounded-full bg-[#EBF6F3] px-1.5 py-0.5 text-[10px] text-[#007B69]">{{ c.unit }}</strong>
                            <span>{{ formatChildDisplayName(c.name) }}</span>
                            <span v-if="c.class_name && c.class_name !== '-'" class="font-medium text-[#60706D]">({{ c.class_name }})</span>
                        </span>
                    </div>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <Link
                    :href="claimPortalHref"
                    class="rounded-full bg-[#064E3B] px-4 py-2 text-xs font-extrabold text-[#F2C24E] transition hover:brightness-110"
                >
                    Klaim Tiket &amp; Kursi VVIP →
                </Link>
                <button
                    type="button"
                    @click="unlinkFamilyAccount"
                    class="cursor-pointer rounded-full px-3 py-2 text-[11px] font-bold text-[#60706D] transition hover:bg-white hover:text-rose-600"
                >
                    Lepas Tautan
                </button>
            </div>
        </div>

        <div
            v-else-if="canLinkFamily"
            class="mt-5 hidden items-center justify-between gap-4 rounded-3xl border border-[#EAD8A6] bg-[#FFFBF0] px-5 py-3.5 lg:flex"
        >
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#FBF0D1] text-[#9A6E14]">
                    <GraduationCap class="h-5 w-5" />
                </div>
                <div>
                    <div class="text-xs font-extrabold text-[#14201E]">Apakah Anda Wali Murid Sekolah Alam Anak Saleh (SAANS)?</div>
                    <p class="mt-0.5 text-[11px] text-[#546460]">
                        <template v-if="matchingFamilies.length > 0">
                            Terdeteksi data siswa atas nama <strong>{{ matchingFamilies[0].parent_name }}</strong> ({{
                                matchingFamilies[0].units.join(' · ')
                            }}) sesuai nomor WA Anda. Verifikasi tanggal lahir anak untuk klaim 2 tiket Festival gratis &amp; kursi VVIP.
                        </template>
                        <template v-else>
                            Hubungkan akun ini dengan Nomor KK atau NIS Anak &amp; Tanggal Lahir Anak (Ayah &amp; Ibu dapat menghubungkan akun
                            masing-masing ke kuota KK yang sama).
                        </template>
                    </p>
                </div>
            </div>
            <button
                type="button"
                @click="openFamilyLinkModal(true)"
                class="shadow-xs shrink-0 cursor-pointer rounded-full bg-[#064E3B] px-4 py-2 text-xs font-extrabold text-[#F2C24E] transition hover:brightness-110"
            >
                Hubungkan Data Siswa →
            </button>
        </div>

        <!-- Pending Payment Alert Banner -->
        <div
            v-if="pendingPayments.length > 0"
            class="shadow-2xs lg:shadow-xs mt-3.5 flex flex-col justify-between gap-3.5 rounded-3xl border border-[#EAD8A6] bg-[#FFFBF0] p-4 sm:flex-row sm:items-center sm:p-5 lg:mt-6 lg:border-0 lg:ring-1 lg:ring-[#EAD8A6]"
        >
            <div class="flex items-start gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#FBF0D1] text-[#9A6E14]">
                    <CreditCard class="h-5 w-5" />
                </div>
                <div>
                    <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14] lg:text-xs">
                        {{ pendingPayments.length }} Pembayaran QRIS Menunggu Penyelesaian
                    </div>
                    <div class="mt-0.5 text-sm font-extrabold text-[#14201E]">
                        {{ pendingPayments[0].type_label }} · {{ formatRupiah(pendingPayments[0].amount) }}
                    </div>
                    <div class="mt-0.5 text-[11px] text-[#546460]">
                        Kode: <span class="font-mono font-bold">{{ pendingPayments[0].payment_code }}</span>
                        <span v-if="pendingPayments[0].expires_at"> · Batas bayar {{ pendingPayments[0].expires_at }}</span>
                    </div>
                </div>
            </div>
            <Link
                :href="`/payments/${pendingPayments[0].payment_code}`"
                class="shadow-xs inline-flex h-10 w-full shrink-0 items-center justify-center rounded-2xl bg-[#064E3B] px-5 text-xs font-extrabold text-[#F2C24E] transition hover:brightness-110 active:scale-[0.98] sm:h-auto sm:w-auto sm:rounded-full sm:py-2.5"
            >
                Lanjut Bayar QRIS →
            </Link>
        </div>

        <!-- Active Cart Hold (5-Minute Reservation Ready for QRIS Checkout or Cancel) -->
        <section v-if="cartOrders.length > 0" class="mt-3.5 space-y-3.5 lg:mt-6 lg:space-y-4">
            <div
                v-for="cart in cartOrders"
                :key="cart.id"
                class="shadow-2xs rounded-3xl border border-[#007B69]/30 bg-white p-4 sm:p-6 lg:border-0 lg:shadow-[0_16px_44px_rgba(6,78,59,0.08)] lg:ring-2 lg:ring-[#007B69]/25"
            >
                <div class="flex flex-col justify-between gap-4 border-b border-[#F0EFEA] pb-4 sm:flex-row sm:items-center">
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#EBF6F3] text-[#007B69]">
                            <ShoppingBag class="h-5 w-5" />
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#007B69]">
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
                                <span class="font-normal text-[#60706D]">({{ formatRupiah(item.unit_price) }}/tiket)</span>
                            </span>
                            <span class="font-extrabold tabular-nums text-[#14201E]">{{ formatRupiah(item.subtotal) }}</span>
                        </div>
                        <div v-if="cart.qris_fee_amount > 0" class="flex items-center justify-between px-1 text-[11px] text-[#60706D]">
                            <span>Biaya Layanan</span>
                            <span class="font-bold tabular-nums text-[#14201E]">{{ formatRupiah(cart.qris_fee_amount) }}</span>
                        </div>
                    </div>

                    <div
                        class="flex w-full flex-wrap items-center justify-between gap-3 rounded-2xl bg-[#F4F8F6] px-4 py-3 lg:w-auto lg:min-w-[330px]"
                    >
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-[#60706D]">Total Bayar</div>
                            <div class="text-lg font-extrabold tabular-nums text-[#005E50]">{{ formatRupiah(cart.payable_amount) }}</div>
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
                                class="shadow-xs inline-flex h-10 cursor-pointer items-center justify-center gap-1.5 rounded-2xl bg-[#007B69] px-5 text-xs font-extrabold text-white transition hover:bg-[#006153] active:scale-95 disabled:opacity-50 lg:h-auto lg:rounded-full lg:py-2"
                            >
                                <span>{{ cartBusyId === cart.id ? 'Memproses...' : 'Bayar QRIS →' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Summary KPI Strip (Desktop Only — Mobile uses Hero Summary Strip) -->
        <section class="mt-6 hidden gap-4 lg:grid lg:grid-cols-4">
            <button
                type="button"
                @click="activeTab = 'tickets'"
                class="group flex cursor-pointer flex-col justify-between rounded-3xl bg-white p-5 text-left shadow-[0_12px_32px_rgba(16,42,35,0.04)] ring-1 ring-black/[0.06] transition hover:-translate-y-0.5 hover:ring-[#007B69]/30"
            >
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#60706D]">e-Ticket Aktif</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                        <Ticket class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span class="text-2xl font-extrabold tabular-nums text-[#14201E]">{{ tickets.length }}</span>
                    <span class="text-xs font-semibold text-[#546460]">tiket</span>
                </div>
                <div class="mt-1.5 flex items-center justify-between text-[11px] font-bold text-[#007B69]">
                    <span class="truncate">{{ highestTicketLabel }}</span>
                    <span class="transition group-hover:translate-x-0.5">Lihat →</span>
                </div>
            </button>

            <div class="flex flex-col justify-between rounded-3xl bg-white p-5 shadow-[0_12px_32px_rgba(16,42,35,0.04)] ring-1 ring-black/[0.06]">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#60706D]">Voucher Bazar</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#FAF3DF] text-[#9A6E14]">
                        <Wallet class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span class="text-2xl font-extrabold tabular-nums text-[#9A6E14]">{{ formatRupiah(availableVoucherTotal) }}</span>
                </div>
                <div class="mt-1.5 flex items-center justify-between text-[11px]">
                    <span class="font-semibold text-[#546460]">
                        {{ availableVouchers.length > 0 ? `${availableVouchers.length} voucher siap dipakai` : 'Bonus kursi VVIP Rp25rb/tiket' }}
                    </span>
                    <button
                        v-if="availableVouchers.length > 0"
                        type="button"
                        @click="useVoucherInBazar(availableVouchers[0].code)"
                        class="cursor-pointer font-extrabold text-[#007B69] hover:underline"
                    >
                        Pakai →
                    </button>
                </div>
            </div>

            <button
                type="button"
                @click="activeTab = 'orders'"
                class="group flex cursor-pointer flex-col justify-between rounded-3xl bg-white p-5 text-left shadow-[0_12px_32px_rgba(16,42,35,0.04)] ring-1 ring-black/[0.06] transition hover:-translate-y-0.5 hover:ring-[#007B69]/30"
            >
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#60706D]">Pesanan F&amp;B</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                        <UtensilsCrossed class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span class="text-2xl font-extrabold tabular-nums text-[#14201E]">{{ activeOrderCount }}</span>
                    <span class="text-xs font-semibold text-[#546460]">berjalan · {{ foodOrders.length }} total</span>
                </div>
                <div class="mt-1.5 flex items-center justify-between text-[11px]">
                    <span v-if="arrivedHubOrder" class="font-extrabold text-[#007B69]"> Siap di Hub · PIN {{ arrivedHubOrder.pickup_pin }} </span>
                    <span v-else class="font-semibold text-[#546460]">Pesan tanpa antre ke Hub</span>
                    <span class="font-bold text-[#007B69] transition group-hover:translate-x-0.5">Lacak →</span>
                </div>
            </button>

            <a
                :href="event?.venue_maps_url || '#'"
                target="_blank"
                rel="noopener noreferrer"
                class="group flex flex-col justify-between rounded-3xl bg-white p-5 shadow-[0_12px_32px_rgba(16,42,35,0.04)] ring-1 ring-black/[0.06] transition hover:-translate-y-0.5 hover:ring-[#007B69]/30"
            >
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#60706D]">Lokasi &amp; Open Gate</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#E8F3FC] text-[#155E95]">
                        <MapPin class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-3 text-sm font-extrabold leading-snug text-[#14201E]">
                    {{ event?.event_date_label || 'Sabtu, 16 Januari 2027' }}
                </div>
                <div class="mt-1.5 flex items-center justify-between gap-2 text-[11px]">
                    <span class="truncate font-semibold text-[#546460]">{{ event?.open_gate_label || 'Open Gate 07.30 WIB' }}</span>
                    <span class="inline-flex shrink-0 items-center gap-0.5 font-extrabold text-[#007B69]">
                        Maps <ExternalLink class="h-3 w-3" />
                    </span>
                </div>
            </a>
        </section>

        <!-- Main 2-Column Content Area -->
        <div class="mt-3.5 grid min-w-0 items-start gap-5 lg:mt-8 lg:grid-cols-12 lg:gap-7">
            <!-- Left Main Column: Tickets & Orders -->
            <div :class="['min-w-0 w-full space-y-4 lg:col-span-7 lg:space-y-5 xl:col-span-8', activeTab === 'info' ? 'hidden lg:block' : 'block']">
                <!-- TAB 1: TIKET SAYA -->
                <template v-if="activeTab !== 'orders'">
                    <div
                        v-if="tickets.length === 0"
                        class="rounded-3xl bg-white p-6 shadow-[0_14px_40px_rgba(16,42,35,0.06)] ring-1 ring-black/[0.05] sm:p-8"
                    >
                        <template v-if="linkedFamily">
                            <div class="text-center">
                                <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-[#EBF6F3] text-[#007B69]">
                                    <KeyRound class="h-5 w-5" />
                                </div>
                                <div class="mt-2.5 text-base font-extrabold text-[#14201E]">
                                    {{ linkedFamily.remaining_quota > 0 ? 'Tiket Gratis Belum Diklaim' : 'Belum Ada e-Ticket di Akun Ini' }}
                                </div>
                                <p class="mx-auto mt-1 max-w-md text-xs leading-relaxed text-[#546460]">
                                    <template v-if="linkedFamily.remaining_quota > 0">
                                        Anda memiliki kuota bersama
                                        <strong>{{ linkedFamily.remaining_quota }}/{{ linkedFamily.max_free_tickets }} tiket Festival gratis</strong>
                                        serta akses pemesanan Kursi VVIP.
                                    </template>
                                    <template v-else>
                                        Kuota tiket Festival gratis keluarga Anda sudah terpakai
                                        ({{ linkedFamily.claimed_count }}/{{ linkedFamily.max_free_tickets }}). Anda tetap dapat memesan
                                        tiket tambahan atau Kursi VVIP.
                                    </template>
                                </p>
                                <Link
                                    :href="claimPortalHref"
                                    class="mt-4 inline-flex h-10 items-center justify-center gap-2 rounded-full bg-[#064E3B] px-5 text-xs font-extrabold text-[#F2C24E] shadow-sm transition hover:brightness-110 active:scale-[0.98]"
                                >
                                    <KeyRound class="h-4 w-4" />
                                    <span>{{
                                        linkedFamily.is_parent_session
                                            ? 'Klaim Tiket & Kursi VVIP →'
                                            : 'Masuk Dashboard Wali Murid untuk Klaim →'
                                    }}</span>
                                </Link>
                            </div>
                        </template>
                        <template v-else>
                            <div class="flex flex-col justify-between gap-4 border-b border-[#F0EFEA] pb-5 sm:flex-row sm:items-center">
                                <div>
                                    <span class="text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#007B69]">Panduan Pengunjung</span>
                                    <h2 class="mt-1 text-lg font-extrabold text-[#14201E]">Belum Ada e-Ticket Aktif</h2>
                                    <p class="mt-1 text-xs leading-relaxed text-[#546460]">
                                        Ikuti 3 langkah praktis berikut untuk menikmati seluruh rangkaian GALAKSI 2027 di Graha Cakrawala UM.
                                    </p>
                                </div>
                                <Link
                                    href="/e-ticket"
                                    class="shadow-xs inline-flex shrink-0 items-center justify-center gap-1.5 rounded-full bg-[#007B69] px-5 py-2.5 text-xs font-extrabold text-white transition hover:bg-[#006153]"
                                >
                                    <Ticket class="h-3.5 w-3.5 text-[#F2C24E]" />
                                    <span>Beli e-Ticket GALAKSI</span>
                                </Link>
                            </div>

                            <div class="mt-5 grid gap-3.5 sm:grid-cols-3">
                                <div class="rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.04]">
                                    <div
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#EBF6F3] text-xs font-extrabold text-[#007B69]"
                                    >
                                        1
                                    </div>
                                    <div class="mt-2.5 text-xs font-extrabold text-[#14201E]">Pilih Kelas Tiket</div>
                                    <p class="mt-1 text-[11px] leading-relaxed text-[#546460]">
                                        Tersedia kelas Festival, VIP 2, dan VIP 1. Bayar praktis lewat QRIS instan.
                                    </p>
                                </div>
                                <div class="rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.04]">
                                    <div
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#FAF3DF] text-xs font-extrabold text-[#9A6E14]"
                                    >
                                        2
                                    </div>
                                    <div class="mt-2.5 text-xs font-extrabold text-[#14201E]">Scan QR di Gate</div>
                                    <p class="mt-1 text-[11px] leading-relaxed text-[#546460]">
                                        QR e-Ticket muncul otomatis di portal ini & siap dipindai saat Open Gate.
                                    </p>
                                </div>
                                <div class="rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.04]">
                                    <div
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#E8F3FC] text-xs font-extrabold text-[#155E95]"
                                    >
                                        3
                                    </div>
                                    <div class="mt-2.5 text-xs font-extrabold text-[#14201E]">Pesan F&amp;B ke Hub</div>
                                    <p class="mt-1 text-[11px] leading-relaxed text-[#546460]">
                                        Pesan kuliner bazar dari kursi Anda lalu ambil di Hub pakai PIN 4 digit.
                                    </p>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Gate Check-in Quick Launch Bar (Opens Modal) -->
                    <div
                        v-if="tickets.length > 0"
                        class="shadow-2xs w-full min-w-0 overflow-hidden rounded-2xl border border-[#007B69]/20 bg-[#F2FAF7] p-3.5"
                    >
                        <div class="flex min-w-0 items-start gap-2.5">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#064E3B] text-[#F2C24E]">
                                <QrCode class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-extrabold leading-snug text-[#005E50]">
                                    {{
                                        pendingCheckinCount > 0
                                            ? `${pendingCheckinCount} dari ${tickets.length} Tiket Siap Check-in Gate`
                                            : `Semua ${tickets.length} Tiket Sudah Check-in ✓`
                                    }}
                                </div>
                                <p class="mt-0.5 text-[11px] leading-snug text-[#4D5E5A]">
                                    {{
                                        tickets.length > 1
                                            ? 'Tampilkan QR beruntun dalam 1 modal agar petugas mudah scan.'
                                            : 'Buka QR check-in di modal agar cepat discan petugas gate.'
                                    }}
                                </p>
                            </div>
                        </div>
                        <div class="mt-2.5 flex items-center gap-2">
                            <button
                                type="button"
                                @click="openCheckinModal(null, true)"
                                class="cursor-pointer rounded-xl border border-[#007B69]/25 bg-white px-3 py-2 text-[11px] font-bold text-[#006153] transition hover:bg-[#EBF6F3] active:scale-95"
                            >
                                Cara Check-in
                            </button>
                            <button
                                type="button"
                                @click="openCheckinModal(null, false)"
                                class="flex-1 cursor-pointer rounded-xl bg-[#064E3B] px-3.5 py-2 text-center text-[11px] font-extrabold text-[#F2C24E] transition hover:brightness-110 active:scale-95"
                            >
                                Buka QR Gate →
                            </button>
                        </div>
                    </div>

                    <!-- Multi-ticket switcher when buyer owns > 1 ticket (up to 5+) -->
                    <div
                        v-if="tickets.length > 1"
                        class="shadow-2xs flex w-full min-w-0 items-center justify-between gap-2 rounded-2xl bg-white px-3 py-2 ring-1 ring-black/[0.05]"
                    >
                        <div class="no-scrollbar flex min-w-0 flex-1 flex-nowrap items-center gap-1.5 overflow-x-auto">
                            <span class="shrink-0 text-[11px] font-bold text-[#60706D]">Tiket:</span>
                            <button
                                v-for="(t, idx) in tickets"
                                :key="t.id"
                                type="button"
                                @click="
                                    selectedTicketId = t.id;
                                    showAllTickets = false;
                                "
                                :class="[
                                    'shrink-0 cursor-pointer rounded-full px-2.5 py-1 text-[10.5px] font-bold transition active:scale-95',
                                    !showAllTickets && visibleTickets[0]?.id === t.id
                                        ? 'bg-[#064E3B] text-[#F2C24E]'
                                        : 'bg-[#F3F5F4] text-[#3F514E] hover:bg-[#E7ECEA]',
                                ]"
                            >
                                #{{ idx + 1 }} · {{ t.ticket_code }}
                            </button>
                        </div>
                        <button
                            type="button"
                            @click="showAllTickets = !showAllTickets"
                            class="shrink-0 cursor-pointer rounded-full bg-[#EBF6F3] px-2.5 py-1 text-[10.5px] font-extrabold text-[#006153] transition hover:bg-[#D9EFE8]"
                        >
                            {{ showAllTickets ? 'Satu-satu' : `Semua (${tickets.length})` }}
                        </button>
                    </div>

                    <DigitalTicketPass
                        v-for="t in visibleTickets"
                        :key="t.id"
                        :ticket-code="t.ticket_code"
                        :qr-token="t.qr_token"
                        :holder-name="t.holder_name"
                        :tier-code="t.current_tier.code"
                        :tier-name="t.current_tier.name"
                        :wristband-color="t.current_tier.wristband_color"
                        :seat-label="t.seat_code ? `Kursi ${t.seat_code}` : t.current_tier.name"
                        :gate-label="gateLabelForTier(t.current_tier.code)"
                        :status="t.status"
                        :checked-in-at="t.checked_in_at"
                        :paid-amount="t.total_paid_amount"
                        :purchased-at="t.purchased_at"
                        :event-name="event?.name || 'GALAKSI 2027'"
                        :event-date-label="event?.event_date_label || 'Sabtu, 16 Januari 2027'"
                        :open-gate-label="event?.open_gate_label || '07.30 WIB'"
                        :venue-name="event?.venue_name || 'Graha Cakrawala, Universitas Negeri Malang'"
                        show-checkin-button
                        @open-checkin="openCheckinModal(t.id)"
                    >
                        <template #callout>
                            <div
                                v-if="t.bazar_voucher"
                                class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-[#FDF9EE] px-4 py-3 text-xs ring-1 ring-[#EFE2BD]"
                            >
                                <div>
                                    <div class="text-[10px] font-extrabold uppercase tracking-wider text-[#9A6E14]">Bonus Voucher Bazar VVIP</div>
                                    <div class="mt-0.5 flex items-center gap-2 font-extrabold text-[#14201E]">
                                        <span class="font-mono text-[#064E3B]">{{ t.bazar_voucher.code }}</span>
                                        <span>· {{ formatRupiah(t.bazar_voucher.amount) }}</span>
                                    </div>
                                </div>

                                <button
                                    v-if="t.bazar_voucher.status === 'active'"
                                    type="button"
                                    @click="useVoucherInBazar(t.bazar_voucher.code)"
                                    class="cursor-pointer rounded-full bg-[#064E3B] px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] transition hover:brightness-110"
                                >
                                    Pakai di Bazar →
                                </button>
                                <span v-else class="rounded-full bg-[#EFECE4] px-3 py-1 text-[10px] font-bold text-[#60706D]">
                                    {{ t.bazar_voucher.status === 'used' ? 'Sudah Terpakai' : 'Sedang Diproses' }}
                                </span>
                            </div>

                            <div
                                v-for="u in t.paid_upgrades.filter((x) => !x.fulfilled_at)"
                                :key="u.id"
                                class="mt-4 rounded-2xl bg-[#FAF6EC] p-3.5 text-xs text-[#9A6E14] ring-1 ring-[#EAE0C8]"
                            >
                                <div class="font-extrabold">Perpindahan Kelas Berhasil ({{ u.from_tier }} → {{ u.to_tier }})!</div>
                                <div class="mt-0.5 text-[11px] text-[#546460]">
                                    Jika Anda sudah check-in sebelumnya, tunjukkan QR ini di Meja Resepsionis untuk menukar gelang baru.
                                </div>
                            </div>
                        </template>

                        <template #actions>
                            <div v-if="t.pending_upgrade_payment_code || t.upgrade_targets.length > 0" class="mt-5">
                                <Link
                                    v-if="t.pending_upgrade_payment_code"
                                    :href="`/payments/${t.pending_upgrade_payment_code}`"
                                    class="flex w-full items-center justify-center gap-2 rounded-2xl bg-[#064E3B] px-4 py-3 text-xs font-extrabold text-[#F2C24E] lg:rounded-full"
                                >
                                    <span>Lanjutkan Pembayaran</span>
                                </Link>

                                <button
                                    v-else-if="t.upgrade_targets.length > 0"
                                    type="button"
                                    @click="openUpgradeModal(t)"
                                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#FAF6EC] px-4 py-3 text-xs font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] transition hover:bg-[#F5ECD5] lg:rounded-full"
                                >
                                    <ArrowUpCircle class="h-4 w-4" />
                                    <span>Pilih Kelas Lebih Tinggi</span>
                                </button>
                            </div>
                        </template>

                        <template #footer-links>
                            <Link href="/bazar" class="font-extrabold text-[#007B69] transition hover:text-[#005E50] hover:underline">
                                Pesan Bazar Kuliner →
                            </Link>
                        </template>
                    </DigitalTicketPass>
                </template>

                <!-- TAB 2: LACAK PESANAN F&B -->
                <template v-else>
                    <div
                        v-if="foodOrders.length === 0"
                        class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-8 lg:border-0 lg:shadow-[0_14px_40px_rgba(16,42,35,0.06)] lg:ring-1 lg:ring-black/[0.05]"
                    >
                        <div class="flex flex-col justify-between gap-4 border-b border-[#F0EFEA] pb-5 sm:flex-row sm:items-center">
                            <div>
                                <span class="text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#007B69]">Bazar Kuliner Tanpa Antre</span>
                                <h2 class="mt-1 text-lg font-extrabold text-[#14201E]">Belum Ada Pesanan F&amp;B</h2>
                                <p class="mt-1 text-xs leading-relaxed text-[#546460]">
                                    Pesan makanan &amp; minuman dari {{ tenants.length }} tenant resmi langsung lewat HP, lalu pantau status
                                    pengantaran ke Hub di sini.
                                </p>
                            </div>
                            <Link
                                href="/bazar"
                                class="shadow-xs inline-flex w-full shrink-0 items-center justify-center gap-1.5 rounded-2xl bg-[#007B69] px-5 py-3 text-xs font-extrabold text-white transition hover:bg-[#006153] sm:w-auto sm:py-2.5 lg:rounded-full"
                            >
                                <UtensilsCrossed class="h-3.5 w-3.5 text-[#F2C24E]" />
                                <span>Pesan Makanan Sekarang</span>
                            </Link>
                        </div>

                        <div class="mt-5 grid gap-3.5 sm:grid-cols-3">
                            <div class="rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.04]">
                                <div
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#EBF6F3] text-xs font-extrabold text-[#007B69]"
                                >
                                    1
                                </div>
                                <div class="mt-2.5 text-xs font-extrabold text-[#14201E]">Pilih Menu &amp; Bayar</div>
                                <p class="mt-1 text-[11px] leading-relaxed text-[#546460]">
                                    Checkout menu favorit dari beberapa booth sekaligus dengan QRIS &amp; voucher VVIP.
                                </p>
                            </div>
                            <div class="rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.04]">
                                <div
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#FAF3DF] text-xs font-extrabold text-[#9A6E14]"
                                >
                                    2
                                </div>
                                <div class="mt-2.5 text-xs font-extrabold text-[#14201E]">Diantar Runner ke Hub</div>
                                <p class="mt-1 text-[11px] leading-relaxed text-[#546460]">
                                    Pantau progres pesanan real-time mulai dari disiapkan tenant hingga tiba di Hub.
                                </p>
                            </div>
                            <div class="rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.04]">
                                <div
                                    class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#E8F3FC] text-xs font-extrabold text-[#155E95]"
                                >
                                    3
                                </div>
                                <div class="mt-2.5 text-xs font-extrabold text-[#14201E]">Ambil Pakai PIN 4 Digit</div>
                                <p class="mt-1 text-[11px] leading-relaxed text-[#546460]">
                                    Tunjukkan PIN Ambil di Hub Bazar Utama tanpa perlu berdiri mengantre di booth.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        v-for="o in foodOrders"
                        :key="o.id"
                        class="p-4.5 shadow-2xs rounded-3xl border border-slate-200/80 bg-white sm:p-6 lg:border-0 lg:shadow-[0_14px_40px_rgba(16,42,35,0.06)] lg:ring-1 lg:ring-black/[0.06]"
                    >
                        <div class="flex items-start justify-between gap-2 border-b border-[#F0EFEA] pb-3.5">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-xs font-extrabold text-[#007B69]">{{ o.order_number }}</span>
                                    <span class="text-[11px] text-[#7D8A87]">· {{ o.created_at }}</span>
                                </div>
                                <div class="mt-0.5 text-sm font-extrabold text-[#14201E]">{{ o.tenant_name }} ({{ o.booth_number }})</div>
                                <div class="mt-0.5 flex items-center gap-1 text-[11px] font-semibold text-[#546460]">
                                    <MapPin class="h-3 w-3 text-[#007B69]" />
                                    <span>{{ o.hub_name }}</span>
                                </div>
                            </div>
                            <div class="rounded-2xl bg-[#FAF6EC] px-3.5 py-1.5 text-center ring-1 ring-[#EAE0C8]">
                                <div class="text-[9px] font-extrabold uppercase text-[#9A6E14]">PIN Ambil</div>
                                <div class="font-mono text-base font-extrabold text-[#064E3B]">{{ o.pickup_pin }}</div>
                            </div>
                        </div>

                        <!-- Rejection Alert -->
                        <div
                            v-if="o.status === 'rejected_by_tenant'"
                            class="mt-3 rounded-2xl bg-rose-50 p-3 text-xs text-rose-700 ring-1 ring-rose-200"
                        >
                            <strong>Pesanan Ditolak Tenant:</strong> {{ o.rejection_reason || 'Stok habis' }}
                        </div>

                        <!-- 5-Step Progress Bar -->
                        <div v-else class="mt-4 grid grid-cols-5 gap-1 text-center text-[9px] sm:text-[10px]">
                            <div :class="stepReached(o.status, 1) ? 'font-bold text-[#007B69]' : 'text-[#8E9A97]'">
                                <div
                                    :class="[
                                        'mx-auto mb-1 flex h-7 w-7 items-center justify-center rounded-full border',
                                        stepReached(o.status, 1) ? 'border-[#007B69] bg-[#E6F4F1]' : 'border-[#E2E7E5]',
                                    ]"
                                >
                                    <CheckCircle2 class="h-3.5 w-3.5" />
                                </div>
                                Dibayar
                            </div>
                            <div :class="stepReached(o.status, 2) ? 'font-bold text-[#007B69]' : 'text-[#8E9A97]'">
                                <div
                                    :class="[
                                        'mx-auto mb-1 flex h-7 w-7 items-center justify-center rounded-full border',
                                        stepReached(o.status, 2) ? 'border-[#007B69] bg-[#E6F4F1]' : 'border-[#E2E7E5]',
                                    ]"
                                >
                                    <UtensilsCrossed class="h-3.5 w-3.5" />
                                </div>
                                Dibuat
                            </div>
                            <div :class="stepReached(o.status, 3) ? 'font-bold text-[#155E95]' : 'text-[#8E9A97]'">
                                <div
                                    :class="[
                                        'mx-auto mb-1 flex h-7 w-7 items-center justify-center rounded-full border',
                                        stepReached(o.status, 3) ? 'border-[#155E95] bg-[#E8F3FC]' : 'border-[#E2E7E5]',
                                    ]"
                                >
                                    <Truck class="h-3.5 w-3.5" />
                                </div>
                                Diantar
                            </div>
                            <div :class="stepReached(o.status, 4) ? 'font-bold text-[#9A6E14]' : 'text-[#8E9A97]'">
                                <div
                                    :class="[
                                        'mx-auto mb-1 flex h-7 w-7 items-center justify-center rounded-full border',
                                        stepReached(o.status, 4) ? 'border-[#D4A024] bg-[#FCF2DC]' : 'border-[#E2E7E5]',
                                    ]"
                                >
                                    <PackageCheck class="h-3.5 w-3.5" />
                                </div>
                                Di Hub
                            </div>
                            <div :class="stepReached(o.status, 5) ? 'font-bold text-[#007B69]' : 'text-[#8E9A97]'">
                                <div
                                    :class="[
                                        'mx-auto mb-1 flex h-7 w-7 items-center justify-center rounded-full border',
                                        stepReached(o.status, 5) ? 'border-[#007B69] bg-[#E6F4F1]' : 'border-[#E2E7E5]',
                                    ]"
                                >
                                    <CheckCircle2 class="h-3.5 w-3.5" />
                                </div>
                                Selesai
                            </div>
                        </div>

                        <div class="mt-4 flex items-center justify-between rounded-xl bg-[#FAFBF9] px-3.5 py-2 text-xs ring-1 ring-black/[0.04]">
                            <span class="font-bold text-[#2E3C39]">{{ o.status_label }}</span>
                            <span v-if="o.runner_name" class="text-[11px] font-bold text-[#007B69]">Runner: {{ o.runner_name }}</span>
                        </div>

                        <div class="mt-3 space-y-1.5 text-xs text-[#546460]">
                            <div v-for="item in o.items" :key="item.id" class="flex justify-between">
                                <span>{{ item.qty }}× {{ item.name }}</span>
                                <span class="font-semibold tabular-nums text-[#14201E]">{{ formatRupiah(item.line_total) }}</span>
                            </div>
                            <div class="flex justify-between border-t border-[#F0EFEA] pt-2 font-extrabold text-[#14201E]">
                                <span>Subtotal</span>
                                <span class="tabular-nums text-[#005E50]">{{ formatRupiah(o.subtotal_amount) }}</span>
                            </div>
                        </div>

                        <!-- Pay pending or Confirm Arrived CTA -->
                        <div class="mt-4">
                            <Link
                                v-if="o.pending_payment_code"
                                :href="`/payments/${o.pending_payment_code}`"
                                class="flex w-full items-center justify-center rounded-full bg-[#064E3B] px-4 py-2.5 text-xs font-extrabold text-[#F2C24E]"
                            >
                                Bayar Sekarang via QRIS
                            </Link>

                            <button
                                v-else-if="o.status === 'arrived_at_hub'"
                                type="button"
                                @click="confirmFoodReceived(o.id)"
                                class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-4 py-3 text-xs font-extrabold text-white shadow-sm transition hover:bg-[#006153]"
                            >
                                <CheckCircle2 class="h-4 w-4" />
                                <span>Pesanan Sudah Saya Ambil — Konfirmasi &amp; Selesai</span>
                            </button>

                            <div
                                v-else-if="o.status === 'completed'"
                                class="flex items-center justify-center gap-1.5 rounded-full bg-[#E6F4F1] py-2.5 text-xs font-bold text-[#007B69]"
                            >
                                <CheckCircle2 class="h-4 w-4" />
                                <span>Pesanan Selesai ({{ o.completed_at }})</span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Right Companion Column: Vouchers, Rundown, Venue/Hub, Recent Transactions -->
            <aside :class="['w-full min-w-0 space-y-3.5 lg:col-span-5 lg:space-y-5 xl:col-span-4', activeTab === 'info' ? 'block' : 'hidden lg:block']">
                <!-- 1. Dompet Voucher Bazar -->
                <div
                    class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 lg:border-0 lg:shadow-[0_12px_32px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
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

                    <div v-if="(vouchers || []).length > 0" class="mt-3.5 space-y-2">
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
                                class="shrink-0 cursor-pointer rounded-full bg-[#064E3B] px-3 py-1.5 text-[11px] font-extrabold text-[#F2C24E] transition hover:brightness-110"
                            >
                                Pakai
                            </button>
                            <span v-else class="shrink-0 rounded-full bg-[#E6ECEA] px-2.5 py-1 text-[10px] font-bold text-[#60706D]"> Terpakai </span>
                        </div>
                    </div>
                    <div
                        v-else
                        class="mt-3.5 rounded-2xl border border-dashed border-[#E8E2D0] bg-[#FAF8F2] px-3.5 py-3 text-[11.5px] leading-relaxed text-[#546460]"
                    >
                        Belum ada voucher bazar. Pemilik tiket <strong>VVIP</strong> otomatis menerima voucher kuliner senilai
                        <strong class="text-[#9A6E14]">Rp 25.000/tiket</strong> yang dapat langsung dipakai saat checkout bazar.
                    </div>
                </div>

                <!-- 2. Rangkaian Acara / Rundown Hari-H -->
                <div
                    v-if="rundown.length > 0"
                    class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 lg:border-0 lg:shadow-[0_12px_32px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
                >
                    <div class="flex items-center gap-2.5 border-b border-[#F0EFEA] pb-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                            <Sparkles class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <div class="truncate text-xs font-extrabold text-[#14201E]">Rangkaian Acara</div>
                            <div class="truncate text-[11px] text-[#60706D]">{{ event?.event_date_label || 'Sabtu, 16 Januari 2027' }}</div>
                        </div>
                    </div>

                    <div class="mt-3.5 divide-y divide-[#F1F3F2]">
                        <div v-for="(item, idx) in rundown" :key="idx" class="flex items-start gap-3 py-2.5 first:pt-0 last:pb-0">
                            <span
                                class="mt-0.5 shrink-0 rounded-lg bg-[#EBF6F3] px-2 py-1 font-mono text-[10px] font-extrabold text-[#006858]"
                            >
                                {{ item.time }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-extrabold leading-snug text-[#14201E]">{{ item.title }}</div>
                                <p class="mt-0.5 text-[11px] leading-relaxed text-[#546460]">{{ item.desc }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. Hub Bazar & Panduan Check-in -->
                <div
                    class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 lg:border-0 lg:shadow-[0_12px_32px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
                >
                    <div class="flex items-center gap-2.5 border-b border-[#F0EFEA] pb-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#E8F3FC] text-[#155E95]">
                            <QrCode class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <div class="truncate text-xs font-extrabold text-[#14201E]">Titik Hub &amp; Panduan Gate</div>
                            <div class="truncate text-[11px] text-[#60706D]">{{ event?.venue_name || 'Graha Cakrawala UM' }}</div>
                        </div>
                    </div>

                    <div v-if="hubs.length > 0" class="mt-3.5 space-y-2">
                        <div
                            v-for="hub in hubs"
                            :key="hub.id"
                            class="rounded-2xl border border-[#007B69]/15 bg-[#F2FAF7] px-3.5 py-2.5 text-xs"
                        >
                            <div class="font-extrabold text-[#005E50]">{{ hub.name }}</div>
                            <div v-if="hub.zone_note" class="mt-0.5 text-[11px] text-[#45615B]">{{ hub.zone_note }}</div>
                        </div>
                    </div>

                    <div v-if="venueGuides.length > 0" class="mt-3.5 space-y-2 border-t border-[#F0EFEA] pt-3">
                        <div v-for="guide in venueGuides" :key="guide.key" class="rounded-xl bg-[#FAFBF9] px-3 py-2 text-[11px] ring-1 ring-black/[0.04]">
                            <div class="font-extrabold text-[#14201E]">{{ guide.title }}</div>
                            <p class="mt-0.5 leading-relaxed text-[#546460]">{{ guide.desc }}</p>
                        </div>
                    </div>
                </div>

                <!-- 4. Riwayat Transaksi Terakhir -->
                <div
                    v-if="recentPayments.length > 0"
                    class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 lg:border-0 lg:shadow-[0_12px_32px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
                >
                    <div class="flex items-center gap-2.5 border-b border-[#F0EFEA] pb-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#F3F5F4] text-[#2E3C39]">
                            <ReceiptText class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <div class="truncate text-xs font-extrabold text-[#14201E]">Riwayat Transaksi QRIS</div>
                            <div class="text-[11px] text-[#60706D]">5 transaksi terbaru akun Anda</div>
                        </div>
                    </div>

                    <div class="mt-3.5 space-y-2">
                        <div
                            v-for="p in recentPayments"
                            :key="p.id"
                            class="flex items-center justify-between gap-2 rounded-2xl bg-[#FAFBF9] px-3.5 py-2.5 text-xs ring-1 ring-black/[0.04]"
                        >
                            <div class="min-w-0">
                                <div class="truncate font-bold text-[#14201E]">{{ p.type_label }}</div>
                                <div class="truncate font-mono text-[10px] text-[#60706D]">{{ p.payment_code }} · {{ p.created_at }}</div>
                            </div>
                            <div class="shrink-0 text-right">
                                <div class="font-extrabold tabular-nums text-[#14201E]">{{ formatRupiah(p.amount) }}</div>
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
            </aside>
        </div>

        <!-- Light Modal: Ganti Kelas -->
        <Teleport to="body">
            <div
                v-if="upgradingTicket"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 p-0 sm:items-center sm:p-4"
                @click.self="upgradingTicket = null"
            >
                <div
                    class="galaksi-sheet-enter max-h-[90dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[#14201E] shadow-2xl sm:max-w-md sm:rounded-3xl sm:border-t-0 sm:p-6"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#DCE3E0] sm:hidden" />
                    <div class="flex items-start justify-between">
                        <div>
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Pindah Kelas Tiket</span>
                            <h3 class="mt-0.5 text-lg font-extrabold text-[#14201E]">
                                {{ upgradingTicket.ticket_code }} ({{ upgradingTicket.current_tier.name }})
                            </h3>
                        </div>
                        <button
                            type="button"
                            @click="upgradingTicket = null"
                            class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-[#6E7C79] hover:bg-slate-200"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <p class="mt-3 rounded-2xl bg-[#EBF6F3] px-3.5 py-2.5 text-[11px] font-medium text-[#005E50]">
                        Setelah pembayaran lunas, kursi kelas <strong>{{ upgradingTicket.current_tier.name }}</strong> Anda sebelumnya akan otomatis
                        tersedia kembali untuk peserta lain.
                    </p>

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
                                    ? 'bg-[#EBF6F3] ring-2 ring-[#007B69]'
                                    : 'bg-[#FAFBF9] ring-black/[0.06] hover:bg-[#F3FAF8]',
                            ]"
                        >
                            <div>
                                <div class="text-sm font-extrabold text-[#14201E]">{{ target.to_tier_name }}</div>
                                <div class="text-[11px] text-[#60706D]">
                                    Sisa {{ target.available_quota }} kursi · {{ wristbandLabel(target.wristband_color) }}
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-extrabold tabular-nums text-[#005E50]">
                                    {{ target.is_donation ? 'Min. ' : '' }}{{ formatRupiah(target.min_total) }}
                                </div>
                                <div v-if="target.upgrade_fee > 0" class="text-[10px] text-[#7D8A87]">
                                    termasuk biaya {{ formatRupiah(target.upgrade_fee) }}
                                </div>
                            </div>
                        </button>
                    </div>

                    <form v-if="selectedTarget" @submit.prevent="submitUpgrade" class="mt-4 space-y-3">
                        <div v-if="selectedTarget.is_donation" class="rounded-2xl bg-[#FAF8F1] p-3.5 ring-1 ring-[#EAE3CE]">
                            <label class="mb-1 block text-xs font-bold text-[#9A6E14]">
                                Nominal Pilihan VVIP (Min. {{ formatRupiah(selectedTarget.min_total) }})
                            </label>
                            <input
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

                        <div
                            v-if="upgradeQrisFee > 0"
                            class="flex items-center justify-between rounded-xl bg-[#FAFBF9] px-3 py-2 text-xs text-[#60706D]"
                        >
                            <span>Biaya Layanan</span>
                            <span class="font-bold tabular-nums text-[#14201E]">{{ formatRupiah(upgradeQrisFee) }}</span>
                        </div>

                        <button
                            type="submit"
                            :disabled="upgradeForm.processing || selectedTarget.available_quota < 1"
                            class="w-full cursor-pointer rounded-2xl bg-[#007B69] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-[#006153] disabled:opacity-50 lg:rounded-full"
                        >
                            {{ upgradeForm.processing ? 'Menyiapkan QRIS...' : `Lanjut Bayar ${formatRupiah(upgradeGrandTotal)}` }}
                        </button>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Responsive Modal / Bottom Sheet: Konfirmasi & Tautkan Wali Murid SAANS (Mobile + Desktop) -->
        <Teleport to="body">
            <div
                v-if="isFamilyPromptOpen"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/55 p-0 sm:items-center sm:p-4"
                @click.self="dismissFamilyPromptModal('later')"
            >
                <div
                    class="galaksi-sheet-enter max-h-[90dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[#14201E] shadow-2xl sm:max-w-lg sm:rounded-3xl sm:border-t-0 sm:p-6"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#DCE3E0] sm:hidden" />

                    <div class="flex items-center justify-between gap-2.5">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69]">
                                <GraduationCap class="h-5 w-5" />
                            </div>
                            <h3 class="truncate text-[15px] font-extrabold leading-tight text-[#14201E] sm:text-lg">
                                {{ familyPromptStep === 'ask' ? 'Apakah Anda Wali Murid SAANS?' : 'Verifikasi Data Siswa SAANS' }}
                            </h3>
                        </div>
                        <button
                            type="button"
                            @click="dismissFamilyPromptModal('later')"
                            aria-label="Tutup popup"
                            class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-[#6E7C79] hover:bg-slate-200"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <!-- Step 1: Post-Register Confirmation Question -->
                    <div v-if="familyPromptStep === 'ask'" class="mt-4 space-y-4">
                        <p class="text-xs leading-relaxed text-[#546460]">
                            Akun Anda sudah aktif sebagai Pengunjung Umum. Jika Anda memiliki putra/putri di
                            <strong>PAUD, SD, atau SMP Sekolah Alam Anak Saleh</strong>, hubungkan data keluarga Anda untuk mendapatkan
                            <strong>2 tiket Festival gratis per KK</strong> (dapat diakses bersama oleh Ayah &amp; Ibu) serta akses pemilihan Kursi
                            VVIP.
                        </p>

                        <div class="space-y-2.5">
                            <button
                                type="button"
                                @click="familyPromptStep = 'verify'"
                                class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-[#006153] active:scale-[0.99]"
                            >
                                <Users class="h-4 w-4" />
                                <span>Ya, Saya Wali Murid SAANS</span>
                            </button>
                            <button
                                type="button"
                                @click="dismissFamilyPromptModal('general')"
                                class="flex w-full cursor-pointer items-center justify-center rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-extrabold text-[#4D5E5A] transition hover:bg-slate-50 active:scale-[0.99]"
                            >
                                Bukan, Lanjutkan Sebagai Pengunjung Umum
                            </button>
                        </div>
                    </div>

                    <!-- Step 2: Verify Auto-Detected Family OR Manual KK / NIS + Child DOB -->
                    <form v-else @submit.prevent="submitLinkFamily" class="mt-4 space-y-4">
                        <!-- Auto-Detected Family Box (Matching Phone/Email) -->
                        <div v-if="selectedMatchingHint" class="rounded-2xl border border-[#007B69]/25 bg-[#EBF6F3] p-3.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] font-extrabold uppercase tracking-wider text-[#007B69]">
                                    Data Keluarga Terdeteksi Otomatis
                                </span>
                                <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-extrabold text-[#005E50]">
                                    {{ selectedMatchingHint.units.join(' · ') }}
                                </span>
                            </div>
                            <div class="mt-1 font-extrabold text-[#14201E]">{{ selectedMatchingHint.parent_name }}</div>
                            <div class="text-[11px] text-[#45615B]">
                                KK <span class="font-mono font-bold">{{ selectedMatchingHint.masked_kk }}</span> ·
                                {{ selectedMatchingHint.children_count }} anak terdaftar · Sisa kuota
                                <strong>{{ selectedMatchingHint.remaining_quota }} tiket</strong>
                            </div>
                            <button
                                type="button"
                                @click="chooseManualKkEntry"
                                class="mt-2 cursor-pointer text-[11px] font-bold text-[#007B69] underline"
                            >
                                Bukan keluarga ini / input No. KK atau NIS manual →
                            </button>
                        </div>

                        <div v-else class="space-y-3">
                            <p class="text-xs leading-relaxed text-[#546460]">
                                Masukkan <strong>Nomor KK atau NIS salah satu anak</strong> beserta <strong>Tanggal Lahir Anak</strong> untuk
                                menautkan seluruh anak lintas PAUD, SD, dan SMP ke akun Anda (mendukung kuota bersama Ayah &amp; Ibu).
                            </p>
                            <div>
                                <FloatingInput
                                    id="link-family-identifier"
                                    v-model="linkFamilyForm.identifier"
                                    label="Nomor KK atau NIS Anak"
                                    type="text"
                                    required
                                    :icon="KeyRound"
                                    :has-error="Boolean(linkFamilyForm.errors.identifier)"
                                />
                                <InputError class="mt-1" :message="linkFamilyForm.errors.identifier" />
                            </div>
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
                            <InputError class="mt-1" :message="linkFamilyForm.errors.birth_date" />
                        </div>

                        <div v-else>
                            <FloatingInput
                                id="link-family-code"
                                v-model="linkFamilyForm.access_code"
                                label="Kode Akses KK (Jika Tgl Lahir Belum Terisi)"
                                type="text"
                                :icon="KeyRound"
                                :has-error="Boolean(linkFamilyForm.errors.access_code)"
                            />
                            <InputError class="mt-1" :message="linkFamilyForm.errors.access_code" />
                        </div>

                        <FloatingSelect
                            id="link-family-relationship"
                            v-model="linkFamilyForm.relationship_label"
                            label="Status Wali di Akun Ini (Opsional)"
                            :icon="Users"
                            :options="[
                                { value: 'Ayah', label: 'Ayah' },
                                { value: 'Ibu', label: 'Ibu' },
                                { value: 'Ayah / Ibu', label: 'Ayah / Ibu' },
                                { value: 'Wali Murid', label: 'Wali Murid' },
                            ]"
                        />

                        <div class="flex flex-col gap-2 pt-1 sm:flex-row-reverse">
                            <button
                                type="submit"
                                :disabled="linkFamilyForm.processing"
                                class="flex h-11 w-full shrink-0 cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-4 text-xs font-extrabold text-white shadow-sm transition hover:bg-[#006153] active:scale-[0.99] disabled:opacity-60 sm:w-auto sm:flex-1"
                            >
                                <LoaderCircle v-if="linkFamilyForm.processing" class="h-4 w-4 animate-spin" />
                                <span>Verifikasi &amp; Hubungkan Data Siswa</span>
                            </button>
                            <button
                                type="button"
                                @click="dismissFamilyPromptModal('later')"
                                class="flex h-11 w-full shrink-0 cursor-pointer items-center justify-center rounded-2xl border border-slate-200 bg-white px-4 text-xs font-bold text-[#60706D] hover:bg-slate-50 sm:w-auto"
                            >
                                Lewati Dulu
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
