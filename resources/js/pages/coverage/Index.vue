<script setup lang="ts">
import SocialBrandIcon from '@/components/SocialBrandIcon.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';
import { Camera, ChevronLeft, ChevronRight, ExternalLink, Play, Radio, Tv, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface CoverageItem {
    id: number;
    title: string;
    media_type: 'photo' | 'video' | 'article';
    category: string | null;
    media_url: string | null;
    thumbnail_url: string | null;
    summary: string | null;
    published_label: string | null;
    is_featured: boolean;
    sort_order: number;
}

interface Props {
    event?: {
        name?: string;
        tagline?: string;
        venue_name?: string;
    };
    coverages?: CoverageItem[];
    cms?: {
        organizer_name?: string;
        liputan_eyebrow?: string;
        liputan_headline?: string;
        liputan_subheadline?: string;
        livestream_enabled?: boolean;
        livestream_title?: string;
        livestream_status?: string;
        livestream_url?: string;
        livestream_is_live?: boolean;
        social_links_enabled?: boolean;
        social_links?: Array<{ platform: string; label: string; url: string; is_active?: boolean }>;
    };
}

const props = defineProps<Props>();

const showLivestreamCard = computed(() => props.cms?.livestream_enabled !== false);

const livestream = computed(() => ({
    title: props.cms?.livestream_title || 'Siaran Langsung Panggung Utama GALAKSI 2027',
    status: props.cms?.livestream_status || 'Sabtu, 16 Januari 2027 · Mulai 07.30 WIB di Graha Cakrawala UM',
    url: props.cms?.livestream_url || 'https://www.youtube.com/@sekolahalamanaksaleh',
    isLive: Boolean(props.cms?.livestream_is_live),
    youtubeId: extractYoutubeId(props.cms?.livestream_url || null),
}));

const socialLinks = computed(() => {
    if (props.cms?.social_links_enabled === false) {
        return [];
    }
    const list =
        props.cms?.social_links && props.cms.social_links.length > 0
            ? props.cms.social_links
            : [
                  { platform: 'Instagram', label: '@sekolahalamanaksaleh', url: 'https://www.instagram.com/sekolahalamanaksaleh/', is_active: true },
                  { platform: 'YouTube', label: 'SAANS Official TV', url: 'https://www.youtube.com/@sekolahalamanaksaleh', is_active: true },
                  { platform: 'TikTok', label: '@saans.malang', url: 'https://www.tiktok.com/@saans.malang', is_active: true },
                  { platform: 'Website Sekolah', label: 'saans.sch.id', url: 'https://saans.sch.id', is_active: true },
                  { platform: 'Website GALAKSI', label: 'galaksi.saans.sch.id', url: 'https://galaksi.saans.sch.id', is_active: true },
              ];
    return list.filter((soc) => soc.is_active !== false);
});

const showInlineStream = ref(false);

const items = computed<CoverageItem[]>(() => props.coverages || []);

const activeType = ref<'all' | 'photo' | 'video' | 'article'>('all');
const activeCategory = ref<string>('Semua');

const categories = computed(() => {
    const set = new Set<string>(['Semua']);
    items.value.forEach((item) => {
        if (item.category) set.add(item.category);
    });
    return Array.from(set);
});

const filteredItems = computed(() =>
    items.value.filter((item) => {
        const matchType = activeType.value === 'all' || item.media_type === activeType.value;
        const matchCat = activeCategory.value === 'Semua' || item.category === activeCategory.value;
        return matchType && matchCat;
    }),
);

const featuredItem = computed(() => {
    if (filteredItems.value.length === 0) return null;
    return filteredItems.value.find((i) => i.is_featured) ?? filteredItems.value[0];
});

const visualItems = computed(() =>
    filteredItems.value.filter((i) => i.id !== featuredItem.value?.id && (i.media_type === 'photo' || i.media_type === 'video')),
);

const articleItems = computed(() => filteredItems.value.filter((i) => i.id !== featuredItem.value?.id && i.media_type === 'article'));

function resolvePoster(item: CoverageItem): string {
    if (item.thumbnail_url) return item.thumbnail_url;
    if (item.media_type !== 'video' && item.media_url) return item.media_url;
    if (item.media_url) {
        const ytId = extractYoutubeId(item.media_url);
        if (ytId) return `https://img.youtube.com/vi/${ytId}/hqdefault.jpg`;
    }
    return '/images/galaksi/promo-festival.jpg';
}

function extractYoutubeId(url: string | null): string | null {
    if (!url) return null;
    const match = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
    return match ? match[1] : null;
}

function isVideoFile(url: string | null): boolean {
    if (!url) return false;
    return /\.(mp4|webm|mov)(\?.*)?$/i.test(url);
}

// Per-image skeleton tracking
const loadedImgs = ref<Record<string, boolean>>({});
function markLoaded(key: string) {
    loadedImgs.value[key] = true;
}

onMounted(() => {
    document.querySelectorAll<HTMLImageElement>('img[data-cov-key]').forEach((img) => {
        const key = img.dataset.covKey;
        if (key && img.complete) {
            loadedImgs.value[key] = true;
        }
    });
    window.addEventListener('keydown', handleKeydown);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});

// Lightbox / Reader Modal
const activeModalIndex = ref<number | null>(null);
const modalItem = computed(() => (activeModalIndex.value !== null ? (filteredItems.value[activeModalIndex.value] ?? null) : null));

function openModal(item: CoverageItem) {
    const idx = filteredItems.value.findIndex((i) => i.id === item.id);
    activeModalIndex.value = idx >= 0 ? idx : 0;
}

function closeModal() {
    activeModalIndex.value = null;
}

function prevModal() {
    if (activeModalIndex.value === null || filteredItems.value.length === 0) return;
    activeModalIndex.value = (activeModalIndex.value - 1 + filteredItems.value.length) % filteredItems.value.length;
}

function nextModal() {
    if (activeModalIndex.value === null || filteredItems.value.length === 0) return;
    activeModalIndex.value = (activeModalIndex.value + 1) % filteredItems.value.length;
}

function handleKeydown(e: KeyboardEvent) {
    if (activeModalIndex.value === null) return;
    if (e.key === 'Escape') closeModal();
    if (e.key === 'ArrowLeft') prevModal();
    if (e.key === 'ArrowRight') nextModal();
}

function typeLabel(type: CoverageItem['media_type']): string {
    if (type === 'video') return 'Video';
    if (type === 'article') return 'Liputan';
    return 'Foto';
}
</script>

<template>
    <Head :title="`Liputan & Dokumentasi ${event?.name || 'GALAKSI 2027'} - SAANS`" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-24 pt-4 lg:max-w-[1520px] lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Mobile Compact Filter Tabs (< 1024px) -->
        <div class="no-scrollbar flex flex-nowrap items-center gap-1 rounded-2xl bg-[#FAF6EC] p-1 ring-1 ring-[#F47B25]/15 lg:hidden">
            <button
                v-for="tab in [
                    { key: 'all', label: 'Semua' },
                    { key: 'photo', label: 'Foto' },
                    { key: 'video', label: 'Video' },
                    { key: 'article', label: 'Berita' },
                ] as const"
                :key="`mob-${tab.key}`"
                type="button"
                @click="activeType = tab.key"
                :class="[
                    'flex h-9 flex-1 cursor-pointer items-center justify-center rounded-xl px-2 text-xs font-extrabold transition active:scale-95',
                    activeType === tab.key ? 'bg-[#F47B25] text-white shadow-sm' : 'text-[#5F6B7A] hover:text-[#1E242B]',
                ]"
            >
                {{ tab.label }}
            </button>
        </div>

        <!-- Desktop Editorial Hero Intro + Filters (>= 1024px) -->
        <div class="hidden flex-row items-end justify-between gap-6 border-b border-[#EFECE4] pb-7 lg:flex">
            <div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                    {{ cms?.liputan_eyebrow || 'Dokumentasi & Publikasi' }}
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-4xl font-extrabold tracking-tight">
                    {{ cms?.liputan_headline || 'Liputan Momen & Karya GALAKSI' }}
                </h1>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-[#546460]">
                    {{
                        cms?.liputan_subheadline ||
                        'Kumpulan foto, video highlight, serta catatan publikasi perjalanan Gelaran Aktualisasi Talenta, Seni dan Prestasi Sekolah Alam Anak Saleh.'
                    }}
                </p>
            </div>

            <!-- Type Tabs -->
            <div class="flex shrink-0 flex-wrap items-center gap-1 rounded-2xl bg-[#FAF6EC] p-1 ring-1 ring-[#F47B25]/15">
                <button
                    v-for="tab in [
                        { key: 'all', label: 'Semua' },
                        { key: 'photo', label: 'Foto' },
                        { key: 'video', label: 'Video' },
                        { key: 'article', label: 'Berita & Liputan' },
                    ] as const"
                    :key="tab.key"
                    type="button"
                    @click="activeType = tab.key"
                    :class="[
                        'shrink-0 cursor-pointer rounded-xl px-4 py-2 text-xs font-extrabold transition active:scale-95',
                        activeType === tab.key ? 'bg-[#F47B25] text-white shadow-sm' : 'text-[#5F6B7A] hover:text-[#1E242B]',
                    ]"
                >
                    {{ tab.label }}
                </button>
            </div>
        </div>

        <!-- Live Streaming & Akun Sosial Media Resmi -->
        <section
            v-if="showLivestreamCard || socialLinks.length > 0"
            class="mt-4 grid grid-cols-1 items-center gap-4 lg:mt-7 lg:grid-cols-12 lg:gap-10"
        >
            <!-- Live Streaming Broadcast Stage Card -->
            <div
                v-if="showLivestreamCard"
                :class="[
                    'group relative overflow-hidden rounded-3xl bg-[#042B22] text-white shadow-[0_20px_50px_rgba(4,40,32,0.16)]',
                    socialLinks.length > 0 ? 'lg:col-span-7' : 'lg:col-span-12',
                ]"
            >
                <template v-if="showInlineStream && livestream.youtubeId">
                    <div class="relative aspect-video w-full bg-black">
                        <iframe
                            :src="`https://www.youtube.com/embed/${livestream.youtubeId}?autoplay=1&rel=0`"
                            :title="livestream.title"
                            class="h-full w-full border-0"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowfullscreen
                        />
                        <button
                            type="button"
                            @click="showInlineStream = false"
                            class="absolute right-3 top-3 inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-black/75 px-3 py-1.5 text-[11px] font-bold text-white backdrop-blur-sm transition hover:bg-black"
                        >
                            <X class="h-3.5 w-3.5" />
                            <span>Tutup Player</span>
                        </button>
                    </div>
                </template>

                <template v-else>
                    <!-- Atmospheric Stage Photo Background + Scrim -->
                    <img
                        src="/images/galaksi/promo-festival.jpg?v=2"
                        alt="Panggung Utama GALAKSI 2027"
                        class="absolute inset-0 h-full w-full object-cover opacity-40 transition duration-700 group-hover:scale-[1.03]"
                    />
                    <div class="absolute inset-0 bg-gradient-to-t from-[#031F18] via-[#04362B]/85 to-[#064E3B]/75" />

                    <div class="relative flex flex-col justify-between gap-8 p-6 sm:p-7">
                        <!-- Top Row: Live Status & Platform -->
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span
                                :class="[
                                    'inline-flex items-center gap-2 rounded-full px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider',
                                    livestream.isLive ? 'bg-rose-500 text-white' : 'bg-black/30 text-[#F2C24E] ring-1 ring-white/15 backdrop-blur-sm',
                                ]"
                            >
                                <span v-if="livestream.isLive" class="h-2 w-2 animate-ping rounded-full bg-white" />
                                <Radio v-else class="h-3 w-3" />
                                <span>{{ livestream.isLive ? 'LIVE STREAMING SEKARANG' : 'Siaran Langsung Resmi' }}</span>
                            </span>

                            <div
                                class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[11px] font-bold text-white/90 backdrop-blur-sm"
                            >
                                <SocialBrandIcon platform="YouTube" size-class="h-3.5 w-3.5" />
                                <span>YouTube Live</span>
                            </div>
                        </div>

                        <!-- Bottom Row: Title, Schedule & CTA -->
                        <div class="flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
                            <div class="min-w-0 max-w-lg">
                                <h2 class="text-lg font-extrabold leading-snug tracking-tight text-white sm:text-2xl">
                                    {{ livestream.title }}
                                </h2>
                                <p class="mt-1.5 text-xs leading-relaxed text-white/80 sm:text-sm">
                                    {{ livestream.status }}
                                </p>
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2.5">
                                <button
                                    v-if="livestream.youtubeId"
                                    type="button"
                                    @click="showInlineStream = true"
                                    class="inline-flex cursor-pointer items-center gap-2 rounded-full bg-white/15 px-4 py-2.5 text-xs font-bold text-white backdrop-blur-sm transition hover:bg-white/25"
                                >
                                    <Play class="h-3.5 w-3.5 fill-current" />
                                    <span>Putar di Sini</span>
                                </button>
                                <a
                                    v-if="livestream.url"
                                    :href="livestream.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-2 rounded-full bg-[#F2C24E] px-5 py-2.5 text-xs font-extrabold text-[#052920] shadow-md transition hover:brightness-105"
                                >
                                    <Tv class="h-3.5 w-3.5" />
                                    <span>Tonton Live Streaming</span>
                                    <ExternalLink class="h-3.5 w-3.5" />
                                </a>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Official Social Media Channels (Seamless Hairline List with Real Brand Logos) -->
            <div v-if="socialLinks.length > 0" :class="showLivestreamCard ? 'lg:col-span-5' : 'lg:col-span-12'">
                <div class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Kanal Informasi Resmi</div>
                <h2 class="mt-1 text-base font-extrabold text-[#14201E] sm:text-lg">Akun Sosial Media SAANS &amp; GALAKSI</h2>
                <p class="mt-1 text-xs text-[#60706D]">Ikuti update siaran langsung, foto panggung, dan rilis resmi panitia.</p>

                <div class="mt-4 divide-y divide-[#EFECE4]">
                    <a
                        v-for="soc in socialLinks"
                        :key="`${soc.platform}-${soc.label}`"
                        :href="soc.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="group flex items-center justify-between gap-3 py-3 transition first:pt-1 last:pb-1"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <SocialBrandIcon :platform="soc.platform" :label="soc.label" :url="soc.url" size-class="h-6 w-6 shrink-0" />
                            <div class="flex min-w-0 flex-wrap items-baseline gap-x-2">
                                <span class="text-xs font-extrabold text-[#14201E] transition group-hover:text-[#D96B27]">
                                    {{ soc.platform }}
                                </span>
                                <span class="truncate text-xs font-medium text-[#60706D]">
                                    {{ soc.label }}
                                </span>
                            </div>
                        </div>
                        <ExternalLink class="h-3.5 w-3.5 shrink-0 text-[#9AA6A3] transition group-hover:translate-x-0.5 group-hover:text-[#D96B27]" />
                    </a>
                </div>
            </div>
        </section>

        <!-- Category Sub-Filter (matches Bazar & e-Ticket pill system) -->
        <div v-if="categories.length > 2" class="no-scrollbar mt-4 flex items-center gap-2 overflow-x-auto pb-2 lg:mt-6">
            <button
                v-for="cat in categories"
                :key="cat"
                type="button"
                @click="activeCategory = cat"
                :class="[
                    'inline-flex h-9 shrink-0 cursor-pointer items-center rounded-full px-4 text-[12.5px] font-semibold transition active:scale-95',
                    activeCategory === cat
                        ? 'bg-[#1E242B] text-white shadow-[0_4px_12px_rgba(30,36,43,0.16)]'
                        : 'bg-white text-[#5F6B7A] ring-1 ring-black/[0.06] hover:bg-[#FFF7EF] hover:text-[#D96B27]',
                ]"
            >
                {{ cat }}
            </button>
        </div>

        <!-- Empty State -->
        <div v-if="filteredItems.length === 0" class="mt-4 py-20 text-center lg:mt-6">
            <Camera class="mx-auto h-10 w-10 text-[#9AA6A3]" />
            <div class="mt-3 text-sm font-extrabold text-[#14201E]">Belum ada liputan pada kategori ini</div>
            <p class="mt-1 text-xs text-[#6E7C79]">Pilih filter Semua atau tunggu publikasi terbaru dari tim dokumentasi GALAKSI.</p>
        </div>

        <template v-else>
            <!-- Featured Spotlight -->
            <section v-if="featuredItem" class="mt-4 grid grid-cols-1 items-center gap-7 lg:mt-6 lg:grid-cols-12 lg:gap-10">
                <div class="lg:col-span-7">
                    <!-- If Video Featured: Inline Player -->
                    <div
                        v-if="featuredItem.media_type === 'video' && extractYoutubeId(featuredItem.media_url)"
                        class="relative aspect-video w-full overflow-hidden rounded-3xl bg-[#14201E] shadow-[0_20px_50px_rgba(16,42,35,0.10)]"
                    >
                        <iframe
                            :src="`https://www.youtube.com/embed/${extractYoutubeId(featuredItem.media_url)}?rel=0`"
                            :title="featuredItem.title"
                            class="h-full w-full border-0"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowfullscreen
                        />
                    </div>
                    <div
                        v-else-if="featuredItem.media_type === 'video' && isVideoFile(featuredItem.media_url)"
                        class="relative aspect-video w-full overflow-hidden rounded-3xl bg-[#14201E] shadow-[0_20px_50px_rgba(16,42,35,0.10)]"
                    >
                        <video
                            :src="featuredItem.media_url || ''"
                            :poster="featuredItem.thumbnail_url || undefined"
                            controls
                            playsinline
                            class="h-full w-full object-cover"
                        />
                    </div>
                    <button
                        v-else
                        type="button"
                        @click="openModal(featuredItem)"
                        class="group relative block aspect-[16/10] w-full cursor-pointer overflow-hidden rounded-3xl bg-[#EEF3F1] text-left shadow-[0_20px_50px_rgba(16,42,35,0.08)]"
                    >
                        <div v-if="!loadedImgs[`feat-${featuredItem.id}`]" class="absolute inset-0 animate-pulse bg-[#EEF3F1]" />
                        <img
                            :src="resolvePoster(featuredItem)"
                            :alt="featuredItem.title"
                            :data-cov-key="`feat-${featuredItem.id}`"
                            @load="markLoaded(`feat-${featuredItem.id}`)"
                            @error="markLoaded(`feat-${featuredItem.id}`)"
                            class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]"
                        />
                        <div
                            v-if="featuredItem.media_type === 'video'"
                            class="absolute inset-0 flex items-center justify-center bg-black/25 transition group-hover:bg-black/35"
                        >
                            <span class="flex h-14 w-14 items-center justify-center rounded-full bg-white/95 text-[#D96B27] shadow-lg">
                                <Play class="ml-0.5 h-6 w-6 fill-current" />
                            </span>
                        </div>
                    </button>
                </div>

                <div class="lg:col-span-5">
                    <div class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                        <Sparkles class="h-3.5 w-3.5 text-[#D4A024]" />
                        <span
                            >{{ featuredItem.published_label || 'Sorotan Utama' }} ·
                            {{ featuredItem.category || typeLabel(featuredItem.media_type) }}</span
                        >
                    </div>
                    <h2 class="mt-2 text-xl font-extrabold tracking-tight text-[#14201E] sm:text-2xl lg:text-[26px]">
                        {{ featuredItem.title }}
                    </h2>
                    <p class="mt-3 text-xs leading-relaxed text-[#546460] sm:text-sm">
                        {{ featuredItem.summary || 'Dokumentasi resmi kegiatan Gelaran Aktualisasi Talenta, Seni dan Prestasi GALAKSI.' }}
                    </p>
                    <button
                        type="button"
                        @click="openModal(featuredItem)"
                        class="mt-5 inline-flex cursor-pointer items-center gap-2 rounded-full bg-[#FFF7EF] px-5 py-2.5 text-xs font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/20 transition hover:bg-[#F47B25] hover:text-white"
                    >
                        <span>Lihat Detail {{ typeLabel(featuredItem.media_type) }}</span>
                        <ChevronRight class="h-3.5 w-3.5" />
                    </button>
                </div>
            </section>

            <!-- Photo & Video Editorial Grid -->
            <section v-if="visualItems.length > 0" class="mt-12 border-t border-[#F0EFEA] pt-9">
                <div class="mb-6 flex items-baseline justify-between gap-4">
                    <div>
                        <span class="text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#D96B27]">Dokumentasi Visual</span>
                        <h2 class="mt-0.5 text-lg font-extrabold text-[#14201E] sm:text-xl">Galeri Foto &amp; Video Acara</h2>
                    </div>
                    <span class="text-xs font-semibold text-[#6E7C79]">{{ visualItems.length }} item</span>
                </div>

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3 lg:gap-8">
                    <button
                        v-for="item in visualItems"
                        :key="item.id"
                        type="button"
                        @click="openModal(item)"
                        class="group flex cursor-pointer flex-col text-left"
                    >
                        <div class="relative aspect-[16/10] w-full overflow-hidden rounded-2xl bg-[#EEF3F1]">
                            <div v-if="!loadedImgs[`vis-${item.id}`]" class="absolute inset-0 animate-pulse bg-[#EEF3F1]" />
                            <img
                                :src="resolvePoster(item)"
                                :alt="item.title"
                                :data-cov-key="`vis-${item.id}`"
                                @load="markLoaded(`vis-${item.id}`)"
                                @error="markLoaded(`vis-${item.id}`)"
                                class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.04]"
                            />
                            <div
                                v-if="item.media_type === 'video'"
                                class="absolute inset-0 flex items-center justify-center bg-black/25 transition group-hover:bg-black/35"
                            >
                                <span class="flex h-12 w-12 items-center justify-center rounded-full bg-white/95 text-[#D96B27] shadow-md">
                                    <Play class="ml-0.5 h-5 w-5 fill-current" />
                                </span>
                            </div>
                        </div>

                        <div class="mt-3 flex items-center gap-2 text-[11px] font-bold text-[#7D8A87]">
                            <Film v-if="item.media_type === 'video'" class="h-3.5 w-3.5 text-[#C84B31]" />
                            <Camera v-else class="h-3.5 w-3.5 text-[#D96B27]" />
                            <span>{{ item.category || typeLabel(item.media_type) }}</span>
                            <span v-if="item.published_label">· {{ item.published_label }}</span>
                        </div>
                        <h3 class="mt-1 text-sm font-extrabold text-[#14201E] transition group-hover:text-[#D96B27] sm:text-[15px]">
                            {{ item.title }}
                        </h3>
                        <p v-if="item.summary" class="mt-1 line-clamp-2 text-xs leading-relaxed text-[#5C6B68]">
                            {{ item.summary }}
                        </p>
                    </button>
                </div>
            </section>

            <!-- Articles / Publication Feed -->
            <section v-if="articleItems.length > 0" class="mt-12 border-t border-[#F0EFEA] pt-9">
                <div class="mb-6 flex items-baseline justify-between gap-4">
                    <div>
                        <span class="text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Berita &amp; Catatan Panitia</span>
                        <h2 class="mt-0.5 text-lg font-extrabold text-[#14201E] sm:text-xl">Publikasi &amp; Rilis Liputan</h2>
                    </div>
                </div>

                <div class="divide-y divide-[#EFECE4]">
                    <button
                        v-for="art in articleItems"
                        :key="art.id"
                        type="button"
                        @click="openModal(art)"
                        class="group flex w-full cursor-pointer flex-col gap-4 py-5 text-left transition sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex min-w-0 items-start gap-4">
                            <div class="h-16 w-24 shrink-0 overflow-hidden rounded-xl bg-[#EEF3F1] sm:h-20 sm:w-28">
                                <img
                                    :src="resolvePoster(art)"
                                    :alt="art.title"
                                    class="h-full w-full object-cover transition duration-500 group-hover:scale-105"
                                />
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 text-[11px] font-bold text-[#9A6E14]">
                                    <Newspaper class="h-3.5 w-3.5" />
                                    <span>{{ art.category || 'Liputan Acara' }}</span>
                                    <span v-if="art.published_label" class="text-[#7D8A87]">· {{ art.published_label }}</span>
                                </div>
                                <h3 class="mt-1 text-sm font-extrabold text-[#14201E] transition group-hover:text-[#D96B27] sm:text-base">
                                    {{ art.title }}
                                </h3>
                                <p v-if="art.summary" class="mt-1 line-clamp-2 text-xs leading-relaxed text-[#5C6B68]">
                                    {{ art.summary }}
                                </p>
                            </div>
                        </div>

                        <span class="inline-flex shrink-0 items-center gap-1 text-xs font-bold text-[#D96B27]">
                            <span>Baca</span>
                            <ChevronRight class="h-4 w-4 transition group-hover:translate-x-0.5" />
                        </span>
                    </button>
                </div>
            </section>
        </template>
    </main>

    <!-- Lightbox & Reader Modal -->
    <div
        v-if="modalItem"
        class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/75 p-0 backdrop-blur-sm sm:items-center sm:p-4"
        @click.self="closeModal"
    >
        <div
            class="galaksi-sheet-enter relative max-h-[92dvh] w-full max-w-4xl overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] shadow-2xl sm:rounded-3xl sm:border-t-0"
        >
            <button
                type="button"
                @click="closeModal"
                aria-label="Tutup pratinjau"
                class="absolute right-4 top-4 z-10 flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-black/55 text-white transition hover:bg-black/75"
            >
                <X class="h-5 w-5" />
            </button>

            <!-- Media Display -->
            <div class="bg-[#14201E]">
                <div v-if="modalItem.media_type === 'video' && extractYoutubeId(modalItem.media_url)" class="aspect-video w-full">
                    <iframe
                        :src="`https://www.youtube.com/embed/${extractYoutubeId(modalItem.media_url)}?autoplay=1&rel=0`"
                        :title="modalItem.title"
                        class="h-full w-full border-0"
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                        allowfullscreen
                    />
                </div>
                <div v-else-if="modalItem.media_type === 'video' && isVideoFile(modalItem.media_url)" class="aspect-video w-full">
                    <video :src="modalItem.media_url || ''" controls autoplay playsinline class="h-full w-full object-contain" />
                </div>
                <div v-else class="flex max-h-[65vh] items-center justify-center bg-[#14201E]">
                    <img :src="resolvePoster(modalItem)" :alt="modalItem.title" class="max-h-[65vh] w-auto max-w-full object-contain" />
                </div>
            </div>

            <!-- Caption & Prev/Next Bar -->
            <div class="flex flex-col justify-between gap-4 p-6 sm:flex-row sm:items-end">
                <div class="min-w-0">
                    <div class="text-[11px] font-extrabold uppercase tracking-[0.14em] text-[#9A6E14]">
                        {{ modalItem.category || typeLabel(modalItem.media_type) }}
                        <span v-if="modalItem.published_label"> · {{ modalItem.published_label }}</span>
                    </div>
                    <h3 class="mt-1 text-base font-extrabold text-[#14201E] sm:text-lg">{{ modalItem.title }}</h3>
                    <p v-if="modalItem.summary" class="mt-1.5 text-xs leading-relaxed text-[#546460] sm:text-sm">
                        {{ modalItem.summary }}
                    </p>
                </div>

                <div v-if="filteredItems.length > 1" class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        @click="prevModal"
                        aria-label="Sebelumnya"
                        class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-[#FAF6EC] text-[#1E242B] transition hover:bg-[#F47B25] hover:text-white"
                    >
                        <ChevronLeft class="h-4 w-4" />
                    </button>
                    <span class="text-xs font-bold tabular-nums text-[#6E7C79]">
                        {{ (activeModalIndex ?? 0) + 1 }} / {{ filteredItems.length }}
                    </span>
                    <button
                        type="button"
                        @click="nextModal"
                        aria-label="Berikutnya"
                        class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-[#FAF6EC] text-[#1E242B] transition hover:bg-[#F47B25] hover:text-white"
                    >
                        <ChevronRight class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
