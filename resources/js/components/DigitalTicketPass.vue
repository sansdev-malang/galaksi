<script setup lang="ts">
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import { formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
import { Calendar, CheckCircle2, Clock, Copy, Crown, Lock, MapPin, Maximize2, ReceiptText, Sparkles, Ticket } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Props {
    ticketCode: string;
    qrToken?: string | null;
    holderName: string;
    tierCode: string;
    tierName: string;
    wristbandColor?: string | null;
    seatLabel: string;
    gateLabel: string;
    status: string;
    checkedInAt?: string | null;
    paidAmount: number;
    purchasedAt?: string | null;
    eventName?: string;
    eventDateLabel?: string;
    openGateLabel?: string;
    venueName?: string;
    showVvipVoucherNote?: boolean;
    showCheckinButton?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    wristbandColor: 'emerald',
    checkedInAt: null,
    purchasedAt: null,
    eventName: 'GALAKSI 2027',
    eventDateLabel: '16 Jan 2027',
    openGateLabel: '07.30 WIB',
    venueName: 'Graha Cakrawala, Universitas Negeri Malang',
    showVvipVoucherNote: false,
    showCheckinButton: false,
});

const emit = defineEmits<{
    (e: 'open-checkin'): void;
}>();

const copiedCode = ref(false);

function copyTicketCode() {
    navigator.clipboard?.writeText(props.ticketCode);
    copiedCode.value = true;
    window.setTimeout(() => {
        copiedCode.value = false;
    }, 1800);
}

const normalizedColor = computed<'emerald' | 'sky' | 'violet' | 'amber'>(() => {
    const c = (props.wristbandColor || '').toLowerCase();
    if (c === 'sky' || c === 'blue') return 'sky';
    if (c === 'violet' || c === 'maroon' || c === 'purple' || c === 'crimson') return 'violet';
    if (c === 'amber' || c === 'gold') return 'amber';
    return 'emerald';
});

const headerGradientClass = computed(() => {
    switch (normalizedColor.value) {
        case 'sky':
            return 'bg-gradient-to-r from-[#0F4C81] to-[#1D70B8] text-white';
        case 'violet':
            return 'bg-gradient-to-r from-[#881337] to-[#BE123C] text-white';
        case 'amber':
            return 'bg-gradient-to-r from-[#784905] via-[#B57710] to-[#C88A1E] text-white';
        default:
            return 'bg-gradient-to-r from-[#045245] to-[#007B69] text-white';
    }
});

const wristbandDotClass = computed(() => {
    switch (normalizedColor.value) {
        case 'sky':
            return 'bg-[#1D70B8]';
        case 'violet':
            return 'bg-[#BE123C]';
        case 'amber':
            return 'bg-[#D4A024]';
        default:
            return 'bg-[#007B69]';
    }
});

const compactOpenGate = computed(() => props.openGateLabel.replace(/^Open Gate\s*/i, '').trim() || '07.30 WIB');
const showSubTierLabel = computed(() => {
    const s = (props.seatLabel || '').trim().toLowerCase();
    const t = (props.tierName || '').trim().toLowerCase();
    return s !== '' && t !== '' && s !== t;
});
</script>

<template>
    <div class="relative w-full min-w-0 overflow-hidden rounded-3xl bg-white shadow-[0_18px_48px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06]">
        <!-- Top Accent Header Band -->
        <div :class="['relative overflow-hidden px-4 py-3.5 sm:px-6 sm:py-4', headerGradientClass]">
            <div class="pointer-events-none absolute -right-10 -top-10 h-28 w-28 rounded-full bg-white/10 blur-2xl" />
            <div class="relative flex items-center justify-between gap-2.5">
                <div class="flex min-w-0 items-center gap-2.5 sm:gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/95 p-1 shadow-sm sm:h-10 sm:w-10">
                        <img
                            src="/images/logo-galaksi.webp"
                            alt="GALAKSI"
                            width="32"
                            height="32"
                            decoding="async"
                            class="h-full w-full object-contain"
                        />
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-[9.5px] font-extrabold uppercase tracking-[0.16em] text-[#F2C24E]">
                            e-Ticket · {{ eventName }}
                        </div>
                        <div class="flex items-center gap-1.5 text-sm font-extrabold tracking-tight sm:text-lg">
                            <Crown v-if="tierCode === 'VVIP'" class="h-3.5 w-3.5 shrink-0 text-[#F2C24E]" />
                            <span class="truncate">{{ tierName }}</span>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    @click="copyTicketCode"
                    class="backdrop-blur-xs inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-black/25 px-2.5 py-1 font-mono text-[11px] font-extrabold text-white ring-1 ring-white/20 transition hover:bg-black/35"
                >
                    <span>{{ copiedCode ? 'Tersalin!' : ticketCode }}</span>
                    <Copy class="h-3 w-3 opacity-85" />
                </button>
            </div>
        </div>

        <!-- Two-Zone Pass Body: Details (Left) + Detachable QR Stub (Right) -->
        <div class="grid min-w-0 grid-cols-1 md:grid-cols-12">
            <!-- Left Zone: Holder & Event Details -->
            <div class="flex min-w-0 flex-col justify-center space-y-2.5 p-3.5 sm:space-y-3.5 sm:p-5 md:col-span-7 md:p-6">
                <!-- Status + Wristband Row -->
                <div class="flex flex-wrap items-center justify-between gap-1.5">
                    <span
                        :class="[
                            'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10.5px] font-extrabold',
                            status === 'checked_in'
                                ? 'bg-[#FEF3C7] text-[#92400E]'
                                : status === 'pending_payment'
                                  ? 'bg-[#FFF3CD] text-[#9A4D10]'
                                  : 'bg-[#E6F4F1] text-[#006858]',
                        ]"
                    >
                        <CheckCircle2 class="h-3 w-3 shrink-0" />
                        <span>
                            {{
                                status === 'checked_in'
                                    ? `Check-in${checkedInAt ? ` (${checkedInAt})` : ''}`
                                    : status === 'pending_payment'
                                      ? 'Menunggu QRIS'
                                      : 'Aktif · Siap Scan'
                            }}
                        </span>
                    </span>
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full border border-[#E7E5DE] bg-[#FAF9F4] px-2.5 py-0.5 text-[10.5px] font-bold text-[#465552]"
                    >
                        <span :class="['h-2 w-2 rounded-full', wristbandDotClass]" />
                        <span>{{ wristbandLabel(wristbandColor) }}</span>
                    </span>
                </div>

                <!-- Holder Identity Card -->
                <div class="rounded-2xl border border-[#ECEAE2] bg-[#FAF9F4]/85 px-3.5 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[9.5px] font-extrabold uppercase tracking-[0.15em] text-[#9A6E14]">Pemegang e-Ticket</span>
                        <span class="inline-flex items-center gap-1 text-[10.5px] font-bold text-[#006858]">
                            <span>{{ seatLabel }}</span>
                            <template v-if="showSubTierLabel">
                                <span class="text-[#B8C2BF]">•</span>
                                <span>{{ tierName }}</span>
                            </template>
                        </span>
                    </div>
                    <h3 class="mt-0.5 truncate text-[15px] font-extrabold tracking-tight text-[#14201E] sm:text-base">
                        {{ holderName }}
                    </h3>

                    <div
                        v-if="showVvipVoucherNote"
                        class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1 text-[10.5px] font-bold text-[#9A6E14] ring-1 ring-[#EFE2BD]"
                    >
                        <Sparkles class="h-3 w-3 shrink-0 text-[#D4A024]" />
                        <span>Bonus Voucher Bazar Rp 25.000</span>
                    </div>
                </div>

                <slot name="callout" />

                <!-- Compact Event & Ticket Grid -->
                <div class="grid grid-cols-2 gap-2">
                    <div class="rounded-xl border border-[#ECEAE4] bg-[#FCFCFA] px-3 py-2">
                        <div class="flex items-center gap-1 text-[9.5px] font-bold uppercase tracking-wider text-[#7D8A87]">
                            <Calendar class="h-3 w-3 text-[#007B69]" />
                            <span>Tanggal Acara</span>
                        </div>
                        <div class="mt-0.5 text-[11.5px] font-extrabold text-[#14201E] sm:text-xs">{{ eventDateLabel }}</div>
                    </div>

                    <div class="rounded-xl border border-[#ECEAE4] bg-[#FCFCFA] px-3 py-2">
                        <div class="flex items-center gap-1 text-[9.5px] font-bold uppercase tracking-wider text-[#7D8A87]">
                            <Clock class="h-3 w-3 text-[#007B69]" />
                            <span>Open Gate</span>
                        </div>
                        <div class="mt-0.5 text-[11.5px] font-extrabold text-[#14201E] sm:text-xs">{{ compactOpenGate }}</div>
                    </div>

                    <div v-if="purchasedAt" class="rounded-xl border border-[#ECEAE4] bg-[#FCFCFA] px-3 py-2">
                        <div class="flex items-center gap-1 text-[9.5px] font-bold uppercase tracking-wider text-[#7D8A87]">
                            <ReceiptText class="h-3 w-3 text-[#7D8A87]" />
                            <span>Tanggal Beli</span>
                        </div>
                        <div class="mt-0.5 truncate text-[11px] font-extrabold tabular-nums text-[#14201E] sm:text-xs">{{ purchasedAt }}</div>
                    </div>

                    <div :class="['rounded-xl border border-[#D8ECE6] bg-[#F2FBF8] px-3 py-2', purchasedAt ? '' : 'col-span-2']">
                        <div class="flex items-center gap-1 text-[9.5px] font-bold uppercase tracking-wider text-[#006858]/80">
                            <Ticket class="h-3 w-3 text-[#007B69]" />
                            <span>Nilai Tiket</span>
                        </div>
                        <div class="mt-0.5 text-[11.5px] font-extrabold tabular-nums text-[#006858] sm:text-xs">
                            {{ paidAmount === 0 ? 'Gratis' : formatRupiah(paidAmount) }}
                        </div>
                    </div>

                    <div class="col-span-2 flex items-center gap-2 rounded-xl border border-[#ECEAE4] bg-[#FCFCFA] px-3 py-2">
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-[#007B69]" />
                        <div class="min-w-0 truncate text-[11px] font-bold text-[#14201E] sm:text-xs">
                            {{ venueName }}
                        </div>
                    </div>
                </div>

                <slot name="actions" />
            </div>

            <!-- Perforated Tear Line + Right QR Stub -->
            <div
                class="relative flex min-w-0 flex-col items-center justify-center border-t-2 border-dashed border-[#E4EAE7] bg-[#FAF9F4] px-4 py-4 text-center sm:px-6 sm:py-5 md:col-span-5 md:border-l-2 md:border-t-0"
            >
                <div class="absolute -left-3 -top-3 h-6 w-6 rounded-full bg-[#F7F8F5] ring-1 ring-black/[0.04] md:hidden" />
                <div class="absolute -right-3 -top-3 h-6 w-6 rounded-full bg-[#F7F8F5] ring-1 ring-black/[0.04] md:hidden" />
                <div
                    class="hidden md:absolute md:-left-3 md:-top-3 md:block md:h-6 md:w-6 md:rounded-full md:bg-white md:ring-1 md:ring-black/[0.05]"
                />
                <div
                    class="hidden md:absolute md:-bottom-3 md:-left-3 md:block md:h-6 md:w-6 md:rounded-full md:bg-[#FAFBF9] md:ring-1 md:ring-black/[0.05]"
                />

                <div class="text-[9.5px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">Digital Gate Pass</div>

                <div class="relative mt-2">
                    <QrCodeCanvas
                        v-if="qrToken"
                        :value="qrToken"
                        :size="152"
                        :download-file-name="`e-ticket-${ticketCode}.png`"
                        :download-label="`${ticketCode} · ${tierCode}`"
                    />
                    <div
                        v-else
                        class="flex h-[152px] w-[152px] flex-col items-center justify-center rounded-2xl border border-dashed border-[#D8E2DD] bg-white px-3 text-center shadow-inner"
                    >
                        <div class="flex h-9 w-9 items-center justify-center rounded-full bg-[#EDF7F4] text-[#007B69]">
                            <Lock class="h-4 w-4" />
                        </div>
                        <p class="mt-2 text-[11px] font-extrabold text-[#14201E]">QR Tersembunyi</p>
                        <p class="mt-0.5 text-[9.5px] leading-relaxed text-[#6E7C79]">
                            Masuk ke akun pemilik tiket untuk membuka QR check-in.
                        </p>
                    </div>
                </div>

                <p class="mt-2 max-w-[195px] text-[10px] leading-snug text-[#6E7C79]">
                    {{
                        qrToken
                            ? 'Simpan QR atau tunjukkan langsung saat check-in di gate masuk.'
                            : 'Privasi QR & voucher terjaga hingga pemilik akun masuk.'
                    }}
                </p>

                <button
                    v-if="showCheckinButton && qrToken"
                    type="button"
                    @click="emit('open-checkin')"
                    class="mt-3 inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#064E3B] px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] shadow-xs transition hover:brightness-110 active:scale-95"
                >
                    <Maximize2 class="h-3.5 w-3.5" />
                    <span>Tampilkan QR Check-in</span>
                </button>
            </div>
        </div>

        <!-- Bottom Utility Strip -->
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#EFECE4] bg-[#F5F7F5] px-4 py-2.5 text-[11px] sm:px-6">
            <span class="font-medium text-[#546460]">{{ gateLabel }}</span>
            <div class="flex flex-wrap items-center gap-3">
                <slot name="footer-links" />
            </div>
        </div>
    </div>
</template>
