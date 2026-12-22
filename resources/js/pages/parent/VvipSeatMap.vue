<script setup lang="ts">
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import { formatRupiah } from '@/lib/galaksiFormat';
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

interface Props {
    family: { id: number; parent_name: string; kk_number: string };
    vvipTier: { id: number; name: string; min_price: number };
    rows: Record<string, { LEFT: SeatItem[]; RIGHT: SeatItem[] }>;
    pendingPaymentCode: string | null;
    feeSettings?: { qris_fee_percent: number; fb_runner_fee: number };
}

const props = withDefaults(defineProps<Props>(), {
    feeSettings: () => ({ qris_fee_percent: 0.7, fb_runner_fee: 2000 }),
});

const wingFilter = ref<'ALL' | 'LEFT' | 'RIGHT'>('ALL');
const mobileSeatRange = ref<'1-9' | '10-18' | '19-26' | 'ALL'>('1-9');
const showMobileCheckoutSheet = ref(false);

const mobileRangeOptions: Array<{ id: '1-9' | '10-18' | '19-26' | 'ALL'; label: string }> = [
    { id: '1-9', label: '01–09' },
    { id: '10-18', label: '10–18' },
    { id: '19-26', label: '19–26' },
    { id: 'ALL', label: 'Semua' },
];

function visibleSeatsForDevice(seats: SeatItem[], isDesktop = false): SeatItem[] {
    if (isDesktop || mobileSeatRange.value === 'ALL') return seats;
    const [min, max] = mobileSeatRange.value === '1-9' ? [1, 9] : mobileSeatRange.value === '10-18' ? [10, 18] : [19, 26];
    return seats.filter((s) => s.seat_number >= min && s.seat_number <= max);
}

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
} = usePaymentMethodOptions('ticketing', () => Number(form.donation_amount || 0), qrisFeePercent);
const totalPayable = computed(() => Number(form.donation_amount || 0) + qrisFeeAmount.value);
const formattedDonationAmount = computed(() => {
    const val = Number(form.donation_amount || 0);
    return val > 0 ? val.toLocaleString('id-ID') : '';
});

function handleNominalInput(event: Event) {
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
    Object.values(props.rows).forEach((r) => {
        r.LEFT.forEach((s) => {
            if (s.status === 'AVAILABLE') leftAvailable++;
        });
        r.RIGHT.forEach((s) => {
            if (s.status === 'AVAILABLE') rightAvailable++;
        });
    });
    return { leftAvailable, rightAvailable };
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

    <main class="relative z-10 mx-auto w-full max-w-xl space-y-3.5 px-4 pb-36 pt-3.5 lg:max-w-[1520px] lg:space-y-6 lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Back & Availability Pill Bar -->
        <div class="flex items-center justify-between gap-2.5">
            <Link
                href="/parent/dashboard"
                class="shadow-2xs hidden items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#2E3C39] ring-1 ring-black/[0.06] transition hover:text-[#007B69] lg:inline-flex"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Kembali ke Portal Wali Murid</span>
            </Link>

            <div
                class="inline-flex w-full items-center justify-between gap-2 rounded-2xl bg-[#FAF6EC] px-4 py-2 text-xs font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] lg:w-auto lg:justify-center lg:rounded-full"
            >
                <span class="inline-flex items-center gap-1.5">
                    <Crown class="h-3.5 w-3.5 text-[#D4A024]" />
                    <span>{{ totalSeatsCount.available }} / {{ totalSeatsCount.total }} Kursi VVIP Tersedia</span>
                </span>
                <span class="rounded-full bg-white/80 px-2 py-0.5 text-[10px] font-bold text-[#005E50] ring-1 ring-[#EAE0C8] lg:hidden">
                    Hold 10m
                </span>
            </div>
        </div>

        <!-- Compact Heading, Legend & Wing Filter Card -->
        <div
            class="flex flex-col justify-between gap-4 rounded-3xl bg-white p-4 shadow-[0_14px_40px_rgba(16,42,35,0.05)] ring-1 ring-black/[0.06] sm:p-6 lg:flex-row lg:items-center"
        >
            <div class="min-w-0">
                <span class="block truncate text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                    Graha Cakrawala UM
                </span>
                <h1 class="text-galaksi-gold mt-0.5 truncate text-xl font-extrabold tracking-tight sm:text-2xl lg:text-3xl">
                    Paket Tiket VVIP
                </h1>
                <p class="mt-1 max-w-2xl text-[11.5px] leading-relaxed text-[#546460] sm:text-xs">
                    Paket khusus Wali Murid berisi <strong class="text-[#005E50]">2 tiket VVIP</strong> (min.
                    <strong class="text-[#9A6E14]">{{ formatRupiah(vvipMinPrice) }}</strong> · bonus 2× Voucher Bazar Rp 25rb). Pembeli tidak
                    memilih nomor kursi — <strong class="text-[#005E50]">panitia akan menentukan posisi kursi terbaik untuk Anda</strong>.
                </p>
            </div>

            <!-- Legend + Wing Filter -->
            <div class="flex shrink-0 flex-col items-stretch gap-2.5 lg:items-end">
                <div class="flex flex-wrap items-center justify-center gap-3 rounded-2xl bg-[#FAFBF9] px-3 py-2 text-[10px] font-bold text-[#3F514E] ring-1 ring-black/[0.05] sm:text-[11px] lg:justify-end lg:gap-4 lg:bg-transparent lg:p-0 lg:ring-0">
                    <span class="inline-flex items-center justify-center gap-1 lg:justify-start">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#94CFC0] bg-[#E3F3ED] shadow-[0_2px_0_#9AC7BA]" />
                        <span>Area Tersedia</span>
                    </span>
                    <span class="inline-flex items-center justify-center gap-1 lg:justify-start">
                        <span class="h-3.5 w-3.5 shrink-0 rounded-t-md border border-[#D4DCD9] bg-[#DCE2DF] shadow-[0_2px_0_#BFC9C5]" />
                        <span>Terisi / Dialokasikan</span>
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-[#FDF9EE] px-2.5 py-0.5 text-[10px] font-extrabold text-[#9A6E14] ring-1 ring-[#EFE2BD]">
                        Kursi Diatur Panitia
                    </span>
                </div>

                <div
                    class="grid w-full grid-cols-3 gap-1 rounded-2xl bg-slate-200/70 p-1 text-[11px] font-extrabold lg:inline-flex lg:w-auto lg:rounded-full lg:bg-[#F2F5F4] lg:text-xs lg:font-bold lg:ring-1 lg:ring-black/[0.04]"
                >
                    <button
                        type="button"
                        @click="wingFilter = 'ALL'"
                        :class="[
                            'h-9 cursor-pointer whitespace-nowrap rounded-xl px-2 transition lg:h-auto lg:rounded-full lg:px-3.5 lg:py-1.5',
                            wingFilter === 'ALL' ? 'shadow-2xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Semua ({{ totalSeatsCount.available }})
                    </button>
                    <button
                        type="button"
                        @click="wingFilter = 'LEFT'"
                        :class="[
                            'h-9 cursor-pointer whitespace-nowrap rounded-xl px-2 transition lg:h-auto lg:rounded-full lg:px-3.5 lg:py-1.5',
                            wingFilter === 'LEFT' ? 'shadow-2xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Kiri ({{ wingSeatCounts.leftAvailable }})
                    </button>
                    <button
                        type="button"
                        @click="wingFilter = 'RIGHT'"
                        :class="[
                            'h-9 cursor-pointer whitespace-nowrap rounded-xl px-2 transition lg:h-auto lg:rounded-full lg:px-3.5 lg:py-1.5',
                            wingFilter === 'RIGHT' ? 'shadow-2xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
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
            <span class="font-bold text-[#9A6E14]">Anda memiliki pesanan Paket Tiket VVIP yang sedang menunggu pembayaran.</span>
            <Link :href="`/payments/${pendingPaymentCode}`" class="rounded-full bg-[#064E3B] px-5 py-2.5 font-extrabold text-[#F2C24E]">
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
                    <div class="mt-0.5 text-xs font-extrabold uppercase tracking-[0.22em] text-[#F2C24E] sm:text-sm">
                        PANGGUNG UTAMA GALAKSI 2027
                    </div>
                </div>
                <div class="mx-auto h-2 w-[86%] rounded-b-xl bg-gradient-to-r from-transparent via-[#D4A024]/70 to-transparent blur-[1px]" />
                <p class="mt-2 text-center text-[11px] font-semibold text-emerald-100/90">
                    Preview zona auditorium VVIP (Baris A &amp; B) · Penempatan kursi terbaik ditentukan oleh panitia
                </p>
            </div>

            <!-- Mobile Seat Block Zoom Switcher (< lg) -->
            <div class="mt-3.5 flex items-center justify-between gap-2 rounded-2xl bg-white/95 p-1.5 shadow-sm ring-1 ring-black/[0.06] lg:hidden">
                <span class="pl-2 text-[10.5px] font-extrabold uppercase tracking-wider text-[#005E50]">Nomor:</span>
                <div class="grid flex-1 grid-cols-4 gap-1">
                    <button
                        v-for="opt in mobileRangeOptions"
                        :key="opt.id"
                        type="button"
                        @click="mobileSeatRange = opt.id"
                        :class="[
                            'h-7 cursor-pointer rounded-xl text-[10.5px] font-extrabold transition',
                            mobileSeatRange === opt.id ? 'bg-[#064E3B] text-[#F2C24E]' : 'bg-slate-100 text-slate-600',
                        ]"
                    >
                        {{ opt.label }}
                    </button>
                </div>
            </div>

            <!-- Desktop 3D Symmetric Auditorium View (>= lg) -->
            <div class="relative mt-5 hidden [perspective:1200px] lg:block">
                <!-- Unified Left + Center Aisle + Right when ALL -->
                <div
                    v-if="wingFilter === 'ALL'"
                    class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_50px_rgba(6,78,59,0.12)] ring-1 ring-black/[0.06] [transform:rotateX(7deg)]"
                >
                    <div class="mb-4 flex items-center justify-between border-b border-[#EEF1EF] pb-3 text-xs">
                        <div class="flex items-center gap-2 font-extrabold text-[#14201E]">
                            <Armchair class="h-4 w-4 text-[#007B69]" />
                            <span>Sektor Sayap Kiri (L01 – L26)</span>
                        </div>
                        <span class="rounded-full bg-[#FAF6EC] px-3 py-1 text-[10.5px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                            Lorong Tengah VVIP
                        </span>
                        <div class="flex items-center gap-2 font-extrabold text-[#14201E]">
                            <span>Sektor Sayap Kanan (R01 – R26)</span>
                            <Armchair class="h-4 w-4 text-[#007B69]" />
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div
                            v-for="(sides, rowLabel) in rows"
                            :key="`DESK-ALL-${rowLabel}`"
                            :class="[
                                'rounded-2xl p-3 transition',
                                rowLabel === 'B'
                                    ? 'bg-[#F4F8F6] ring-1 ring-[#007B69]/15 shadow-inner'
                                    : 'bg-[#FAFBF9] ring-1 ring-black/[0.05]',
                            ]"
                        >
                            <div class="mb-2 flex items-center justify-between px-1 text-[10.5px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                                <span>Baris {{ rowLabel }} · Kiri</span>
                                <span class="text-[#006858]">{{ rowLabel === 'A' ? 'Terdepan (Paling Dekat Panggung)' : 'Teras Elevated Baris B' }}</span>
                                <span>Baris {{ rowLabel }} · Kanan</span>
                            </div>

                            <div class="grid grid-cols-12 items-center gap-2">
                                <!-- Left 26 seats in crisp 13x2 staggered sub-rows -->
                                <div class="col-span-5 grid grid-cols-[repeat(13,minmax(0,1fr))] gap-1">
                                    <button
                                        v-for="seat in sides.LEFT"
                                        :key="seat.id"
                                        type="button"
                                        disabled
                                        :aria-label="seat.seat_code"
                                        :class="[
                                            'relative flex h-8 flex-col items-center justify-center rounded-b-md rounded-t-lg border text-[10px] font-extrabold tabular-nums transition-all',
                                            seatButtonClass(seat),
                                        ]"
                                    >
                                        <span class="pointer-events-none h-1 w-3/5 rounded-full bg-current opacity-20" />
                                        <span class="leading-none">{{ seat.seat_number }}</span>
                                    </button>
                                </div>

                                <!-- Center 3D Gold Carpet Aisle -->
                                <div class="col-span-2 flex flex-col items-center justify-center py-1">
                                    <div class="flex h-14 w-10 items-center justify-center rounded-xl border border-[#EAD8A6] bg-gradient-to-b from-[#FAF3DF] to-[#F3E5BE] shadow-inner">
                                        <span class="text-[9px] font-extrabold uppercase tracking-widest text-[#9A6E14] [writing-mode:vertical-rl]">
                                            LORONG
                                        </span>
                                    </div>
                                </div>

                                <!-- Right 26 seats -->
                                <div class="col-span-5 grid grid-cols-[repeat(13,minmax(0,1fr))] gap-1">
                                    <button
                                        v-for="seat in sides.RIGHT"
                                        :key="seat.id"
                                        type="button"
                                        disabled
                                        :aria-label="seat.seat_code"
                                        :class="[
                                            'relative flex h-8 flex-col items-center justify-center rounded-b-md rounded-t-lg border text-[10px] font-extrabold tabular-nums transition-all',
                                            seatButtonClass(seat),
                                        ]"
                                    >
                                        <span class="pointer-events-none h-1 w-3/5 rounded-full bg-current opacity-20" />
                                        <span class="leading-none">{{ seat.seat_number }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Single Wing Full Zoom on Desktop (LEFT or RIGHT) -->
                <div
                    v-else
                    class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_50px_rgba(6,78,59,0.12)] ring-1 ring-black/[0.06] [transform:rotateX(6deg)]"
                >
                    <div class="mb-4 flex items-center justify-between border-b border-[#EEF1EF] pb-3">
                        <div class="flex items-center gap-2">
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                                <Armchair class="h-4 w-4" />
                            </span>
                            <div>
                                <h2 class="text-sm font-extrabold text-[#14201E]">
                                    {{ wingFilter === 'LEFT' ? 'Sektor Sayap Kiri (A-L01 – B-L26)' : 'Sektor Sayap Kanan (A-R01 – B-R26)' }}
                                </h2>
                                <p class="text-[11px] text-[#60706D]">
                                    {{
                                        wingFilter === 'LEFT'
                                            ? 'Menghadap panggung sisi kiri · Dekat lorong tengah di sebelah kanan'
                                            : 'Menghadap panggung sisi kanan · Dekat lorong tengah di sebelah kiri'
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div
                            v-for="(sides, rowLabel) in rows"
                            :key="`DESK-ONE-${rowLabel}`"
                            :class="[
                                'flex items-center gap-3 rounded-2xl p-3',
                                rowLabel === 'B' ? 'bg-[#F4F8F6] ring-1 ring-[#007B69]/15' : 'bg-[#FAFBF9] ring-1 ring-black/[0.05]',
                            ]"
                        >
                            <div class="w-16 shrink-0 rounded-xl bg-[#FAF6EC] py-2 text-center text-xs font-extrabold uppercase text-[#9A6E14] ring-1 ring-[#EAE0C8]">
                                Baris {{ rowLabel }}
                            </div>
                            <div class="grid flex-1 grid-cols-[repeat(26,minmax(0,1fr))] gap-1">
                                <button
                                    v-for="seat in wingFilter === 'LEFT' ? sides.LEFT : sides.RIGHT"
                                    :key="seat.id"
                                    type="button"
                                    disabled
                                    :aria-label="seat.seat_code"
                                    :class="[
                                        'relative flex h-10 flex-col items-center justify-center rounded-b-md rounded-t-xl border text-[11px] font-extrabold tabular-nums transition-all',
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
            </div>

            <!-- Mobile 3D Ergonomic Wing Decks (< lg) -->
            <div class="relative mt-3.5 space-y-3.5 lg:hidden">
                <!-- Left Wing Card -->
                <div
                    v-if="wingFilter === 'ALL' || wingFilter === 'LEFT'"
                    class="rounded-3xl bg-white/95 p-4 shadow-md ring-1 ring-black/[0.06]"
                >
                    <div class="mb-3 flex items-center justify-between gap-2 border-b border-[#F0EFEA] pb-2.5">
                        <div class="flex min-w-0 items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                                <Armchair class="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <h2 class="truncate text-xs font-extrabold text-[#14201E]">Sayap Kiri (L01 – L26)</h2>
                                <p class="truncate text-[10.5px] text-[#60706D]">
                                    {{ mobileSeatRange === 'ALL' ? 'Geser ke samping untuk kursi 01–26' : `Menampilkan kursi ${mobileSeatRange}` }}
                                </p>
                            </div>
                        </div>
                        <span class="shrink-0 rounded-full bg-[#FAF6EC] px-2.5 py-0.5 text-[10px] font-extrabold text-[#9A6E14]">
                            {{ wingSeatCounts.leftAvailable }} kosong
                        </span>
                    </div>

                    <div :class="mobileSeatRange === 'ALL' ? 'overflow-x-auto pb-1.5' : ''">
                        <div :class="mobileSeatRange === 'ALL' ? 'min-w-[780px] space-y-3' : 'space-y-3'">
                            <div
                                v-for="(sides, rowLabel) in rows"
                                :key="`MOB-L-${rowLabel}`"
                                :class="[
                                    'rounded-2xl p-2.5',
                                    rowLabel === 'B' ? 'bg-[#F2F7F5] ring-1 ring-[#007B69]/15' : 'bg-[#FAFBF9] ring-1 ring-black/[0.05]',
                                ]"
                            >
                                <div class="mb-2 flex items-center justify-between text-[10px] font-extrabold uppercase tracking-wider">
                                    <span class="rounded-lg bg-[#FAF6EC] px-2 py-0.5 text-[#9A6E14] ring-1 ring-[#EAE0C8]">Baris {{ rowLabel }}</span>
                                    <span class="text-[#60706D]">{{ rowLabel === 'A' ? 'Dekat Panggung' : 'Belakang A' }}</span>
                                </div>

                                <div
                                    :class="
                                        mobileSeatRange === 'ALL'
                                            ? 'grid grid-cols-[repeat(26,minmax(0,1fr))] gap-1'
                                            : 'grid grid-cols-9 gap-1.5'
                                    "
                                >
                                    <button
                                        v-for="seat in visibleSeatsForDevice(sides.LEFT, false)"
                                        :key="seat.id"
                                        type="button"
                                        disabled
                                        :aria-label="seat.seat_code"
                                        :class="[
                                            'relative flex h-10 flex-col items-center justify-center rounded-b-md rounded-t-xl border text-[11px] font-extrabold tabular-nums transition-all',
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
                </div>

                <!-- Right Wing Card -->
                <div
                    v-if="wingFilter === 'ALL' || wingFilter === 'RIGHT'"
                    class="rounded-3xl bg-white/95 p-4 shadow-md ring-1 ring-black/[0.06]"
                >
                    <div class="mb-3 flex items-center justify-between gap-2 border-b border-[#F0EFEA] pb-2.5">
                        <div class="flex min-w-0 items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                                <Armchair class="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <h2 class="truncate text-xs font-extrabold text-[#14201E]">Sayap Kanan (R01 – R26)</h2>
                                <p class="truncate text-[10.5px] text-[#60706D]">
                                    {{ mobileSeatRange === 'ALL' ? 'Geser ke samping untuk kursi 01–26' : `Menampilkan kursi ${mobileSeatRange}` }}
                                </p>
                            </div>
                        </div>
                        <span class="shrink-0 rounded-full bg-[#FAF6EC] px-2.5 py-0.5 text-[10px] font-extrabold text-[#9A6E14]">
                            {{ wingSeatCounts.rightAvailable }} kosong
                        </span>
                    </div>

                    <div :class="mobileSeatRange === 'ALL' ? 'overflow-x-auto pb-1.5' : ''">
                        <div :class="mobileSeatRange === 'ALL' ? 'min-w-[780px] space-y-3' : 'space-y-3'">
                            <div
                                v-for="(sides, rowLabel) in rows"
                                :key="`MOB-R-${rowLabel}`"
                                :class="[
                                    'rounded-2xl p-2.5',
                                    rowLabel === 'B' ? 'bg-[#F2F7F5] ring-1 ring-[#007B69]/15' : 'bg-[#FAFBF9] ring-1 ring-black/[0.05]',
                                ]"
                            >
                                <div class="mb-2 flex items-center justify-between text-[10px] font-extrabold uppercase tracking-wider">
                                    <span class="rounded-lg bg-[#FAF6EC] px-2 py-0.5 text-[#9A6E14] ring-1 ring-[#EAE0C8]">Baris {{ rowLabel }}</span>
                                    <span class="text-[#60706D]">{{ rowLabel === 'A' ? 'Dekat Panggung' : 'Belakang A' }}</span>
                                </div>

                                <div
                                    :class="
                                        mobileSeatRange === 'ALL'
                                            ? 'grid grid-cols-[repeat(26,minmax(0,1fr))] gap-1'
                                            : 'grid grid-cols-9 gap-1.5'
                                    "
                                >
                                    <button
                                        v-for="seat in visibleSeatsForDevice(sides.RIGHT, false)"
                                        :key="seat.id"
                                        type="button"
                                        disabled
                                        :aria-label="seat.seat_code"
                                        :class="[
                                            'relative flex h-10 flex-col items-center justify-center rounded-b-md rounded-t-xl border text-[11px] font-extrabold tabular-nums transition-all',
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
                </div>
            </div>
        </section>

        <!-- Bottom Hold & Checkout Card (Desktop >= 1024px) -->
        <form
            @submit.prevent="submitHold"
            class="hidden rounded-3xl bg-white p-5 shadow-[0_18px_48px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-6 lg:block"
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
                            <label for="vvip-nominal-desktop" class="text-[11px] font-extrabold uppercase tracking-wider text-[#546460]">
                                Nominal Paket 2 Tiket
                            </label>
                            <span class="rounded-full bg-[#FDF9EE] px-2.5 py-0.5 text-[11px] font-extrabold text-[#9A6E14] ring-1 ring-[#EFE2BD]">
                                Min. {{ formatRupiah(vvipMinPrice) }}
                            </span>
                        </div>

                        <div
                            class="mt-3 flex h-11 items-center overflow-hidden rounded-xl border border-[#DCE3E0] bg-white transition focus-within:border-[#007B69] focus-within:ring-2 focus-within:ring-[#007B69]/15"
                        >
                            <span class="flex h-full select-none items-center border-r border-[#E7ECEA] bg-[#F3F6F4] px-3.5 text-xs font-extrabold text-[#546460]">
                                Rp
                            </span>
                            <input
                                id="vvip-nominal-desktop"
                                :value="formattedDonationAmount"
                                @input="handleNominalInput"
                                type="text"
                                inputmode="numeric"
                                autocomplete="off"
                                :placeholder="vvipMinPrice.toLocaleString('id-ID')"
                                required
                                class="h-full w-full bg-transparent px-3.5 text-sm font-extrabold tabular-nums text-[#14201E] outline-none"
                            />
                        </div>

                        <p v-if="form.errors.donation_amount" class="mt-1.5 text-xs font-bold text-rose-600">{{ form.errors.donation_amount }}</p>
                        <p v-else-if="Number(form.donation_amount || 0) < vvipMinPrice" class="mt-1.5 text-[11px] font-bold text-rose-600">
                            Minimal nominal paket VVIP adalah {{ formatRupiah(vvipMinPrice) }}.
                        </p>
                        <p v-else class="mt-1.5 text-[11px] font-medium text-[#60706D]">
                            Masukkan nominal paket 2 kursi VVIP (minimal {{ formatRupiah(vvipMinPrice) }}).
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
                <div class="flex flex-col justify-between rounded-2xl bg-[#F4F8F6] p-4 ring-1 ring-[#064E3B]/10 lg:col-span-4">
                    <div class="space-y-1.5 text-xs">
                        <div class="flex items-center justify-between text-[#546460]">
                            <span>Nominal Paket (2 Kursi)</span>
                            <span class="font-bold tabular-nums text-[#14201E]">{{ formatRupiah(Number(form.donation_amount || 0)) }}</span>
                        </div>
                        <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-[#546460]">
                            <span>Biaya Layanan</span>
                            <span class="font-semibold tabular-nums text-[#14201E]">{{ formatRupiah(qrisFeeAmount) }}</span>
                        </div>
                        <div class="flex items-center justify-between border-t border-[#064E3B]/10 pt-2 text-sm font-extrabold text-[#005E50]">
                            <span>Total Bayar ({{ methodBadgeLabel }})</span>
                            <span class="tabular-nums">{{ formatRupiah(totalPayable) }}</span>
                        </div>
                    </div>

                    <div class="mt-3">
                        <button
                            type="submit"
                            :disabled="Boolean(pendingPaymentCode) || form.donation_amount < vvipMinPrice || form.processing"
                            class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#064E3B] px-5 text-xs font-extrabold text-[#F2C24E] shadow-[0_8px_20px_rgba(6,78,59,0.2)] transition hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-45"
                        >
                            <Lock class="h-4 w-4" />
                            <span>{{ form.processing ? 'Memproses Pesanan...' : 'Pesan Paket VVIP →' }}</span>
                        </button>
                        <p class="mt-2 text-center text-[10.5px] font-semibold text-[#60706D]">
                            Kuota ditahan 10 menit selama proses pembayaran
                        </p>
                    </div>
                </div>
            </div>
        </form>
    </main>

    <!-- Mobile Sticky Bottom VVIP Action Bar (< 1024px) -->
    <div v-if="!pendingPaymentCode" class="fixed inset-x-0 bottom-[calc(4.4rem+env(safe-area-inset-bottom))] z-30 px-4 lg:hidden">
        <div
            class="mx-auto flex w-full max-w-xl items-center justify-between gap-2.5 rounded-2xl border border-emerald-900/10 bg-[#064E3B] px-3.5 py-2.5 text-white shadow-[0_12px_30px_rgba(6,78,59,0.28)]"
        >
            <div class="min-w-0 flex-1">
                <div class="text-[11px] font-bold text-[#F2C24E]">Paket 2 Tiket VVIP · Kursi Diatur Panitia</div>
                <div class="mt-0.5 text-[11px] font-extrabold tabular-nums text-emerald-100">
                    Total: {{ formatRupiah(totalPayable) }} ({{ methodBadgeLabel }})
                </div>
            </div>

            <button
                type="button"
                @click="showMobileCheckoutSheet = true"
                class="shrink-0 cursor-pointer rounded-xl bg-[#F2C24E] px-3.5 py-2 text-xs font-extrabold text-[#052920] transition active:scale-95"
            >
                Pesan VVIP →
            </button>
        </div>
    </div>

    <!-- Mobile Slide-Up VVIP Checkout Bottom Sheet (< 1024px) -->
    <Teleport to="body">
        <div
            v-if="showMobileCheckoutSheet"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/55 lg:hidden"
            @click.self="showMobileCheckoutSheet = false"
        >
            <form
                @submit.prevent="submitHold"
                class="galaksi-sheet-enter max-h-[90dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[#14201E] shadow-2xl"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-slate-200" />
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">Konfirmasi Kursi VVIP</span>
                        <h3 class="mt-0.5 text-base font-extrabold text-slate-900">{{ family.parent_name }}</h3>
                    </div>
                    <button
                        type="button"
                        @click="showMobileCheckoutSheet = false"
                        aria-label="Tutup"
                        class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 active:scale-90"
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
                        <label for="vvip-nominal-mobile" class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                            Nominal Paket 2 Tiket VVIP
                        </label>
                        <span class="rounded-full bg-[#FDF9EE] px-2.5 py-0.5 text-[11px] font-extrabold text-[#9A6E14] ring-1 ring-[#EFE2BD]">
                            Min. {{ formatRupiah(vvipMinPrice) }}
                        </span>
                    </div>
                    <div
                        class="mt-2 flex h-11 items-center overflow-hidden rounded-xl border border-slate-200 bg-slate-50 transition focus-within:border-[#007B69] focus-within:bg-white focus-within:ring-2 focus-within:ring-[#007B69]/15"
                    >
                        <span class="flex h-full select-none items-center border-r border-slate-200 bg-slate-100 px-3.5 text-xs font-extrabold text-slate-600">
                            Rp
                        </span>
                        <input
                            id="vvip-nominal-mobile"
                            :value="formattedDonationAmount"
                            @input="handleNominalInput"
                            type="text"
                            inputmode="numeric"
                            autocomplete="off"
                            :placeholder="vvipMinPrice.toLocaleString('id-ID')"
                            required
                            class="h-full w-full bg-transparent px-3.5 text-sm font-extrabold tabular-nums text-slate-900 outline-none"
                        />
                    </div>
                    <p v-if="form.errors.donation_amount" class="mt-1 text-xs font-bold text-rose-600">{{ form.errors.donation_amount }}</p>
                </div>

                <!-- Summary Fee -->
                <div class="mt-4 space-y-1 rounded-2xl bg-[#F8FAF9] p-3.5 text-xs ring-1 ring-slate-200/70">
                    <div class="flex justify-between text-slate-600">
                        <span>Bonus Termasuk</span>
                        <span class="font-bold text-[#9A6E14]">2× Voucher Bazar Rp 25.000</span>
                    </div>
                    <div v-if="qrisFeeAmount > 0" class="flex justify-between text-slate-500">
                        <span>Biaya Layanan</span>
                        <span class="tabular-nums">{{ formatRupiah(qrisFeeAmount) }}</span>
                    </div>
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-sm font-extrabold text-[#005E50]">
                        <span>Total Bayar ({{ methodBadgeLabel }})</span>
                        <span class="tabular-nums">{{ formatRupiah(totalPayable) }}</span>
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
                    class="mt-4 flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#064E3B] text-xs font-extrabold text-[#F2C24E] shadow-sm transition active:scale-95 disabled:opacity-50"
                >
                    <Lock class="h-4 w-4" />
                    <span>{{ form.processing ? 'Memproses...' : `Pesan Paket VVIP (${formatRupiah(totalPayable)})` }}</span>
                </button>
                <p class="mt-2 text-center text-[10px] font-semibold text-slate-400">Kuota ditahan 10 menit selama proses pembayaran</p>
            </form>
        </div>
    </Teleport>
</template>
