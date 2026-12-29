<script setup lang="ts">
import { RefreshCw, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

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
    focusTier?: 'VIP1' | 'VIP2' | 'ALL' | null;
    embeddedFullscreen?: boolean;
    autoSyncQuantity?: boolean;
    remainingAddQuota?: number;
    vip1AvailableQuota?: number;
    vip2AvailableQuota?: number;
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
    if (props.focusTier === 'VIP1' || props.focusTier === 'VIP2') {
        return props.focusTier;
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

function isSeatAllowedByFocus(seat: VipSeatNode): boolean {
    if (props.focusTier === 'VIP1') return seat.tier_code === 'VIP1';
    if (props.focusTier === 'VIP2') return seat.tier_code === 'VIP2';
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

    if (isSelected && !props.readonly) {
        return 'border-[#064E3B] bg-gradient-to-b from-[#007B69] to-[#005E50] text-white shadow-[0_3px_0_#064E3B] ring-2 ring-[#F2C24E] cursor-pointer -translate-y-0.5';
    }

    if (seat.status !== 'AVAILABLE') {
        return 'border-[#D4DCD9] bg-gradient-to-b from-[#ECEFED] to-[#DCE2DF] text-[#95A19D] shadow-[0_2px_0_#BFC9C5] opacity-70 cursor-not-allowed';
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
        return 'h-[34px] w-[30px] rounded-b-[6px] rounded-t-[8px] border border-t-[3px] text-[11px] font-extrabold tabular-nums transition sm:h-[27px] sm:w-[21px] sm:text-[10px]';
    }
    return props.compact
        ? 'h-[30px] w-[24px] rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10.5px] font-extrabold tabular-nums transition sm:h-[25px] sm:w-[20px] sm:rounded-b-[4px] sm:rounded-t-[6px] sm:text-[9.5px]'
        : 'h-[30px] w-[24px] rounded-b-[5px] rounded-t-[7px] border border-t-[3px] text-[10.5px] font-extrabold tabular-nums transition sm:h-[27px] sm:w-[21px] sm:text-[10px]';
});
const vvipBlockStyle = (seatCount: number): Record<string, string> | undefined => {
    if (isMobileViewport.value) {
        const mobilePitch = isMobileWingZoom.value ? 36 : 27;
        return { width: `${Math.max(32, seatCount * mobilePitch - 4)}px` };
    }
    const pitch = props.compact ? 22 : 23;
    return { width: `${Math.max(24, seatCount * pitch - 4)}px` };
};
const rowBadgeStickyClass = computed(() => {
    if (!isMobileViewport.value) return '';
    if (viewSide.value === 'LEFT') return 'sticky right-0 z-10 shadow-[-6px_0_10px_rgba(255,255,255,0.96)]';
    if (viewSide.value === 'RIGHT') return 'sticky left-0 z-10 shadow-[6px_0_10px_rgba(255,255,255,0.96)]';
    return '';
});
</script>

<template>
    <div
        :class="
            embeddedFullscreen ? 'bg-white' : 'rounded-3xl border border-[#DCE5E2] bg-white p-3.5 shadow-[0_12px_36px_rgba(16,42,35,0.05)] sm:p-5'
        "
    >
        <!-- Top Status & Controls -->
        <div :class="['flex flex-wrap items-center justify-between gap-2.5', embeddedFullscreen ? 'pb-2.5' : 'border-b border-[#EEF1EF] pb-3']">
            <div v-if="!embeddedFullscreen">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-xs font-extrabold uppercase tracking-[0.14em] text-[#006858]">
                        {{ readonly ? 'Denah Kursi Auditorium (Pratinjau)' : 'Pilih Nomor Kursi Auditorium' }}
                    </h3>
                    <span
                        v-if="!readonly && vip1TargetCount > 0 && (!focusTier || focusTier === 'VIP1' || focusTier === 'ALL')"
                        :class="[
                            'rounded-full px-2.5 py-0.5 text-[10.5px] font-extrabold tabular-nums',
                            vip1Selected.length === vip1TargetCount
                                ? 'bg-[#EBF6F3] text-[#064E3B] ring-1 ring-[#007B69]/35'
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
                                ? 'bg-[#EBF6F3] text-[#064E3B] ring-1 ring-[#007B69]/35'
                                : 'bg-[#E0F2FE] text-[#075985] ring-1 ring-[#155E95]/30',
                        ]"
                    >
                        VIP 2: {{ vip2Selected.length }} / {{ vip2TargetCount }}
                    </span>
                </div>
                <p class="mt-0.5 text-[11px] text-[#60706D]">
                    <template v-if="readonly">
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
                        Klik kursi tersedia pada zona <strong>VIP 1</strong> (Sayap &amp; Baris G–J · {{ vip1AvailableCount }} tersedia).
                    </template>
                    <template v-else-if="focusTier === 'VIP2'">
                        Klik kursi tersedia pada zona <strong>VIP 2</strong> (Baris Belakang K–O · {{ vip2AvailableCount }} tersedia).
                    </template>
                    <template v-else-if="totalRequired > 0">
                        Klik kursi tersedia untuk memilih.
                        <span v-if="vip1TargetCount > 0"
                            >Zona <strong>VIP 1</strong> di Sayap &amp; Baris Belakang VVIP ({{ vip1AvailableCount }} tersedia).</span
                        >
                        <span v-if="vip2TargetCount > 0"> Zona <strong>VIP 2</strong> di Baris Belakang ({{ vip2AvailableCount }} tersedia).</span>
                    </template>
                    <template v-else-if="autoSyncQuantity && totalRequired === 0">
                        Klik langsung kursi tersedia — jumlah tiket otomatis bertambah sesuai kursi pilihan.
                    </template>
                    <template v-else> Preview denah kursi VIP 1 &amp; VIP 2 (VVIP baris terdepan). </template>
                </p>
            </div>

            <div class="flex w-full flex-wrap items-center justify-between gap-1.5 sm:w-auto sm:justify-end">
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
                            activeMobileZone === 'VIP1' ? 'shadow-xs bg-white text-[#991B1B]' : 'text-[#5C6B68]',
                        ]"
                    >
                        VIP 1
                    </button>
                    <button
                        type="button"
                        @click="mobileZoneOverride = 'VIP2'"
                        :class="[
                            'cursor-pointer rounded-full px-2.5 py-1 transition',
                            activeMobileZone === 'VIP2' ? 'shadow-xs bg-white text-[#155E95]' : 'text-[#5C6B68]',
                        ]"
                    >
                        VIP 2
                    </button>
                    <button
                        type="button"
                        @click="mobileZoneOverride = 'ALL'"
                        :class="[
                            'cursor-pointer rounded-full px-2.5 py-1 transition',
                            activeMobileZone === 'ALL' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Semua Zona
                    </button>
                </div>

                <div class="inline-flex rounded-full bg-[#F2F5F4] p-0.5 text-[10.5px] font-bold">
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
            v-if="!readonly && !embeddedFullscreen && selectedSeatCodes.length > 0"
            class="mt-3 flex flex-wrap items-center gap-1.5 rounded-2xl bg-[#EBF6F3] px-3 py-2 text-[11px] ring-1 ring-[#007B69]/20"
        >
            <span class="font-extrabold text-[#005E50]">Kursi Dipilih:</span>
            <button
                v-for="code in selectedSeatCodes"
                :key="code"
                type="button"
                @click="removeSeatCode(code)"
                class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-white px-2.5 py-0.5 font-mono text-[10.5px] font-extrabold text-[#064E3B] ring-1 ring-[#007B69]/30 transition hover:bg-[#FDF4F4] hover:text-[#991B1B]"
            >
                <span>{{ code }}</span>
                <X class="h-3 w-3" />
            </button>
        </div>

        <!-- FIFO Auto-Replace Micro-Feedback -->
        <div
            v-if="replaceNotice"
            class="mt-2.5 flex items-center justify-between gap-2 rounded-xl bg-[#FDF9EE] px-3 py-1.5 text-[11px] font-bold text-[#9A6E14] ring-1 ring-[#D4A024]/35"
        >
            <span>{{ replaceNotice }}</span>
            <button type="button" @click="replaceNotice = null" class="cursor-pointer text-[#9A6E14]/70 hover:text-[#9A6E14]">
                <X class="h-3.5 w-3.5" />
            </button>
        </div>

        <!-- Mobile Sticky Stage & Wing Orientation Guide (< 640px) -->
        <div v-if="isMobileViewport" class="mt-2.5 space-y-1.5">
            <div
                class="shadow-xs mx-auto w-full rounded-b-2xl bg-gradient-to-b from-[#064E3B] to-[#007B69] py-1.5 text-center text-[10px] font-extrabold uppercase tracking-[0.22em] text-[#F2C24E]"
            >
                Panggung Utama GALAKSI 2027
            </div>
            <div
                v-if="activeMobileZone === 'VIP2'"
                class="rounded-xl border border-[#D4A024]/35 bg-[#FDF9EE] px-3 py-1.5 text-center text-[10.5px] font-bold text-[#9A6E14]"
            >
                ↑ Blok VVIP &amp; VIP 1 berada di depan zona VIP 2 ini
            </div>
            <div class="flex items-center justify-between px-1 text-[10px] font-semibold text-[#60706D]">
                <span>{{ viewSide === 'RIGHT' ? '← Tengah / Lorong' : '← Sisi Kiri Luar' }}</span>
                <span class="font-bold text-[#007B69]">{{ canScrollLeft || canScrollRight ? 'Geser menyamping →' : 'Semua nomor terlihat' }}</span>
                <span>{{ viewSide === 'LEFT' ? 'Tengah / Lorong →' : 'Sisi Kanan Luar →' }}</span>
            </div>
        </div>

        <!-- Scrollable Auditorium Grid with Horizontal Edge Indicators -->
        <div class="relative mt-3">
            <div v-if="canScrollLeft" class="pointer-events-none absolute inset-y-0 left-0 z-20 w-5 bg-gradient-to-r from-white/95 to-transparent" />
            <div
                v-if="canScrollRight"
                class="pointer-events-none absolute inset-y-0 right-0 z-20 w-5 bg-gradient-to-l from-white/95 to-transparent"
            />
            <div ref="seatScrollRef" @scroll="updateScrollEdges" class="overflow-x-auto overscroll-x-contain pb-2">
                <div :class="['mx-auto w-max px-0.5', viewSide === 'ALL' ? 'min-w-full' : '']">
                    <!-- Desktop Stage Strip (inside canvas for alignment) -->
                    <div
                        :class="[
                            'shadow-xs mb-3 hidden rounded-b-2xl bg-gradient-to-b from-[#064E3B] to-[#007B69] py-1.5 text-center text-[10px] font-extrabold uppercase tracking-[0.26em] text-[#F2C24E] sm:block',
                            viewSide === 'ALL' ? 'mx-auto max-w-md' : viewSide === 'LEFT' ? 'ml-auto w-[72%] max-w-md' : 'mr-auto w-[72%] max-w-md',
                        ]"
                    >
                        {{
                            viewSide === 'ALL'
                                ? 'Panggung Utama GALAKSI 2027'
                                : viewSide === 'LEFT'
                                  ? 'Panggung Utama (Sisi Kiri)'
                                  : 'Panggung Utama (Sisi Kanan)'
                        }}
                    </div>
                    <div
                        v-if="viewSide !== 'ALL'"
                        class="mb-2 hidden items-center justify-between px-1 text-[10px] font-semibold text-[#60706D] sm:flex"
                    >
                        <span>{{ viewSide === 'LEFT' ? '← Sisi Kiri Luar' : '← Tengah / Lorong Utama' }}</span>
                        <span>{{ viewSide === 'LEFT' ? 'Tengah / Lorong Utama →' : 'Sisi Kanan Luar →' }}</span>
                    </div>

                    <!-- Rows A..J: Front VVIP Full/Inverted-Triangle Rows + VIP 1 Wings & Rear Rows -->
                    <div
                        v-if="showVip1Zone"
                        :class="['space-y-1.5 transition-opacity sm:space-y-1', !readonly && focusTier === 'VIP2' ? 'opacity-50' : '']"
                    >
                        <div v-for="row in seatMap.vip1Rows" :key="`VIP1-ROW-${row.rowLabel}`" class="flex items-center justify-center gap-1">
                            <!-- Left Wing: VIP 1 + VVIP placeholder -->
                            <div v-if="viewSide === 'ALL' || viewSide === 'LEFT'" class="flex flex-1 items-center justify-end gap-1">
                                <div
                                    v-if="row.leftSeats.length > 0"
                                    :class="[
                                        'flex items-center justify-end rounded-l-lg bg-[#FDF4F4] px-1.5 py-0.5',
                                        isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2px]',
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
                                    :style="row.leftSeats.length > 0 ? vvipBlockStyle(row.vvipLeft) : undefined"
                                    :class="[
                                        'flex items-center justify-center rounded-l-md border border-dashed border-[#D4A024]/50 bg-[#FDF9EE] text-[9.5px] font-extrabold text-[#9A6E14]',
                                        isMobileWingZoom ? 'h-[34px] sm:h-[26px]' : 'h-[30px] sm:h-[26px]',
                                        row.leftSeats.length === 0 ? 'flex-1' : 'shrink-0',
                                    ]"
                                    :title="`Blok VVIP Kiri Baris ${row.rowLabel} (${row.vvipLeft} kursi diatur panitia)`"
                                >
                                    <span v-if="row.vvipLeft >= 2">{{ isMobileViewport ? `VVIP · ${row.vvipLeft}` : `VVIP (${row.vvipLeft})` }}</span>
                                </div>
                            </div>

                            <!-- Row Badge -->
                            <div
                                :class="[
                                    'flex h-[28px] w-7 shrink-0 items-center justify-center rounded border border-[#EAD8A6] bg-[#FAF3DF] text-[10.5px] font-black text-[#9A6E14] sm:h-[24px] sm:text-[10px]',
                                    rowBadgeStickyClass,
                                ]"
                            >
                                {{ row.rowLabel }}
                            </div>

                            <!-- Right Wing: VVIP placeholder + VIP 1 -->
                            <div v-if="viewSide === 'ALL' || viewSide === 'RIGHT'" class="flex flex-1 items-center justify-start gap-1">
                                <div
                                    v-if="row.vvipRight > 0"
                                    :style="row.rightSeats.length > 0 ? vvipBlockStyle(row.vvipRight) : undefined"
                                    :class="[
                                        'flex items-center justify-center rounded-r-md border border-dashed border-[#D4A024]/50 bg-[#FDF9EE] text-[9.5px] font-extrabold text-[#9A6E14]',
                                        isMobileWingZoom ? 'h-[34px] sm:h-[26px]' : 'h-[30px] sm:h-[26px]',
                                        row.rightSeats.length === 0 ? 'flex-1' : 'shrink-0',
                                    ]"
                                    :title="`Blok VVIP Kanan Baris ${row.rowLabel} (${row.vvipRight} kursi diatur panitia)`"
                                >
                                    <span v-if="row.vvipRight >= 2">{{
                                        isMobileViewport ? `VVIP · ${row.vvipRight}` : `VVIP (${row.vvipRight})`
                                    }}</span>
                                </div>
                                <div
                                    v-if="row.rightSeats.length > 0"
                                    :class="[
                                        'flex items-center justify-start rounded-r-lg bg-[#FDF4F4] px-1.5 py-0.5',
                                        isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2px]',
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
                        v-if="showVip2Zone"
                        :class="[
                            'rounded-2xl border border-[#155E95]/25 bg-gradient-to-b from-[#F2F8FD] to-[#E0F2FE]/65 p-2.5 transition-opacity',
                            showVip1Zone ? 'mt-3' : '',
                            !readonly && focusTier === 'VIP1' ? 'opacity-50' : '',
                        ]"
                    >
                        <div class="mb-2 flex items-center justify-between gap-4 px-1 text-[10.5px] font-extrabold text-[#155E95]">
                            <span class="sticky left-2.5 inline-block sm:static">
                                ZONA VIP 2 — BARIS BELAKANG ({{ vip2AvailableCount }} kursi tersedia)
                                <template v-if="!readonly && focusTier === 'VIP1'"> · Nonaktif saat tab VIP 1</template>
                            </span>
                            <span class="shrink-0"
                                >Baris {{ seatMap.vip2Rows[0]?.rowLabel }}–{{ seatMap.vip2Rows[seatMap.vip2Rows.length - 1]?.rowLabel }}</span
                            >
                        </div>

                        <div class="space-y-1.5 sm:space-y-1">
                            <div v-for="v2Row in seatMap.vip2Rows" :key="`VIP2-ROW-${v2Row.rowLabel}`" class="flex items-center justify-center gap-1">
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
                                        'flex h-[28px] w-7 shrink-0 items-center justify-center rounded border border-[#9CC3E4] bg-white text-[10.5px] font-black text-[#155E95] sm:h-[24px] sm:text-[10px]',
                                        rowBadgeStickyClass,
                                    ]"
                                >
                                    {{ v2Row.rowLabel }}
                                </div>

                                <div
                                    v-if="viewSide === 'ALL' || viewSide === 'RIGHT'"
                                    :class="['flex flex-1 items-center justify-start', isMobileWingZoom ? 'gap-1.5' : 'gap-[3px] sm:gap-[2px]']"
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

        <!-- Legend -->
        <div class="mt-2.5 flex flex-wrap items-center justify-center gap-x-4 gap-y-1.5 text-[10.5px] font-semibold text-[#546460]">
            <span class="inline-flex items-center gap-1.5">
                <span class="h-3 w-3 rounded border border-[#E6A3A3] bg-[#FEE2E2]" /> VIP 1 Tersedia (Sayap)
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-3 w-3 rounded border border-[#9CC3E4] bg-[#E0F2FE]" /> VIP 2 Tersedia (Belakang)
            </span>
            <span v-if="!readonly" class="inline-flex items-center gap-1.5">
                <span class="h-3 w-3 rounded border border-[#064E3B] bg-[#007B69] ring-1 ring-[#F2C24E]" /> Dipilih
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-3 w-3 rounded border border-[#D4DCD9] bg-[#DCE2DF]" /> Terisi / Ditahan
            </span>
        </div>
    </div>
</template>
