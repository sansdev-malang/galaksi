<script setup lang="ts">
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import { formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
import { Calendar, CheckCircle2, Clock, Copy, Crown, Lock, MapPin, ReceiptText, Sparkles, Ticket, UserRound } from 'lucide-vue-next';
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
});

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
</script>

<template>
    <div class="relative overflow-hidden rounded-3xl bg-white shadow-[0_24px_64px_rgba(16,42,35,0.10)] ring-1 ring-black/[0.06]">
        <!-- Top Accent Header Band -->
        <div :class="['relative overflow-hidden px-6 py-5 sm:px-7', headerGradientClass]">
            <div class="pointer-events-none absolute -right-12 -top-12 h-36 w-36 rounded-full bg-white/10 blur-2xl" />
            <div class="relative flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/95 p-1.5 shadow-sm">
                        <img
                            src="/images/logo-galaksi.webp"
                            alt="GALAKSI"
                            width="36"
                            height="36"
                            decoding="async"
                            class="h-full w-full object-contain"
                        />
                    </div>
                    <div>
                        <div class="text-[10px] font-extrabold uppercase tracking-[0.2em] text-[#F2C24E]">e-Ticket Resmi · {{ eventName }}</div>
                        <div class="mt-0.5 flex items-center gap-2 text-base font-extrabold tracking-tight sm:text-xl">
                            <Crown v-if="tierCode === 'VVIP'" class="h-4 w-4 text-[#F2C24E]" />
                            <span>{{ tierName }}</span>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    @click="copyTicketCode"
                    class="backdrop-blur-xs inline-flex cursor-pointer items-center gap-2 rounded-full bg-black/25 px-3.5 py-1.5 font-mono text-xs font-extrabold text-white ring-1 ring-white/20 transition hover:bg-black/35"
                >
                    <span>{{ copiedCode ? 'Tersalin!' : ticketCode }}</span>
                    <Copy class="h-3.5 w-3.5 opacity-85" />
                </button>
            </div>
        </div>

        <!-- Two-Zone Pass Body: Details (Left) + Detachable QR Stub (Right) -->
        <div class="grid grid-cols-1 md:grid-cols-12">
            <!-- Left Zone: Holder & Event Details -->
            <div class="flex flex-col justify-center space-y-4 p-4 sm:p-7 md:col-span-7">
                <!-- Status + Wristband Row -->
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span
                        :class="[
                            'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-extrabold',
                            status === 'checked_in'
                                ? 'bg-[#FEF3C7] text-[#92400E]'
                                : status === 'pending_payment'
                                  ? 'bg-[#FFF3CD] text-[#9A4D10]'
                                  : 'bg-[#E6F4F1] text-[#006858]',
                        ]"
                    >
                        <CheckCircle2 class="h-3.5 w-3.5" />
                        {{
                            status === 'checked_in'
                                ? `Sudah Check-in${checkedInAt ? ` (${checkedInAt})` : ''}`
                                : status === 'pending_payment'
                                  ? 'Menunggu Pembayaran QRIS'
                                  : 'Aktif · Siap Scan di Gate'
                        }}
                    </span>
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full border border-[#E7E5DE] bg-[#FAF9F4] px-2.5 py-1 text-[11px] font-bold text-[#465552]"
                    >
                        <span :class="['h-2 w-2 rounded-full', wristbandDotClass]" />
                        <span>{{ wristbandLabel(wristbandColor) }}</span>
                    </span>
                </div>

                <!-- Holder Identity Card -->
                <div class="rounded-2xl border border-[#ECEAE2] bg-[#FAF9F4]/80 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Pemegang e-Ticket</div>
                            <h3 class="mt-0.5 truncate text-lg font-extrabold tracking-tight text-[#14201E] sm:text-xl">
                                {{ holderName }}
                            </h3>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs font-semibold text-[#546460]">
                                <span>{{ seatLabel }}</span>
                                <span class="text-[#B8C2BF]">•</span>
                                <span>{{ tierName }}</span>
                            </div>
                        </div>
                        <div
                            class="shadow-2xs flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-[#007B69] ring-1 ring-black/[0.05]"
                        >
                            <UserRound class="h-4.5 w-4.5" />
                        </div>
                    </div>

                    <div
                        v-if="showVvipVoucherNote"
                        class="mt-3 inline-flex items-center gap-2 rounded-xl bg-white px-3 py-1.5 text-[11px] font-bold text-[#9A6E14] ring-1 ring-[#EFE2BD]"
                    >
                        <Sparkles class="h-3.5 w-3.5 shrink-0 text-[#D4A024]" />
                        <span>Bonus Voucher Bazar Rp 25.000</span>
                    </div>
                </div>

                <slot name="callout" />

                <!-- Structured Event & Ticket Grid -->
                <div class="grid grid-cols-2 gap-2.5">
                    <div class="rounded-2xl border border-[#ECEAE4] bg-[#FCFCFA] px-3.5 py-2.5">
                        <div class="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-[#7D8A87]">
                            <Calendar class="h-3 w-3 text-[#007B69]" />
                            <span>Tanggal Acara</span>
                        </div>
                        <div class="mt-1 text-xs font-extrabold text-[#14201E] sm:text-[13px]">{{ eventDateLabel }}</div>
                    </div>

                    <div class="rounded-2xl border border-[#ECEAE4] bg-[#FCFCFA] px-3.5 py-2.5">
                        <div class="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-[#7D8A87]">
                            <Clock class="h-3 w-3 text-[#007B69]" />
                            <span>Open Gate</span>
                        </div>
                        <div class="mt-1 text-xs font-extrabold text-[#14201E] sm:text-[13px]">{{ compactOpenGate }}</div>
                    </div>

                    <div v-if="purchasedAt" class="rounded-2xl border border-[#ECEAE4] bg-[#FCFCFA] px-3.5 py-2.5">
                        <div class="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-[#7D8A87]">
                            <ReceiptText class="h-3 w-3 text-[#7D8A87]" />
                            <span>Tanggal Beli</span>
                        </div>
                        <div class="mt-1 text-xs font-extrabold tabular-nums text-[#14201E] sm:text-[13px]">{{ purchasedAt }}</div>
                    </div>

                    <div :class="['rounded-2xl border border-[#D8ECE6] bg-[#F2FBF8] px-3.5 py-2.5', purchasedAt ? '' : 'col-span-2']">
                        <div class="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-[#006858]/80">
                            <Ticket class="h-3 w-3 text-[#007B69]" />
                            <span>Nilai Tiket</span>
                        </div>
                        <div class="mt-1 text-xs font-extrabold tabular-nums text-[#006858] sm:text-[13px]">
                            {{ paidAmount === 0 ? 'Gratis' : formatRupiah(paidAmount) }}
                        </div>
                    </div>

                    <div class="col-span-2 flex items-start gap-2.5 rounded-2xl border border-[#ECEAE4] bg-[#FCFCFA] px-3.5 py-2.5">
                        <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#007B69]" />
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-[#7D8A87]">Lokasi Venue</div>
                            <div class="mt-0.5 text-xs font-extrabold leading-snug text-[#14201E]">{{ venueName }}</div>
                        </div>
                    </div>
                </div>

                <slot name="actions" />
            </div>

            <!-- Perforated Tear Line + Right QR Stub -->
            <div
                class="relative flex flex-col items-center justify-center border-t-2 border-dashed border-[#E4EAE7] bg-[#FAF9F4] px-6 py-7 text-center md:col-span-5 md:border-l-2 md:border-t-0"
            >
                <div class="absolute -left-3.5 -top-3.5 h-7 w-7 rounded-full bg-[#F7F8F5] ring-1 ring-black/[0.04] md:hidden" />
                <div class="absolute -right-3.5 -top-3.5 h-7 w-7 rounded-full bg-[#F7F8F5] ring-1 ring-black/[0.04] md:hidden" />
                <div
                    class="hidden md:absolute md:-left-3.5 md:-top-3.5 md:block md:h-7 md:w-7 md:rounded-full md:bg-white md:ring-1 md:ring-black/[0.05]"
                />
                <div
                    class="hidden md:absolute md:-bottom-3.5 md:-left-3.5 md:block md:h-7 md:w-7 md:rounded-full md:bg-[#FAFBF9] md:ring-1 md:ring-black/[0.05]"
                />

                <div class="text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">Digital Gate Pass</div>

                <div class="relative mt-3">
                    <QrCodeCanvas
                        v-if="qrToken"
                        :value="qrToken"
                        :size="184"
                        :download-file-name="`e-ticket-${ticketCode}.png`"
                        :download-label="`${ticketCode} · ${tierCode}`"
                    />
                    <div
                        v-else
                        class="flex h-[184px] w-[184px] flex-col items-center justify-center rounded-2xl border border-dashed border-[#D8E2DD] bg-white px-4 text-center shadow-inner"
                    >
                        <div class="flex h-10 w-10 items-center justify-center rounded-full bg-[#EDF7F4] text-[#007B69]">
                            <Lock class="h-5 w-5" />
                        </div>
                        <p class="mt-2.5 text-xs font-extrabold text-[#14201E]">QR Tersembunyi</p>
                        <p class="mt-1 text-[10px] leading-relaxed text-[#6E7C79]">
                            Masuk ke akun pemilik tiket untuk membuka QR check-in.
                        </p>
                    </div>
                </div>

                <p class="mt-2.5 max-w-[190px] text-[11px] leading-relaxed text-[#6E7C79]">
                    {{
                        qrToken
                            ? 'Simpan gambar QR atau tunjukkan langsung saat check-in di gate masuk.'
                            : 'Privasi QR & voucher terjaga hingga pemilik akun masuk.'
                    }}
                </p>
            </div>
        </div>

        <!-- Bottom Utility Strip -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[#EFECE4] bg-[#F5F7F5] px-4 py-3.5 text-xs sm:px-7">
            <span class="font-medium text-[#546460]">{{ gateLabel }}</span>
            <div class="flex flex-wrap items-center gap-4">
                <slot name="footer-links" />
            </div>
        </div>
    </div>
</template>
