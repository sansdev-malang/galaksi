<script setup lang="ts">
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import { useRoleTheme } from '@/composables/useRoleTheme';
import { useTicketPriceDisplay } from '@/composables/useTicketPriceDisplay';
import { wristbandLabel as formatWristbandLabel } from '@/lib/galaksiFormat';
import { Calendar, CheckCircle2, Copy, Crown, Lock, QrCode } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const { roleTheme } = useRoleTheme();
const { formatTicketPrice } = useTicketPriceDisplay();

interface Props {
    ticketCode: string;
    qrToken?: string | null;
    holderName: string;
    tierCode: string;
    tierName: string;
    wristbandColor?: string | null;
    wristbandLabel?: string | null;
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
    showCheckinAction?: boolean;
    checkinActionLabel?: string;
}

const props = withDefaults(defineProps<Props>(), {
    wristbandColor: 'emerald',
    wristbandLabel: null,
    checkedInAt: null,
    purchasedAt: null,
    eventName: 'GALAKSI 2027',
    eventDateLabel: '16 Jan 2027',
    openGateLabel: '07.30 WIB',
    venueName: 'Graha Cakrawala UM',
    showVvipVoucherNote: false,
    showCheckinAction: false,
    checkinActionLabel: 'Buka QR Check-in',
});

defineEmits<{
    (e: 'checkin'): void;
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
const showSeatBadge = computed(() => {
    const s = (props.seatLabel || '').trim().toLowerCase();
    const t = (props.tierName || '').trim().toLowerCase();
    return s !== '' && t !== '' && s !== t;
});
</script>

<template>
    <div
        class="relative flex h-full w-full min-w-0 flex-col overflow-hidden rounded-3xl border border-black/[0.06] bg-white shadow-[0_12px_36px_rgba(16,42,35,0.06)]"
    >
        <!-- Compact Header Strip -->
        <div :class="['flex items-center justify-between gap-2 px-4 py-3', headerGradientClass]">
            <div class="flex min-w-0 items-center gap-2">
                <Crown v-if="tierCode === 'VVIP'" class="h-4 w-4 shrink-0 text-[#F2C24E]" />
                <span class="truncate text-sm font-extrabold tracking-tight">{{ tierName }}</span>
                <span v-if="showSeatBadge" class="shrink-0 rounded-full bg-white/15 px-2 py-0.5 text-[10px] font-bold text-white/95">
                    {{ seatLabel }}
                </span>
            </div>

            <button
                type="button"
                @click="copyTicketCode"
                title="Salin kode tiket"
                class="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-black/20 px-2.5 py-1 font-mono text-[11px] font-extrabold text-white ring-1 ring-white/20 transition hover:bg-black/30"
            >
                <span>{{ copiedCode ? 'Tersalin' : ticketCode }}</span>
                <Copy class="h-3 w-3 opacity-85" />
            </button>
        </div>

        <!-- Two-Zone Pass Body -->
        <div class="grid min-w-0 flex-1 grid-cols-1 sm:grid-cols-12">
            <!-- Left Info Zone -->
            <div class="flex min-w-0 flex-col justify-between gap-3 p-4 sm:col-span-7">
                <div class="space-y-2.5">
                    <!-- Status + Wristband -->
                    <div class="flex flex-wrap items-center gap-1.5">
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
                                          ? 'Menunggu Bayar'
                                          : 'Aktif · Siap Scan'
                                }}
                            </span>
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full bg-[#FAF9F4] px-2.5 py-0.5 text-[10.5px] font-bold text-[#465552] ring-1 ring-[#E7E5DE]"
                        >
                            <span :class="['h-2 w-2 rounded-full', wristbandDotClass]" />
                            <span>{{ formatWristbandLabel(wristbandColor, props.wristbandLabel) }}</span>
                        </span>
                    </div>

                    <!-- Holder -->
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-[#9A6E14]">Pemegang e-Ticket</div>
                        <h3 class="mt-0.5 truncate text-[15px] font-extrabold tracking-tight text-[#14201E]">
                            {{ holderName }}
                        </h3>
                        <p class="mt-0.5 truncate text-[11px] font-medium text-[#546460]">{{ gateLabel }}</p>
                    </div>

                    <!-- Simple Inline Summary -->
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-[#F0EFEA] pt-2.5 text-[11px]">
                        <span class="inline-flex items-center gap-1 font-semibold text-[#546460]">
                            <Calendar class="h-3.5 w-3.5 text-[#007B69]" />
                            <span>{{ eventDateLabel }} · {{ compactOpenGate }}</span>
                        </span>
                        <span class="font-extrabold tabular-nums text-[#006858]">
                            {{ paidAmount === 0 ? 'Gratis' : formatTicketPrice(paidAmount) }}
                        </span>
                    </div>

                    <div
                        v-if="showVvipVoucherNote"
                        class="rounded-xl bg-[#FDF9EE] px-2.5 py-1.5 text-[10.5px] font-bold text-[#9A6E14] ring-1 ring-[#EFE2BD]"
                    >
                        Bonus Voucher Bazar Rp 25.000
                    </div>

                    <slot name="callout" />
                </div>

                <slot name="actions" />
            </div>

            <!-- Right QR Zone -->
            <div
                class="flex min-w-0 flex-col items-center justify-center border-t border-dashed border-[#E4EAE7] bg-[#FAF9F4] px-4 py-3.5 text-center sm:col-span-5 sm:border-l sm:border-t-0"
            >
                <QrCodeCanvas
                    v-if="qrToken"
                    :value="qrToken"
                    :size="132"
                    fit-cover
                    :download-file-name="`e-ticket-${ticketCode}.png`"
                    :download-label="`${ticketCode} · ${tierCode}`"
                />
                <div
                    v-else
                    class="flex h-[132px] w-[132px] flex-col items-center justify-center rounded-2xl border border-dashed border-[#D8E2DD] bg-white px-2.5 text-center"
                >
                    <Lock class="h-4 w-4 text-[#007B69]" />
                    <p class="mt-1.5 text-[10.5px] font-extrabold text-[#14201E]">QR Tersembunyi</p>
                    <p class="mt-0.5 text-[9.5px] leading-snug text-[#6E7C79]">Login akun pemilik untuk buka QR.</p>
                </div>
                <button
                    v-if="qrToken && showCheckinAction"
                    type="button"
                    @click="$emit('checkin')"
                    :class="[
                        'shadow-2xs mt-2 inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 py-1.5 text-[11px] font-extrabold transition active:scale-95',
                        roleTheme.pillBgClass,
                    ]"
                >
                    <QrCode :class="['h-3.5 w-3.5', roleTheme.pillIconClass]" />
                    <span>{{ checkinActionLabel }}</span>
                </button>
            </div>
        </div>

        <!-- Optional Footer Strip -->
        <div
            v-if="$slots['footer-links']"
            class="flex flex-wrap items-center justify-between gap-2 border-t border-[#EFECE4] bg-[#F5F7F5] px-4 py-2 text-[11px]"
        >
            <slot name="footer-links" />
        </div>
    </div>
</template>
