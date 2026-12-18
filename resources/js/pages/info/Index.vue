<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Calendar, ChevronRight, Clock, Info, MapPin, QrCode } from 'lucide-vue-next';
import { computed } from 'vue';

defineOptions({ layout: PublicLayout });

interface InfoCardItem {
    slug: string;
    badge: string;
    title: string;
    subtitle: string;
    detail: string;
    href: string;
    image: string;
}

interface Props {
    event?: {
        name?: string;
        tagline?: string;
        venue_name?: string;
        venue_address?: string;
    };
    infoCards?: InfoCardItem[];
    cms?: {
        organizer_name?: string;
        event_date_label?: string;
        open_gate_label?: string;
        venue_guides?: Array<{ key: string; title: string; desc: string; badgeClass: string; is_active?: boolean }>;
        rundown_items?: Array<{ time: string; title: string; desc: string; is_active?: boolean }>;
    };
}

const props = defineProps<Props>();

const cards = computed(() => props.infoCards || []);
const venueGuides = computed(() => (props.cms?.venue_guides || []).filter((item) => item.is_active !== false));
const rundownItems = computed(() => (props.cms?.rundown_items || []).filter((item) => item.is_active !== false));
</script>

<template>
    <Head :title="`Informasi Acara & Venue — ${event?.name || 'GALAKSI 2027'}`" />

    <!-- Mobile App Layout (< 1024px) -->
    <main class="galaksi-app-enter mx-auto w-full max-w-xl space-y-4 px-4 pb-24 pt-3 lg:hidden">
        <div class="rounded-3xl bg-gradient-to-br from-[#064E3B] via-[#006858] to-teal-700 p-4 text-white shadow-md">
            <Link
                href="/"
                class="inline-flex items-center gap-1 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold text-white/95 active:scale-95"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Beranda</span>
            </Link>
            <div class="mt-3 text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#F2C24E]">Pusat Informasi</div>
            <h1 class="mt-0.5 text-lg font-black leading-tight">Informasi Acara, Venue &amp; Bazar</h1>
            <p class="mt-1 text-[11px] leading-relaxed text-emerald-50/90">
                {{ cms?.event_date_label || 'Sabtu, 16 Januari 2027' }} · {{ event?.venue_name || 'Graha Cakrawala UM' }}
            </p>
        </div>

        <section class="space-y-3">
            <Link
                v-for="card in cards"
                :key="`mob-info-${card.slug}`"
                :href="`/informasi/${card.slug}`"
                class="shadow-2xs block overflow-hidden rounded-3xl border border-slate-200/80 bg-white transition active:scale-[0.99]"
            >
                <div class="relative h-40 bg-[#0B251F]">
                    <img :src="card.image" :alt="card.title" class="h-full w-full object-cover object-center" />
                    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-transparent" />
                    <div class="absolute inset-x-0 bottom-0 p-4 text-white">
                        <span class="inline-block rounded-full bg-[#F2C24E] px-2.5 py-0.5 text-[10px] font-extrabold text-[#052920]">
                            {{ card.badge }}
                        </span>
                        <h2 class="mt-1 text-base font-extrabold leading-tight">{{ card.title }}</h2>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3 p-4">
                    <p class="line-clamp-2 text-xs leading-relaxed text-slate-600">{{ card.subtitle }}</p>
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#EBF6F3] text-[#007B69]">
                        <ChevronRight class="h-4 w-4" />
                    </span>
                </div>
            </Link>
        </section>

        <section v-if="venueGuides.length > 0" class="shadow-2xs space-y-3 rounded-3xl border border-slate-200/80 bg-white p-4">
            <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Panduan Venue &amp; Hari-H</h2>
            <div v-for="guide in venueGuides" :key="`mob-infoguide-${guide.key}`" class="flex items-start gap-3">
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
        </section>
    </main>

    <!-- Desktop Editorial Layout (>= 1024px) -->
    <main class="mx-auto hidden w-full max-w-[1440px] space-y-10 px-8 py-10 lg:block lg:px-14">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-[#ECEAE4] pb-6">
            <div>
                <Link href="/" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#007B69] hover:underline">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Beranda</span>
                </Link>
                <div class="mt-3 flex items-center gap-2 text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                    <Info class="h-3.5 w-3.5" />
                    <span>Informasi Acara &amp; Venue (Bukan Liputan)</span>
                </div>
                <h1 class="text-galaksi-gold mt-1 inline-block text-3xl font-black tracking-tight">
                    Informasi Resmi {{ event?.name || 'GALAKSI 2027' }}
                </h1>
                <p class="mt-1.5 max-w-2xl text-sm text-[#546460]">
                    Panduan lengkap mengenai rangkaian panggung pentas seni, tata letak zona kursi auditorium, serta area bazar kuliner di
                    {{ event?.venue_name || 'Graha Cakrawala UM' }}.
                </p>
            </div>
            <div class="rounded-2xl border border-[#ECEAE4] bg-[#FAF9F5] px-4 py-3 text-right text-xs">
                <div class="flex items-center justify-end gap-1.5 font-extrabold text-[#14201E]">
                    <Calendar class="h-3.5 w-3.5 text-[#007B69]" />
                    <span>{{ cms?.event_date_label || 'Sabtu, 16 Januari 2027' }}</span>
                </div>
                <div class="mt-0.5 text-[#5C6B68]">
                    {{ event?.venue_name || 'Graha Cakrawala UM' }} · {{ cms?.open_gate_label || 'Open Gate 07.30 WIB' }}
                </div>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-6">
            <Link
                v-for="card in cards"
                :key="`desk-info-${card.slug}`"
                :href="`/informasi/${card.slug}`"
                class="group flex flex-col overflow-hidden rounded-3xl border border-[#ECEAE4] bg-white shadow-sm transition hover:-translate-y-0.5 hover:border-[#007B69]/40 hover:shadow-md"
            >
                <div class="relative h-56 overflow-hidden bg-[#0B251F]">
                    <img :src="card.image" :alt="card.title" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" />
                    <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/15 to-transparent" />
                    <span
                        class="absolute left-4 top-4 rounded-full bg-[#F2C24E] px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-[#052920]"
                    >
                        {{ card.badge }}
                    </span>
                </div>
                <div class="flex flex-1 flex-col justify-between p-5">
                    <div>
                        <h2 class="text-lg font-extrabold text-[#14201E] transition group-hover:text-[#007B69]">{{ card.title }}</h2>
                        <p class="mt-1.5 line-clamp-3 text-xs leading-relaxed text-[#546460]">{{ card.detail || card.subtitle }}</p>
                    </div>
                    <div class="mt-4 inline-flex items-center gap-1.5 text-xs font-extrabold text-[#007B69]">
                        <span>Baca Informasi Lengkap</span>
                        <ArrowRight class="h-3.5 w-3.5 transition group-hover:translate-x-1" />
                    </div>
                </div>
            </Link>
        </div>

        <div
            v-if="rundownItems.length > 0 || venueGuides.length > 0"
            class="grid grid-cols-12 gap-8 rounded-3xl border border-[#ECEAE4] bg-[#FAF9F5] p-7"
        >
            <div class="col-span-5 space-y-4">
                <h2 class="text-xs font-extrabold uppercase tracking-[0.14em] text-[#006858]">Ringkasan Rundown</h2>
                <div class="space-y-3">
                    <div v-for="item in rundownItems" :key="`info-run-${item.time}`" class="flex items-start gap-3">
                        <span class="w-16 shrink-0 text-xs font-extrabold tabular-nums text-[#007B69]">{{ item.time }}</span>
                        <div>
                            <div class="text-xs font-bold text-[#14201E]">{{ item.title }}</div>
                            <div class="text-[11px] text-[#5C6B68]">{{ item.desc }}</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-span-7 space-y-4 border-l border-[#ECEAE4] pl-8">
                <h2 class="text-xs font-extrabold uppercase tracking-[0.14em] text-[#006858]">Panduan Venue</h2>
                <div class="grid grid-cols-3 gap-4">
                    <div v-for="guide in venueGuides" :key="`desk-infoguide-${guide.key}`" class="rounded-2xl border border-[#ECEAE4] bg-white p-4">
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
        </div>
    </main>
</template>
