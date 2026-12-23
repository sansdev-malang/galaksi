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
    <main class="galaksi-app-enter mx-auto w-full max-w-xl bg-[#F8F9FB] pb-28 lg:hidden">
        <!-- Fixed Mobile Top Bar (matches Bazar & Home) -->
        <header
            class="fixed inset-x-0 top-0 z-30 mx-auto max-w-xl border-b border-[#EEDFB4]/70 bg-[#FBF0CE] px-4 py-3 pt-[max(0.85rem,calc(env(safe-area-inset-top)+0.4rem))]"
        >
            <div class="flex items-center justify-between gap-2.5">
                <div class="flex min-w-0 items-center gap-2.5">
                    <Link
                        href="/"
                        aria-label="Kembali ke Beranda"
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.07)] ring-1 ring-black/[0.05] transition active:scale-95"
                    >
                        <ArrowLeft class="h-5 w-5 stroke-[2.2]" />
                    </Link>
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#9A4E16]">Pusat Informasi</div>
                        <h1 class="truncate text-[16px] font-bold leading-tight text-[#1E242B]">Informasi Acara &amp; Venue</h1>
                    </div>
                </div>

                <span
                    class="inline-flex shrink-0 items-center gap-1 rounded-full bg-white px-3 py-1.5 text-[11px] font-bold text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.06)] ring-1 ring-black/[0.05]"
                >
                    <Calendar class="h-3.5 w-3.5 text-[#D96B27]" />
                    <span>16 Jan 2027</span>
                </span>
            </div>
        </header>
        <div class="h-[calc(70px+env(safe-area-inset-top))]" aria-hidden="true" />

        <div class="space-y-4 px-4 pt-3">
            <section class="space-y-3">
                <Link
                    v-for="card in cards"
                    :key="`mob-info-${card.slug}`"
                    :href="`/informasi/${card.slug}`"
                    class="block overflow-hidden rounded-[22px] border border-slate-200/75 bg-white shadow-[0_4px_20px_rgba(15,23,42,0.045),0_1px_2px_rgba(15,23,42,0.03)] transition active:scale-[0.99]"
                >
                    <div class="relative h-40 bg-[#1E242B]">
                        <img :src="card.image" :alt="card.title" class="h-full w-full object-cover object-center" />
                        <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/20 to-transparent" />
                        <div class="absolute inset-x-0 bottom-0 p-4 text-white">
                            <span
                                class="inline-block rounded-full bg-[#F47B25] px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-white"
                            >
                                {{ card.badge }}
                            </span>
                            <h2 class="mt-1.5 text-[16px] font-bold leading-tight">{{ card.title }}</h2>
                        </div>
                    </div>
                    <div class="flex items-center justify-between gap-3 p-4">
                        <p class="line-clamp-2 text-[12.5px] leading-relaxed text-[#5F6B7A]">{{ card.subtitle }}</p>
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#FFF5EC] text-[#D96B27]">
                            <ChevronRight class="h-4 w-4" />
                        </span>
                    </div>
                </Link>
            </section>

            <section
                v-if="venueGuides.length > 0"
                class="space-y-3 rounded-[22px] border border-slate-200/75 bg-white p-4 shadow-[0_4px_20px_rgba(15,23,42,0.045)]"
            >
                <h2 class="text-[11px] font-bold uppercase tracking-[0.14em] text-[#D96B27]">Panduan Venue &amp; Hari-H</h2>
                <div v-for="guide in venueGuides" :key="`mob-infoguide-${guide.key}`" class="flex items-start gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#FFF5EC] text-[#D96B27]">
                        <MapPin v-if="guide.key === 'lokasi'" class="h-4 w-4" />
                        <Clock v-else-if="guide.key === 'gate'" class="h-4 w-4" />
                        <QrCode v-else class="h-4 w-4" />
                    </div>
                    <div class="min-w-0">
                        <div class="text-[13px] font-bold text-[#1E242B]">{{ guide.title }}</div>
                        <p class="mt-0.5 text-[12px] leading-relaxed text-[#64748B]">{{ guide.desc }}</p>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <!-- Desktop Editorial Layout (>= 1024px) -->
    <main class="mx-auto hidden w-full max-w-[1520px] space-y-8 px-8 py-8 lg:block lg:px-14">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-200/80 pb-6">
            <div>
                <Link href="/" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#D96B27] hover:underline">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Beranda</span>
                </Link>
                <div class="mt-3 flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.16em] text-[#D96B27]">
                    <Info class="h-3.5 w-3.5" />
                    <span>Informasi Acara &amp; Venue</span>
                </div>
                <h1 class="mt-1 text-[34px] font-bold tracking-[-0.025em] text-[#1E242B]">Informasi Resmi {{ event?.name || 'GALAKSI 2027' }}</h1>
                <p class="mt-1.5 max-w-2xl text-[14.5px] text-[#5F6B7A]">
                    Panduan lengkap mengenai rangkaian panggung pentas seni, tata letak zona kursi auditorium, serta area bazar kuliner di
                    {{ event?.venue_name || 'Graha Cakrawala UM' }}.
                </p>
            </div>
            <div class="rounded-2xl bg-[#FFF5EC] px-4 py-3 text-right text-xs ring-1 ring-[#D96B27]/15">
                <div class="flex items-center justify-end gap-1.5 font-bold text-[#1E242B]">
                    <Calendar class="h-3.5 w-3.5 text-[#D96B27]" />
                    <span>{{ cms?.event_date_label || 'Sabtu, 16 Januari 2027' }}</span>
                </div>
                <div class="mt-0.5 text-[#9A4E16]">
                    {{ event?.venue_name || 'Graha Cakrawala UM' }} · {{ cms?.open_gate_label || 'Open Gate 07.30 WIB' }}
                </div>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-6">
            <Link
                v-for="card in cards"
                :key="`desk-info-${card.slug}`"
                :href="`/informasi/${card.slug}`"
                class="group flex flex-col overflow-hidden rounded-3xl border border-slate-200/75 bg-white shadow-[0_4px_20px_rgba(15,23,42,0.045)] transition hover:-translate-y-0.5 hover:border-[#D96B27]/40 hover:shadow-md"
            >
                <div class="relative h-56 overflow-hidden bg-[#1E242B]">
                    <img :src="card.image" :alt="card.title" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" />
                    <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/15 to-transparent" />
                    <span class="absolute left-4 top-4 rounded-full bg-[#F47B25] px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-white">
                        {{ card.badge }}
                    </span>
                </div>
                <div class="flex flex-1 flex-col justify-between p-5">
                    <div>
                        <h2 class="text-lg font-bold text-[#1E242B] transition group-hover:text-[#D96B27]">{{ card.title }}</h2>
                        <p class="mt-1.5 line-clamp-3 text-xs leading-relaxed text-[#5F6B7A]">{{ card.detail || card.subtitle }}</p>
                    </div>
                    <div class="mt-4 inline-flex items-center gap-1.5 text-xs font-bold text-[#D96B27]">
                        <span>Baca Informasi Lengkap</span>
                        <ArrowRight class="h-3.5 w-3.5 transition group-hover:translate-x-1" />
                    </div>
                </div>
            </Link>
        </div>

        <div
            v-if="rundownItems.length > 0 || venueGuides.length > 0"
            class="grid grid-cols-12 gap-8 rounded-3xl border border-slate-200/75 bg-[#F8F9FB] p-7"
        >
            <div class="col-span-5 space-y-4">
                <h2 class="text-xs font-bold uppercase tracking-[0.14em] text-[#D96B27]">Ringkasan Rundown</h2>
                <div class="space-y-3">
                    <div v-for="item in rundownItems" :key="`info-run-${item.time}`" class="flex items-start gap-3">
                        <span class="w-16 shrink-0 text-xs font-bold tabular-nums text-[#D96B27]">{{ item.time }}</span>
                        <div>
                            <div class="text-xs font-bold text-[#1E242B]">{{ item.title }}</div>
                            <div class="text-[11px] text-[#5F6B7A]">{{ item.desc }}</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-span-7 space-y-4 border-l border-slate-200/80 pl-8">
                <h2 class="text-xs font-bold uppercase tracking-[0.14em] text-[#D96B27]">Panduan Venue</h2>
                <div class="grid grid-cols-3 gap-4">
                    <div
                        v-for="guide in venueGuides"
                        :key="`desk-infoguide-${guide.key}`"
                        class="rounded-2xl border border-slate-200/75 bg-white p-4"
                    >
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#FFF5EC] text-[#D96B27]">
                            <MapPin v-if="guide.key === 'lokasi'" class="h-4 w-4" />
                            <Clock v-else-if="guide.key === 'gate'" class="h-4 w-4" />
                            <QrCode v-else class="h-4 w-4" />
                        </div>
                        <div class="mt-3 text-xs font-bold text-[#1E242B]">{{ guide.title }}</div>
                        <p class="mt-1 text-[11px] leading-relaxed text-[#5F6B7A]">{{ guide.desc }}</p>
                    </div>
                </div>
            </div>
        </div>
    </main>
</template>
