<script setup lang="ts">
import { Calendar, Clock, Crown, MapPin, MessageCircle, Users, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export interface TicketScheduleStatusInfo {
    audience: 'parent' | 'public';
    audience_label: string;
    is_open: boolean;
    reason: 'open' | 'closed_by_admin' | 'upcoming' | 'ended';
    starts_at: string | null;
    ends_at: string | null;
    starts_at_label: string | null;
    ends_at_label: string | null;
    message: string;
}

export interface TicketScheduleFlyerPayload {
    enabled: boolean;
    has_upcoming: boolean;
    signature: string;
    event_id: number;
    event_name: string;
    event_date_label?: string;
    open_gate_label?: string;
    venue_name?: string;
    vvip_contact_name: string;
    vvip_whatsapp?: string;
    vvip_whatsapp_url: string | null;
    vvip_note: string;
    parent_status: TicketScheduleStatusInfo;
    public_status: TicketScheduleStatusInfo;
}

const props = defineProps<{
    open: boolean;
    flyer: TicketScheduleFlyerPayload;
    audience: 'guest' | 'parent' | 'public';
}>();

const emit = defineEmits<{
    close: [];
    'dismiss-today': [];
}>();

interface ScheduleCardItem {
    key: 'parent' | 'public';
    title: string;
    subtitle: string;
    status: TicketScheduleStatusInfo;
    badgeText: string;
    accentClass: string;
    badgeClass: string;
    extraNote?: string;
}

const scheduleCards = computed<ScheduleCardItem[]>(() => {
    const cards: ScheduleCardItem[] = [];
    const parent = props.flyer.parent_status;
    const pub = props.flyer.public_status;

    const showParent =
        props.audience === 'parent' ||
        (props.audience === 'guest' && (parent.reason === 'upcoming' || Boolean(parent.starts_at_label || parent.ends_at_label)));
    const showPublic =
        props.audience === 'public' ||
        (props.audience === 'guest' && (pub.reason === 'upcoming' || Boolean(pub.starts_at_label || pub.ends_at_label)));

    if (showParent) {
        cards.push({
            key: 'parent',
            title: 'Wali Murid SAANS',
            subtitle: 'Pembelian tiket & upgrade ke VIP 1 / VIP 2',
            status: parent,
            badgeText: parent.is_open ? 'Sudah Dibuka' : parent.reason === 'upcoming' ? 'Segera Dibuka' : 'Ditutup',
            accentClass: 'border-[#F47B25]/20 bg-[#FFF7EF]/80',
            badgeClass: parent.is_open ? 'bg-[#F47B25] text-white' : 'bg-[#FFF3DA] text-[#9A4E16] ring-1 ring-[#F4C46A]/50',
            extraNote: 'Klaim 2 tiket Festival gratis tetap bisa dilakukan kapan saja.',
        });
    }

    if (showPublic) {
        cards.push({
            key: 'public',
            title: 'Pengunjung Umum',
            subtitle: 'Pembelian tiket & upgrade akun umum',
            status: pub,
            badgeText: pub.is_open ? 'Sudah Dibuka' : pub.reason === 'upcoming' ? 'Segera Dibuka' : 'Ditutup',
            accentClass: 'border-[#EAD8A6]/80 bg-[#FFFDF6]',
            badgeClass: pub.is_open ? 'bg-[#D96B27] text-white' : 'bg-[#FFF3DA] text-[#9A4E16] ring-1 ring-[#F4C46A]/50',
        });
    }

    return cards;
});

const nowMs = ref(Date.now());
let countdownTimer: number | null = null;

function syncCountdownTimer(active: boolean) {
    if (typeof window === 'undefined') return;
    if (countdownTimer !== null) {
        window.clearInterval(countdownTimer);
        countdownTimer = null;
    }
    if (active) {
        nowMs.value = Date.now();
        countdownTimer = window.setInterval(() => {
            nowMs.value = Date.now();
        }, 1000);
    }
}

watch(
    () => props.open,
    (isOpen) => syncCountdownTimer(isOpen),
    { immediate: true },
);

const countdownParts = computed<{ days: string; hours: string; minutes: string; seconds: string } | null>(() => {
    const candidates = scheduleCards.value
        .map((c) => c.status)
        .filter((s) => s.reason === 'upcoming' && s.starts_at)
        .map((s) => new Date(s.starts_at as string).getTime())
        .filter((ms) => !Number.isNaN(ms) && ms > nowMs.value);

    if (candidates.length === 0) return null;
    const earliest = Math.min(...candidates);
    const totalSeconds = Math.max(0, Math.floor((earliest - nowMs.value) / 1000));
    const days = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;

    return {
        days: String(days).padStart(2, '0'),
        hours: String(hours).padStart(2, '0'),
        minutes: String(minutes).padStart(2, '0'),
        seconds: String(seconds).padStart(2, '0'),
    };
});

function handleKeydown(e: KeyboardEvent) {
    if (e.key === 'Escape' && props.open) {
        emit('close');
    }
}

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('keydown', handleKeydown);
    }
});

onBeforeUnmount(() => {
    syncCountdownTimer(false);
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleKeydown);
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3 backdrop-blur-[2px] sm:p-4"
                role="dialog"
                aria-modal="true"
                :aria-label="`Informasi Jadwal Pembelian Tiket ${flyer.event_name}`"
                @click.self="emit('close')"
            >
                <div
                    class="galaksi-scrollbar relative max-h-[calc(100dvh-1.5rem)] w-full max-w-xl overflow-y-auto rounded-[24px] bg-[#FFFDF7] text-[#1E242B] shadow-[0_28px_80px_rgba(30,36,43,0.22)] ring-1 ring-black/10 sm:rounded-[28px]"
                >
                    <!-- Poster Hero Header (Selaras tema krem-oranye GALAKSI) -->
                    <div
                        class="relative overflow-hidden border-b border-[#EFE3C2] bg-gradient-to-br from-[#FFF6DC] via-[#FBF0CE] to-[#F7E3AC] px-4 pb-3.5 pt-3.5 text-[#1E242B] sm:px-6 sm:pb-5 sm:pt-5"
                    >
                        <div
                            class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full opacity-45"
                            style="background: radial-gradient(circle, rgba(244, 123, 37, 0.28) 0%, transparent 70%)"
                        />
                        <div
                            class="pointer-events-none absolute -bottom-16 -left-10 h-40 w-40 rounded-full opacity-55"
                            style="background: radial-gradient(circle, rgba(255, 255, 255, 0.75) 0%, transparent 70%)"
                        />

                        <div class="relative z-10 flex items-start justify-between gap-2.5">
                            <div class="flex min-w-0 items-center gap-2.5 sm:gap-3">
                                <img
                                    src="/images/logo-galaksi.webp"
                                    alt="Logo GALAKSI"
                                    class="shadow-xs h-10 w-10 shrink-0 rounded-xl bg-white/85 object-contain p-1 ring-1 ring-[#EAD8A6] sm:h-11 sm:w-11 sm:rounded-2xl sm:p-1.5"
                                />
                                <div class="min-w-0">
                                    <h2 class="text-base font-extrabold leading-tight tracking-tight text-[#1E242B] sm:text-xl">
                                        {{ flyer.event_name }}
                                    </h2>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-[11px] font-semibold text-[#5A5344]">
                                        <span v-if="flyer.event_date_label" class="inline-flex items-center gap-1">
                                            <Calendar class="h-3 w-3 text-[#D96B27]" />
                                            <span>{{ flyer.event_date_label }}</span>
                                        </span>
                                        <span v-if="flyer.venue_name" class="inline-flex items-center gap-1">
                                            <MapPin class="h-3 w-3 text-[#D96B27]" />
                                            <span>{{ flyer.venue_name }}</span>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <button
                                type="button"
                                @click="emit('close')"
                                aria-label="Tutup informasi jadwal"
                                class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full bg-white/85 text-[#5A5344] ring-1 ring-black/[0.08] transition hover:bg-white hover:text-[#1E242B] active:scale-95 sm:h-9 sm:w-9"
                            >
                                <X class="h-4 w-4" />
                            </button>
                        </div>

                        <!-- Live Countdown Pembukaan -->
                        <div
                            v-if="countdownParts"
                            class="shadow-xs relative z-10 mt-3 flex flex-col items-center justify-center gap-2 rounded-2xl bg-white/95 px-3 py-2.5 text-center ring-1 ring-[#EAD8A6] sm:flex-row sm:justify-between sm:px-3.5 sm:py-2 sm:text-left"
                        >
                            <span
                                class="inline-flex items-center justify-center gap-1.5 text-[11px] font-extrabold text-[#9A4E16] sm:justify-start sm:text-xs"
                            >
                                <Clock class="h-3.5 w-3.5 shrink-0 text-[#F47B25]" />
                                <span>Pembelian tiket dibuka dalam</span>
                            </span>
                            <div class="flex items-center justify-center gap-1.5 font-mono tabular-nums">
                                <div class="flex items-baseline gap-0.5 rounded-lg bg-[#FFF7EF] px-2 py-1 ring-1 ring-[#F47B25]/20">
                                    <span class="text-xs font-extrabold text-[#1E242B] sm:text-sm">{{ countdownParts.days }}</span>
                                    <span class="font-sans text-[9.5px] font-bold text-[#9A4E16]">h</span>
                                </div>
                                <span class="text-xs font-bold text-[#C8B88A]">:</span>
                                <div class="flex items-baseline gap-0.5 rounded-lg bg-[#FFF7EF] px-2 py-1 ring-1 ring-[#F47B25]/20">
                                    <span class="text-xs font-extrabold text-[#1E242B] sm:text-sm">{{ countdownParts.hours }}</span>
                                    <span class="font-sans text-[9.5px] font-bold text-[#9A4E16]">j</span>
                                </div>
                                <span class="text-xs font-bold text-[#C8B88A]">:</span>
                                <div class="flex items-baseline gap-0.5 rounded-lg bg-[#FFF7EF] px-2 py-1 ring-1 ring-[#F47B25]/20">
                                    <span class="text-xs font-extrabold text-[#1E242B] sm:text-sm">{{ countdownParts.minutes }}</span>
                                    <span class="font-sans text-[9.5px] font-bold text-[#9A4E16]">m</span>
                                </div>
                                <span class="text-xs font-bold text-[#C8B88A]">:</span>
                                <div class="flex items-baseline gap-0.5 rounded-lg bg-[#F47B25] px-2 py-1 text-white">
                                    <span class="text-xs font-extrabold sm:text-sm">{{ countdownParts.seconds }}</span>
                                    <span class="font-sans text-[9.5px] font-bold text-orange-100">d</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Flyer Body -->
                    <div class="space-y-3 px-4 py-3.5 sm:space-y-4 sm:px-6 sm:py-5">
                        <!-- Schedule Cards -->
                        <div class="space-y-2">
                            <div
                                class="flex items-center gap-1.5 text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-[#7A6A4E] sm:text-[11px]"
                            >
                                <Users class="h-3 w-3 text-[#D96B27] sm:h-3.5 sm:w-3.5" />
                                <span>Jadwal Pembelian &amp; Upgrade Tiket (WIB)</span>
                            </div>

                            <div :class="['grid gap-2.5 sm:gap-3', scheduleCards.length > 1 ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1']">
                                <div
                                    v-for="card in scheduleCards"
                                    :key="card.key"
                                    :class="['flex flex-col justify-between rounded-2xl border p-3 sm:p-4', card.accentClass]"
                                >
                                    <div>
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <div class="text-[13px] font-extrabold text-[#14201E] sm:text-sm">{{ card.title }}</div>
                                                <p class="mt-0.5 text-[10.5px] leading-snug text-[#546460] sm:text-[11px]">{{ card.subtitle }}</p>
                                            </div>
                                            <span
                                                :class="[
                                                    'shrink-0 rounded-full px-2 py-0.5 text-[9.5px] font-extrabold sm:px-2.5 sm:text-[10px]',
                                                    card.badgeClass,
                                                ]"
                                            >
                                                {{ card.badgeText }}
                                            </span>
                                        </div>

                                        <div
                                            class="mt-2 space-y-1 rounded-xl bg-white/90 px-2.5 py-2 text-[11.5px] ring-1 ring-black/[0.05] sm:mt-2.5 sm:px-3 sm:text-xs"
                                        >
                                            <div v-if="card.status.starts_at_label" class="flex items-center justify-between gap-2">
                                                <span class="font-medium text-[#60706D]">Dibuka</span>
                                                <span class="font-extrabold tabular-nums text-[#14201E]">{{ card.status.starts_at_label }}</span>
                                            </div>
                                            <div v-if="card.status.ends_at_label" class="flex items-center justify-between gap-2">
                                                <span class="font-medium text-[#60706D]">Ditutup</span>
                                                <span class="font-extrabold tabular-nums text-[#14201E]">{{ card.status.ends_at_label }}</span>
                                            </div>
                                            <p
                                                v-if="!card.status.starts_at_label && !card.status.ends_at_label"
                                                class="text-[11px] font-medium text-[#546460]"
                                            >
                                                {{ card.status.message }}
                                            </p>
                                        </div>
                                    </div>

                                    <p v-if="card.extraNote" class="mt-2 text-[10.5px] font-semibold leading-snug text-[#9A4E16] sm:text-[11px]">
                                        ✓ {{ card.extraNote }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Exclusive VVIP Box (No Price Displayed) -->
                        <div
                            class="shadow-xs rounded-2xl border border-[#EAD8A6] bg-gradient-to-br from-[#FFF9EA] via-[#FFFDF7] to-[#FAF1D6] p-3.5 sm:p-4"
                        >
                            <div class="flex items-start gap-2.5 sm:gap-3">
                                <span
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#F4C46A]/30 text-[#9A6E14] ring-1 ring-[#D4A024]/30 sm:h-10 sm:w-10 sm:rounded-2xl"
                                >
                                    <Crown class="h-4 w-4 sm:h-5 sm:w-5" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <span
                                        class="inline-flex items-center rounded-full bg-[#9A6E14]/10 px-2 py-0.5 text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-[#8A5D0A] sm:px-2.5 sm:text-[10px]"
                                    >
                                        Khusus VVIP · Buka Kapan Saja
                                    </span>
                                    <h3 class="mt-1 text-[13.5px] font-extrabold leading-snug text-[#14201E] sm:text-[15px]">
                                        Ingin Pesan Tiket VVIP Sebelum Periode Dibuka?
                                    </h3>
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-[#546460] sm:mt-1 sm:text-xs">
                                        {{ flyer.vvip_note }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-2.5 sm:mt-3">
                                <a
                                    v-if="flyer.vvip_whatsapp_url"
                                    :href="flyer.vvip_whatsapp_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="flex w-full items-center justify-center gap-2 rounded-full bg-[#F47B25] px-4 py-2.5 text-xs font-extrabold text-white shadow-[0_8px_20px_rgba(244,123,37,0.22)] transition hover:bg-[#E06A18] active:scale-[0.99] sm:px-5 sm:py-3"
                                >
                                    <MessageCircle class="h-4 w-4 shrink-0" />
                                    <span>Hubungi Panitia</span>
                                </a>
                                <div
                                    v-else
                                    class="rounded-xl bg-white/80 px-3 py-2 text-center text-[11px] font-semibold text-[#7A5612] ring-1 ring-[#EAD8A6] sm:text-[11.5px]"
                                >
                                    Silakan hubungi {{ flyer.vvip_contact_name || 'Panitia Resmi GALAKSI' }} untuk pemesanan kursi VVIP lebih awal.
                                </div>
                            </div>
                        </div>

                        <!-- Flyer Footer Actions -->
                        <div class="flex items-center justify-between gap-2 border-t border-[#F0EFEA] pt-2.5 sm:pt-3">
                            <button
                                type="button"
                                @click="emit('dismiss-today')"
                                class="cursor-pointer rounded-full px-2.5 py-1.5 text-[11px] font-bold text-[#60706D] transition hover:bg-[#F3F5F4] hover:text-[#14201E] sm:px-3 sm:text-[11.5px]"
                            >
                                Sembunyikan hari ini
                            </button>
                            <button
                                type="button"
                                @click="emit('close')"
                                class="cursor-pointer rounded-full bg-[#14201E] px-5 py-2 text-xs font-extrabold text-white transition hover:bg-[#233431] active:scale-95 sm:py-2.5"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
