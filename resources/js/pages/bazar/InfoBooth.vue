<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Compass,
    KeyRound,
    LayoutGrid,
    MapPin,
    Plus,
    QrCode,
    Sparkles,
    Store,
    Trash2,
    TriangleAlert,
    Truck,
    UtensilsCrossed,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface BoothSlot {
    code: string;
    status: 'available' | 'occupied' | 'pending';
    tenant_name: string | null;
    tenant_category: string | null;
    is_open: boolean;
    menu_count: number;
}

interface BoothZone {
    code: string;
    title: string;
    booths: string;
    dotClass: string;
    available_count: number;
    occupied_count: number;
    total_count: number;
    slots: BoothSlot[];
}

interface AvailableBoothOption {
    code: string;
    zone: string;
    zone_title: string;
}

interface RegisteredTenantSummary {
    code: string;
    name: string;
    category: string;
    booth_number?: string;
    operator_name: string;
    operator_email: string;
    menu_count: number;
}

interface Props {
    event?: {
        id?: number;
        name: string;
        venue_name?: string | null;
        commission_percent?: number;
    };
    hubs?: Array<{ id: number; code: string; name: string; zone_note: string | null }>;
    boothZones?: BoothZone[];
    availableBooths?: AvailableBoothOption[];
    boothSummary?: {
        total: number;
        occupied: number;
        pending: number;
        available: number;
    };
    cms?: {
        organizer_name?: string;
        infobooth_headline?: string;
        infobooth_subheadline?: string;
    };
    registeredTenant?: RegisteredTenantSummary | null;
}

const props = defineProps<Props>();

const eventMeta = computed(() => ({
    name: props.event?.name || 'GALAKSI 2027',
    tagline: 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
    venueName: props.event?.venue_name || 'Graha Cakrawala UM',
    commissionPercent: props.event?.commission_percent ?? 10,
    hubName: props.hubs?.[0]?.name || 'Hub Bazar Utama',
    hubNote: props.hubs?.[0]?.zone_note || 'Lobby Selatan Graha Cakrawala',
}));

const zones = computed<BoothZone[]>(() => props.boothZones || []);
const emptyBooths = computed<AvailableBoothOption[]>(() => props.availableBooths || []);
const summary = computed(() => ({
    total: props.boothSummary?.total ?? 28,
    occupied: props.boothSummary?.occupied ?? 0,
    pending: props.boothSummary?.pending ?? 0,
    available: props.boothSummary?.available ?? emptyBooths.value.length,
}));

const selectedSlot = ref<BoothSlot | null>(null);

function emptyCodesForZone(zone: BoothZone): string {
    const empty = zone.slots.filter((s) => s.status === 'available').map((s) => s.code);
    return empty.length > 0 ? empty.join(', ') : 'Tidak ada slot kosong';
}

const categoryOptions = ['Makanan Berat', 'Minuman & Pastry', 'Dessert & Camilan', 'UMKM & Kreatif'] as const;

const form = useForm({
    name: '',
    category: 'Makanan Berat',
    preferred_booth: '',
    redirect_to: 'info-booth',
    description: '',
    operator_name: '',
    operator_phone: '',
    operator_email: '',
    operator_password: '',
    menus: [{ name: '', price: 20000, description: '' }],
});

function pickBoothForRegistration(code: string, zoneTitle?: string) {
    form.preferred_booth = code;
    if (zoneTitle) {
        const matchCat = categoryOptions.find((c) => zoneTitle.toLowerCase().includes(c.split(' ')[0].toLowerCase()));
        if (matchCat) {
            form.category = matchCat;
        }
    }
    const el = document.getElementById('form-daftar-tenant');
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function handleSlotClick(slot: BoothSlot, zone: BoothZone) {
    selectedSlot.value = slot;
    if (slot.status === 'available') {
        pickBoothForRegistration(slot.code, zone.title);
    }
}

function addMenuRow() {
    if (form.menus.length >= 5) return;
    form.menus.push({ name: '', price: 20000, description: '' });
}

function removeMenuRow(index: number) {
    if (form.menus.length <= 1) return;
    form.menus.splice(index, 1);
}

function submitRegistration() {
    form.post('/daftar-tenant', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.preferred_booth = '';
            form.redirect_to = 'info-booth';
            form.menus = [{ name: '', price: 20000, description: '' }];
        },
    });
}

const tenantHighlights = [
    {
        key: 'hub',
        title: 'Terintegrasi dengan Runner & Hub Bazar',
        desc: 'Pesanan dari menu Bazar F&B masuk ke dashboard tenant. Saat selesai disiapkan, runner panitia mengantar ke Hub Bazar Utama.',
        badgeClass: 'bg-[#E3F4F0] text-[#007B69]',
    },
    {
        key: 'qris',
        title: 'Pembayaran QRIS Otomatis',
        desc: 'Pembeli bayar langsung via HP tanpa antre kembalian di booth. Omzet dan komisi tercatat otomatis per tenant.',
        badgeClass: 'bg-[#FCF2DC] text-[#B87D14]',
    },
    {
        key: 'portal',
        title: 'Portal Kasir Khusus Tenant',
        desc: 'Email & kata sandi yang didaftarkan langsung menjadi akun login Portal Tenant setelah disetujui oleh panitia.',
        badgeClass: 'bg-[#E8F3FC] text-[#155E95]',
    },
];

const activeMobileZone = ref<string>('ALL');
</script>

<template>
    <Head title="Info Booth, Denah &amp; Pendaftaran Tenant GALAKSI 2027 - SAANS" />

    <main class="relative z-10 mx-auto w-full max-w-xl space-y-4 px-4 pb-24 pt-4 lg:max-w-[1520px] lg:space-y-0 lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Mobile Quick Action Row (< 1024px) -->
        <div class="grid grid-cols-2 gap-2.5 lg:hidden">
            <Link
                href="/bazar"
                class="shadow-2xs inline-flex h-10 items-center justify-center gap-1.5 rounded-2xl border border-slate-200/80 bg-white px-4 text-xs font-extrabold text-[#006858] transition active:scale-95"
            >
                <UtensilsCrossed class="h-3.5 w-3.5" />
                <span>Menu Bazar F&amp;B</span>
            </Link>
            <a
                href="#form-daftar-tenant"
                class="shadow-xs inline-flex h-10 items-center justify-center gap-1.5 rounded-2xl bg-[#007B69] px-4 text-xs font-extrabold text-white transition active:scale-95"
            >
                <Store class="h-3.5 w-3.5 text-[#F2C24E]" />
                <span>Daftar Tenant</span>
            </a>
        </div>

        <!-- Desktop Hero Intro (>= 1024px) -->
        <div class="hidden flex-row items-end justify-between gap-6 border-b border-[#EFECE4] pb-7 lg:flex">
            <div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]"> Zona, Denah &amp; Kemitraan Tenant </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">
                    {{ cms?.infobooth_headline || 'Info Booth, Denah & Pendaftaran Tenant' }}
                </h1>
                <p class="mt-2 max-w-2xl text-xs leading-relaxed text-[#546460] sm:text-sm">
                    {{
                        cms?.infobooth_subheadline ||
                        'Pantau ketersediaan booth per zona, cek nomor booth yang masih kosong pada denah area bazar, dan daftarkan tenant Anda langsung di sini.'
                    }}
                </p>
            </div>

            <div class="grid w-full grid-cols-2 gap-2.5 sm:flex sm:w-auto sm:flex-wrap sm:items-center">
                <Link
                    href="/bazar"
                    class="inline-flex items-center justify-center gap-1.5 rounded-full bg-white px-4 py-2.5 text-xs font-bold text-[#006858] ring-1 ring-[#007B69]/25 transition hover:bg-[#EBF6F3] active:scale-95 sm:py-2"
                >
                    <UtensilsCrossed class="h-3.5 w-3.5" />
                    <span>Menu Bazar F&amp;B</span>
                </Link>
                <a
                    href="#form-daftar-tenant"
                    class="shadow-xs inline-flex items-center justify-center gap-1.5 rounded-full bg-[#007B69] px-4 py-2.5 text-xs font-extrabold text-white transition hover:bg-[#006153] active:scale-95 sm:px-5 sm:py-2"
                >
                    <Store class="h-3.5 w-3.5 text-[#F2C24E]" />
                    <span>Daftar Tenant</span>
                </a>
            </div>
        </div>

        <!-- 1. Ketersediaan Booth Summary Cards (Horizontal Strip on Mobile, 4-col on Desktop) -->
        <section class="no-scrollbar flex gap-2.5 overflow-x-auto pb-0.5 lg:mt-7 lg:grid lg:grid-cols-4 lg:gap-6 lg:overflow-visible">
            <div
                class="shadow-2xs min-w-[138px] shrink-0 rounded-2xl border border-slate-200/80 bg-white p-3.5 lg:min-w-0 lg:border-0 lg:bg-white/95 lg:p-5 lg:shadow-[0_8px_24px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
            >
                <div class="text-[10px] font-bold uppercase tracking-wider text-[#6E7C79] lg:text-[11px]">Total Kapasitas</div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-[#14201E] lg:mt-1.5 lg:text-3xl">{{ summary.total }}</div>
                <div class="mt-0.5 text-[10px] text-[#60706D] lg:text-[11px]">4 zona bazar</div>
            </div>

            <div
                class="shadow-2xs min-w-[138px] shrink-0 rounded-2xl border border-[#007B69]/25 bg-[#EBF6F3] p-3.5 lg:min-w-0 lg:border-0 lg:bg-[#EBF6F3]/80 lg:p-5 lg:shadow-[0_8px_24px_rgba(0,123,105,0.06)] lg:ring-1 lg:ring-[#007B69]/20"
            >
                <div class="text-[10px] font-bold uppercase tracking-wider text-[#006858] lg:text-[11px]">Masih Kosong</div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-[#005E50] lg:mt-1.5 lg:text-3xl">{{ summary.available }}</div>
                <div class="mt-0.5 text-[10px] font-medium text-[#006858] lg:text-[11px]">Siap dipilih</div>
            </div>

            <div
                class="shadow-2xs min-w-[138px] shrink-0 rounded-2xl border border-slate-200/80 bg-white p-3.5 lg:min-w-0 lg:border-0 lg:bg-white/95 lg:p-5 lg:shadow-[0_8px_24px_rgba(16,42,35,0.04)] lg:ring-1 lg:ring-black/[0.06]"
            >
                <div class="text-[10px] font-bold uppercase tracking-wider text-[#6E7C79] lg:text-[11px]">Sudah Terisi</div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-[#14201E] lg:mt-1.5 lg:text-3xl">{{ summary.occupied }}</div>
                <div class="mt-0.5 text-[10px] text-[#60706D] lg:text-[11px]">Tenant aktif</div>
            </div>

            <div
                class="shadow-2xs min-w-[138px] shrink-0 rounded-2xl border border-[#EAE0C8] bg-[#FAF6EC] p-3.5 lg:min-w-0 lg:border-0 lg:p-5 lg:shadow-[0_8px_24px_rgba(154,110,20,0.05)] lg:ring-1 lg:ring-[#EAE0C8]"
            >
                <div class="text-[10px] font-bold uppercase tracking-wider text-[#9A6E14] lg:text-[11px]">Menunggu ACC</div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-[#8A5F0D] lg:mt-1.5 lg:text-3xl">{{ summary.pending }}</div>
                <div class="mt-0.5 text-[10px] text-[#7B5D1F] lg:text-[11px]">Verifikasi</div>
            </div>
        </section>

        <!-- 2. Denah Booth Area Bazar -->
        <section
            class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 lg:mt-8 lg:border-0 lg:bg-white/95 lg:p-7 lg:shadow-[0_14px_40px_rgba(16,42,35,0.05)] lg:ring-1 lg:ring-black/[0.06]"
        >
            <div class="flex flex-col justify-between gap-4 border-b border-[#F0EFEA] pb-4 lg:flex-row lg:items-center">
                <div>
                    <span class="inline-flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                        <Compass class="h-3.5 w-3.5" />
                        Denah Lokasi Area Bazar
                    </span>
                    <h2 class="mt-0.5 text-base font-extrabold text-[#14201E] sm:text-lg">Denah Booth Graha Cakrawala UM</h2>
                    <p class="mt-0.5 text-xs text-[#60706D]">
                        Arahkan atau klik kotak booth pada denah untuk melihat tenant pengisi atau memilih slot yang masih kosong.
                    </p>
                </div>

                <!-- Map Legend -->
                <div class="flex flex-wrap items-center gap-3 text-[11px] font-semibold text-[#4D5E5A]">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3.5 w-3.5 rounded border border-dashed border-[#007B69] bg-[#F5FBF9]" />
                        Kosong (Tersedia)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3.5 w-3.5 rounded bg-[#064E3B]" />
                        Terisi Tenant
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3.5 w-3.5 rounded bg-[#F59E0B]/30 ring-1 ring-[#D97706]/50" />
                        Menunggu ACC
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-3.5 w-3.5 rounded bg-[#FCF2DC] ring-2 ring-[#D4A024]" />
                        Dipilih untuk Daftar
                    </span>
                </div>
            </div>

            <!-- Architectural Stage & Hub Reference Bar -->
            <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div
                    class="flex items-center justify-center gap-2 rounded-2xl bg-[#14201E] px-4 py-3 text-center text-xs font-extrabold tracking-wide text-[#F2C24E]"
                >
                    <Sparkles class="h-4 w-4 shrink-0" />
                    <span>ARAH PANGGUNG UTAMA &amp; HALL GRAHA CAKRAWALA</span>
                </div>
                <div
                    class="flex items-center justify-center gap-2 rounded-2xl bg-[#EBF6F3] px-4 py-3 text-center text-xs font-extrabold text-[#005E50] ring-1 ring-[#007B69]/20"
                >
                    <MapPin class="h-4 w-4 shrink-0 text-[#007B69]" />
                    <span>TITIK HUB BAZAR UTAMA · {{ eventMeta.hubNote }}</span>
                </div>
            </div>

            <!-- Mobile Zone Filter Pills (< 1024px) -->
            <div class="no-scrollbar mt-4 flex gap-1.5 overflow-x-auto pb-0.5 lg:hidden">
                <button
                    type="button"
                    @click="activeMobileZone = 'ALL'"
                    :class="[
                        'h-8 shrink-0 cursor-pointer rounded-full px-3.5 text-[11px] font-extrabold transition',
                        activeMobileZone === 'ALL' ? 'bg-[#007B69] text-white' : 'bg-[#F3F5F4] text-slate-600',
                    ]"
                >
                    Semua Zona
                </button>
                <button
                    v-for="zone in zones"
                    :key="`mob-z-${zone.code}`"
                    type="button"
                    @click="activeMobileZone = zone.code"
                    :class="[
                        'h-8 shrink-0 cursor-pointer rounded-full px-3.5 text-[11px] font-extrabold transition',
                        activeMobileZone === zone.code ? 'bg-[#007B69] text-white' : 'bg-[#F3F5F4] text-slate-600',
                    ]"
                >
                    {{ zone.code }} ({{ zone.available_count }})
                </button>
            </div>

            <!-- Floor Plan Grid (4 Zones) -->
            <div class="mt-4 grid grid-cols-1 gap-4 lg:mt-6 lg:grid-cols-2 lg:gap-5">
                <div
                    v-for="zone in zones"
                    :key="zone.code"
                    :class="[
                        'rounded-2xl border border-[#E8ECEA] bg-[#FAFBF9] p-4 sm:p-5',
                        activeMobileZone !== 'ALL' && activeMobileZone !== zone.code ? 'hidden lg:block' : '',
                    ]"
                >
                    <div class="flex items-center justify-between gap-3 border-b border-[#E8ECEA] pb-3">
                        <div class="flex items-center gap-2.5">
                            <span :class="['h-2.5 w-2.5 rounded-full', zone.dotClass]" />
                            <div>
                                <div class="text-xs font-extrabold text-[#14201E] sm:text-sm">{{ zone.code }} · {{ zone.title }}</div>
                                <div class="text-[11px] font-medium text-[#60706D]">
                                    Nomor: {{ zone.booths }} ·
                                    <span class="font-semibold text-[#006858]">Kosong: {{ emptyCodesForZone(zone) }}</span>
                                </div>
                            </div>
                        </div>
                        <span class="rounded-full bg-white px-3 py-1 text-[11px] font-bold text-[#006858] ring-1 ring-black/[0.06]">
                            {{ zone.available_count }} / {{ zone.total_count }} Kosong
                        </span>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3 md:grid-cols-4">
                        <button
                            v-for="slot in zone.slots"
                            :key="slot.code"
                            type="button"
                            @click="handleSlotClick(slot, zone)"
                            :class="[
                                'flex min-h-[78px] cursor-pointer flex-col justify-between rounded-xl p-2.5 text-left transition',
                                slot.status === 'occupied'
                                    ? 'shadow-xs bg-[#064E3B] text-white hover:bg-[#053D2F]'
                                    : slot.status === 'pending'
                                      ? 'border border-[#F59E0B]/50 bg-[#FFF7ED] text-[#9A4D10]'
                                      : form.preferred_booth === slot.code
                                        ? 'border-2 border-[#D4A024] bg-[#FCF2DC] text-[#7A5208] shadow-sm'
                                        : 'border border-dashed border-[#007B69]/45 bg-white text-[#14201E] hover:border-[#007B69] hover:bg-[#EBF6F3]',
                            ]"
                        >
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-mono text-xs font-extrabold">{{ slot.code }}</span>
                                <span
                                    v-if="slot.status === 'available'"
                                    :class="[
                                        'rounded-full px-1.5 py-0.5 text-[9px] font-extrabold uppercase',
                                        form.preferred_booth === slot.code ? 'bg-[#D4A024] text-white' : 'bg-[#E6F4F1] text-[#006858]',
                                    ]"
                                >
                                    {{ form.preferred_booth === slot.code ? 'Dipilih' : 'Kosong' }}
                                </span>
                                <span
                                    v-else-if="slot.status === 'pending'"
                                    class="rounded-full bg-[#FDE6CC] px-1.5 py-0.5 text-[9px] font-extrabold uppercase text-[#9A4D10]"
                                >
                                    ACC
                                </span>
                                <span v-else :class="['h-2 w-2 rounded-full', slot.is_open ? 'bg-[#34D399]' : 'bg-rose-400']" />
                            </div>

                            <div class="mt-2">
                                <div v-if="slot.status === 'occupied'" class="line-clamp-2 text-[11px] font-bold leading-tight text-white/95">
                                    {{ slot.tenant_name }}
                                </div>
                                <div v-else-if="slot.status === 'pending'" class="line-clamp-1 text-[10px] font-semibold text-[#9A4D10]">
                                    {{ slot.tenant_name || 'Menunggu ACC' }}
                                </div>
                                <div v-else class="text-[10px] font-semibold text-[#546460]">Klik untuk pilih</div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Selected Slot Detail Bar -->
            <div
                v-if="selectedSlot"
                class="mt-5 flex flex-col justify-between gap-3 rounded-2xl bg-[#FAF6EC] px-4 py-3 text-xs ring-1 ring-[#EAE0C8] sm:flex-row sm:items-center"
            >
                <div class="flex items-center gap-2.5">
                    <LayoutGrid class="h-4 w-4 shrink-0 text-[#9A6E14]" />
                    <span v-if="selectedSlot.status === 'occupied'">
                        <strong>Booth {{ selectedSlot.code }}</strong> ditempati oleh <strong>{{ selectedSlot.tenant_name }}</strong> ({{
                            selectedSlot.tenant_category || 'Kuliner'
                        }}
                        · {{ selectedSlot.menu_count }} menu).
                    </span>
                    <span v-else-if="selectedSlot.status === 'pending'">
                        <strong>Booth {{ selectedSlot.code }}</strong> sedang diajukan oleh <strong>{{ selectedSlot.tenant_name }}</strong> dan
                        menunggu verifikasi panitia.
                    </span>
                    <span v-else>
                        <strong>Booth {{ selectedSlot.code }}</strong> masih <strong>KOSONG</strong> dan telah dipilih pada formulir pendaftaran
                        tenant di bawah.
                    </span>
                </div>
                <Link
                    v-if="selectedSlot.status === 'occupied'"
                    href="/bazar"
                    class="inline-flex w-fit shrink-0 items-center rounded-full bg-[#007B69] px-4 py-1.5 text-[11px] font-bold text-white transition hover:bg-[#006153]"
                >
                    Pesan Menu Tenant Ini →
                </Link>
            </div>
        </section>

        <!-- 4. Formulir Pendaftaran Tenant (Khusus di Menu Info Booth, Terpisah dari Sponsor) -->
        <section id="form-daftar-tenant" class="mt-12 scroll-mt-24 border-t border-[#F0EFEA] pt-10">
            <div class="grid grid-cols-1 gap-10 lg:grid-cols-12 lg:gap-12">
                <!-- Left Column: Alur & Keunggulan Tenant -->
                <div class="lg:col-span-5">
                    <span class="block text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#006858]"> Pendaftaran Tenant Bazar </span>
                    <h2 class="text-galaksi-gold mt-1 inline-block text-xl font-extrabold tracking-tight sm:text-2xl">
                        Buka Booth Usaha di {{ eventMeta.name }}
                    </h2>
                    <p class="mt-2 text-xs leading-relaxed text-[#546460] sm:text-sm">
                        Pilih nomor booth yang masih kosong pada denah, isi data usaha serta minimal 1 produk/menu, dan akun kasir Tenant Anda akan
                        siap setelah disetujui panitia.
                    </p>

                    <div class="mt-6 space-y-5">
                        <div v-for="item in tenantHighlights" :key="item.key" class="flex items-start gap-4">
                            <div :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', item.badgeClass]">
                                <Truck v-if="item.key === 'hub'" class="h-4 w-4" />
                                <QrCode v-else-if="item.key === 'qris'" class="h-4 w-4" />
                                <KeyRound v-else class="h-4 w-4" />
                            </div>
                            <div>
                                <div class="text-xs font-extrabold text-[#14201E] sm:text-sm">{{ item.title }}</div>
                                <p class="mt-0.5 text-xs leading-relaxed text-[#5C6B68]">{{ item.desc }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 rounded-2xl bg-[#FAF6EC] px-4 py-3.5 text-xs text-[#6E561C] ring-1 ring-[#EAE0C8]">
                        <strong>Kontribusi Sistem Bazar:</strong> {{ eventMeta.commissionPercent }}% dari transaksi F&amp;B online digunakan untuk
                        operasional kurir runner &amp; Hub Bazar Utama.
                    </div>
                </div>

                <!-- Right Column: Form -->
                <div class="lg:col-span-7">
                    <div class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-8">
                        <div v-if="registeredTenant" class="py-4 text-center">
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#E6F4F1] text-[#007B69]">
                                <CheckCircle2 class="h-6 w-6" />
                            </div>
                            <h3 class="mt-4 text-lg font-extrabold text-[#14201E]">Pendaftaran Tenant Berhasil Terkirim</h3>
                            <p class="mt-1.5 text-xs leading-relaxed text-[#546460] sm:text-sm">
                                Usaha <strong>{{ registeredTenant.name }}</strong> (kode
                                <span class="font-mono font-bold text-[#006858]">{{ registeredTenant.code }}</span
                                >) telah tercatat dengan {{ registeredTenant.menu_count }} menu awal dan menunggu konfirmasi penempatan booth dari
                                panitia.
                            </p>

                            <div class="mx-auto mt-5 max-w-md rounded-2xl bg-[#FAFBF9] p-4 text-left text-xs ring-1 ring-black/[0.05]">
                                <div class="flex justify-between py-1">
                                    <span class="text-[#6E7C79]">Pengajuan Booth</span>
                                    <span class="font-extrabold text-[#005E50]">{{ registeredTenant.booth_number || 'Menunggu Penempatan' }}</span>
                                </div>
                                <div class="flex justify-between py-1">
                                    <span class="text-[#6E7C79]">Email Login Kasir</span>
                                    <span class="font-bold text-[#14201E]">{{ registeredTenant.operator_email }}</span>
                                </div>
                                <div class="flex justify-between py-1">
                                    <span class="text-[#6E7C79]">Kategori</span>
                                    <span class="font-bold text-[#14201E]">{{ registeredTenant.category }}</span>
                                </div>
                                <div class="flex justify-between py-1">
                                    <span class="text-[#6E7C79]">Status Akun</span>
                                    <span class="font-bold text-[#9A6E14]">Menunggu Persetujuan Panitia</span>
                                </div>
                            </div>

                            <div class="mt-6 flex flex-wrap justify-center gap-3">
                                <Link
                                    href="/bazar"
                                    class="rounded-full bg-[#EBF6F3] px-5 py-2 text-xs font-bold text-[#006858] transition hover:bg-[#007B69] hover:text-white"
                                >
                                    Lihat Katalog Bazar F&amp;B
                                </Link>
                                <Link
                                    href="/login?role=tenant"
                                    class="rounded-full bg-[#007B69] px-5 py-2 text-xs font-bold text-white transition hover:bg-[#006153]"
                                >
                                    Portal Login Tenant
                                </Link>
                            </div>
                        </div>

                        <form v-else @submit.prevent="submitRegistration" class="space-y-5">
                            <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-3.5">
                                <div>
                                    <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]"> Formulir Tenant Bazar </span>
                                    <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">Daftarkan Usaha &amp; Pilih Nomor Booth</h3>
                                </div>
                                <Store class="h-5 w-5 text-[#007B69]" />
                            </div>

                            <!-- Preferred Booth Picker -->
                            <div>
                                <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Pilih Nomor Booth Kosong</label>
                                <select
                                    v-model="form.preferred_booth"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-xs font-semibold text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                >
                                    <option value="">Biar Panitia Menentukan Booth Kosong</option>
                                    <option v-for="slot in emptyBooths" :key="slot.code" :value="slot.code">
                                        Booth {{ slot.code }} — {{ slot.zone }} ({{ slot.zone_title }})
                                    </option>
                                </select>
                                <p v-if="form.errors.preferred_booth" class="mt-1 text-[11px] font-semibold text-rose-600">
                                    {{ form.errors.preferred_booth }}
                                </p>
                            </div>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nama Usaha / Booth</label>
                                    <input
                                        v-model="form.name"
                                        type="text"
                                        required
                                        placeholder="Contoh: Dapur Nenek SAANS"
                                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                    />
                                    <p v-if="form.errors.name" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.name }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Kategori Booth</label>
                                    <select
                                        v-model="form.category"
                                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                    >
                                        <option v-for="cat in categoryOptions" :key="cat" :value="cat">{{ cat }}</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Deskripsi Singkat Booth (Opsional)</label>
                                <input
                                    v-model="form.description"
                                    type="text"
                                    placeholder="Misal: Aneka minuman segar & camilan sehat anak"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                />
                            </div>

                            <div class="border-t border-[#F0EFEA] pt-4">
                                <div class="mb-3 text-xs font-extrabold text-[#14201E]">Data Penanggung Jawab &amp; Akun Kasir</div>
                                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nama Penanggung Jawab</label>
                                        <input
                                            v-model="form.operator_name"
                                            type="text"
                                            required
                                            placeholder="Nama pengelola"
                                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nomor WhatsApp / HP</label>
                                        <input
                                            v-model="form.operator_phone"
                                            type="tel"
                                            required
                                            placeholder="0812xxxxxxxx"
                                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Email Login Kasir</label>
                                        <input
                                            v-model="form.operator_email"
                                            type="email"
                                            required
                                            placeholder="kasir@usaha.com"
                                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                        />
                                        <p v-if="form.errors.operator_email" class="mt-1 text-[11px] font-semibold text-rose-600">
                                            {{ form.errors.operator_email }}
                                        </p>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Kata Sandi Akun (Min. 6 Karakter)</label>
                                        <input
                                            v-model="form.operator_password"
                                            type="password"
                                            required
                                            placeholder="Minimal 6 karakter"
                                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="border-t border-[#F0EFEA] pt-4">
                                <div class="mb-3 flex items-center justify-between">
                                    <div>
                                        <div class="text-xs font-extrabold text-[#14201E]">Daftar Menu / Produk Utama (Maks. 5)</div>
                                        <div class="text-[11px] text-[#6E7C79]">Dapat dilengkapi kembali setelah disetujui panitia.</div>
                                    </div>
                                    <button
                                        v-if="form.menus.length < 5"
                                        type="button"
                                        @click="addMenuRow"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-[#EBF6F3] px-3 py-1 text-[11px] font-bold text-[#006858] transition hover:bg-[#007B69] hover:text-white"
                                    >
                                        <Plus class="h-3 w-3" />
                                        Tambah Menu
                                    </button>
                                </div>

                                <div class="space-y-2.5">
                                    <div
                                        v-for="(menu, idx) in form.menus"
                                        :key="idx"
                                        class="grid grid-cols-1 gap-2 rounded-2xl bg-[#FAFBF9] p-3 ring-1 ring-black/[0.04] sm:grid-cols-12 sm:items-center"
                                    >
                                        <input
                                            v-model="menu.name"
                                            type="text"
                                            required
                                            :placeholder="`Nama menu #${idx + 1}`"
                                            class="rounded-xl border border-[#DCE3E0] bg-white px-3 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] sm:col-span-5"
                                        />
                                        <input
                                            v-model.number="menu.price"
                                            type="number"
                                            min="1000"
                                            step="500"
                                            required
                                            placeholder="Harga Rp"
                                            class="rounded-xl border border-[#DCE3E0] bg-white px-3 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] sm:col-span-3"
                                        />
                                        <input
                                            v-model="menu.description"
                                            type="text"
                                            placeholder="Catatan singkat"
                                            class="rounded-xl border border-[#DCE3E0] bg-white px-3 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] sm:col-span-3"
                                        />
                                        <button
                                            v-if="form.menus.length > 1"
                                            type="button"
                                            @click="removeMenuRow(idx)"
                                            class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full text-rose-500 transition hover:bg-rose-50 sm:col-span-1 sm:justify-self-center"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="Object.keys(form.errors).length > 0"
                                class="flex items-center gap-2 rounded-xl bg-[#FFF7ED] px-3 py-2 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                            >
                                <TriangleAlert class="h-3.5 w-3.5 shrink-0 text-[#D97706]" />
                                <span>{{ Object.values(form.errors)[0] }}</span>
                            </div>

                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-6 py-3 text-xs font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:opacity-60 sm:text-sm"
                            >
                                <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                                <span>{{ form.processing ? 'Mengirim Pendaftaran...' : 'Kirim Pendaftaran Tenant' }}</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </main>
</template>
