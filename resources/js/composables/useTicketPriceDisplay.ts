import { formatRupiah } from '@/lib/galaksiFormat';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export function useTicketPriceDisplay() {
    const page = usePage<{
        publicShell?: {
            mask_ticket_prices?: boolean;
        };
    }>();

    const isTicketPriceMasked = computed(() => Boolean(page.props.publicShell?.mask_ticket_prices));

    function formatTicketPrice(
        amount: number | string | null | undefined,
        options?: {
            zeroLabel?: string;
            maskedLabel?: string;
            compact?: boolean;
        },
    ): string {
        const num = Number(amount ?? 0);
        if (options?.zeroLabel !== undefined && num === 0) {
            return options.zeroLabel;
        }
        if (isTicketPriceMasked.value) {
            return options?.maskedLabel ?? 'Rp ?K';
        }
        if (options?.compact) {
            if (num >= 1000000) return `Rp${(num / 1000000).toFixed(num % 1000000 === 0 ? 0 : 1)}jt`;
            if (num >= 1000) return `Rp${Math.round(num / 1000)}rb`;
        }
        return formatRupiah(num);
    }

    function maskTicketBenefit(text: string): string {
        if (!isTicketPriceMasked.value || !text) {
            return text;
        }
        if (text.toLowerCase().includes('voucher')) {
            return text;
        }
        return text.replace(/Rp\s*\d[\d.,]*(?:\s*(?:rb|jt|k))?/gi, 'Rp ?K');
    }

    return {
        isTicketPriceMasked,
        formatTicketPrice,
        maskTicketBenefit,
    };
}
