<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Eye, EyeOff, Loader2, RotateCcw } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        activePaymentMode?: 'manual_sim' | 'winpay_sandbox' | 'winpay_production';
        compact?: boolean;
    }>(),
    {
        activePaymentMode: 'manual_sim',
        compact: false,
    },
);

const page = usePage<{
    publicShell?: {
        mask_ticket_prices?: boolean;
        visibility?: {
            ticket_price_mask?: 'auto' | 'always' | 'off';
        };
    };
}>();

const saving = ref(false);
const isMasked = computed(() => Boolean(page.props.publicShell?.mask_ticket_prices));
const maskMode = computed<'auto' | 'always' | 'off'>(() => page.props.publicShell?.visibility?.ticket_price_mask || 'auto');

const paymentModeLabel = computed(() => {
    if (props.activePaymentMode === 'winpay_production') return 'WINPAY Production';
    if (props.activePaymentMode === 'winpay_sandbox') return 'WINPAY Sandbox';
    return 'Simulasi Lokal';
});

function setMaskMode(mode: 'auto' | 'always' | 'off') {
    if (saving.value) return;
    saving.value = true;
    router.post(
        '/admin/ticket-price-mask',
        { mode },
        {
            preserveScroll: true,
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}

function toggleChecked(event: Event) {
    const checked = (event.target as HTMLInputElement).checked;
    setMaskMode(checked ? 'always' : 'off');
}
</script>

<template>
    <div
        :class="[
            'rounded-xl border transition',
            isMasked
                ? 'border-amber-500/35 bg-amber-50/50 dark:border-amber-500/30 dark:bg-amber-950/20'
                : 'border-emerald-500/30 bg-emerald-50/40 dark:border-emerald-500/25 dark:bg-emerald-950/15',
            compact ? 'p-3' : 'p-3.5 sm:p-4',
        ]"
    >
        <div class="flex flex-wrap items-start justify-between gap-2.5">
            <label class="flex min-w-0 flex-1 cursor-pointer items-start gap-2.5">
                <input
                    type="checkbox"
                    :checked="isMasked"
                    :disabled="saving"
                    @change="toggleChecked"
                    class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded accent-amber-600 disabled:opacity-50"
                />
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5 text-xs font-black text-foreground">
                        <EyeOff v-if="isMasked" class="h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                        <Eye v-else class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                        <span>Sembunyikan nominal harga tiket publik (<code>Rp ?K</code>)</span>
                    </div>
                    <p class="mt-0.5 text-[11px] leading-relaxed text-muted-foreground">
                        <template v-if="isMasked">
                            Tarif tiket ditampilkan <strong>Rp ?K</strong> di halaman publik &amp; portal (Voucher Bazar Rp 25.000 tetap muncul).
                        </template>
                        <template v-else>
                            Nominal asli tarif tiket (Rp 50.000, dst.) ditampilkan di halaman publik meski sedang mode {{ paymentModeLabel }}.
                        </template>
                    </p>
                </div>
            </label>

            <div class="flex shrink-0 items-center gap-1.5">
                <span
                    :class="[
                        'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold',
                        isMasked
                            ? 'bg-amber-500/15 text-amber-800 ring-1 ring-amber-500/30 dark:text-amber-200'
                            : 'bg-emerald-500/15 text-emerald-700 ring-1 ring-emerald-500/30 dark:text-emerald-300',
                    ]"
                >
                    <Loader2 v-if="saving" class="h-3 w-3 animate-spin" />
                    <span>{{ isMasked ? 'Rp ?K Aktif' : 'Nominal Asli' }}</span>
                </span>
            </div>
        </div>

        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-black/[0.06] pt-2 text-[10.5px] dark:border-white/[0.08]">
            <span class="text-muted-foreground">
                Aturan saat ini:
                <strong class="text-foreground">
                    {{
                        maskMode === 'auto'
                            ? 'Otomatis ikuti Simulasi Lokal'
                            : maskMode === 'always'
                              ? 'Manual: Selalu Sembunyikan'
                              : 'Manual: Selalu Tampilkan'
                    }}
                </strong>
            </span>
            <button
                v-if="maskMode !== 'auto'"
                type="button"
                :disabled="saving"
                @click="setMaskMode('auto')"
                class="inline-flex cursor-pointer items-center gap-1 font-bold text-primary hover:underline disabled:opacity-50"
            >
                <RotateCcw class="h-3 w-3" />
                <span>Ikuti Mode Simulasi Otomatis</span>
            </button>
        </div>
    </div>
</template>
