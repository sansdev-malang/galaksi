<script setup lang="ts">
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import { useRoleTheme } from '@/composables/useRoleTheme';
import { useTicketPriceDisplay } from '@/composables/useTicketPriceDisplay';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useConnectionStatus, useEchoPublic } from '@laravel/echo-vue';
import { AlertCircle, ArrowLeft, Building2, Check, CheckCircle2, Clock, Copy, Download, QrCode, XCircle, Zap } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const { roleTheme } = useRoleTheme();
const { isTicketPriceMasked, formatTicketPrice } = useTicketPriceDisplay();

interface Props {
    payment: {
        payment_code: string;
        is_ticket_payment?: boolean;
        gateway: string;
        method: string | null;
        method_label?: string;
        is_va?: boolean;
        va_channel?: string | null;
        va_channel_name?: string | null;
        va_channel_accent?: string | null;
        va_number?: string | null;
        va_name?: string | null;
        va_guide?: string | null;
        amount: number;
        status: string;
        qr_string: string | null;
        payment_url: string | null;
        expires_at: string | null;
        paid_at: string | null;
    };
    summary: {
        title: string;
        lines: Record<string, string | null | undefined>;
    };
    portalUrl: string;
    canSimulate: boolean;
}

const props = defineProps<Props>();

const page = usePage<{ errors?: Record<string, string> }>();
const displayAmount = computed(() =>
    props.payment.is_ticket_payment && isTicketPriceMasked.value ? formatTicketPrice(props.payment.amount) : formatRupiah(props.payment.amount),
);
const simulating = ref(false);
const checkingStatus = ref(false);
const cancelling = ref(false);
const showCancelConfirm = ref(false);
const copiedCode = ref(false);
const copiedVa = ref(false);
const copiedAmount = ref(false);
const qrImageFailed = ref(false);
const qrImageTriedProxy = ref(false);
const qrImageSrc = computed(() => (qrImageTriedProxy.value ? `/payments/${props.payment.payment_code}/qr-image` : props.payment.payment_url || ''));

function handleQrImageError() {
    if (!qrImageTriedProxy.value && props.payment.payment_url) {
        qrImageTriedProxy.value = true;
        return;
    }
    qrImageFailed.value = true;
}
const nowTick = ref(Date.now());
const wsStatus = useConnectionStatus();
let tickTimer: number | null = null;
let pollTimer: number | null = null;

if (props.payment.status === 'pending') {
    useEchoPublic(`payment.${props.payment.payment_code}`, '.payment.confirmed', () => {
        router.visit(props.portalUrl);
    });
}

onMounted(() => {
    tickTimer = window.setInterval(() => {
        nowTick.value = Date.now();
    }, 1000);

    if (props.payment.status === 'pending') {
        pollTimer = window.setInterval(() => {
            if (wsStatus.value === 'connected') return;
            router.reload({ only: ['payment', 'canSimulate'] });
        }, 5000);
    }
});

onBeforeUnmount(() => {
    if (tickTimer) window.clearInterval(tickTimer);
    if (pollTimer) window.clearInterval(pollTimer);
});

const isCancelled = computed(() => props.payment.status === 'cancelled' || props.payment.status === 'failed');

const isExpired = computed(() => {
    if (props.payment.status === 'expired') return true;
    if (props.payment.status !== 'pending' || !props.payment.expires_at) return false;
    return new Date(props.payment.expires_at).getTime() <= nowTick.value;
});

const remainingTime = computed(() => {
    if (!props.payment.expires_at) return '--:--';
    const diff = Math.max(0, new Date(props.payment.expires_at).getTime() - nowTick.value);
    const totalSecs = Math.floor(diff / 1000);
    const hours = Math.floor(totalSecs / 3600);
    const mins = Math.floor((totalSecs % 3600) / 60);
    const secs = totalSecs % 60;
    if (hours > 0) {
        return `${String(hours).padStart(2, '0')}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    }
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
});

function copyCode() {
    navigator.clipboard?.writeText(props.payment.payment_code);
    copiedCode.value = true;
    setTimeout(() => {
        copiedCode.value = false;
    }, 1800);
}

function copyVaNumber() {
    if (!props.payment.va_number) return;
    navigator.clipboard?.writeText(props.payment.va_number);
    copiedVa.value = true;
    setTimeout(() => {
        copiedVa.value = false;
    }, 1800);
}

function copyTotalAmount() {
    navigator.clipboard?.writeText(String(props.payment.amount));
    copiedAmount.value = true;
    setTimeout(() => {
        copiedAmount.value = false;
    }, 1800);
}

function simulatePaid() {
    simulating.value = true;
    router.post(
        `/payments/${props.payment.payment_code}/simulate-paid`,
        {},
        {
            onFinish: () => {
                simulating.value = false;
            },
        },
    );
}

function checkWinpayStatus() {
    checkingStatus.value = true;
    router.post(
        `/payments/${props.payment.payment_code}/check-status`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                checkingStatus.value = false;
            },
        },
    );
}

function cancelPendingPayment() {
    cancelling.value = true;
    router.post(
        `/payments/${props.payment.payment_code}/cancel`,
        {},
        {
            onFinish: () => {
                cancelling.value = false;
                showCancelConfirm.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="`Pembayaran ${payment.payment_code} — GALAKSI 2027`" />

    <div class="relative min-h-screen w-full overflow-x-clip bg-white text-[#14201E] selection:bg-[#007B69]/15 selection:text-[#005E50]">
        <!-- Continuous Soft Atmospheric Top Glow -->
        <div :class="['pointer-events-none absolute inset-x-0 top-0 h-[540px] bg-gradient-to-b', roleTheme.publicGlowTopClass]" />
        <div :class="['pointer-events-none absolute -top-24 left-1/4 h-[340px] w-[480px] rounded-full', roleTheme.publicGlowLeftStyle]" />

        <!-- Minimal Top Header -->
        <header
            class="sticky top-0 z-40 flex h-14 items-center justify-between gap-3 border-b border-slate-200/70 bg-white/95 px-4 backdrop-blur-md lg:static lg:mx-auto lg:h-auto lg:max-w-3xl lg:border-b-0 lg:bg-transparent lg:px-6 lg:py-5 lg:backdrop-blur-none"
        >
            <Link
                :href="portalUrl"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100/80 text-[#2E3C39] transition active:scale-90 lg:h-auto lg:w-auto lg:gap-1.5 lg:bg-white/85 lg:px-4 lg:py-1.5 lg:text-xs lg:font-bold lg:ring-1 lg:ring-black/[0.05] lg:hover:bg-white lg:hover:text-[#007B69]"
            >
                <ArrowLeft class="h-4 w-4 lg:h-3.5 lg:w-3.5" />
                <span class="hidden lg:inline">Kembali</span>
            </Link>

            <Link href="/" class="flex items-center gap-2">
                <img
                    src="/images/logo-galaksi.webp"
                    alt="Logo GALAKSI"
                    width="32"
                    height="32"
                    decoding="async"
                    class="h-7 w-7 object-contain lg:h-8 lg:w-8"
                />
                <span :class="['text-sm font-extrabold tracking-tight', roleTheme.publicBrandTitleClass]">
                    {{ payment.is_va ? 'Pembayaran Virtual Account' : 'Pembayaran QRIS' }}
                </span>
            </Link>

            <div
                class="inline-flex items-center gap-1.5 rounded-full bg-slate-100/90 px-2.5 py-1 text-[10px] font-bold text-[#243532] lg:bg-white/80 lg:px-3 lg:py-1.5 lg:text-[11px]"
            >
                <span :class="['h-2 w-2 rounded-full', wsStatus === 'connected' ? 'bg-[#007B69]' : 'bg-[#D4A024]']" />
                <span>{{ wsStatus === 'connected' ? 'Live' : 'Sync' }}</span>
            </div>
        </header>

        <main class="relative z-10 mx-auto max-w-xl px-4 pb-16 pt-4 lg:max-w-lg lg:pt-2">
            <!-- Invoice & QRIS Pass Card -->
            <div class="overflow-hidden rounded-3xl bg-white shadow-[0_24px_64px_rgba(16,42,35,0.10)] ring-1 ring-black/[0.06]">
                <!-- Role-Themed Header -->
                <div :class="['bg-gradient-to-r px-5 py-4 sm:px-6 sm:py-5', roleTheme.heroGradient, roleTheme.heroTextClass]">
                    <div class="flex items-center justify-between gap-2">
                        <span :class="['truncate text-[10px] font-extrabold uppercase tracking-[0.18em]', roleTheme.heroAccentTextClass]">
                            {{ payment.is_va ? `${payment.va_channel_name || 'Virtual Account'} · WINPAY` : 'Pembayaran QRIS WINPAY' }}
                        </span>
                        <span
                            :class="[
                                'shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wide',
                                payment.status === 'paid'
                                    ? 'bg-white text-[#006858] ring-1 ring-[#006858]/15'
                                    : isCancelled || isExpired
                                      ? 'bg-rose-500 text-white'
                                      : 'bg-[#F2C24E] text-[#14201E]',
                            ]"
                        >
                            {{ payment.status === 'paid' ? 'Lunas' : isCancelled ? 'Dibatalkan' : isExpired ? 'Kedaluwarsa' : 'Menunggu' }}
                        </span>
                    </div>
                    <h1 :class="['mt-1.5 truncate text-base font-extrabold leading-tight tracking-tight sm:text-xl', roleTheme.heroTextClass]">
                        {{ summary.title }}
                    </h1>
                </div>

                <!-- QRIS or Paid State -->
                <div class="px-6 py-6 sm:px-7">
                    <div
                        v-if="payment.status === 'paid'"
                        class="rounded-2xl bg-[var(--galaksi-soft-bg)] p-6 text-center ring-1 ring-[var(--galaksi-soft-border)]"
                    >
                        <CheckCircle2 class="mx-auto h-11 w-11 text-[var(--galaksi-accent)]" />
                        <div class="mt-2.5 text-base font-extrabold text-[#14201E]">Pembayaran Diterima!</div>
                        <p class="mt-1 text-xs leading-relaxed text-[#546460]">
                            Transaksi Anda telah lunas. e-Ticket atau pesanan bazar Anda sudah aktif.
                        </p>
                        <Link
                            :href="portalUrl"
                            class="mt-5 inline-flex w-full items-center justify-center rounded-full bg-[var(--galaksi-accent)] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-[var(--galaksi-accent-hover)]"
                        >
                            Buka Portal Saya →
                        </Link>
                    </div>

                    <div v-else-if="isExpired || isCancelled" class="rounded-2xl bg-rose-50 p-6 text-center ring-1 ring-rose-200">
                        <XCircle v-if="isCancelled" class="mx-auto h-11 w-11 text-rose-600" />
                        <AlertCircle v-else class="mx-auto h-11 w-11 text-rose-600" />
                        <div class="mt-2.5 text-base font-extrabold text-[#14201E]">
                            {{
                                isCancelled
                                    ? 'Pembayaran Dibatalkan'
                                    : payment.is_va
                                      ? 'Batas Waktu Virtual Account Habis'
                                      : 'Batas Waktu QRIS Habis (Kedaluwarsa)'
                            }}
                        </div>
                        <p class="mt-1 text-xs leading-relaxed text-[#546460]">
                            {{
                                isCancelled
                                    ? 'Tagihan ini sudah dibatalkan sehingga tidak dapat dibayar lagi.'
                                    : payment.is_va
                                      ? 'Nomor Virtual Account telah melewati batas waktu pembayaran (00:00). Silakan buat pesanan/tagihan baru atau cek status WINPAY bila sudah transfer.'
                                      : 'Kode QRIS telah melewati batas waktu pembayaran (00:00). Silakan buat pesanan/tagihan baru atau cek status WINPAY bila Anda sudah terlanjur membayar.'
                            }}
                        </p>
                        <div class="mt-5 flex flex-col items-center gap-2.5">
                            <button
                                v-if="payment.gateway === 'winpay'"
                                type="button"
                                :disabled="checkingStatus"
                                @click="checkWinpayStatus"
                                class="inline-flex w-full cursor-pointer items-center justify-center rounded-full bg-white px-5 py-2.5 text-xs font-extrabold text-[#006858] ring-1 ring-[#007B69]/25 transition hover:bg-[#EBF6F3] disabled:opacity-50"
                            >
                                {{ checkingStatus ? 'Mengecek ke WINPAY...' : 'Cek Status Pembayaran WINPAY' }}
                            </button>
                            <Link
                                :href="portalUrl"
                                class="inline-flex w-full items-center justify-center rounded-full bg-[var(--galaksi-accent)] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-[var(--galaksi-accent-hover)]"
                            >
                                Kembali ke Portal Saya →
                            </Link>
                        </div>
                    </div>

                    <div v-else class="flex flex-col items-center text-center">
                        <div
                            class="mb-4 inline-flex items-center gap-1.5 rounded-full bg-[#FAF6EC] px-3.5 py-1 text-xs font-bold text-[#9A6E14] ring-1 ring-[#EAE0C8]"
                        >
                            <Clock class="h-3.5 w-3.5 text-[#D4A024]" />
                            <span
                                >Batas waktu pembayaran: <strong class="tabular-nums">{{ remainingTime }}</strong></span
                            >
                        </div>

                        <template v-if="payment.is_va">
                            <div class="w-full rounded-2xl border border-[#D8E6E1] bg-[#F6FBF9] p-4 text-left sm:p-5">
                                <div class="flex items-center justify-between gap-2 border-b border-[#E4EFEA] pb-3">
                                    <div class="flex items-center gap-2.5">
                                        <span
                                            class="shadow-xs flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-white"
                                            :style="{ backgroundColor: payment.va_channel_accent || '#005E50' }"
                                        >
                                            <Building2 class="h-4.5 w-4.5" />
                                        </span>
                                        <div>
                                            <div class="text-xs font-extrabold text-[#14201E]">
                                                {{ payment.va_channel_name || `Bank ${payment.va_channel}` }}
                                            </div>
                                            <div class="text-[11px] font-medium text-[#60706D]">Virtual Account Sekali Pakai (Close Payment)</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-3.5">
                                    <div class="text-[10px] font-extrabold uppercase tracking-wider text-[#60706D]">Nomor Virtual Account</div>
                                    <div
                                        class="mt-1 flex items-center justify-between gap-2 rounded-xl bg-white px-3 py-2.5 ring-1 ring-black/[0.06] sm:px-3.5"
                                    >
                                        <span
                                            class="min-w-0 flex-1 select-all break-all font-mono text-[15px] font-black tabular-nums tracking-[0.03em] text-[#005E50] sm:text-xl sm:tracking-wider"
                                        >
                                            {{ payment.va_number || '-' }}
                                        </span>
                                        <button
                                            v-if="payment.va_number"
                                            type="button"
                                            @click="copyVaNumber"
                                            :aria-label="copiedVa ? 'Nomor VA tersalin' : 'Salin Nomor Virtual Account'"
                                            :title="copiedVa ? 'Tersalin' : 'Salin Nomor VA'"
                                            :class="[
                                                'inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg transition active:scale-95',
                                                copiedVa
                                                    ? 'bg-[#007B69] text-white'
                                                    : 'bg-[#EBF6F3] text-[#006858] hover:bg-[#007B69] hover:text-white',
                                            ]"
                                        >
                                            <Check v-if="copiedVa" class="h-4 w-4" />
                                            <Copy v-else class="h-4 w-4" />
                                        </button>
                                    </div>
                                </div>

                                <div v-if="payment.va_name" class="mt-2.5 flex items-center justify-between text-xs text-[#60706D]">
                                    <span>Nama Akun VA</span>
                                    <span class="font-extrabold text-[#14201E]">{{ payment.va_name }}</span>
                                </div>

                                <div class="mt-2 flex items-center justify-between text-xs text-[#60706D]">
                                    <span>Nominal Transfer Tepat</span>
                                    <button
                                        type="button"
                                        @click="copyTotalAmount"
                                        class="inline-flex cursor-pointer items-center gap-1 font-extrabold tabular-nums text-[#005E50] hover:underline"
                                    >
                                        <span>{{ displayAmount }}</span>
                                        <Check v-if="copiedAmount" class="h-3 w-3" />
                                        <Copy v-else class="h-3 w-3 opacity-70" />
                                    </button>
                                </div>

                                <div
                                    v-if="payment.va_guide"
                                    class="mt-3 rounded-xl bg-white/80 px-3 py-2.5 text-[11px] leading-relaxed text-[#45615B] ring-1 ring-black/[0.04]"
                                >
                                    <strong class="text-[#14201E]">Cara Bayar:</strong> {{ payment.va_guide }}
                                </div>
                            </div>

                            <p class="mt-3.5 max-w-xs text-xs leading-relaxed text-[#60706D]">
                                Transfer sesuai nominal tagihan ke nomor Virtual Account di atas. Status transaksi otomatis lunas setelah transfer
                                terkonfirmasi.
                            </p>
                        </template>

                        <template v-else>
                            <QrCodeCanvas
                                v-if="payment.qr_string"
                                :value="payment.qr_string"
                                :size="205"
                                :with-logo="false"
                                :download-file-name="`qris-${payment.payment_code}.png`"
                                :download-label="`${payment.payment_code} · Pembayaran QRIS`"
                                zoom-eyebrow="Pembayaran QRIS WINPAY"
                                :zoom-title="summary.title"
                                zoom-hint="Pindai QRIS atau unduh gambar ini untuk membayar lewat fitur Upload QR di aplikasi mobile banking atau e-Wallet Anda."
                            />
                            <div v-else-if="payment.payment_url && !qrImageFailed" class="flex flex-col items-center gap-2">
                                <div
                                    class="inline-flex items-center justify-center rounded-2xl bg-white p-3 shadow-[0_8px_24px_rgba(16,42,35,0.08)] ring-1 ring-[#E6EAE7]"
                                >
                                    <img
                                        :src="qrImageSrc"
                                        alt="QRIS WINPAY"
                                        @error="handleQrImageError"
                                        class="h-52 w-52 rounded-lg object-contain"
                                    />
                                </div>
                                <a
                                    :href="`/payments/${payment.payment_code}/qr-image?download=1`"
                                    :download="`qris-${payment.payment_code}.png`"
                                    class="shadow-2xs inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-full bg-white px-3.5 py-1.5 text-[11px] font-extrabold text-[var(--galaksi-soft-text)] ring-1 ring-[#D7E2DE] transition hover:bg-[var(--galaksi-accent)] hover:text-white hover:ring-[var(--galaksi-accent)]"
                                >
                                    <Download class="h-3.5 w-3.5" />
                                    <span>Unduh QR</span>
                                </a>
                            </div>
                            <div
                                v-else-if="payment.payment_url"
                                class="flex flex-col items-center gap-2 rounded-2xl border border-[#DCE3E0] bg-[#FAFBF9] p-5 text-center"
                            >
                                <a
                                    :href="payment.payment_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-2 rounded-full bg-[#007B69] px-5 py-2.5 text-xs font-extrabold text-white shadow-sm hover:bg-[#006153]"
                                >
                                    <QrCode class="h-4 w-4" />
                                    <span>Buka Halaman QRIS WINPAY →</span>
                                </a>
                                <span class="max-w-xs text-[11px] text-[#60706D]">
                                    Klik tombol di atas untuk memunculkan QRIS resmi WINPAY, lalu klik Cek Status Pembayaran setelah bayar.
                                </span>
                            </div>
                            <div
                                v-else
                                class="flex h-48 w-48 items-center justify-center rounded-2xl border border-dashed border-[#D3DCD9] bg-[#FAFBF9] text-xs font-medium text-[#7D8A87]"
                            >
                                <QrCode class="mr-1.5 h-4 w-4" /> Menunggu QR WINPAY
                            </div>

                            <p class="mt-4 max-w-xs text-xs leading-relaxed text-[#60706D]">
                                Pindai kode QRIS di atas via aplikasi mobile banking atau e-Wallet. Halaman otomatis terperbarui setelah pembayaran
                                masuk.
                            </p>
                        </template>

                        <button
                            v-if="payment.gateway === 'winpay'"
                            type="button"
                            :disabled="checkingStatus"
                            @click="checkWinpayStatus"
                            class="mt-3 inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#EBF6F3] px-4 py-2 text-xs font-extrabold text-[#006858] transition hover:bg-[#007B69] hover:text-white disabled:opacity-50"
                        >
                            <span>{{ checkingStatus ? 'Mengecek ke WINPAY...' : 'Cek Status Pembayaran WINPAY' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Perforated Ticket Divider With Circular Notches -->
                <div class="relative flex items-center">
                    <div class="-ml-3.5 h-7 w-7 rounded-full bg-[#F5F7F6] ring-1 ring-black/[0.04]" />
                    <div class="mx-2 flex-1 border-t-2 border-dashed border-[#E4EAE7]" />
                    <div class="-mr-3.5 h-7 w-7 rounded-full bg-[#F5F7F6] ring-1 ring-black/[0.04]" />
                </div>

                <!-- Invoice Summary -->
                <div class="space-y-2.5 px-6 py-5 text-xs sm:px-7">
                    <div class="flex items-center justify-between text-[#60706D]">
                        <span>Kode Tagihan</span>
                        <button
                            type="button"
                            @click="copyCode"
                            class="inline-flex cursor-pointer items-center gap-1.5 font-mono font-extrabold text-[#14201E] hover:text-[#007B69]"
                        >
                            <span>{{ copiedCode ? 'Tersalin' : payment.payment_code }}</span>
                            <Copy class="h-3 w-3 text-[#8E9A97]" />
                        </button>
                    </div>

                    <div v-for="(val, key) in summary.lines" :key="key" class="flex items-center justify-between text-[#60706D]">
                        <span>{{ key }}</span>
                        <span class="font-bold text-[#14201E]">{{ val || '-' }}</span>
                    </div>

                    <div class="flex items-center justify-between border-t border-[#F0EFEA] pt-3">
                        <span class="text-xs font-extrabold text-[#14201E]">Total Tagihan</span>
                        <span class="text-xl font-extrabold tabular-nums text-[#005E50]">{{ displayAmount }}</span>
                    </div>

                    <div
                        v-if="page.props.errors?.payment"
                        class="rounded-xl bg-rose-50 px-3.5 py-2.5 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-200"
                    >
                        {{ page.props.errors.payment }}
                    </div>

                    <!-- Cancel Pending Payment (unlocks held seats/quotas immediately so buyer can re-pick) -->
                    <div v-if="payment.status === 'pending' && !isExpired" class="border-t border-[#F0EFEA] pt-3">
                        <div v-if="showCancelConfirm" class="rounded-2xl bg-rose-50/90 p-3.5 ring-1 ring-rose-200">
                            <p class="text-[11px] font-bold leading-relaxed text-rose-900">
                                Batalkan tagihan ini sekarang? Kursi dan kuota yang sedang ditahan akan langsung dilepas agar Anda bisa memilih ulang.
                            </p>
                            <div class="mt-2.5 flex items-center gap-2">
                                <button
                                    type="button"
                                    :disabled="cancelling"
                                    @click="cancelPendingPayment"
                                    class="flex-1 cursor-pointer rounded-full bg-rose-600 px-3.5 py-2 text-[11px] font-extrabold text-white transition hover:bg-rose-700 disabled:opacity-50"
                                >
                                    {{ cancelling ? 'Membatalkan...' : 'Ya, Batalkan Transaksi' }}
                                </button>
                                <button
                                    type="button"
                                    :disabled="cancelling"
                                    @click="showCancelConfirm = false"
                                    class="cursor-pointer rounded-full bg-white px-3.5 py-2 text-[11px] font-bold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50"
                                >
                                    Kembali
                                </button>
                            </div>
                        </div>

                        <button
                            v-else
                            type="button"
                            @click="showCancelConfirm = true"
                            class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-full border border-rose-200 bg-rose-50/60 px-4 py-2.5 text-xs font-extrabold text-rose-700 transition hover:bg-rose-100"
                        >
                            <XCircle class="h-3.5 w-3.5" />
                            <span>Batalkan Transaksi &amp; Ubah Pilihan</span>
                        </button>
                    </div>

                    <!-- Local Testing Sim -->
                    <div v-if="canSimulate" class="pt-3">
                        <div class="rounded-2xl bg-[#FAF8F1] p-3.5 ring-1 ring-[#EAE3CE]">
                            <div class="mb-2 text-[11px] font-bold text-[#9A6E14]">Mode Simulasi Lokal</div>
                            <button
                                type="button"
                                :disabled="simulating"
                                @click="simulatePaid"
                                class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-[#064E3B] px-4 py-2.5 text-xs font-extrabold text-[#F2C24E] transition hover:brightness-110 disabled:opacity-50"
                            >
                                <Zap class="h-4 w-4" />
                                <span>{{ simulating ? 'Memproses...' : 'Simulasikan Pembayaran Lunas' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>
