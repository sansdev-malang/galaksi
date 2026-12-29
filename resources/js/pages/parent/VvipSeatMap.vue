<script setup lang="ts">
import type { VipSeatMapPayload } from '@/components/AuditoriumSeatPicker.vue';
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import { useTicketPriceDisplay } from '@/composables/useTicketPriceDisplay';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Armchair, ArrowLeft, Crown, Lock, Sparkles, X } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface SeatItem {
    id: number;
    seat_code: string;
    seat_number: number;
    status: 'AVAILABLE' | 'HELD' | 'SOLD';
}

interface VipZoneSummary {
    quota: number;
    available: number;
    occupied: number;
}

interface Props {
    family: { id: number; parent_name: string; kk_number: string };
    vvipTier: { id: number; name: string; min_price: number; quota?: number };
    vipZones?: {
        vip1: VipZoneSummary;
        vip2: VipZoneSummary;
    };
    rows: Record<string, { LEFT: SeatItem[]; RIGHT: SeatItem[] }>;
    vipSeatMap?: VipSeatMapPayload;
    pendingPaymentCode: string | null;
    feeSettings?: { qris_fee_percent: number; fb_runner_fee: number };
}

const props = withDefaults(defineProps<Props>(), {
    vipZones: () => ({
        vip1: { quota: 240, available: 240, occupied: 0 },
        vip2: { quota: 240, available: 240, occupied: 0 },
    }),
    vipSeatMap: () => ({ vip1Rows: [], vip2Rows: [], vvipTotal: 200 }),
    feeSettings: () => ({ qris_fee_percent: 0.7, fb_runner_fee: 2000 }),
});

const orderedRows = computed(() =>
    Object.entries(props.rows)
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([rowLabel, sides]) => ({
            rowLabel,
            left: sides.LEFT ?? [],
            right: sides.RIGHT ?? [],
            totalInRow: (sides.LEFT?.length ?? 0) + (sides.RIGHT?.length ?? 0),
        })),
);

function buildComplementaryWingCounts(vvipCounts: number[], targetWingTotal: number, rowWidth = 22): number[] {
    if (targetWingTotal <= 0) {
        return vvipCounts.map(() => 0);
    }

    const maxWidth = Math.max(8, rowWidth - (rowWidth % 2));
    const maxSidePerRow = Math.max(maxWidth, vvipCounts.length > 0 ? Math.max(...vvipCounts) : maxWidth);
    const capacities = vvipCounts.map((c) => Math.max(0, maxSidePerRow - c));
    const totalWingCap = capacities.reduce((acc, v) => acc + v, 0);

    const counts: number[] = [];
    let remaining = targetWingTotal;

    if (remaining >= totalWingCap) {
        for (const cap of capacities) {
            counts.push(cap);
            remaining -= cap;
        }
        while (remaining > 0) {
            let take = Math.min(maxSidePerRow, remaining);
            if (take < remaining && remaining - take < 4 && take >= 4) {
                take -= 4 - (remaining - take);
                take -= take % 2;
            }
            counts.push(take);
            remaining -= take;
        }
        return counts;
    }

    for (let i = 0; i < capacities.length; i++) counts.push(0);
    for (let idx = capacities.length - 1; idx >= 0 && remaining > 0; idx--) {
        const take = Math.min(capacities[idx], remaining);
        counts[idx] = take;
        remaining -= take;
    }
    return counts;
}

interface ZoneSeat {
    code: string;
    num: number;
    occupied: boolean;
}

const vip1ZoneStats = computed(() => props.vipZones?.vip1 ?? { quota: 240, available: 240, occupied: 0 });
const vip2ZoneStats = computed(() => props.vipZones?.vip2 ?? { quota: 240, available: 240, occupied: 0 });

const vip1WingRows = computed(() => {
    if (props.vipSeatMap?.vip1Rows && props.vipSeatMap.vip1Rows.length > 0) {
        return props.vipSeatMap.vip1Rows.map((row) => ({
            rowLabel: row.rowLabel,
            leftSeats: row.leftSeats.map((s) => ({
                code: s.seat_code,
                num: s.seat_number,
                occupied: s.status !== 'AVAILABLE',
            })),
            rightSeats: row.rightSeats.map((s) => ({
                code: s.seat_code,
                num: s.seat_number,
                occupied: s.status !== 'AVAILABLE',
            })),
        }));
    }

    const quota = Math.max(0, vip1ZoneStats.value.quota);
    const occupied = Math.max(0, vip1ZoneStats.value.occupied);
    const leftCounts = buildComplementaryWingCounts(
        orderedRows.value.map((r) => r.left.length),
        Math.ceil(quota / 2),
    );
    const rightCounts = buildComplementaryWingCounts(
        orderedRows.value.map((r) => r.right.length),
        Math.floor(quota / 2),
    );

    let seq = 0;
    return orderedRows.value.map((r, rowIdx) => {
        const lCount = leftCounts[rowIdx] ?? 0;
        const rCount = rightCounts[rowIdx] ?? 0;
        const leftSeats: ZoneSeat[] = Array.from({ length: lCount }, (_, i) => {
            const seatIdx = seq++;
            const num = i + 1;
            return { code: `VIP1-${r.rowLabel}-L${String(num).padStart(2, '0')}`, num, occupied: seatIdx < occupied };
        });
        const rightSeats: ZoneSeat[] = Array.from({ length: rCount }, (_, i) => {
            const seatIdx = seq++;
            const num = i + 1;
            return { code: `VIP1-${r.rowLabel}-R${String(num).padStart(2, '0')}`, num, occupied: seatIdx < occupied };
        });
        return { rowLabel: r.rowLabel, leftSeats, rightSeats };
    });
});

const vip2RearRows = computed(() => {
    if (props.vipSeatMap?.vip2Rows && props.vipSeatMap.vip2Rows.length > 0) {
        return props.vipSeatMap.vip2Rows.map((row) => ({
            rowLabel: row.rowLabel,
            leftSeats: row.leftSeats.map((s) => ({
                code: s.seat_code,
                num: s.seat_number,
                occupied: s.status !== 'AVAILABLE',
            })),
            rightSeats: row.rightSeats.map((s) => ({
                code: s.seat_code,
                num: s.seat_number,
                occupied: s.status !== 'AVAILABLE',
            })),
            totalInRow: row.leftSeats.length + row.rightSeats.length,
        }));
    }

    const quota = Math.max(0, vip2ZoneStats.value.quota);
    const occupied = Math.max(0, vip2ZoneStats.value.occupied);
    if (quota === 0) return [];

    const maxAuditoriumCols = Math.max(
        32,
        ...orderedRows.value.map(
            (r, idx) =>
                Math.max(
                    r.left.length + (vip1WingRows.value[idx]?.leftSeats.length ?? 0),
                    r.right.length + (vip1WingRows.value[idx]?.rightSeats.length ?? 0),
                ) * 2,
        ),
    );

    const rowsCount = Math.max(1, Math.min(12, Math.round(quota / Math.min(44, maxAuditoriumCols))));
    const basePerRow = Math.floor(quota / rowsCount);
    const rem = quota - basePerRow * rowsCount;
    const startCharCode = (orderedRows.value[orderedRows.value.length - 1]?.rowLabel.charCodeAt(0) ?? 74) + 1;

    let seq = 0;
    return Array.from({ length: rowsCount }, (_, rowIdx) => {
        const rowTotal = basePerRow + (rowIdx < rem ? 1 : 0);
        const leftCount = Math.ceil(rowTotal / 2);
        const rightCount = Math.floor(rowTotal / 2);
        const rowLabel = String.fromCharCode(Math.min(90, startCharCode + rowIdx));

        const leftSeats: ZoneSeat[] = Array.from({ length: leftCount }, (_, i) => {
            const seatIdx = seq++;
            const num = i + 1;
            return { code: `VIP2-${rowLabel}-L${String(num).padStart(2, '0')}`, num, occupied: seatIdx < occupied };
        });
        const rightSeats: ZoneSeat[] = Array.from({ length: rightCount }, (_, i) => {
            const seatIdx = seq++;
            const num = i + 1;
            return { code: `VIP2-${rowLabel}-R${String(num).padStart(2, '0')}`, num, occupied: seatIdx < occupied };
        });

        return { rowLabel, leftSeats, rightSeats, totalInRow: rowTotal };
    });
});

function vip1SeatButtonClass(occupied: boolean): string {
    return occupied
        ? 'border-[#D4DCD9] bg-gradient-to-b from-[#ECEFED] to-[#DCE2DF] text-[#95A19D] shadow-[0_2px_0_#BFC9C5] opacity-75 cursor-default'
        : 'border-[#E6A3A3] bg-gradient-to-b from-white via-[#FDF4F4] to-[#FEE2E2] text-[#991B1B] shadow-[0_3px_0_#DFA0A0] cursor-default';
}

function vip2SeatButtonClass(occupied: boolean): string {
    return occupied
        ? 'border-[#D4DCD9] bg-gradient-to-b from-[#ECEFED] to-[#DCE2DF] text-[#95A19D] shadow-[0_2px_0_#BFC9C5] opacity-75 cursor-default'
        : 'border-[#9CC3E4] bg-gradient-to-b from-white via-[#F2F8FD] to-[#E0F2FE] text-[#155E95] shadow-[0_3px_0_#8BB8DF] cursor-default';
}

const frontAuditoriumRows = computed(() => {
    const vvipMap = new Map(orderedRows.value.map((r) => [r.rowLabel, r]));
    const vip1Map = new Map(vip1WingRows.value.map((r) => [r.rowLabel, r]));
    const labels = Array.from(new Set([...vvipMap.keys(), ...vip1Map.keys()])).sort((a, b) => a.localeCompare(b));

    return labels.map((rowLabel) => {
        const vvip = vvipMap.get(rowLabel);
        const vip1 = vip1Map.get(rowLabel);
        const vvipLeft = vvip?.left ?? [];
        const vvipRight = vvip?.right ?? [];
        const vip1Left = vip1?.leftSeats ?? [];
        const vip1Right = vip1?.rightSeats ?? [];
        return {
            rowLabel,
            vvipLeft,
            vvipRight,
            vip1Left,
            vip1Right,
            vvipTotal: vvipLeft.length + vvipRight.length,
            vip1Total: vip1Left.length + vip1Right.length,
        };
    });
});

const firstRowLabel = computed(() => orderedRows.value[0]?.rowLabel ?? 'A');
const lastRowLabel = computed(() => orderedRows.value[orderedRows.value.length - 1]?.rowLabel ?? 'F');
const vip1FirstRowLabel = computed(() => vip1WingRows.value.find((r) => r.leftSeats.length > 0 || r.rightSeats.length > 0)?.rowLabel ?? 'D');
const vip1LastRowLabel = computed(() => {
    const withSeats = vip1WingRows.value.filter((r) => r.leftSeats.length > 0 || r.rightSeats.length > 0);
    return withSeats[withSeats.length - 1]?.rowLabel ?? 'J';
});
const vip2FirstRowLabel = computed(() => vip2RearRows.value[0]?.rowLabel ?? 'K');
const vip2LastRowLabel = computed(() => vip2RearRows.value[vip2RearRows.value.length - 1]?.rowLabel ?? 'K');
const maxSeatsPerSide = computed(() => orderedRows.value.reduce((m, r) => Math.max(m, r.left.length, r.right.length), 1));
const maxCombinedWingSeatsPerSide = computed(() =>
    frontAuditoriumRows.value.reduce((m, r) => Math.max(m, r.vvipLeft.length + r.vip1Left.length, r.vvipRight.length + r.vip1Right.length), 1),
);

const wingFilter = ref<'ALL' | 'LEFT' | 'RIGHT'>('ALL');
const mobileSeatRange = ref<'1' | '2' | '3' | 'ALL'>('1');
const showMobileCheckoutSheet = ref(false);
const showMobileInfo = ref(false);
const seatTapNotice = ref<string | null>(null);
let seatTapTimer: ReturnType<typeof setTimeout> | null = null;

function handlePreviewSeatTap(label?: string) {
    seatTapNotice.value = label
        ? `${label} — Kursi VVIP ditentukan otomatis oleh panitia untuk posisi terbaik.`
        : 'Kursi VVIP ditentukan otomatis oleh panitia untuk posisi terbaik.';
    if (seatTapTimer) {
        clearTimeout(seatTapTimer);
    }
    seatTapTimer = setTimeout(() => {
        seatTapNotice.value = null;
    }, 3000);
}

const mobileRangeOptions = computed<Array<{ id: '1' | '2' | '3' | 'ALL'; label: string; min: number; max: number }>>(() => {
    const maxSeat = maxSeatsPerSide.value;
    const chunk = Math.max(1, Math.ceil(maxSeat / 3));
    const end1 = Math.min(maxSeat, chunk);
    const start2 = Math.min(maxSeat, end1 + 1);
    const end2 = Math.min(maxSeat, chunk * 2);
    const start3 = Math.min(maxSeat, end2 + 1);
    const pad = (n: number) => String(n).padStart(2, '0');

    return [
        { id: '1', label: `01–${pad(end1)}`, min: 1, max: end1 },
        { id: '2', label: `${pad(start2)}–${pad(end2)}`, min: start2, max: end2 },
        { id: '3', label: `${pad(start3)}–${pad(maxSeat)}`, min: start3, max: maxSeat },
        { id: 'ALL', label: 'Semua', min: 1, max: maxSeat },
    ];
});

function visibleSeatsForDevice(seats: SeatItem[], isDesktop = false): SeatItem[] {
    if (isDesktop || mobileSeatRange.value === 'ALL') return seats;
    const activeOpt = mobileRangeOptions.value.find((o) => o.id === mobileSeatRange.value);
    if (!activeOpt) return seats;
    return seats.filter((s) => s.seat_number >= activeOpt.min && s.seat_number <= activeOpt.max);
}

const activeMobileRangeLabel = computed(() => {
    const activeOpt = mobileRangeOptions.value.find((o) => o.id === mobileSeatRange.value);
    return activeOpt?.label ?? 'Semua';
});

const vvipMinPrice = computed(() => Math.max(100000, Number(props.vvipTier.min_price || 1000000)));
const qrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const form = useForm({
    seat_ids: [] as number[],
    donation_amount: Number(props.vvipTier.min_price || 1000000),
    payment_method: 'qris' as 'qris' | 'va',
    payment_channel: '',
});
const {
    mode: paymentModeOption,
    vaChannels,
    options: paymentOptionsConfig,
    paymentMethod,
    paymentChannel,
    serviceFee: qrisFeeAmount,
    methodBadgeLabel,
} = usePaymentMethodOptions('vvip_ticketing', () => Number(form.donation_amount || 0), qrisFeePercent);
const { isTicketPriceMasked, formatTicketPrice } = useTicketPriceDisplay();
const totalPayable = computed(() => Number(form.donation_amount || 0) + qrisFeeAmount.value);
const hasCustomNominalEdit = ref(false);
const formattedDonationAmount = computed(() => {
    if (isTicketPriceMasked.value && !hasCustomNominalEdit.value) {
        return '?K';
    }
    const val = Number(form.donation_amount || 0);
    return val > 0 ? val.toLocaleString('id-ID') : '';
});

function handleNominalInput(event: Event) {
    hasCustomNominalEdit.value = true;
    const input = event.target as HTMLInputElement;
    const raw = input.value;
    const cursorPos = input.selectionStart ?? raw.length;
    const digitsBeforeCursor = raw.slice(0, cursorPos).replace(/\D/g, '').length;

    const digitsOnly = raw.replace(/\D/g, '');
    const numericValue = digitsOnly ? Number(digitsOnly) : 0;
    form.donation_amount = numericValue;

    const formatted = numericValue > 0 ? numericValue.toLocaleString('id-ID') : '';
    input.value = formatted;

    void nextTick(() => {
        if (digitsBeforeCursor === 0) {
            input.setSelectionRange(0, 0);
            return;
        }
        let seen = 0;
        let nextCursor = formatted.length;
        for (let i = 0; i < formatted.length; i++) {
            if (/\d/.test(formatted[i])) {
                seen++;
                if (seen === digitsBeforeCursor) {
                    nextCursor = i + 1;
                    break;
                }
            }
        }
        input.setSelectionRange(nextCursor, nextCursor);
    });
}

function seatButtonClass(seat: SeatItem): string {
    if (seat.status === 'AVAILABLE') {
        return 'vvip-seat-3d border-[#94CFC0] bg-gradient-to-b from-white via-[#F6FBF9] to-[#E3F3ED] text-[#005E50] shadow-[0_4px_0_#9AC7BA,0_6px_12px_rgba(6,78,59,0.08)] cursor-default';
    }
    if (seat.status === 'HELD') {
        return 'vvip-seat-3d border-[#E8C27A] bg-gradient-to-b from-[#FEF8E2] to-[#FBE7B2] text-[#92400E] shadow-[0_3px_0_#D8AE5E] cursor-default opacity-90';
    }
    return 'vvip-seat-3d border-[#D4DCD9] bg-gradient-to-b from-[#ECEFED] to-[#DCE2DF] text-[#95A19D] shadow-[0_2px_0_#BFC9C5] cursor-default opacity-75';
}

const totalSeatsCount = computed(() => {
    let total = 0;
    let available = 0;
    Object.values(props.rows).forEach((r) => {
        [...r.LEFT, ...r.RIGHT].forEach((s) => {
            total++;
            if (s.status === 'AVAILABLE') available++;
        });
    });
    return { total, available };
});

const wingSeatCounts = computed(() => {
    let leftAvailable = 0;
    let rightAvailable = 0;
    let leftTotal = 0;
    let rightTotal = 0;
    Object.values(props.rows).forEach((r) => {
        r.LEFT.forEach((s) => {
            leftTotal++;
            if (s.status === 'AVAILABLE') leftAvailable++;
        });
        r.RIGHT.forEach((s) => {
            rightTotal++;
            if (s.status === 'AVAILABLE') rightAvailable++;
        });
    });
    return { leftAvailable, rightAvailable, leftTotal, rightTotal };
});

function submitHold() {
    if (props.pendingPaymentCode || Number(form.donation_amount || 0) < vvipMinPrice.value) return;
    form.seat_ids = [];
    form.payment_method = paymentMethod.value;
    form.payment_channel = paymentMethod.value === 'va' ? paymentChannel.value : '';
    form.post('/parent/vvip/hold');
}
</script>

<template>
    <Head title="Cinema Seat Map Kursi VVIP — GALAKSI 2027" />

    <main class="relative z-10 mx-auto w-full max-w-xl space-y-3.5 px-4 pb-44 pt-3.5 lg:max-w-[1640px] lg:space-y-6 lg:px-6 lg:pb-16 lg:pt-8 xl:px-8">
        <!-- Back & Availability Pill Bar -->
        <div class="flex items-center justify-between gap-2.5">
            <Link
                href="/parent/dashboard"
                class="shadow-2xs hidden items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#2E3C39] ring-1 ring-black/[0.06] transition hover:text-[#D96B27] lg:inline-flex"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Kembali ke Portal Wali Murid</span>
            </Link>

            <div
                class="inline-flex w-full items-center justify-between gap-2 rounded-2xl bg-[#FFF7EF] px-4 py-2 text-xs font-extrabold text-[#9A4E16] ring-1 ring-[#F47B25]/20 lg:w-auto lg:justify-center lg:rounded-full"
            >
                <span class="inline-flex items-center gap-1.5">
                    <Crown class="h-3.5 w-3.5 text-[#F47B25]" />
                    <span>{{ totalSeatsCount.available }} / {{ totalSeatsCount.total }} Kursi VVIP Tersedia</span>
                </span>
                <span class="rounded-full bg-white/90 px-2 py-0.5 text-[10px] font-bold text-[#D96B27] ring-1 ring-[#F47B25]/20 lg:hidden">
                    Hold 10m
                </span>
            </div>
        </div>

        <!-- Compact Heading, Legend & Wing Filter Card -->
        <div
            class="flex flex-col justify-between gap-3.5 rounded-3xl bg-white p-4 shadow-[0_14px_40px_rgba(16,42,35,0.05)] ring-1 ring-black/[0.06] sm:p-6 lg:flex-row lg:items-center lg:gap-4"
        >
            <div class="min-w-0">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <span class="block truncate text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]"> Graha Cakrawala UM </span>
                        <h1 class="text-galaksi-gold mt-0.5 truncate text-xl font-extrabold tracking-tight sm:text-2xl lg:text-3xl">
                            Denah Auditorium VVIP &amp; VIP
                        </h1>
                    </div>
                    <button
                        type="button"
                        @click="showMobileInfo = !showMobileInfo"
                        class="shrink-0 cursor-pointer rounded-full bg-[#FFF7EF] px-2.5 py-1 text-[10.5px] font-bold text-[#D96B27] ring-1 ring-[#F47B25]/25 lg:hidden"
                    >
                        {{ showMobileInfo ? 'Tutup Info' : 'Info Paket' }}
                    </button>
                </div>
                <p :class="['mt-1 max-w-2xl text-[11.5px] leading-relaxed text-[#546460] sm:text-xs', showMobileInfo ? 'block' : 'hidden lg:block']">
                    Zona VVIP berbentuk
                    <strong class="text-[#005E50]"
                        >segitiga terbalik ({{ totalSeatsCount.total }} kursi · Baris {{ firstRowLabel }}–{{ lastRowLabel }})</strong
                    >
                    diapit <strong class="text-[#991B1B]">Sayap VIP 1 ({{ vip1ZoneStats.quota }} kursi)</strong> di kiri-kanan &amp;
                    <strong class="text-[#155E95]">VIP 2 ({{ vip2ZoneStats.quota }} kursi)</strong> di belakang. Paket VVIP min.
                    <strong class="text-[#9A6E14]">{{ formatTicketPrice(vvipMinPrice) }}</strong> (2 tiket + 2× Voucher Bazar Rp 25rb), kursi
                    ditentukan panitia.
                </p>
            </div>

            <!-- Legend + Wing Filter -->
            <div class="flex shrink-0 flex-col items-stretch gap-2.5 lg:items-end">
                <div
                    class="flex flex-wrap items-center justify-center gap-2.5 rounded-2xl bg-[#FAFBF9] px-3 py-2 text-[10px] font-bold text-[#3F514E] ring-1 ring-black/[0.05] sm:text-[11px] lg:justify-end lg:gap-3.5 lg:bg-transparent lg:p-0 lg:ring-0"
                >
                    <span class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#94CFC0] bg-[#E3F3ED] shadow-[0_2px_0_#9AC7BA]" />
                        <span>VVIP Tersedia</span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#D4DCD9] bg-[#DCE2DF] shadow-[0_2px_0_#BFC9C5]" />
                        <span>Terisi</span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded border border-[#E6A3A3] bg-[#FEE2E2]" />
                        <span>Sayap VIP 1</span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded border border-[#9CC3E4] bg-[#E0F2FE]" />
                        <span>Belakang VIP 2</span>
                    </span>
                </div>

                <div
                    class="grid w-full grid-cols-3 gap-1 rounded-2xl bg-[#F2F5F4] p-1 text-[11px] font-extrabold ring-1 ring-black/[0.04] lg:inline-flex lg:w-auto lg:rounded-full lg:text-xs lg:font-bold"
                >
                    <button
                        type="button"
                        @click="wingFilter = 'ALL'"
                        :class="[
                            'h-9 cursor-pointer whitespace-nowrap rounded-xl px-2 transition lg:h-auto lg:rounded-full lg:px-3.5 lg:py-1.5',
                            wingFilter === 'ALL' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Semua ({{ totalSeatsCount.available }})
                    </button>
                    <button
                        type="button"
                        @click="wingFilter = 'LEFT'"
                        :class="[
                            'h-9 cursor-pointer whitespace-nowrap rounded-xl px-2 transition lg:h-auto lg:rounded-full lg:px-3.5 lg:py-1.5',
                            wingFilter === 'LEFT' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Kiri ({{ wingSeatCounts.leftAvailable }})
                    </button>
                    <button
                        type="button"
                        @click="wingFilter = 'RIGHT'"
                        :class="[
                            'h-9 cursor-pointer whitespace-nowrap rounded-xl px-2 transition lg:h-auto lg:rounded-full lg:px-3.5 lg:py-1.5',
                            wingFilter === 'RIGHT' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Kanan ({{ wingSeatCounts.rightAvailable }})
                    </button>
                </div>
            </div>
        </div>

        <div
            v-if="pendingPaymentCode"
            class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-[#FFFBF0] p-4 text-xs ring-1 ring-[#EAD8A6] sm:p-5"
        >
            <span class="font-bold text-[#9A4E16]">Anda memiliki pesanan Paket Tiket VVIP yang sedang menunggu pembayaran.</span>
            <Link
                :href="`/payments/${pendingPaymentCode}`"
                class="rounded-full bg-[#F47B25] px-5 py-2.5 font-extrabold text-white hover:bg-[#E06A18]"
            >
                Bayar Paket VVIP Sekarang →
            </Link>
        </div>

        <!-- 3D Auditorium Perspective Stage & Deck Container -->
        <section
            class="relative overflow-hidden rounded-3xl border border-[#064E3B]/15 bg-gradient-to-b from-[#072B22] via-[#0C3F32] to-[#F3F6F4] p-4 shadow-[0_24px_60px_rgba(6,78,59,0.14)] sm:p-6"
        >
            <!-- Ambient Stage Spotlight Glow -->
            <div
                class="pointer-events-none absolute inset-x-0 top-0 h-44 bg-[radial-gradient(ellipse_at_top,rgba(242,194,78,0.28),transparent_72%)]"
            />
            <div
                class="pointer-events-none absolute left-1/2 top-12 h-32 w-[85%] -translate-x-1/2 bg-[radial-gradient(ellipse_at_top,rgba(0,180,145,0.20),transparent_75%)]"
            />

            <!-- 3D Theater Stage -->
            <div class="relative mx-auto max-w-3xl [perspective:900px]">
                <div
                    class="mx-auto rounded-2xl border border-[#F2C24E]/35 bg-gradient-to-b from-[#064E3B] via-[#033A2C] to-[#02241B] px-4 py-3 text-center shadow-[0_14px_30px_rgba(0,0,0,0.45)] [transform:rotateX(24deg)] sm:px-8 sm:py-4"
                >
                    <div class="text-[9.5px] font-extrabold uppercase tracking-[0.28em] text-[#F2C24E]/80">Area Penampil</div>
                    <div class="mt-0.5 text-xs font-extrabold uppercase tracking-[0.22em] text-[#F2C24E] sm:text-sm">PANGGUNG UTAMA GALAKSI 2027</div>
                </div>
                <div class="mx-auto h-2 w-[86%] rounded-b-xl bg-gradient-to-r from-transparent via-[#D4A024]/70 to-transparent blur-[1px]" />
                <p class="mt-2 text-center text-[11px] font-semibold text-emerald-100/90">
                    Segitiga Terbalik VVIP ({{ totalSeatsCount.total }} Kursi · Baris {{ firstRowLabel }} paling lebar hingga Baris {{ lastRowLabel }}
                    paling mengerucut) · Sayap VIP 1 &amp; Belakang VIP 2
                </p>
            </div>

            <!-- Mobile Seat Block Zoom Switcher (< lg, when Kiri/Kanan selected) -->
            <div
                v-if="wingFilter !== 'ALL'"
                class="mt-3.5 flex items-center justify-between gap-2 rounded-2xl bg-white/95 p-1.5 shadow-sm ring-1 ring-black/[0.06] lg:hidden"
            >
                <span class="pl-2 text-[10.5px] font-extrabold uppercase tracking-wider text-[#9A4E16]">Nomor:</span>
                <div class="grid flex-1 grid-cols-4 gap-1">
                    <button
                        v-for="opt in mobileRangeOptions"
                        :key="opt.id"
                        type="button"
                        @click="mobileSeatRange = opt.id"
                        :class="[
                            'h-7 cursor-pointer rounded-xl text-[10.5px] font-extrabold transition',
                            mobileSeatRange === opt.id ? 'bg-[#F47B25] text-white' : 'bg-[#F2F5F4] text-[#546460]',
                        ]"
                    >
                        {{ opt.label }}
                    </button>
                </div>
            </div>

            <!-- Desktop Inverted Triangle VVIP + Flanking VIP 1 Wings + Rear VIP 2 (>= lg) -->
            <div class="relative mt-5 hidden lg:block">
                <!-- Unified Full Auditorium Inverted Triangle when ALL -->
                <div
                    v-if="wingFilter === 'ALL'"
                    class="rounded-3xl bg-white/95 p-4 shadow-[0_20px_50px_rgba(6,78,59,0.12)] ring-1 ring-black/[0.06] xl:p-5"
                >
                    <div class="mb-4 flex items-center justify-between border-b border-[#EEF1EF] pb-3 text-xs">
                        <div class="flex items-center gap-2 font-extrabold text-[#9F1239]">
                            <span class="h-3 w-3 rounded border border-rose-300 bg-rose-100" />
                            <span
                                >VIP 1 · Baris {{ vip1FirstRowLabel }}–{{ vip1LastRowLabel }} ({{ vip1ZoneStats.available }}/{{
                                    vip1ZoneStats.quota
                                }})</span
                            >
                        </div>
                        <span class="rounded-full bg-[#FAF6EC] px-3.5 py-1 text-[10.5px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                            Zona VVIP Segitiga Terbalik ({{ totalSeatsCount.total }} Kursi · Baris {{ firstRowLabel }}–{{ lastRowLabel }}) · Lorong
                            Tengah
                        </span>
                        <div class="flex items-center gap-2 font-extrabold text-[#9F1239]">
                            <span
                                >VIP 1 · Baris {{ vip1FirstRowLabel }}–{{ vip1LastRowLabel }} ({{ vip1ZoneStats.available }}/{{
                                    vip1ZoneStats.quota
                                }})</span
                            >
                            <span class="h-3 w-3 rounded border border-rose-300 bg-rose-100" />
                        </div>
                    </div>

                    <!-- Unified Front Block: Rows A..F (VVIP + VIP1 wings) & Rows G..J (Full VIP 1) -->
                    <div class="overflow-x-auto pb-1">
                        <div :class="[maxCombinedWingSeatsPerSide > 22 ? 'min-w-max' : 'min-w-[1040px]', 'mx-auto space-y-1.5']">
                            <div
                                v-for="(item, idx) in frontAuditoriumRows"
                                :key="`DESK-TRI-${item.rowLabel}`"
                                class="flex items-stretch justify-center gap-1.5"
                            >
                                <!-- Left Half: VIP 1 Wing (outside) + VVIP Seats (center aisle) -->
                                <div class="flex flex-1 items-stretch justify-end gap-1.5">
                                    <div
                                        v-if="item.vip1Left.length > 0"
                                        :class="[
                                            'flex items-center justify-end gap-[2.5px] border border-rose-200/80 bg-gradient-to-r from-[#FFF1F2] to-[#FFE4E6]/85 px-2 py-1',
                                            item.vvipLeft.length === 0 ? 'flex-1' : 'shrink-0',
                                            idx === 0 ? 'rounded-tl-xl' : '',
                                            idx === frontAuditoriumRows.length - 1 ? 'rounded-bl-xl' : '',
                                        ]"
                                    >
                                        <button
                                            v-for="v1Seat in item.vip1Left"
                                            :key="v1Seat.code"
                                            type="button"
                                            disabled
                                            :aria-label="v1Seat.code"
                                            :title="v1Seat.code"
                                            :class="[
                                                'flex h-7 w-[22px] items-center justify-center rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10px] font-extrabold tabular-nums xl:h-[30px] xl:w-[24px] xl:text-[10.5px] 2xl:w-[26px] 2xl:text-[11px]',
                                                vip1SeatButtonClass(v1Seat.occupied),
                                            ]"
                                        >
                                            {{ v1Seat.num }}
                                        </button>
                                    </div>

                                    <div
                                        v-if="item.vvipLeft.length > 0"
                                        :class="[
                                            'flex items-center justify-end gap-[2.5px] rounded-l-lg border border-r-0 border-[#007B69]/20 bg-[#F6FBF9] px-1.5 py-1',
                                            item.vip1Left.length === 0 ? 'flex-1' : 'shrink-0',
                                        ]"
                                    >
                                        <button
                                            v-for="seat in item.vvipLeft"
                                            :key="seat.id"
                                            type="button"
                                            disabled
                                            :aria-label="seat.seat_code"
                                            :title="seat.seat_code"
                                            :class="[
                                                'flex h-7 w-[22px] items-center justify-center rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10px] font-extrabold tabular-nums xl:h-[30px] xl:w-[24px] xl:text-[10.5px] 2xl:w-[26px] 2xl:text-[11px]',
                                                seatButtonClass(seat),
                                            ]"
                                        >
                                            {{ seat.seat_number }}
                                        </button>
                                    </div>
                                </div>

                                <!-- Center Gold Aisle with Row Badge -->
                                <div
                                    class="flex w-9 shrink-0 items-center justify-center rounded-md border border-[#EAD8A6] bg-gradient-to-b from-[#FAF3DF] to-[#F3E5BE] text-[11px] font-black text-[#9A6E14] shadow-inner xl:w-10"
                                    :title="`Baris ${item.rowLabel} (${item.vvipTotal} VVIP + ${item.vip1Total} VIP 1)`"
                                >
                                    {{ item.rowLabel }}
                                </div>

                                <!-- Right Half: VVIP Seats (center aisle) + VIP 1 Wing (outside) -->
                                <div class="flex flex-1 items-stretch justify-start gap-1.5">
                                    <div
                                        v-if="item.vvipRight.length > 0"
                                        :class="[
                                            'flex items-center justify-start gap-[2.5px] rounded-r-lg border border-l-0 border-[#007B69]/20 bg-[#F6FBF9] px-1.5 py-1',
                                            item.vip1Right.length === 0 ? 'flex-1' : 'shrink-0',
                                        ]"
                                    >
                                        <button
                                            v-for="seat in item.vvipRight"
                                            :key="seat.id"
                                            type="button"
                                            disabled
                                            :aria-label="seat.seat_code"
                                            :title="seat.seat_code"
                                            :class="[
                                                'flex h-7 w-[22px] items-center justify-center rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10px] font-extrabold tabular-nums xl:h-[30px] xl:w-[24px] xl:text-[10.5px] 2xl:w-[26px] 2xl:text-[11px]',
                                                seatButtonClass(seat),
                                            ]"
                                        >
                                            {{ seat.seat_number }}
                                        </button>
                                    </div>

                                    <div
                                        v-if="item.vip1Right.length > 0"
                                        :class="[
                                            'flex items-center justify-start gap-[2.5px] border border-rose-200/80 bg-gradient-to-l from-[#FFF1F2] to-[#FFE4E6]/85 px-2 py-1',
                                            item.vvipRight.length === 0 ? 'flex-1' : 'shrink-0',
                                            idx === 0 ? 'rounded-tr-xl' : '',
                                            idx === frontAuditoriumRows.length - 1 ? 'rounded-br-xl' : '',
                                        ]"
                                    >
                                        <button
                                            v-for="v1Seat in item.vip1Right"
                                            :key="v1Seat.code"
                                            type="button"
                                            disabled
                                            :aria-label="v1Seat.code"
                                            :title="v1Seat.code"
                                            :class="[
                                                'flex h-7 w-[22px] items-center justify-center rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10px] font-extrabold tabular-nums xl:h-[30px] xl:w-[24px] xl:text-[10.5px] 2xl:w-[26px] 2xl:text-[11px]',
                                                vip1SeatButtonClass(v1Seat.occupied),
                                            ]"
                                        >
                                            {{ v1Seat.num }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Rear Zone Directly Behind VVIP & VIP 1 Wings: VIP 2 Seats -->
                        <div
                            v-if="vip2RearRows.length > 0"
                            :class="[
                                maxCombinedWingSeatsPerSide > 22 ? 'min-w-max' : 'min-w-[1040px]',
                                'mx-auto mt-3 rounded-2xl border border-[#93C5FD] bg-gradient-to-b from-[#F0F9FF] via-[#E6F4FE] to-[#DBEAFE]/80 p-3.5 text-[#0F4C81]',
                            ]"
                        >
                            <div class="mb-2.5 flex items-center justify-between px-1 text-xs">
                                <div class="flex items-center gap-2 font-extrabold">
                                    <span class="rounded-lg bg-white px-2.5 py-0.5 text-[10.5px] font-black text-[#1D70B8] ring-1 ring-sky-200">
                                        VIP 2
                                    </span>
                                    <span
                                        >Zona VIP 2 — Baris Belakang ({{ vip2ZoneStats.quota }} Kursi · Baris {{ vip2FirstRowLabel }}–{{
                                            vip2LastRowLabel
                                        }})</span
                                    >
                                </div>
                                <span class="rounded-full bg-white/90 px-3 py-0.5 text-[10.5px] font-extrabold text-[#1D70B8] ring-1 ring-sky-200">
                                    {{ vip2ZoneStats.available }} / {{ vip2ZoneStats.quota }} Tersedia
                                </span>
                            </div>

                            <div class="space-y-1.5">
                                <div
                                    v-for="v2Row in vip2RearRows"
                                    :key="`DESK-VIP2-${v2Row.rowLabel}`"
                                    class="flex items-center justify-center gap-1.5"
                                >
                                    <div class="flex flex-1 items-center justify-end gap-[2.5px]">
                                        <button
                                            v-for="v2Seat in v2Row.leftSeats"
                                            :key="v2Seat.code"
                                            type="button"
                                            disabled
                                            :aria-label="v2Seat.code"
                                            :title="v2Seat.code"
                                            :class="[
                                                'flex h-7 w-[22px] items-center justify-center rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10px] font-extrabold tabular-nums xl:h-[30px] xl:w-[24px] xl:text-[10.5px] 2xl:w-[26px] 2xl:text-[11px]',
                                                vip2SeatButtonClass(v2Seat.occupied),
                                            ]"
                                        >
                                            {{ v2Seat.num }}
                                        </button>
                                    </div>

                                    <div
                                        class="flex w-9 shrink-0 items-center justify-center rounded-md border border-[#93C5FD] bg-white/90 py-1 text-[11px] font-black text-[#1D70B8] xl:w-10"
                                        :title="`Baris ${v2Row.rowLabel} (${v2Row.totalInRow} kursi VIP 2)`"
                                    >
                                        {{ v2Row.rowLabel }}
                                    </div>

                                    <div class="flex flex-1 items-center justify-start gap-[2.5px]">
                                        <button
                                            v-for="v2Seat in v2Row.rightSeats"
                                            :key="v2Seat.code"
                                            type="button"
                                            disabled
                                            :aria-label="v2Seat.code"
                                            :title="v2Seat.code"
                                            :class="[
                                                'flex h-7 w-[22px] items-center justify-center rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10px] font-extrabold tabular-nums xl:h-[30px] xl:w-[24px] xl:text-[10.5px] 2xl:w-[26px] 2xl:text-[11px]',
                                                vip2SeatButtonClass(v2Seat.occupied),
                                            ]"
                                        >
                                            {{ v2Seat.num }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Single Wing Full Zoom on Desktop (LEFT or RIGHT) -->
                <div v-else class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_50px_rgba(6,78,59,0.12)] ring-1 ring-black/[0.06]">
                    <div class="mb-4 flex items-center justify-between border-b border-[#EEF1EF] pb-3">
                        <div class="flex items-center gap-2">
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                                <Armchair class="h-4 w-4" />
                            </span>
                            <div>
                                <h2 class="text-sm font-extrabold text-[#14201E]">
                                    {{
                                        wingFilter === 'LEFT'
                                            ? `Sektor Kiri VVIP Segitiga Terbalik (Baris ${firstRowLabel}–${lastRowLabel} · ${wingSeatCounts.leftTotal} Kursi)`
                                            : `Sektor Kanan VVIP Segitiga Terbalik (Baris ${firstRowLabel}–${lastRowLabel} · ${wingSeatCounts.rightTotal} Kursi)`
                                    }}
                                </h2>
                                <p class="text-[11px] text-[#60706D]">
                                    {{
                                        wingFilter === 'LEFT'
                                            ? 'Diapit Sayap Kiri VIP 1 di sebelah luar · Lorong tengah VVIP di sebelah kanan'
                                            : 'Lorong tengah VVIP di sebelah kiri · Diapit Sayap Kanan VIP 1 di sebelah luar'
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div
                            v-for="item in frontAuditoriumRows"
                            :key="`DESK-ONE-${item.rowLabel}`"
                            :class="['flex items-stretch gap-2', wingFilter === 'LEFT' ? 'justify-end' : 'justify-start']"
                        >
                            <div
                                v-if="wingFilter === 'LEFT' && item.vip1Left.length > 0"
                                :class="[
                                    'flex items-center justify-end gap-1 rounded-xl border border-rose-200 bg-rose-50/80 px-2.5 py-1.5',
                                    item.vvipLeft.length === 0 ? 'flex-1' : '',
                                ]"
                            >
                                <span
                                    v-if="item.vvipLeft.length === 0"
                                    class="mr-1 rounded-lg bg-white px-2 py-0.5 text-[10.5px] font-extrabold text-[#9F1239] ring-1 ring-rose-200"
                                >
                                    {{ item.rowLabel }} ({{ item.vip1Left.length }})
                                </span>
                                <button
                                    v-for="v1Seat in item.vip1Left"
                                    :key="`d1l-${v1Seat.code}`"
                                    type="button"
                                    disabled
                                    :title="v1Seat.code"
                                    :class="[
                                        'flex h-8 w-[26px] items-center justify-center rounded-b-md rounded-t-lg border border-t-[3px] text-[10.5px] font-extrabold tabular-nums',
                                        vip1SeatButtonClass(v1Seat.occupied),
                                    ]"
                                >
                                    {{ v1Seat.num }}
                                </button>
                            </div>

                            <div
                                v-if="(wingFilter === 'LEFT' ? item.vvipLeft : item.vvipRight).length > 0"
                                :class="[
                                    'flex items-center gap-1 rounded-2xl border border-[#007B69]/15 bg-[#F6FBF9] px-2.5 py-1.5',
                                    wingFilter === 'LEFT' ? 'justify-end' : 'justify-start',
                                    (wingFilter === 'LEFT' ? item.vip1Left : item.vip1Right).length === 0 ? 'flex-1' : '',
                                ]"
                            >
                                <span
                                    class="mr-1 rounded-lg bg-[#FAF6EC] px-2 py-0.5 text-[10.5px] font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8]"
                                >
                                    {{ item.rowLabel }} ({{ (wingFilter === 'LEFT' ? item.vvipLeft : item.vvipRight).length }})
                                </span>
                                <button
                                    v-for="seat in wingFilter === 'LEFT' ? item.vvipLeft : item.vvipRight"
                                    :key="seat.id"
                                    type="button"
                                    disabled
                                    :aria-label="seat.seat_code"
                                    :class="[
                                        'flex h-8 w-[26px] items-center justify-center rounded-b-md rounded-t-lg border border-t-[3px] text-[10.5px] font-extrabold tabular-nums transition-all',
                                        seatButtonClass(seat),
                                    ]"
                                >
                                    {{ seat.seat_number }}
                                </button>
                            </div>

                            <div
                                v-if="wingFilter === 'RIGHT' && item.vip1Right.length > 0"
                                :class="[
                                    'flex items-center justify-start gap-1 rounded-xl border border-rose-200 bg-rose-50/80 px-2.5 py-1.5',
                                    item.vvipRight.length === 0 ? 'flex-1' : '',
                                ]"
                            >
                                <span
                                    v-if="item.vvipRight.length === 0"
                                    class="mr-1 rounded-lg bg-white px-2 py-0.5 text-[10.5px] font-extrabold text-[#9F1239] ring-1 ring-rose-200"
                                >
                                    {{ item.rowLabel }} ({{ item.vip1Right.length }})
                                </span>
                                <button
                                    v-for="v1Seat in item.vip1Right"
                                    :key="`d1r-${v1Seat.code}`"
                                    type="button"
                                    disabled
                                    :title="v1Seat.code"
                                    :class="[
                                        'flex h-8 w-[26px] items-center justify-center rounded-b-md rounded-t-lg border border-t-[3px] text-[10.5px] font-extrabold tabular-nums',
                                        vip1SeatButtonClass(v1Seat.occupied),
                                    ]"
                                >
                                    {{ v1Seat.num }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="vip2RearRows.length > 0" class="mt-3 rounded-2xl border border-[#93C5FD] bg-[#EFF6FF] p-3">
                        <div class="mb-2 text-center text-xs font-extrabold text-[#0F4C81]">
                            ZONA VIP 2 — Baris Belakang ({{ wingFilter === 'LEFT' ? 'Sisi Kiri' : 'Sisi Kanan' }})
                        </div>
                        <div class="space-y-1">
                            <div
                                v-for="v2Row in vip2RearRows"
                                :key="`DESK-ONE-V2-${v2Row.rowLabel}`"
                                :class="['flex items-center gap-1', wingFilter === 'LEFT' ? 'justify-end' : 'justify-start']"
                            >
                                <span class="mr-1 rounded bg-white px-2 py-0.5 text-[10px] font-extrabold text-[#1D70B8] ring-1 ring-sky-200">
                                    {{ v2Row.rowLabel }}
                                </span>
                                <button
                                    v-for="v2Seat in wingFilter === 'LEFT' ? v2Row.leftSeats : v2Row.rightSeats"
                                    :key="`do-v2-${v2Seat.code}`"
                                    type="button"
                                    disabled
                                    :title="v2Seat.code"
                                    :class="[
                                        'flex h-8 w-[26px] items-center justify-center rounded-b-md rounded-t-lg border border-t-[3px] text-[10.5px] font-extrabold tabular-nums',
                                        vip2SeatButtonClass(v2Seat.occupied),
                                    ]"
                                >
                                    {{ v2Seat.num }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mobile Inverted Triangle Auditorium View (< lg) -->
            <div class="relative mt-3.5 space-y-3.5 lg:hidden">
                <!-- Tap Feedback Toast for Read-only Seats -->
                <div
                    v-if="seatTapNotice"
                    class="rounded-2xl border border-[#D4A024]/45 bg-[#FDF9EE] px-3.5 py-2 text-center text-[11px] font-bold text-[#9A6E14] shadow-sm"
                >
                    {{ seatTapNotice }}
                </div>

                <!-- Full Inverted Triangle Overview on Mobile (when ALL) -->
                <div v-if="wingFilter === 'ALL'" class="rounded-3xl bg-white/95 p-3.5 shadow-md ring-1 ring-black/[0.06]">
                    <div class="mb-1.5 flex items-center justify-between border-b border-[#EEF1EF] pb-2 text-[10.5px] font-extrabold">
                        <span class="text-[#991B1B]">VIP 1 ({{ vip1ZoneStats.quota }})</span>
                        <span class="text-[#9A6E14]">VVIP ({{ totalSeatsCount.total }})</span>
                        <span class="text-[#155E95]">VIP 2 ({{ vip2ZoneStats.quota }})</span>
                    </div>
                    <p class="mb-2 text-center text-[10px] font-semibold text-[#60706D]">
                        Peta keseluruhan · Geser ke samping atau pilih <strong class="text-[#006858]">Kiri / Kanan</strong> untuk ukuran penuh
                    </p>

                    <div class="overflow-x-auto pb-1.5">
                        <div class="mx-auto w-max min-w-full px-0.5">
                            <div class="space-y-1">
                                <div
                                    v-for="item in frontAuditoriumRows"
                                    :key="`MOB-TRI-${item.rowLabel}`"
                                    class="flex items-stretch justify-center gap-1"
                                >
                                    <!-- Left Half: VIP 1 + VVIP -->
                                    <div class="flex flex-1 items-stretch justify-end gap-1">
                                        <div
                                            v-if="item.vip1Left.length > 0"
                                            :class="[
                                                'flex items-center justify-end gap-[2px] rounded-l bg-[#FDF4F4] px-1 py-0.5',
                                                item.vvipLeft.length === 0 ? 'flex-1' : 'shrink-0',
                                            ]"
                                        >
                                            <span
                                                v-for="v1Seat in item.vip1Left"
                                                :key="`m1l-${v1Seat.code}`"
                                                @click="handlePreviewSeatTap(v1Seat.code)"
                                                :class="[
                                                    'flex h-5 w-[17px] items-center justify-center rounded-[3px] border border-t-2 text-[8.5px] font-extrabold tabular-nums',
                                                    vip1SeatButtonClass(v1Seat.occupied),
                                                ]"
                                            >
                                                {{ v1Seat.num }}
                                            </span>
                                        </div>

                                        <div
                                            v-if="item.vvipLeft.length > 0"
                                            :class="[
                                                'flex items-center justify-end gap-[2px] bg-[#F3FAF8] px-1 py-0.5',
                                                item.vip1Left.length === 0 ? 'flex-1' : 'shrink-0',
                                            ]"
                                        >
                                            <span
                                                v-for="seat in item.vvipLeft"
                                                :key="`ml-${seat.id}`"
                                                @click="handlePreviewSeatTap(seat.seat_code)"
                                                :class="[
                                                    'flex h-5 w-[17px] items-center justify-center rounded-[3px] border border-t-2 text-[8.5px] font-extrabold tabular-nums',
                                                    seatButtonClass(seat),
                                                ]"
                                            >
                                                {{ seat.seat_number }}
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Center Row Badge -->
                                    <div
                                        class="flex w-6 shrink-0 items-center justify-center rounded bg-[#FAF3DF] text-[9.5px] font-black text-[#9A6E14] ring-1 ring-[#EAD8A6]"
                                    >
                                        {{ item.rowLabel }}
                                    </div>

                                    <!-- Right Half: VVIP + VIP 1 -->
                                    <div class="flex flex-1 items-stretch justify-start gap-1">
                                        <div
                                            v-if="item.vvipRight.length > 0"
                                            :class="[
                                                'flex items-center justify-start gap-[2px] bg-[#F3FAF8] px-1 py-0.5',
                                                item.vip1Right.length === 0 ? 'flex-1' : 'shrink-0',
                                            ]"
                                        >
                                            <span
                                                v-for="seat in item.vvipRight"
                                                :key="`mr-${seat.id}`"
                                                @click="handlePreviewSeatTap(seat.seat_code)"
                                                :class="[
                                                    'flex h-5 w-[17px] items-center justify-center rounded-[3px] border border-t-2 text-[8.5px] font-extrabold tabular-nums',
                                                    seatButtonClass(seat),
                                                ]"
                                            >
                                                {{ seat.seat_number }}
                                            </span>
                                        </div>

                                        <div
                                            v-if="item.vip1Right.length > 0"
                                            :class="[
                                                'flex items-center justify-start gap-[2px] rounded-r bg-[#FDF4F4] px-1 py-0.5',
                                                item.vvipRight.length === 0 ? 'flex-1' : 'shrink-0',
                                            ]"
                                        >
                                            <span
                                                v-for="v1Seat in item.vip1Right"
                                                :key="`m1r-${v1Seat.code}`"
                                                @click="handlePreviewSeatTap(v1Seat.code)"
                                                :class="[
                                                    'flex h-5 w-[17px] items-center justify-center rounded-[3px] border border-t-2 text-[8.5px] font-extrabold tabular-nums',
                                                    vip1SeatButtonClass(v1Seat.occupied),
                                                ]"
                                            >
                                                {{ v1Seat.num }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Mobile VIP 2 Rear Seats -->
                            <div v-if="vip2RearRows.length > 0" class="mt-2.5 w-full rounded-xl border border-[#155E95]/25 bg-[#F2F8FD] p-2.5">
                                <div class="mb-1.5 text-center text-[10px] font-extrabold text-[#155E95]">
                                    ZONA VIP 2 ({{ vip2ZoneStats.quota }} Kursi · Baris {{ vip2FirstRowLabel }}–{{ vip2LastRowLabel }})
                                </div>
                                <div class="space-y-1">
                                    <div
                                        v-for="v2Row in vip2RearRows"
                                        :key="`MOB-V2-${v2Row.rowLabel}`"
                                        class="flex items-center justify-center gap-1"
                                    >
                                        <div class="flex flex-1 items-center justify-end gap-[2px]">
                                            <span
                                                v-for="v2Seat in v2Row.leftSeats"
                                                :key="`m2l-${v2Seat.code}`"
                                                @click="handlePreviewSeatTap(v2Seat.code)"
                                                :class="[
                                                    'flex h-5 w-[17px] items-center justify-center rounded-[3px] border border-t-2 text-[8.5px] font-extrabold tabular-nums',
                                                    vip2SeatButtonClass(v2Seat.occupied),
                                                ]"
                                            >
                                                {{ v2Seat.num }}
                                            </span>
                                        </div>
                                        <div class="flex w-6 shrink-0 items-center justify-center text-[9.5px] font-black text-[#155E95]">
                                            {{ v2Row.rowLabel }}
                                        </div>
                                        <div class="flex flex-1 items-center justify-start gap-[2px]">
                                            <span
                                                v-for="v2Seat in v2Row.rightSeats"
                                                :key="`m2r-${v2Seat.code}`"
                                                @click="handlePreviewSeatTap(v2Seat.code)"
                                                :class="[
                                                    'flex h-5 w-[17px] items-center justify-center rounded-[3px] border border-t-2 text-[8.5px] font-extrabold tabular-nums',
                                                    vip2SeatButtonClass(v2Seat.occupied),
                                                ]"
                                            >
                                                {{ v2Seat.num }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Left Wing Detail Card (when wingFilter === LEFT) -->
                <div v-if="wingFilter === 'LEFT'" class="rounded-3xl bg-white/95 p-4 shadow-md ring-1 ring-black/[0.06]">
                    <div class="mb-3 flex items-center justify-between gap-2 border-b border-[#EEF1EF] pb-2.5">
                        <div class="flex min-w-0 items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                                <Armchair class="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <h2 class="truncate text-xs font-extrabold text-[#14201E]">
                                    Sayap Kiri VVIP (Baris {{ firstRowLabel }}–{{ lastRowLabel }} · {{ wingSeatCounts.leftTotal }} Kursi)
                                </h2>
                                <p class="truncate text-[10.5px] text-[#60706D]">
                                    {{
                                        mobileSeatRange === 'ALL'
                                            ? `Geser ke samping untuk kursi 01–${maxSeatsPerSide}`
                                            : `Menampilkan kursi ${activeMobileRangeLabel}`
                                    }}
                                </p>
                            </div>
                        </div>
                        <span class="shrink-0 rounded-full bg-[#FAF6EC] px-2.5 py-0.5 text-[10px] font-extrabold text-[#9A6E14]">
                            {{ wingSeatCounts.leftAvailable }} kosong
                        </span>
                    </div>

                    <div :class="mobileSeatRange === 'ALL' ? 'overflow-x-auto pb-1.5' : ''">
                        <div :class="mobileSeatRange === 'ALL' ? 'min-w-[600px] space-y-2' : 'space-y-2.5'">
                            <div
                                v-for="item in orderedRows"
                                :key="`MOB-L-${item.rowLabel}`"
                                class="rounded-2xl bg-[#FAFBF9] p-2.5 ring-1 ring-black/[0.05]"
                            >
                                <div class="mb-2 flex items-center justify-between text-[10px] font-extrabold uppercase tracking-wider">
                                    <span class="rounded-lg bg-[#FAF6EC] px-2 py-0.5 text-[#9A6E14] ring-1 ring-[#EAE0C8]">
                                        Baris {{ item.rowLabel }} ({{ item.left.length }} kursi)
                                    </span>
                                    <span class="text-[#60706D]">{{
                                        item.rowLabel === firstRowLabel ? 'Terdepan' : item.rowLabel === lastRowLabel ? 'Belakang' : ''
                                    }}</span>
                                </div>

                                <div
                                    :style="
                                        mobileSeatRange === 'ALL' ? { gridTemplateColumns: `repeat(${maxSeatsPerSide}, minmax(0, 1fr))` } : undefined
                                    "
                                    :class="mobileSeatRange === 'ALL' ? 'grid gap-1' : 'grid grid-cols-7 gap-1.5'"
                                >
                                    <button
                                        v-for="seat in visibleSeatsForDevice(item.left, false)"
                                        :key="seat.id"
                                        type="button"
                                        @click="handlePreviewSeatTap(seat.seat_code)"
                                        :aria-label="seat.seat_code"
                                        :class="[
                                            'relative flex h-9 flex-col items-center justify-center rounded-b-md rounded-t-xl border text-[11px] font-extrabold tabular-nums transition-all',
                                            seatButtonClass(seat),
                                        ]"
                                    >
                                        <span class="pointer-events-none h-1 w-3/5 rounded-full bg-current opacity-20" />
                                        <span class="mt-0.5 leading-none">{{ seat.seat_number }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-[#FAFBF9] px-3 py-2 text-[10.5px] font-bold ring-1 ring-[#DCE3E0]"
                    >
                        <span class="text-[#991B1B]">Sayap Kiri VIP 1: {{ vip1ZoneStats.available }}/{{ vip1ZoneStats.quota }}</span>
                        <span class="text-[#155E95]">Belakang VIP 2: {{ vip2ZoneStats.available }}/{{ vip2ZoneStats.quota }}</span>
                    </div>
                </div>

                <!-- Right Wing Detail Card (when wingFilter === RIGHT) -->
                <div v-if="wingFilter === 'RIGHT'" class="rounded-3xl bg-white/95 p-4 shadow-md ring-1 ring-black/[0.06]">
                    <div class="mb-3 flex items-center justify-between gap-2 border-b border-[#EEF1EF] pb-2.5">
                        <div class="flex min-w-0 items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                                <Armchair class="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <h2 class="truncate text-xs font-extrabold text-[#14201E]">
                                    Sayap Kanan VVIP (Baris {{ firstRowLabel }}–{{ lastRowLabel }} · {{ wingSeatCounts.rightTotal }} Kursi)
                                </h2>
                                <p class="truncate text-[10.5px] text-[#60706D]">
                                    {{
                                        mobileSeatRange === 'ALL'
                                            ? `Geser ke samping untuk kursi 01–${maxSeatsPerSide}`
                                            : `Menampilkan kursi ${activeMobileRangeLabel}`
                                    }}
                                </p>
                            </div>
                        </div>
                        <span class="shrink-0 rounded-full bg-[#FAF6EC] px-2.5 py-0.5 text-[10px] font-extrabold text-[#9A6E14]">
                            {{ wingSeatCounts.rightAvailable }} kosong
                        </span>
                    </div>

                    <div :class="mobileSeatRange === 'ALL' ? 'overflow-x-auto pb-1.5' : ''">
                        <div :class="mobileSeatRange === 'ALL' ? 'min-w-[600px] space-y-2' : 'space-y-2.5'">
                            <div
                                v-for="item in orderedRows"
                                :key="`MOB-R-${item.rowLabel}`"
                                class="rounded-2xl bg-[#FAFBF9] p-2.5 ring-1 ring-black/[0.05]"
                            >
                                <div class="mb-2 flex items-center justify-between text-[10px] font-extrabold uppercase tracking-wider">
                                    <span class="rounded-lg bg-[#FAF6EC] px-2 py-0.5 text-[#9A6E14] ring-1 ring-[#EAE0C8]">
                                        Baris {{ item.rowLabel }} ({{ item.right.length }} kursi)
                                    </span>
                                    <span class="text-[#60706D]">{{
                                        item.rowLabel === firstRowLabel ? 'Terdepan' : item.rowLabel === lastRowLabel ? 'Belakang' : ''
                                    }}</span>
                                </div>

                                <div
                                    :style="
                                        mobileSeatRange === 'ALL' ? { gridTemplateColumns: `repeat(${maxSeatsPerSide}, minmax(0, 1fr))` } : undefined
                                    "
                                    :class="mobileSeatRange === 'ALL' ? 'grid gap-1' : 'grid grid-cols-7 gap-1.5'"
                                >
                                    <button
                                        v-for="seat in visibleSeatsForDevice(item.right, false)"
                                        :key="seat.id"
                                        type="button"
                                        @click="handlePreviewSeatTap(seat.seat_code)"
                                        :aria-label="seat.seat_code"
                                        :class="[
                                            'relative flex h-9 flex-col items-center justify-center rounded-b-md rounded-t-xl border text-[11px] font-extrabold tabular-nums transition-all',
                                            seatButtonClass(seat),
                                        ]"
                                    >
                                        <span class="pointer-events-none h-1 w-3/5 rounded-full bg-current opacity-20" />
                                        <span class="mt-0.5 leading-none">{{ seat.seat_number }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-[#FAFBF9] px-3 py-2 text-[10.5px] font-bold ring-1 ring-[#DCE3E0]"
                    >
                        <span class="text-[#991B1B]">Sayap Kanan VIP 1: {{ vip1ZoneStats.available }}/{{ vip1ZoneStats.quota }}</span>
                        <span class="text-[#155E95]">Belakang VIP 2: {{ vip2ZoneStats.available }}/{{ vip2ZoneStats.quota }}</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Bottom Hold & Checkout Card (All viewports) -->
        <form
            @submit.prevent="submitHold"
            class="block rounded-3xl bg-white p-4 shadow-[0_18px_48px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-6"
        >
            <div class="grid gap-5 lg:grid-cols-12 lg:items-stretch">
                <!-- Left: VVIP Seat Allocation Info -->
                <div class="flex flex-col justify-between rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.05] lg:col-span-4">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#546460]">Penempatan Kursi VVIP</span>
                            <span class="rounded-full bg-[#E6F4EF] px-2.5 py-0.5 text-[11px] font-extrabold text-[#064E3B] ring-1 ring-[#B7E0D1]">
                                2 Tiket VVIP
                            </span>
                        </div>

                        <div class="mt-3 rounded-xl border border-[#EFE2BD] bg-[#FDF9EE] p-3 text-xs leading-relaxed text-[#4E4226]">
                            <div class="flex items-center gap-1.5 font-extrabold text-[#9A6E14]">
                                <Crown class="h-3.5 w-3.5 shrink-0" />
                                <span>Diatur Langsung oleh Panitia</span>
                            </div>
                            <p class="mt-1 text-[11.5px]">
                                Pembeli tidak memilih nomor kursi. Panitia akan menentukan 2 posisi kursi terbaik untuk Anda di area VVIP.
                            </p>
                        </div>

                        <p v-if="form.errors.seat_ids" class="mt-2 text-xs font-bold text-rose-600">{{ form.errors.seat_ids }}</p>
                    </div>

                    <div class="mt-3 flex items-center gap-1.5 border-t border-black/[0.05] pt-2.5 text-[11px] font-semibold text-[#546460]">
                        <Sparkles class="h-3.5 w-3.5 shrink-0 text-[#D4A024]" />
                        <span>Bonus 2× Voucher Bazar Rp 25.000</span>
                    </div>
                </div>

                <!-- Middle: Nominal Input & Payment Method -->
                <div class="flex flex-col justify-between rounded-2xl bg-[#FAFBF9] p-4 ring-1 ring-black/[0.05] lg:col-span-4">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <label for="vvip-nominal-inline" class="text-[11px] font-extrabold uppercase tracking-wider text-[#546460]">
                                Nominal Paket 2 Tiket
                            </label>
                            <span class="rounded-full bg-[#FDF9EE] px-2.5 py-0.5 text-[11px] font-extrabold text-[#9A6E14] ring-1 ring-[#EFE2BD]">
                                Min. {{ formatTicketPrice(vvipMinPrice) }}
                            </span>
                        </div>

                        <div
                            class="mt-3 flex h-11 items-center overflow-hidden rounded-xl border border-[#DCE3E0] bg-white transition focus-within:border-[#007B69] focus-within:ring-2 focus-within:ring-[#007B69]/15"
                        >
                            <span
                                class="flex h-full select-none items-center border-r border-[#E7ECEA] bg-[#F3F6F4] px-3.5 text-xs font-extrabold text-[#546460]"
                            >
                                Rp
                            </span>
                            <input
                                id="vvip-nominal-inline"
                                :value="formattedDonationAmount"
                                @input="handleNominalInput"
                                type="text"
                                inputmode="numeric"
                                autocomplete="off"
                                :placeholder="isTicketPriceMasked ? '?K' : vvipMinPrice.toLocaleString('id-ID')"
                                required
                                class="h-full w-full bg-transparent px-3.5 text-sm font-extrabold tabular-nums text-[#14201E] outline-none"
                            />
                        </div>

                        <p v-if="form.errors.donation_amount" class="mt-1.5 text-xs font-bold text-rose-600">{{ form.errors.donation_amount }}</p>
                        <p v-else-if="Number(form.donation_amount || 0) < vvipMinPrice" class="mt-1.5 text-[11px] font-bold text-rose-600">
                            Minimal nominal paket VVIP adalah {{ formatTicketPrice(vvipMinPrice) }}.
                        </p>
                        <p v-else class="mt-1.5 text-[11px] font-medium text-[#60706D]">
                            Masukkan nominal paket 2 kursi VVIP (minimal {{ formatTicketPrice(vvipMinPrice) }}).
                        </p>
                    </div>

                    <PaymentMethodSelector
                        class="mt-3"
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

                <!-- Right: Summary Breakdown & Checkout Button -->
                <div class="flex flex-col justify-between rounded-2xl bg-[#FFF7EF] p-4 ring-1 ring-[#F47B25]/20 lg:col-span-4">
                    <div class="space-y-1.5 text-xs">
                        <div class="flex items-center justify-between text-[#546460]">
                            <span>Nominal Paket (2 Kursi)</span>
                            <span class="font-bold tabular-nums text-[#14201E]">{{
                                formatTicketPrice(hasCustomNominalEdit ? Number(form.donation_amount || 0) : vvipMinPrice)
                            }}</span>
                        </div>
                        <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-[#546460]">
                            <span>Biaya Transaksi</span>
                            <span class="font-semibold tabular-nums text-[#14201E]">{{ formatTicketPrice(qrisFeeAmount) }}</span>
                        </div>
                        <div class="flex items-center justify-between border-t border-[#F47B25]/20 pt-2 text-sm font-extrabold text-[#D96B27]">
                            <span>Total Bayar ({{ methodBadgeLabel }})</span>
                            <span class="tabular-nums">{{ formatTicketPrice(totalPayable) }}</span>
                        </div>
                    </div>

                    <div class="mt-3">
                        <button
                            type="submit"
                            :disabled="Boolean(pendingPaymentCode) || form.donation_amount < vvipMinPrice || form.processing"
                            class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-5 text-xs font-extrabold text-white shadow-[0_8px_20px_rgba(244,123,37,0.25)] transition hover:bg-[#E06A18] disabled:cursor-not-allowed disabled:opacity-45"
                        >
                            <Lock class="h-4 w-4" />
                            <span>{{ form.processing ? 'Memproses Pesanan...' : 'Pesan Paket VVIP →' }}</span>
                        </button>
                        <p class="mt-2 text-center text-[10.5px] font-semibold text-[#60706D]">Kuota ditahan 10 menit selama proses pembayaran</p>
                    </div>
                </div>
            </div>
        </form>
    </main>

    <!-- Mobile Sticky Bottom VVIP Action Bar (< 1024px) -->
    <div v-if="!pendingPaymentCode" class="fixed inset-x-0 bottom-[calc(4.85rem+max(1rem,env(safe-area-inset-bottom)))] z-30 px-4 lg:hidden">
        <div
            class="mx-auto flex w-full max-w-xl items-center justify-between gap-2.5 rounded-2xl border border-[#F47B25]/25 bg-white/95 px-3.5 py-2.5 text-[#1E242B] shadow-[0_12px_30px_rgba(15,23,42,0.12)] backdrop-blur-md"
        >
            <div class="min-w-0 flex-1">
                <div class="text-[11px] font-bold text-[#9A4E16]">Paket 2 Tiket VVIP · Kursi Diatur Panitia</div>
                <div class="mt-0.5 text-[11px] font-extrabold tabular-nums text-[#D96B27]">
                    Total: {{ formatTicketPrice(totalPayable) }} ({{ methodBadgeLabel }})
                </div>
            </div>

            <button
                type="button"
                @click="showMobileCheckoutSheet = true"
                class="shrink-0 cursor-pointer rounded-full bg-[#F47B25] px-4 py-2 text-xs font-extrabold text-white shadow-sm transition hover:bg-[#E06A18] active:scale-95"
            >
                Pesan VVIP →
            </button>
        </div>
    </div>

    <!-- Mobile Slide-Up VVIP Checkout Bottom Sheet (< 1024px) -->
    <Teleport to="body">
        <div
            v-if="showMobileCheckoutSheet"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-black/45 lg:hidden"
            @click.self="showMobileCheckoutSheet = false"
        >
            <form
                @submit.prevent="submitHold"
                class="galaksi-sheet-enter max-h-[90dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border-t border-[#DCE3E0] bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[#14201E] shadow-2xl"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#DCE3E0]" />
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">Konfirmasi Kursi VVIP</span>
                        <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">{{ family.parent_name }}</h3>
                    </div>
                    <button
                        type="button"
                        @click="showMobileCheckoutSheet = false"
                        aria-label="Tutup"
                        class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#F2F5F4] text-[#546460] active:scale-90"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Allocation Note -->
                <div class="mt-3 rounded-2xl bg-[#FDF9EE] p-3 text-xs leading-relaxed text-[#4E4226] ring-1 ring-[#EFE2BD]">
                    <div class="font-extrabold text-[#9A6E14]">2 Tiket VVIP · Kursi Diatur Panitia</div>
                    <p class="mt-0.5 text-[11px]">Panitia akan menentukan posisi kursi terbaik Anda di zona terdepan panggung.</p>
                </div>

                <!-- Nominal Picker -->
                <div class="mt-4">
                    <div class="flex items-center justify-between gap-2">
                        <label for="vvip-nominal-mobile" class="text-[11px] font-extrabold uppercase tracking-wider text-[#546460]">
                            Nominal Paket 2 Tiket VVIP
                        </label>
                        <span class="rounded-full bg-[#FDF9EE] px-2.5 py-0.5 text-[11px] font-extrabold text-[#9A6E14] ring-1 ring-[#EFE2BD]">
                            Min. {{ formatTicketPrice(vvipMinPrice) }}
                        </span>
                    </div>
                    <div
                        class="mt-2 flex h-11 items-center overflow-hidden rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] transition focus-within:border-[#007B69] focus-within:bg-white focus-within:ring-2 focus-within:ring-[#007B69]/15"
                    >
                        <span
                            class="flex h-full select-none items-center border-r border-[#DCE3E0] bg-[#F2F5F4] px-3.5 text-xs font-extrabold text-[#546460]"
                        >
                            Rp
                        </span>
                        <input
                            id="vvip-nominal-mobile"
                            :value="formattedDonationAmount"
                            @input="handleNominalInput"
                            type="text"
                            inputmode="numeric"
                            autocomplete="off"
                            :placeholder="isTicketPriceMasked ? '?K' : vvipMinPrice.toLocaleString('id-ID')"
                            required
                            class="h-full w-full bg-transparent px-3.5 text-sm font-extrabold tabular-nums text-[#14201E] outline-none"
                        />
                    </div>
                    <p v-if="form.errors.donation_amount" class="mt-1 text-xs font-bold text-rose-600">{{ form.errors.donation_amount }}</p>
                </div>

                <!-- Summary Fee -->
                <div class="mt-4 space-y-1 rounded-2xl bg-[#FAFBF9] p-3.5 text-xs ring-1 ring-[#DCE3E0]">
                    <div class="flex justify-between text-[#546460]">
                        <span>Bonus Termasuk</span>
                        <span class="font-bold text-[#9A6E14]">2× Voucher Bazar Rp 25.000</span>
                    </div>
                    <div v-if="qrisFeeAmount > 0" class="flex justify-between text-[#60706D]">
                        <span>Biaya Transaksi</span>
                        <span class="tabular-nums">{{ formatTicketPrice(qrisFeeAmount) }}</span>
                    </div>
                    <div class="flex justify-between border-t border-[#EEF1EF] pt-2 text-sm font-extrabold text-[#D96B27]">
                        <span>Total Bayar ({{ methodBadgeLabel }})</span>
                        <span class="tabular-nums">{{ formatTicketPrice(totalPayable) }}</span>
                    </div>
                </div>

                <PaymentMethodSelector
                    class="mt-3"
                    :mode="paymentModeOption"
                    :va-channels="vaChannels"
                    v-model:payment-method="paymentMethod"
                    v-model:payment-channel="paymentChannel"
                    :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                    :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                    :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
                    compact
                />

                <button
                    type="submit"
                    :disabled="Boolean(pendingPaymentCode) || form.donation_amount < vvipMinPrice || form.processing"
                    class="mt-4 flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] text-xs font-extrabold text-white shadow-sm transition hover:bg-[#E06A18] active:scale-95 disabled:opacity-50"
                >
                    <Lock class="h-4 w-4" />
                    <span>{{ form.processing ? 'Memproses...' : `Pesan Paket VVIP (${formatTicketPrice(totalPayable)})` }}</span>
                </button>
                <p class="mt-2 text-center text-[10px] font-semibold text-[#60706D]">Kuota ditahan 10 menit selama proses pembayaran</p>
            </form>
        </div>
    </Teleport>
</template>
