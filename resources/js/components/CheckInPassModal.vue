<script setup lang="ts">
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import { playAlertChime } from '@/lib/galaksiAudio';
import { formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
import { router } from '@inertiajs/vue3';
import {
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    Crown,
    HelpCircle,
    MapPin,
    QrCode,
    RefreshCw,
    Sparkles,
    Sun,
    Ticket,
    Users,
    X,
} from 'lucide-vue-next';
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
    isParentFamily?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    initialTicketId: null,
    initialShowGuide: false,
    eventName: 'GALAKSI 2027',
    venueName: 'Graha Cakrawala, Universitas Negeri Malang',
    isParentFamily: false,
});

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const currentIndex = ref(0);
const showGuide = ref(false);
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

function gateLabelForTier(code: string): string {
    if (code === 'VVIP') return 'Lounge VVIP Selatan · 07.30 WIB';
    if (code === 'VIP1' || code === 'VIP2') return 'Gate VIP Selatan · 07.30 WIB';
    return 'Gate Utama Timur · 07.30 WIB';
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
            showGuide.value = props.initialShowGuide;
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
            aria-label="Modal QR Check-in Gate"
            @click.self="emit('close')"
            class="backdrop-blur-xs fixed inset-0 z-[80] flex items-end justify-center bg-slate-950/65 p-0 sm:items-center sm:p-4"
        >
            <div
                class="galaksi-sheet-enter flex max-h-[92dvh] w-full max-w-md flex-col overflow-hidden rounded-t-3xl border-t border-slate-200 bg-[#F4F7F5] text-[#14201E] shadow-2xl sm:rounded-3xl sm:border"
            >
                <div class="mx-auto mt-2.5 h-1 w-10 shrink-0 rounded-full bg-slate-300 sm:hidden" />

                <!-- Modal Header -->
                <header class="flex shrink-0 items-center justify-between gap-2.5 border-b border-slate-200/80 bg-white px-4 py-3">
                    <div class="flex min-w-0 flex-1 items-center gap-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#064E3B] text-[#F2C24E]">
                            <QrCode class="h-4 w-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5">
                                <h2 class="truncate text-sm font-extrabold text-[#14201E]">QR Check-in Gate</h2>
                                <span
                                    :class="[
                                        'shrink-0 rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                        pendingCount === 0
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-[#FFF3CD] text-[#9A4D10]',
                                    ]"
                                >
                                    {{ checkedInCount }}/{{ tickets.length }} Masuk
                                </span>
                            </div>
                            <p class="flex items-center gap-1 truncate text-[10.5px] font-medium text-[#546460]">
                                <Sun class="h-3 w-3 shrink-0 text-[#D4A024]" />
                                <span class="truncate">Tunjukkan QR ke Petugas Gate</span>
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <button
                            type="button"
                            @click="reloadTicketStatuses"
                            :disabled="isRefreshing"
                            title="Segarkan status check-in"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-600 transition hover:bg-slate-200 active:scale-90 disabled:opacity-60"
                        >
                            <RefreshCw :class="['h-3.5 w-3.5', isRefreshing ? 'animate-spin text-[#007B69]' : '']" />
                        </button>
                        <button
                            type="button"
                            @click="emit('close')"
                            aria-label="Tutup modal"
                            class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-slate-900 text-white transition hover:bg-slate-800 active:scale-90"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </header>

                <!-- Scrollable Modal Content -->
                <div class="flex-1 space-y-3 overflow-y-auto px-4 pb-[calc(1.25rem+env(safe-area-inset-bottom))] pt-3">
                    <!-- Multi-Ticket Quick Switcher Strip (2+ tickets) -->
                    <div
                        v-if="tickets.length > 1"
                        class="rounded-2xl bg-white p-2 shadow-2xs ring-1 ring-black/[0.06]"
                    >
                        <div class="mb-1.5 flex items-center justify-between px-1.5 text-[10.5px] font-bold text-[#546460]">
                            <span>Pilih QR Tiket ({{ currentIndex + 1 }} dari {{ tickets.length }})</span>
                            <span class="text-[#007B69]">Geser atau ketuk untuk ganti</span>
                        </div>
                        <div class="grid gap-1.5" :style="{ gridTemplateColumns: `repeat(${Math.min(tickets.length, 3)}, minmax(0, 1fr))` }">
                            <button
                                v-for="(t, idx) in tickets"
                                :key="t.id"
                                type="button"
                                @click="currentIndex = idx"
                                :class="[
                                    'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-2 py-2 text-[11px] font-extrabold transition active:scale-95',
                                    idx === currentIndex
                                        ? 'bg-[#064E3B] text-[#F2C24E] shadow-xs'
                                        : needsGateAction(t)
                                          ? 'bg-[#FAFBF9] text-[#14201E] ring-1 ring-black/[0.06] hover:bg-[#F2F6F4]'
                                          : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200',
                                ]"
                            >
                                <CheckCircle2 v-if="!needsGateAction(t)" class="h-3.5 w-3.5 shrink-0 text-emerald-500" />
                                <span
                                    v-else
                                    :class="['h-2 w-2 shrink-0 rounded-full', idx === currentIndex ? 'bg-[#F2C24E]' : 'bg-amber-500']"
                                />
                                <span class="truncate">#{{ idx + 1 }} · {{ t.current_tier.code }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- High-Contrast QR Boarding Card (Swipeable) -->
                    <div
                        @touchstart.passive="handleTouchStart"
                        @touchend.passive="handleTouchEnd"
                        class="overflow-hidden rounded-3xl bg-white shadow-[0_18px_48px_rgba(6,78,59,0.10)] ring-1 ring-black/[0.07]"
                    >
                        <!-- Ticket Top Strip -->
                        <div class="flex items-center justify-between gap-2 bg-gradient-to-r from-[#045245] to-[#007B69] px-4 py-3 text-white">
                            <div class="min-w-0">
                                <div class="text-[9.5px] font-extrabold uppercase tracking-[0.18em] text-[#F2C24E]">
                                    {{ eventName }} · Tiket {{ currentIndex + 1 }}/{{ tickets.length }}
                                </div>
                                <div class="flex items-center gap-1.5 text-sm font-extrabold">
                                    <Crown v-if="activeTicket.current_tier.code === 'VVIP'" class="h-3.5 w-3.5 shrink-0 text-[#F2C24E]" />
                                    <span class="truncate">{{ activeTicket.current_tier.name }}</span>
                                    <span v-if="activeTicket.seat_code" class="rounded bg-white/15 px-1.5 py-0.5 font-mono text-[10px]">
                                        Kursi {{ activeTicket.seat_code }}
                                    </span>
                                </div>
                            </div>
                            <span class="shrink-0 rounded-full bg-black/25 px-2.5 py-1 font-mono text-[11px] font-extrabold ring-1 ring-white/20">
                                {{ activeTicket.ticket_code }}
                            </span>
                        </div>

                        <!-- Pure Bright QR Area -->
                        <div class="px-5 pb-5 pt-4 text-center">
                            <div class="text-xs font-extrabold text-[#14201E]">{{ activeTicket.holder_name }}</div>
                            <div class="mt-1 flex flex-wrap items-center justify-center gap-2 text-[10.5px] font-bold text-[#546460]">
                                <span class="inline-flex items-center gap-1 rounded-full bg-[#FAF8F1] px-2.5 py-0.5 text-[#9A6E14] ring-1 ring-[#EAE0C8]">
                                    {{ wristbandLabel(activeTicket.current_tier.wristband_color) }}
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    <MapPin class="h-3 w-3 text-[#007B69]" />
                                    <span>{{ gateLabelForTier(activeTicket.current_tier.code) }}</span>
                                </span>
                            </div>

                            <!-- Large Scan-Optimized QR -->
                            <div class="mt-3.5 flex justify-center">
                                <QrCodeCanvas
                                    :key="activeTicket.qr_token"
                                    :value="activeTicket.qr_token"
                                    :size="224"
                                    :zoomable="false"
                                    :download-file-name="`e-ticket-${activeTicket.ticket_code}.png`"
                                    :download-label="`${activeTicket.ticket_code} · ${activeTicket.current_tier.code}`"
                                />
                            </div>

                            <!-- Live Status Banner beneath QR -->
                            <div
                                v-if="hasPendingUpgradeExchange(activeTicket)"
                                class="mt-3 rounded-2xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-left"
                            >
                                <div class="flex items-center gap-2 text-xs font-extrabold text-amber-900">
                                    <Sparkles class="h-4 w-4 shrink-0 text-amber-600" />
                                    <span>Upgrade Terbayar — Tukar Gelang Baru</span>
                                </div>
                                <p class="mt-0.5 text-[11px] text-amber-800">
                                    Tunjukkan QR ini di Meja Resepsionis untuk menukar gelang menjadi
                                    <strong>{{ wristbandLabel(activeTicket.current_tier.wristband_color) }}</strong>.
                                </p>
                            </div>
                            <div
                                v-else-if="activeTicket.status === 'checked_in'"
                                class="mt-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-left"
                            >
                                <div class="flex items-center justify-between gap-2 text-xs font-extrabold text-emerald-800">
                                    <span class="flex items-center gap-1.5">
                                        <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" />
                                        <span>Sudah Check-in Berhasil</span>
                                    </span>
                                    <span v-if="activeTicket.checked_in_at" class="font-mono text-[10.5px]">{{ activeTicket.checked_in_at }}</span>
                                </div>
                                <p class="mt-0.5 text-[11px] text-emerald-700">
                                    {{
                                        nextPendingIndex >= 0
                                            ? 'Tiket ini sudah masuk. Ketuk tombol di bawah untuk scan tiket berikutnya!'
                                            : 'Gelang fisik sudah aktif. Simpan tiket sebagai bukti akses zona.'
                                    }}
                                </p>
                            </div>
                            <div
                                v-else
                                class="mt-3 rounded-2xl border border-[#007B69]/20 bg-[#EBF6F3] px-3.5 py-2.5 text-left"
                            >
                                <div class="flex items-center justify-between gap-2 text-xs font-extrabold text-[#005E50]">
                                    <span class="flex items-center gap-1.5">
                                        <Clock class="h-4 w-4 shrink-0 text-[#007B69]" />
                                        <span>Siap Discan di Gate Masuk</span>
                                    </span>
                                    <span class="text-[10px] font-bold text-[#007B69]">{{ activeTicket.total_paid_amount === 0 ? 'Gratis' : formatRupiah(activeTicket.total_paid_amount) }}</span>
                                </div>
                                <p class="mt-0.5 text-[11px] text-[#3F514E]">
                                    Arahkan QR di atas ke kamera petugas gate. Status akan otomatis berubah setelah berhasil.
                                </p>
                            </div>

                            <!-- 1-Tap Multi-Ticket Action Controls -->
                            <div v-if="tickets.length > 1" class="mt-3 grid grid-cols-12 gap-2">
                                <button
                                    type="button"
                                    @click="goPrev"
                                    class="col-span-4 inline-flex h-11 cursor-pointer items-center justify-center gap-1 rounded-2xl bg-slate-100 text-xs font-extrabold text-slate-700 transition hover:bg-slate-200 active:scale-95"
                                >
                                    <ChevronLeft class="h-4 w-4" />
                                    <span>Kembali</span>
                                </button>
                                <button
                                    type="button"
                                    @click="goNext"
                                    :class="[
                                        'col-span-8 inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 rounded-2xl px-3 text-xs font-extrabold transition active:scale-95',
                                        nextPendingIndex >= 0
                                            ? 'bg-[#064E3B] text-[#F2C24E] shadow-sm hover:brightness-110'
                                            : 'bg-[#EBF6F3] text-[#005E50] hover:bg-[#D9EFE8]',
                                    ]"
                                >
                                    <span>
                                        {{
                                            nextPendingIndex >= 0
                                                ? `Lanjut QR Tiket #${nextPendingIndex + 1} (${tickets[nextPendingIndex].current_tier.code})`
                                                : `Lihat Tiket #${((currentIndex + 1) % tickets.length) + 1}`
                                        }}
                                    </span>
                                    <ChevronRight class="h-4 w-4 shrink-0" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Collapsible Panduan Check-in -->
                    <div class="overflow-hidden rounded-2xl bg-white ring-1 ring-black/[0.06]">
                        <button
                            type="button"
                            @click="showGuide = !showGuide"
                            class="flex w-full cursor-pointer items-center justify-between gap-2 px-4 py-3 text-left text-xs font-extrabold text-[#14201E]"
                        >
                            <span class="flex items-center gap-2">
                                <HelpCircle class="h-4 w-4 text-[#007B69]" />
                                <span>Panduan Check-in {{ tickets.length > 1 ? `(${tickets.length} Tiket)` : 'di Gate' }}</span>
                            </span>
                            <ChevronDown :class="['h-4 w-4 text-[#60706D] transition-transform', showGuide ? 'rotate-180' : '']" />
                        </button>
                        <div v-if="showGuide" class="space-y-2.5 border-t border-[#F0EFEA] px-4 py-3 text-[11px] leading-relaxed text-[#546460]">
                            <div class="flex items-start gap-2.5">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#EBF6F3] text-[10px] font-extrabold text-[#007B69]">1</span>
                                <div>
                                    <strong class="text-[#14201E]">Tunjukkan QR di Meja Gate:</strong> Datang ke {{ venueName }} lalu perlihatkan QR layar penuh ke kamera petugas gate.
                                </div>
                            </div>
                            <div class="flex items-start gap-2.5">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#FAF3DF] text-[10px] font-extrabold text-[#9A6E14]">2</span>
                                <div>
                                    <strong class="text-[#14201E]">Alur Untuk 2 Tiket atau Lebih:</strong> Scan Tiket #1 terlebih dahulu, lalu tekan
                                    <strong>Lanjut QR Tiket berikutnya</strong> dalam satu layar ini agar petugas bisa langsung scan Tiket #2.
                                </div>
                            </div>
                            <div class="flex items-start gap-2.5">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#E8F3FC] text-[10px] font-extrabold text-[#155E95]">3</span>
                                <div>
                                    <strong class="text-[#14201E]">Pasang Gelang Fisik:</strong> Anda akan menerima gelang sesuai tier tiket. Jika QR bermasalah/sinyal lemah, sebutkan saja <strong>Kode Tiket</strong> (GLK-...) kepada petugas.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
