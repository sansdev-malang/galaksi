import { calculateQrisFee, formatRupiah } from '@/lib/galaksiFormat';
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch, type Ref } from 'vue';

export interface VaChannelOption {
    code: string;
    name: string;
    short: string;
    accent: string;
    guide: string;
}

export type PaymentScope = 'ticketing' | 'vvip_ticketing' | 'bazar';

export interface PublicPaymentOptions {
    ticketing_mode: 'qris_only' | 'va_only' | 'both';
    vvip_ticketing_mode: 'qris_only' | 'va_only' | 'both';
    bazar_mode: 'qris_only' | 'va_only' | 'both';
    va_channels: VaChannelOption[];
    va_fee_amount: number;
    va_fee_charged_to_buyer: boolean;
    qris_fee_percent: number;
}

export function usePaymentMethodOptions(
    scope: PaymentScope | Ref<PaymentScope> | (() => PaymentScope),
    baseAmount: Ref<number> | (() => number),
    fallbackQrisPercent?: Ref<number> | (() => number),
) {
    const page = usePage<{
        publicShell?: {
            payment_options?: PublicPaymentOptions;
        };
    }>();

    const options = computed<PublicPaymentOptions>(() => {
        const raw = page.props.publicShell?.payment_options;
        const qrisPercent =
            typeof fallbackQrisPercent === 'function'
                ? Number(fallbackQrisPercent())
                : fallbackQrisPercent
                  ? Number(fallbackQrisPercent.value)
                  : Number(raw?.qris_fee_percent ?? 0.7);

        return {
            ticketing_mode: raw?.ticketing_mode ?? 'qris_only',
            vvip_ticketing_mode: raw?.vvip_ticketing_mode ?? raw?.ticketing_mode ?? 'qris_only',
            bazar_mode: raw?.bazar_mode ?? 'qris_only',
            va_channels: raw?.va_channels ?? [],
            va_fee_amount: Number(raw?.va_fee_amount ?? 4500),
            va_fee_charged_to_buyer: raw?.va_fee_charged_to_buyer ?? true,
            qris_fee_percent: qrisPercent,
        };
    });

    const activeScope = computed<PaymentScope>(() => (typeof scope === 'function' ? scope() : typeof scope === 'string' ? scope : scope.value));
    const vaChannels = computed(() => options.value.va_channels);
    const mode = computed<'qris_only' | 'va_only' | 'both'>(() => {
        const configured =
            activeScope.value === 'bazar'
                ? options.value.bazar_mode
                : activeScope.value === 'vvip_ticketing'
                  ? options.value.vvip_ticketing_mode
                  : options.value.ticketing_mode;
        if (vaChannels.value.length === 0) {
            return 'qris_only';
        }
        return configured;
    });

    const paymentMethod = ref<'qris' | 'va'>(mode.value === 'va_only' ? 'va' : 'qris');
    const paymentChannel = ref<string>(vaChannels.value[0]?.code ?? '');

    watch(
        [mode, vaChannels],
        ([nextMode, channels]) => {
            if (nextMode === 'qris_only') {
                paymentMethod.value = 'qris';
            } else if (nextMode === 'va_only') {
                paymentMethod.value = 'va';
            }
            if (channels.length > 0 && !channels.some((c) => c.code === paymentChannel.value)) {
                paymentChannel.value = channels[0].code;
            }
        },
        { immediate: true },
    );

    const activeBaseAmount = computed(() => {
        const val = typeof baseAmount === 'function' ? baseAmount() : baseAmount.value;
        return Math.max(0, Number(val || 0));
    });

    const serviceFee = computed(() => {
        if (activeBaseAmount.value <= 0) return 0;
        if (paymentMethod.value === 'va') {
            return options.value.va_fee_charged_to_buyer ? Math.max(0, options.value.va_fee_amount) : 0;
        }
        return calculateQrisFee(activeBaseAmount.value, options.value.qris_fee_percent);
    });

    const selectedVaChannelMeta = computed(() => vaChannels.value.find((c) => c.code === paymentChannel.value) ?? vaChannels.value[0] ?? null);

    const methodBadgeLabel = computed(() => {
        if (paymentMethod.value === 'va' && selectedVaChannelMeta.value) {
            return `VA ${selectedVaChannelMeta.value.short}`;
        }
        return 'QRIS Instan';
    });

    const paymentActionLabel = computed(() => {
        if (paymentMethod.value === 'va' && selectedVaChannelMeta.value) {
            return `Bayar VA ${selectedVaChannelMeta.value.short}`;
        }
        return 'Bayar QRIS';
    });

    const serviceFeeHint = computed(() => {
        if (paymentMethod.value === 'va') {
            if (!options.value.va_fee_charged_to_buyer || options.value.va_fee_amount <= 0) {
                return 'Gratis biaya admin VA';
            }
            return `Biaya admin VA ${formatRupiah(options.value.va_fee_amount)}/transaksi`;
        }
        return `Biaya transaksi QRIS ${options.value.qris_fee_percent}%`;
    });

    return {
        mode,
        vaChannels,
        options,
        paymentMethod,
        paymentChannel,
        serviceFee,
        selectedVaChannelMeta,
        methodBadgeLabel,
        paymentActionLabel,
        serviceFeeHint,
        showSelector: computed(() => mode.value !== 'qris_only' && vaChannels.value.length > 0),
    };
}
