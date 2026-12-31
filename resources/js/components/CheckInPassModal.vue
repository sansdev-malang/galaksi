<script setup lang="ts">
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import { playAlertChime } from '@/lib/galaksiAudio';
import { wristbandLabel } from '@/lib/galaksiFormat';
import { router } from '@inertiajs/vue3';
import { CheckCircle2, ChevronLeft, ChevronRight, HelpCircle, QrCode, Sparkles, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

export interface CheckInTicketItem {
    id: number;
    ticket_code: string;
    qr_token: string;
    holder_name: string;
    seat_code: string | null;
    status: string;
    checked_in_at: string | null;
    total_paid_amount: number;
    current_tier: {
        id: number;
        code: string;
        name: string;
        level?: number;
        wristband_color: string | null;
        wristband_label?: string | null;
        open_gate_label?: string | null;
        gate_label?: string | null;
    };
    paid_upgrades?: Array<{
        id: number;
        from_tier: string | null;
        to_tier: string | null;
        fulfilled_at: string | null;
    }>;
}

interface Props {
    open: boolean;
    tickets: CheckInTicketItem[];
    initialTicketId?: number | null;
    initialShowGuide?: boolean;
    eventName?: string;
    venueName?: string;
    openGateLabel?: string;
    isParentFamily?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    initialTicketId: null,
    initialShowGuide: false,
    eventName: 'GALAKSI 2027',
    venueName: 'Graha Cakrawala UM',
    openGateLabel: 'Open Gate 07.30 WIB',
    isParentFamily: false,
});

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const currentIndex = ref(0);
const activeMode = ref<'qr' | 'guide'>('qr');
const isRefreshing = ref(false);
let pollTimer: number | null = null;
let touchStartX = 0;

function hasPendingUpgradeExchange(ticket: CheckInTicketItem): boolean {
    return (ticket.paid_upgrades ?? []).some((u) => !u.fulfilled_at);
}

function needsGateAction(ticket: CheckInTicketItem): boolean {
    return ticket.status !== 'checked_in' || hasPendingUpgradeExchange(ticket);
}

const activeTicket = computed(() => props.tickets[currentIndex.value] ?? props.tickets[0] ?? null);
const checkedInCount = computed(() => props.tickets.filter((t) => t.status === 'checked_in' && !hasPendingUpgradeExchange(t)).length);
const pendingCount = computed(() => props.tickets.filter((t) => needsGateAction(t)).length);
const nextPendingIndex = computed(() => {
    if (props.tickets.length <= 1) return -1;
    for (let step = 1; step < props.tickets.length; step++) {
        const idx = (currentIndex.value + step) % props.tickets.length;
        if (needsGateAction(props.tickets[idx])) {
            return idx;
        }
    }
    return -1;
});

function gateLabelForTicket(ticket: CheckInTicketItem): string {
    const customGate = (ticket.current_tier.gate_label || '').trim();
    const gateName =
        customGate ||
        (ticket.current_tier.code === 'VVIP'
            ? 'Lounge VVIP Selatan'
            : ticket.current_tier.code === 'VIP1' || ticket.current_tier.code === 'VIP2'
              ? 'Gate VIP Selatan'
              : 'Gate Utama Timur');
    const rawOpen = (ticket.current_tier.open_gate_label || '').trim() || (props.openGateLabel || '').trim() || 'Open Gate 07.30 WIB';
    const openTime = rawOpen.replace(/^Open Gate\s*/i, '').trim() || '07.30 WIB';
    return `${gateName} · ${openTime}`;
}

function pickInitialIndex() {
    if (props.tickets.length === 0) {
        currentIndex.value = 0;
        return;
    }
    if (props.initialTicketId) {
        const foundIdx = props.tickets.findIndex((t) => t.id === props.initialTicketId);
        if (foundIdx >= 0) {
            currentIndex.value = foundIdx;
            return;
        }
    }
    const firstPending = props.tickets.findIndex((t) => needsGateAction(t));
    currentIndex.value = firstPending >= 0 ? firstPending : 0;
}

function goPrev() {
    if (props.tickets.length <= 1) return;
    currentIndex.value = (currentIndex.value - 1 + props.tickets.length) % props.tickets.length;
}

function goNext() {
    if (props.tickets.length <= 1) return;
    if (nextPendingIndex.value >= 0) {
        currentIndex.value = nextPendingIndex.value;
        return;
    }
    currentIndex.value = (currentIndex.value + 1) % props.tickets.length;
}

function handleTouchStart(e: TouchEvent) {
    touchStartX = e.changedTouches[0]?.clientX ?? 0;
}

function handleTouchEnd(e: TouchEvent) {
    if (props.tickets.length <= 1) return;
    const endX = e.changedTouches[0]?.clientX ?? 0;
    const diff = endX - touchStartX;
    if (Math.abs(diff) < 45) return;
    if (diff < 0) {
        goNext();
    } else {
        goPrev();
    }
}

function reloadTicketStatuses() {
    if (isRefreshing.value || !props.open) return;
    isRefreshing.value = true;
    router.reload({
        only: ['tickets'],
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function stopPolling() {
    if (pollTimer !== null && typeof window !== 'undefined') {
        window.clearInterval(pollTimer);
        pollTimer = null;
    }
}

function startPolling() {
    stopPolling();
    if (typeof window === 'undefined' || !props.open || pendingCount.value === 0) return;
    pollTimer = window.setInterval(() => {
        if (props.open && pendingCount.value > 0) {
            reloadTicketStatuses();
        } else if (pendingCount.value === 0) {
            stopPolling();
        }
    }, 4500);
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            activeMode.value = props.initialShowGuide ? 'guide' : 'qr';
            pickInitialIndex();
            startPolling();
        } else {
            stopPolling();
        }
    },
);

watch(
    () => props.tickets.map((t) => `${t.id}:${t.status}:${hasPendingUpgradeExchange(t) ? 'u' : 'n'}`).join(','),
    (nextSig, prevSig) => {
        if (!props.open || !prevSig || nextSig === prevSig) return;
        const curr = activeTicket.value;
        if (curr && curr.status === 'checked_in' && !hasPendingUpgradeExchange(curr)) {
            playAlertChime('navbar_test');
        }
        if (pendingCount.value === 0) {
            stopPolling();
        }
    },
);

onBeforeUnmount(() => {
    stopPolling();
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open && activeTicket"
            role="dialog"
            aria-modal="true"
            aria-label="Modal Check-in Gate"
            @click.self="emit('close')"
            class="backdrop-blur-xs fixed inset-0 z-[80] flex items-end justify-center bg-slate-950/60 p-0 sm:items-center sm:p-4"
        >
            <div
                class="galaksi-sheet-enter flex max-h-[92dvh] w-full max-w-sm flex-col overflow-hidden rounded-t-3xl bg-white text-[#14201E] shadow-2xl sm:rounded-3xl"
            >
                <div class="mx-auto mt-2.5 h-1 w-10 shrink-0 rounded-full bg-slate-200 sm:hidden" />

                <!-- Ultra-Minimal Header -->
                <header class="flex items-center justify-between gap-2 border-b border-slate-100 px-5 py-3.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <h2 class="truncate text-sm font-extrabold text-[#14201E]">
                            {{ activeMode === 'guide' ? 'Cara Check-in Gate' : 'QR Check-in Gate' }}
                        </h2>
                        <span
                            v-if="activeMode === 'qr'"
                            :class="[
                                'shrink-0 rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                pendingCount === 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-[#FBF3DC] text-[#9A6E14]',
                            ]"
                        >
                            {{ checkedInCount }}/{{ tickets.length }} Masuk
                        </span>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <button
                            type="button"
                            @click="activeMode = activeMode === 'qr' ? 'guide' : 'qr'"
                            class="inline-flex h-8 cursor-pointer items-center gap-1 rounded-full bg-[#F3F5F4] px-3 text-[11px] font-bold text-[#3F514E] transition hover:bg-[#E7ECEA]"
                        >
                            <QrCode v-if="activeMode === 'guide'" class="h-3.5 w-3.5 text-[#F47B25]" />
                            <HelpCircle v-else class="h-3.5 w-3.5 text-[#F47B25]" />
                            <span>{{ activeMode === 'guide' ? 'Lihat QR' : 'Panduan' }}</span>
                        </button>
                        <button
                            type="button"
                            @click="emit('close')"
                            aria-label="Tutup modal"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-slate-600 transition hover:bg-slate-200"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </header>

                <!-- Mode 1: Clean QR Scan View -->
                <div
                    v-if="activeMode === 'qr'"
                    @touchstart.passive="handleTouchStart"
                    @touchend.passive="handleTouchEnd"
                    class="flex-1 overflow-y-auto px-5 pb-[calc(1.25rem+env(safe-area-inset-bottom))] pt-4 text-center"
                >
                    <!-- Simple Ticket Selector Pills (only if > 1 ticket) -->
                    <div v-if="tickets.length > 1" class="mb-4 flex justify-center gap-1.5">
                        <button
                            v-for="(t, idx) in tickets"
                            :key="t.id"
                            type="button"
                            @click="currentIndex = idx"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-extrabold transition',
                                idx === currentIndex
                                    ? 'bg-[#F47B25] text-white shadow-xs'
                                    : !needsGateAction(t)
                                      ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200'
                                      : 'bg-[#F3F5F4] text-[#546460] hover:bg-[#E7ECEA]',
                            ]"
                        >
                            <CheckCircle2 v-if="!needsGateAction(t)" class="h-3 w-3 text-emerald-500" />
                            <span>Tiket #{{ idx + 1 }}</span>
                        </button>
                    </div>

                    <!-- Essential Info Only -->
                    <div>
                        <div class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-[#D96B27]">
                            <span>{{ activeTicket.current_tier.name }}</span>
                            <template v-if="activeTicket.seat_code">
                                <span>·</span>
                                <span>Kursi {{ activeTicket.seat_code }}</span>
                            </template>
                        </div>
                        <h3 class="mt-1 truncate text-base font-extrabold text-[#14201E]">{{ activeTicket.holder_name }}</h3>
                        <p class="mt-0.5 text-[11px] font-medium text-[#60706D]">
                            {{ wristbandLabel(activeTicket.current_tier.wristband_color, activeTicket.current_tier.wristband_label) }} ·
                            {{ gateLabelForTicket(activeTicket) }}
                        </p>
                    </div>

                    <!-- Large Scannable QR (No extra download button / clutter) -->
                    <div class="mt-4 flex justify-center">
                        <QrCodeCanvas
                            :key="activeTicket.qr_token"
                            :value="activeTicket.qr_token"
                            :size="216"
                            :zoomable="false"
                            :caption="activeTicket.ticket_code"
                        />
                    </div>

                    <!-- Clear 1-Line Status -->
                    <div class="mt-4">
                        <div
                            v-if="hasPendingUpgradeExchange(activeTicket)"
                            class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3.5 py-1.5 text-[11px] font-extrabold text-amber-800 ring-1 ring-amber-200"
                        >
                            <Sparkles class="h-3.5 w-3.5 text-amber-600" />
                            <span>Tukar Gelang Baru di Resepsionis</span>
                        </div>
                        <div
                            v-else-if="activeTicket.status === 'checked_in'"
                            class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3.5 py-1.5 text-[11px] font-extrabold text-emerald-700 ring-1 ring-emerald-200"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600" />
                            <span>Sudah Check-in{{ activeTicket.checked_in_at ? ` · ${activeTicket.checked_in_at}` : '' }}</span>
                        </div>
                        <p v-else class="text-xs font-semibold text-[#546460]">Arahkan QR ini ke petugas saat masuk gate</p>
                    </div>

                    <!-- Step Action for Multi-Ticket -->
                    <div v-if="tickets.length > 1" class="mt-4 flex items-center gap-2">
                        <button
                            type="button"
                            @click="goPrev"
                            class="inline-flex h-10 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] px-3.5 text-xs font-bold text-[#3F514E] transition hover:bg-[#E7ECEA]"
                            aria-label="Tiket sebelumnya"
                        >
                            <ChevronLeft class="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            @click="goNext"
                            :class="[
                                'inline-flex h-10 flex-1 cursor-pointer items-center justify-center gap-1 rounded-full px-4 text-xs font-extrabold transition',
                                nextPendingIndex >= 0
                                    ? 'bg-[#F47B25] text-white shadow-[0_6px_16px_rgba(244,123,37,0.24)] hover:bg-[#E06A18]'
                                    : 'bg-[#FFF5EC] text-[#9A4D10] ring-1 ring-[#F47B25]/25 hover:bg-[#FCEAD6]',
                            ]"
                        >
                            <span>
                                {{
                                    nextPendingIndex >= 0
                                        ? `Lanjut Tiket #${nextPendingIndex + 1}`
                                        : `Lihat Tiket #${((currentIndex + 1) % tickets.length) + 1}`
                                }}
                            </span>
                            <ChevronRight class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <!-- Mode 2: Clean 3-Step Guide View -->
                <div v-else class="flex-1 overflow-y-auto px-5 pb-[calc(1.25rem+env(safe-area-inset-bottom))] pt-4">
                    <ol class="space-y-3.5 text-left">
                        <li class="flex items-start gap-3">
                            <span
                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#FFF3E8] text-xs font-extrabold text-[#D96B27]"
                            >
                                1
                            </span>
                            <div>
                                <div class="text-xs font-extrabold text-[#14201E]">Tunjukkan QR ke Petugas Gate</div>
                                <p class="mt-0.5 text-[11px] leading-relaxed text-[#546460]">
                                    Buka <strong>QR Gate</strong> saat tiba di {{ venueName }} dan dekatkan ke kamera pemindai petugas.
                                </p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3 border-t border-slate-100 pt-3.5">
                            <span
                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#FAF3DF] text-xs font-extrabold text-[#9A6E14]"
                            >
                                2
                            </span>
                            <div>
                                <div class="text-xs font-extrabold text-[#14201E]">Lanjut Scan Tiket Berikutnya</div>
                                <p class="mt-0.5 text-[11px] leading-relaxed text-[#546460]">
                                    Jika punya lebih dari 1 tiket, setelah Tiket #1 terbaca cukup tekan <strong>Lanjut Tiket #2</strong>.
                                </p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3 border-t border-slate-100 pt-3.5">
                            <span
                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#F5EFE0] text-xs font-extrabold text-[#785312]"
                            >
                                3
                            </span>
                            <div>
                                <div class="text-xs font-extrabold text-[#14201E]">Terima Gelang &amp; Masuk Auditorium</div>
                                <p class="mt-0.5 text-[11px] leading-relaxed text-[#546460]">
                                    Petugas memasangkan gelang sesuai kelas tiket. Bila QR terkendala, sebutkan kode <strong>GLK-...</strong>.
                                </p>
                            </div>
                        </li>
                    </ol>

                    <button
                        type="button"
                        @click="activeMode = 'qr'"
                        class="mt-5 flex h-10 w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-[#F47B25] text-xs font-extrabold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18]"
                    >
                        <QrCode class="h-4 w-4" />
                        <span>Buka QR Gate Sekarang →</span>
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
