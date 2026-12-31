<script setup lang="ts">
import { Armchair, RefreshCw, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export interface VipSeatNode {
    id: number;
    seat_code: string;
    seat_number: number;
    status: 'AVAILABLE' | 'HELD' | 'SOLD' | string;
    tier_code: 'VIP1' | 'VIP2' | 'VVIP' | string;
}

export interface Vip1MapRow {
    rowLabel: string;
    vvipLeft: number;
    vvipRight: number;
    vvipLeftSeats?: VipSeatNode[];
    vvipRightSeats?: VipSeatNode[];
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
    focusTier?: 'VVIP' | 'VIP1' | 'VIP2' | 'ALL' | null;
    embeddedFullscreen?: boolean;
    autoSyncQuantity?: boolean;
    remainingAddQuota?: number;
    vip1AvailableQuota?: number;
    vip2AvailableQuota?: number;
    showStageHeader?: boolean;
    hideTopCard?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    vip1TargetCount: 0,
    vip2TargetCount: 0,
    compact: false,
    readonly: false,
    loadingRefresh: false,
    showRefreshButton: false,
    focusTier: null,
    embeddedFullscreen: false,
    autoSyncQuantity: false,
    remainingAddQuota: 5,
    vip1AvailableQuota: 999,
    vip2AvailableQuota: 999,
    showStageHeader: true,
    hideTopCard: false,
});

const emit = defineEmits<{
    (e: 'update:selectedSeatCodes', codes: string[]): void;
    (e: 'refresh'): void;
}>();

const viewSide = ref<'ALL' | 'LEFT' | 'RIGHT'>('ALL');
const isMobileViewport = ref(false);
const mobileZoneOverride = ref<'ALL' | 'VIP1' | 'VIP2' | null>(null);
const seatScrollRef = ref<HTMLDivElement | null>(null);
const canScrollLeft = ref(false);
const canScrollRight = ref(false);
const replaceNotice = ref<string | null>(null);
let replaceNoticeTimer: ReturnType<typeof setTimeout> | null = null;

function showReplaceNotice(message: string) {
    replaceNotice.value = message;
    if (replaceNoticeTimer) {
        clearTimeout(replaceNoticeTimer);
    }
    replaceNoticeTimer = setTimeout(() => {
        replaceNotice.value = null;
    }, 3200);
}

function updateScrollEdges() {
    const el = seatScrollRef.value;
    if (!el) {
        canScrollLeft.value = false;
        canScrollRight.value = false;
        return;
    }
    canScrollLeft.value = el.scrollLeft > 6;
    canScrollRight.value = el.scrollLeft + el.clientWidth < el.scrollWidth - 6;
}

let mobileMql: MediaQueryList | null = null;
const syncViewport = () => {
    const mobile = window.innerWidth < 640;
    isMobileViewport.value = mobile;
    void nextTick(() => {
        if (seatScrollRef.value && mobile && viewSide.value === 'ALL') {
            const el = seatScrollRef.value;
            el.scrollLeft = Math.max(0, Math.round((el.scrollWidth - el.clientWidth) / 2));
        }
        updateScrollEdges();
    });
};

onMounted(() => {
    syncViewport();
    mobileMql = window.matchMedia('(max-width: 639px)');
    mobileMql.addEventListener('change', syncViewport);
    window.addEventListener('resize', updateScrollEdges);
});

onBeforeUnmount(() => {
    mobileMql?.removeEventListener('change', syncViewport);
    window.removeEventListener('resize', updateScrollEdges);
    if (replaceNoticeTimer) {
        clearTimeout(replaceNoticeTimer);
    }
});

watch([viewSide, mobileZoneOverride], async () => {
    await nextTick();
    if (seatScrollRef.value) {
        const el = seatScrollRef.value;
        el.scrollLeft = viewSide.value === 'ALL' ? Math.max(0, Math.round((el.scrollWidth - el.clientWidth) / 2)) : 0;
    }
    updateScrollEdges();
});

watch([() => props.vip1TargetCount, () => props.vip2TargetCount, () => props.focusTier], () => {
    mobileZoneOverride.value = null;
});

const activeMobileZone = computed<'ALL' | 'VIP1' | 'VIP2'>(() => {
    if (!isMobileViewport.value) {
        return 'ALL';
    }
    if (props.focusTier === 'VVIP' || props.focusTier === 'VIP1' || props.focusTier === 'VIP2') {
        return 'ALL';
    }
    if (mobileZoneOverride.value) {
        return mobileZoneOverride.value;
    }
    return 'ALL';
});

const showVip1Zone = computed(() => !isMobileViewport.value || activeMobileZone.value === 'ALL' || activeMobileZone.value === 'VIP1');
const showVip2Zone = computed(
    () => props.seatMap.vip2Rows.length > 0 && (!isMobileViewport.value || activeMobileZone.value === 'ALL' || activeMobileZone.value === 'VIP2'),
);

const selectedSet = computed(() => new Set(props.selectedSeatCodes));

const vip1Selected = computed(() => props.selectedSeatCodes.filter((c) => c.startsWith('VIP1-')));
const vip2Selected = computed(() => props.selectedSeatCodes.filter((c) => c.startsWith('VIP2-')));

function getVvipSideSeats(row: Vip1MapRow, side: 'LEFT' | 'RIGHT'): VipSeatNode[] {
    const provided = side === 'LEFT' ? row.vvipLeftSeats : row.vvipRightSeats;
    if (provided && provided.length > 0) {
        return provided;
    }
    const count = side === 'LEFT' ? row.vvipLeft : row.vvipRight;
    if (!count || count < 1) {
        return [];
    }
    const sideCode = side === 'LEFT' ? 'L' : 'R';
    return Array.from({ length: count }, (_, idx) => ({
        id: -(idx + 1),
        seat_code: `VVIP-${row.rowLabel}-${sideCode}${idx + 1}`,
        seat_number: idx + 1,
        status: 'AVAILABLE',
        tier_code: 'VVIP',
    }));
}

const vvipTotalCount = computed(() =>
    props.seatMap.vip1Rows.reduce((sum, r) => sum + getVvipSideSeats(r, 'LEFT').length + getVvipSideSeats(r, 'RIGHT').length, 0),
);

const vvipAvailableCount = computed(() =>
    props.seatMap.vip1Rows.reduce((sum, r) => {
        const leftAvail = getVvipSideSeats(r, 'LEFT').filter((s) => s.status === 'AVAILABLE').length;
        const rightAvail = getVvipSideSeats(r, 'RIGHT').filter((s) => s.status === 'AVAILABLE').length;
        return sum + leftAvail + rightAvail;
    }, 0),
);

const vvipLeftAvailableCount = computed(() =>
    props.seatMap.vip1Rows.reduce((sum, r) => sum + getVvipSideSeats(r, 'LEFT').filter((s) => s.status === 'AVAILABLE').length, 0),
);

const vvipRightAvailableCount = computed(() =>
    props.seatMap.vip1Rows.reduce((sum, r) => sum + getVvipSideSeats(r, 'RIGHT').filter((s) => s.status === 'AVAILABLE').length, 0),
);

const vip1TotalCount = computed(() => props.seatMap.vip1Rows.reduce((sum, r) => sum + r.leftSeats.length + r.rightSeats.length, 0));

const vip1AvailableCount = computed(() =>
    props.seatMap.vip1Rows.reduce(
        (sum, r) => sum + r.leftSeats.filter((s) => s.status === 'AVAILABLE').length + r.rightSeats.filter((s) => s.status === 'AVAILABLE').length,
        0,
    ),
);

const vip2TotalCount = computed(() => props.seatMap.vip2Rows.reduce((sum, r) => sum + r.leftSeats.length + r.rightSeats.length, 0));

const vip2AvailableCount = computed(() =>
    props.seatMap.vip2Rows.reduce(
        (sum, r) => sum + r.leftSeats.filter((s) => s.status === 'AVAILABLE').length + r.rightSeats.filter((s) => s.status === 'AVAILABLE').length,
        0,
    ),
);

const vvipFirstRowLabel = computed(() => {
    const row = props.seatMap.vip1Rows.find((r) => getVvipSideSeats(r, 'LEFT').length > 0 || getVvipSideSeats(r, 'RIGHT').length > 0);
    return row?.rowLabel ?? 'A';
});
const vvipLastRowLabel = computed(() => {
    const rows = props.seatMap.vip1Rows.filter((r) => getVvipSideSeats(r, 'LEFT').length > 0 || getVvipSideSeats(r, 'RIGHT').length > 0);
    return rows[rows.length - 1]?.rowLabel ?? 'F';
});
const vip1FirstRowLabel = computed(() => props.seatMap.vip1Rows.find((r) => r.leftSeats.length > 0 || r.rightSeats.length > 0)?.rowLabel ?? 'D');
const vip1LastRowLabel = computed(() => {
    const rows = props.seatMap.vip1Rows.filter((r) => r.leftSeats.length > 0 || r.rightSeats.length > 0);
    return rows[rows.length - 1]?.rowLabel ?? 'J';
});
const vip2FirstRowLabel = computed(() => props.seatMap.vip2Rows[0]?.rowLabel ?? 'K');
const vip2LastRowLabel = computed(() => props.seatMap.vip2Rows[props.seatMap.vip2Rows.length - 1]?.rowLabel ?? 'O');
const maxLeftFrontCols = computed(() => Math.max(1, ...props.seatMap.vip1Rows.map((r) => r.leftSeats.length + getVvipSideSeats(r, 'LEFT').length)));
const maxRightFrontCols = computed(() =>
    Math.max(1, ...props.seatMap.vip1Rows.map((r) => r.rightSeats.length + getVvipSideSeats(r, 'RIGHT').length)),
);

function isTierFocused(tierCode: string): boolean {
    if (props.focusTier === 'VVIP') return tierCode === 'VVIP';
    if (props.focusTier === 'VIP1') return tierCode === 'VIP1';
    if (props.focusTier === 'VIP2') return tierCode === 'VIP2';
    return tierCode === 'VIP1' || tierCode === 'VIP2' || tierCode === 'VVIP';
}

function isSeatAllowedByFocus(seat: VipSeatNode): boolean {
    if (seat.tier_code === 'VVIP') return false;
    if (props.focusTier === 'VIP1') return seat.tier_code === 'VIP1';
    if (props.focusTier === 'VIP2') return seat.tier_code === 'VIP2';
    if (props.focusTier === 'VVIP') return false;
    return true;
}

function isSeatInteractive(seat: VipSeatNode): boolean {
    if (props.readonly || seat.status !== 'AVAILABLE' || !isSeatAllowedByFocus(seat)) {
        return false;
    }
    if (props.autoSyncQuantity) {
        return seat.tier_code === 'VIP1' || seat.tier_code === 'VIP2';
    }
    if (seat.tier_code === 'VIP1') {
        return props.vip1TargetCount > 0;
    }
    if (seat.tier_code === 'VIP2') {
        return props.vip2TargetCount > 0;
    }
    return false;
}

function handleVvipSeatClick() {
    if (props.focusTier === 'VVIP' || !props.focusTier || props.focusTier === 'ALL') {
        showReplaceNotice('Kursi VVIP ditentukan otomatis oleh panitia untuk posisi baris depan terbaik.');
    }
}

function toggleSeat(seat: VipSeatNode) {
    if (!isSeatInteractive(seat)) {
        return;
    }

    const code = seat.seat_code;
    const isVip1 = seat.tier_code === 'VIP1';
    const tierLimit = isVip1 ? props.vip1TargetCount : props.vip2TargetCount;
    const tierAvail = isVip1 ? props.vip1AvailableQuota : props.vip2AvailableQuota;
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
    if (props.autoSyncQuantity) {
        const nextCount = currentForTier.length + 1;
        if (nextCount <= tierLimit) {
            nextForTier = [...currentForTier, code];
        } else if (props.remainingAddQuota > 0 && nextCount <= tierAvail) {
            nextForTier = [...currentForTier, code];
        } else if (tierLimit === 1 && currentForTier.length === 1) {
            showReplaceNotice(`Kursi ${currentForTier[0]} diganti ke ${code}`);
            nextForTier = [code];
        } else if (currentForTier.length >= tierLimit && tierLimit > 0) {
            const replaced = currentForTier[0];
            showReplaceNotice(`Kuota penuh — ${replaced} diganti ke ${code}`);
            nextForTier = [...currentForTier.slice(currentForTier.length - tierLimit + 1), code];
        } else {
            showReplaceNotice(
                nextCount > tierAvail
                    ? `Sisa kuota ${isVip1 ? 'VIP 1' : 'VIP 2'} tinggal ${tierAvail} kursi.`
                    : 'Maksimal gabungan 5 tiket dalam 1 transaksi.',
            );
            return;
        }
    } else if (tierLimit === 1) {
        if (currentForTier.length === 1 && currentForTier[0] !== code) {
            showReplaceNotice(`Kursi ${currentForTier[0]} diganti ke ${code}`);
        }
        nextForTier = [code];
    } else if (currentForTier.length >= tierLimit) {
        // FIFO replace oldest seat in the same tier when already at required count
        const replaced = currentForTier[0];
        showReplaceNotice(`Kuota penuh — ${replaced} diganti ke ${code}`);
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
    const focused = isTierFocused(seat.tier_code);

    if (isSelected && !props.readonly) {
        return 'border-[#9A4D10] bg-gradient-to-b from-[#F47B25] to-[#D96B27] text-white shadow-[0_3px_0_#9A4D10] ring-2 ring-[#FDE68A] cursor-pointer -translate-y-0.5';
    }

    if (seat.status !== 'AVAILABLE') {
        if (seat.tier_code === 'VVIP' && seat.status === 'HELD') {
            return focused
                ? 'border-[#D6C5A3] bg-gradient-to-b from-[#F5EFE2] to-[#E9DFC8] text-[#8A7552] shadow-[0_2px_0_#C7B898] cursor-not-allowed opacity-90'
                : 'border-[#D6C5A3]/50 bg-[#F5EFE2]/50 text-[#8A7552]/45 opacity-45 cursor-not-allowed';
        }
        return focused
            ? 'border-[#D4DCD9] bg-gradient-to-b from-[#ECEFED] to-[#DCE2DF] text-[#95A19D] shadow-[0_2px_0_#BFC9C5] opacity-75 cursor-not-allowed'
            : 'border-[#D4DCD9]/60 bg-[#ECEFED]/55 text-[#95A19D]/55 opacity-45 cursor-not-allowed';
    }

    if (seat.tier_code === 'VVIP') {
        if (props.focusTier === 'VIP1' || props.focusTier === 'VIP2') {
            return 'border-[#E2BA64]/35 bg-[#FFFDF7]/45 text-[#8B5A12]/35 opacity-45 cursor-not-allowed';
        }
        return 'border-[#E2BA64] bg-gradient-to-b from-white via-[#FFFDF7] to-[#FCF0CF] text-[#8B5A12] shadow-[0_3px_0_#D4A64A,0_4px_10px_rgba(154,110,20,0.10)] cursor-default hover:border-[#D4A024]';
    }

    if (!focused) {
        return seat.tier_code === 'VIP1'
            ? 'border-[#B91C1C]/15 bg-[#FDF4F4]/45 text-[#991B1B]/35 opacity-45 cursor-not-allowed'
            : 'border-[#155E95]/15 bg-[#F2F8FD]/45 text-[#155E95]/35 opacity-45 cursor-not-allowed';
    }

    if (props.readonly) {
        return seat.tier_code === 'VIP1'
            ? 'border-[#E6A3A3] bg-gradient-to-b from-white via-[#FDF4F4] to-[#FEE2E2] text-[#991B1B] shadow-[0_2px_0_#DFA0A0] cursor-default'
            : 'border-[#9CC3E4] bg-gradient-to-b from-white via-[#F2F8FD] to-[#E0F2FE] text-[#155E95] shadow-[0_2px_0_#8BB8DF] cursor-default';
    }

    if (!interactive) {
        return seat.tier_code === 'VIP1'
            ? 'border-[#B91C1C]/15 bg-[#FDF4F4]/45 text-[#991B1B]/35 opacity-45 cursor-not-allowed'
            : 'border-[#155E95]/15 bg-[#F2F8FD]/45 text-[#155E95]/35 opacity-45 cursor-not-allowed';
    }

    if (seat.tier_code === 'VIP1') {
        return 'border-[#E6A3A3] bg-gradient-to-b from-white via-[#FDF4F4] to-[#FEE2E2] text-[#991B1B] shadow-[0_3px_0_#DFA0A0] cursor-pointer hover:-translate-y-0.5 hover:border-[#991B1B] hover:bg-[#FEE2E2] active:translate-y-0';
    }

    return 'border-[#9CC3E4] bg-gradient-to-b from-white via-[#F2F8FD] to-[#E0F2FE] text-[#155E95] shadow-[0_3px_0_#8BB8DF] cursor-pointer hover:-translate-y-0.5 hover:border-[#155E95] hover:bg-[#E0F2FE] active:translate-y-0';
}

const totalRequired = computed(() => props.vip1TargetCount + props.vip2TargetCount);
const isMobileWingZoom = computed(() => isMobileViewport.value && viewSide.value !== 'ALL');
const seatBtnSizeClass = computed(() => {
    if (isMobileWingZoom.value) {
        return 'h-[34px] w-[30px] rounded-b-[6px] rounded-t-[8px] border border-t-[3px] text-[11px] font-extrabold tabular-nums transition sm:h-[30px] sm:w-auto sm:min-w-[16px] sm:flex-1 sm:text-[10px]';
    }
    return props.compact
        ? 'h-[30px] w-[24px] rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10.5px] font-extrabold tabular-nums transition sm:h-[25px] sm:w-auto sm:min-w-[16px] sm:flex-1 sm:rounded-b-[4px] sm:rounded-t-[6px] sm:text-[9px]'
        : 'h-[30px] w-[24px] rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10.5px] font-extrabold tabular-nums transition sm:h-[30px] sm:w-auto sm:min-w-[18px] sm:flex-1 sm:text-[10px] xl:h-[33px] xl:text-[11px]';
});
const rowBadgeStickyClass = computed(() => {
    if (!isMobileViewport.value) return '';
    if (viewSide.value === 'LEFT') return 'sticky right-0 z-10 shadow-[-6px_0_10px_rgba(255,255,255,0.96)]';
    if (viewSide.value === 'RIGHT') return 'sticky left-0 z-10 shadow-[6px_0_10px_rgba(255,255,255,0.96)]';
    return '';
});
</script>

<template>
    <div :class="embeddedFullscreen ? 'space-y-2.5 bg-white' : 'space-y-3.5'">
        <!-- Top Status, Legend & Controls -->
        <div
            v-if="!hideTopCard"
            :class="
                embeddedFullscreen
                    ? 'flex flex-wrap items-center justify-between gap-2 pb-1'
                    : 'flex flex-col justify-between gap-3.5 rounded-3xl bg-white p-4 shadow-[0_14px_40px_rgba(16,42,35,0.05)] ring-1 ring-black/[0.06] sm:p-5 lg:flex-row lg:items-center'
            "
        >
            <div v-if="!embeddedFullscreen" class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Graha Cakrawala UM</span>
                    <span
                        v-if="focusTier === 'VVIP'"
                        class="rounded-full bg-[#FCF2DC] px-2.5 py-0.5 text-[10px] font-extrabold text-[#9A6E14] ring-1 ring-[#EAD8A6]"
                    >
                        VVIP · Diatur Panitia
                    </span>
                    <span
                        v-if="!readonly && vip1TargetCount > 0 && (!focusTier || focusTier === 'VIP1' || focusTier === 'ALL')"
                        :class="[
                            'rounded-full px-2.5 py-0.5 text-[10.5px] font-extrabold tabular-nums',
                            vip1Selected.length === vip1TargetCount
                                ? 'bg-[#FFF3E8] text-[#D96B27] ring-1 ring-[#F47B25]/40'
                                : 'bg-[#FEE2E2] text-[#991B1B] ring-1 ring-[#B91C1C]/30',
                        ]"
                    >
                        VIP 1: {{ vip1Selected.length }} / {{ vip1TargetCount }}
                    </span>
                    <span
                        v-if="!readonly && vip2TargetCount > 0 && (!focusTier || focusTier === 'VIP2' || focusTier === 'ALL')"
                        :class="[
                            'rounded-full px-2.5 py-0.5 text-[10.5px] font-extrabold tabular-nums',
                            vip2Selected.length === vip2TargetCount
                                ? 'bg-[#FFF3E8] text-[#D96B27] ring-1 ring-[#F47B25]/40'
                                : 'bg-[#E0F2FE] text-[#075985] ring-1 ring-[#155E95]/30',
                        ]"
                    >
                        VIP 2: {{ vip2Selected.length }} / {{ vip2TargetCount }}
                    </span>
                </div>
                <h3 class="mt-0.5 text-lg font-extrabold tracking-tight text-[#14201E] sm:text-xl">
                    {{
                        focusTier === 'VVIP'
                            ? 'Denah Auditorium VVIP & VIP'
                            : readonly
                              ? 'Denah Kursi Auditorium (Pratinjau)'
                              : 'Denah Kursi Auditorium'
                    }}
                </h3>
                <p class="mt-0.5 text-[11.5px] leading-relaxed text-[#546460]">
                    <template v-if="focusTier === 'VVIP'">
                        Zona
                        <strong class="text-[#9A6E14]"
                            >VVIP ({{ vvipAvailableCount }}/{{ vvipTotalCount }} tersedia · Baris {{ vvipFirstRowLabel }}–{{
                                vvipLastRowLabel
                            }})</strong
                        >
                        diatur panitia, diapit Sayap <strong class="text-[#991B1B]">VIP 1</strong> &amp; belakang
                        <strong class="text-[#155E95]">VIP 2</strong>.
                    </template>
                    <template v-else-if="readonly">
                        Pratinjau posisi kursi (hanya baca).
                        <span v-if="!focusTier || focusTier === 'VIP1' || focusTier === 'ALL'"
                            >Zona <strong>VIP 1</strong> ({{ vip1AvailableCount }} tersedia){{
                                !focusTier || focusTier === 'ALL' ? ' · ' : '.'
                            }}</span
                        >
                        <span v-if="!focusTier || focusTier === 'VIP2' || focusTier === 'ALL'">
                            Zona <strong>VIP 2</strong> ({{ vip2AvailableCount }} tersedia).</span
                        >
                    </template>
                    <template v-else-if="focusTier === 'VIP1'">
                        Klik kursi tersedia pada zona <strong class="text-[#991B1B]">VIP 1</strong> (Sayap &amp; Baris {{ vip1FirstRowLabel }}–{{
                            vip1LastRowLabel
                        }}
                        · {{ vip1AvailableCount }} tersedia). Zona VVIP &amp; VIP 2 dinonaktifkan.
                    </template>
                    <template v-else-if="focusTier === 'VIP2'">
                        Klik kursi tersedia pada zona <strong class="text-[#155E95]">VIP 2</strong> (Baris Belakang {{ vip2FirstRowLabel }}–{{
                            vip2LastRowLabel
                        }}
                        · {{ vip2AvailableCount }} tersedia). Zona VVIP &amp; VIP 1 dinonaktifkan.
                    </template>
                    <template v-else-if="totalRequired > 0">
                        Klik kursi tersedia pada zona pilihan Anda ({{ vip1AvailableCount }} VIP 1 · {{ vip2AvailableCount }} VIP 2).
                    </template>
                    <template v-else-if="autoSyncQuantity && totalRequired === 0">
                        Klik langsung kursi tersedia — jumlah tiket otomatis bertambah sesuai kursi pilihan.
                    </template>
                    <template v-else> Denah kursi VIP 1 &amp; VIP 2 (VVIP baris terdepan). </template>
                </p>
            </div>

            <div class="flex w-full shrink-0 flex-col items-stretch gap-2 lg:w-auto lg:items-end">
                <!-- Legend inside Header matching VvipSeatMap -->
                <div
                    v-if="!embeddedFullscreen"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[10.5px] font-bold text-[#3F514E] lg:justify-end"
                >
                    <span class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#E2BA64] bg-[#FCF0CF] shadow-[0_2px_0_#D4A64A]" />
                        <span>VVIP Tersedia</span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#E6A3A3] bg-[#FEE2E2]" />
                        <span>Sayap VIP 1</span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#9CC3E4] bg-[#E0F2FE]" />
                        <span>Belakang VIP 2</span>
                    </span>
                    <span v-if="!readonly && focusTier !== 'VVIP'" class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#9A4D10] bg-[#F47B25] ring-1 ring-[#FDE68A]" />
                        <span>Dipilih</span>
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#D4DCD9] bg-[#DCE2DF]" />
                        <span>Terisi</span>
                    </span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 sm:justify-end">
                    <!-- Mobile Zone Filter Pills (< 640px, shown only when not locked to a single tier tab) -->
                    <div
                        v-if="isMobileViewport && seatMap.vip2Rows.length > 0 && (!focusTier || focusTier === 'ALL')"
                        class="inline-flex rounded-full bg-[#F2F5F4] p-0.5 text-[10.5px] font-bold"
                    >
                        <button
                            type="button"
                            @click="mobileZoneOverride = 'VIP1'"
                            :class="[
                                'cursor-pointer rounded-full px-2.5 py-1 transition',
                                activeMobileZone === 'VIP1' ? 'shadow-2xs bg-white text-[#991B1B]' : 'text-[#5C6B68]',
                            ]"
                        >
                            VIP 1
                        </button>
                        <button
                            type="button"
                            @click="mobileZoneOverride = 'VIP2'"
                            :class="[
                                'cursor-pointer rounded-full px-2.5 py-1 transition',
                                activeMobileZone === 'VIP2' ? 'shadow-2xs bg-white text-[#155E95]' : 'text-[#5C6B68]',
                            ]"
                        >
                            VIP 2
                        </button>
                        <button
                            type="button"
                            @click="mobileZoneOverride = 'ALL'"
                            :class="[
                                'cursor-pointer rounded-full px-2.5 py-1 transition',
                                activeMobileZone === 'ALL' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-[#5C6B68]',
                            ]"
                        >
                            Semua Zona
                        </button>
                    </div>

                    <div class="inline-flex rounded-full bg-[#F2F5F4] p-1 text-[11px] font-bold ring-1 ring-black/[0.04]">
                        <button
                            type="button"
                            @click="viewSide = 'ALL'"
                            :class="[
                                'cursor-pointer rounded-full px-3 py-1 transition',
                                viewSide === 'ALL' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-[#5C6B68] hover:text-[#14201E]',
                            ]"
                        >
                            Semua
                        </button>
                        <button
                            type="button"
                            @click="viewSide = 'LEFT'"
                            :class="[
                                'cursor-pointer rounded-full px-3 py-1 transition',
                                viewSide === 'LEFT' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-[#5C6B68] hover:text-[#14201E]',
                            ]"
                        >
                            Sayap Kiri<template v-if="focusTier === 'VVIP'"> ({{ vvipLeftAvailableCount }})</template>
                        </button>
                        <button
                            type="button"
                            @click="viewSide = 'RIGHT'"
                            :class="[
                                'cursor-pointer rounded-full px-3 py-1 transition',
                                viewSide === 'RIGHT' ? 'shadow-2xs bg-white text-[#D96B27]' : 'text-[#5C6B68] hover:text-[#14201E]',
                            ]"
                        >
                            Sayap Kanan<template v-if="focusTier === 'VVIP'"> ({{ vvipRightAvailableCount }})</template>
                        </button>
                    </div>

                    <button
                        v-if="showRefreshButton"
                        type="button"
                        @click="emit('refresh')"
                        :disabled="loadingRefresh"
                        title="Segarkan ketersediaan kursi terbaru"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-[#DCE3E0] bg-[#FAFBF9] px-3 py-1.5 text-[11px] font-bold text-[#2E3C39] transition hover:border-[#F47B25]/35 hover:bg-[#FFF7EF] hover:text-[#D96B27] disabled:opacity-50"
                    >
                        <RefreshCw :class="['h-3 w-3', loadingRefresh ? 'animate-spin' : '']" />
                        <span>Segarkan</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Selected Seats Chips -->
        <div
            v-if="!readonly && !embeddedFullscreen && selectedSeatCodes.length > 0"
            class="flex flex-wrap items-center gap-1.5 rounded-2xl bg-[#FFF7EF] px-3.5 py-2.5 text-[11px] ring-1 ring-[#F47B25]/25"
        >
            <span class="font-extrabold text-[#9A4D10]">Kursi Dipilih:</span>
            <button
                v-for="code in selectedSeatCodes"
                :key="code"
                type="button"
                @click="removeSeatCode(code)"
                class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-white px-2.5 py-0.5 font-mono text-[10.5px] font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/35 transition hover:bg-[#FDF4F4] hover:text-[#991B1B]"
            >
                <span>{{ code }}</span>
                <X class="h-3 w-3" />
            </button>
        </div>

        <!-- FIFO / VVIP Info Micro-Feedback -->
        <div
            v-if="replaceNotice"
            class="flex items-center justify-between gap-2 rounded-2xl border border-[#D4A024]/40 bg-[#FDF9EE] px-3.5 py-2 text-[11px] font-bold text-[#9A6E14]"
        >
            <span>{{ replaceNotice }}</span>
            <button type="button" @click="replaceNotice = null" class="cursor-pointer text-[#9A6E14]/70 hover:text-[#9A6E14]">
                <X class="h-3.5 w-3.5" />
            </button>
        </div>

        <!-- 3D Auditorium Perspective Stage & Deck Container (Matching /parent/vvip) -->
        <section
            :class="[
                'relative overflow-hidden',
                embeddedFullscreen
                    ? 'rounded-2xl border border-[#D4A024]/25 bg-gradient-to-b from-[#2A1910] via-[#4A2B19] to-[#FAF6EE] p-2.5'
                    : 'rounded-3xl border border-[#D4A024]/25 bg-gradient-to-b from-[#2A1910] via-[#4A2B19] to-[#FAF6EE] p-3.5 shadow-[0_24px_60px_rgba(42,25,16,0.14)] sm:p-5',
            ]"
        >
            <!-- Ambient Stage Spotlight Glow -->
            <div
                class="pointer-events-none absolute inset-x-0 top-0 h-40 bg-[radial-gradient(ellipse_at_top,rgba(242,194,78,0.32),transparent_72%)]"
            />
            <div
                class="pointer-events-none absolute left-1/2 top-10 h-28 w-[85%] -translate-x-1/2 bg-[radial-gradient(ellipse_at_top,rgba(244,123,37,0.22),transparent_75%)]"
            />

            <!-- 3D Theater Stage -->
            <div v-if="showStageHeader" :class="['relative mx-auto [perspective:900px]', embeddedFullscreen ? 'max-w-lg' : 'max-w-3xl']">
                <div
                    :class="[
                        'mx-auto rounded-2xl border border-[#F2C24E]/45 bg-gradient-to-b from-[#3B2315] via-[#26160C] to-[#160B05] text-center shadow-[0_14px_30px_rgba(0,0,0,0.45)] [transform:rotateX(24deg)]',
                        embeddedFullscreen ? 'px-3 py-2' : 'px-4 py-2.5 sm:px-8 sm:py-3.5',
                    ]"
                >
                    <div class="text-[9px] font-extrabold uppercase tracking-[0.28em] text-[#F2C24E]/80">Area Penampil</div>
                    <div
                        :class="[
                            'mt-0.5 font-extrabold uppercase tracking-[0.22em] text-[#F2C24E]',
                            embeddedFullscreen ? 'text-[11px]' : 'text-xs sm:text-sm',
                        ]"
                    >
                        {{
                            viewSide === 'ALL'
                                ? 'PANGGUNG UTAMA GALAKSI 2027'
                                : viewSide === 'LEFT'
                                  ? 'PANGGUNG UTAMA (SAYAP KIRI)'
                                  : 'PANGGUNG UTAMA (SAYAP KANAN)'
                        }}
                    </div>
                </div>
                <div class="mx-auto h-2 w-[86%] rounded-b-xl bg-gradient-to-r from-transparent via-[#D4A024]/70 to-transparent blur-[1px]" />
                <p v-if="!embeddedFullscreen" class="mt-2 text-center text-[11px] font-semibold text-amber-100/90">
                    Segitiga Terbalik VVIP ({{ vvipTotalCount }} Kursi · Baris {{ vvipFirstRowLabel }}–{{ vvipLastRowLabel }}) · Sayap VIP 1 &amp;
                    Belakang VIP 2
                </p>
            </div>

            <!-- White Rounded Auditorium Seating Deck -->
            <div
                :class="[
                    'relative rounded-3xl bg-white/95 shadow-[0_20px_50px_rgba(42,25,16,0.10)] ring-1 ring-black/[0.06]',
                    embeddedFullscreen ? 'mt-2.5 p-2.5' : 'mt-4 p-3.5 sm:p-5',
                ]"
            >
                <!-- Mobile Compact Single-Line Zone Bar (< 640px) -->
                <div class="mb-2.5 flex items-center justify-between gap-2 border-b border-[#EEF1EF] pb-2 text-[10.5px] font-extrabold sm:hidden">
                    <template v-if="viewSide === 'ALL'">
                        <span :class="isTierFocused('VIP1') ? 'text-[#9F1239]' : 'text-[#9F1239]/50'"> VIP 1 ({{ vip1AvailableCount }}) </span>
                        <span
                            :class="[
                                'inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[10px] font-extrabold tracking-wide',
                                isTierFocused('VVIP') ? 'bg-[#FCF2DC] text-[#9A6E14] ring-1 ring-[#EAD8A6]' : 'bg-[#F2F5F4] text-[#546460]/75',
                            ]"
                        >
                            VVIP ({{ vvipTotalCount }}) · Baris {{ vvipFirstRowLabel }}–{{ vvipLastRowLabel }}
                        </span>
                        <span :class="isTierFocused('VIP2') ? 'text-[#155E95]' : 'text-[#155E95]/50'"> VIP 2 ({{ vip2AvailableCount }}) </span>
                    </template>
                    <template v-else>
                        <span
                            :class="[
                                'inline-flex w-full items-center justify-center gap-1.5 rounded-full px-3 py-1 text-[10.5px] font-extrabold tracking-wide',
                                isTierFocused('VVIP') ? 'bg-[#FCF2DC] text-[#9A6E14] ring-1 ring-[#EAD8A6]' : 'bg-[#F2F5F4] text-[#546460]',
                            ]"
                        >
                            <Armchair class="h-3.5 w-3.5 shrink-0" />
                            <span>
                                {{
                                    viewSide === 'LEFT'
                                        ? `Sayap Kiri · Baris ${vvipFirstRowLabel}–${vip1LastRowLabel}`
                                        : `Sayap Kanan · Baris ${vvipFirstRowLabel}–${vip1LastRowLabel}`
                                }}
                            </span>
                        </span>
                    </template>
                </div>

                <!-- Desktop Zone Status Banner Header (>= 640px) -->
                <div class="mb-3 hidden flex-wrap items-center justify-between gap-2 border-b border-[#EEF1EF] pb-2.5 text-xs sm:flex">
                    <div
                        v-if="viewSide !== 'RIGHT'"
                        :class="[
                            'flex items-center gap-1.5 font-extrabold transition-opacity',
                            isTierFocused('VIP1') ? 'text-[#9F1239]' : 'text-[#9F1239]/45',
                        ]"
                    >
                        <span class="h-2.5 w-2.5 rounded border border-rose-300 bg-rose-100" />
                        <span>VIP 1 · Baris {{ vip1FirstRowLabel }}–{{ vip1LastRowLabel }} ({{ vip1AvailableCount }}/{{ vip1TotalCount }})</span>
                    </div>
                    <span
                        :class="[
                            'mx-auto flex items-center gap-1.5 rounded-full px-3 py-1 text-[10.5px] font-extrabold uppercase tracking-wider transition-opacity',
                            isTierFocused('VVIP') ? 'bg-[#FCF2DC] text-[#9A6E14] ring-1 ring-[#EAD8A6]' : 'bg-[#F2F5F4] text-[#546460]/70',
                        ]"
                    >
                        <Armchair v-if="viewSide !== 'ALL'" class="h-3.5 w-3.5" />
                        <span>
                            {{
                                viewSide === 'LEFT'
                                    ? `Sayap Kiri · Baris ${vvipFirstRowLabel}–${vip1LastRowLabel} (Lorong di kanan)`
                                    : viewSide === 'RIGHT'
                                      ? `Sayap Kanan · Baris ${vvipFirstRowLabel}–${vip1LastRowLabel} (Lorong di kiri)`
                                      : `Zona VVIP Segitiga Terbalik (${vvipTotalCount} Kursi · Baris ${vvipFirstRowLabel}–${vvipLastRowLabel}) · Lorong Tengah`
                            }}
                        </span>
                    </span>
                    <div
                        v-if="viewSide !== 'LEFT'"
                        :class="[
                            'flex items-center gap-1.5 font-extrabold transition-opacity',
                            isTierFocused('VIP1') ? 'text-[#9F1239]' : 'text-[#9F1239]/45',
                        ]"
                    >
                        <span>VIP 1 · Baris {{ vip1FirstRowLabel }}–{{ vip1LastRowLabel }} ({{ vip1AvailableCount }}/{{ vip1TotalCount }})</span>
                        <span class="h-2.5 w-2.5 rounded border border-rose-300 bg-rose-100" />
                    </div>
                </div>

                <!-- Wing Orientation Guide -->
                <div class="mb-2 flex items-center justify-between px-1 text-[10px] font-semibold text-[#60706D]">
                    <span>{{ viewSide === 'RIGHT' ? '← Tengah / Lorong Utama' : '← Sisi Kiri Luar' }}</span>
                    <span v-if="canScrollLeft || canScrollRight" class="font-bold text-[#D96B27]">Geser menyamping →</span>
                    <span v-else-if="viewSide === 'LEFT'" class="font-bold text-[#D96B27]">Sisi Kiri Panggung</span>
                    <span v-else-if="viewSide === 'RIGHT'" class="font-bold text-[#D96B27]">Sisi Kanan Panggung</span>
                    <span>{{ viewSide === 'LEFT' ? 'Tengah / Lorong Utama →' : 'Sisi Kanan Luar →' }}</span>
                </div>

                <!-- Scrollable Auditorium Grid with Horizontal Edge Indicators -->
                <div class="relative">
                    <div
                        v-if="canScrollLeft"
                        class="pointer-events-none absolute inset-y-0 left-0 z-20 w-5 bg-gradient-to-r from-white/95 to-transparent"
                    />
                    <div
                        v-if="canScrollRight"
                        class="pointer-events-none absolute inset-y-0 right-0 z-20 w-5 bg-gradient-to-l from-white/95 to-transparent"
                    />
                    <div ref="seatScrollRef" @scroll="updateScrollEdges" class="galaksi-scrollbar overflow-x-auto overscroll-x-contain pb-2">
                        <div
                            :class="[
                                'px-0.5',
                                isMobileViewport
                                    ? viewSide === 'ALL'
                                        ? 'mx-auto w-max min-w-full'
                                        : viewSide === 'LEFT'
                                          ? 'mr-auto w-max'
                                          : 'ml-auto w-max'
                                    : viewSide === 'ALL'
                                      ? compact
                                          ? 'w-full min-w-[780px]'
                                          : 'w-full min-w-[920px]'
                                      : 'w-full min-w-[460px]',
                            ]"
                        >
                            <!-- Rows A..J: Front VVIP Inverted-Triangle Rows + VIP 1 Wings & Rear Rows -->
                            <div v-if="showVip1Zone" class="space-y-1.5 sm:space-y-1">
                                <div v-for="row in seatMap.vip1Rows" :key="`VIP1-ROW-${row.rowLabel}`" class="flex items-center justify-center gap-1">
                                    <!-- Left Wing: VIP 1 (outer left) + VVIP (center aisle) -->
                                    <div v-if="viewSide === 'ALL' || viewSide === 'LEFT'" class="flex flex-1 items-center justify-end gap-1">
                                        <div
                                            v-if="!isMobileViewport && maxLeftFrontCols > row.leftSeats.length + getVvipSideSeats(row, 'LEFT').length"
                                            :style="{
                                                flex: `${maxLeftFrontCols - row.leftSeats.length - getVvipSideSeats(row, 'LEFT').length} 1 0%`,
                                            }"
                                            aria-hidden="true"
                                        />
                                        <div
                                            v-if="row.leftSeats.length > 0"
                                            :style="!isMobileViewport ? { flex: `${row.leftSeats.length} 1 0%` } : undefined"
                                            :class="[
                                                'flex items-center justify-end rounded-l-lg px-1.5 py-0.5 transition-colors',
                                                isTierFocused('VIP1') ? 'border border-rose-200/80 bg-[#FDF4F4]' : 'bg-[#FDF4F4]/35',
                                                isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2.5px]',
                                            ]"
                                        >
                                            <button
                                                v-for="seat in row.leftSeats"
                                                :key="seat.seat_code"
                                                type="button"
                                                :disabled="!isSeatInteractive(seat)"
                                                @click="toggleSeat(seat)"
                                                :title="
                                                    isTierFocused('VIP1')
                                                        ? `${seat.seat_code} (${seat.status === 'AVAILABLE' ? 'Tersedia' : 'Terisi'})`
                                                        : `${seat.seat_code} (Nonaktif pada mode ini)`
                                                "
                                                :class="[seatBtnSizeClass, seatButtonClass(seat)]"
                                            >
                                                {{ seat.seat_number }}
                                            </button>
                                        </div>
                                        <div
                                            v-if="getVvipSideSeats(row, 'LEFT').length > 0"
                                            :style="!isMobileViewport ? { flex: `${getVvipSideSeats(row, 'LEFT').length} 1 0%` } : undefined"
                                            :class="[
                                                'flex items-center justify-end rounded-l-lg px-1.5 py-0.5 transition-colors',
                                                isTierFocused('VVIP') ? 'border border-r-0 border-[#E8C27A]/70 bg-[#FFFBF0]' : 'bg-[#FFFBF0]/45',
                                                isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2.5px]',
                                            ]"
                                        >
                                            <button
                                                v-for="vseat in getVvipSideSeats(row, 'LEFT')"
                                                :key="vseat.seat_code"
                                                type="button"
                                                :disabled="focusTier === 'VIP1' || focusTier === 'VIP2'"
                                                @click="handleVvipSeatClick"
                                                :title="`${vseat.seat_code} · Kursi VVIP diatur otomatis oleh panitia (${vseat.status === 'AVAILABLE' ? 'Tersedia' : 'Terisi'})`"
                                                :class="[seatBtnSizeClass, seatButtonClass(vseat)]"
                                            >
                                                {{ vseat.seat_number }}
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Row Badge (always on inner center aisle) -->
                                    <div
                                        :class="[
                                            'flex h-[28px] w-7 shrink-0 items-center justify-center rounded-md border border-[#EAD8A6] bg-gradient-to-b from-[#FAF3DF] to-[#F3E5BE] text-[10.5px] font-black text-[#9A6E14] sm:h-[28px] sm:w-8 sm:text-[10.5px] xl:h-[31px]',
                                            rowBadgeStickyClass,
                                        ]"
                                    >
                                        {{ row.rowLabel }}
                                    </div>

                                    <!-- Right Wing: VVIP (center aisle) + VIP 1 (outer right) -->
                                    <div v-if="viewSide === 'ALL' || viewSide === 'RIGHT'" class="flex flex-1 items-center justify-start gap-1">
                                        <div
                                            v-if="getVvipSideSeats(row, 'RIGHT').length > 0"
                                            :style="!isMobileViewport ? { flex: `${getVvipSideSeats(row, 'RIGHT').length} 1 0%` } : undefined"
                                            :class="[
                                                'flex items-center justify-start rounded-r-lg px-1.5 py-0.5 transition-colors',
                                                isTierFocused('VVIP') ? 'border border-l-0 border-[#E8C27A]/70 bg-[#FFFBF0]' : 'bg-[#FFFBF0]/45',
                                                isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2.5px]',
                                            ]"
                                        >
                                            <button
                                                v-for="vseat in getVvipSideSeats(row, 'RIGHT')"
                                                :key="vseat.seat_code"
                                                type="button"
                                                :disabled="focusTier === 'VIP1' || focusTier === 'VIP2'"
                                                @click="handleVvipSeatClick"
                                                :title="`${vseat.seat_code} · Kursi VVIP diatur otomatis oleh panitia (${vseat.status === 'AVAILABLE' ? 'Tersedia' : 'Terisi'})`"
                                                :class="[seatBtnSizeClass, seatButtonClass(vseat)]"
                                            >
                                                {{ vseat.seat_number }}
                                            </button>
                                        </div>
                                        <div
                                            v-if="row.rightSeats.length > 0"
                                            :style="!isMobileViewport ? { flex: `${row.rightSeats.length} 1 0%` } : undefined"
                                            :class="[
                                                'flex items-center justify-start rounded-r-lg px-1.5 py-0.5 transition-colors',
                                                isTierFocused('VIP1') ? 'border border-rose-200/80 bg-[#FDF4F4]' : 'bg-[#FDF4F4]/35',
                                                isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2.5px]',
                                            ]"
                                        >
                                            <button
                                                v-for="seat in row.rightSeats"
                                                :key="seat.seat_code"
                                                type="button"
                                                :disabled="!isSeatInteractive(seat)"
                                                @click="toggleSeat(seat)"
                                                :title="
                                                    isTierFocused('VIP1')
                                                        ? `${seat.seat_code} (${seat.status === 'AVAILABLE' ? 'Tersedia' : 'Terisi'})`
                                                        : `${seat.seat_code} (Nonaktif pada mode ini)`
                                                "
                                                :class="[seatBtnSizeClass, seatButtonClass(seat)]"
                                            >
                                                {{ seat.seat_number }}
                                            </button>
                                        </div>
                                        <div
                                            v-if="
                                                !isMobileViewport && maxRightFrontCols > row.rightSeats.length + getVvipSideSeats(row, 'RIGHT').length
                                            "
                                            :style="{
                                                flex: `${maxRightFrontCols - row.rightSeats.length - getVvipSideSeats(row, 'RIGHT').length} 1 0%`,
                                            }"
                                            aria-hidden="true"
                                        />
                                    </div>
                                </div>
                            </div>

                            <!-- Rear Zone: VIP 2 Terrace -->
                            <div
                                v-if="showVip2Zone"
                                :class="[
                                    'rounded-2xl border p-2.5 transition-colors sm:p-3',
                                    showVip1Zone ? 'mt-3' : '',
                                    isTierFocused('VIP2')
                                        ? 'border-[#93C5FD] bg-gradient-to-b from-[#F0F9FF] via-[#E6F4FE] to-[#DBEAFE]/80'
                                        : 'border-[#93C5FD]/35 bg-[#F2F8FD]/40',
                                ]"
                            >
                                <div
                                    :class="[
                                        'mb-2 flex items-center justify-between gap-4 px-1 text-[10.5px] font-extrabold',
                                        isTierFocused('VIP2') ? 'text-[#0F4C81]' : 'text-[#155E95]/50',
                                    ]"
                                >
                                    <span class="sticky left-2.5 inline-flex items-center gap-1.5 sm:static">
                                        <span class="rounded bg-white px-2 py-0.5 text-[10px] font-black text-[#1D70B8] ring-1 ring-sky-200">
                                            VIP 2
                                        </span>
                                        <span>
                                            ZONA VIP 2 — BARIS BELAKANG ({{ vip2AvailableCount }}/{{ vip2TotalCount }} tersedia)
                                            <template v-if="focusTier === 'VIP1'"> · Nonaktif saat tab VIP 1</template>
                                            <template v-else-if="focusTier === 'VVIP'"> · Nonaktif saat tab VVIP</template>
                                        </span>
                                    </span>
                                    <span class="shrink-0">Baris {{ vip2FirstRowLabel }}–{{ vip2LastRowLabel }}</span>
                                </div>

                                <div class="space-y-1.5 sm:space-y-1">
                                    <div
                                        v-for="v2Row in seatMap.vip2Rows"
                                        :key="`VIP2-ROW-${v2Row.rowLabel}`"
                                        class="flex items-center justify-center gap-1"
                                    >
                                        <div
                                            v-if="viewSide === 'ALL' || viewSide === 'LEFT'"
                                            :class="['flex flex-1 items-center justify-end', isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2px]']"
                                        >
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
                                            :class="[
                                                'flex h-[28px] w-7 shrink-0 items-center justify-center rounded border border-[#93C5FD] bg-white text-[10.5px] font-black text-[#1D70B8] sm:h-[28px] sm:w-8 sm:text-[10.5px] xl:h-[31px]',
                                                rowBadgeStickyClass,
                                            ]"
                                        >
                                            {{ v2Row.rowLabel }}
                                        </div>

                                        <div
                                            v-if="viewSide === 'ALL' || viewSide === 'RIGHT'"
                                            :class="[
                                                'flex flex-1 items-center justify-start',
                                                isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2px]',
                                            ]"
                                        >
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
                </div>

                <!-- Compact Bottom Legend for embedded sheet -->
                <div
                    v-if="embeddedFullscreen"
                    class="mt-2 flex flex-wrap items-center justify-center gap-x-3.5 gap-y-1 text-[10px] font-semibold text-[#546460]"
                >
                    <span class="inline-flex items-center gap-1"> <span class="h-3 w-3 rounded border border-[#E2BA64] bg-[#FCF0CF]" /> VVIP </span>
                    <span class="inline-flex items-center gap-1"> <span class="h-3 w-3 rounded border border-[#E6A3A3] bg-[#FEE2E2]" /> VIP 1 </span>
                    <span class="inline-flex items-center gap-1"> <span class="h-3 w-3 rounded border border-[#9CC3E4] bg-[#E0F2FE]" /> VIP 2 </span>
                    <span v-if="!readonly && focusTier !== 'VVIP'" class="inline-flex items-center gap-1">
                        <span class="h-3 w-3 rounded border border-[#9A4D10] bg-[#F47B25] ring-1 ring-[#FDE68A]" /> Dipilih
                    </span>
                    <span class="inline-flex items-center gap-1"> <span class="h-3 w-3 rounded border border-[#D4DCD9] bg-[#DCE2DF]" /> Terisi </span>
                </div>
            </div>
        </section>
    </div>
</template>
