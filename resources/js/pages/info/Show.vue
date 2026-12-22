<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { formatRupiah, wristbandLabel } from '@/lib/galaksiFormat';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Calendar, CheckCircle2, ChevronRight, Clock, Crown, MapPin, QrCode, Sparkles, Store, Ticket } from 'lucide-vue-next';
import { computed } from 'vue';

defineOptions({ layout: PublicLayout });

interface InfoItem {
    slug: string;
    badge: string;
    title: string;
    subtitle: string;
    detail: string;
    highlights?: string[];
    widget?: 'rundown' | 'tiers' | 'bazar_zones' | 'venue_guides' | 'none';
    cta_label?: string;
    cta_href?: string;
    secondary_cta_label?: string;
    secondary_cta_href?: string;
    href: string;
    image: string;
}

interface TierItem {
    id: number;
    code: string;
    name: string;
    pricing_type: 'fixed' | 'donation';
    public_price: number;
    kk_upgrade_price: number;
    min_price: number;
    quota: number;
    available_quota: number;
    wristband_color: string | null;
}

interface Props {
    event?: {
        name?: string;
        tagline?: string;
        venue_name?: string;
        venue_address?: string;
    };
    infoItem: InfoItem;
    otherInfos?: InfoItem[];
    tiers?: TierItem[];
    vvipStats?: { available: number; total: number };
    hub?: { id: number; name: string; zone_note: string | null } | null;
    activeTenantsCount?: number;
    cms?: {
        organizer_name?: string;
        open_gate_label?: string;
        event_date_label?: string;
        rundown_items?: Array<{ time: string; title: string; desc: string; is_active?: boolean }>;
        venue_guides?: Array<{ key: string; title: string; desc: string; badgeClass: string; is_active?: boolean }>;
        bazar_zones?: Array<{ code: string; title: string; booths: string; dotClass?: string }>;
        tier_notes?: Record<string, string>;
    };
}

const props = defineProps<Props>();
const page = usePage();

const publicPages = computed<Record<string, boolean>>(() => {
    const raw = (page.props.publicShell as { visibility?: { pages?: Record<string, boolean> } } | undefined)?.visibility?.pages;

    return {
        eticket: raw?.eticket ?? true,
        bazar: raw?.bazar ?? true,
        info_booth: raw?.info_booth ?? true,
        informasi: raw?.informasi ?? true,
        sponsor: raw?.sponsor ?? true,
        liputan: raw?.liputan ?? true,
        parent_portal: raw?.parent_portal ?? true,
    };
});

function isPublicHrefEnabled(href?: string | null): boolean {
    if (!href) {
        return false;
    }
    if (href.startsWith('/e-ticket') || href.startsWith('/tickets')) {
        return publicPages.value.eticket;
    }
    if (href.startsWith('/bazar')) {
        return publicPages.value.bazar;
    }
    if (href.startsWith('/info-booth') || href.startsWith('/daftar-tenant')) {
        return publicPages.value.info_booth;
    }
    if (href.startsWith('/informasi')) {
        return publicPages.value.informasi;
    }
    if (href.startsWith('/sponsor')) {
        return publicPages.value.sponsor;
    }
    if (href.startsWith('/liputan')) {
        return publicPages.value.liputan;
    }
    if (href.startsWith('/parent')) {
        return publicPages.value.parent_portal;
    }

    return true;
}

const paragraphs = computed(() =>
    (props.infoItem.detail || '')
        .split(/\r?\n\s*\r?\n/)
        .map((p) => p.trim())
        .filter(Boolean),
);

const rundownItems = computed(() => (props.cms?.rundown_items || []).filter((item) => item.is_active !== false));
const venueGuides = computed(() => (props.cms?.venue_guides || []).filter((item) => item.is_active !== false));
const bazarZones = computed(() =>
    props.cms?.bazar_zones && props.cms.bazar_zones.length > 0
        ? props.cms.bazar_zones
        : [
              { code: 'Zona A', title: 'Minuman & Pastry', booths: 'A-01 s/d A-06', dotClass: 'bg-[#007B69]' },
              { code: 'Zona B', title: 'Makanan Berat', booths: 'B-01 s/d B-08', dotClass: 'bg-[#C84B31]' },
              { code: 'Zona C', title: 'Dessert & Camilan', booths: 'C-01 s/d C-06', dotClass: 'bg-[#D4A024]' },
              { code: 'Zona D', title: 'Mitra UMKM & Karya', booths: 'D-01 s/d D-08', dotClass: 'bg-[#155E95]' },
          ],
);

function tierAccentColor(color: string | null): string {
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

function tierNote(code: string): string {
    const custom = props.cms?.tier_notes?.[code];
    if (custom) return custom;
    switch (code) {
        case 'FESTIVAL':
            return 'Zona Festival · Umum · Gratis 2× via Nomor KK Wali Murid';
        case 'VIP2':
            return 'Zona VIP 2 Belakang · Sudut pandang luas ke panggung utama';
        case 'VIP1':
            return 'Barisan Depan VIP · Posisi terdekat menuju panggung utama';
        default:
            return 'Khusus Wali Murid SAANS · Paket 2 kursi & bonus Voucher Bazar';
    }
}
</script>

<template>
    <Head :title="`${infoItem.title} — ${event?.name || 'GALAKSI 2027'}`" />

    <!-- MOBILE VIEW (< 1024px) -->
    <main class="galaksi-app-enter mx-auto w-full max-w-xl space-y-4 px-4 pb-24 pt-3 lg:hidden">
        <!-- Hero Image Banner -->
        <section class="relative overflow-hidden rounded-3xl bg-[#0B251F] text-white shadow-md">
            <img :src="infoItem.image" :alt="infoItem.title" class="h-56 w-full object-cover object-center" />
            <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/30 to-black/20" />
            <Link
                href="/"
                class="absolute left-3.5 top-3.5 inline-flex items-center gap-1 rounded-full bg-black/45 px-3 py-1.5 text-[11px] font-bold text-white backdrop-blur-sm active:scale-95"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Beranda</span>
            </Link>
            <Link
                href="/informasi"
                class="absolute right-3.5 top-3.5 inline-flex items-center gap-1 rounded-full bg-white/15 px-3 py-1.5 text-[11px] font-bold text-white backdrop-blur-sm active:scale-95"
            >
                <span>Semua Info</span>
            </Link>
            <div class="absolute inset-x-0 bottom-0 p-4">
                <span class="inline-block rounded-full bg-[#F2C24E] px-2.5 py-0.5 text-[10px] font-extrabold text-[#052920]">
                    {{ infoItem.badge }}
                </span>
                <h1 class="mt-1.5 text-xl font-black leading-tight">{{ infoItem.title }}</h1>
                <p v-if="infoItem.subtitle" class="mt-0.5 text-xs text-white/85">{{ infoItem.subtitle }}</p>
            </div>
        </section>

        <!-- Description & Highlights -->
        <section class="shadow-2xs space-y-3 rounded-3xl border border-slate-200/80 bg-white p-4">
            <div class="space-y-2.5 text-xs leading-relaxed text-slate-700">
                <p v-for="(p, idx) in paragraphs" :key="`mob-p-${idx}`">{{ p }}</p>
            </div>

            <div v-if="infoItem.highlights && infoItem.highlights.length > 0" class="space-y-2 border-t border-slate-100 pt-3">
                <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#006858]">Poin Penting</div>
                <div
                    v-for="(h, hIdx) in infoItem.highlights"
                    :key="`mob-hl-${hIdx}`"
                    class="flex items-start gap-2 rounded-2xl bg-[#F8FAF9] px-3 py-2 text-xs text-slate-700"
                >
                    <CheckCircle2 class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#007B69]" />
                    <span>{{ h }}</span>
                </div>
            </div>
        </section>

        <!-- Dynamic Context Widget -->
        <section
            v-if="infoItem.widget === 'rundown' && rundownItems.length > 0"
            class="shadow-2xs space-y-3 rounded-3xl border border-slate-200/80 bg-white p-4"
        >
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Rangkaian Acara</h2>
                <span class="text-[11px] font-bold text-[#007B69]">{{ cms?.open_gate_label || 'Open Gate 07.30 WIB' }}</span>
            </div>
            <div class="relative space-y-3 pl-5 before:absolute before:bottom-1.5 before:left-[5px] before:top-1.5 before:w-px before:bg-slate-200">
                <div v-for="(item, idx) in rundownItems" :key="`mob-info-run-${item.time}`" class="relative">
                    <span
                        :class="[
                            'absolute -left-5 top-1 h-2.5 w-2.5 rounded-full ring-4 ring-white',
                            idx === 0 ? 'bg-[#007B69]' : idx === rundownItems.length - 1 ? 'bg-[#D4A024]' : 'bg-[#8FBDB4]',
                        ]"
                    />
                    <div class="text-[10px] font-extrabold tabular-nums text-[#007B69]">{{ item.time }}</div>
                    <div class="text-xs font-extrabold text-slate-900">{{ item.title }}</div>
                    <p class="mt-0.5 text-[11px] text-slate-500">{{ item.desc }}</p>
                </div>
            </div>
        </section>

        <section
            v-else-if="infoItem.widget === 'tiers' && tiers && tiers.length > 0"
            class="shadow-2xs space-y-2.5 rounded-3xl border border-slate-200/80 bg-white p-4"
        >
            <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Zona Kursi — {{ event?.venue_name }}</h2>
            <div class="divide-y divide-slate-100">
                <div v-for="t in tiers" :key="`mob-info-tier-${t.id}`" class="flex items-center justify-between gap-2 py-2.5 first:pt-1 last:pb-1">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 text-xs font-extrabold text-slate-900">
                            <span :class="['h-2.5 w-2.5 shrink-0 rounded-full', tierAccentColor(t.wristband_color)]" />
                            <span>{{ t.name }}</span>
                        </div>
                        <p class="mt-0.5 truncate pl-4 text-[11px] text-slate-500">{{ tierNote(t.code) }}</p>
                    </div>
                    <div class="shrink-0 text-right">
                        <div class="text-xs font-extrabold text-[#006858]">
                            {{
                                t.pricing_type === 'donation'
                                    ? `${vvipStats?.available ?? 0}/${vvipStats?.total ?? 0} sisa`
                                    : `${t.available_quota} sisa`
                            }}
                        </div>
                        <div class="text-[10px] text-slate-400">
                            {{ t.pricing_type === 'donation' ? `Min. ${formatRupiah(t.min_price)}` : formatRupiah(t.public_price) }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section v-else-if="infoItem.widget === 'bazar_zones'" class="shadow-2xs space-y-3 rounded-3xl border border-slate-200/80 bg-white p-4">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Zona Booth &amp; Hub</h2>
                <span class="text-[11px] font-bold text-[#007B69]">{{ activeTenantsCount || 0 }} Tenant Aktif</span>
            </div>
            <div v-if="hub" class="rounded-2xl bg-[#EBF6F3] px-3 py-2 text-xs font-bold text-[#006858]">{{ hub.name }} · {{ hub.zone_note }}</div>
            <div class="grid grid-cols-2 gap-2">
                <div v-for="z in bazarZones" :key="`mob-info-z-${z.code}`" class="rounded-2xl border border-slate-200/80 bg-[#FAF9F5] p-3">
                    <div class="flex items-center gap-1.5 text-xs font-extrabold text-slate-900">
                        <span :class="['h-2 w-2 rounded-full', z.dotClass || 'bg-[#007B69]']" />
                        <span>{{ z.code }}</span>
                    </div>
                    <div class="mt-0.5 text-[11px] font-semibold text-slate-700">{{ z.title }}</div>
                    <div class="text-[10px] text-slate-400">Booth {{ z.booths }}</div>
                </div>
            </div>
        </section>

        <!-- Action Buttons -->
        <section
            v-if="
                (infoItem.cta_href && isPublicHrefEnabled(infoItem.cta_href)) ||
                (infoItem.secondary_cta_href && isPublicHrefEnabled(infoItem.secondary_cta_href))
            "
            class="space-y-2"
        >
            <Link
                v-if="infoItem.cta_href && isPublicHrefEnabled(infoItem.cta_href)"
                :href="infoItem.cta_href"
                class="flex h-11 w-full items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-4 text-xs font-extrabold text-white shadow-sm active:scale-[0.99]"
            >
                <span>{{ infoItem.cta_label || 'Lanjutkan' }}</span>
                <ArrowRight class="h-4 w-4" />
            </Link>
            <Link
                v-if="infoItem.secondary_cta_href && isPublicHrefEnabled(infoItem.secondary_cta_href)"
                :href="infoItem.secondary_cta_href"
                class="flex h-10 w-full items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 text-xs font-bold text-slate-700 active:scale-[0.99]"
            >
                <span>{{ infoItem.secondary_cta_label || 'Lihat Detail' }}</span>
            </Link>
        </section>

        <!-- Other Infos -->
        <section v-if="otherInfos && otherInfos.length > 0" class="shadow-2xs space-y-2.5 rounded-3xl border border-slate-200/80 bg-white p-4">
            <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Informasi Lainnya</div>
            <div class="divide-y divide-slate-100">
                <Link
                    v-for="o in otherInfos"
                    :key="`mob-other-${o.slug}`"
                    :href="`/informasi/${o.slug}`"
                    class="flex items-center gap-3 py-2.5 first:pt-1 last:pb-1 active:opacity-80"
                >
                    <img :src="o.image" :alt="o.title" class="h-12 w-16 shrink-0 rounded-xl object-cover" />
                    <div class="min-w-0 flex-1">
                        <div class="text-[10px] font-bold text-[#007B69]">{{ o.badge }}</div>
                        <div class="truncate text-xs font-extrabold text-slate-900">{{ o.title }}</div>
                    </div>
                    <ChevronRight class="h-4 w-4 shrink-0 text-slate-400" />
                </Link>
            </div>
        </section>
    </main>

    <!-- DESKTOP EDITORIAL VIEW (>= 1024px) -->
    <main class="mx-auto hidden w-full max-w-[1440px] space-y-8 px-8 py-10 lg:block lg:px-14">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2 text-xs font-bold text-[#5C6B68]">
                <Link href="/" class="inline-flex items-center gap-1 text-[#007B69] hover:underline">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Beranda</span>
                </Link>
                <span>/</span>
                <Link href="/informasi" class="hover:text-[#007B69]">Informasi Acara &amp; Venue</Link>
                <span>/</span>
                <span class="text-[#14201E]">{{ infoItem.title }}</span>
            </div>
            <div class="flex items-center gap-4 text-xs font-semibold text-[#5C6B68]">
                <span class="inline-flex items-center gap-1.5">
                    <Calendar class="h-3.5 w-3.5 text-[#007B69]" />
                    <span>{{ cms?.event_date_label || 'Sabtu, 16 Januari 2027' }}</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <MapPin class="h-3.5 w-3.5 text-[#007B69]" />
                    <span>{{ event?.venue_name || 'Graha Cakrawala UM' }}</span>
                </span>
            </div>
        </div>

        <div class="grid grid-cols-12 gap-8">
            <!-- Main Content Column -->
            <div class="col-span-8 space-y-6">
                <div class="relative h-[360px] overflow-hidden rounded-3xl bg-[#0B251F] shadow-sm">
                    <img :src="infoItem.image" :alt="infoItem.title" class="h-full w-full object-cover object-center" />
                    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/25 to-transparent" />
                    <div class="absolute inset-x-0 bottom-0 p-7 text-white">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full bg-[#F2C24E] px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-[#052920]"
                        >
                            <Sparkles class="h-3 w-3" />
                            <span>{{ infoItem.badge }}</span>
                        </span>
                        <h1 class="mt-2.5 text-3xl font-black tracking-tight">{{ infoItem.title }}</h1>
                        <p v-if="infoItem.subtitle" class="mt-1 max-w-2xl text-sm text-white/85">{{ infoItem.subtitle }}</p>
                    </div>
                </div>

                <div class="space-y-4 rounded-3xl border border-[#ECEAE4] bg-white p-7">
                    <div class="space-y-3.5 text-sm leading-relaxed text-[#3F4E4A]">
                        <p v-for="(p, idx) in paragraphs" :key="`desk-p-${idx}`">{{ p }}</p>
                    </div>

                    <div v-if="infoItem.highlights && infoItem.highlights.length > 0" class="border-t border-[#ECEAE4] pt-5">
                        <h2 class="text-xs font-extrabold uppercase tracking-[0.14em] text-[#006858]">Ringkasan Informasi</h2>
                        <div class="mt-3 grid grid-cols-2 gap-3">
                            <div
                                v-for="(h, hIdx) in infoItem.highlights"
                                :key="`desk-hl-${hIdx}`"
                                class="flex items-start gap-2.5 rounded-2xl border border-[#ECEAE4] bg-[#FAF9F5] p-3.5 text-xs font-semibold text-[#14201E]"
                            >
                                <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-[#007B69]" />
                                <span class="leading-relaxed">{{ h }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Dynamic Widget Area -->
                <div
                    v-if="infoItem.widget === 'rundown' && rundownItems.length > 0"
                    class="space-y-4 rounded-3xl border border-[#ECEAE4] bg-white p-7"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-black text-[#14201E]">Rangkaian Acara Utama</h2>
                        <span class="text-xs font-bold text-[#007B69]">{{ cms?.open_gate_label || 'Open Gate 07.30 WIB' }}</span>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div
                            v-for="item in rundownItems"
                            :key="`desk-info-run-${item.time}`"
                            class="rounded-2xl border border-[#ECEAE4] bg-[#FAF9F5] p-4"
                        >
                            <div class="text-xs font-extrabold tabular-nums text-[#007B69]">{{ item.time }}</div>
                            <div class="mt-0.5 text-sm font-extrabold text-[#14201E]">{{ item.title }}</div>
                            <p class="mt-1 text-xs leading-relaxed text-[#5C6B68]">{{ item.desc }}</p>
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="infoItem.widget === 'tiers' && tiers && tiers.length > 0"
                    class="space-y-4 rounded-3xl border border-[#ECEAE4] bg-white p-7"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-black text-[#14201E]">Zona Kursi Auditorium — {{ event?.venue_name }}</h2>
                        <Link v-if="isPublicHrefEnabled('/e-ticket')" href="/e-ticket" class="text-xs font-bold text-[#007B69] hover:underline">
                            Lihat Semua Tiket →
                        </Link>
                    </div>
                    <div class="divide-y divide-[#EEF1EF]">
                        <div
                            v-for="t in tiers"
                            :key="`desk-info-tier-${t.id}`"
                            class="flex items-center justify-between gap-4 py-3.5 first:pt-1 last:pb-1"
                        >
                            <div>
                                <div class="flex items-center gap-2 text-sm font-extrabold text-[#14201E]">
                                    <span :class="['h-2.5 w-2.5 rounded-full', tierAccentColor(t.wristband_color)]" />
                                    <span>{{ t.name }}</span>
                                    <Crown v-if="t.pricing_type === 'donation'" class="h-3.5 w-3.5 text-[#D4A024]" />
                                    <span class="text-xs font-medium text-[#7D8A87]">· {{ wristbandLabel(t.wristband_color) }}</span>
                                </div>
                                <p class="mt-0.5 pl-4 text-xs text-[#546460]">{{ tierNote(t.code) }}</p>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-black tabular-nums text-[#006858]">
                                    {{
                                        t.pricing_type === 'donation'
                                            ? `Sisa ${vvipStats?.available ?? 0} / ${vvipStats?.total ?? 0}`
                                            : `Sisa ${t.available_quota} / ${t.quota}`
                                    }}
                                </div>
                                <div class="text-xs text-[#5C6B68]">
                                    {{
                                        t.pricing_type === 'donation'
                                            ? `Min. ${formatRupiah(t.min_price)} (Paket 2 Kursi)`
                                            : formatRupiah(t.public_price)
                                    }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else-if="infoItem.widget === 'bazar_zones'" class="space-y-4 rounded-3xl border border-[#ECEAE4] bg-white p-7">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-black text-[#14201E]">Denah Zona Booth Bazar</h2>
                            <p v-if="hub" class="mt-0.5 text-xs text-[#5C6B68]">
                                Pengambilan Pesanan: <strong class="text-[#006858]">{{ hub.name }}</strong> · {{ hub.zone_note }}
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#EBF6F3] px-3 py-1 text-xs font-bold text-[#006858]">
                            <Store class="h-3.5 w-3.5" />
                            <span>{{ activeTenantsCount || 0 }} Tenant Aktif</span>
                        </span>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div v-for="z in bazarZones" :key="`desk-info-z-${z.code}`" class="rounded-2xl border border-[#ECEAE4] bg-[#FAF9F5] p-4">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-[#14201E]">
                                <span :class="['h-2.5 w-2.5 rounded-full', z.dotClass || 'bg-[#007B69]']" />
                                <span>{{ z.code }} — {{ z.title }}</span>
                            </div>
                            <div class="mt-1 pl-4 text-xs text-[#5C6B68]">Nomor Booth {{ z.booths }}</div>
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="infoItem.widget === 'venue_guides' && venueGuides.length > 0"
                    class="grid grid-cols-3 gap-4 rounded-3xl border border-[#ECEAE4] bg-white p-7"
                >
                    <div v-for="guide in venueGuides" :key="`desk-wg-${guide.key}`" class="rounded-2xl border border-[#ECEAE4] bg-[#FAF9F5] p-4">
                        <div :class="['flex h-9 w-9 items-center justify-center rounded-xl', guide.badgeClass]">
                            <MapPin v-if="guide.key === 'lokasi'" class="h-4 w-4" />
                            <Clock v-else-if="guide.key === 'gate'" class="h-4 w-4" />
                            <QrCode v-else class="h-4 w-4" />
                        </div>
                        <div class="mt-3 text-xs font-extrabold text-[#14201E]">{{ guide.title }}</div>
                        <p class="mt-1 text-[11px] leading-relaxed text-[#5C6B68]">{{ guide.desc }}</p>
                    </div>
                </div>
            </div>

            <!-- Sidebar Column -->
            <aside class="col-span-4 space-y-5">
                <div
                    v-if="
                        venueGuides.length > 0 ||
                        (infoItem.cta_href && isPublicHrefEnabled(infoItem.cta_href)) ||
                        (infoItem.secondary_cta_href && isPublicHrefEnabled(infoItem.secondary_cta_href))
                    "
                    class="space-y-4 rounded-3xl border border-[#ECEAE4] bg-white p-6"
                >
                    <div
                        v-if="
                            (infoItem.cta_href && isPublicHrefEnabled(infoItem.cta_href)) ||
                            (infoItem.secondary_cta_href && isPublicHrefEnabled(infoItem.secondary_cta_href))
                        "
                        class="space-y-2.5"
                    >
                        <div class="text-[11px] font-extrabold uppercase tracking-[0.14em] text-[#006858]">Aksi &amp; Layanan Terkait</div>
                        <Link
                            v-if="infoItem.cta_href && isPublicHrefEnabled(infoItem.cta_href)"
                            :href="infoItem.cta_href"
                            class="flex w-full items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-4 py-3 text-xs font-extrabold text-white transition hover:bg-[#006153]"
                        >
                            <Ticket class="h-4 w-4" />
                            <span>{{ infoItem.cta_label || 'Lanjutkan' }}</span>
                            <ArrowRight class="h-3.5 w-3.5" />
                        </Link>
                        <Link
                            v-if="infoItem.secondary_cta_href && isPublicHrefEnabled(infoItem.secondary_cta_href)"
                            :href="infoItem.secondary_cta_href"
                            class="flex w-full items-center justify-center gap-2 rounded-2xl border border-[#D9E0DE] bg-[#FAF9F5] px-4 py-3 text-xs font-bold text-[#14201E] transition hover:bg-[#EEF2F0]"
                        >
                            <span>{{ infoItem.secondary_cta_label || 'Lihat Detail' }}</span>
                        </Link>
                    </div>

                    <div v-if="venueGuides.length > 0" class="space-y-3 border-t border-[#ECEAE4] pt-4">
                        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#5C6B68]">Panduan Hari-H</div>
                        <div v-for="g in venueGuides" :key="`side-g-${g.key}`" class="flex items-start gap-2.5">
                            <div :class="['flex h-8 w-8 shrink-0 items-center justify-center rounded-lg', g.badgeClass]">
                                <MapPin v-if="g.key === 'lokasi'" class="h-3.5 w-3.5" />
                                <Clock v-else-if="g.key === 'gate'" class="h-3.5 w-3.5" />
                                <QrCode v-else class="h-3.5 w-3.5" />
                            </div>
                            <div class="min-w-0">
                                <div class="text-xs font-extrabold text-[#14201E]">{{ g.title }}</div>
                                <p class="mt-0.5 text-[11px] leading-relaxed text-[#5C6B68]">{{ g.desc }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="otherInfos && otherInfos.length > 0" class="space-y-3 rounded-3xl border border-[#ECEAE4] bg-white p-6">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-extrabold uppercase tracking-[0.14em] text-[#5C6B68]">Informasi Lainnya</span>
                        <Link href="/informasi" class="text-xs font-bold text-[#007B69] hover:underline">Semua →</Link>
                    </div>
                    <div class="space-y-2.5">
                        <Link
                            v-for="o in otherInfos"
                            :key="`desk-other-${o.slug}`"
                            :href="`/informasi/${o.slug}`"
                            class="group flex items-center gap-3 rounded-2xl border border-[#ECEAE4] bg-[#FAF9F5] p-2.5 transition hover:border-[#007B69]/40"
                        >
                            <img :src="o.image" :alt="o.title" class="h-14 w-20 shrink-0 rounded-xl object-cover" />
                            <div class="min-w-0 flex-1">
                                <div class="text-[10px] font-bold text-[#007B69]">{{ o.badge }}</div>
                                <div class="truncate text-xs font-extrabold text-[#14201E] group-hover:text-[#007B69]">{{ o.title }}</div>
                            </div>
                            <ChevronRight class="h-4 w-4 shrink-0 text-[#7D8A87]" />
                        </Link>
                    </div>
                </div>
            </aside>
        </div>
    </main>
</template>
