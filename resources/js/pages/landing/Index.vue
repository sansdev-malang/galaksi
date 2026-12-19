<script setup lang="ts">
import PwaInstallCard from '@/components/PwaInstallCard.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    Armchair,
    ArrowRight,
    Award,
    Calendar,
    Camera,
    ChevronRight,
    Clock,
    Crown,
    LayoutGrid,
    MapPin,
    QrCode,
    Search,
    Ticket,
    TriangleAlert,
    UtensilsCrossed,
    X,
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
        name: 'VIP 2 (Biru Safir)',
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
        name: 'VIP 1 (Merah Marun)',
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
        price: 500000,
        kk_upgrade_price: 500000,
        public_price: 500000,
        min_price: 500000,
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
    }, 1000);
});

onBeforeUnmount(() => {
    if (timerHandle) window.clearInterval(timerHandle);
});

const countdown = computed(() => {
    const diff = Math.max(0, new Date(staticEvent.value.start_at).getTime() - nowTick.value);
    const days = Math.floor(diff / 86400000);
    const hours = Math.floor((diff % 86400000) / 3600000);
    const mins = Math.floor((diff % 3600000) / 60000);
    const secs = Math.floor((diff % 60000) / 1000);
    return { days, hours, mins, secs };
});

const showParentDialog = ref(true);
const showLookupModal = ref(false);
const lookupForm = useForm({
    query: '',
});

function submitLookup() {
    lookupForm.post('/tickets/lookup');
}

function resetLookup() {
    lookupForm.query = '';
    lookupForm.clearErrors();
}

const festivalTier = computed(() => tiersList.value.find((t) => t.code === 'FESTIVAL') ?? tiersList.value[0]);
const vip2Tier = computed(() => tiersList.value.find((t) => t.code === 'VIP2') ?? tiersList.value[1]);
const vip1Tier = computed(() => tiersList.value.find((t) => t.code === 'VIP1') ?? tiersList.value[2]);

function tierAccentColor(color?: string | null): string {
    switch (color) {
        case 'amber':
            return 'bg-[#D4A024]';
        case 'violet':
            return 'bg-[#B91C1C]';
        case 'sky':
            return 'bg-[#155E95]';
        default:
            return 'bg-[#007B69]';
    }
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

function tierPositionNote(code: string): string {
    const customNote = props.cms?.tier_notes?.[code];
    if (customNote) return customNote;
    switch (code) {
        case 'FESTIVAL':
            return 'Zona Festival · Dapat dibeli umum · Wali Murid otomatis dapat 2 tiket gratis';
        case 'VIP2':
            return 'Zona VIP 2 Sayap · Sudut pandang luas ke panggung utama';
        case 'VIP1':
            return 'Barisan Depan VIP · Posisi terdekat menuju panggung utama';
        default:
            return 'Khusus Wali Murid SAANS · Pilih 2 kursi VVIP & Voucher Bazar Rp25.000/tiket';
    }
}

const defaultPromoCards: PromoCardItem[] = [
    {
        slug: 'pentas-seni-tiket-festival',
        badge: 'Informasi Acara & Pentas',
        title: 'Pentas Seni & Tiket Festival',
        subtitle: 'Tiket Festival terbuka untuk Umum · Wali Murid otomatis dapat 2 tiket gratis',
        href: '/informasi/pentas-seni-tiket-festival',
        image: '/images/galaksi/promo-festival.jpg?v=2',
        is_active: true,
        show_on_home: true,
    },
    {
        slug: 'zona-vip-kursi-vvip',
        badge: 'Informasi Venue & Zona Kursi',
        title: 'Zona VIP & Kursi VVIP',
        subtitle: 'VIP 1 & VIP 2 untuk Umum · Kursi VVIP khusus Wali Murid SAANS',
        href: '/informasi/zona-vip-kursi-vvip',
        image: '/images/galaksi/promo-vvip.jpg?v=2',
        is_active: true,
        show_on_home: true,
    },
    {
        slug: 'bazar-kuliner-galaksi',
        badge: 'Informasi Bazar & Booth',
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

const authUser = computed(() => (page.props as { auth?: { user?: { role?: string } | null } }).auth?.user ?? null);
const authParentFamily = computed(() => (page.props as { auth?: { parentFamily?: { id?: number } | null } }).auth?.parentFamily ?? null);
const authBuyer = computed(() => (page.props as { auth?: { buyer?: { portal_token?: string } | null } }).auth?.buyer ?? null);

const waliMuridHref = computed(() => {
    if (authParentFamily.value) return '/parent/dashboard';
    if (authUser.value?.role === 'buyer' && authBuyer.value?.portal_token) {
        return `/my/${authBuyer.value.portal_token}?link_family=1`;
    }
    return '/masuk';
});

const waliMuridCtaLabel = computed(() => {
    if (authParentFamily.value) return 'Portal Wali Murid';
    if (authUser.value?.role === 'buyer' && authBuyer.value?.portal_token) return 'Tautkan Data Siswa';
    return props.cms?.parent_dialog_button || 'Klaim Sekarang';
});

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
                  badgeClass: 'bg-[#E3F4F0] text-[#007B69]',
                  is_active: true,
              },
              {
                  key: 'gate',
                  title: 'Waktu Open Gate',
                  desc: 'Gerbang dibuka pukul 07.30 WIB. Disarankan hadir 30 menit sebelum sesi pembukaan.',
                  badgeClass: 'bg-[#FCF2DC] text-[#B87D14]',
                  is_active: true,
              },
              {
                  key: 'checkin',
                  title: 'Check-in QR e-Ticket',
                  desc: 'Tunjukkan QR e-Ticket di HP Anda saat masuk untuk pemindaian cepat dan penukaran gelang.',
                  badgeClass: 'bg-[#E8F3FC] text-[#155E95]',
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

    <!-- MOBILE & TABLET PLAY-STORE STYLE APP HOME (< 1024px) -->
    <main class="relative z-10 mx-auto w-full max-w-xl space-y-3.5 p-4 pb-24 lg:hidden">
        <!-- HERO EVENT SUMMARY CARD -->
        <section
            class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#053F30] via-[#006454] to-[#0B7C6B] p-4 text-white shadow-[0_14px_34px_rgba(0,94,80,0.22)] sm:p-5"
        >
            <div class="bg-[#F2C24E]/12 pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full blur-xl" />
            <div class="pointer-events-none absolute -bottom-12 -left-10 h-32 w-32 rounded-full bg-black/20 blur-lg" />

            <!-- Top Row: Date Badge + Framed Logo -->
            <div class="relative flex items-center justify-between gap-3">
                <span
                    class="bg-white/12 backdrop-blur-xs inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-[#F7CF63] ring-1 ring-white/15"
                >
                    <Calendar class="h-3 w-3 shrink-0" />
                    <span>{{ cms?.event_date_label || 'Sabtu, 16 Januari 2027' }}</span>
                </span>
                <div class="bg-white/12 backdrop-blur-xs flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl p-1.5 ring-1 ring-white/20">
                    <img
                        src="/images/logo-galaksi.webp"
                        alt="Logo GALAKSI"
                        width="36"
                        height="36"
                        decoding="async"
                        fetchpriority="high"
                        class="h-full w-full object-contain drop-shadow-[0_4px_10px_rgba(0,0,0,0.3)]"
                    />
                </div>
            </div>

            <!-- Full-Width Typography Block (No awkward right squeeze) -->
            <div class="relative mt-3">
                <div class="text-lg font-black tracking-tight text-white">
                    {{ staticEvent.name || 'GALAKSI 2027' }}
                </div>
                <h1 class="mt-0.5 text-[13px] font-semibold leading-snug text-[#F7E3AC]">
                    {{ staticEvent.tagline }}
                </h1>
                <p class="mt-1.5 flex items-center gap-1.5 text-[11px] font-medium text-emerald-100/90">
                    <MapPin class="h-3.5 w-3.5 shrink-0 text-[#F2C24E]" />
                    <span class="truncate">{{ staticEvent.venue_name }}</span>
                </p>
            </div>

            <!-- Live Countdown Grid -->
            <div v-if="visibility.home_sections.countdown" class="relative mt-3.5 grid grid-cols-4 gap-2 text-center">
                <div
                    v-for="(val, label) in { Hari: countdown.days, Jam: countdown.hours, Menit: countdown.mins, Detik: countdown.secs }"
                    :key="label"
                    class="backdrop-blur-xs rounded-2xl bg-black/15 px-2 py-2 ring-1 ring-white/15"
                >
                    <div class="font-mono text-base font-extrabold tabular-nums leading-none text-white">
                        {{ String(val).padStart(2, '0') }}
                    </div>
                    <div class="mt-1 text-[10px] font-semibold text-emerald-100/85">{{ label }}</div>
                </div>
            </div>

            <!-- Primary Quick Action Buttons -->
            <div
                v-if="visibility.pages.eticket || visibility.pages.parent_portal"
                :class="[
                    'relative mt-3.5 grid gap-2.5 border-t border-white/15 pt-3',
                    visibility.pages.eticket && visibility.pages.parent_portal ? 'grid-cols-2' : 'grid-cols-1',
                ]"
            >
                <Link
                    v-if="visibility.pages.eticket"
                    href="/e-ticket"
                    class="shadow-xs flex h-10 items-center justify-center gap-1.5 rounded-2xl bg-[#F2C24E] text-xs font-extrabold text-[#052920] transition-transform active:scale-95"
                >
                    <Ticket class="h-3.5 w-3.5" />
                    <span>Pesan e-Ticket</span>
                </Link>
                <Link
                    v-if="visibility.pages.parent_portal"
                    :href="waliMuridHref"
                    class="flex h-10 items-center justify-center gap-1.5 rounded-2xl bg-white/15 text-xs font-extrabold text-white ring-1 ring-white/20 transition-transform active:scale-95"
                >
                    <Crown class="h-3.5 w-3.5 text-[#F2C24E]" />
                    <span>Wali Murid</span>
                </Link>
            </div>
        </section>

        <!-- INLINE INSTALL APP CARD (Automatically hides when installed) -->
        <PwaInstallCard :app-name="staticEvent.name" />

        <!-- SEARCH E-TICKET APP INPUT -->
        <form v-if="visibility.home_sections.ticket_lookup" @submit.prevent="submitLookup" class="space-y-2">
            <div
                class="flex h-12 items-center gap-1.5 rounded-full border border-[#DCE5E2] bg-white pl-2 pr-1.5 shadow-[0_8px_24px_rgba(16,42,35,0.06)] transition-all focus-within:border-[#007B69] focus-within:shadow-[0_10px_28px_rgba(0,123,105,0.12)] focus-within:ring-2 focus-within:ring-[#007B69]/15"
            >
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#EBF6F3] text-[#007B69]">
                    <Search class="h-4 w-4" />
                </span>
                <input
                    v-model="lookupForm.query"
                    type="text"
                    @input="lookupForm.clearErrors('query')"
                    placeholder="Cari tiket"
                    class="h-full min-w-0 flex-1 border-0 bg-transparent px-1.5 text-xs font-semibold text-slate-800 placeholder-slate-400 outline-none focus:ring-0"
                />
                <button
                    v-if="lookupForm.query.length > 0 || lookupForm.errors.query"
                    type="button"
                    @click="resetLookup"
                    aria-label="Reset pencarian"
                    class="flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 transition hover:bg-slate-200 hover:text-slate-800 active:scale-90"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
                <button
                    type="submit"
                    :disabled="lookupForm.processing || lookupForm.query.trim().length === 0"
                    class="shadow-xs flex h-9 shrink-0 cursor-pointer items-center justify-center rounded-full bg-[#007B69] px-4 text-xs font-extrabold text-white transition hover:bg-[#006153] active:scale-95 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400 disabled:shadow-none"
                >
                    Cari
                </button>
            </div>
            <div
                v-if="lookupForm.errors.query"
                class="flex items-center justify-between gap-2 rounded-2xl bg-[#FFF7ED] px-3.5 py-2 text-[11px] font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
            >
                <span class="truncate">{{ lookupForm.errors.query }}</span>
                <button type="button" @click="lookupForm.clearErrors('query')" class="shrink-0 cursor-pointer p-0.5 text-[#B45309]">
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>
        </form>

        <!-- LAYANAN CEPAT & TIKET (SQUIRCLE APP GRID) -->
        <section
            v-if="
                visibility.pages.eticket ||
                visibility.pages.bazar ||
                visibility.pages.info_booth ||
                visibility.pages.liputan ||
                visibility.pages.sponsor
            "
            class="shadow-2xs space-y-3 rounded-3xl border border-slate-200/80 bg-white p-4"
        >
            <div class="flex items-center justify-between">
                <h2 class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Layanan &amp; Tiket</h2>
                <Link
                    v-if="visibility.pages.eticket"
                    href="/e-ticket"
                    class="inline-flex items-center gap-0.5 text-[11px] font-extrabold text-[#007B69]"
                >
                    <span>Semua Tiket</span>
                    <ChevronRight class="h-3.5 w-3.5" />
                </Link>
            </div>

            <div class="grid grid-cols-4 gap-x-2 gap-y-4 text-center">
                <Link
                    v-if="visibility.pages.eticket"
                    href="/e-ticket?tier=FESTIVAL"
                    class="flex flex-col items-center gap-1.5 transition-transform active:scale-95"
                >
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69]">
                        <Ticket class="h-5 w-5" />
                    </span>
                    <span class="text-[10px] font-bold leading-tight text-slate-700">Festival</span>
                    <span class="-mt-1 text-[9px] font-bold text-[#007B69]">{{ festivalTier.available_quota }} sisa</span>
                </Link>

                <Link
                    v-if="visibility.pages.eticket"
                    href="/e-ticket?tier=VIP2"
                    class="flex flex-col items-center gap-1.5 transition-transform active:scale-95"
                >
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#E8F3FC] text-[#155E95]">
                        <Ticket class="h-5 w-5" />
                    </span>
                    <span class="text-[10px] font-bold leading-tight text-slate-700">VIP 2</span>
                    <span class="-mt-1 text-[9px] font-bold text-[#155E95]">{{ vip2Tier.available_quota }} sisa</span>
                </Link>

                <Link
                    v-if="visibility.pages.eticket"
                    href="/e-ticket?tier=VIP1"
                    class="flex flex-col items-center gap-1.5 transition-transform active:scale-95"
                >
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#FDECEC] text-[#B91C1C]">
                        <Ticket class="h-5 w-5" />
                    </span>
                    <span class="text-[10px] font-bold leading-tight text-slate-700">VIP 1</span>
                    <span class="-mt-1 text-[9px] font-bold text-[#B91C1C]">{{ vip1Tier.available_quota }} sisa</span>
                </Link>

                <Link
                    v-if="visibility.pages.eticket"
                    href="/e-ticket?tier=VVIP"
                    class="flex flex-col items-center gap-1.5 transition-transform active:scale-95"
                >
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#FCF2DC] text-[#B87D14]">
                        <Armchair class="h-5 w-5" />
                    </span>
                    <span class="text-[10px] font-bold leading-tight text-slate-700">Kursi VVIP</span>
                    <span class="-mt-1 text-[9px] font-bold text-[#B87D14]">{{ staticVvipStats.available }} sisa</span>
                </Link>

                <Link v-if="visibility.pages.bazar" href="/bazar" class="flex flex-col items-center gap-1.5 transition-transform active:scale-95">
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-orange-50 text-orange-600">
                        <UtensilsCrossed class="h-5 w-5" />
                    </span>
                    <span class="text-[10px] font-bold leading-tight text-slate-700">Bazar F&amp;B</span>
                </Link>

                <Link
                    v-if="visibility.pages.info_booth"
                    href="/info-booth"
                    class="flex flex-col items-center gap-1.5 transition-transform active:scale-95"
                >
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600">
                        <LayoutGrid class="h-5 w-5" />
                    </span>
                    <span class="text-[10px] font-bold leading-tight text-slate-700">Info Booth</span>
                </Link>

                <Link v-if="visibility.pages.liputan" href="/liputan" class="flex flex-col items-center gap-1.5 transition-transform active:scale-95">
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-teal-50 text-teal-600">
                        <Camera class="h-5 w-5" />
                    </span>
                    <span class="text-[10px] font-bold leading-tight text-slate-700">Liputan</span>
                </Link>

                <Link v-if="visibility.pages.sponsor" href="/sponsor" class="flex flex-col items-center gap-1.5 transition-transform active:scale-95">
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-amber-50 text-amber-600">
                        <Award class="h-5 w-5" />
                    </span>
                    <span class="text-[10px] font-bold leading-tight text-slate-700">Sponsor</span>
                </Link>
            </div>
        </section>

        <!-- INFORMASI ACARA & VENUE CARD (Bukan Liputan) -->
        <section
            v-if="visibility.home_sections.info_cards && visibility.pages.informasi && promoCards.length > 0"
            class="shadow-2xs space-y-2.5 rounded-3xl border border-slate-200/80 bg-white p-4"
        >
            <div class="flex items-center justify-between">
                <h2 class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Informasi Acara &amp; Venue</h2>
                <Link href="/informasi" class="inline-flex items-center gap-0.5 text-[11px] font-extrabold text-[#007B69]">
                    <span>Semua Info</span>
                    <ChevronRight class="h-3.5 w-3.5" />
                </Link>
            </div>
            <div class="divide-y divide-slate-100">
                <Link
                    v-for="(card, idx) in promoCards"
                    :key="`mob-promo-${idx}`"
                    :href="card.targetHref"
                    class="flex items-center gap-3 py-2.5 transition first:pt-1 last:pb-1 active:scale-[0.99]"
                >
                    <div class="h-14 w-20 shrink-0 overflow-hidden rounded-2xl bg-slate-100 ring-1 ring-slate-200/80">
                        <img :src="card.image" :alt="card.title" loading="lazy" class="h-full w-full object-cover object-center" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-xs font-extrabold text-slate-900">{{ card.title }}</div>
                        <p class="mt-0.5 line-clamp-2 text-[11px] leading-snug text-slate-500">{{ card.subtitle }}</p>
                    </div>
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#EBF6F3] text-[#007B69]">
                        <ChevronRight class="h-3.5 w-3.5" />
                    </span>
                </Link>
            </div>
        </section>

        <!-- WALI MURID QUICK STRIP -->
        <div
            v-if="showParentDialog && visibility.home_sections.parent_banner && visibility.pages.parent_portal"
            class="shadow-2xs border-[#007B69]/18 flex items-center justify-between gap-3 rounded-3xl border bg-gradient-to-r from-white via-[#F6FBF9] to-[#FCF7EA] p-4"
        >
            <div class="flex min-w-0 items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69] ring-1 ring-[#007B69]/10">
                    <Crown class="h-4 w-4 text-[#B87D14]" />
                </span>
                <div class="min-w-0">
                    <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                        {{ cms?.parent_dialog_title || 'Wali Murid SAANS?' }}
                    </div>
                    <p class="mt-0.5 line-clamp-2 text-[11px] font-medium leading-snug text-[#4D5E5A]">
                        {{ cms?.parent_dialog_body || 'Otomatis dapat 2 tiket Festival gratis & akses Kursi VVIP.' }}
                    </p>
                </div>
            </div>
            <Link
                :href="waliMuridHref"
                class="shadow-2xs shrink-0 rounded-full bg-[#007B69] px-3.5 py-2 text-[11px] font-extrabold text-white transition hover:bg-[#006153] active:scale-95"
            >
                {{ waliMuridCtaLabel }}
            </Link>
        </div>

        <!-- PILIHAN KELAS KURSI CARD -->
        <section v-if="visibility.home_sections.tiers" class="shadow-2xs space-y-2.5 rounded-3xl border border-slate-200/80 bg-white p-4">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Kelas Kursi &amp; Harga</h2>
                <Link
                    v-if="visibility.pages.eticket"
                    href="/e-ticket"
                    class="inline-flex items-center gap-0.5 text-[11px] font-extrabold text-[#007B69]"
                >
                    <span>Pesan</span>
                    <ChevronRight class="h-3.5 w-3.5" />
                </Link>
            </div>
            <div class="divide-y divide-slate-100">
                <component
                    :is="visibility.pages.eticket ? Link : 'div'"
                    v-for="tier in tiersList"
                    :key="`mob-tier-${tier.id}`"
                    v-bind="visibility.pages.eticket ? { href: tierHref(tier.code) } : {}"
                    class="flex items-center justify-between gap-3 py-3 first:pt-1 last:pb-1 active:opacity-80"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span :class="['h-2.5 w-2.5 shrink-0 rounded-full', tierAccentColor(tier.wristband_color)]" />
                            <span class="truncate text-xs font-extrabold text-slate-900">{{ tier.name }}</span>
                            <Crown v-if="tier.pricing_type === 'donation'" class="h-3.5 w-3.5 shrink-0 text-[#D4A024]" />
                        </div>
                        <p class="mt-0.5 truncate pl-4 text-[11px] text-slate-500">{{ tierPositionNote(tier.code) }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2 text-right">
                        <div>
                            <div class="text-xs font-extrabold tabular-nums text-[#006858]">
                                {{
                                    tier.pricing_type === 'donation'
                                        ? `Min. ${formatRupiah(tier.min_price)}`
                                        : formatRupiah(
                                              tier.code === 'FESTIVAL' ? (tier.public_price > 0 ? tier.public_price : 50000) : tier.public_price,
                                          )
                                }}
                            </div>
                            <div class="text-[10px] text-slate-400">
                                {{
                                    tier.code === 'FESTIVAL'
                                        ? 'Gratis 2× KK'
                                        : tier.pricing_type === 'donation'
                                          ? 'Paket 2 tiket · Wali Murid'
                                          : 'Per kursi'
                                }}
                            </div>
                        </div>
                        <ChevronRight v-if="visibility.pages.eticket" class="h-4 w-4 text-slate-400" />
                    </div>
                </component>
            </div>
        </section>

        <!-- BAZAR F&B HIGHLIGHT CARD -->
        <section
            v-if="visibility.home_sections.bazar_showcase && tenantsList.length > 0"
            class="shadow-2xs space-y-3 rounded-3xl border border-slate-200/80 bg-white p-4"
        >
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Kuliner Bazar F&amp;B</h2>
                    <p class="mt-0.5 text-[11px] font-medium text-slate-400">{{ singleHub.name }} · {{ singleHub.zone_note }}</p>
                </div>
                <Link v-if="visibility.pages.bazar" href="/bazar" class="inline-flex items-center gap-0.5 text-[11px] font-extrabold text-[#007B69]">
                    <span>Lihat Semua</span>
                    <ChevronRight class="h-3.5 w-3.5" />
                </Link>
            </div>

            <div class="space-y-3">
                <div
                    v-for="tenant in tenantsList.slice(0, 3)"
                    :key="`mob-tenant-${tenant.id}`"
                    class="rounded-2xl bg-[#F8FAF9] p-3 ring-1 ring-slate-200/60"
                >
                    <div class="flex items-center justify-between gap-2 border-b border-slate-200/60 pb-2">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <img :src="tenantPhoto(tenant.name)" :alt="tenant.name" class="h-9 w-9 shrink-0 rounded-xl object-cover" />
                            <div class="min-w-0">
                                <div class="truncate text-xs font-extrabold text-slate-900">{{ tenant.name }}</div>
                                <div class="truncate text-[10px] text-slate-500">{{ tenant.booth_number }} · {{ tenant.category }}</div>
                            </div>
                        </div>
                        <span
                            :class="[
                                'rounded-full px-2 py-0.5 text-[10px] font-bold',
                                tenant.is_open ? 'bg-[#E6F4F1] text-[#007B69]' : 'bg-rose-50 text-rose-600',
                            ]"
                        >
                            {{ tenant.is_open ? 'Buka' : 'Tutup' }}
                        </span>
                    </div>
                    <div class="divide-y divide-slate-200/50">
                        <component
                            :is="visibility.pages.bazar ? Link : 'div'"
                            v-for="menu in tenant.menu_preview.slice(0, 2)"
                            :key="`mob-menu-${menu.id}`"
                            v-bind="visibility.pages.bazar ? { href: '/bazar' } : {}"
                            class="flex items-center justify-between gap-2.5 py-2 last:pb-0 active:opacity-80"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <img :src="menuPhoto(menu, tenant.name)" :alt="menu.name" class="h-10 w-10 shrink-0 rounded-xl object-cover" />
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-slate-900">{{ menu.name }}</div>
                                    <div class="text-[11px] font-extrabold tabular-nums text-[#006858]">{{ formatRupiah(menu.price) }}</div>
                                </div>
                            </div>
                            <span
                                v-if="visibility.pages.bazar"
                                class="rounded-full bg-white px-2.5 py-1 text-[10px] font-bold text-[#007B69] ring-1 ring-slate-200"
                                >Pesan</span
                            >
                        </component>
                    </div>
                </div>
            </div>
        </section>

        <!-- RANGKAIAN ACARA TIMELINE CARD -->
        <section
            v-if="visibility.home_sections.rundown && rundownItems.length > 0"
            class="shadow-2xs space-y-3 rounded-3xl border border-slate-200/80 bg-white p-4"
        >
            <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Rangkaian Acara</h2>
            <div class="relative space-y-3.5 pl-5 before:absolute before:bottom-1.5 before:left-[5px] before:top-1.5 before:w-px before:bg-slate-200">
                <div v-for="(item, idx) in rundownItems" :key="`mob-run-${item.time}`" class="relative">
                    <span
                        :class="[
                            'absolute -left-5 top-1 h-2.5 w-2.5 rounded-full ring-4 ring-white',
                            idx === 0 ? 'bg-[#007B69]' : idx === rundownItems.length - 1 ? 'bg-[#D4A024]' : 'bg-[#8FBDB4]',
                        ]"
                    />
                    <div class="text-[10px] font-extrabold tabular-nums text-[#007B69]">{{ item.time }}</div>
                    <div class="text-xs font-extrabold text-slate-900">{{ item.title }}</div>
                    <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">{{ item.desc }}</p>
                </div>
            </div>
        </section>

        <!-- PANDUAN VENUE & SPONSOR CARD -->
        <section
            v-if="(visibility.home_sections.venue_guides && venueGuides.length > 0) || visibility.home_sections.sponsors"
            id="mobile-panduan"
            class="shadow-2xs space-y-4 rounded-3xl border border-slate-200/80 bg-white p-4"
        >
            <div v-if="visibility.home_sections.venue_guides && venueGuides.length > 0" class="space-y-3">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Panduan Hari-H</h2>
                <div v-for="guide in venueGuides" :key="`mob-guide-${guide.key}`" class="flex items-start gap-3">
                    <div :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-xl', guide.badgeClass]">
                        <MapPin v-if="guide.key === 'lokasi'" class="h-4 w-4" />
                        <Clock v-else-if="guide.key === 'gate'" class="h-4 w-4" />
                        <QrCode v-else class="h-4 w-4" />
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold text-slate-900">{{ guide.title }}</div>
                        <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">{{ guide.desc }}</p>
                    </div>
                </div>
            </div>

            <div
                v-if="visibility.home_sections.sponsors"
                :class="['text-center', visibility.home_sections.venue_guides && venueGuides.length > 0 ? 'border-t border-slate-100 pt-3' : '']"
            >
                <div class="text-[10px] font-extrabold uppercase tracking-wider text-[#9A6E14]">Didukung Oleh</div>
                <div class="mt-3 flex flex-wrap items-center justify-center gap-4">
                    <img
                        v-for="sponsor in mainSponsors"
                        :key="`mob-sp-${sponsor.name}`"
                        :src="sponsor.image_path"
                        :alt="sponsor.name"
                        class="h-10 w-auto max-w-[130px] object-contain"
                    />
                    <img
                        v-for="partner in partnerSponsors.slice(0, 6)"
                        :key="`mob-pt-${partner.name}`"
                        :src="partner.image_path"
                        :alt="partner.name"
                        class="h-8 w-auto max-w-[90px] object-contain"
                    />
                </div>
                <Link
                    v-if="visibility.pages.sponsor"
                    href="/sponsor"
                    class="mt-3 inline-flex items-center gap-1 text-[11px] font-extrabold text-[#007B69]"
                >
                    <span>Lihat Semua Sponsor &amp; Kemitraan</span>
                    <ChevronRight class="h-3.5 w-3.5" />
                </Link>
            </div>
        </section>
    </main>

    <!-- DESKTOP EDITORIAL PAGE BODY (>= 1024px) -->
    <main class="relative z-10 hidden w-full lg:block">
        <!-- Hero Area (Seamless Inside Top Gradient, Fills Full Screen Cleanly) -->
        <div
            class="relative mx-auto flex w-full max-w-[1520px] flex-col justify-between px-4 pb-10 pt-6 sm:px-8 sm:pt-8 lg:min-h-[calc(100vh-72px)] lg:px-14 lg:pb-12 lg:pt-10"
        >
            <!-- Floating Refined Editorial Card (Desktop Top-Right Overlay) -->
            <div
                v-if="showParentDialog && visibility.home_sections.parent_banner && visibility.pages.parent_portal"
                class="hidden lg:fixed lg:right-8 lg:top-20 lg:z-30 lg:block lg:w-[275px]"
            >
                <div
                    class="border-[#007B69]/18 bg-white/92 rounded-2xl border p-4 text-left text-[#14201E] shadow-[0_16px_40px_rgba(16,42,35,0.09)] backdrop-blur-xl"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="inline-flex items-center gap-1.5 text-[11px] font-extrabold tracking-wide text-[#9A6E14]">
                            <Crown class="h-3.5 w-3.5 text-[#B87D14]" />
                            <span>{{ cms?.parent_dialog_title || 'Wali Murid SAANS?' }}</span>
                        </span>
                        <button
                            type="button"
                            @click="showParentDialog = false"
                            aria-label="Tutup dialog"
                            class="-mr-1 -mt-1 flex h-5 w-5 shrink-0 cursor-pointer items-center justify-center rounded-full text-[#7D8A87] transition hover:bg-slate-100 hover:text-[#14201E]"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <p class="mt-1.5 text-xs leading-relaxed text-[#4D5E5A]">
                        {{ cms?.parent_dialog_body || 'Wali Murid otomatis dapat 2 tiket Festival gratis & akses Kursi VVIP.' }}
                    </p>
                    <div class="mt-3 pt-0.5">
                        <Link
                            :href="waliMuridHref"
                            class="shadow-2xs inline-flex w-full items-center justify-center rounded-full bg-[#007B69] px-4 py-1.5 text-[11px] font-extrabold text-white transition hover:bg-[#006153]"
                        >
                            {{ waliMuridCtaLabel }}
                        </Link>
                    </div>
                </div>
            </div>
            <!-- Centerpiece -->
            <div class="mx-auto flex w-full max-w-4xl flex-1 flex-col items-center justify-center text-center">
                <img
                    src="/images/logo-galaksi.webp"
                    alt="Emblem Resmi GALAKSI Sekolah Alam Anak Saleh"
                    width="128"
                    height="128"
                    decoding="async"
                    fetchpriority="high"
                    class="h-24 w-24 object-contain drop-shadow-[0_12px_24px_rgba(142,101,18,0.16)] sm:h-28 sm:w-28 lg:h-32 lg:w-32"
                />

                <h1 class="text-galaksi-gold mt-4 max-w-4xl text-lg font-bold tracking-[-0.01em] sm:text-2xl lg:text-[27px] lg:leading-snug">
                    {{ staticEvent.tagline }}
                </h1>

                <!-- Event Date & Sleek Frosted Countdown Capsule -->
                <div class="mt-2.5 flex w-full flex-col items-center gap-2 sm:w-auto sm:flex-row sm:gap-3">
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#4D5E5A] sm:text-[13px]">
                        <Calendar class="h-3.5 w-3.5 text-[#007B69]" />
                        {{ cms?.event_date_label || 'Sabtu, 16 Januari 2027' }}
                    </span>

                    <div
                        v-if="visibility.home_sections.countdown"
                        class="inline-flex max-w-full items-center divide-x divide-[#E8E2D4] rounded-full bg-white/85 px-1 py-1 shadow-[0_4px_14px_rgba(16,42,35,0.04)] ring-1 ring-black/[0.05] backdrop-blur-sm sm:px-1.5"
                    >
                        <div
                            v-for="(val, label) in { Hari: countdown.days, Jam: countdown.hours, Menit: countdown.mins, Detik: countdown.secs }"
                            :key="label"
                            class="flex items-baseline gap-1 px-2 sm:px-3"
                        >
                            <span class="text-xs font-extrabold tabular-nums text-[#006858] sm:text-[13px]">
                                {{ String(val).padStart(2, '0') }}
                            </span>
                            <span class="text-[10px] font-medium text-[#7D8A87]">{{ label }}</span>
                        </div>
                    </div>
                </div>

                <!-- Refined Fixed-Height Compact Search Pill -->
                <form v-if="visibility.home_sections.ticket_lookup" @submit.prevent="submitLookup" class="mt-5 w-full max-w-md sm:max-w-lg">
                    <div
                        class="flex h-12 items-center gap-1.5 rounded-full border border-[#DCE5E2] bg-white pl-2 pr-1.5 shadow-[0_8px_24px_rgba(16,42,35,0.06)] backdrop-blur-sm transition-all focus-within:border-[#007B69] focus-within:shadow-[0_10px_28px_rgba(0,123,105,0.12)] focus-within:ring-2 focus-within:ring-[#007B69]/15"
                    >
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#EBF6F3] text-[#007B69]">
                            <Search class="h-4 w-4" />
                        </span>
                        <input
                            v-model="lookupForm.query"
                            type="text"
                            @input="lookupForm.clearErrors('query')"
                            placeholder="Cari kode tiket, No. HP, atau email..."
                            class="h-full min-w-0 flex-1 border-0 bg-transparent px-1.5 text-xs font-semibold text-[#14201E] placeholder-slate-400 shadow-none outline-none focus:ring-0 sm:text-[13px]"
                        />
                        <button
                            v-if="lookupForm.query.length > 0 || lookupForm.errors.query"
                            type="button"
                            @click="resetLookup"
                            aria-label="Reset pencarian"
                            class="flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 transition hover:bg-slate-200 hover:text-slate-800 active:scale-90"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="submit"
                            :disabled="lookupForm.processing || lookupForm.query.trim().length === 0"
                            class="shadow-xs flex h-9 shrink-0 cursor-pointer items-center justify-center rounded-full bg-[#007B69] px-5 text-xs font-extrabold text-white transition hover:bg-[#006153] active:scale-95 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400 disabled:shadow-none"
                        >
                            Cari
                        </button>
                    </div>

                    <div v-if="lookupForm.errors.query" class="mt-2.5 flex justify-center">
                        <div
                            class="shadow-2xs inline-flex max-w-full items-center gap-2 rounded-full bg-[#FFF7ED] py-1.5 pl-3.5 pr-2 text-[11px] font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA] sm:whitespace-nowrap"
                        >
                            <TriangleAlert class="h-3.5 w-3.5 shrink-0 text-[#D97706]" />
                            <span class="truncate">{{ lookupForm.errors.query }}</span>
                            <button
                                type="button"
                                @click="lookupForm.clearErrors('query')"
                                aria-label="Tutup pesan"
                                class="flex h-4 w-4 shrink-0 cursor-pointer items-center justify-center rounded-full text-[#B45309] transition hover:bg-[#FDE6CC]"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Mobile & Tablet: Compact App Squircle Shortcuts (< 1024px) -->
                <div class="mt-6 grid w-full max-w-md grid-cols-4 gap-2 sm:max-w-lg sm:gap-5 lg:hidden">
                    <Link href="/e-ticket?tier=FESTIVAL" class="group flex flex-col items-center gap-1 transition active:scale-95">
                        <div
                            class="shadow-2xs flex h-12 w-12 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69] ring-1 ring-[#007B69]/10 transition group-hover:bg-[#007B69] group-hover:text-white sm:h-14 sm:w-14"
                        >
                            <Ticket class="h-5 w-5" />
                        </div>
                        <span class="text-[11px] font-bold leading-tight text-[#14201E]">Festival</span>
                        <span class="text-[10px] font-semibold text-[#007B69]">Sisa {{ festivalTier.available_quota }}</span>
                    </Link>

                    <Link href="/e-ticket?tier=VIP2" class="group flex flex-col items-center gap-1 transition active:scale-95">
                        <div
                            class="shadow-2xs flex h-12 w-12 items-center justify-center rounded-2xl bg-[#E8F3FC] text-[#155E95] ring-1 ring-[#155E95]/10 transition group-hover:bg-[#155E95] group-hover:text-white sm:h-14 sm:w-14"
                        >
                            <Ticket class="h-5 w-5" />
                        </div>
                        <span class="text-[11px] font-bold leading-tight text-[#14201E]">VIP 2</span>
                        <span class="text-[10px] font-semibold text-[#155E95]">Sisa {{ vip2Tier.available_quota }}</span>
                    </Link>

                    <Link href="/e-ticket?tier=VIP1" class="group flex flex-col items-center gap-1 transition active:scale-95">
                        <div
                            class="shadow-2xs flex h-12 w-12 items-center justify-center rounded-2xl bg-[#FDECEC] text-[#B91C1C] ring-1 ring-[#B91C1C]/10 transition group-hover:bg-[#B91C1C] group-hover:text-white sm:h-14 sm:w-14"
                        >
                            <Ticket class="h-5 w-5" />
                        </div>
                        <span class="text-[11px] font-bold leading-tight text-[#14201E]">VIP 1</span>
                        <span class="text-[10px] font-semibold text-[#B91C1C]">Sisa {{ vip1Tier.available_quota }}</span>
                    </Link>

                    <Link href="/e-ticket?tier=VVIP" class="group flex flex-col items-center gap-1 transition active:scale-95">
                        <div
                            class="shadow-2xs flex h-12 w-12 items-center justify-center rounded-2xl bg-[#FCF2DC] text-[#B87D14] ring-1 ring-[#B87D14]/15 transition group-hover:bg-[#C88A1E] group-hover:text-white sm:h-14 sm:w-14"
                        >
                            <Armchair class="h-5 w-5" />
                        </div>
                        <span class="text-[11px] font-bold leading-tight text-[#14201E]">Kursi VVIP</span>
                        <span class="text-[10px] font-semibold text-[#B87D14]">Sisa {{ staticVvipStats.available }}</span>
                    </Link>
                </div>

                <!-- Mobile Wali Murid Quick Action Strip (< 1024px) -->
                <div
                    v-if="showParentDialog"
                    class="shadow-2xs border-[#007B69]/18 mt-5 flex w-full max-w-md items-center justify-between gap-3 rounded-3xl border bg-gradient-to-r from-white via-[#F6FBF9] to-[#FCF7EA] p-4 text-left lg:hidden"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69]">
                            <Crown class="h-4 w-4 text-[#B87D14]" />
                        </span>
                        <div class="min-w-0">
                            <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                                {{ cms?.parent_dialog_title || 'Wali Murid SAANS?' }}
                            </div>
                            <p class="mt-0.5 line-clamp-2 text-[11px] font-medium leading-snug text-[#4D5E5A]">
                                {{ cms?.parent_dialog_body || 'Otomatis dapat 2 tiket Festival gratis & akses Kursi VVIP.' }}
                            </p>
                        </div>
                    </div>
                    <Link
                        :href="waliMuridHref"
                        class="shadow-2xs shrink-0 rounded-full bg-[#007B69] px-3.5 py-2 text-[11px] font-extrabold text-white transition hover:bg-[#006153] active:scale-95"
                    >
                        {{ waliMuridCtaLabel }}
                    </Link>
                </div>

                <!-- Desktop: Unified Frosted Horizontal Action Dock (>= 1024px) -->
                <div
                    v-if="visibility.pages.eticket"
                    class="mt-7 hidden w-full max-w-4xl grid-cols-4 divide-x divide-[#EAE7DE] rounded-2xl bg-white/85 p-1.5 shadow-[0_12px_36px_rgba(0,94,80,0.06)] ring-1 ring-black/[0.05] backdrop-blur-md lg:grid"
                >
                    <Link
                        href="/e-ticket?tier=FESTIVAL"
                        class="group flex items-center gap-3 rounded-xl px-4 py-2.5 text-left transition hover:bg-[#F3FAF8]"
                    >
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#E3F4F0] text-[#007B69] transition group-hover:bg-[#007B69] group-hover:text-white"
                        >
                            <Ticket class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="truncate text-xs font-extrabold text-[#14201E]">Tiket Festival</div>
                            <div class="truncate text-[11px] font-medium text-[#60706D]">Sisa {{ festivalTier.available_quota }} kursi</div>
                        </div>
                    </Link>

                    <Link
                        href="/e-ticket?tier=VIP2"
                        class="group flex items-center gap-3 rounded-xl px-4 py-2.5 text-left transition hover:bg-[#F3F8FD]"
                    >
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#E8F3FC] text-[#155E95] transition group-hover:bg-[#155E95] group-hover:text-white"
                        >
                            <Ticket class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="truncate text-xs font-extrabold text-[#14201E]">VIP 2 (Umum)</div>
                            <div class="truncate text-[11px] font-medium text-[#60706D]">Sisa {{ vip2Tier.available_quota }} kursi</div>
                        </div>
                    </Link>

                    <Link
                        href="/e-ticket?tier=VIP1"
                        class="group flex items-center gap-3 rounded-xl px-4 py-2.5 text-left transition hover:bg-[#FEF4F4]"
                    >
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#FDECEC] text-[#B91C1C] transition group-hover:bg-[#B91C1C] group-hover:text-white"
                        >
                            <Ticket class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="truncate text-xs font-extrabold text-[#14201E]">VIP 1 (Umum)</div>
                            <div class="truncate text-[11px] font-medium text-[#60706D]">Sisa {{ vip1Tier.available_quota }} kursi</div>
                        </div>
                    </Link>

                    <Link
                        href="/e-ticket?tier=VVIP"
                        class="group flex items-center gap-3 rounded-xl px-4 py-2.5 text-left transition hover:bg-[#FDF9EE]"
                    >
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#FCF2DC] text-[#B87D14] transition group-hover:bg-[#C88A1E] group-hover:text-white"
                        >
                            <Armchair class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="truncate text-xs font-extrabold text-[#14201E]">Kursi VVIP</div>
                            <div class="truncate text-[11px] font-medium text-[#60706D]">
                                Wali Murid · {{ staticVvipStats.available }}/{{ staticVvipStats.total }} kursi
                            </div>
                        </div>
                    </Link>
                </div>
            </div>

            <!-- Integrated Clean Editorial Image Cards (Links to Dedicated Event / Venue / Bazar Information Pages) -->
            <div
                v-if="visibility.home_sections.info_cards && visibility.pages.informasi && promoCards.length > 0"
                id="jalur"
                class="mt-9 w-full lg:mt-11"
            >
                <div
                    class="no-scrollbar -mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-2 sm:gap-5 sm:overflow-visible sm:px-0 lg:grid-cols-3 lg:gap-6"
                >
                    <Link
                        v-for="(card, idx) in promoCards"
                        :key="card.title + idx"
                        :href="card.targetHref"
                        :class="[
                            'group relative flex h-44 min-w-[82%] shrink-0 snap-center items-end overflow-hidden rounded-2xl text-white shadow-[0_12px_30px_rgba(16,42,35,0.10)] active:scale-[0.99] sm:h-52 sm:min-w-0 lg:h-56',
                            idx === 0 ? 'bg-[#0B251F]' : idx === 1 ? 'bg-[#0D2136]' : 'bg-[#2E1B0C] sm:col-span-2 lg:col-span-1',
                        ]"
                    >
                        <img
                            :src="card.image"
                            :alt="card.title"
                            class="absolute inset-0 h-full w-full object-cover transition duration-700 group-hover:scale-105"
                        />
                        <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/25 to-transparent" />
                        <div class="relative z-10 flex w-full items-end justify-between gap-3 p-4 sm:p-5">
                            <div class="min-w-0">
                                <div class="truncate text-sm font-bold leading-snug sm:text-base">
                                    {{ card.title }}
                                </div>
                                <div class="mt-0.5 truncate text-xs text-white/80">
                                    {{ card.subtitle }}
                                </div>
                            </div>
                            <ArrowRight
                                class="mb-0.5 h-4 w-4 shrink-0 text-white/80 transition group-hover:translate-x-1 group-hover:text-[#F2C24E]"
                            />
                        </div>
                    </Link>
                </div>
            </div>
        </div>

        <!-- Seamless Content Area: Rundown, Perbedaan Kelas Kursi & Panduan Venue -->
        <div
            v-if="
                (visibility.home_sections.rundown && rundownItems.length > 0) ||
                visibility.home_sections.tiers ||
                (visibility.home_sections.venue_guides && venueGuides.length > 0)
            "
            id="kuota"
            class="mx-auto w-full max-w-[1520px] px-4 py-10 sm:px-8 lg:px-14 lg:py-14"
        >
            <div class="mb-8 flex flex-col justify-between gap-2 sm:flex-row sm:items-end">
                <div>
                    <span class="block text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Panduan Acara</span>
                    <h2 class="text-galaksi-gold mt-0.5 inline-block text-lg font-extrabold tracking-tight sm:text-2xl">
                        Rangkaian Acara, Pilihan Kursi &amp; Info Venue
                    </h2>
                </div>
                <span class="text-xs font-semibold text-[#60706D]">
                    {{ cms?.event_date_label || 'Sabtu, 16 Januari 2027' }} · {{ staticEvent.venue_name }}
                </span>
            </div>

            <div
                v-if="(visibility.home_sections.rundown && rundownItems.length > 0) || visibility.home_sections.tiers"
                class="grid grid-cols-1 gap-10 lg:grid-cols-12 lg:gap-14"
            >
                <!-- 1. Rangkaian Acara (Clean Editorial Timeline) -->
                <div
                    v-if="visibility.home_sections.rundown && rundownItems.length > 0"
                    :class="visibility.home_sections.tiers ? 'lg:col-span-5' : 'lg:col-span-12'"
                >
                    <h3 class="mb-5 text-xs font-extrabold uppercase tracking-[0.14em] text-[#006858]">Rangkaian Acara</h3>

                    <div
                        class="relative space-y-5 pl-6 before:absolute before:bottom-2 before:left-[5px] before:top-2 before:w-px before:bg-[#E4EAE7]"
                    >
                        <div v-for="(item, idx) in rundownItems" :key="item.time" class="relative">
                            <span
                                :class="[
                                    'absolute -left-6 top-1.5 h-2.5 w-2.5 rounded-full ring-4 ring-white',
                                    idx === 0 ? 'bg-[#007B69]' : idx === rundownItems.length - 1 ? 'bg-[#D4A024]' : 'bg-[#8FBDB4]',
                                ]"
                            />
                            <div class="text-[11px] font-extrabold tabular-nums text-[#007B69]">{{ item.time }}</div>
                            <div class="mt-0.5 text-sm font-bold text-[#14201E]">{{ item.title }}</div>
                            <p class="mt-0.5 text-xs leading-relaxed text-[#5C6B68]">{{ item.desc }}</p>
                        </div>
                    </div>
                </div>

                <!-- 2. Perbedaan Kelas & Posisi Kursi (Clean List Without Progress Bars) -->
                <div
                    v-if="visibility.home_sections.tiers"
                    :class="visibility.home_sections.rundown && rundownItems.length > 0 ? 'lg:col-span-7' : 'lg:col-span-12'"
                >
                    <h3 class="mb-3 text-xs font-extrabold uppercase tracking-[0.14em] text-[#006858]">Pilihan Kelas &amp; Posisi Kursi</h3>

                    <div class="divide-y divide-[#EEF1EF]">
                        <component
                            :is="visibility.pages.eticket ? Link : 'div'"
                            v-for="tier in tiersList"
                            :key="tier.id"
                            v-bind="visibility.pages.eticket ? { href: tierHref(tier.code) } : {}"
                            class="group flex items-center justify-between gap-4 py-3.5 transition first:pt-1.5 last:pb-1.5"
                        >
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span :class="['h-2.5 w-2.5 shrink-0 rounded-full', tierAccentColor(tier.wristband_color)]" />
                                    <span class="text-sm font-extrabold text-[#14201E] transition group-hover:text-[#007B69]">
                                        {{ tier.name }}
                                    </span>
                                    <Crown v-if="tier.pricing_type === 'donation'" class="h-3.5 w-3.5 shrink-0 text-[#D4A024]" />
                                    <span class="text-[11px] font-medium text-[#7D8A87]"> · {{ wristbandLabel(tier.wristband_color) }} </span>
                                </div>
                                <p class="mt-1 pl-[18px] text-xs text-[#546460]">
                                    {{ tierPositionNote(tier.code) }}
                                </p>
                            </div>

                            <div class="flex shrink-0 items-center gap-3 text-right">
                                <div>
                                    <template v-if="tier.code === 'FESTIVAL'">
                                        <div class="text-xs font-extrabold tabular-nums text-[#14201E]">
                                            {{ formatRupiah(tier.public_price > 0 ? tier.public_price : 50000) }}
                                        </div>
                                        <div class="text-[11px] text-[#007B69]">Umum · 2 Gratis Wali Murid</div>
                                    </template>
                                    <template v-else-if="tier.pricing_type === 'donation'">
                                        <div class="text-xs font-extrabold tabular-nums text-[#9A6E14]">Min. {{ formatRupiah(tier.min_price) }}</div>
                                        <div class="text-[11px] text-[#7D8A87]">Khusus Wali Murid · Paket 2 tiket</div>
                                    </template>
                                    <template v-else>
                                        <div class="text-xs font-extrabold tabular-nums text-[#14201E]">{{ formatRupiah(tier.public_price) }}</div>
                                        <div class="text-[11px] text-[#7D8A87]">Tiket Umum · per kursi</div>
                                    </template>
                                </div>
                                <ChevronRight
                                    v-if="visibility.pages.eticket"
                                    class="h-4 w-4 text-[#A3AEAB] transition group-hover:translate-x-0.5 group-hover:text-[#007B69]"
                                />
                            </div>
                        </component>
                    </div>

                    <p v-if="visibility.pages.parent_portal" class="mt-3 text-[11px] text-[#60706D]">
                        * Wali Murid SAANS otomatis mendapat 2 tiket Festival gratis, tarif khusus VIP 2 ({{
                            formatRupiah(vip2Tier.kk_upgrade_price)
                        }}) &amp; VIP 1 ({{ formatRupiah(vip1Tier.kk_upgrade_price) }}), serta akses Kursi VVIP setelah
                        <Link :href="waliMuridHref" class="font-bold text-[#007B69] underline-offset-2 hover:underline">Masuk Akun Wali Murid</Link>.
                    </p>
                </div>
            </div>

            <!-- 3. Info Venue & Panduan Hari-H -->
            <div
                v-if="visibility.home_sections.venue_guides && venueGuides.length > 0"
                class="mt-10 grid grid-cols-1 gap-6 border-t border-[#F0EFEA] pt-8 sm:grid-cols-3 lg:gap-10"
            >
                <div v-for="guide in venueGuides" :key="guide.key" class="flex items-start gap-3.5">
                    <div :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', guide.badgeClass]">
                        <MapPin v-if="guide.key === 'lokasi'" class="h-4 w-4" />
                        <Clock v-else-if="guide.key === 'gate'" class="h-4 w-4" />
                        <QrCode v-else class="h-4 w-4" />
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold text-[#14201E] sm:text-[13px]">{{ guide.title }}</div>
                        <p class="mt-0.5 text-xs leading-relaxed text-[#5C6B68]">{{ guide.desc }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seamless Content Area: Bazar F&B & Single Hub -->
        <div
            v-if="visibility.home_sections.bazar_showcase && tenantsList.length > 0"
            id="bazar"
            class="mx-auto w-full max-w-[1520px] px-4 py-10 sm:px-8 lg:px-14 lg:py-14"
        >
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <span class="block text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#C84B31]">{{
                        cms?.bazar_eyebrow || 'Expo Kuliner GALAKSI'
                    }}</span>
                    <h2 class="text-galaksi-gold mt-0.5 inline-block text-lg font-extrabold tracking-tight sm:text-2xl">
                        {{ cms?.bazar_heading || 'Bazar F&B & Kuliner' }}
                    </h2>
                    <p class="mt-0.5 text-xs text-[#546460] sm:text-sm">
                        {{ cms?.bazar_subheading || 'Pesan menu favorit lewat HP tanpa perlu mengantre di booth.' }}
                    </p>
                </div>
                <Link
                    v-if="visibility.pages.bazar"
                    href="/bazar"
                    class="shadow-xs inline-flex w-fit shrink-0 items-center gap-1.5 rounded-full bg-[#007B69] px-5 py-2.5 text-xs font-extrabold text-white transition hover:bg-[#006153]"
                >
                    <span>Lihat Semua Menu</span>
                    <ChevronRight class="h-4 w-4" />
                </Link>
            </div>

            <!-- Seamless Photographic Tenant & Menu Showcase -->
            <div class="mt-8 grid grid-cols-1 gap-8 md:grid-cols-2 lg:grid-cols-3 lg:gap-10">
                <div v-for="tenant in tenantsList" :key="tenant.id">
                    <div class="flex items-center justify-between gap-3 border-b border-[#EEF1EF] pb-3.5">
                        <div class="flex min-w-0 items-center gap-3">
                            <img
                                :src="tenantPhoto(tenant.name)"
                                :alt="tenant.name"
                                class="h-11 w-11 shrink-0 rounded-xl object-cover ring-1 ring-black/[0.06]"
                            />
                            <div class="min-w-0">
                                <div class="truncate text-sm font-extrabold text-[#14201E]">{{ tenant.name }}</div>
                                <div class="text-[11px] font-medium text-[#6E7C79]">{{ tenant.booth_number }} · {{ tenant.category }}</div>
                            </div>
                        </div>
                        <span
                            :class="[
                                'inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                tenant.is_open ? 'bg-[#E6F4F1] text-[#007B69]' : 'bg-rose-50 text-rose-600',
                            ]"
                        >
                            <span :class="['h-1.5 w-1.5 rounded-full', tenant.is_open ? 'bg-[#007B69]' : 'bg-rose-500']" />
                            {{ tenant.is_open ? 'Buka' : 'Tutup' }}
                        </span>
                    </div>

                    <div class="divide-y divide-[#F2F4F3] pl-14">
                        <component
                            :is="visibility.pages.bazar ? Link : 'div'"
                            v-for="menu in tenant.menu_preview"
                            :key="menu.id"
                            v-bind="visibility.pages.bazar ? { href: '/bazar' } : {}"
                            class="group/menu flex items-center justify-between gap-3 py-3 transition"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <div class="h-12 w-12 shrink-0 overflow-hidden rounded-xl bg-[#F5F4F0] ring-1 ring-black/[0.05] sm:h-14 sm:w-14">
                                    <img
                                        :src="menuPhoto(menu, tenant.name)"
                                        :alt="menu.name"
                                        class="h-full w-full object-cover transition duration-500 group-hover/menu:scale-105"
                                    />
                                </div>
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-[#14201E] transition group-hover/menu:text-[#007B69] sm:text-[13px]">
                                        {{ menu.name }}
                                    </div>
                                    <div class="mt-0.5 truncate text-[11px] text-[#7D8A87]">
                                        {{ menu.note || menu.description || tenant.category || 'Tersedia di bazar' }}
                                    </div>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-2.5">
                                <span class="text-xs font-extrabold tabular-nums text-[#14201E] sm:text-[13px]">
                                    {{ formatRupiah(menu.price) }}
                                </span>
                                <span
                                    v-if="visibility.pages.bazar"
                                    class="flex h-7 w-7 items-center justify-center rounded-full bg-[#F3F6F5] text-[#5C6B68] transition group-hover/menu:bg-[#007B69] group-hover/menu:text-white"
                                >
                                    <ChevronRight class="h-3.5 w-3.5" />
                                </span>
                            </div>
                        </component>
                    </div>
                </div>
            </div>
        </div>

        <!-- Seamless Sponsor Area (Pure Logos, Zero Pills/Badges) -->
        <div v-if="visibility.home_sections.sponsors" id="sponsor" class="mx-auto w-full max-w-[1520px] px-4 py-10 sm:px-8 lg:px-14 lg:py-14">
            <div class="text-center">
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">Sponsored By</span>
            </div>

            <!-- Main Sponsors -->
            <div class="mt-5 flex flex-wrap items-center justify-center gap-8 sm:gap-14">
                <img
                    v-for="sponsor in mainSponsors"
                    :key="sponsor.name"
                    :src="sponsor.image_path"
                    :alt="sponsor.name"
                    class="h-14 w-auto max-w-[190px] object-contain transition duration-300 hover:scale-105 sm:h-16"
                />
            </div>

            <!-- Collaboration Partners -->
            <div class="mt-8 text-center">
                <div class="text-[10px] font-bold uppercase tracking-[0.18em] text-[#7D8A87]">Collaboration Partners</div>
                <div class="mx-auto mt-5 flex max-w-4xl flex-wrap items-center justify-center gap-5 sm:gap-7">
                    <img
                        v-for="partner in partnerSponsors"
                        :key="partner.name"
                        :src="partner.image_path"
                        :alt="partner.name"
                        class="h-11 w-auto max-w-[115px] rounded-lg object-contain transition duration-300 hover:scale-105 sm:h-12"
                    />
                </div>
            </div>
        </div>
    </main>

    <!-- Clean Lookup Modal -->
    <div
        v-if="showLookupModal"
        class="backdrop-blur-xs fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
        @click.self="showLookupModal = false"
    >
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-extrabold text-[#14201E]">Cek e-Ticket Saya</h3>
                    <p class="mt-0.5 text-xs text-[#5C6B68]">Masukkan kode GLK-..., No. HP, email, atau nomor order Anda.</p>
                </div>
                <button
                    type="button"
                    @click="
                        showLookupModal = false;
                        lookupForm.clearErrors();
                    "
                    class="cursor-pointer rounded-lg p-1 text-[#6E7C79] hover:bg-[#F3F4F6]"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <form @submit.prevent="submitLookup" class="mt-4 space-y-3">
                <div
                    class="flex items-center gap-1.5 rounded-xl border border-[#E2E4E3] bg-[#F8F9FA] pr-2 focus-within:border-[#007B69] focus-within:bg-white"
                >
                    <input
                        v-model="lookupForm.query"
                        type="text"
                        required
                        @input="lookupForm.clearErrors('query')"
                        placeholder="Contoh: GLK-AB12CD atau 0812..."
                        class="w-full border-0 bg-transparent px-3.5 py-2.5 text-sm text-[#14201E] outline-none focus:ring-0"
                    />
                    <button
                        v-if="lookupForm.query.length > 0 || lookupForm.errors.query"
                        type="button"
                        @click="resetLookup"
                        class="shrink-0 cursor-pointer rounded-lg px-2 py-1 text-xs font-bold text-[#60706D] hover:bg-[#ECEFEF]"
                    >
                        Reset
                    </button>
                </div>
                <div
                    v-if="lookupForm.errors.query"
                    class="flex items-center justify-between gap-2 rounded-xl bg-[#FFF7ED] px-3 py-2 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                >
                    <div class="flex min-w-0 items-center gap-1.5">
                        <TriangleAlert class="h-3.5 w-3.5 shrink-0 text-[#D97706]" />
                        <span class="truncate">{{ lookupForm.errors.query }}</span>
                    </div>
                    <button
                        type="button"
                        @click="lookupForm.clearErrors('query')"
                        aria-label="Tutup pesan"
                        class="flex h-4 w-4 shrink-0 cursor-pointer items-center justify-center rounded-full text-[#B45309] hover:bg-[#FDE6CC]"
                    >
                        <X class="h-3 w-3" />
                    </button>
                </div>
                <button
                    type="submit"
                    :disabled="lookupForm.processing"
                    class="w-full cursor-pointer rounded-xl bg-[#007B69] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#006153] disabled:opacity-50"
                >
                    {{ lookupForm.processing ? 'Mencari...' : 'Buka Portal Tiket Saya' }}
                </button>
            </form>
        </div>
    </div>
</template>
