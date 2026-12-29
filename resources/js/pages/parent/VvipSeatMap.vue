<script setup lang="ts">
import AuditoriumSeatPicker, { type VipSeatMapPayload, type VipSeatNode } from '@/components/AuditoriumSeatPicker.vue';
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import { useTicketPriceDisplay } from '@/composables/useTicketPriceDisplay';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Crown, Lock, Sparkles, X } from 'lucide-vue-next';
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

const page = usePage<{ auth?: { buyer?: { portal_token?: string } | null } }>();
const vvipBackHref = computed(() => {
    const token = page.props.auth?.buyer?.portal_token;
    return token ? `/my/${token}` : '/';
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

function mapFallbackVvipSeats(row?: { left: SeatItem[]; right: SeatItem[] }): {
    leftSeats: VipSeatNode[];
    rightSeats: VipSeatNode[];
} {
    if (!row) {
        return { leftSeats: [], rightSeats: [] };
    }
    const leftSeats: VipSeatNode[] = (row.left ?? []).map((s) => ({
        id: s.id,
        seat_code: s.seat_code,
        seat_number: s.seat_number,
        status: s.status,
        tier_code: 'VVIP',
    }));
    const rightSeats: VipSeatNode[] = (row.right ?? []).map((s) => ({
        id: s.id,
        seat_code: s.seat_code,
        seat_number: s.seat_number,
        status: s.status,
        tier_code: 'VVIP',
    }));
    return { leftSeats, rightSeats };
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

const showMobileCheckoutSheet = ref(false);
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

const resolvedVipSeatMap = computed<VipSeatMapPayload>(() => {
    if (props.vipSeatMap?.vip1Rows && props.vipSeatMap.vip1Rows.length > 0) {
        const hasProvidedVvip = props.vipSeatMap.vip1Rows.some(
            (r) => (r.vvipLeftSeats && r.vvipLeftSeats.length > 0) || (r.vvipRightSeats && r.vvipRightSeats.length > 0),
        );
        if (hasProvidedVvip) {
            return props.vipSeatMap;
        }
        const vvipByRow = new Map(orderedRows.value.map((r) => [r.rowLabel, r]));
        return {
            ...props.vipSeatMap,
            vip1Rows: props.vipSeatMap.vip1Rows.map((row) => {
                const { leftSeats, rightSeats } = mapFallbackVvipSeats(vvipByRow.get(row.rowLabel));
                return {
                    ...row,
                    vvipLeftSeats: leftSeats,
                    vvipRightSeats: rightSeats,
                };
            }),
        };
    }

    const vvipMap = new Map(orderedRows.value.map((r) => [r.rowLabel, r]));
    const vip1Map = new Map(vip1WingRows.value.map((r) => [r.rowLabel, r]));
    const allLabels = Array.from(new Set([...vvipMap.keys(), ...vip1Map.keys()])).sort((a, b) => a.localeCompare(b));

    return {
        vip1Rows: allLabels.map((rowLabel) => {
            const vvip = vvipMap.get(rowLabel);
            const vip1 = vip1Map.get(rowLabel);
            const { leftSeats: vvipLeftSeats, rightSeats: vvipRightSeats } = mapFallbackVvipSeats(vvip);
            return {
                rowLabel,
                vvipLeft: vvipLeftSeats.length,
                vvipRight: vvipRightSeats.length,
                vvipLeftSeats,
                vvipRightSeats,
                leftSeats: (vip1?.leftSeats ?? []).map((s) => ({
                    id: 0,
                    seat_code: s.code,
                    seat_number: s.num,
                    status: s.occupied ? 'SOLD' : 'AVAILABLE',
                    tier_code: 'VIP1',
                })),
                rightSeats: (vip1?.rightSeats ?? []).map((s) => ({
                    id: 0,
                    seat_code: s.code,
                    seat_number: s.num,
                    status: s.occupied ? 'SOLD' : 'AVAILABLE',
                    tier_code: 'VIP1',
                })),
            };
        }),
        vip2Rows: vip2RearRows.value.map((v2) => ({
            rowLabel: v2.rowLabel,
            leftSeats: v2.leftSeats.map((s) => ({
                id: 0,
                seat_code: s.code,
                seat_number: s.num,
                status: s.occupied ? 'SOLD' : 'AVAILABLE',
                tier_code: 'VIP2',
            })),
            rightSeats: v2.rightSeats.map((s) => ({
                id: 0,
                seat_code: s.code,
                seat_number: s.num,
                status: s.occupied ? 'SOLD' : 'AVAILABLE',
                tier_code: 'VIP2',
            })),
        })),
        vvipTotal: totalSeatsCount.value.total,
    };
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
                :href="vvipBackHref"
                class="shadow-2xs hidden items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#2E3C39] ring-1 ring-black/[0.06] transition hover:text-[#D96B27] lg:inline-flex"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Kembali ke Beranda</span>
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

        <!-- Unified 3D Auditorium Seat Map (Identical across all pages) -->
        <AuditoriumSeatPicker :seat-map="resolvedVipSeatMap" :selected-seat-codes="[]" focus-tier="VVIP" readonly />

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
