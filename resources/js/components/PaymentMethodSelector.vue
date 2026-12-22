<script setup lang="ts">
import type { VaChannelOption } from '@/composables/usePaymentMethodOptions';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Building2, Check, QrCode } from 'lucide-vue-next';

withDefaults(
    defineProps<{
        mode: 'qris_only' | 'va_only' | 'both';
        vaChannels: VaChannelOption[];
        paymentMethod: 'qris' | 'va';
        paymentChannel: string;
        qrisFeePercent?: number;
        vaFeeAmount?: number;
        vaFeeChargedToBuyer?: boolean;
        compact?: boolean;
    }>(),
    {
        qrisFeePercent: 0.7,
        vaFeeAmount: 4500,
        vaFeeChargedToBuyer: true,
        compact: false,
    },
);

const emit = defineEmits<{
    'update:paymentMethod': [value: 'qris' | 'va'];
    'update:paymentChannel': [value: string];
}>();
</script>

<template>
    <div
        v-if="mode !== 'qris_only' && vaChannels.length > 0"
        :class="['rounded-2xl border border-[#DCE6E2] bg-[#F8FBF9]', compact ? 'p-3' : 'p-3.5']"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-[11px] font-extrabold uppercase tracking-wider text-[var(--galaksi-soft-text)]">Pilih Metode Pembayaran</span>
            <span class="text-[10px] font-semibold text-[#60706D]">
                {{
                    paymentMethod === 'va'
                        ? vaFeeChargedToBuyer && vaFeeAmount > 0
                            ? `Admin VA ${formatRupiah(vaFeeAmount)}`
                            : 'Tanpa biaya tambahan'
                        : `Biaya Transaksi ${qrisFeePercent}%`
                }}
            </span>
        </div>

        <div v-if="mode === 'both'" class="mt-2.5 grid grid-cols-2 gap-2">
            <button
                type="button"
                @click="emit('update:paymentMethod', 'qris')"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-left text-xs transition',
                    paymentMethod === 'qris'
                        ? 'border-[var(--galaksi-accent)] bg-white font-extrabold text-[var(--galaksi-soft-text)] ring-2 ring-[var(--galaksi-soft-border)]'
                        : 'border-transparent bg-white/70 font-semibold text-[#4D5E5A] hover:bg-white',
                ]"
            >
                <QrCode class="h-4 w-4 shrink-0 text-[var(--galaksi-accent)]" />
                <div class="min-w-0">
                    <div class="truncate">QRIS Instan</div>
                    <div class="truncate text-[10px] font-medium text-[#60706D]">Scan semua e-Wallet/Bank</div>
                </div>
            </button>

            <button
                type="button"
                @click="emit('update:paymentMethod', 'va')"
                :class="[
                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-left text-xs transition',
                    paymentMethod === 'va'
                        ? 'border-[var(--galaksi-accent)] bg-white font-extrabold text-[var(--galaksi-soft-text)] ring-2 ring-[var(--galaksi-soft-border)]'
                        : 'border-transparent bg-white/70 font-semibold text-[#4D5E5A] hover:bg-white',
                ]"
            >
                <Building2 class="h-4 w-4 shrink-0 text-[#9A6E14]" />
                <div class="min-w-0">
                    <div class="truncate">Virtual Account</div>
                    <div class="truncate text-[10px] font-medium text-[#60706D]">Transfer Bank Otomatis</div>
                </div>
            </button>
        </div>

        <div v-if="paymentMethod === 'va'" class="mt-2.5">
            <div class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-[#60706D]">Pilih Bank Virtual Account</div>
            <div :class="['grid gap-1.5', compact ? 'grid-cols-2 sm:grid-cols-3' : 'grid-cols-2 sm:grid-cols-3']">
                <button
                    v-for="ch in vaChannels"
                    :key="ch.code"
                    type="button"
                    @click="emit('update:paymentChannel', ch.code)"
                    :class="[
                        'flex cursor-pointer items-center justify-between gap-1.5 rounded-xl border px-2.5 py-2 text-left transition',
                        paymentChannel === ch.code
                            ? 'border-[var(--galaksi-accent)] bg-white ring-2 ring-[var(--galaksi-soft-border)]'
                            : 'border-black/[0.06] bg-white/80 hover:bg-white',
                    ]"
                >
                    <div class="flex min-w-0 items-center gap-1.5">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: ch.accent }" />
                        <span class="truncate text-[11px] font-extrabold text-[#14201E]">{{ ch.short }}</span>
                    </div>
                    <Check v-if="paymentChannel === ch.code" class="h-3.5 w-3.5 shrink-0 text-[var(--galaksi-accent)]" />
                </button>
            </div>
        </div>
    </div>
</template>
