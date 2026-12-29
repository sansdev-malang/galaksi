<script setup lang="ts">
import AuditoriumSeatPicker, { type VipSeatMapPayload } from '@/components/AuditoriumSeatPicker.vue';
import PaymentMethodSelector from '@/components/PaymentMethodSelector.vue';
import { usePaymentMethodOptions } from '@/composables/usePaymentMethodOptions';
import { useTicketPriceDisplay } from '@/composables/useTicketPriceDisplay';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { wristbandLabel } from '@/lib/galaksiFormat';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Calendar, CheckCircle2, Clock, KeyRound, Minus, Plus, ReceiptText, ShieldCheck, Ticket, TriangleAlert } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

defineOptions({ layout: PublicLayout });

const { formatTicketPrice, maskTicketBenefit } = useTicketPriceDisplay();

interface PublicTier {
    id: number;
    code: string;
    name: string;
    price: number;
    available_quota: number;
    wristband_color: string | null;
    wristband_label?: string | null;
    ticket_type_label?: string | null;
    open_gate_label?: string | null;
    zone_label?: string | null;
    benefits: string[];
}

interface Props {
    event: { id: number; name: string; ticket_sales_open: boolean };
    tiers: PublicTier[];
    vipSeatMap?: VipSeatMapPayload;
    ticketPurchaseStatus?: {
        is_open: boolean;
        reason: string;
        audience_label: string;
        message: string;
    };
    feeSettings?: { qris_fee_percent: number; fb_runner_fee: number };
}

const props = withDefaults(defineProps<Props>(), {
    vipSeatMap: () => ({ vip1Rows: [], vip2Rows: [], vvipTotal: 200 }),
    feeSettings: () => ({ qris_fee_percent: 0.7, fb_runner_fee: 2000 }),
});

const preselectedCode = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tier')?.toUpperCase() : null;
const quantities = reactive<Record<number, number>>({});
props.tiers.forEach((t, idx) => {
    if (preselectedCode) {
        quantities[t.id] = t.code.toUpperCase() === preselectedCode ? 1 : 0;
    } else {
        quantities[t.id] = idx === props.tiers.length - 1 ? 1 : 0;
    }
});

const totalQty = computed(() => Object.values(quantities).reduce((a, b) => a + Number(b || 0), 0));
const vip1Qty = computed(() => {
    const t = props.tiers.find((item) => item.code === 'VIP1');
    return t ? Number(quantities[t.id] || 0) : 0;
});
const vip2Qty = computed(() => {
    const t = props.tiers.find((item) => item.code === 'VIP2');
    return t ? Number(quantities[t.id] || 0) : 0;
});
const liveVipSeatMap = ref<VipSeatMapPayload>(props.vipSeatMap);
watch(
    () => props.vipSeatMap,
    (val) => {
        if (val) liveVipSeatMap.value = val;
    },
);
const refreshingSeats = ref(false);
const selectedSeatCodes = ref<string[]>([]);
const seatError = ref('');

watch([vip1Qty, vip2Qty], ([v1, v2]) => {
    const keepV1 = selectedSeatCodes.value.filter((c) => c.startsWith('VIP1-')).slice(0, v1);
    const keepV2 = selectedSeatCodes.value.filter((c) => c.startsWith('VIP2-')).slice(0, v2);
    if (keepV1.length + keepV2.length !== selectedSeatCodes.value.length) {
        selectedSeatCodes.value = [...keepV1, ...keepV2];
    }
    seatError.value = '';
});

function handleSeatCodesUpdate(nextCodes: string[]) {
    if (!props.event.ticket_sales_open) {
        selectedSeatCodes.value = [];
        return;
    }

    const vip1Tier = props.tiers.find((item) => item.code === 'VIP1');
    const vip2Tier = props.tiers.find((item) => item.code === 'VIP2');
    const festivalQty = props.tiers
        .filter((item) => item.code !== 'VIP1' && item.code !== 'VIP2')
        .reduce((acc, item) => acc + Number(quantities[item.id] || 0), 0);

    const prevV1 = selectedSeatCodes.value.filter((c) => c.startsWith('VIP1-')).length;
    const prevV2 = selectedSeatCodes.value.filter((c) => c.startsWith('VIP2-')).length;
    const nextV1Raw = nextCodes.filter((c) => c.startsWith('VIP1-'));
    const nextV2Raw = nextCodes.filter((c) => c.startsWith('VIP2-'));

    const maxV1 = Math.max(0, Math.min(5 - festivalQty, vip1Tier?.available_quota ?? 0));
    const clampedV1 = nextV1Raw.slice(0, maxV1);
    const curV1Qty = vip1Tier ? Number(quantities[vip1Tier.id] || 0) : 0;
    let nextV1Qty = curV1Qty;
    if (clampedV1.length > curV1Qty) {
        nextV1Qty = clampedV1.length;
    } else if (clampedV1.length < prevV1) {
        nextV1Qty = Math.max(clampedV1.length, curV1Qty - (prevV1 - clampedV1.length));
    }

    const maxV2 = Math.max(0, Math.min(5 - festivalQty - nextV1Qty, vip2Tier?.available_quota ?? 0));
    const clampedV2 = nextV2Raw.slice(0, maxV2);
    const curV2Qty = vip2Tier ? Number(quantities[vip2Tier.id] || 0) : 0;
    let nextV2Qty = curV2Qty;
    if (clampedV2.length > curV2Qty) {
        nextV2Qty = clampedV2.length;
    } else if (clampedV2.length < prevV2) {
        nextV2Qty = Math.max(clampedV2.length, curV2Qty - (prevV2 - clampedV2.length));
    }

    if (vip1Tier) quantities[vip1Tier.id] = nextV1Qty;
    if (vip2Tier) quantities[vip2Tier.id] = nextV2Qty;
    selectedSeatCodes.value = [...clampedV1, ...clampedV2];
    seatError.value = '';
}

async function refreshVipSeatMap() {
    refreshingSeats.value = true;
    try {
        const res = await fetch('/tickets/seats', { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const payload = (await res.json()) as VipSeatMapPayload;
            liveVipSeatMap.value = payload;
            const available = new Set<string>();
            for (const row of payload.vip1Rows) {
                for (const s of [...row.leftSeats, ...row.rightSeats]) {
                    if (s.status === 'AVAILABLE') available.add(s.seat_code);
                }
            }
            for (const row of payload.vip2Rows) {
                for (const s of [...row.leftSeats, ...row.rightSeats]) {
                    if (s.status === 'AVAILABLE') available.add(s.seat_code);
                }
            }
            selectedSeatCodes.value = selectedSeatCodes.value.filter((c) => available.has(c));
        }
    } finally {
        refreshingSeats.value = false;
    }
}

const allRequiredSeatsPicked = computed(() => {
    const p1 = selectedSeatCodes.value.filter((c) => c.startsWith('VIP1-')).length;
    const p2 = selectedSeatCodes.value.filter((c) => c.startsWith('VIP2-')).length;
    return p1 === vip1Qty.value && p2 === vip2Qty.value;
});
const totalAmount = computed(() => props.tiers.reduce((acc, t) => acc + t.price * Number(quantities[t.id] || 0), 0));
const qrisFeePercent = computed(() => Number(props.feeSettings?.qris_fee_percent ?? 0.7));
const {
    mode: paymentModeOption,
    vaChannels,
    options: paymentOptionsConfig,
    paymentMethod,
    paymentChannel,
    serviceFee: qrisFeeAmount,
    methodBadgeLabel,
    paymentActionLabel,
} = usePaymentMethodOptions('ticketing', totalAmount, qrisFeePercent);
const payableAmount = computed(() => totalAmount.value + qrisFeeAmount.value);

const page = usePage<{
    auth?: {
        user?: { name: string; email?: string; phone?: string } | null;
        parentFamily?: { parent_name: string } | null;
        buyer?: { name: string; phone: string; email?: string | null } | null;
    };
}>();
const isVisitorLoggedIn = computed(() => Boolean(page.props.auth?.user || page.props.auth?.parentFamily || page.props.auth?.buyer));
const waliMuridHref = computed(() => {
    const token = (page.props.auth?.buyer as { portal_token?: string } | null | undefined)?.portal_token;
    if (token) return `/my/${token}`;
    return '/masuk';
});

const form = useForm({
    quantities: {} as Record<number, number>,
    seat_codes: [] as string[],
    name: page.props.auth?.buyer?.name || page.props.auth?.parentFamily?.parent_name || page.props.auth?.user?.name || '',
    phone: page.props.auth?.buyer?.phone || page.props.auth?.user?.phone || '',
    email: page.props.auth?.buyer?.email || page.props.auth?.user?.email || '',
    payment_method: 'qris' as 'qris' | 'va',
    payment_channel: '',
});

function changeQty(tier: PublicTier, delta: number) {
    const current = Number(quantities[tier.id] || 0);
    const next = Math.max(0, Math.min(5, Math.min(tier.available_quota, current + delta)));
    quantities[tier.id] = next;
}

function submit() {
    seatError.value = '';
    if (!isVisitorLoggedIn.value) {
        router.visit('/masuk');
        return;
    }
    if (!allRequiredSeatsPicked.value) {
        seatError.value = `Silakan pilih ${vip1Qty.value + vip2Qty.value} kursi VIP 1 / VIP 2 di denah auditorium.`;
        return;
    }
    form.quantities = { ...quantities };
    form.seat_codes = [...selectedSeatCodes.value];
    form.payment_method = paymentMethod.value;
    form.payment_channel = paymentMethod.value === 'va' ? paymentChannel.value : '';
    form.post('/tickets/public/checkout', {
        onError: () => {
            void refreshVipSeatMap();
        },
    });
}

const tiersError = computed(
    () =>
        seatError.value ||
        (form.errors as Record<string, string | undefined>).seat_codes ||
        (form.errors as Record<string, string | undefined>).tiers ||
        '',
);

function tierDotColor(color: string | null): string {
    switch (color) {
        case 'sky':
            return 'bg-[#155E95]';
        case 'violet':
            return 'bg-[#B91C1C]';
        case 'amber':
            return 'bg-[#D4A024]';
        default:
            return 'bg-[#007B69]';
    }
}

function tierZoneText(tier: PublicTier): string {
    if (tier.zone_label && tier.zone_label.trim()) return tier.zone_label.trim();
    if (tier.code === 'FESTIVAL') return 'Zona Festival · Terbuka untuk umum (Wali Murid otomatis 2 tiket gratis)';
    if (tier.code === 'VIP1') return 'Barisan Depan VIP · Posisi terdekat menuju panggung utama';
    if (tier.code === 'VIP2') return 'Zona Baris Belakang VIP · Sudut pandang luas ke seluruh panggung';
    return 'Kursi Pilihan VVIP';
}
</script>

<template>
    <Head :title="`Checkout Tiket — ${event.name}`" />

    <main class="relative z-10 mx-auto w-full max-w-[1520px] px-4 pb-28 pt-6 sm:px-8 sm:pt-8 lg:px-14 lg:pb-16">
        <!-- Page Intro -->
        <div class="flex flex-col justify-between gap-4 border-b border-[#EFECE4] pb-7 lg:flex-row lg:items-end">
            <div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]"> Checkout Tiket Resmi </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">
                    Pembelian Tiket Umum (Festival, VIP 1 &amp; VIP 2)
                </h1>
                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs font-medium text-[#546460] sm:text-sm">
                    <span class="inline-flex items-center gap-1.5">
                        <Calendar class="h-3.5 w-3.5 text-[#007B69]" />
                        Sabtu, 16 Januari 2027
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <Clock class="h-3.5 w-3.5 text-[#007B69]" />
                        Open Gate 07.30 WIB
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <ShieldCheck class="h-3.5 w-3.5 text-[#007B69]" />
                        Maks. 5 tiket per transaksi · Langsung terbit e-Ticket QR
                    </span>
                </div>
            </div>

            <Link
                href="/e-ticket?tab=my"
                class="inline-flex w-fit items-center gap-1.5 rounded-full bg-[#F3F5F4] px-4 py-2 text-xs font-bold text-[#2E3C39] transition hover:bg-[#E7ECEA]"
            >
                <ReceiptText class="h-3.5 w-3.5 text-[#007B69]" />
                <span>Sudah punya tiket? Cek di sini</span>
            </Link>
        </div>

        <div
            v-if="!event.ticket_sales_open"
            class="mt-6 flex items-center gap-2.5 rounded-2xl bg-amber-50 px-5 py-4 text-xs font-bold text-amber-900 ring-1 ring-amber-200"
        >
            <Clock class="h-4 w-4 shrink-0 text-amber-600" />
            <span>{{ ticketPurchaseStatus?.message || 'Penjualan tiket publik saat ini sedang ditutup oleh panitia.' }}</span>
        </div>

        <form @submit.prevent="submit" class="mt-8 grid grid-cols-1 gap-10 lg:grid-cols-12 lg:gap-12">
            <!-- Left Column: Tier Selection & Buyer Details -->
            <div class="space-y-9 lg:col-span-7">
                <!-- 1. Pilihan Kelas & Jumlah -->
                <div>
                    <div class="mb-4 flex items-baseline justify-between">
                        <h2 class="text-xs font-extrabold uppercase tracking-[0.15em] text-[#006858]">1. Pilih Kelas &amp; Jumlah Tiket</h2>
                        <span class="text-xs font-medium text-[#7D8A87]">Pilih 1 hingga 5 kursi</span>
                    </div>

                    <div class="divide-y divide-[#EEF1EF]">
                        <div
                            v-for="t in tiers"
                            :key="t.id"
                            :class="[
                                'flex flex-col justify-between gap-4 rounded-2xl px-4 py-5 transition sm:flex-row sm:items-center sm:px-5',
                                Number(quantities[t.id] || 0) > 0 ? 'bg-[#F3FAF8] ring-1 ring-[#007B69]/30' : 'hover:bg-[#FAFBF9]',
                            ]"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span :class="['h-2.5 w-2.5 shrink-0 rounded-full', tierDotColor(t.wristband_color)]" />
                                    <span class="text-sm font-extrabold text-[#14201E] sm:text-base">{{ t.name }}</span>
                                    <span class="text-[11px] font-semibold text-[#7D8A87]"> · Sisa {{ t.available_quota }} kursi </span>
                                </div>
                                <p class="mt-1 text-xs leading-relaxed text-[#546460]">
                                    {{ tierZoneText(t) }} · {{ wristbandLabel(t.wristband_color, t.wristband_label) }}
                                </p>
                                <div
                                    v-if="t.benefits && t.benefits.length > 0"
                                    class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[11px] font-semibold text-[#006858]"
                                >
                                    <span v-for="b in t.benefits" :key="b" class="inline-flex items-center gap-1">
                                        <CheckCircle2 class="h-3 w-3 shrink-0" />
                                        {{ maskTicketBenefit(b) }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center justify-between gap-5 sm:flex-col sm:items-end sm:gap-2">
                                <div class="text-base font-extrabold tabular-nums text-[#14201E]">
                                    {{ formatTicketPrice(t.price) }}
                                </div>

                                <div
                                    v-if="event.ticket_sales_open"
                                    class="shadow-2xs inline-flex items-center gap-2 rounded-full bg-white p-1 ring-1 ring-black/[0.06]"
                                >
                                    <button
                                        type="button"
                                        @click="changeQty(t, -1)"
                                        :disabled="Number(quantities[t.id] || 0) <= 0"
                                        class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-[#14201E] transition hover:bg-[#007B69] hover:text-white disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <Minus class="h-3.5 w-3.5" />
                                    </button>
                                    <span class="w-6 text-center text-sm font-extrabold tabular-nums text-[#14201E]">
                                        {{ quantities[t.id] || 0 }}
                                    </span>
                                    <button
                                        type="button"
                                        @click="changeQty(t, 1)"
                                        :disabled="Number(quantities[t.id] || 0) >= 5 || Number(quantities[t.id] || 0) >= t.available_quota"
                                        class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-[#14201E] transition hover:bg-[#007B69] hover:text-white disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <Plus class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="totalQty > 5"
                        class="mt-3 flex items-center gap-2 rounded-2xl bg-[#FFF7ED] px-4 py-3 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                    >
                        <TriangleAlert class="h-4 w-4 shrink-0 text-[#D97706]" />
                        <span>Total tiket maksimal 5 kursi per transaksi (saat ini {{ totalQty }} tiket).</span>
                    </div>

                    <!-- Wali Murid Note (Only shown for guests, not already logged-in Umum buyers) -->
                    <div
                        v-if="!isVisitorLoggedIn"
                        class="mt-5 flex flex-col justify-between gap-3 rounded-2xl bg-[#FAF8F1] px-4 py-3.5 ring-1 ring-[#EAE3CE] sm:flex-row sm:items-center sm:px-5"
                    >
                        <div class="flex items-start gap-3">
                            <KeyRound class="mt-0.5 h-4 w-4 shrink-0 text-[#9A6E14]" />
                            <div class="text-xs leading-relaxed text-[#465552]">
                                <strong class="text-[#14201E]">Wali Murid SAANS?</strong> Anda otomatis mendapat 2 tiket Festival gratis, tarif khusus
                                VIP, serta akses eksklusif Kursi VVIP melalui akun Anda.
                            </div>
                        </div>
                        <Link
                            :href="waliMuridHref"
                            class="inline-flex w-fit shrink-0 items-center rounded-full bg-[#007B69] px-4 py-1.5 text-[11px] font-bold text-white transition hover:bg-[#006153]"
                        >
                            Masuk / Klaim
                        </Link>
                    </div>

                    <AuditoriumSeatPicker
                        v-if="!event.ticket_sales_open || vip1Qty + vip2Qty > 0 || tiers.some((t) => t.code === 'VIP1' || t.code === 'VIP2')"
                        class="mt-6"
                        :seat-map="liveVipSeatMap"
                        :vip1-target-count="event.ticket_sales_open ? vip1Qty : 0"
                        :vip2-target-count="event.ticket_sales_open ? vip2Qty : 0"
                        :readonly="!event.ticket_sales_open"
                        :auto-sync-quantity="event.ticket_sales_open"
                        :remaining-add-quota="Math.max(0, 5 - totalQty)"
                        :vip1-available-quota="tiers.find((t) => t.code === 'VIP1')?.available_quota ?? 0"
                        :vip2-available-quota="tiers.find((t) => t.code === 'VIP2')?.available_quota ?? 0"
                        :selected-seat-codes="selectedSeatCodes"
                        @update:selected-seat-codes="handleSeatCodesUpdate"
                        show-refresh-button
                        :loading-refresh="refreshingSeats"
                        @refresh="refreshVipSeatMap"
                    />
                </div>

                <!-- 2. Data Pemegang e-Ticket -->
                <div v-if="event.ticket_sales_open" class="border-t border-[#F0EFEA] pt-7">
                    <h2 class="mb-4 text-xs font-extrabold uppercase tracking-[0.15em] text-[#006858]">2. Data Pemegang e-Ticket</h2>

                    <div class="space-y-4">
                        <div>
                            <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Nama Lengkap</label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                placeholder="Nama Anda yang tercantum di e-Ticket"
                                class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                            />
                            <p v-if="form.errors.name" class="mt-1 text-xs font-semibold text-rose-600">{{ form.errors.name }}</p>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Nomor Telepon Aktif</label>
                                <input
                                    v-model="form.phone"
                                    type="tel"
                                    required
                                    placeholder="0812xxxxxxxx"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                />
                                <p v-if="form.errors.phone" class="mt-1 text-xs font-semibold text-rose-600">{{ form.errors.phone }}</p>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Email (Opsional)</label>
                                <input
                                    v-model="form.email"
                                    type="email"
                                    placeholder="email@contoh.com"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                />
                                <p v-if="form.errors.email" class="mt-1 text-xs font-semibold text-rose-600">{{ form.errors.email }}</p>
                            </div>
                        </div>
                    </div>

                    <p v-if="tiersError" class="mt-3 text-xs font-bold text-rose-600">
                        {{ tiersError }}
                    </p>
                </div>
            </div>

            <!-- Right Column: Sticky Order Summary (only shown when ticket sales period is open) -->
            <div v-if="event.ticket_sales_open" class="lg:col-span-5">
                <div class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-7 lg:sticky lg:top-24">
                    <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-4">
                        <div>
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]"> Ringkasan Checkout </span>
                            <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">Rincian Tiket Pilihan</h3>
                        </div>
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#EBF6F3] text-[#007B69]">
                            <Ticket class="h-4 w-4" />
                        </span>
                    </div>

                    <div class="mt-4 space-y-3">
                        <template v-if="totalQty === 0">
                            <div class="py-6 text-center text-xs text-[#7D8A87]">
                                Pilih minimal 1 tiket di sebelah kiri untuk melanjutkan pembayaran.
                            </div>
                        </template>

                        <template v-else>
                            <div
                                v-for="t in tiers.filter((item) => Number(quantities[item.id] || 0) > 0)"
                                :key="t.id"
                                class="flex items-center justify-between gap-2 text-xs"
                            >
                                <div>
                                    <div class="font-bold text-[#14201E]">{{ quantities[t.id] }}× {{ t.name }}</div>
                                    <div class="text-[11px] text-[#7D8A87]">{{ formatTicketPrice(t.price) }} / kursi</div>
                                </div>
                                <span class="font-extrabold tabular-nums text-[#14201E]">
                                    {{ formatTicketPrice(t.price * Number(quantities[t.id] || 0)) }}
                                </span>
                            </div>
                        </template>
                    </div>

                    <PaymentMethodSelector
                        class="mt-4"
                        :mode="paymentModeOption"
                        :va-channels="vaChannels"
                        v-model:payment-method="paymentMethod"
                        v-model:payment-channel="paymentChannel"
                        :qris-fee-percent="paymentOptionsConfig.qris_fee_percent"
                        :va-fee-amount="paymentOptionsConfig.va_fee_amount"
                        :va-fee-charged-to-buyer="paymentOptionsConfig.va_fee_charged_to_buyer"
                        compact
                    />

                    <div class="mt-5 space-y-2 border-t border-[#F0EFEA] pt-5">
                        <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-xs text-[#60706D]">
                            <span>Subtotal Tiket ({{ totalQty }} tiket)</span>
                            <span class="font-semibold tabular-nums text-[#14201E]">{{ formatTicketPrice(totalAmount) }}</span>
                        </div>
                        <div v-if="qrisFeeAmount > 0" class="flex items-center justify-between text-xs text-[#60706D]">
                            <span>Biaya Transaksi</span>
                            <span class="font-semibold tabular-nums text-[#14201E]">{{ formatTicketPrice(qrisFeeAmount) }}</span>
                        </div>
                        <div class="flex items-end justify-between pt-1">
                            <div>
                                <div class="text-xs font-medium text-[#60706D]">Total Tagihan ({{ totalQty }} tiket)</div>
                                <div class="mt-0.5 text-2xl font-extrabold tabular-nums text-[#005E50]">
                                    {{ formatTicketPrice(payableAmount) }}
                                </div>
                            </div>
                            <span class="rounded-full bg-[#EBF6F3] px-3 py-1 text-[11px] font-bold text-[#006858]"> {{ methodBadgeLabel }} </span>
                        </div>
                    </div>

                    <div v-if="!isVisitorLoggedIn" class="mt-4 rounded-2xl bg-[#FFF8EB] p-3.5 text-xs ring-1 ring-[#F4D9BA]">
                        <div class="font-extrabold text-[#9A4D10]">Wajib Login Sebelum Membayar</div>
                        <p class="mt-0.5 text-[#6E5438]">Login akun terlebih dahulu agar pembayaran dan e-Ticket Anda tercatat.</p>
                    </div>

                    <Link
                        v-if="!isVisitorLoggedIn"
                        href="/masuk"
                        class="mt-4 flex w-full items-center justify-center gap-2 rounded-full bg-[#064E3B] px-6 py-3.5 text-sm font-extrabold text-[#F2C24E] shadow-[0_10px_24px_rgba(6,78,59,0.20)] transition hover:brightness-110"
                    >
                        <KeyRound class="h-4 w-4" />
                        <span>Login untuk Lanjut Pembayaran →</span>
                    </Link>
                    <button
                        v-else
                        type="submit"
                        :disabled="!event.ticket_sales_open || totalQty < 1 || totalQty > 5 || form.processing"
                        class="mt-5 flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-6 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:cursor-not-allowed disabled:opacity-45"
                    >
                        <Ticket class="h-4 w-4 text-[#F2C24E]" />
                        <span>{{ form.processing ? 'Menyiapkan Pembayaran...' : `Lanjut ${paymentActionLabel}` }}</span>
                    </button>

                    <p class="mt-3 text-center text-[11px] text-[#7D8A87]">Setelah pembayaran lunas, e-Ticket QR Anda aktif seketika.</p>
                </div>
            </div>
        </form>
    </main>
</template>
