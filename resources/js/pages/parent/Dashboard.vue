<script setup lang="ts">
import AuditoriumSeatPicker, { type VipSeatMapPayload } from '@/components/AuditoriumSeatPicker.vue';
import CheckInPassModal from '@/components/CheckInPassModal.vue';
import DigitalTicketPass from '@/components/DigitalTicketPass.vue';
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import PwaInstallCard from '@/components/PwaInstallCard.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import { ROLE_THEMES } from '@/composables/useRoleTheme';
import { useTicketPriceDisplay } from '@/composables/useTicketPriceDisplay';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowUpCircle,
    Check,
    CheckCircle2,
    Clock,
    CreditCard,
    Crown,
    GraduationCap,
    KeyRound,
    Sparkles,
    Ticket,
    UtensilsCrossed,
    Wallet,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

defineOptions({ layout: PublicLayout });

interface SlotOption {
    code: 'FESTIVAL' | 'VIP2' | 'VIP1';
    name: string;
    upgrade_price: number;
    available_quota: number;
}

interface UpgradeTarget {
    rule_id: number;
    to_tier_id: number;
    to_tier_name: string;
    to_tier_code: string;
    wristband_color: string | null;
    is_donation: boolean;
    available_quota: number;
    min_total: number;
    upgrade_fee: number;
}

interface TicketCard {
    id: number;
    ticket_code: string;
    qr_token: string;
    holder_name: string;
    seat_code: string | null;
    channel: string;
    status: string;
    checked_in_at: string | null;
    purchased_at?: string | null;
    total_paid_amount: number;
    bazar_voucher?: { id: number; code: string; amount: number; status: string; used_at: string | null } | null;
    current_tier: {
        id: number;
        code: string;
        name: string;
        level: number;
        wristband_color: string | null;
        wristband_label?: string | null;
        open_gate_label?: string | null;
    };
    upgrade_targets: UpgradeTarget[];
    pending_upgrade_payment_code: string | null;
    paid_upgrades: Array<{ id: number; from_tier: string | null; to_tier: string | null; fulfilled_at: string | null }>;
}

interface Props {
    family: {
        id: number;
        kk_number: string;
        access_code: string;
        parent_name: string;
        children: Array<{ name: string; unit: string; class_name?: string }>;
        max_free_tickets: number;
        claimed_count: number;
        remaining_quota: number;
        portal_token: string;
    };
    slotOptions: SlotOption[];
    vvipSummary: { min_price: number; available_seats: number };
    pendingOrderPaymentCode: string | null;
    tickets: TicketCard[];
    bazarVouchers?: Array<{ id: number; code: string; amount: number; status: string; ticket_code: string | null; seat_code: string | null }>;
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
    vipSeatMap: () => ({ vip1Rows: [], vip2Rows: [], vvipTotal: 200 }),
    ticketPurchaseStatus: () => ({ is_open: true, reason: 'open', audience_label: 'Wali Murid', message: '' }),
    feeSettings: () => ({ qris_fee_percent: 0.7, fb_runner_fee: 2000 }),
});

const slotSelections = ref<Array<'FESTIVAL' | 'VIP2' | 'VIP1'>>(Array.from({ length: Math.min(2, props.family.remaining_quota) }, () => 'FESTIVAL'));

const slotPriceMap = computed(() => {
    const map: Record<string, number> = {};
    for (const opt of props.slotOptions) map[opt.code] = opt.upgrade_price;
    return map;
});

const totalUpgradeCost = computed(() => slotSelections.value.reduce((acc, code) => acc + (slotPriceMap.value[code] || 0), 0));
const qrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const {
    mode: paymentModeOption,
    vaChannels,
    options: paymentOptionsConfig,
    paymentMethod: redeemPaymentMethod,
    paymentChannel: redeemPaymentChannel,
    serviceFee: slotQrisFee,
    paymentActionLabel: redeemActionLabel,
} = usePaymentMethodOptions('ticketing', totalUpgradeCost, qrisFeePercent);
const slotPayableTotal = computed(() => totalUpgradeCost.value + slotQrisFee.value);

const liveVipSeatMap = ref<VipSeatMapPayload>(props.vipSeatMap);
watch(
    () => props.vipSeatMap,
    (val) => {
        if (val) liveVipSeatMap.value = val;
    },
);
const refreshingSeats = ref(false);
const selectedSlotSeatCodes = ref<string[]>([]);

async function refreshLiveSeats() {
    refreshingSeats.value = true;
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
            selectedSlotSeatCodes.value = selectedSlotSeatCodes.value.filter((c) => available.has(c));
            selectedUpgradeSeats.value = selectedUpgradeSeats.value.filter((c) => available.has(c));
        }
    } finally {
        refreshingSeats.value = false;
    }
}

const slotVip1Count = computed(() => slotSelections.value.filter((c) => c === 'VIP1').length);
const slotVip2Count = computed(() => slotSelections.value.filter((c) => c === 'VIP2').length);
const slotNeedsSeats = computed(() => slotVip1Count.value + slotVip2Count.value > 0);
const slotAllSeatsPicked = computed(() => {
    const p1 = selectedSlotSeatCodes.value.filter((c) => c.startsWith('VIP1-')).length;
    const p2 = selectedSlotSeatCodes.value.filter((c) => c.startsWith('VIP2-')).length;
    return p1 === slotVip1Count.value && p2 === slotVip2Count.value;
});

watch([slotVip1Count, slotVip2Count], ([v1, v2]) => {
    const keepV1 = selectedSlotSeatCodes.value.filter((c) => c.startsWith('VIP1-')).slice(0, v1);
    const keepV2 = selectedSlotSeatCodes.value.filter((c) => c.startsWith('VIP2-')).slice(0, v2);
    if (keepV1.length + keepV2.length !== selectedSlotSeatCodes.value.length) {
        selectedSlotSeatCodes.value = [...keepV1, ...keepV2];
    }
});

const redeemForm = useForm({
    slots: slotSelections.value,
    seat_codes: [] as string[],
    payment_method: 'qris' as 'qris' | 'va',
    payment_channel: '',
});

function submitRedeem() {
    if (slotNeedsSeats.value && !slotAllSeatsPicked.value) {
        return;
    }
    redeemForm.slots = slotSelections.value;
    redeemForm.seat_codes = slotNeedsSeats.value ? [...selectedSlotSeatCodes.value] : [];
    redeemForm.payment_method = redeemPaymentMethod.value;
    redeemForm.payment_channel = redeemPaymentMethod.value === 'va' ? redeemPaymentChannel.value : '';
    redeemForm.post('/parent/redeem-festival', {
        onError: () => {
            void refreshLiveSeats();
        },
    });
}

const upgradingTicket = ref<TicketCard | null>(null);
const selectedTarget = ref<UpgradeTarget | null>(null);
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

const upgradeTargetNeedsSeat = computed(() => selectedTarget.value?.to_tier_code === 'VIP1' || selectedTarget.value?.to_tier_code === 'VIP2');
const upgradeSeatError = computed(() => (upgradeForm.errors as Record<string, string | undefined>).seat_code || '');
const { isTicketPriceMasked, formatTicketPrice } = useTicketPriceDisplay();

function openUpgradeModal(ticket: TicketCard) {
    upgradingTicket.value = ticket;
    selectTarget(ticket.upgrade_targets[0] ?? null);
    void refreshLiveSeats();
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

function submitUpgrade() {
    if (!upgradingTicket.value || !selectedTarget.value) return;
    if (upgradeTargetNeedsSeat.value && !upgradeForm.seat_code) return;
    upgradeForm.payment_method = upgradePaymentMethod.value;
    upgradeForm.payment_channel = upgradePaymentMethod.value === 'va' ? upgradePaymentChannel.value : '';
    upgradeForm.post(`/my/${props.family.portal_token}/tickets/${upgradingTicket.value.id}/upgrade`, {
        onError: () => {
            void refreshLiveSeats();
        },
    });
}

const activeMobileSection = ref<'claim' | 'tickets' | 'vvip'>(
    props.family.remaining_quota > 0 ? 'claim' : props.tickets.length > 0 ? 'tickets' : 'claim',
);

const showCheckinModal = ref(false);
const checkinInitialTicketId = ref<number | null>(null);
const checkinInitialShowGuide = ref(false);

function openCheckinModal(ticketId: number | null = null, withGuide = false) {
    checkinInitialTicketId.value = ticketId;
    checkinInitialShowGuide.value = withGuide;
    showCheckinModal.value = true;
}

const upgradeBaseAmount = computed(() => {
    if (!selectedTarget.value) return 0;
    return selectedTarget.value.is_donation ? Number(upgradeForm.custom_amount || 0) : Number(selectedTarget.value.min_total || 0);
});

const {
    mode: upgradePaymentModeOption,
    paymentMethod: upgradePaymentMethod,
    paymentChannel: upgradePaymentChannel,
    serviceFee: upgradeQrisFee,
} = usePaymentMethodOptions(
    () => (selectedTarget.value?.is_donation || selectedTarget.value?.to_tier_code === 'VVIP' ? 'vvip_ticketing' : 'ticketing'),
    upgradeBaseAmount,
    qrisFeePercent,
);

const upgradeGrandTotal = computed(() => upgradeBaseAmount.value + upgradeQrisFee.value);

function gateLabelForTier(code: string): string {
    if (code === 'VVIP') return 'Lounge VVIP Selatan · 07.30 WIB';
    if (code === 'VIP1' || code === 'VIP2') return 'Gate VIP Selatan · 07.30 WIB';
    return 'Gate Utama Timur · 07.30 WIB';
}

function formatChildDisplayName(name: string): string {
    return (name || '')
        .trim()
        .toLowerCase()
        .replace(/(^|\s)\S/g, (char) => char.toUpperCase());
}

function scrollToTicketsSection() {
    if (typeof document === 'undefined') return;
    document.getElementById('family-tickets-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const parentTheme = ROLE_THEMES.parent;
</script>

<template>
    <Head title="Portal Wali Murid — GALAKSI 2027" />

    <main
        class="relative z-10 mx-auto w-full max-w-xl space-y-4 bg-[#F8F9FB] pb-24 lg:max-w-[1520px] lg:space-y-7 lg:bg-transparent lg:px-14 lg:pb-16 lg:pt-8"
    >
        <!-- Mobile Compact Warm Cream Family Hero Card (< 1024px) — matches Home, Bazar & Pengunjung Umum -->
        <section class="border-b border-[#EEDFB4]/70 bg-[#FBF0CE] px-4 pb-4 pt-3 text-[#1E242B] lg:hidden">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-[#F47B25] px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-white shadow-sm"
                    >
                        <GraduationCap class="h-3 w-3" />
                        <span>Wali Murid · KK {{ family.kk_number }}</span>
                    </span>
                    <span class="shrink-0 rounded-full bg-white px-2.5 py-0.5 font-mono text-[10px] font-bold text-[#9A4E16] ring-1 ring-[#EEDFB4]">
                        {{ family.access_code }}
                    </span>
                </div>

                <h1 class="mt-2.5 truncate text-[17px] font-extrabold leading-tight tracking-tight text-[#1E242B]">
                    {{ family.parent_name }}
                </h1>

                <div
                    v-if="family.children && family.children.length > 0"
                    class="mt-3 divide-y divide-slate-100 rounded-2xl bg-white/95 px-3 py-1 shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.05]"
                >
                    <div v-for="(child, idx) in family.children" :key="`mob-child-${idx}`" class="flex items-center gap-2.5 py-2">
                        <span
                            class="inline-flex w-11 shrink-0 items-center justify-center rounded-lg bg-[#FFF7EF] py-0.5 text-[9.5px] font-extrabold tracking-wide text-[#D96B27] ring-1 ring-[#F47B25]/20"
                        >
                            {{ child.unit }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-xs font-bold leading-snug text-[#1E242B]">
                                {{ formatChildDisplayName(child.name) }}
                            </div>
                            <div v-if="child.class_name && child.class_name !== '-'" class="truncate text-[10px] font-medium text-[#5F6B7A]">
                                Kelas {{ child.class_name }}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-3.5 grid grid-cols-3 gap-2">
                    <div class="rounded-2xl bg-white/95 py-2 text-center shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.05]">
                        <div class="text-[10px] font-semibold text-[#64748B]">Jatah Gratis</div>
                        <div class="mt-0.5 text-base font-extrabold tabular-nums text-[#D96B27]">
                            {{ family.remaining_quota }}<span class="text-xs font-semibold text-[#94A3B8]">/{{ family.max_free_tickets }}</span>
                        </div>
                    </div>
                    <div class="rounded-2xl bg-white/95 py-2 text-center shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.05]">
                        <div class="text-[10px] font-semibold text-[#64748B]">e-Ticket</div>
                        <div class="mt-0.5 text-base font-extrabold tabular-nums text-[#1E242B]">{{ tickets.length }}</div>
                    </div>
                    <div class="rounded-2xl bg-white/95 py-2 text-center shadow-[0_3px_12px_rgba(15,23,42,0.05)] ring-1 ring-black/[0.05]">
                        <div class="text-[10px] font-semibold text-[#64748B]">Kursi VVIP</div>
                        <div class="mt-0.5 text-base font-extrabold tabular-nums text-[#9A4E16]">{{ vvipSummary.available_seats }}</div>
                    </div>
                </div>

                <Link
                    :href="`/my/${family.portal_token}`"
                    class="mt-3 flex h-10 w-full items-center justify-center gap-1.5 rounded-2xl bg-[#F47B25] text-xs font-extrabold text-white shadow-sm transition hover:bg-[#E06A18] active:scale-[0.98]"
                >
                    <UtensilsCrossed class="h-3.5 w-3.5 text-white" />
                    <span>Kelola Pesanan Bazar &amp; Voucher →</span>
                </Link>
            </div>
        </section>

        <!-- Compact PWA Install Prompt (Auto-hides if already installed) -->
        <div class="px-4 lg:px-0">
            <PwaInstallCard app-name="GALAKSI 2027" compact />
        </div>

        <!-- Mobile Segmented View Switcher (< 1024px) -->
        <div class="mx-4 grid grid-cols-3 rounded-2xl bg-slate-200/70 p-1 text-xs font-extrabold lg:hidden">
            <button
                type="button"
                @click="activeMobileSection = 'claim'"
                :class="[
                    'flex h-9 cursor-pointer items-center justify-center gap-1 rounded-xl transition',
                    activeMobileSection === 'claim' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-slate-600',
                ]"
            >
                <span>Klaim</span>
                <span
                    v-if="family.remaining_quota > 0"
                    class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#F47B25] px-1 text-[10px] text-white"
                >
                    {{ family.remaining_quota }}
                </span>
            </button>
            <button
                type="button"
                @click="activeMobileSection = 'vvip'"
                :class="[
                    'flex h-9 cursor-pointer items-center justify-center gap-1 rounded-xl transition',
                    activeMobileSection === 'vvip' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-slate-600',
                ]"
            >
                <Crown class="h-3.5 w-3.5 text-[#F47B25]" />
                <span>VVIP</span>
            </button>
            <button
                type="button"
                @click="activeMobileSection = 'tickets'"
                :class="[
                    'flex h-9 cursor-pointer items-center justify-center gap-1 rounded-xl transition',
                    activeMobileSection === 'tickets' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-slate-600',
                ]"
            >
                <span>Tiket ({{ tickets.length }})</span>
            </button>
        </div>

        <!-- Desktop Editorial Hero Header (>= 1024px) -->
        <div class="hidden flex-row items-end justify-between gap-5 border-b border-slate-200/80 pb-6 lg:flex">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span :class="['rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-[0.14em]', parentTheme.badgeClass]">
                        {{ parentTheme.badgeLabel }}
                    </span>
                    <span class="text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A4E16]">
                        KK {{ family.kk_number }} · {{ family.access_code }}
                    </span>
                </div>
                <h1 class="mt-1 inline-block text-2xl font-extrabold tracking-tight text-[#1E242B] sm:text-3xl lg:text-4xl">
                    {{ family.parent_name }}
                </h1>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span
                        v-for="(child, idx) in family.children"
                        :key="idx"
                        class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF7EF] py-1 pl-1.5 pr-3 text-xs font-bold text-[#9A4E16] ring-1 ring-[#F47B25]/20"
                    >
                        <strong class="rounded-full bg-white px-2 py-0.5 text-[10px] font-extrabold text-[#D96B27]">{{ child.unit }}</strong>
                        <span>{{ formatChildDisplayName(child.name) }}</span>
                        <span v-if="child.class_name && child.class_name !== '-'" class="font-medium text-[#5F6B7A]"> ({{ child.class_name }}) </span>
                    </span>
                </div>
            </div>

            <div class="grid w-full grid-cols-2 gap-3 lg:flex lg:w-auto lg:shrink-0 lg:items-center">
                <div class="shadow-2xs rounded-2xl bg-white px-4 py-2.5 text-center ring-1 ring-black/[0.06]">
                    <div class="text-[10px] font-extrabold uppercase tracking-wider text-[#9A4E16]">Kuota Tiket Gratis</div>
                    <div class="mt-0.5 text-xl font-extrabold tabular-nums text-[#D96B27]">
                        {{ family.remaining_quota }} <span class="text-xs font-semibold text-[#7D8A87]">/ {{ family.max_free_tickets }}</span>
                    </div>
                </div>
                <div class="shadow-2xs rounded-2xl bg-white px-4 py-2.5 text-center ring-1 ring-black/[0.06]">
                    <div class="text-[10px] font-extrabold uppercase tracking-wider text-[#60706D]">Kursi VVIP Tersisa</div>
                    <div class="mt-0.5 text-xl font-extrabold tabular-nums text-[#9A4E16]">
                        {{ vvipSummary.available_seats }} <span class="text-xs font-semibold text-[#7D8A87]">kursi</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pending Claim Payment Notice -->
        <div
            v-if="pendingOrderPaymentCode"
            class="shadow-xs mx-4 flex flex-col justify-between gap-4 rounded-3xl bg-[#FFFBF0] p-5 ring-1 ring-[#EAD8A6] sm:flex-row sm:items-center lg:mx-0"
        >
            <div class="flex items-start gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#FBF0D1] text-[#9A6E14]">
                    <CreditCard class="h-5 w-5" />
                </span>
                <div>
                    <div class="text-xs font-extrabold uppercase tracking-wider text-[#9A6E14]">Pembayaran QRIS Belum Selesai</div>
                    <div class="mt-0.5 text-xs text-[#546460]">
                        Selesaikan pembayaran sebelum batas waktu berakhir agar tiket atau kursi VVIP pilihan Anda tidak terlepas.
                    </div>
                </div>
            </div>
            <Link
                :href="`/payments/${pendingOrderPaymentCode}`"
                class="shadow-xs inline-flex shrink-0 items-center justify-center rounded-full bg-[#F47B25] px-5 py-2.5 text-xs font-extrabold text-white transition hover:bg-[#E06A18]"
            >
                Lanjut Bayar QRIS →
            </Link>
        </div>

        <!-- 2 Main Actions: Klaim Hak Keluarga & War Ticket VVIP -->
        <div
            :class="[
                'min-w-0 items-start gap-5 px-4 lg:grid lg:grid-cols-12 lg:gap-6 lg:px-0',
                activeMobileSection === 'claim' || activeMobileSection === 'vvip' ? 'grid' : 'hidden lg:grid',
            ]"
        >
            <!-- 1. Klaim 2 Tiket Festival / Pilih VIP -->
            <div
                :class="[
                    'shadow-2xs w-full min-w-0 rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 lg:col-span-7 lg:border-0 lg:shadow-[0_14px_40px_rgba(16,42,35,0.05)] lg:ring-1 lg:ring-black/[0.06]',
                    activeMobileSection === 'claim' ? 'block' : 'hidden lg:block',
                ]"
            >
                <div class="flex items-start justify-between gap-3 border-b border-[#F0EFEA] pb-3.5">
                    <div class="min-w-0">
                        <span class="text-[10.5px] font-extrabold uppercase tracking-[0.16em] text-[#D96B27]">Hak Wali Murid SAANS</span>
                        <h2 class="mt-0.5 text-[16px] font-extrabold leading-snug text-[#14201E] sm:text-xl">Klaim Tiket Gratis / Pilih VIP</h2>
                    </div>
                    <span
                        :class="[
                            'shrink-0 rounded-full px-3 py-1 text-[11px] font-extrabold',
                            family.remaining_quota > 0
                                ? 'bg-[#FFF7EF] text-[#D96B27] ring-1 ring-[#F47B25]/25'
                                : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200',
                        ]"
                    >
                        {{
                            family.remaining_quota > 0
                                ? `Sisa ${family.remaining_quota}/${family.max_free_tickets} Tiket`
                                : `${family.max_free_tickets}/${family.max_free_tickets} Terklaim`
                        }}
                    </span>
                </div>

                <p class="mt-3 text-xs leading-relaxed text-[#546460]">
                    Setiap KK mendapat jatah <strong>{{ family.max_free_tickets }} tiket Festival gratis (Rp 0)</strong>, atau dapat langsung memilih
                    kelas <strong>VIP 2 / VIP 1</strong> dengan tarif subsidi khusus wali murid.
                </p>

                <div
                    v-if="family.remaining_quota === 0"
                    class="mt-4 rounded-2xl border border-[#F47B25]/25 bg-gradient-to-br from-[#FFF7EF] to-[#FFFDF8] p-4"
                >
                    <div class="flex items-start gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#F47B25] text-white">
                            <CheckCircle2 class="h-5 w-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="text-xs font-extrabold text-[#9A4E16] sm:text-sm">
                                Seluruh Hak {{ family.max_free_tickets }} Tiket Keluarga Sudah Diklaim
                            </div>
                            <p class="mt-0.5 text-[11px] leading-relaxed text-[#5F6B7A]">
                                e-Ticket &amp; QR Gate Pass Anda sudah aktif. Anda tetap bisa memilih kursi VVIP baris depan atau membeli tiket
                                tambahan kapan saja.
                            </p>
                        </div>
                    </div>

                    <div class="mt-3.5 grid gap-2 sm:grid-cols-2">
                        <button
                            v-if="tickets.length > 0"
                            type="button"
                            @click="
                                activeMobileSection = 'tickets';
                                scrollToTicketsSection();
                            "
                            class="inline-flex h-10 w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-[#F47B25] px-4 text-xs font-extrabold text-white transition hover:bg-[#E06A18] active:scale-[0.98]"
                        >
                            <Ticket class="h-3.5 w-3.5 text-white" />
                            <span>Lihat e-Ticket ({{ tickets.length }}) →</span>
                        </button>
                        <button
                            type="button"
                            @click="activeMobileSection = 'vvip'"
                            class="inline-flex h-10 w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-[#FFF3E8] px-4 text-xs font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/30 transition hover:bg-[#FFE6D1] active:scale-[0.98] lg:hidden"
                        >
                            <Crown class="h-3.5 w-3.5" />
                            <span>Pilih Kursi VVIP →</span>
                        </button>
                        <Link
                            href="/parent/vvip"
                            class="hidden h-10 w-full items-center justify-center gap-1.5 rounded-full bg-[#FFF3E8] px-4 text-xs font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/30 transition hover:bg-[#FFE6D1] lg:inline-flex"
                        >
                            <Crown class="h-3.5 w-3.5" />
                            <span>Pilih Kursi VVIP →</span>
                        </Link>
                    </div>
                </div>

                <form v-else @submit.prevent="submitRedeem" class="mt-5 space-y-5">
                    <div
                        v-if="!ticketPurchaseStatus.is_open"
                        class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900"
                    >
                        <div class="font-extrabold">Jadwal Upgrade VIP 1 / VIP 2 Wali Murid</div>
                        <p class="mt-0.5 leading-relaxed">
                            {{ ticketPurchaseStatus.message }} Klaim tiket <strong>Festival Gratis (Rp 0)</strong> tetap dapat dilakukan kapan saja.
                        </p>
                    </div>

                    <div
                        v-for="(slotVal, idx) in slotSelections"
                        :key="idx"
                        class="space-y-2.5 rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.05]"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A4E16]"> Pilihan Tiket #{{ idx + 1 }} </span>
                            <span class="text-[11px] font-bold text-[#D96B27]">
                                {{ slotOptions.find((o) => o.code === slotVal)?.name }}
                            </span>
                        </div>

                        <div class="grid gap-2.5 sm:grid-cols-3">
                            <button
                                v-for="opt in slotOptions"
                                :key="opt.code"
                                type="button"
                                :disabled="
                                    (opt.code !== 'FESTIVAL' && opt.available_quota < 1) || (opt.code !== 'FESTIVAL' && !ticketPurchaseStatus.is_open)
                                "
                                @click="slotSelections[idx] = opt.code"
                                :class="[
                                    'flex cursor-pointer flex-col justify-between rounded-xl p-3 text-left ring-1 transition disabled:cursor-not-allowed disabled:opacity-45',
                                    slotSelections[idx] === opt.code
                                        ? 'shadow-xs bg-white ring-2 ring-[#F47B25]'
                                        : 'bg-white/70 ring-black/[0.06] hover:bg-white',
                                ]"
                            >
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-extrabold text-[#14201E]">{{ opt.name }}</span>
                                    <span
                                        :class="[
                                            'flex h-4 w-4 shrink-0 items-center justify-center rounded-full border',
                                            slotSelections[idx] === opt.code ? 'border-[#F47B25] bg-[#F47B25] text-white' : 'border-[#CBD4D1]',
                                        ]"
                                    >
                                        <Check v-if="slotSelections[idx] === opt.code" class="h-2.5 w-2.5 stroke-[3]" />
                                    </span>
                                </div>
                                <div class="mt-2">
                                    <div
                                        :class="[
                                            'text-xs font-extrabold tabular-nums',
                                            opt.upgrade_price === 0 ? 'text-[#D96B27]' : 'text-[#9A4E16]',
                                        ]"
                                    >
                                        {{
                                            opt.upgrade_price === 0
                                                ? isTicketPriceMasked
                                                    ? 'GRATIS'
                                                    : 'GRATIS (Rp 0)'
                                                : formatTicketPrice(opt.upgrade_price)
                                        }}
                                    </div>
                                    <div class="text-[10px] font-medium text-[#7D8A87]">
                                        {{
                                            opt.code === 'FESTIVAL'
                                                ? 'Hak klaim KK'
                                                : !ticketPurchaseStatus.is_open
                                                  ? 'Sesuai jadwal buka'
                                                  : `Sisa ${opt.available_quota} kursi`
                                        }}
                                    </div>
                                </div>
                            </button>
                        </div>
                    </div>

                    <AuditoriumSeatPicker
                        v-if="slotNeedsSeats"
                        :seat-map="liveVipSeatMap"
                        :vip1-target-count="slotVip1Count"
                        :vip2-target-count="slotVip2Count"
                        v-model:selected-seat-codes="selectedSlotSeatCodes"
                        compact
                        show-refresh-button
                        :loading-refresh="refreshingSeats"
                        @refresh="refreshLiveSeats"
                    />

                    <PaymentMethodSelector
                        v-if="totalUpgradeCost > 0"
                        :mode="paymentModeOption"
                        :va-channels="vaChannels"
                        v-model:payment-method="redeemPaymentMethod"
                        v-model:payment-channel="redeemPaymentChannel"
                        :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                        :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                        :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
                        compact
                    />

                    <p v-if="redeemForm.errors.slots" class="text-xs font-bold text-rose-600">{{ redeemForm.errors.slots }}</p>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[#F0EFEA] pt-4">
                        <div>
                            <div class="text-[11px] font-medium text-[#60706D]">
                                Total Biaya
                                <span v-if="slotQrisFee > 0">(termasuk biaya transaksi {{ formatTicketPrice(slotQrisFee) }})</span>
                            </div>
                            <div class="text-xl font-extrabold tabular-nums text-[#D96B27]">
                                {{
                                    slotPayableTotal === 0 ? (isTicketPriceMasked ? 'GRATIS' : 'GRATIS (Rp 0)') : formatTicketPrice(slotPayableTotal)
                                }}
                            </div>
                        </div>
                        <button
                            type="submit"
                            :disabled="redeemForm.processing || (slotNeedsSeats && (!slotAllSeatsPicked || !ticketPurchaseStatus.is_open))"
                            class="cursor-pointer rounded-full bg-[#F47B25] px-6 py-3 text-xs font-extrabold text-white shadow-[0_10px_24px_rgba(244,123,37,0.25)] transition hover:bg-[#E06A18] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{
                                redeemForm.processing
                                    ? 'Memproses...'
                                    : slotNeedsSeats && !ticketPurchaseStatus.is_open
                                      ? 'Upgrade VIP Belum Dibuka'
                                      : slotNeedsSeats && !slotAllSeatsPicked
                                        ? `Pilih ${slotVip1Count + slotVip2Count} Kursi VIP Terlebih Dahulu`
                                        : slotPayableTotal === 0
                                          ? 'Klaim Tiket Gratis Sekarang →'
                                          : `Lanjut ${redeemActionLabel} →`
                            }}
                        </button>
                    </div>
                </form>
            </div>

            <!-- 2. Jalur Suporter VVIP + Dompet Voucher -->
            <div :class="['w-full min-w-0 space-y-4 lg:col-span-5 lg:space-y-5', activeMobileSection === 'vvip' ? 'block' : 'hidden lg:block']">
                <div
                    class="shadow-2xs rounded-3xl border border-[#EAE0C8] bg-white p-5 sm:p-7 lg:border-0 lg:shadow-[0_14px_40px_rgba(16,42,35,0.05)] lg:ring-1 lg:ring-[#EAE0C8]"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full bg-[#FCF2DC] px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-[#9A6E14]"
                        >
                            <Crown class="h-3.5 w-3.5 text-[#D4A024]" /> Eksklusif Wali Murid
                        </span>
                        <span class="text-xs font-extrabold tabular-nums text-[#D96B27]"> Tersisa {{ vvipSummary.available_seats }} kursi </span>
                    </div>

                    <h2 class="mt-3 text-lg font-extrabold text-[#14201E] sm:text-xl">Jalur Suporter VVIP</h2>
                    <p class="mt-1.5 text-xs leading-relaxed text-[#546460]">
                        Sekali transaksi langsung mendapat <strong>2 tiket (2 kursi VVIP)</strong> tepat di baris terdepan panggung lewat Cinema Seat
                        Map dengan nominal total mulai <strong class="text-[#9A6E14]">{{ formatTicketPrice(vvipSummary.min_price) }}</strong
                        >.
                    </p>

                    <div class="mt-4 space-y-2 rounded-2xl bg-[#FFF7EF] p-4 text-xs ring-1 ring-[#F47B25]/20">
                        <div class="flex items-center gap-2 font-bold text-[#14201E]">
                            <CheckCircle2 class="h-4 w-4 shrink-0 text-[#F47B25]" />
                            <span>Bebas pilih nomor kursi Baris A / B di peta kursi</span>
                        </div>
                        <div class="flex items-center gap-2 font-bold text-[#14201E]">
                            <CheckCircle2 class="h-4 w-4 shrink-0 text-[#F47B25]" />
                            <span>Bonus 2× Voucher Bazar Kuliner senilai Rp 25.000/tiket</span>
                        </div>
                        <div class="flex items-center gap-2 font-bold text-[#14201E]">
                            <CheckCircle2 class="h-4 w-4 shrink-0 text-[#F47B25]" />
                            <span>Akses Lounge &amp; Check-in Prioritas</span>
                        </div>
                    </div>

                    <Link
                        href="/parent/vvip"
                        class="mt-5 flex w-full items-center justify-center gap-2 rounded-full bg-[#F47B25] px-5 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(244,123,37,0.25)] transition hover:bg-[#E06A18]"
                    >
                        <Sparkles class="h-4 w-4" />
                        <span>Pilih 2 Kursi VVIP di Seat Map →</span>
                    </Link>
                </div>

                <!-- Ringkasan Voucher Bazar (bila ada) -->
                <div
                    v-if="bazarVouchers && bazarVouchers.length > 0"
                    class="rounded-3xl bg-white p-5 shadow-[0_12px_32px_rgba(16,42,35,0.04)] ring-1 ring-black/[0.06] sm:p-6"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#FAF3DF] text-[#9A6E14]">
                                <Wallet class="h-4 w-4" />
                            </span>
                            <div>
                                <div class="text-xs font-extrabold text-[#14201E]">Voucher Bazar Anda</div>
                                <div class="text-[11px] text-[#60706D]">Dapat dipakai di menu Bazar F&amp;B</div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 space-y-2">
                        <div
                            v-for="v in bazarVouchers"
                            :key="v.id"
                            class="flex items-center justify-between rounded-2xl bg-[#FDF9EE] px-3.5 py-2 text-xs ring-1 ring-[#EFE2BD]"
                        >
                            <div>
                                <span class="font-mono font-extrabold text-[#14201E]">{{ v.code }}</span>
                                <span v-if="v.seat_code" class="ml-1.5 text-[11px] text-[#60706D]">· Kursi {{ v.seat_code }}</span>
                            </div>
                            <Link
                                v-if="v.status === 'active'"
                                :href="`/bazar?voucher=${encodeURIComponent(v.code)}`"
                                class="rounded-full bg-[#F47B25] px-3 py-1 text-[11px] font-extrabold text-white hover:bg-[#E06A18]"
                            >
                                Pakai {{ formatRupiah(v.amount) }}
                            </Link>
                            <span v-else class="text-[11px] font-bold text-[#7D8A87]">Terpakai</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Riwayat Tiket & QR Gelang -->
        <div
            id="family-tickets-section"
            :class="[
                'shadow-2xs mx-4 min-w-0 rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-7 lg:mx-0 lg:border-0 lg:shadow-[0_14px_40px_rgba(16,42,35,0.05)] lg:ring-1 lg:ring-black/[0.06]',
                activeMobileSection === 'tickets' ? 'block' : 'hidden lg:block',
            ]"
        >
            <div class="mb-3.5 flex flex-wrap items-center justify-between gap-2.5">
                <div class="min-w-0">
                    <h3 class="text-base font-extrabold text-[#14201E] sm:text-lg">e-Ticket &amp; QR Gelang Keluarga</h3>
                    <p class="mt-0.5 text-xs text-[#60706D]">Tunjukkan QR Gate Pass di bawah saat check-in acara GALAKSI 2027.</p>
                </div>
                <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                    <button
                        v-if="tickets.length > 0"
                        type="button"
                        @click="openCheckinModal(null, true)"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-xl border border-[#F47B25]/25 bg-white px-3 py-2 text-[11px] font-bold text-[#D96B27] transition hover:bg-[#FFF7EF] active:scale-95 sm:rounded-full"
                    >
                        <span>Cara Check-in</span>
                    </button>
                    <Link
                        :href="`/my/${family.portal_token}`"
                        class="hidden items-center gap-1.5 rounded-full bg-[#FFF7EF] px-4 py-2 text-xs font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/20 transition hover:bg-[#FFEFE4] lg:inline-flex"
                    >
                        <KeyRound class="h-3.5 w-3.5" />
                        <span>Kelola di Portal Pembeli →</span>
                    </Link>
                </div>
            </div>

            <div
                v-if="tickets.length === 0"
                class="rounded-2xl border border-dashed border-[#DCE3E0] bg-[#FAFBF9] py-10 text-center text-xs text-[#6E7C79]"
            >
                <Ticket class="mx-auto mb-2 h-8 w-8 text-[#A3AEAB]" />
                <p>Belum ada tiket yang diterbitkan untuk akun keluarga ini.</p>
                <button
                    type="button"
                    @click="activeMobileSection = 'claim'"
                    class="mt-3 inline-flex cursor-pointer items-center rounded-full bg-[#F47B25] px-4 py-2 text-xs font-extrabold text-white lg:hidden"
                >
                    Klaim Tiket Gratis Sekarang →
                </button>
            </div>

            <div v-else class="grid gap-4 xl:grid-cols-2">
                <DigitalTicketPass
                    v-for="t in tickets"
                    :key="t.id"
                    :ticket-code="t.ticket_code"
                    :qr-token="t.qr_token"
                    :holder-name="t.holder_name"
                    :tier-code="t.current_tier.code"
                    :tier-name="t.current_tier.name"
                    :wristband-color="t.current_tier.wristband_color"
                    :wristband-label="t.current_tier.wristband_label"
                    :open-gate-label="t.current_tier.open_gate_label || '07.30 WIB'"
                    :seat-label="t.seat_code ? `Kursi ${t.seat_code}` : t.current_tier.code === 'VVIP' ? 'Kursi Diatur Panitia' : t.current_tier.name"
                    :gate-label="gateLabelForTier(t.current_tier.code)"
                    :status="t.status"
                    :checked-in-at="t.checked_in_at"
                    :paid-amount="t.total_paid_amount"
                    :purchased-at="t.purchased_at"
                    :show-checkin-action="Boolean(t.qr_token) && (t.status !== 'checked_in' || t.paid_upgrades.some((u) => !u.fulfilled_at))"
                    @checkin="openCheckinModal(t.id, false)"
                >
                    <template #callout>
                        <div
                            v-if="t.bazar_voucher"
                            class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-[#FDF9EE] px-4 py-2.5 text-xs ring-1 ring-[#EFE2BD]"
                        >
                            <div>
                                <span class="font-bold text-[#9A6E14]">Voucher Bazar:</span>
                                <span class="ml-1.5 font-mono font-extrabold text-[#D96B27]">{{ t.bazar_voucher.code }}</span>
                                <span class="ml-1 font-bold text-[#14201E]">· {{ formatRupiah(t.bazar_voucher.amount) }}</span>
                            </div>
                            <Link
                                v-if="t.bazar_voucher.status === 'active'"
                                :href="`/bazar?voucher=${encodeURIComponent(t.bazar_voucher.code)}`"
                                class="rounded-full bg-[#F47B25] px-3 py-1 text-[11px] font-extrabold text-white hover:bg-[#E06A18]"
                            >
                                Pakai →
                            </Link>
                            <span v-else class="text-[11px] font-semibold text-[#7D8A87]">
                                {{ t.bazar_voucher.status === 'used' ? 'Terpakai' : 'Diproses' }}
                            </span>
                        </div>
                    </template>

                    <template #actions>
                        <div v-if="t.pending_upgrade_payment_code || t.upgrade_targets.length > 0" class="mt-5">
                            <Link
                                v-if="t.pending_upgrade_payment_code"
                                :href="`/payments/${t.pending_upgrade_payment_code}`"
                                class="flex w-full items-center justify-center rounded-full bg-[#F47B25] px-4 py-2.5 text-xs font-extrabold text-white hover:bg-[#E06A18]"
                            >
                                Lanjutkan Pembayaran Upgrade →
                            </Link>
                            <div v-else-if="t.upgrade_targets.length > 0" class="space-y-1.5">
                                <button
                                    type="button"
                                    :disabled="!ticketPurchaseStatus.is_open"
                                    @click="openUpgradeModal(t)"
                                    class="flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-[#FAF6EC] px-4 py-2.5 text-xs font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] transition hover:bg-[#F5ECD5] disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400 disabled:ring-slate-200"
                                >
                                    <ArrowUpCircle class="h-3.5 w-3.5" />
                                    <span>{{ ticketPurchaseStatus.is_open ? 'Upgrade Tiket' : 'Upgrade Tiket (Belum Dibuka / Tutup)' }}</span>
                                </button>
                                <div
                                    v-if="!ticketPurchaseStatus.is_open"
                                    class="flex items-start gap-1.5 rounded-xl bg-amber-50 px-3 py-2 text-[11px] font-semibold text-amber-900 ring-1 ring-amber-200/80"
                                >
                                    <Clock class="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-600" />
                                    <span>{{ ticketPurchaseStatus.message }}</span>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #footer-links>
                        <Link href="/bazar" class="font-extrabold text-[#D96B27] hover:underline"> Pesan Bazar Kuliner → </Link>
                    </template>
                </DigitalTicketPass>
            </div>
        </div>
        <!-- Light Modal: Ganti Kelas -->
        <Teleport to="body">
            <div
                v-if="upgradingTicket"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/55 p-0 sm:items-center sm:p-4"
                @click.self="upgradingTicket = null"
            >
                <div
                    :class="[
                        'galaksi-sheet-enter max-h-[90dvh] w-full overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[#14201E] shadow-2xl sm:rounded-3xl sm:border-t-0 sm:p-6',
                        upgradeTargetNeedsSeat ? 'max-w-5xl' : 'max-w-xl sm:max-w-md',
                    ]"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-slate-200 sm:hidden" />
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
                            class="cursor-pointer rounded-full p-1 text-[#6E7C79] hover:bg-[#F3F5F4]"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <div
                        v-if="!ticketPurchaseStatus.is_open"
                        class="mt-3 rounded-2xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-[11px] font-semibold text-amber-900"
                    >
                        {{ ticketPurchaseStatus.message }}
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
                                    ? 'bg-[#FFF7EF] ring-2 ring-[#F47B25]'
                                    : 'bg-[#FAFBF9] ring-black/[0.06] hover:bg-[#FFFBF7]',
                            ]"
                        >
                            <div>
                                <div class="text-sm font-extrabold text-[#14201E]">{{ target.to_tier_name }}</div>
                                <div class="text-[11px] text-[#60706D]">Sisa {{ target.available_quota }} kursi</div>
                            </div>
                            <div class="text-sm font-extrabold tabular-nums text-[#D96B27]">
                                {{ target.is_donation ? 'Min. ' : '' }}{{ formatTicketPrice(target.min_total) }}
                            </div>
                        </button>
                    </div>

                    <form v-if="selectedTarget" @submit.prevent="submitUpgrade" class="mt-4 space-y-3">
                        <div v-if="selectedTarget.is_donation" class="rounded-2xl bg-[#FAF8F1] p-3.5 ring-1 ring-[#EAE3CE]">
                            <label class="mb-1 block text-xs font-bold text-[#9A6E14]"
                                >Nominal Pilihan VVIP (Min. {{ formatTicketPrice(selectedTarget.min_total) }})</label
                            >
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
                                class="w-full rounded-xl border border-[#DCE3E0] bg-white px-3 py-2 text-sm font-extrabold tabular-nums text-[#14201E] outline-none focus:border-[#F47B25]"
                            />
                        </div>
                        <div v-if="upgradeTargetNeedsSeat" class="space-y-2">
                            <AuditoriumSeatPicker
                                :seat-map="liveVipSeatMap"
                                :vip1-target-count="selectedTarget.to_tier_code === 'VIP1' ? 1 : 0"
                                :vip2-target-count="selectedTarget.to_tier_code === 'VIP2' ? 1 : 0"
                                v-model:selected-seat-codes="selectedUpgradeSeats"
                                compact
                                show-refresh-button
                                :loading-refresh="refreshingSeats"
                                @refresh="refreshLiveSeats"
                            />
                            <p v-if="upgradeSeatError" class="text-xs font-semibold text-rose-600">
                                {{ upgradeSeatError }}
                            </p>
                        </div>

                        <PaymentMethodSelector
                            :mode="upgradePaymentModeOption"
                            :va-channels="vaChannels"
                            v-model:payment-method="upgradePaymentMethod"
                            v-model:payment-channel="upgradePaymentChannel"
                            :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                            :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                            :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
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
                            class="w-full cursor-pointer rounded-full bg-[#F47B25] px-4 py-3 text-sm font-extrabold text-white transition hover:bg-[#E06A18] disabled:cursor-not-allowed disabled:opacity-50"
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
        </Teleport>
        <CheckInPassModal
            :open="showCheckinModal"
            :tickets="tickets"
            :initial-ticket-id="checkinInitialTicketId"
            :initial-show-guide="checkinInitialShowGuide"
            is-parent-family
            @close="showCheckinModal = false"
        />
    </main>
</template>
