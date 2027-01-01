import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export type RoleThemeKey = 'super_admin' | 'admin' | 'gate_officer' | 'hub_officer' | 'tenant' | 'runner' | 'parent' | 'buyer' | 'guest';

export interface RoleThemeConfig {
    key: RoleThemeKey;
    badgeLabel: string;
    shortTag: string;
    accentStripeGradient: string;
    heroGradient: string;
    heroTextClass: string;
    heroShadowClass: string;
    heroBadgeClass: string;
    heroSubtextClass: string;
    heroAccentTextClass: string;
    heroSecondaryTextClass: string;
    pillBgClass: string;
    pillIconClass: string;
    badgeClass: string;
    desktopBorderAccentClass: string;
    desktopIconBoxClass: string;
    desktopEyebrowClass: string;
    bottomNavActiveTextClass: string;
    bottomNavActivePillClass: string;
    avatarFallbackClass: string;
    publicGlowTopClass: string;
    publicGlowLeftStyle: string;
    publicGlowRightStyle: string;
    publicBrandTitleClass: string;
    publicNavActiveClass: string;
    publicMobileNavActivePillClass: string;
    publicMobileNavActiveIconClass: string;
    publicHeaderBtnClass: string;
    publicSoftBannerClass: string;
    publicSoftTextClass: string;
    heroPastelBgClass: string;
    heroPastelHeaderClass: string;
    heroPastelBorderClass: string;
    themeColorHex: string;
    progressHex: string;
}

export const ROLE_THEMES: Record<RoleThemeKey, RoleThemeConfig> = {
    super_admin: {
        key: 'super_admin',
        badgeLabel: 'Super Admin',
        shortTag: 'SUPER ADMIN',
        accentStripeGradient: 'from-indigo-600 via-violet-500 to-amber-400',
        heroGradient: 'from-[#1E1B4B] via-[#312E81] to-[#4338CA]',
        heroTextClass: 'text-white',
        heroShadowClass: 'shadow-indigo-900/25',
        heroBadgeClass: 'bg-white/15 text-amber-300 ring-1 ring-amber-300/30',
        heroSubtextClass: 'text-indigo-100/85',
        heroAccentTextClass: 'text-amber-300',
        heroSecondaryTextClass: 'text-indigo-200',
        pillBgClass: 'bg-[#312E81] text-white hover:bg-[#1E1B4B]',
        pillIconClass: 'text-amber-300',
        badgeClass: 'bg-indigo-500/15 text-indigo-700 ring-1 ring-indigo-500/30 dark:bg-indigo-400/20 dark:text-indigo-200',
        desktopBorderAccentClass: 'border-t-[3px] border-t-indigo-600 dark:border-t-indigo-400',
        desktopIconBoxClass: 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300',
        desktopEyebrowClass: 'text-indigo-700 dark:text-indigo-300',
        bottomNavActiveTextClass: 'text-indigo-700 dark:text-indigo-300',
        bottomNavActivePillClass: 'bg-indigo-100 dark:bg-indigo-500/25',
        avatarFallbackClass: 'bg-indigo-500/20 text-indigo-700 dark:text-indigo-300',
        publicGlowTopClass: 'from-[#EEF0FE] via-[#F7F6FF]/85 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(99,102,241,0.16),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(245,158,11,0.12),transparent_75%)]',
        publicBrandTitleClass: 'text-indigo-900',
        publicNavActiveClass: 'text-indigo-700 after:bg-indigo-700',
        publicMobileNavActivePillClass: 'bg-indigo-100 text-indigo-700',
        publicMobileNavActiveIconClass: 'fill-indigo-500/20 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#312E81] text-white hover:bg-[#1E1B4B]',
        publicSoftBannerClass: 'border-indigo-200 bg-indigo-50/90',
        publicSoftTextClass: 'text-indigo-700',
        heroPastelBgClass: 'border-b border-[#C7D2FE]/70 bg-[#EEF0FE]',
        heroPastelHeaderClass: 'border-[#C7D2FE]/70 bg-[#EEF0FE]',
        heroPastelBorderClass: 'border-[#C7D2FE]',
        themeColorHex: '#EEF0FE',
        progressHex: '#4338CA',
    },
    admin: {
        key: 'admin',
        badgeLabel: 'Admin Panitia',
        shortTag: 'ADMIN PANITIA',
        accentStripeGradient: 'from-[#064E3B] via-[#007B69] to-[#F2C24E]',
        heroGradient: 'from-[#064E3B] via-[#045E48] to-[#007B69]',
        heroTextClass: 'text-white',
        heroShadowClass: 'shadow-[#007B69]/20',
        heroBadgeClass: 'bg-white/15 text-[#F2C24E]',
        heroSubtextClass: 'text-emerald-100/85',
        heroAccentTextClass: 'text-[#F2C24E]',
        heroSecondaryTextClass: 'text-emerald-200',
        pillBgClass: 'bg-[#064E3B] text-white hover:bg-[#053D2F]',
        pillIconClass: 'text-[#F2C24E]',
        badgeClass: 'bg-emerald-500/15 text-emerald-800 ring-1 ring-emerald-500/30 dark:bg-emerald-400/20 dark:text-emerald-200',
        desktopBorderAccentClass: 'border-t-[3px] border-t-[#007B69] dark:border-t-emerald-400',
        desktopIconBoxClass: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
        desktopEyebrowClass: 'text-[#9A6E14] dark:text-[#F2C24E]',
        bottomNavActiveTextClass: 'text-[#007B69] dark:text-emerald-300',
        bottomNavActivePillClass: 'bg-[#E6F4F1] dark:bg-emerald-500/20',
        avatarFallbackClass: 'bg-[#F2C24E]/20 text-[#9A6E14] dark:text-[#F2C24E]',
        publicGlowTopClass: 'from-[#EAF5F2] via-[#FBF7EE]/85 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(212,160,36,0.15),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(0,123,105,0.09),transparent_75%)]',
        publicBrandTitleClass: 'text-[#005E50]',
        publicNavActiveClass: 'text-[#007B69] after:bg-[#007B69]',
        publicMobileNavActivePillClass: 'bg-[#E6F4F1] text-[#007B69]',
        publicMobileNavActiveIconClass: 'fill-[#007B69]/20 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#007B69] text-white hover:bg-[#006153]',
        publicSoftBannerClass: 'border-[#007B69]/30 bg-[#EBF6F3]',
        publicSoftTextClass: 'text-[#007B69]',
        heroPastelBgClass: 'border-b border-[#BFE8DC]/70 bg-[#E9F6F2]',
        heroPastelHeaderClass: 'border-[#BFE8DC]/70 bg-[#E9F6F2]',
        heroPastelBorderClass: 'border-[#BFE8DC]',
        themeColorHex: '#E9F6F2',
        progressHex: '#007B69',
    },
    gate_officer: {
        key: 'gate_officer',
        badgeLabel: 'Petugas Gate',
        shortTag: 'GATE & CHECK-IN',
        accentStripeGradient: 'from-sky-700 via-sky-500 to-cyan-400',
        heroGradient: 'from-[#0C4A6E] via-[#0369A1] to-[#0284C7]',
        heroTextClass: 'text-white',
        heroShadowClass: 'shadow-sky-700/25',
        heroBadgeClass: 'bg-white/15 text-sky-100 ring-1 ring-white/25',
        heroSubtextClass: 'text-sky-100/85',
        heroAccentTextClass: 'text-[#FDE047]',
        heroSecondaryTextClass: 'text-sky-200',
        pillBgClass: 'bg-[#0369A1] text-white hover:bg-[#075985]',
        pillIconClass: 'text-sky-200',
        badgeClass: 'bg-sky-500/15 text-sky-800 ring-1 ring-sky-500/30 dark:bg-sky-400/20 dark:text-sky-200',
        desktopBorderAccentClass: 'border-t-[3px] border-t-sky-600 dark:border-t-sky-400',
        desktopIconBoxClass: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
        desktopEyebrowClass: 'text-sky-700 dark:text-sky-300',
        bottomNavActiveTextClass: 'text-sky-700 dark:text-sky-300',
        bottomNavActivePillClass: 'bg-sky-100 dark:bg-sky-500/25',
        avatarFallbackClass: 'bg-sky-500/20 text-sky-700 dark:text-sky-300',
        publicGlowTopClass: 'from-[#E6F4FD] via-[#F2F9FF]/85 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(2,132,199,0.16),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(56,189,248,0.12),transparent_75%)]',
        publicBrandTitleClass: 'text-sky-900',
        publicNavActiveClass: 'text-sky-700 after:bg-sky-600',
        publicMobileNavActivePillClass: 'bg-sky-100 text-sky-700',
        publicMobileNavActiveIconClass: 'fill-sky-500/20 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#0284C7] text-white hover:bg-[#0369A1]',
        publicSoftBannerClass: 'border-sky-200 bg-sky-50/90',
        publicSoftTextClass: 'text-sky-700',
        heroPastelBgClass: 'border-b border-[#BAE0FC]/70 bg-[#E6F4FE]',
        heroPastelHeaderClass: 'border-[#BAE0FC]/70 bg-[#E6F4FE]',
        heroPastelBorderClass: 'border-[#BAE0FC]',
        themeColorHex: '#E6F4FE',
        progressHex: '#0284C7',
    },
    hub_officer: {
        key: 'hub_officer',
        badgeLabel: 'Petugas Hub',
        shortTag: 'HUB BAZAR',
        accentStripeGradient: 'from-violet-700 via-purple-600 to-fuchsia-400',
        heroGradient: 'from-[#4C1D95] via-[#6D28D9] to-[#7C3AED]',
        heroTextClass: 'text-white',
        heroShadowClass: 'shadow-violet-700/25',
        heroBadgeClass: 'bg-white/15 text-violet-100 ring-1 ring-white/25',
        heroSubtextClass: 'text-violet-100/85',
        heroAccentTextClass: 'text-[#FDE047]',
        heroSecondaryTextClass: 'text-violet-200',
        pillBgClass: 'bg-[#6D28D9] text-white hover:bg-[#5B21B6]',
        pillIconClass: 'text-violet-200',
        badgeClass: 'bg-violet-500/15 text-violet-800 ring-1 ring-violet-500/30 dark:bg-violet-400/20 dark:text-violet-200',
        desktopBorderAccentClass: 'border-t-[3px] border-t-violet-600 dark:border-t-violet-400',
        desktopIconBoxClass: 'bg-violet-500/15 text-violet-700 dark:text-violet-300',
        desktopEyebrowClass: 'text-violet-700 dark:text-violet-300',
        bottomNavActiveTextClass: 'text-violet-700 dark:text-violet-300',
        bottomNavActivePillClass: 'bg-violet-100 dark:bg-violet-500/25',
        avatarFallbackClass: 'bg-violet-500/20 text-violet-700 dark:text-violet-300',
        publicGlowTopClass: 'from-[#F1ECFE] via-[#F9F6FF]/85 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(124,58,237,0.16),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(192,132,252,0.12),transparent_75%)]',
        publicBrandTitleClass: 'text-violet-900',
        publicNavActiveClass: 'text-violet-700 after:bg-violet-600',
        publicMobileNavActivePillClass: 'bg-violet-100 text-violet-700',
        publicMobileNavActiveIconClass: 'fill-violet-500/20 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#7C3AED] text-white hover:bg-[#6D28D9]',
        publicSoftBannerClass: 'border-violet-200 bg-violet-50/90',
        publicSoftTextClass: 'text-violet-700',
        heroPastelBgClass: 'border-b border-[#DDD6FE]/70 bg-[#F2ECFE]',
        heroPastelHeaderClass: 'border-[#DDD6FE]/70 bg-[#F2ECFE]',
        heroPastelBorderClass: 'border-[#DDD6FE]',
        themeColorHex: '#F2ECFE',
        progressHex: '#7C3AED',
    },
    tenant: {
        key: 'tenant',
        badgeLabel: 'Tenant F&B',
        shortTag: 'KASIR TENANT',
        accentStripeGradient: 'from-rose-700 via-rose-500 to-amber-400',
        heroGradient: 'from-[#881337] via-[#BE123C] to-[#E11D48]',
        heroTextClass: 'text-white',
        heroShadowClass: 'shadow-rose-700/25',
        heroBadgeClass: 'bg-white/15 text-amber-200 ring-1 ring-white/25',
        heroSubtextClass: 'text-rose-100/85',
        heroAccentTextClass: 'text-amber-200',
        heroSecondaryTextClass: 'text-rose-100',
        pillBgClass: 'bg-[#BE123C] text-white hover:bg-[#9F1239]',
        pillIconClass: 'text-rose-100',
        badgeClass: 'bg-rose-500/15 text-rose-800 ring-1 ring-rose-500/30 dark:bg-rose-400/20 dark:text-rose-200',
        desktopBorderAccentClass: 'border-t-[3px] border-t-rose-600 dark:border-t-rose-400',
        desktopIconBoxClass: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
        desktopEyebrowClass: 'text-rose-700 dark:text-rose-300',
        bottomNavActiveTextClass: 'text-rose-700 dark:text-rose-300',
        bottomNavActivePillClass: 'bg-rose-100 dark:bg-rose-500/25',
        avatarFallbackClass: 'bg-rose-500/20 text-rose-700 dark:text-rose-300',
        publicGlowTopClass: 'from-[#FDECEF] via-[#FFF5F7]/85 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(225,29,72,0.14),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(251,191,36,0.12),transparent_75%)]',
        publicBrandTitleClass: 'text-rose-900',
        publicNavActiveClass: 'text-rose-700 after:bg-rose-600',
        publicMobileNavActivePillClass: 'bg-rose-100 text-rose-700',
        publicMobileNavActiveIconClass: 'fill-rose-500/20 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#BE123C] text-white hover:bg-[#9F1239]',
        publicSoftBannerClass: 'border-rose-200 bg-rose-50/90',
        publicSoftTextClass: 'text-rose-700',
        heroPastelBgClass: 'border-b border-[#FECDD3]/70 bg-[#FDECEF]',
        heroPastelHeaderClass: 'border-[#FECDD3]/70 bg-[#FDECEF]',
        heroPastelBorderClass: 'border-[#FECDD3]',
        themeColorHex: '#FDECEF',
        progressHex: '#BE123C',
    },
    runner: {
        key: 'runner',
        badgeLabel: 'Runner / Kurir',
        shortTag: 'RUNNER KURIR',
        accentStripeGradient: 'from-orange-700 via-orange-500 to-amber-400',
        heroGradient: 'from-[#9A3412] via-[#C2410C] to-[#EA580C]',
        heroTextClass: 'text-white',
        heroShadowClass: 'shadow-orange-700/25',
        heroBadgeClass: 'bg-white/15 text-amber-200 ring-1 ring-white/25',
        heroSubtextClass: 'text-orange-100/85',
        heroAccentTextClass: 'text-amber-200',
        heroSecondaryTextClass: 'text-orange-100',
        pillBgClass: 'bg-[#C2410C] text-white hover:bg-[#9A3412]',
        pillIconClass: 'text-amber-200',
        badgeClass: 'bg-orange-500/15 text-orange-800 ring-1 ring-orange-500/30 dark:bg-orange-400/20 dark:text-orange-200',
        desktopBorderAccentClass: 'border-t-[3px] border-t-orange-600 dark:border-t-orange-400',
        desktopIconBoxClass: 'bg-orange-500/15 text-orange-700 dark:text-orange-300',
        desktopEyebrowClass: 'text-orange-700 dark:text-orange-300',
        bottomNavActiveTextClass: 'text-orange-700 dark:text-orange-300',
        bottomNavActivePillClass: 'bg-orange-100 dark:bg-orange-500/25',
        avatarFallbackClass: 'bg-orange-500/20 text-orange-700 dark:text-orange-300',
        publicGlowTopClass: 'from-[#FFF1E6] via-[#FFF8F2]/85 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(234,88,12,0.16),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(251,146,60,0.12),transparent_75%)]',
        publicBrandTitleClass: 'text-orange-900',
        publicNavActiveClass: 'text-orange-700 after:bg-orange-600',
        publicMobileNavActivePillClass: 'bg-orange-100 text-orange-700',
        publicMobileNavActiveIconClass: 'fill-orange-500/20 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#EA580C] text-white hover:bg-[#C2410C]',
        publicSoftBannerClass: 'border-orange-200 bg-orange-50/90',
        publicSoftTextClass: 'text-orange-700',
        heroPastelBgClass: 'border-b border-[#FED7AA]/70 bg-[#FFF1E6]',
        heroPastelHeaderClass: 'border-[#FED7AA]/70 bg-[#FFF1E6]',
        heroPastelBorderClass: 'border-[#FED7AA]',
        themeColorHex: '#FFF1E6',
        progressHex: '#EA580C',
    },
    parent: {
        key: 'parent',
        badgeLabel: 'Wali Murid SAANS',
        shortTag: 'WALI MURID',
        accentStripeGradient: 'from-[#FBF0CE] via-[#F47B25] to-[#D96B27]',
        heroGradient: 'from-[#FFF6DC] via-[#FBF0CE] to-[#F7E3AC]',
        heroTextClass: 'text-[#1E242B]',
        heroShadowClass: 'shadow-[#D96B27]/10',
        heroBadgeClass: 'bg-white/95 text-[#9A4E16] ring-1 ring-[#F47B25]/20',
        heroSubtextClass: 'text-[#5A5344]',
        heroAccentTextClass: 'text-[#D96B27]',
        heroSecondaryTextClass: 'text-[#5F6B7A]',
        pillBgClass: 'bg-[#F47B25] text-white hover:bg-[#E06A18]',
        pillIconClass: 'text-white',
        badgeClass: 'bg-[#FFF7EF] text-[#9A4E16] ring-1 ring-[#F47B25]/25',
        desktopBorderAccentClass: 'border-t-[3px] border-t-[#F47B25]',
        desktopIconBoxClass: 'bg-[#FFF7EF] text-[#D96B27]',
        desktopEyebrowClass: 'text-[#9A4E16]',
        bottomNavActiveTextClass: 'text-[#D96B27]',
        bottomNavActivePillClass: 'bg-[#FFEFE4]',
        avatarFallbackClass: 'bg-[#FFEFE4] text-[#D96B27]',
        publicGlowTopClass: 'from-[#FBF0CE]/55 via-[#FFF9EC]/80 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(244,123,37,0.12),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(251,240,206,0.45),transparent_75%)]',
        publicBrandTitleClass: 'text-[#1E242B]',
        publicNavActiveClass: 'text-[#D96B27] after:bg-[#D96B27]',
        publicMobileNavActivePillClass: 'bg-[#FFEFE4] text-[#D96B27]',
        publicMobileNavActiveIconClass: 'fill-[#F59256]/25 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#F47B25] text-white hover:bg-[#E06A18]',
        publicSoftBannerClass: 'border-[#F47B25]/25 bg-[#FFF7EF]',
        publicSoftTextClass: 'text-[#D96B27]',
        heroPastelBgClass: 'border-b border-[#EEDFB4]/70 bg-[#FBF0CE]',
        heroPastelHeaderClass: 'border-[#EEDFB4]/70 bg-[#FBF0CE]',
        heroPastelBorderClass: 'border-[#EEDFB4]',
        themeColorHex: '#FBF0CE',
        progressHex: '#F47B25',
    },
    buyer: {
        key: 'buyer',
        badgeLabel: 'Pengunjung Umum',
        shortTag: 'PENGUNJUNG',
        accentStripeGradient: 'from-[#FBF0CE] via-[#F47B25] to-[#D96B27]',
        heroGradient: 'from-[#FFF6DC] via-[#FBF0CE] to-[#F7E3AC]',
        heroTextClass: 'text-[#1E242B]',
        heroShadowClass: 'shadow-[#D96B27]/10',
        heroBadgeClass: 'bg-white/95 text-[#9A4E16] ring-1 ring-[#F47B25]/20',
        heroSubtextClass: 'text-[#5A5344]',
        heroAccentTextClass: 'text-[#D96B27]',
        heroSecondaryTextClass: 'text-[#5F6B7A]',
        pillBgClass: 'bg-[#F47B25] text-white hover:bg-[#E06A18]',
        pillIconClass: 'text-white',
        badgeClass: 'bg-[#FFF7EF] text-[#9A4E16] ring-1 ring-[#F47B25]/25',
        desktopBorderAccentClass: 'border-t-[3px] border-t-[#F47B25]',
        desktopIconBoxClass: 'bg-[#FFF7EF] text-[#D96B27]',
        desktopEyebrowClass: 'text-[#9A4E16]',
        bottomNavActiveTextClass: 'text-[#D96B27]',
        bottomNavActivePillClass: 'bg-[#FFEFE4]',
        avatarFallbackClass: 'bg-[#FFEFE4] text-[#D96B27]',
        publicGlowTopClass: 'from-[#FBF0CE]/55 via-[#FFF9EC]/80 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(244,123,37,0.12),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(251,240,206,0.45),transparent_75%)]',
        publicBrandTitleClass: 'text-[#1E242B]',
        publicNavActiveClass: 'text-[#D96B27] after:bg-[#D96B27]',
        publicMobileNavActivePillClass: 'bg-[#FFEFE4] text-[#D96B27]',
        publicMobileNavActiveIconClass: 'fill-[#F59256]/25 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#F47B25] text-white hover:bg-[#E06A18]',
        publicSoftBannerClass: 'border-[#F47B25]/25 bg-[#FFF7EF]',
        publicSoftTextClass: 'text-[#D96B27]',
        heroPastelBgClass: 'border-b border-[#EEDFB4]/70 bg-[#FBF0CE]',
        heroPastelHeaderClass: 'border-[#EEDFB4]/70 bg-[#FBF0CE]',
        heroPastelBorderClass: 'border-[#EEDFB4]',
        themeColorHex: '#FBF0CE',
        progressHex: '#F47B25',
    },
    guest: {
        key: 'guest',
        badgeLabel: 'GALAKSI 2027',
        shortTag: 'Panel SAANS',
        accentStripeGradient: 'from-[#FBF0CE] via-[#F47B25] to-[#D96B27]',
        heroGradient: 'from-[#FFF6DC] via-[#FBF0CE] to-[#F7E3AC]',
        heroTextClass: 'text-[#1E242B]',
        heroShadowClass: 'shadow-[#D96B27]/10',
        heroBadgeClass: 'bg-white/95 text-[#9A4E16] ring-1 ring-[#F47B25]/20',
        heroSubtextClass: 'text-[#5A5344]',
        heroAccentTextClass: 'text-[#D96B27]',
        heroSecondaryTextClass: 'text-[#5F6B7A]',
        pillBgClass: 'bg-[#F47B25] text-white hover:bg-[#E06A18]',
        pillIconClass: 'text-white',
        badgeClass: 'bg-[#FFF7EF] text-[#9A4E16] ring-1 ring-[#F47B25]/25',
        desktopBorderAccentClass: 'border-t-[3px] border-t-[#F47B25]',
        desktopIconBoxClass: 'bg-[#FFF7EF] text-[#D96B27]',
        desktopEyebrowClass: 'text-[#9A4E16]',
        bottomNavActiveTextClass: 'text-[#D96B27]',
        bottomNavActivePillClass: 'bg-[#FFEFE4]',
        avatarFallbackClass: 'bg-[#FFEFE4] text-[#D96B27]',
        publicGlowTopClass: 'from-[#FBF0CE]/55 via-[#FFF9EC]/80 to-white',
        publicGlowLeftStyle: 'bg-[radial-gradient(closest-side,rgba(244,123,37,0.12),transparent_75%)]',
        publicGlowRightStyle: 'bg-[radial-gradient(closest-side,rgba(251,240,206,0.45),transparent_75%)]',
        publicBrandTitleClass: 'text-[#1E242B]',
        publicNavActiveClass: 'text-[#D96B27] after:bg-[#D96B27]',
        publicMobileNavActivePillClass: 'bg-[#FFEFE4] text-[#D96B27]',
        publicMobileNavActiveIconClass: 'fill-[#F59256]/25 stroke-[2.2]',
        publicHeaderBtnClass: 'bg-[#F47B25] text-white hover:bg-[#E06A18]',
        publicSoftBannerClass: 'border-[#F47B25]/25 bg-[#FFF7EF]',
        publicSoftTextClass: 'text-[#D96B27]',
        heroPastelBgClass: 'border-b border-[#EEDFB4]/70 bg-[#FBF0CE]',
        heroPastelHeaderClass: 'border-[#EEDFB4]/70 bg-[#FBF0CE]',
        heroPastelBorderClass: 'border-[#EEDFB4]',
        themeColorHex: '#FBF0CE',
        progressHex: '#F47B25',
    },
};

export function resolveRoleThemeKey(pageProps: Record<string, unknown> | undefined): RoleThemeKey {
    const auth = (pageProps?.auth ?? {}) as {
        user?: { role?: string } | null;
        parentFamily?: unknown;
        buyer?: unknown;
    };

    const userRole = auth.user?.role;
    if (
        userRole === 'super_admin' ||
        userRole === 'admin' ||
        userRole === 'gate_officer' ||
        userRole === 'hub_officer' ||
        userRole === 'tenant' ||
        userRole === 'runner'
    ) {
        return userRole;
    }

    if (auth.parentFamily || pageProps?.linkedFamily || pageProps?.family) {
        return 'parent';
    }

    if (userRole === 'buyer' || auth.buyer || pageProps?.buyer) {
        return 'buyer';
    }

    return 'guest';
}

export function syncDocumentThemeColor(color: string): void {
    if (typeof document === 'undefined' || !document.head) return;
    const isDark = document.documentElement.classList.contains('dark');
    const resolved = isDark ? '#0b0e14' : color;
    const metas = Array.from(document.querySelectorAll<HTMLMetaElement>('meta[name="theme-color"]'));
    if (metas.length > 0) {
        const primary = metas[0];
        if (primary.getAttribute('content') !== resolved) {
            primary.setAttribute('content', resolved);
        }
        metas.slice(1).forEach((node) => node.remove());
    } else {
        const meta = document.createElement('meta');
        meta.name = 'theme-color';
        meta.content = resolved;
        document.head.appendChild(meta);
    }
    document.documentElement.style.backgroundColor = resolved;
}

export function resolveBackofficeRouteTheme(roleKey: RoleThemeKey, pathname: string): RoleThemeConfig {
    if (pathname.startsWith('/gate')) return ROLE_THEMES.gate_officer;
    if (pathname.startsWith('/hub')) return ROLE_THEMES.hub_officer;
    if (pathname.startsWith('/tenant')) return ROLE_THEMES.tenant;
    if (pathname.startsWith('/runner')) return ROLE_THEMES.runner;
    return ROLE_THEMES[roleKey];
}

export function applyRoleThemeToDocument(pageProps: Record<string, unknown> | undefined): RoleThemeKey {
    const key = resolveRoleThemeKey(pageProps);
    if (typeof document !== 'undefined') {
        document.documentElement.dataset.roleTheme = key;
        const pathname = typeof window !== 'undefined' ? window.location.pathname : '';
        if (
            pathname.startsWith('/gate') ||
            pathname.startsWith('/hub') ||
            pathname.startsWith('/tenant') ||
            pathname.startsWith('/runner') ||
            pathname.startsWith('/admin') ||
            pathname.startsWith('/dashboard')
        ) {
            syncDocumentThemeColor(resolveBackofficeRouteTheme(key, pathname).themeColorHex);
        }
    }
    return key;
}

export function useRoleTheme() {
    const page = usePage();
    const roleThemeKey = computed<RoleThemeKey>(() => resolveRoleThemeKey(page.props as Record<string, unknown>));
    const roleTheme = computed<RoleThemeConfig>(() => ROLE_THEMES[roleThemeKey.value]);

    return {
        roleThemeKey,
        roleTheme,
    };
}
