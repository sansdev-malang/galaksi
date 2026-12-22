<script setup lang="ts">
import { RefreshCw, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

export interface VipSeatNode {
    id: number;
    seat_code: string;
    seat_number: number;
    status: 'AVAILABLE' | 'HELD' | 'SOLD' | string;
    tier_code: 'VIP1' | 'VIP2' | string;
}

export interface Vip1MapRow {
    rowLabel: string;
    vvipLeft: number;
    vvipRight: number;
    leftSeats: VipSeatNode[];
    rightSeats: VipSeatNode[];
}

export interface Vip2MapRow {
    rowLabel: string;
    leftSeats: VipSeatNode[];
    rightSeats: VipSeatNode[];
}

export interface VipSeatMapPayload {
    vip1Rows: Vip1MapRow[];
    vip2Rows: Vip2MapRow[];
    vvipTotal?: number;
}

interface Props {
    seatMap: VipSeatMapPayload;
    vip1TargetCount?: number;
    vip2TargetCount?: number;
    selectedSeatCodes: string[];
    compact?: boolean;
    readonly?: boolean;
    loadingRefresh?: boolean;
    showRefreshButton?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    vip1TargetCount: 0,
    vip2TargetCount: 0,
    compact: false,
    readonly: false,
    loadingRefresh: false,
    showRefreshButton: false,
});

const emit = defineEmits<{
    (e: 'update:selectedSeatCodes', codes: string[]): void;
    (e: 'refresh'): void;
}>();

const viewSide = ref<'ALL' | 'LEFT' | 'RIGHT'>('ALL');

const selectedSet = computed(() => new Set(props.selectedSeatCodes));

const vip1Selected = computed(() => props.selectedSeatCodes.filter((c) => c.startsWith('VIP1-')));
const vip2Selected = computed(() => props.selectedSeatCodes.filter((c) => c.startsWith('VIP2-')));

const vip1AvailableCount = computed(() =>
    props.seatMap.vip1Rows.reduce(
        (sum, r) => sum + r.leftSeats.filter((s) => s.status === 'AVAILABLE').length + r.rightSeats.filter((s) => s.status === 'AVAILABLE').length,
        0,
    ),
);

const vip2AvailableCount = computed(() =>
    props.seatMap.vip2Rows.reduce(
        (sum, r) => sum + r.leftSeats.filter((s) => s.status === 'AVAILABLE').length + r.rightSeats.filter((s) => s.status === 'AVAILABLE').length,
        0,
    ),
);

function isSeatInteractive(seat: VipSeatNode): boolean {
    if (props.readonly || seat.status !== 'AVAILABLE') {
        return false;
    }
    if (seat.tier_code === 'VIP1') {
        return props.vip1TargetCount > 0;
    }
    if (seat.tier_code === 'VIP2') {
        return props.vip2TargetCount > 0;
    }
    return false;
}

function toggleSeat(seat: VipSeatNode) {
    if (!isSeatInteractive(seat)) {
        return;
    }

    const code = seat.seat_code;
    const isVip1 = seat.tier_code === 'VIP1';
    const tierLimit = isVip1 ? props.vip1TargetCount : props.vip2TargetCount;
    const currentAll = [...props.selectedSeatCodes];

    if (selectedSet.value.has(code)) {
        emit(
            'update:selectedSeatCodes',
            currentAll.filter((c) => c !== code),
        );
        return;
    }

    const currentForTier = currentAll.filter((c) => c.startsWith(isVip1 ? 'VIP1-' : 'VIP2-'));
    const otherTierCodes = currentAll.filter((c) => !c.startsWith(isVip1 ? 'VIP1-' : 'VIP2-'));

    let nextForTier: string[];
    if (tierLimit === 1) {
        nextForTier = [code];
    } else if (currentForTier.length >= tierLimit) {
        // FIFO replace oldest seat in the same tier when already at required count
        nextForTier = [...currentForTier.slice(currentForTier.length - tierLimit + 1), code];
    } else {
        nextForTier = [...currentForTier, code];
    }

    emit('update:selectedSeatCodes', [...otherTierCodes, ...nextForTier]);
}

function removeSeatCode(code: string) {
    emit(
        'update:selectedSeatCodes',
        props.selectedSeatCodes.filter((c) => c !== code),
    );
}

function seatButtonClass(seat: VipSeatNode): string {
    const isSelected = selectedSet.value.has(seat.seat_code);
    const interactive = isSeatInteractive(seat);

    if (isSelected && !props.readonly) {
        return 'border-[#065F46] bg-gradient-to-b from-[#10B981] to-[#059669] text-white shadow-[0_3px_0_#064E3B] ring-2 ring-[#F2C24E] cursor-pointer -translate-y-0.5';
    }

    if (seat.status !== 'AVAILABLE') {
        return 'border-[#D4DCD9] bg-gradient-to-b from-[#ECEFED] to-[#DCE2DF] text-[#95A19D] shadow-[0_2px_0_#BFC9C5] opacity-70 cursor-not-allowed';
    }

    if (props.readonly) {
        return seat.tier_code === 'VIP1'
            ? 'border-[#F3A8BA] bg-gradient-to-b from-white via-[#FFF5F7] to-[#FFE4EA] text-[#9F1239] shadow-[0_2px_0_#E6A1B2] cursor-default'
            : 'border-[#93C5FD] bg-gradient-to-b from-white via-[#F0F9FF] to-[#DBEAFE] text-[#0F4C81] shadow-[0_2px_0_#93C5FD] cursor-default';
    }

    if (!interactive) {
        return seat.tier_code === 'VIP1'
            ? 'border-rose-200/70 bg-rose-50/50 text-rose-400/70 opacity-60 cursor-default'
            : 'border-sky-200/70 bg-sky-50/50 text-sky-400/70 opacity-60 cursor-default';
    }

    if (seat.tier_code === 'VIP1') {
        return 'border-[#F3A8BA] bg-gradient-to-b from-white via-[#FFF5F7] to-[#FFE4EA] text-[#9F1239] shadow-[0_3px_0_#E6A1B2] cursor-pointer hover:-translate-y-0.5 hover:border-[#BE123C] hover:bg-[#FFF1F2] active:translate-y-0';
    }

    return 'border-[#93C5FD] bg-gradient-to-b from-white via-[#F0F9FF] to-[#DBEAFE] text-[#0F4C81] shadow-[0_3px_0_#93C5FD] cursor-pointer hover:-translate-y-0.5 hover:border-[#1D70B8] hover:bg-[#E0F2FE] active:translate-y-0';
}

const totalRequired = computed(() => props.vip1TargetCount + props.vip2TargetCount);
const seatBtnSizeClass = computed(() =>
    props.compact
        ? 'h-[25px] w-[20px] rounded-b-[4px] rounded-t-[6px] border border-t-[3px] text-[9.5px] font-extrabold tabular-nums transition'
        : 'h-[27px] w-[21px] rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10px] font-extrabold tabular-nums transition',
);
const vvipBlockWidthPx = (seatCount: number): string => {
    const pitch = props.compact ? 22 : 23;
    return `${Math.max(20, seatCount * pitch - 2)}px`;
};
</script>

<template>
    <div class="rounded-3xl border border-[#DCE5E2] bg-white p-3.5 shadow-[0_12px_36px_rgba(16,42,35,0.05)] sm:p-5">
        <!-- Top Status & Controls -->
        <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-[#EEF1EF] pb-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-xs font-extrabold uppercase tracking-[0.14em] text-[#006858]">
                        {{ readonly ? 'Denah Kursi Auditorium (Pratinjau)' : 'Pilih Nomor Kursi Auditorium' }}
                    </h3>
                    <span
                        v-if="!readonly && vip1TargetCount > 0"
                        :class="[
                            'rounded-full px-2.5 py-0.5 text-[10.5px] font-extrabold tabular-nums',
                            vip1Selected.length === vip1TargetCount
                                ? 'bg-emerald-100 text-emerald-800 ring-1 ring-emerald-300'
                                : 'bg-rose-100 text-rose-800 ring-1 ring-rose-300',
                        ]"
                    >
                        VIP 1: {{ vip1Selected.length }} / {{ vip1TargetCount }}
                    </span>
                    <span
                        v-if="!readonly && vip2TargetCount > 0"
                        :class="[
                            'rounded-full px-2.5 py-0.5 text-[10.5px] font-extrabold tabular-nums',
                            vip2Selected.length === vip2TargetCount
                                ? 'bg-emerald-100 text-emerald-800 ring-1 ring-emerald-300'
                                : 'bg-sky-100 text-sky-800 ring-1 ring-sky-300',
                        ]"
                    >
                        VIP 2: {{ vip2Selected.length }} / {{ vip2TargetCount }}
                    </span>
                </div>
                <p class="mt-0.5 text-[11px] text-[#60706D]">
                    <template v-if="readonly">
                        Pratinjau posisi kursi (hanya baca).
                        <span>Zona <strong>VIP 1</strong> ({{ vip1AvailableCount }} tersedia) ·</span>
                        <span> Zona <strong>VIP 2</strong> ({{ vip2AvailableCount }} tersedia).</span>
                    </template>
                    <template v-else-if="totalRequired > 0">
                        Klik kursi tersedia untuk memilih.
                        <span v-if="vip1TargetCount > 0"
                            >Zona <strong>VIP 1</strong> di Sayap &amp; Baris Belakang VVIP ({{ vip1AvailableCount }} tersedia).</span
                        >
                        <span v-if="vip2TargetCount > 0"> Zona <strong>VIP 2</strong> di Teras Belakang ({{ vip2AvailableCount }} tersedia).</span>
                    </template>
                    <template v-else> Preview denah kursi VIP 1 &amp; VIP 2 (VVIP baris terdepan). </template>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <div class="inline-flex rounded-full bg-[#F2F5F4] p-0.5 text-[10.5px] font-bold">
                    <button
                        type="button"
                        @click="viewSide = 'ALL'"
                        :class="[
                            'cursor-pointer rounded-full px-2.5 py-1 transition',
                            viewSide === 'ALL' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Semua
                    </button>
                    <button
                        type="button"
                        @click="viewSide = 'LEFT'"
                        :class="[
                            'cursor-pointer rounded-full px-2.5 py-1 transition',
                            viewSide === 'LEFT' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Sayap Kiri
                    </button>
                    <button
                        type="button"
                        @click="viewSide = 'RIGHT'"
                        :class="[
                            'cursor-pointer rounded-full px-2.5 py-1 transition',
                            viewSide === 'RIGHT' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Sayap Kanan
                    </button>
                </div>

                <button
                    v-if="showRefreshButton"
                    type="button"
                    @click="emit('refresh')"
                    :disabled="loadingRefresh"
                    title="Segarkan ketersediaan kursi terbaru"
                    class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-[#DCE3E0] bg-[#FAFBF9] px-2.5 py-1 text-[10.5px] font-bold text-[#2E3C39] transition hover:bg-[#EBF6F3] disabled:opacity-50"
                >
                    <RefreshCw :class="['h-3 w-3', loadingRefresh ? 'animate-spin' : '']" />
                    <span>Segarkan</span>
                </button>
            </div>
        </div>

        <!-- Selected Seats Chips -->
        <div
            v-if="!readonly && selectedSeatCodes.length > 0"
            class="mt-3 flex flex-wrap items-center gap-1.5 rounded-2xl bg-[#EBF6F3] px-3 py-2 text-[11px] ring-1 ring-[#007B69]/20"
        >
            <span class="font-extrabold text-[#005E50]">Kursi Dipilih:</span>
            <button
                v-for="code in selectedSeatCodes"
                :key="code"
                type="button"
                @click="removeSeatCode(code)"
                class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-white px-2.5 py-0.5 font-mono text-[10.5px] font-extrabold text-[#064E3B] ring-1 ring-[#007B69]/30 transition hover:bg-rose-50 hover:text-rose-700"
            >
                <span>{{ code }}</span>
                <X class="h-3 w-3" />
            </button>
        </div>

        <!-- Scrollable Auditorium Grid -->
        <div class="mt-3 overflow-x-auto pb-2">
            <div :class="['mx-auto', viewSide === 'ALL' ? 'min-w-[1060px]' : 'min-w-[520px] max-w-2xl']">
                <!-- Stage Strip -->
                <div
                    class="shadow-xs mx-auto mb-3 max-w-md rounded-b-2xl bg-gradient-to-b from-[#064E3B] to-[#007B69] py-1.5 text-center text-[10px] font-extrabold uppercase tracking-[0.26em] text-[#F2C24E]"
                >
                    Panggung Utama GALAKSI 2027
                </div>

                <!-- Rows A..J: Front VVIP Full/Inverted-Triangle Rows + VIP 1 Wings & Rear Rows -->
                <div class="space-y-1">
                    <div v-for="row in seatMap.vip1Rows" :key="`VIP1-ROW-${row.rowLabel}`" class="flex items-center justify-center gap-1">
                        <!-- Left Wing: VIP 1 + VVIP placeholder -->
                        <div v-if="viewSide === 'ALL' || viewSide === 'LEFT'" class="flex flex-1 items-center justify-end gap-1">
                            <div
                                v-if="row.leftSeats.length > 0"
                                :class="[
                                    'flex items-center justify-end gap-[2px] rounded-l-lg bg-rose-50/70 px-1.5 py-0.5',
                                    row.vvipLeft === 0 ? 'flex-1' : '',
                                ]"
                            >
                                <button
                                    v-for="seat in row.leftSeats"
                                    :key="seat.seat_code"
                                    type="button"
                                    :disabled="!isSeatInteractive(seat)"
                                    @click="toggleSeat(seat)"
                                    :title="`${seat.seat_code} (${seat.status === 'AVAILABLE' ? 'Tersedia' : 'Terisi'})`"
                                    :class="[seatBtnSizeClass, seatButtonClass(seat)]"
                                >
                                    {{ seat.seat_number }}
                                </button>
                            </div>
                            <div
                                v-if="row.vvipLeft > 0"
                                :style="row.leftSeats.length > 0 ? { width: vvipBlockWidthPx(row.vvipLeft) } : undefined"
                                :class="[
                                    'flex h-[26px] items-center justify-center rounded-l-md border border-dashed border-[#D4A024]/50 bg-[#FDF9EE] text-[9.5px] font-extrabold text-[#9A6E14]',
                                    row.leftSeats.length === 0 ? 'flex-1' : 'shrink-0',
                                ]"
                                :title="`Blok VVIP Kiri Baris ${row.rowLabel} (${row.vvipLeft} kursi diatur panitia)`"
                            >
                                <span v-if="row.vvipLeft >= 4">VVIP ({{ row.vvipLeft }})</span>
                            </div>
                        </div>

                        <!-- Row Badge -->
                        <div
                            class="flex h-[24px] w-7 shrink-0 items-center justify-center rounded border border-[#EAD8A6] bg-[#FAF3DF] text-[10px] font-black text-[#9A6E14]"
                        >
                            {{ row.rowLabel }}
                        </div>

                        <!-- Right Wing: VVIP placeholder + VIP 1 -->
                        <div v-if="viewSide === 'ALL' || viewSide === 'RIGHT'" class="flex flex-1 items-center justify-start gap-1">
                            <div
                                v-if="row.vvipRight > 0"
                                :style="row.rightSeats.length > 0 ? { width: vvipBlockWidthPx(row.vvipRight) } : undefined"
                                :class="[
                                    'flex h-[26px] items-center justify-center rounded-r-md border border-dashed border-[#D4A024]/50 bg-[#FDF9EE] text-[9.5px] font-extrabold text-[#9A6E14]',
                                    row.rightSeats.length === 0 ? 'flex-1' : 'shrink-0',
                                ]"
                                :title="`Blok VVIP Kanan Baris ${row.rowLabel} (${row.vvipRight} kursi diatur panitia)`"
                            >
                                <span v-if="row.vvipRight >= 4">VVIP ({{ row.vvipRight }})</span>
                            </div>
                            <div
                                v-if="row.rightSeats.length > 0"
                                :class="[
                                    'flex items-center justify-start gap-[2px] rounded-r-lg bg-rose-50/70 px-1.5 py-0.5',
                                    row.vvipRight === 0 ? 'flex-1' : '',
                                ]"
                            >
                                <button
                                    v-for="seat in row.rightSeats"
                                    :key="seat.seat_code"
                                    type="button"
                                    :disabled="!isSeatInteractive(seat)"
                                    @click="toggleSeat(seat)"
                                    :title="`${seat.seat_code} (${seat.status === 'AVAILABLE' ? 'Tersedia' : 'Terisi'})`"
                                    :class="[seatBtnSizeClass, seatButtonClass(seat)]"
                                >
                                    {{ seat.seat_number }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Rear Zone: VIP 2 Terrace -->
                <div
                    v-if="seatMap.vip2Rows.length > 0"
                    class="mt-3 rounded-2xl border border-[#93C5FD] bg-gradient-to-b from-[#F0F9FF] to-[#DBEAFE]/70 p-2.5"
                >
                    <div class="mb-2 flex items-center justify-between px-1 text-[10.5px] font-extrabold text-[#0F4C81]">
                        <span>ZONA VIP 2 — TERAS BELAKANG ({{ vip2AvailableCount }} kursi tersedia)</span>
                        <span>Baris {{ seatMap.vip2Rows[0]?.rowLabel }}–{{ seatMap.vip2Rows[seatMap.vip2Rows.length - 1]?.rowLabel }}</span>
                    </div>

                    <div class="space-y-1">
                        <div v-for="v2Row in seatMap.vip2Rows" :key="`VIP2-ROW-${v2Row.rowLabel}`" class="flex items-center justify-center gap-1">
                            <div v-if="viewSide === 'ALL' || viewSide === 'LEFT'" class="flex flex-1 items-center justify-end gap-[2px]">
                                <button
                                    v-for="seat in v2Row.leftSeats"
                                    :key="seat.seat_code"
                                    type="button"
                                    :disabled="!isSeatInteractive(seat)"
                                    @click="toggleSeat(seat)"
                                    :title="`${seat.seat_code} (${seat.status === 'AVAILABLE' ? 'Tersedia' : 'Terisi'})`"
                                    :class="[seatBtnSizeClass, seatButtonClass(seat)]"
                                >
                                    {{ seat.seat_number }}
                                </button>
                            </div>

                            <div
                                class="flex h-[24px] w-7 shrink-0 items-center justify-center rounded border border-[#93C5FD] bg-white text-[10px] font-black text-[#1D70B8]"
                            >
                                {{ v2Row.rowLabel }}
                            </div>

                            <div v-if="viewSide === 'ALL' || viewSide === 'RIGHT'" class="flex flex-1 items-center justify-start gap-[2px]">
                                <button
                                    v-for="seat in v2Row.rightSeats"
                                    :key="seat.seat_code"
                                    type="button"
                                    :disabled="!isSeatInteractive(seat)"
                                    @click="toggleSeat(seat)"
                                    :title="`${seat.seat_code} (${seat.status === 'AVAILABLE' ? 'Tersedia' : 'Terisi'})`"
                                    :class="[seatBtnSizeClass, seatButtonClass(seat)]"
                                >
                                    {{ seat.seat_number }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Legend -->
        <div class="mt-2.5 flex flex-wrap items-center justify-center gap-x-4 gap-y-1.5 text-[10.5px] font-semibold text-[#546460]">
            <span class="inline-flex items-center gap-1.5">
                <span class="h-3 w-3 rounded border border-[#F3A8BA] bg-[#FFE4EA]" /> VIP 1 Tersedia (Sayap)
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-3 w-3 rounded border border-[#93C5FD] bg-[#DBEAFE]" /> VIP 2 Tersedia (Belakang)
            </span>
            <span v-if="!readonly" class="inline-flex items-center gap-1.5">
                <span class="h-3 w-3 rounded border border-[#065F46] bg-[#10B981] ring-1 ring-[#F2C24E]" /> Dipilih
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-3 w-3 rounded border border-[#D4DCD9] bg-[#DCE2DF]" /> Terisi / Ditahan
            </span>
        </div>
    </div>
</template>
