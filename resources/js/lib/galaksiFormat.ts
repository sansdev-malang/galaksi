export function formatRupiah(amount: number | string | null | undefined): string {
    const num = Number(amount ?? 0);
    return 'Rp ' + new Intl.NumberFormat('id-ID').format(Number.isFinite(num) ? num : 0);
}

export function wristbandLabel(color?: string | null, customLabel?: string | null): string {
    const custom = (customLabel ?? '').trim();
    if (custom !== '') {
        return custom;
    }

    switch (color) {
        case 'amber':
            return 'Gelang Gold (Emas)';
        case 'violet':
            return 'Gelang Merah Marun / VIP 1';
        case 'sky':
            return 'Gelang Biru Safir';
        case 'emerald':
            return 'Gelang Hijau Zamrud';
        default:
            return 'Gelang Peserta';
    }
}

export function tierThemeClasses(color?: string | null) {
    switch (color) {
        case 'amber':
            // Royal Crown Gold (Kesalehan Personal - VVIP)
            return {
                card: 'border-[#f2c24e]/55 bg-gradient-to-br from-[#f2c24e]/15 via-[#062b2c] to-[#031c26]',
                badge: 'bg-[#f2c24e]/20 text-[#f5d57a] border-[#f2c24e]/45',
                solid: 'bg-gradient-to-r from-[#f2c24e] to-[#d99b26] text-[#031c26]',
                banner: 'bg-gradient-to-r from-[#f2c24e] via-[#eab308] to-[#d99b26] text-[#031c26]',
            };
        case 'violet':
            // Shield Crimson-Ruby / VIP 1 (Kesalehan Sosial)
            return {
                card: 'border-[#e3131b]/45 bg-gradient-to-br from-[#991b1b]/20 via-[#05292d] to-[#031c26]',
                badge: 'bg-[#e3131b]/20 text-[#fca5a5] border-[#e3131b]/40',
                solid: 'bg-gradient-to-r from-[#c81e1e] to-[#991b1b] text-[#f5efe0]',
                banner: 'bg-gradient-to-r from-[#b91c1c] to-[#7f1d1d] text-[#f5efe0]',
            };
        case 'sky':
            // Shield Cobalt Blue / VIP 2 (Kesalehan Kecendekiaan)
            return {
                card: 'border-[#38bdf8]/40 bg-gradient-to-br from-[#18609e]/25 via-[#052a30] to-[#031c26]',
                badge: 'bg-[#18609e]/30 text-[#bae6fd] border-[#38bdf8]/40',
                solid: 'bg-gradient-to-r from-[#1d70b8] to-[#18609e] text-white',
                banner: 'bg-gradient-to-r from-[#1d70b8] to-[#164e85] text-white',
            };
        default:
            // Emblem Emerald Ribbon / Reguler (Kesalehan Kebangsaan & Hijau SAANS)
            return {
                card: 'border-emerald-500/40 bg-gradient-to-br from-[#064e3b]/40 via-[#04282b] to-[#031c26]',
                badge: 'bg-emerald-500/20 text-emerald-200 border-emerald-400/35',
                solid: 'bg-gradient-to-r from-[#0d7a5c] to-[#065f46] text-[#f5efe0]',
                banner: 'bg-gradient-to-r from-[#0d7a5c] to-[#064e3b] text-[#f5efe0]',
            };
    }
}

export function tierLightThemeClasses(color?: string | null) {
    switch (color) {
        case 'amber':
            // Royal Crown Gold (Kesalehan Personal - VVIP)
            return {
                card: 'border-[#E6C775] bg-gradient-to-b from-[#FFFDF5] to-white shadow-[0_10px_30px_rgba(212,160,36,0.10)]',
                topBar: 'bg-gradient-to-r from-[#D4A024] via-[#F2C24E] to-[#B87D14]',
                badge: 'bg-[#FEF3C7] text-[#92400E] border-[#F59E0B]/40',
                progress: 'bg-[#D4A024]',
                priceAccent: 'text-[#B45309]',
            };
        case 'violet':
            // Shield Crimson-Ruby / VIP 1 (Kesalehan Sosial)
            return {
                card: 'border-[#F0C6C8] bg-gradient-to-b from-[#FFF8F8] to-white shadow-[0_10px_30px_rgba(153,27,27,0.06)]',
                topBar: 'bg-gradient-to-r from-[#B91C1C] to-[#991B1B]',
                badge: 'bg-[#FEE2E2] text-[#991B1B] border-[#EF4444]/30',
                progress: 'bg-[#B91C1C]',
                priceAccent: 'text-[#991B1B]',
            };
        case 'sky':
            // Shield Cobalt Blue / VIP 2 (Kesalehan Kecendekiaan)
            return {
                card: 'border-[#C5DCF0] bg-gradient-to-b from-[#F5FAFF] to-white shadow-[0_10px_30px_rgba(24,96,158,0.06)]',
                topBar: 'bg-gradient-to-r from-[#1D70B8] to-[#155E95]',
                badge: 'bg-[#E0F2FE] text-[#075985] border-[#38BDF8]/40',
                progress: 'bg-[#155E95]',
                priceAccent: 'text-[#155E95]',
            };
        default:
            // Emblem Emerald Ribbon / Festival (Kesalehan Kebangsaan & Hijau SAANS)
            return {
                card: 'border-[#BFE3D2] bg-gradient-to-b from-[#F4FBF7] to-white shadow-[0_10px_30px_rgba(6,78,59,0.06)]',
                topBar: 'bg-gradient-to-r from-[#059669] to-[#064E3B]',
                badge: 'bg-[#D1FAE5] text-[#065F46] border-[#10B981]/35',
                progress: 'bg-[#064E3B]',
                priceAccent: 'text-[#065F46]',
            };
    }
}

export function calculateQrisFee(baseAmount: number, feePercent = 0.7): number {
    const cleanBase = Math.max(0, Number(baseAmount || 0));
    const cleanPercent = Math.max(0, Number(feePercent || 0));
    if (cleanBase <= 0 || cleanPercent <= 0) {
        return 0;
    }

    return Math.round(cleanBase * (cleanPercent / 100));
}

export function formatPercentLabel(percent: number | string | null | undefined): string {
    const num = Number(percent ?? 0);
    if (!Number.isFinite(num)) {
        return '0%';
    }

    return `${num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}%`;
}
