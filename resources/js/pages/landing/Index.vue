<script setup lang="ts">
import PwaInstallCard from '@/components/PwaInstallCard.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Camera,
    ChevronRight,
    Clock,
    Crown,
    MapPin,
    QrCode,
    Ticket,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface TierItem {
    id: number;
    code: string;
    name: string;
    level: number;
    pricing_type: 'fixed' | 'donation';
    price: number;
    kk_upgrade_price: number;
    public_price: number;
    min_price: number;
    quota: number;
    available_quota: number;
    wristband_color: string | null;
    benefits: string[];
    is_public_purchasable: boolean;
    default_hub: string | null;
}

interface HubItem {
    id: number;
    code: string;
    name: string;
    zone_note: string | null;
}

interface MenuPreviewItem {
    id: number;
    name: string;
    price: number;
    description?: string | null;
    image?: string;
    note?: string;
}

interface TenantPreview {
    id: number;
    name: string;
    category: string | null;
    booth_number: string | null;
    description: string | null;
    is_open: boolean;
    menu_preview: MenuPreviewItem[];
}

interface SponsorItem {
    id?: number;
    name: string;
    tier_type?: string;
    role_label?: string | null;
    image_path: string;
    website_url?: string | null;
}

interface PromoCardItem {
    slug?: string;
    badge?: string;
    title: string;
    subtitle: string;
    detail?: string;
    cta_label?: string;
    cta_href?: string;
    href: string;
    image: string;
    is_active?: boolean;
    show_on_home?: boolean;
}

interface CmsContent {
    organizer_name?: string;
    open_gate_label?: string;
    event_date_label?: string;
    parent_dialog_title?: string;
    parent_dialog_body?: string;
    parent_dialog_button?: string;
    promo_cards?: PromoCardItem[];
    rundown_items?: Array<{ time: string; title: string; desc: string; is_active?: boolean }>;
    venue_guides?: Array<{ key: string; title: string; desc: string; badgeClass: string; is_active?: boolean }>;
    public_visibility?: {
        disabled_behavior?: 'redirect_home' | 'coming_soon';
        pages?: Record<string, boolean>;
        home_sections?: Record<string, boolean>;
    };
    tier_notes?: Record<string, string>;
    bazar_eyebrow?: string;
    bazar_heading?: string;
    bazar_subheading?: string;
    bazar_zones?: Array<{ code: string; title: string; booths: string; dotClass?: string }>;
}

interface Props {
    event?: {
        id: number;
        name: string;
        tagline: string | null;
        start_at?: string | null;
        venue_name?: string | null;
    };
    tiers?: TierItem[];
    vvipStats?: {
        available: number;
        total: number;
    };
    hubs?: HubItem[];
    tenants?: TenantPreview[];
    sponsors?: {
        main?: SponsorItem[];
        partner?: SponsorItem[];
    };
    cms?: CmsContent;
}

const props = defineProps<Partial<Props>>();

const defaultEvent = {
    name: 'GALAKSI 2027',
    tagline: 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
    start_at: '2027-01-16T08:00:00+07:00',
    venue_name: 'Graha Cakrawala UM',
};

const staticEvent = computed(() => ({
    name: props.event?.name || defaultEvent.name,
    tagline: props.event?.tagline || defaultEvent.tagline,
    start_at: props.event?.start_at || defaultEvent.start_at,
    venue_name: props.event?.venue_name || defaultEvent.venue_name,
}));

const staticVvipStats = computed(() => ({
    available: props.vvipStats?.available ?? 104,
    total: props.vvipStats?.total ?? 104,
}));

const fallbackTiers: TierItem[] = [
    {
        id: 1,
        code: 'FESTIVAL',
        name: 'Festival',
        level: 1,
        pricing_type: 'fixed',
        price: 50000,
        kk_upgrade_price: 0,
        public_price: 50000,
        min_price: 0,
        quota: 600,
        available_quota: 597,
        wristband_color: 'emerald',
        benefits: [],
        is_public_purchasable: true,
        default_hub: 'Hub Plaza Utama',
    },
    {
        id: 2,
        code: 'VIP2',
        name: 'VIP 2',
        level: 2,
        pricing_type: 'fixed',
        price: 100000,
        kk_upgrade_price: 75000,
        public_price: 100000,
        min_price: 100000,
        quota: 200,
        available_quota: 198,
        wristband_color: 'sky',
        benefits: [],
        is_public_purchasable: true,
        default_hub: 'Hub Sayap Barat VIP',
    },
    {
        id: 3,
        code: 'VIP1',
        name: 'VIP 1',
        level: 3,
        pricing_type: 'fixed',
        price: 125000,
        kk_upgrade_price: 100000,
        public_price: 125000,
        min_price: 125000,
        quota: 200,
        available_quota: 200,
        wristband_color: 'violet',
        benefits: [],
        is_public_purchasable: true,
        default_hub: 'Hub Sayap Barat VIP',
    },
    {
        id: 4,
        code: 'VVIP',
        name: 'VVIP',
        level: 4,
        pricing_type: 'donation',
        price: 1000000,
        kk_upgrade_price: 1000000,
        public_price: 1000000,
        min_price: 1000000,
        quota: 104,
        available_quota: 104,
        wristband_color: 'amber',
        benefits: [],
        is_public_purchasable: false,
        default_hub: 'Hub Lounge VVIP',
    },
];

const tiersList = computed<TierItem[]>(() => (props.tiers && props.tiers.length > 0 ? props.tiers : fallbackTiers));

const fallbackHub: HubItem = {
    id: 1,
    code: 'HUB-UTAMA',
    name: 'Hub Bazar Utama',
    zone_note: 'Lobby Selatan Graha Cakrawala',
};

const singleHub = computed<HubItem>(() => {
    if (!props.hubs || props.hubs.length === 0) return fallbackHub;
    return props.hubs.find((h) => h.code === 'HUB-UTAMA' || h.code === 'HUB-PLAZA') ?? props.hubs[props.hubs.length - 1] ?? fallbackHub;
});

const fallbackTenants: TenantPreview[] = [
    {
        id: 1,
        name: 'Kopi & Matcha Bintang',
        category: 'Minuman & Pastry',
        booth_number: 'Booth A-01',
        description: null,
        is_open: true,
        menu_preview: [
            {
                id: 1,
                name: 'Es Kopi Susu Galaksi',
                price: 22000,
                image: '/images/galaksi/menu-kopi-susu.jpg',
                note: 'Gula aren · Dingin',
            },
            {
                id: 2,
                name: 'Croissant Cokelat',
                price: 25000,
                image: '/images/galaksi/menu-croissant.jpg',
                note: 'Hangat · Renyah',
            },
        ],
    },
    {
        id: 2,
        name: 'Dapur Bakmie Nusantara',
        category: 'Makanan Berat',
        booth_number: 'Booth B-04',
        description: null,
        is_open: true,
        menu_preview: [
            {
                id: 3,
                name: 'Rice Bowl Chicken Teriyaki',
                price: 35000,
                image: '/images/galaksi/menu-ricebowl.jpg',
                note: 'Porsi lengkap · Favorit',
            },
            {
                id: 4,
                name: 'Dimsum Ayam Udang (4 pcs)',
                price: 28000,
                image: '/images/galaksi/menu-dimsum.jpg',
                note: 'Kukus hangat · Saus spesial',
            },
        ],
    },
    {
        id: 3,
        name: 'Kantin Jajanan Anak Saleh',
        category: 'Dessert & Camilan',
        booth_number: 'Booth C-02',
        description: null,
        is_open: true,
        menu_preview: [
            {
                id: 5,
                name: 'Es Buah Segar Nusantara',
                price: 18000,
                image: '/images/galaksi/menu-es-buah.jpg',
                note: 'Buah segar · Susu creamy',
            },
            {
                id: 6,
                name: 'Kue Lumpur & Risoles',
                price: 15000,
                image: '/images/galaksi/menu-kue-risoles.jpg',
                note: 'Jajanan hangat keluarga',
            },
        ],
    },
];

const tenantsList = computed<TenantPreview[]>(() => (props.tenants && props.tenants.length > 0 ? props.tenants.slice(0, 3) : fallbackTenants));

function menuPhoto(menu: MenuPreviewItem, tenantName: string): string {
    if (menu.image) return menu.image;
    const lower = menu.name.toLowerCase();
    if (lower.includes('kopi') || lower.includes('latte') || lower.includes('matcha')) return '/images/galaksi/menu-kopi-susu.jpg';
    if (lower.includes('croissant') || lower.includes('pastry') || lower.includes('roti')) return '/images/galaksi/menu-croissant.jpg';
    if (lower.includes('rice') || lower.includes('teriyaki') || lower.includes('bakmie') || lower.includes('nasi'))
        return '/images/galaksi/menu-ricebowl.jpg';
    if (lower.includes('dimsum') || lower.includes('siomay')) return '/images/galaksi/menu-dimsum.jpg';
    if (lower.includes('buah') || lower.includes('jus') || lower.includes('es ')) return '/images/galaksi/menu-es-buah.jpg';
    if (lower.includes('risol') || lower.includes('kue') || lower.includes('lumpur') || lower.includes('snack'))
        return '/images/galaksi/menu-kue-risoles.jpg';
    return tenantPhoto(tenantName);
}

const nowTick = ref(Date.now());
let timerHandle: number | null = null;

onMounted(() => {
    timerHandle = window.setInterval(() => {
        nowTick.value = Date.now();
    }, 60000);
});

onBeforeUnmount(() => {
    if (timerHandle) window.clearInterval(timerHandle);
});

const greetingText = computed(() => {
    const hour = new Date(nowTick.value).getHours();
    const base = hour < 11 ? 'Selamat pagi' : hour < 15 ? 'Selamat siang' : hour < 18 ? 'Selamat sore' : 'Selamat malam';
    const rawName = authUser.value?.name || authParentFamily.value?.parent_name || authBuyer.value?.name || '';
    const firstName = rawName.trim().split(/\s+/)[0];
    if (firstName) {
        return `${base}, ${firstName}`;
    }
    return `${base} di GALAKSI`;
});

const shortVenueName = computed(() => {
    const raw = staticEvent.value.venue_name || 'Graha Cakrawala UM';
    if (raw.includes('Graha Cakrawala')) return 'Graha Cakrawala UM';
    return raw.split(',')[0].trim();
});

const daysUntilEvent = computed(() => {
    const diff = new Date(staticEvent.value.start_at).getTime() - nowTick.value;
    if (diff <= 0) return 0;
    return Math.ceil(diff / 86400000);
});

function formatCompactPrice(amount: number): string {
    if (amount >= 1000000) return `Rp${(amount / 1000000).toFixed(amount % 1000000 === 0 ? 0 : 1)}jt`;
    if (amount >= 1000) return `Rp${Math.round(amount / 1000)}rb`;
    return formatRupiah(amount);
}

function tierHref(code: string): string {
    switch (code) {
        case 'FESTIVAL':
            return '/e-ticket?tier=FESTIVAL';
        case 'VIP2':
            return '/e-ticket?tier=VIP2';
        case 'VIP1':
            return '/e-ticket?tier=VIP1';
        default:
            return '/e-ticket?tier=VVIP';
    }
}

function tierDisplayName(tier: TierItem): string {
    if (tier.code === 'VIP2') return 'VIP 2';
    if (tier.code === 'VIP1') return 'VIP 1';
    if (tier.code === 'VVIP') return 'Kursi VVIP';
    return tier.name;
}

function tierPillClass(tier: TierItem): string {
    if (tier.code === 'VVIP' || tier.pricing_type === 'donation') {
        return 'bg-[#FBE5E5] text-[#A23535]';
    }
    if (tier.quota > 0 && tier.available_quota / tier.quota <= 0.25) {
        return 'bg-[#FBE5E5] text-[#A23535]';
    }
    if (tier.code === 'VIP1') {
        return 'bg-[#FFF0DF] text-[#9A4E16]';
    }
    return 'bg-[#DCF4DD] text-[#236B2F]';
}

function tierPillText(tier: TierItem): string {
    if (tier.code === 'VVIP' || tier.pricing_type === 'donation') {
        return `${staticVvipStats.value.available} sisa • Wali Murid`;
    }
    const price = tier.code === 'FESTIVAL' ? (tier.public_price > 0 ? tier.public_price : 50000) : tier.public_price;
    return `${tier.available_quota} sisa • ${formatCompactPrice(price)}`;
}

function tierIconColor(code: string): string {
    switch (code) {
        case 'VIP2':
            return 'text-[#2563EB]';
        case 'VIP1':
            return 'text-[#DC4C3E]';
        case 'VVIP':
            return 'text-[#D9822B]';
        default:
            return 'text-[#1E8E5A]';
    }
}

function tierIconBadgeClass(code: string): string {
    switch (code) {
        case 'VIP2':
            return 'bg-[#EFF6FF] text-[#2563EB] ring-[#2563EB]/15';
        case 'VIP1':
            return 'bg-[#FEF2F2] text-[#DC4C3E] ring-[#DC4C3E]/15';
        case 'VVIP':
            return 'bg-[#FFFBEB] text-[#D9822B] ring-[#D9822B]/20';
        default:
            return 'bg-[#ECFDF5] text-[#1E8E5A] ring-[#1E8E5A]/15';
    }
}

function tierGlowClass(code: string): string {
    switch (code) {
        case 'VIP2':
            return 'bg-[#3B82F6]/10';
        case 'VIP1':
            return 'bg-[#EF4444]/10';
        case 'VVIP':
            return 'bg-[#F59E0B]/12';
        default:
            return 'bg-[#10B981]/10';
    }
}

const defaultPromoCards: PromoCardItem[] = [
    {
        slug: 'pentas-seni-tiket-festival',
        badge: 'Pentas Seni',
        title: 'Pentas Seni & Tiket Festival',
        subtitle: 'Tiket terbuka untuk umum · Wali Murid gratis 2 tiket',
        href: '/informasi/pentas-seni-tiket-festival',
        image: '/images/galaksi/promo-festival.jpg?v=2',
        is_active: true,
        show_on_home: true,
    },
    {
        slug: 'zona-vip-kursi-vvip',
        badge: 'Zona Kursi',
        title: 'Zona VIP & Kursi VVIP',
        subtitle: 'VIP untuk umum · Kursi VVIP khusus Wali Murid SAANS',
        href: '/informasi/zona-vip-kursi-vvip',
        image: '/images/galaksi/promo-vvip.jpg?v=2',
        is_active: true,
        show_on_home: true,
    },
    {
        slug: 'bazar-kuliner-galaksi',
        badge: 'Bazar Kuliner',
        title: 'Bazar Kuliner GALAKSI',
        subtitle: 'Pesan menu tenant tanpa antre lewat HP',
        href: '/informasi/bazar-kuliner-galaksi',
        image: '/images/galaksi/promo-bazar.jpg',
        is_active: true,
        show_on_home: true,
    },
];

const promoCards = computed(() => {
    const source = props.cms?.promo_cards && props.cms.promo_cards.length > 0 ? props.cms.promo_cards : defaultPromoCards;
    return source
        .filter((c) => c.is_active !== false && c.show_on_home !== false)
        .map((c) => ({
            ...c,
            targetHref: c.slug ? `/informasi/${c.slug}` : c.href || '/informasi',
        }));
});

const page = usePage();

const authUser = computed(() => (page.props as { auth?: { user?: { name?: string; role?: string } | null } }).auth?.user ?? null);
const authParentFamily = computed(
    () => (page.props as { auth?: { parentFamily?: { id?: number; parent_name?: string } | null } }).auth?.parentFamily ?? null,
);
const authBuyer = computed(
    () => (page.props as { auth?: { buyer?: { name?: string; portal_token?: string } | null } }).auth?.buyer ?? null,
);

const visibility = computed(() => {
    const raw =
        (page.props.publicShell as { visibility?: { pages?: Record<string, boolean>; home_sections?: Record<string, boolean> } } | undefined)
            ?.visibility ?? props.cms?.public_visibility;

    return {
        pages: {
            eticket: raw?.pages?.eticket ?? true,
            bazar: raw?.pages?.bazar ?? true,
            info_booth: raw?.pages?.info_booth ?? true,
            informasi: raw?.pages?.informasi ?? true,
            sponsor: raw?.pages?.sponsor ?? true,
            liputan: raw?.pages?.liputan ?? true,
            parent_portal: raw?.pages?.parent_portal ?? true,
        },
        home_sections: {
            countdown: raw?.home_sections?.countdown ?? true,
            ticket_lookup: raw?.home_sections?.ticket_lookup ?? true,
            parent_banner: raw?.home_sections?.parent_banner ?? true,
            info_cards: raw?.home_sections?.info_cards ?? true,
            rundown: raw?.home_sections?.rundown ?? true,
            tiers: raw?.home_sections?.tiers ?? true,
            venue_guides: raw?.home_sections?.venue_guides ?? true,
            bazar_showcase: raw?.home_sections?.bazar_showcase ?? true,
            sponsors: raw?.home_sections?.sponsors ?? true,
        },
    };
});

const quickCircleItems = computed(() => {
    const items: Array<{ key: string; label: string; href: string; image?: string }> = [];
    if (visibility.value.pages.eticket) {
        items.push({ key: 'tiket', label: 'Tiket', href: '/e-ticket', image: '/images/nav-tiket.jpg' });
    }
    if (visibility.value.pages.bazar) {
        items.push({ key: 'bazar', label: 'Bazar', href: '/bazar', image: '/images/nav-bazar.jpg' });
    }
    if (visibility.value.pages.informasi) {
        items.push({ key: 'acara', label: 'Acara', href: '/informasi', image: '/images/nav-acara.jpg' });
    }
    if (visibility.value.pages.info_booth) {
        items.push({ key: 'booth', label: 'Booth', href: '/info-booth', image: '/images/nav-booth.jpg' });
    } else if (visibility.value.pages.liputan) {
        items.push({ key: 'liputan', label: 'Liputan', href: '/liputan' });
    }
    return items.slice(0, 4);
});

const rundownItems = computed(() =>
    (props.cms?.rundown_items && props.cms.rundown_items.length > 0
        ? props.cms.rundown_items
        : [
              {
                  time: '07.30 WIB',
                  title: 'Open Gate & Bazar Kuliner',
                  desc: 'Registrasi QR e-Ticket dan pembukaan seluruh booth kuliner.',
                  is_active: true,
              },
              {
                  time: '08.30 WIB',
                  title: 'Opening & Tari Kolosal',
                  desc: 'Pembukaan resmi GALAKSI 2027 beserta parade talenta pembuka.',
                  is_active: true,
              },
              {
                  time: '09.30 WIB',
                  title: 'Pentas Talenta Seni & Prestasi',
                  desc: 'Penampilan kolaborasi siswa PAUD, SD, hingga SMP SAANS.',
                  is_active: true,
              },
              {
                  time: '12.00 WIB',
                  title: 'Puncak Apresiasi & Penutup',
                  desc: 'Penganugerahan karya prestasi siswa dan penutupan acara.',
                  is_active: true,
              },
          ]
    ).filter((item) => item.is_active !== false),
);

const venueGuides = computed(() =>
    (props.cms?.venue_guides && props.cms.venue_guides.length > 0
        ? props.cms.venue_guides
        : [
              {
                  key: 'lokasi',
                  title: 'Lokasi & Area Parkir',
                  desc: 'Graha Cakrawala UM, Jl. Cakrawala Malang. Area parkir tersedia di halaman selatan gedung.',
                  badgeClass: 'bg-[#E5F4EA] text-[#1E7A44]',
                  is_active: true,
              },
              {
                  key: 'gate',
                  title: 'Waktu Open Gate',
                  desc: 'Gerbang dibuka pukul 07.30 WIB. Disarankan hadir 30 menit sebelum sesi pembukaan.',
                  badgeClass: 'bg-[#FFF0DF] text-[#B85E19]',
                  is_active: true,
              },
              {
                  key: 'checkin',
                  title: 'Check-in QR e-Ticket',
                  desc: 'Tunjukkan QR e-Ticket di HP Anda saat masuk untuk pemindaian cepat dan penukaran gelang.',
                  badgeClass: 'bg-[#E6F1FC] text-[#1F63B0]',
                  is_active: true,
              },
          ]
    ).filter((item) => item.is_active !== false),
);

const mainSponsors = computed<SponsorItem[]>(() =>
    props.sponsors?.main && props.sponsors.main.length > 0
        ? props.sponsors.main
        : [
              { name: 'PROFAST', image_path: '/images/galaksi/sponsors/sponsor-profast.png' },
              { name: 'Vauza Tamma Abadi', image_path: '/images/galaksi/sponsors/sponsor-vauza.jpg' },
          ],
);

const partnerSponsors = computed<SponsorItem[]>(() =>
    props.sponsors?.partner && props.sponsors.partner.length > 0
        ? props.sponsors.partner
        : [
              { name: 'Arle', image_path: '/images/galaksi/sponsors/partner-arle.jpg' },
              { name: 'SACLA Official 1', image_path: '/images/galaksi/sponsors/partner-sacla-1.jpg' },
              { name: 'SACLA Official 2', image_path: '/images/galaksi/sponsors/partner-sacla-2.jpg' },
              { name: 'SACLA Official 3', image_path: '/images/galaksi/sponsors/partner-sacla-3.jpg' },
              { name: 'SACLA Official', image_path: '/images/galaksi/sponsors/partner-sacla-4.jpg' },
              { name: 'Mitra UMKM 1', image_path: '/images/galaksi/sponsors/partner-umkm-1.jpg' },
              { name: 'Mitra UMKM 2', image_path: '/images/galaksi/sponsors/partner-umkm-2.jpg' },
              { name: 'Mitra UMKM 3', image_path: '/images/galaksi/sponsors/partner-umkm-3.jpg' },
              { name: 'Mitra UMKM 4', image_path: '/images/galaksi/sponsors/partner-umkm-4.jpg' },
              { name: 'Jeruk Bahagia', image_path: '/images/galaksi/sponsors/partner-jeruk-bahagia.png' },
          ],
);

function tenantPhoto(name: string): string {
    const lower = name.toLowerCase();
    if (lower.includes('kopi') || lower.includes('matcha') || lower.includes('cafe')) {
        return '/images/galaksi/tenant-kopi.jpg';
    }
    if (lower.includes('bakmie') || lower.includes('dapur') || lower.includes('nasi') || lower.includes('dimsum')) {
        return '/images/galaksi/tenant-bakmie.jpg';
    }
    return '/images/galaksi/promo-bazar.jpg';
}
</script>

<template>
    <Head title="GALAKSI 2027 - SAANS" />

    <!-- ========================================================== -->
    <!-- MOBILE & TABLET HOME (< 1024px) — Wandr-inspired App View  -->
    <!-- ========================================================== -->
    <main class="relative z-10 mx-auto min-h-screen w-full max-w-xl bg-[#F8F9FB] pb-28 lg:hidden">
        <!-- Full-Bleed Graha Cakrawala Hero -->
        <section class="relative w-full overflow-hidden bg-[#FBF0CE]">
            <!-- Greeting centered in the sunlit sky -->
            <div class="relative z-10 px-5 pb-2 pt-[max(2rem,calc(env(safe-area-inset-top)+1.15rem))] text-center">
                <img
                    src="/images/logo-galaksi.webp"
                    alt="Logo GALAKSI"
                    width="56"
                    height="56"
                    decoding="sync"
                    fetchpriority="high"
                    class="mx-auto mb-2.5 h-14 w-14 object-contain drop-shadow-[0_4px_12px_rgba(34,40,49,0.08)]"
                />
                <h1 class="text-[22px] font-bold leading-tight tracking-[-0.02em] text-[#222831]">
                    {{ greetingText }}
                </h1>
                <p class="mt-1 text-[13.5px] font-medium text-[#5A5344]">
                    {{
                        visibility.home_sections.countdown && daysUntilEvent > 0
                            ? `${daysUntilEvent} hari lagi di ${shortVenueName}.`
                            : `Sampai jumpa di ${shortVenueName}.`
                    }}
                </p>
            </div>

            <!-- Graha Cakrawala Illustration (seamlessly feathered into top sky) -->
            <div class="relative w-full">
                <div
                    class="pointer-events-none absolute inset-x-0 top-0 z-10 h-10 bg-gradient-to-b from-[#FBF0CE] via-[#FFF2D4]/70 to-transparent"
                />
                <img
                    src="/images/hero-graha-cakrawala.png"
                    alt="Ilustrasi Graha Cakrawala Universitas Negeri Malang"
                    width="1080"
                    height="692"
                    decoding="sync"
                    fetchpriority="high"
                    class="block h-auto w-full object-cover object-bottom"
                />
                <!-- Curved white arch cutting cleanly across the bottom of the hero -->
                <svg
                    viewBox="0 0 390 36"
                    preserveAspectRatio="none"
                    aria-hidden="true"
                    class="pointer-events-none relative z-20 -mt-10 block h-10 w-full"
                >
                    <path d="M0 30C88 2 302 2 390 30V36H0Z" fill="#FFFFFF" />
                </svg>
            </div>
        </section>

        <!-- Upper Soft-White Zone: 4 Circular Scenic Icons -->
        <section class="bg-gradient-to-b from-white via-[#F9FBFE] to-[#F8F9FB] px-5 pb-6 pt-3">
            <div
                v-if="quickCircleItems.length > 0"
                class="mx-auto grid max-w-[380px] grid-cols-4 items-start justify-items-center gap-2"
            >
                <Link
                    v-for="item in quickCircleItems"
                    :key="item.key"
                    :href="item.href"
                    class="group flex flex-col items-center gap-2 transition-transform active:scale-95"
                >
                    <span
                        class="relative flex h-[66px] w-[66px] items-center justify-center overflow-hidden rounded-full bg-[#EAF4FF] shadow-[0_6px_18px_rgba(30,58,95,0.09)] ring-2 ring-white"
                    >
                        <img
                            v-if="item.image"
                            :src="item.image"
                            :alt="item.label"
                            width="66"
                            height="66"
                            decoding="async"
                            class="h-full w-full scale-[1.06] object-cover object-center transition-transform duration-300 group-hover:scale-[1.12]"
                        />
                        <Camera v-else class="h-7 w-7 text-[#0F766E]" />
                    </span>
                    <span class="text-[12.5px] font-medium text-[#2A323D]">{{ item.label }}</span>
                </Link>
            </div>
        </section>

        <!-- Horizontal Status Strip (Matches Wandr "Live Wait Time Strip") -->
        <section v-if="visibility.home_sections.tiers" class="pt-1">
            <div class="mb-3 flex items-center justify-between px-5">
                <h2 class="text-[17px] font-bold tracking-[-0.015em] text-[#1E242B]">Status Tiket Live</h2>
                <Link v-if="visibility.pages.eticket" href="/e-ticket" class="text-[12.5px] font-semibold text-[#D96B27]"> Lihat semua </Link>
            </div>

            <div class="no-scrollbar flex snap-x snap-mandatory scroll-px-5 gap-3 overflow-x-auto px-5 pb-2">
                <component
                    :is="visibility.pages.eticket ? Link : 'div'"
                    v-for="tier in tiersList"
                    :key="`live-tier-${tier.id}`"
                    v-bind="visibility.pages.eticket ? { href: tierHref(tier.code) } : {}"
                    class="group relative flex min-w-[208px] shrink-0 snap-start flex-col overflow-hidden rounded-[20px] border border-slate-200/75 bg-gradient-to-br from-white via-white to-[#F8FAFC] px-4 py-3.5 shadow-[0_4px_20px_rgba(15,23,42,0.05),0_1px_2px_rgba(15,23,42,0.03)] transition-all active:scale-[0.98]"
                >
                    <span
                        aria-hidden="true"
                        :class="['pointer-events-none absolute -right-5 -top-5 h-16 w-16 rounded-full blur-xl', tierGlowClass(tier.code)]"
                    />
                    <div class="relative flex items-center justify-between">
                        <span :class="['flex h-8 w-8 items-center justify-center rounded-xl ring-1 ring-inset', tierIconBadgeClass(tier.code)]">
                            <Crown v-if="tier.code === 'VVIP'" class="h-4 w-4" />
                            <Ticket v-else class="h-4 w-4" />
                        </span>
                        <ChevronRight
                            v-if="visibility.pages.eticket"
                            class="h-4 w-4 text-slate-300 transition-transform group-hover:translate-x-0.5 group-hover:text-[#D96B27]"
                        />
                    </div>
                    <div class="relative mt-2 text-[14.5px] font-bold leading-snug tracking-[-0.01em] text-[#1E242B]">
                        {{ tierDisplayName(tier) }}
                    </div>
                    <div class="relative mt-2">
                        <span
                            :class="[
                                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11.5px] font-semibold tabular-nums ring-1 ring-inset ring-black/[0.04]',
                                tierPillClass(tier),
                            ]"
                        >
                            <span class="h-1.5 w-1.5 rounded-full bg-current opacity-80" />
                            {{ tierPillText(tier) }}
                        </span>
                    </div>
                </component>
                <div class="w-2 shrink-0" aria-hidden="true" />
            </div>
        </section>

        <!-- "Segera Hadir" Featured Banner Strip (Matches Wandr "Coming Up") -->
        <section v-if="visibility.home_sections.info_cards && visibility.pages.informasi && promoCards.length > 0" class="mt-6">
            <div class="mb-3 flex items-center justify-between px-5">
                <h2 class="text-[17px] font-bold tracking-[-0.015em] text-[#1E242B]">Segera Hadir</h2>
                <Link href="/informasi" class="text-[12.5px] font-semibold text-[#D96B27]"> Semua </Link>
            </div>

            <div class="no-scrollbar flex snap-x snap-mandatory scroll-px-5 gap-3 overflow-x-auto px-5 pb-2">
                <Link
                    v-for="(card, idx) in promoCards"
                    :key="`coming-${idx}`"
                    :href="card.targetHref"
                    :class="[
                        'group relative h-[182px] shrink-0 snap-start overflow-hidden rounded-[22px] bg-[#1E293B] shadow-[0_6px_22px_rgba(15,23,42,0.09)] transition-transform active:scale-[0.985]',
                        promoCards.length > 1 ? 'w-[90%]' : 'w-full',
                    ]"
                >
                    <img
                        :src="card.image"
                        :alt="card.title"
                        loading="lazy"
                        class="absolute inset-0 h-full w-full object-cover object-center transition duration-500 group-hover:scale-105"
                    />
                    <div class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/15 to-transparent" />
                    <div class="absolute inset-x-0 bottom-0 p-4 text-white">
                        <div class="text-[15.5px] font-bold leading-snug">{{ card.title }}</div>
                        <p class="mt-0.5 line-clamp-1 text-[12px] text-white/85">{{ card.subtitle }}</p>
                    </div>
                </Link>
                <div class="w-2 shrink-0" aria-hidden="true" />
            </div>
        </section>

        <!-- Rangkaian Acara -->
        <section v-if="visibility.home_sections.rundown && rundownItems.length > 0" class="mt-7 px-5">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-[17px] font-bold tracking-[-0.015em] text-[#1E242B]">Rangkaian Acara</h2>
                <span class="rounded-full bg-[#FFF5EC] px-2.5 py-0.5 text-[11px] font-semibold text-[#D96B27] ring-1 ring-inset ring-[#D96B27]/15">
                    {{ rundownItems.length }} Agenda
                </span>
            </div>
            <div
                class="rounded-[22px] border border-slate-200/75 bg-gradient-to-br from-white via-white to-[#F8FAFC] p-4 shadow-[0_4px_20px_rgba(15,23,42,0.045),0_1px_2px_rgba(15,23,42,0.03)]"
            >
                <div
                    v-for="(item, idx) in rundownItems"
                    :key="`mob-run-${item.time}`"
                    class="relative flex gap-3.5 pb-4 last:pb-0"
                >
                    <span
                        v-if="idx < rundownItems.length - 1"
                        aria-hidden="true"
                        class="absolute bottom-0 left-[11px] top-6 w-px bg-gradient-to-b from-[#D96B27]/35 via-slate-200 to-slate-200/60"
                    />
                    <span
                        :class="[
                            'relative z-10 mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold tabular-nums',
                            idx === 0
                                ? 'bg-[#D96B27] text-white shadow-[0_2px_8px_rgba(217,107,39,0.28)]'
                                : 'border border-[#D96B27]/25 bg-[#FFF5EC] text-[#D96B27]',
                        ]"
                    >
                        {{ idx + 1 }}
                    </span>
                    <div class="min-w-0 flex-1 border-b border-slate-100 pb-4 last:border-b-0 last:pb-0" :class="idx === rundownItems.length - 1 ? 'border-b-0 pb-0' : ''">
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-slate-100/90 px-2.5 py-0.5 text-[11px] font-semibold tabular-nums text-[#475569] ring-1 ring-inset ring-slate-200/70"
                        >
                            <Clock class="h-3 w-3 text-[#D96B27]" />
                            {{ item.time }}
                        </span>
                        <div class="mt-1.5 text-[14px] font-bold tracking-[-0.01em] text-[#1E242B]">{{ item.title }}</div>
                        <p class="mt-0.5 text-[12px] leading-relaxed text-[#64748B]">{{ item.desc }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Panduan Hari-H -->
        <section v-if="visibility.home_sections.venue_guides && venueGuides.length > 0" class="mt-7 px-5">
            <h2 class="mb-3 text-[17px] font-bold tracking-[-0.015em] text-[#1E242B]">Panduan Hari-H</h2>
            <div class="divide-y divide-black/[0.05] rounded-[20px] bg-white px-4 shadow-[0_2px_12px_rgba(15,23,42,0.04)]">
                <div v-for="guide in venueGuides" :key="`mob-guide-${guide.key}`" class="flex items-start gap-3 py-3.5">
                    <span :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-full', guide.badgeClass]">
                        <MapPin v-if="guide.key === 'lokasi'" class="h-4 w-4" />
                        <Clock v-else-if="guide.key === 'gate'" class="h-4 w-4" />
                        <QrCode v-else class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <div class="text-[13.5px] font-semibold text-[#1E242B]">{{ guide.title }}</div>
                        <p class="mt-0.5 text-[12px] leading-relaxed text-[#6E7A88]">{{ guide.desc }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Inline PWA Install Card -->
        <div class="mt-6 px-5">
            <PwaInstallCard :app-name="staticEvent.name" />
        </div>

        <!-- Sponsor Logos -->
        <section v-if="visibility.home_sections.sponsors" class="mt-7 px-5 text-center">
            <div class="text-[12px] font-semibold text-[#86919E]">Didukung oleh</div>
            <div class="mt-3 flex flex-wrap items-center justify-center gap-5">
                <img
                    v-for="sponsor in mainSponsors"
                    :key="`mob-sp-${sponsor.name}`"
                    :src="sponsor.image_path"
                    :alt="sponsor.name"
                    loading="lazy"
                    class="h-9 w-auto max-w-[120px] object-contain"
                />
                <img
                    v-for="partner in partnerSponsors.slice(0, 6)"
                    :key="`mob-pt-${partner.name}`"
                    :src="partner.image_path"
                    :alt="partner.name"
                    loading="lazy"
                    class="h-7 w-auto max-w-[84px] object-contain"
                />
            </div>
            <Link
                v-if="visibility.pages.sponsor"
                href="/sponsor"
                class="mt-4 inline-flex items-center gap-1 text-[12.5px] font-semibold text-[#D96B27]"
            >
                <span>Semua sponsor &amp; mitra</span>
                <ChevronRight class="h-3.5 w-3.5" />
            </Link>
        </section>
    </main>

    <!-- ========================================================== -->
    <!-- DESKTOP HOME (>= 1024px) — Same Warm Graha Cakrawala Style -->
    <!-- ========================================================== -->
    <main class="relative z-10 hidden w-full bg-[#F8F9FB] lg:block">
        <!-- Hero Banner -->
        <section class="relative w-full overflow-hidden bg-[#FBF0CE]">
            <div class="mx-auto max-w-[1160px] px-10 pt-8 text-center">
                <img
                    src="/images/logo-galaksi.webp"
                    alt="Logo GALAKSI"
                    width="64"
                    height="64"
                    decoding="sync"
                    fetchpriority="high"
                    class="mx-auto mb-3 h-16 w-16 object-contain drop-shadow-[0_4px_12px_rgba(34,40,49,0.08)]"
                />
                <h1 class="text-[36px] font-bold tracking-[-0.025em] text-[#222831]">
                    {{ greetingText }}
                </h1>
                <p class="mt-2 text-[15px] font-medium text-[#5A5344]">
                    {{ cms?.event_date_label || 'Sabtu, 16 Januari 2027' }} · {{ staticEvent.venue_name }}
                    <template v-if="visibility.home_sections.countdown && daysUntilEvent > 0"> ({{ daysUntilEvent }} hari lagi)</template>
                </p>

                <div class="relative mx-auto mt-4 max-w-[820px]">
                    <div
                        class="pointer-events-none absolute inset-x-0 top-0 z-10 h-12 bg-gradient-to-b from-[#FBF0CE] via-[#FFF2D4]/70 to-transparent"
                    />
                    <div
                        class="pointer-events-none absolute inset-y-0 left-0 z-10 w-16 bg-gradient-to-r from-[#FBF0CE] to-transparent"
                    />
                    <div
                        class="pointer-events-none absolute inset-y-0 right-0 z-10 w-16 bg-gradient-to-l from-[#FBF0CE] to-transparent"
                    />
                    <img
                        src="/images/hero-graha-cakrawala.png"
                        alt="Ilustrasi Graha Cakrawala Universitas Negeri Malang"
                        width="1080"
                        height="692"
                        decoding="sync"
                        fetchpriority="high"
                        class="block h-auto max-h-[420px] w-full object-contain object-bottom"
                    />
                </div>
            </div>

            <!-- Concave arch transitioning smoothly into white icon row -->
            <svg viewBox="0 0 1440 56" preserveAspectRatio="none" aria-hidden="true" class="relative z-20 -mt-14 block h-14 w-full">
                <path d="M0 44C380 4 1060 4 1440 44V56H0Z" fill="#FFFFFF" />
            </svg>
        </section>

        <!-- 4 Scenic Circular Quick Actions -->
        <section class="bg-gradient-to-b from-white to-[#F8F9FB] pb-10 pt-4">
            <div v-if="quickCircleItems.length > 0" class="mx-auto flex max-w-[560px] items-start justify-center gap-12">
                <Link
                    v-for="item in quickCircleItems"
                    :key="`dt-${item.key}`"
                    :href="item.href"
                    class="group flex flex-col items-center gap-2.5 transition hover:-translate-y-0.5"
                >
                    <span
                        class="relative flex h-[78px] w-[78px] items-center justify-center overflow-hidden rounded-full bg-[#EAF4FF] shadow-[0_8px_22px_rgba(30,58,95,0.1)] ring-4 ring-white"
                    >
                        <img
                            v-if="item.image"
                            :src="item.image"
                            :alt="item.label"
                            width="78"
                            height="78"
                            decoding="async"
                            class="h-full w-full scale-[1.06] object-cover object-center transition-transform duration-300 group-hover:scale-[1.12]"
                        />
                        <Camera v-else class="h-8 w-8 text-[#0F766E]" />
                    </span>
                    <span class="text-[13.5px] font-semibold text-[#2A323D] transition group-hover:text-[#D96B27]">{{ item.label }}</span>
                </Link>
            </div>
        </section>

        <!-- Main Desktop Content -->
        <div class="mx-auto max-w-[1160px] space-y-12 px-10 pb-16">
            <!-- Status Tiket Live Grid -->
            <section v-if="visibility.home_sections.tiers">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-[20px] font-bold tracking-[-0.02em] text-[#1E242B]">Status Tiket Live</h2>
                    <Link v-if="visibility.pages.eticket" href="/e-ticket" class="text-[13px] font-semibold text-[#D96B27] hover:underline">
                        Lihat semua tiket
                    </Link>
                </div>
                <div class="grid grid-cols-4 gap-4">
                    <component
                        :is="visibility.pages.eticket ? Link : 'div'"
                        v-for="tier in tiersList"
                        :key="`dt-tier-${tier.id}`"
                        v-bind="visibility.pages.eticket ? { href: tierHref(tier.code) } : {}"
                        class="group relative flex flex-col overflow-hidden rounded-[22px] border border-slate-200/75 bg-gradient-to-br from-white via-white to-[#F8FAFC] p-5 shadow-[0_4px_20px_rgba(15,23,42,0.045),0_1px_2px_rgba(15,23,42,0.03)] transition-all hover:-translate-y-0.5 hover:border-slate-300/80 hover:shadow-[0_10px_28px_rgba(15,23,42,0.08)]"
                    >
                        <span
                            aria-hidden="true"
                            :class="['pointer-events-none absolute -right-6 -top-6 h-20 w-20 rounded-full blur-xl', tierGlowClass(tier.code)]"
                        />
                        <div class="relative flex items-center justify-between">
                            <span :class="['flex h-9 w-9 items-center justify-center rounded-xl ring-1 ring-inset', tierIconBadgeClass(tier.code)]">
                                <Crown v-if="tier.code === 'VVIP'" class="h-[18px] w-[18px]" />
                                <Ticket v-else class="h-[18px] w-[18px]" />
                            </span>
                            <ChevronRight
                                v-if="visibility.pages.eticket"
                                class="h-4 w-4 text-slate-300 transition-transform group-hover:translate-x-0.5 group-hover:text-[#D96B27]"
                            />
                        </div>
                        <div class="relative mt-2.5 text-[16px] font-bold tracking-[-0.01em] text-[#1E242B]">{{ tierDisplayName(tier) }}</div>
                        <div class="relative mt-2.5">
                            <span
                                :class="[
                                    'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[12px] font-semibold tabular-nums ring-1 ring-inset ring-black/[0.04]',
                                    tierPillClass(tier),
                                ]"
                            >
                                <span class="h-1.5 w-1.5 rounded-full bg-current opacity-80" />
                                {{ tierPillText(tier) }}
                            </span>
                        </div>
                    </component>
                </div>
            </section>

            <!-- Segera Hadir 3-Col Cards -->
            <section v-if="visibility.home_sections.info_cards && visibility.pages.informasi && promoCards.length > 0">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-[20px] font-bold tracking-[-0.02em] text-[#1E242B]">Segera Hadir</h2>
                    <Link href="/informasi" class="text-[13px] font-semibold text-[#D96B27] hover:underline"> Semua informasi </Link>
                </div>
                <div class="grid grid-cols-3 gap-5">
                    <Link
                        v-for="(card, idx) in promoCards"
                        :key="`dt-promo-${idx}`"
                        :href="card.targetHref"
                        class="group relative h-[210px] overflow-hidden rounded-[24px] bg-[#1E293B] shadow-[0_6px_22px_rgba(15,23,42,0.08)]"
                    >
                        <img
                            :src="card.image"
                            :alt="card.title"
                            class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105"
                        />
                        <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/15 to-transparent" />
                        <div class="absolute inset-x-0 bottom-0 p-5 text-white">
                            <div class="text-[16px] font-bold leading-snug">{{ card.title }}</div>
                            <p class="mt-1 line-clamp-1 text-[12.5px] text-white/85">{{ card.subtitle }}</p>
                        </div>
                    </Link>
                </div>
            </section>

            <!-- Rundown & Panduan -->
            <section
                v-if="(visibility.home_sections.rundown && rundownItems.length > 0) || (visibility.home_sections.venue_guides && venueGuides.length > 0)"
                class="grid grid-cols-12 gap-8"
            >
                <div v-if="visibility.home_sections.rundown && rundownItems.length > 0" class="col-span-7">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="text-[20px] font-bold tracking-[-0.02em] text-[#1E242B]">Rangkaian Acara</h2>
                        <span class="rounded-full bg-[#FFF5EC] px-3 py-1 text-[11.5px] font-semibold text-[#D96B27] ring-1 ring-inset ring-[#D96B27]/15">
                            {{ rundownItems.length }} Agenda Utama
                        </span>
                    </div>
                    <div
                        class="rounded-[24px] border border-slate-200/75 bg-gradient-to-br from-white via-white to-[#F8FAFC] p-5 shadow-[0_4px_20px_rgba(15,23,42,0.045),0_1px_2px_rgba(15,23,42,0.03)]"
                    >
                        <div
                            v-for="(item, idx) in rundownItems"
                            :key="`dt-run-${item.time}`"
                            class="relative flex gap-4 pb-4 last:pb-0"
                        >
                            <span
                                v-if="idx < rundownItems.length - 1"
                                aria-hidden="true"
                                class="absolute bottom-0 left-[13px] top-7 w-px bg-gradient-to-b from-[#D96B27]/35 via-slate-200 to-slate-200/60"
                            />
                            <span
                                :class="[
                                    'relative z-10 mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[11.5px] font-bold tabular-nums',
                                    idx === 0
                                        ? 'bg-[#D96B27] text-white shadow-[0_2px_8px_rgba(217,107,39,0.28)]'
                                        : 'border border-[#D96B27]/25 bg-[#FFF5EC] text-[#D96B27]',
                                ]"
                            >
                                {{ idx + 1 }}
                            </span>
                            <div
                                class="min-w-0 flex-1"
                                :class="idx < rundownItems.length - 1 ? 'border-b border-slate-100 pb-4' : ''"
                            >
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full bg-slate-100/90 px-2.5 py-0.5 text-[11.5px] font-semibold tabular-nums text-[#475569] ring-1 ring-inset ring-slate-200/70"
                                    >
                                        <Clock class="h-3 w-3 text-[#D96B27]" />
                                        {{ item.time }}
                                    </span>
                                    <div class="text-[15px] font-bold tracking-[-0.01em] text-[#1E242B]">{{ item.title }}</div>
                                </div>
                                <p class="mt-1 text-[13px] leading-relaxed text-[#64748B]">{{ item.desc }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="visibility.home_sections.venue_guides && venueGuides.length > 0" class="col-span-5">
                    <h2 class="mb-4 text-[20px] font-bold tracking-[-0.02em] text-[#1E242B]">Panduan Hari-H</h2>
                    <div class="divide-y divide-black/[0.05] rounded-[22px] bg-white px-5 shadow-[0_3px_14px_rgba(15,23,42,0.04)]">
                        <div v-for="guide in venueGuides" :key="`dt-guide-${guide.key}`" class="flex items-start gap-3.5 py-4">
                            <span :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-full', guide.badgeClass]">
                                <MapPin v-if="guide.key === 'lokasi'" class="h-4 w-4" />
                                <Clock v-else-if="guide.key === 'gate'" class="h-4 w-4" />
                                <QrCode v-else class="h-4 w-4" />
                            </span>
                            <div>
                                <div class="text-[14px] font-semibold text-[#1E242B]">{{ guide.title }}</div>
                                <p class="mt-0.5 text-[12.5px] leading-relaxed text-[#6E7A88]">{{ guide.desc }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Sponsors -->
            <section v-if="visibility.home_sections.sponsors" class="border-t border-black/[0.06] pt-10 text-center">
                <div class="text-[12.5px] font-semibold text-[#86919E]">Didukung oleh</div>
                <div class="mt-5 flex flex-wrap items-center justify-center gap-10">
                    <img
                        v-for="sponsor in mainSponsors"
                        :key="`dt-sp-${sponsor.name}`"
                        :src="sponsor.image_path"
                        :alt="sponsor.name"
                        class="h-12 w-auto max-w-[160px] object-contain"
                    />
                    <img
                        v-for="partner in partnerSponsors"
                        :key="`dt-pt-${partner.name}`"
                        :src="partner.image_path"
                        :alt="partner.name"
                        class="h-9 w-auto max-w-[100px] object-contain opacity-90"
                    />
                </div>
            </section>
        </div>
    </main>
</template>
