<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Award,
    CheckCircle2,
    Handshake,
    Megaphone,
    Sparkles,
    TriangleAlert,
    Users,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface SponsorItem {
    id?: number;
    name: string;
    tier_type?: string;
    role_label?: string | null;
    image_path: string;
    website_url?: string | null;
}

interface SubmittedInquiry {
    brand_name: string;
    pic_name: string;
    support_type: string;
}

const props = defineProps<{
    event?: { name?: string; tagline?: string; venue_name?: string };
    sponsors?: {
        main?: SponsorItem[];
        partner?: SponsorItem[];
    };
    cms?: {
        organizer_name?: string;
        sponsor_hero_eyebrow?: string;
        sponsor_hero_title?: string;
        sponsor_hero_desc?: string;
        sponsor_impacts?: Array<{ key: string; title: string; desc: string; badgeClass: string }>;
    };
    submittedInquiry?: SubmittedInquiry | null;
}>();

const eventMeta = {
    name: props.event?.name || 'GALAKSI 2027',
    tagline: props.event?.tagline || 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
    venueName: props.event?.venue_name || 'Graha Cakrawala UM',
};

const mainSponsors = computed<SponsorItem[]>(() =>
    props.sponsors?.main && props.sponsors.main.length > 0
        ? props.sponsors.main
        : [
              { name: 'PROFAST', role_label: 'Sponsor Utama Acara', image_path: '/images/galaksi/sponsors/sponsor-profast.png' },
              { name: 'Vauza Tamma Abadi', role_label: 'Sponsor Utama Perjalanan & Kemitraan', image_path: '/images/galaksi/sponsors/sponsor-vauza.jpg' },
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

const impactHighlights = computed(() =>
    props.cms?.sponsor_impacts && props.cms.sponsor_impacts.length > 0
        ? props.cms.sponsor_impacts
        : [
              {
                  key: 'audience',
                  title: '1.000+ Keluarga & Publik',
                  desc: 'Menjangkau wali murid lintas jenjang PAUD, SD, SMP Sekolah Alam Anak Saleh serta pengunjung umum Malang Raya.',
                  badgeClass: 'bg-[#E3F4F0] text-[#007B69]',
              },
              {
                  key: 'exposure',
                  title: 'Eksposur Panggung & Digital',
                  desc: 'Penempatan logo pada LED panggung utama Graha Cakrawala UM, portal e-Ticket digital, dan publikasi resmi acara.',
                  badgeClass: 'bg-[#FCF2DC] text-[#B87D14]',
              },
              {
                  key: 'branding',
                  title: 'Apresiasi & Branding Resmi',
                  desc: 'Penyebutan resmi oleh MC utama di panggung Graha Cakrawala UM, materi publikasi digital, dan dokumentasi acara.',
                  badgeClass: 'bg-[#E8F3FC] text-[#155E95]',
              },
          ],
);

const loadedImages = ref<Record<string, boolean>>({});
function markImageLoaded(key: string) {
    loadedImages.value[key] = true;
}

onMounted(() => {
    document.querySelectorAll<HTMLImageElement>('img[data-sponsor-key]').forEach((img) => {
        const key = img.dataset.sponsorKey;
        if (key && img.complete) {
            loadedImages.value[key] = true;
        }
    });
});

const form = useForm({
    brand_name: '',
    pic_name: '',
    contact_info: '',
    support_type: 'Sponsor Utama' as 'Sponsor Utama' | 'Pendukung Acara' | 'Mitra Media & Komunitas',
    notes: '',
});

const localError = ref('');
const showSubmittedCard = ref(Boolean(props.submittedInquiry));

function submitInquiry() {
    localError.value = '';
    if (form.brand_name.trim().length < 2) {
        localError.value = 'Mohon isi nama perusahaan atau brand Anda.';
        return;
    }
    if (form.pic_name.trim().length < 2) {
        localError.value = 'Mohon isi nama penanggung jawab (PIC).';
        return;
    }
    if (form.contact_info.trim().length < 6) {
        localError.value = 'Mohon masukkan nomor telepon atau email aktif.';
        return;
    }

    form.post('/sponsor/inquiries', {
        preserveScroll: true,
        onSuccess: () => {
            showSubmittedCard.value = true;
            form.reset('brand_name', 'pic_name', 'contact_info', 'notes');
        },
    });
}
</script>

<template>
    <Head title="Sponsor & Mitra GALAKSI 2027 - SAANS" />

    <main class="relative z-10 mx-auto w-full max-w-[1520px] px-4 pb-28 pt-6 sm:px-8 sm:pt-8 lg:px-14 lg:pb-16">
            <!-- Hero Intro -->
            <div class="mx-auto max-w-3xl text-center">
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                    {{ cms?.sponsor_hero_eyebrow || 'Kemitraan & Kolaborasi' }}
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">
                    {{ cms?.sponsor_hero_title || 'Bagian dari Perjalanan Talenta Anak Saleh' }}
                </h1>
                <p class="mt-2.5 text-xs leading-relaxed text-[#546460] sm:text-sm">
                    {{ cms?.sponsor_hero_desc || `Apresiasi mendalam bagi para sponsor dan mitra kolaborasi yang membersamai terselenggaranya Gelaran Aktualisasi Talenta, Seni dan Prestasi ${eventMeta.name} di ${eventMeta.venueName}.` }}
                </p>
            </div>

            <!-- Pure Borderless Sponsor Logos (Zero Pills/Badges) -->
            <section class="mt-10 text-center">
                <div class="text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                    Sponsored By
                </div>

                <div class="mt-6 flex flex-wrap items-center justify-center gap-10 sm:gap-16">
                    <div
                        v-for="sponsor in mainSponsors"
                        :key="sponsor.name"
                        class="flex flex-col items-center gap-2.5"
                    >
                        <div class="relative flex h-16 min-w-[140px] items-center justify-center sm:h-20">
                            <div
                                v-if="!loadedImages[`main-${sponsor.image_path}`]"
                                class="absolute inset-0 animate-pulse rounded-2xl bg-[#EEF3F1]"
                            />
                            <img
                                :src="sponsor.image_path"
                                :alt="sponsor.name"
                                :data-sponsor-key="`main-${sponsor.image_path}`"
                                decoding="async"
                                @load="markImageLoaded(`main-${sponsor.image_path}`)"
                                @error="markImageLoaded(`main-${sponsor.image_path}`)"
                                :class="[
                                    'relative h-16 w-auto max-w-[230px] object-contain transition duration-300 hover:scale-105 sm:h-20',
                                    loadedImages[`main-${sponsor.image_path}`] ? 'opacity-100' : 'opacity-0',
                                ]"
                            />
                        </div>
                        <div class="text-xs font-bold text-[#3F514E]">{{ sponsor.role_label || 'Sponsor Utama' }}</div>
                    </div>
                </div>
            </section>

            <!-- Collaboration Partners Pure Logos -->
            <section class="mt-12 text-center">
                <div class="text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#7D8A87]">
                    Collaboration Partners
                </div>

                <div class="mx-auto mt-6 flex max-w-4xl flex-wrap items-center justify-center gap-6 sm:gap-9">
                    <div
                        v-for="partner in partnerSponsors"
                        :key="partner.name"
                        class="relative flex h-12 min-w-[72px] items-center justify-center sm:h-14"
                    >
                        <div
                            v-if="!loadedImages[`partner-${partner.image_path}`]"
                            class="absolute inset-0 animate-pulse rounded-xl bg-[#F0F4F2]"
                        />
                        <img
                            :src="partner.image_path"
                            :alt="partner.name"
                            :data-sponsor-key="`partner-${partner.image_path}`"
                            decoding="async"
                            @load="markImageLoaded(`partner-${partner.image_path}`)"
                            @error="markImageLoaded(`partner-${partner.image_path}`)"
                            :class="[
                                'relative h-12 w-auto max-w-[130px] rounded-xl object-contain transition duration-300 hover:scale-105 sm:h-14',
                                loadedImages[`partner-${partner.image_path}`] ? 'opacity-100' : 'opacity-0',
                            ]"
                        />
                    </div>
                </div>
            </section>

            <!-- Impact & Partnership Inquiry Section -->
            <section class="mt-16 border-t border-[#F0EFEA] pt-12">
                <div class="grid grid-cols-1 gap-10 lg:grid-cols-12 lg:gap-14">
                    <!-- Left: Benefits -->
                    <div class="lg:col-span-6">
                        <span class="block text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#006858]">
                            Ajukan Dukungan
                        </span>
                        <h2 class="text-galaksi-gold mt-1 inline-block text-xl font-extrabold tracking-tight sm:text-2xl">
                            Bergabung Sebagai Mitra {{ eventMeta.name }}
                        </h2>
                        <p class="mt-2 text-xs leading-relaxed text-[#546460] sm:text-sm">
                            Kolaborasi bersama Sekolah Alam Anak Saleh menghadirkan nilai positif bagi pendidikan sekaligus memperkenalkan brand Anda kepada lebih dari seribu audiens di Graha Cakrawala UM.
                        </p>

                        <div class="mt-7 space-y-5">
                            <div
                                v-for="item in impactHighlights"
                                :key="item.key"
                                class="flex items-start gap-4"
                            >
                                <div :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', item.badgeClass]">
                                    <Users v-if="item.key === 'audience'" class="h-4 w-4" />
                                    <Megaphone v-else-if="item.key === 'exposure'" class="h-4 w-4" />
                                    <Handshake v-else class="h-4 w-4" />
                                </div>
                                <div>
                                    <div class="text-xs font-extrabold text-[#14201E] sm:text-sm">{{ item.title }}</div>
                                    <p class="mt-0.5 text-xs leading-relaxed text-[#5C6B68]">{{ item.desc }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Clean Partnership Inquiry Form -->
                    <div class="lg:col-span-6">
                        <div class="rounded-3xl bg-white/95 p-6 shadow-[0_20px_56px_rgba(16,42,35,0.08)] ring-1 ring-black/[0.06] sm:p-8">
                            <div v-if="showSubmittedCard && submittedInquiry" class="py-6 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#E6F4F1] text-[#007B69]">
                                    <CheckCircle2 class="h-6 w-6" />
                                </div>
                                <h3 class="mt-4 text-base font-extrabold text-[#14201E]">
                                    Terima Kasih, Minat Kemitraan Tercatat
                                </h3>
                                <p class="mt-1.5 text-xs leading-relaxed text-[#546460]">
                                    Tim panitia kemitraan <strong>{{ eventMeta.name }}</strong> akan menghubungi <strong>{{ submittedInquiry.pic_name }}</strong> ({{ submittedInquiry.brand_name }}) untuk menyampaikan proposal resmi paket {{ submittedInquiry.support_type }}.
                                </p>
                                <button
                                    type="button"
                                    @click="showSubmittedCard = false"
                                    class="mt-5 inline-flex cursor-pointer items-center rounded-full bg-[#EBF6F3] px-5 py-2 text-xs font-bold text-[#006858] transition hover:bg-[#007B69] hover:text-white"
                                >
                                    Kirim Pengajuan Lainnya
                                </button>
                            </div>

                            <form v-else @submit.prevent="submitInquiry" class="space-y-4">
                                <div class="flex items-center justify-between border-b border-[#F0EFEA] pb-3.5">
                                    <div>
                                        <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">
                                            Formulir Kemitraan
                                        </span>
                                        <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">
                                            Hubungi Panitia Sponsorship
                                        </h3>
                                    </div>
                                    <Award class="h-5 w-5 text-[#D4A024]" />
                                </div>

                                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nama Brand / Instansi</label>
                                        <input
                                            v-model="form.brand_name"
                                            type="text"
                                            placeholder="Contoh: PT Maju Bersama"
                                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nama Penanggung Jawab</label>
                                        <input
                                            v-model="form.pic_name"
                                            type="text"
                                            placeholder="Nama lengkap PIC"
                                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Nomor Telepon / Email Aktif</label>
                                    <input
                                        v-model="form.contact_info"
                                        type="text"
                                        placeholder="0812xxxxxxxx atau email@perusahaan.com"
                                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                    />
                                </div>

                                <div>
                                    <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Kategori Kemitraan</label>
                                    <div class="grid grid-cols-3 gap-2">
                                        <button
                                            v-for="type in (['Sponsor Utama', 'Pendukung Acara', 'Mitra Media & Komunitas'] as const)"
                                            :key="type"
                                            type="button"
                                            @click="form.support_type = type"
                                            :class="[
                                                'cursor-pointer rounded-xl px-2.5 py-2 text-[11px] font-bold transition',
                                                form.support_type === type
                                                    ? 'bg-[#064E3B] text-[#F2C24E]'
                                                    : 'bg-[#F3F5F4] text-[#3F514E] hover:bg-[#E7ECEA]',
                                            ]"
                                        >
                                            {{ type }}
                                        </button>
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-bold text-[#2E3C39]">Catatan Singkat (Opsional)</label>
                                    <textarea
                                        v-model="form.notes"
                                        rows="2"
                                        placeholder="Rencana bentuk dukungan atau permintaan proposal..."
                                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2 text-xs text-[#14201E] outline-none focus:border-[#007B69] focus:bg-white sm:text-sm"
                                    />
                                </div>

                                <div
                                    v-if="localError || form.errors.brand_name || form.errors.pic_name || form.errors.contact_info || form.errors.support_type"
                                    class="flex items-center gap-2 rounded-xl bg-[#FFF7ED] px-3 py-2 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]"
                                >
                                    <TriangleAlert class="h-3.5 w-3.5 shrink-0 text-[#D97706]" />
                                    <span>{{ localError || form.errors.brand_name || form.errors.pic_name || form.errors.contact_info || form.errors.support_type }}</span>
                                </div>

                                <button
                                    type="submit"
                                    :disabled="form.processing"
                                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-6 py-3 text-xs font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:opacity-60 sm:text-sm"
                                >
                                    <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                                    <span>{{ form.processing ? 'Mengirim...' : 'Ajukan Kemitraan' }}</span>
                                </button>

                                <p class="pt-1 text-center text-[11px] text-[#60706D]">
                                    Ingin mendaftar sebagai Tenant Booth Bazar F&amp;B?
                                    <Link href="/info-booth" class="font-bold text-[#007B69] hover:underline">
                                        Cek ketersediaan booth &amp; daftar di Info Booth →
                                    </Link>
                                </p>
                            </form>
                        </div>
                    </div>
                </div>
            </section>
        </main>
</template>
