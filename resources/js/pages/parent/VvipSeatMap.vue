<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { calculateQrisFee, formatPercentLabel, formatRupiah } from '@/lib/galaksiFormat';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Armchair, ArrowLeft, Crown, Lock, Sparkles, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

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

const qrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const qrisFeeAmount = computed(() => calculateQrisFee(Number(form.donation_amount || 0), qrisFeePercent.value));
const totalPayable = computed(() => Number(form.donation_amount || 0) + qrisFeeAmount.value);

const selectedSeats = ref<SeatItem[]>([]);
const form = useForm({
    seat_ids: [] as number[],
    donation_amount: props.vvipTier.min_price,
});

function isSelected(seatId: number): boolean {
    return selectedSeats.value.some((s) => s.id === seatId);
}

function toggleSeat(seat: SeatItem) {
    if (seat.status !== 'AVAILABLE' || props.pendingPaymentCode) return;

    if (isSelected(seat.id)) {
        selectedSeats.value = selectedSeats.value.filter((s) => s.id !== seat.id);
        return;
    }

    if (selectedSeats.value.length >= 2) {
        selectedSeats.value = [selectedSeats.value[1], seat];
    } else {
        selectedSeats.value = [...selectedSeats.value, seat];
    }
}

function removeSelectedSeat(seatId: number) {
    selectedSeats.value = selectedSeats.value.filter((s) => s.id !== seatId);
}

function seatButtonClass(seat: SeatItem): string {
    if (isSelected(seat.id)) {
        return 'border-[#B57710] bg-gradient-to-b from-[#F2C24E] to-[#D4A024] text-[#14201E] -translate-y-0.5 shadow-md ring-2 ring-[#F2C24E]/60 cursor-pointer';
    }
    if (seat.status === 'AVAILABLE') {
        return 'border-[#CBE5DC] bg-white text-[#005E50] hover:border-[#D4A024] hover:bg-[#FCF6E4] hover:-translate-y-0.5 cursor-pointer shadow-2xs';
    }
    if (seat.status === 'HELD') {
        return 'border-[#F3D8A4] bg-[#FEF3C7] text-[#92400E] cursor-not-allowed opacity-85';
    }
    return 'border-[#E2E7E5] bg-[#F1F3F2] text-[#A2ADA9] cursor-not-allowed opacity-70';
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

const nominalPresets = computed(() => {
    const min = Math.max(100000, Number(props.vvipTier.min_price || 500000));
    return [min, min + 250000, min + 500000];
});

function submitHold() {
    if (selectedSeats.value.length !== 2) return;
    form.seat_ids = selectedSeats.value.map((s) => s.id);
    form.post('/parent/vvip/hold');
}
</script>

<template>
    <Head title="Cinema Seat Map Kursi VVIP — GALAKSI 2027" />

    <main class="relative z-10 mx-auto w-full max-w-xl space-y-4 px-4 pb-24 pt-4 lg:max-w-[1520px] lg:space-y-6 lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Back & Availability Pill Bar (Desktop / Quick Pill on Mobile) -->
        <div class="flex flex-wrap items-center justify-between gap-2.5">
            <Link
                href="/parent/dashboard"
                class="shadow-2xs hidden items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#2E3C39] ring-1 ring-black/[0.06] transition hover:text-[#007B69] lg:inline-flex"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Kembali ke Portal Wali Murid</span>
            </Link>

            <div
                class="inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-[#FAF6EC] px-4 py-2 text-xs font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8] lg:w-auto lg:rounded-full"
            >
                <Crown class="h-3.5 w-3.5 text-[#D4A024]" />
                <span>{{ totalSeatsCount.available }} / {{ totalSeatsCount.total }} Kursi VVIP Tersedia</span>
            </div>
        </div>

        <!-- Editorial Heading & Legend Card -->
        <div
            class="flex flex-col justify-between gap-5 rounded-3xl bg-white p-6 shadow-[0_14px_40px_rgba(16,42,35,0.05)] ring-1 ring-black/[0.06] sm:p-7 lg:flex-row lg:items-center"
        >
            <div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                    Pemilihan Kursi VVIP · Graha Cakrawala UM
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl">Cinema Seat Map Kursi VVIP</h1>
                <p class="mt-1.5 max-w-2xl text-xs leading-relaxed text-[#546460] sm:text-sm">
                    Pilih tepat <strong class="text-[#005E50]">2 kursi VVIP</strong> untuk
                    <strong class="text-[#14201E]">{{ family.parent_name }}</strong
                    >. Sudah termasuk <strong class="text-[#9A6E14]">2× Voucher Bazar Rp 25.000</strong>. Kursi terkunci selama 10 menit saat proses
                    pembayaran QRIS.
                </p>
            </div>

            <!-- Legend + Wing Filter -->
            <div class="flex flex-col items-start gap-3 lg:items-end">
                <div class="flex flex-wrap items-center gap-3 text-[11px] font-bold text-[#3F514E]">
                    <span class="inline-flex items-center gap-1.5"
                        ><span class="shadow-2xs h-4 w-4 rounded-md border border-[#CBE5DC] bg-white" /> Tersedia</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><span class="h-4 w-4 rounded-md border border-[#B57710] bg-[#D4A024]" /> Dipilih (2)</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><span class="h-4 w-4 rounded-md border border-[#F3D8A4] bg-[#FEF3C7]" /> Dikunci 10m</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><span class="h-4 w-4 rounded-md border border-[#E2E7E5] bg-[#F1F3F2]" /> Terjual</span
                    >
                </div>

                <div
                    class="no-scrollbar inline-flex max-w-full flex-nowrap overflow-x-auto rounded-full bg-[#F2F5F4] p-1 text-xs font-bold ring-1 ring-black/[0.04]"
                >
                    <button
                        type="button"
                        @click="wingFilter = 'ALL'"
                        :class="[
                            'shrink-0 cursor-pointer rounded-full px-3.5 py-1.5 transition',
                            wingFilter === 'ALL' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Semua Sayap
                    </button>
                    <button
                        type="button"
                        @click="wingFilter = 'LEFT'"
                        :class="[
                            'shrink-0 cursor-pointer rounded-full px-3.5 py-1.5 transition',
                            wingFilter === 'LEFT' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Sayap Kiri
                    </button>
                    <button
                        type="button"
                        @click="wingFilter = 'RIGHT'"
                        :class="[
                            'shrink-0 cursor-pointer rounded-full px-3.5 py-1.5 transition',
                            wingFilter === 'RIGHT' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#5C6B68]',
                        ]"
                    >
                        Sayap Kanan
                    </button>
                </div>
            </div>
        </div>

        <div
            v-if="pendingPaymentCode"
            class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-[#FFFBF0] p-5 text-xs ring-1 ring-[#EAD8A6]"
        >
            <span class="font-bold text-[#9A6E14]">Anda sudah memiliki 2 kursi VVIP yang sedang dikunci menunggu pembayaran QRIS.</span>
            <Link :href="`/payments/${pendingPaymentCode}`" class="rounded-full bg-[#064E3B] px-5 py-2.5 font-extrabold text-[#F2C24E]">
                Bayar Kursi VVIP Sekarang →
            </Link>
        </div>

        <!-- Stage Arc Banner -->
        <div class="mx-auto max-w-3xl text-center">
            <div
                class="rounded-b-[2rem] bg-gradient-to-b from-[#064E3B] to-[#007B69] px-6 py-3.5 text-xs font-extrabold uppercase tracking-[0.28em] text-[#F2C24E] shadow-md"
            >
                PANGGUNG UTAMA TEATER MUSIKAL GALAKSI 2027
            </div>
            <div class="mt-2 text-[11px] font-semibold text-[#7D8A87]">
                Baris A paling dekat dengan panggung utama · Klik 2 kursi untuk memilih pasangan kursi VVIP Anda
            </div>
        </div>

        <!-- Left Wing Auditorium Section (Seats 1 - 26 per row, crisp non-squished cinema chairs) -->
        <section
            v-if="wingFilter === 'ALL' || wingFilter === 'LEFT'"
            class="rounded-3xl bg-white p-5 shadow-[0_14px_40px_rgba(16,42,35,0.05)] ring-1 ring-black/[0.06] sm:p-6"
        >
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#F0EFEA] pb-3">
                <div class="flex items-center gap-2">
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-[#EBF6F3] text-[#007B69]">
                        <Armchair class="h-4 w-4" />
                    </span>
                    <div>
                        <h2 class="text-sm font-extrabold text-[#14201E]">Sektor Sayap Kiri (Kursi 01 – 26)</h2>
                        <p class="text-[11px] text-[#60706D]">Menghadap panggung sisi kiri · Dekat lorong tengah di sebelah kanan</p>
                    </div>
                </div>
                <span class="rounded-full bg-[#F3F5F4] px-3 py-1 text-[11px] font-bold text-[#546460]">Kode Kursi: A-L01 s/d B-L26</span>
            </div>

            <div class="mb-2 flex items-center justify-between text-[11px] font-bold text-[#007B69] lg:hidden">
                <span>← Geser peta ke samping untuk melihat seluruh kursi (01–26) →</span>
            </div>

            <div class="overflow-x-auto pb-1">
                <div class="min-w-[820px] space-y-3">
                    <div v-for="(sides, rowLabel) in rows" :key="`L-${rowLabel}`" class="flex items-center gap-3">
                        <div
                            class="w-16 shrink-0 rounded-xl bg-[#FAF6EC] py-2 text-center text-xs font-extrabold uppercase tracking-wider text-[#9A6E14] ring-1 ring-[#EAE0C8]"
                        >
                            Baris {{ rowLabel }}
                        </div>

                        <div class="flex flex-1 items-center justify-between gap-1">
                            <button
                                v-for="seat in sides.LEFT"
                                :key="seat.id"
                                type="button"
                                :disabled="seat.status !== 'AVAILABLE' || Boolean(pendingPaymentCode)"
                                :title="`${seat.seat_code} (${seat.status === 'AVAILABLE' ? 'Tersedia' : seat.status === 'HELD' ? 'Dikunci' : 'Terjual'})`"
                                @click="toggleSeat(seat)"
                                :class="[
                                    'relative flex h-9 flex-1 items-center justify-center rounded-b-md rounded-t-xl border text-[11px] font-extrabold tabular-nums transition',
                                    seatButtonClass(seat),
                                ]"
                            >
                                <span>{{ seat.seat_number }}</span>
                                <span class="pointer-events-none absolute inset-x-1.5 bottom-0.5 h-0.5 rounded-full bg-current opacity-25" />
                            </button>
                        </div>

                        <div class="w-16 shrink-0 text-right text-[10px] font-extrabold uppercase tracking-wider text-[#7D8A87]">Lorong →</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Right Wing Auditorium Section (Seats 1 - 26 per row) -->
        <section
            v-if="wingFilter === 'ALL' || wingFilter === 'RIGHT'"
            class="rounded-3xl bg-white p-5 shadow-[0_14px_40px_rgba(16,42,35,0.05)] ring-1 ring-black/[0.06] sm:p-6"
        >
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#F0EFEA] pb-3">
                <div class="flex items-center gap-2">
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-[#EBF6F3] text-[#007B69]">
                        <Armchair class="h-4 w-4" />
                    </span>
                    <div>
                        <h2 class="text-sm font-extrabold text-[#14201E]">Sektor Sayap Kanan (Kursi 01 – 26)</h2>
                        <p class="text-[11px] text-[#60706D]">Menghadap panggung sisi kanan · Dekat lorong tengah di sebelah kiri</p>
                    </div>
                </div>
                <span class="rounded-full bg-[#F3F5F4] px-3 py-1 text-[11px] font-bold text-[#546460]">Kode Kursi: A-R01 s/d B-R26</span>
            </div>

            <div class="mb-2 flex items-center justify-between text-[11px] font-bold text-[#007B69] lg:hidden">
                <span>← Geser peta ke samping untuk melihat seluruh kursi (01–26) →</span>
            </div>

            <div class="overflow-x-auto pb-1">
                <div class="min-w-[820px] space-y-3">
                    <div v-for="(sides, rowLabel) in rows" :key="`R-${rowLabel}`" class="flex items-center gap-3">
                        <div class="w-16 shrink-0 text-left text-[10px] font-extrabold uppercase tracking-wider text-[#7D8A87]">← Lorong</div>

                        <div class="flex flex-1 items-center justify-between gap-1">
                            <button
                                v-for="seat in sides.RIGHT"
                                :key="seat.id"
                                type="button"
                                :disabled="seat.status !== 'AVAILABLE' || Boolean(pendingPaymentCode)"
                                :title="`${seat.seat_code} (${seat.status === 'AVAILABLE' ? 'Tersedia' : seat.status === 'HELD' ? 'Dikunci' : 'Terjual'})`"
                                @click="toggleSeat(seat)"
                                :class="[
                                    'relative flex h-9 flex-1 items-center justify-center rounded-b-md rounded-t-xl border text-[11px] font-extrabold tabular-nums transition',
                                    seatButtonClass(seat),
                                ]"
                            >
                                <span>{{ seat.seat_number }}</span>
                                <span class="pointer-events-none absolute inset-x-1.5 bottom-0.5 h-0.5 rounded-full bg-current opacity-25" />
                            </button>
                        </div>

                        <div
                            class="w-16 shrink-0 rounded-xl bg-[#FAF6EC] py-2 text-center text-xs font-extrabold uppercase tracking-wider text-[#9A6E14] ring-1 ring-[#EAE0C8]"
                        >
                            Baris {{ rowLabel }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Bottom Hold & Checkout Card -->
        <form @submit.prevent="submitHold" class="rounded-3xl bg-white p-6 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-7">
            <div class="grid items-center gap-6 lg:grid-cols-12">
                <!-- Selected Seats Preview -->
                <div class="lg:col-span-4">
                    <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#7D8A87]">Kursi VVIP Dipilih (Wajib 2 Kursi)</div>
                    <div
                        v-if="selectedSeats.length === 0"
                        class="mt-2 rounded-2xl bg-[#FAFBF9] px-4 py-3 text-xs font-medium text-[#8E9A97] ring-1 ring-black/[0.05]"
                    >
                        Klik 2 kursi tersedia pada peta di atas...
                    </div>
                    <div v-else class="mt-2 flex flex-wrap gap-2">
                        <span
                            v-for="seat in selectedSeats"
                            :key="seat.id"
                            class="inline-flex items-center gap-2 rounded-2xl bg-[#FDF9EE] px-4 py-2 font-mono text-sm font-extrabold text-[#9A6E14] ring-1 ring-[#D4A024]"
                        >
                            <span>{{ seat.seat_code }}</span>
                            <button
                                type="button"
                                @click="removeSelectedSeat(seat.id)"
                                class="cursor-pointer rounded-full p-0.5 text-[#9A6E14]/70 hover:bg-[#F5E6BC] hover:text-[#14201E]"
                                aria-label="Hapus pilihan kursi"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </span>
                    </div>
                    <p v-if="form.errors.seat_ids" class="mt-1.5 text-xs font-bold text-rose-600">{{ form.errors.seat_ids }}</p>
                </div>

                <!-- Nominal Picker with Quick Presets -->
                <div class="lg:col-span-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="text-[11px] font-extrabold uppercase tracking-wider text-[#2E3C39]">
                            Nominal Pilihan VVIP (Min. {{ formatRupiah(vvipTier.min_price) }})
                        </label>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="preset in nominalPresets"
                                :key="preset"
                                type="button"
                                @click="form.donation_amount = preset"
                                :class="[
                                    'cursor-pointer rounded-full px-2.5 py-0.5 text-[11px] font-extrabold transition',
                                    Number(form.donation_amount) === preset
                                        ? 'bg-[#064E3B] text-[#F2C24E]'
                                        : 'bg-[#F3F5F4] text-[#3F514E] hover:bg-[#E7ECEA]',
                                ]"
                            >
                                {{ formatRupiah(preset) }}
                            </button>
                        </div>
                    </div>
                    <input
                        v-model.number="form.donation_amount"
                        type="number"
                        :min="vvipTier.min_price"
                        step="50000"
                        required
                        class="mt-2 w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-2.5 text-sm font-extrabold tabular-nums text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                    />
                    <p v-if="form.errors.donation_amount" class="mt-1 text-xs font-bold text-rose-600">{{ form.errors.donation_amount }}</p>
                    <p class="mt-1.5 text-[11px] font-semibold text-[#60706D]">
                        <span v-if="qrisFeeAmount > 0">
                            Termasuk biaya QRIS {{ formatPercentLabel(qrisFeePercent) }} ({{ formatRupiah(qrisFeeAmount) }}) ·
                        </span>
                        Total Bayar: <strong class="text-[#005E50]">{{ formatRupiah(totalPayable) }}</strong> · Bonus 2× Voucher Rp 25.000
                    </p>
                </div>

                <!-- CTA Button -->
                <div class="lg:col-span-3">
                    <button
                        type="submit"
                        :disabled="
                            Boolean(pendingPaymentCode) || selectedSeats.length !== 2 || form.donation_amount < vvipTier.min_price || form.processing
                        "
                        class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#064E3B] px-5 py-3.5 text-xs font-extrabold text-[#F2C24E] shadow-[0_10px_24px_rgba(6,78,59,0.22)] transition hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-45"
                    >
                        <Lock class="h-4 w-4" />
                        <span>{{ form.processing ? 'Mengunci Kursi...' : `Kunci 2 Kursi (${formatRupiah(totalPayable)})` }}</span>
                    </button>
                    <div class="mt-1.5 flex items-center justify-center gap-1 text-[10px] font-semibold text-[#7D8A87]">
                        <Sparkles class="h-3 w-3 text-[#D4A024]" />
                        <span>Ditahan 10 menit saat checkout QRIS</span>
                    </div>
                </div>
            </div>
        </form>
    </main>
</template>
