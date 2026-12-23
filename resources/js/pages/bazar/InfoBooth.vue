<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import FloatingSelect, { type SelectOption } from '@/components/FloatingSelect.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    FileText,
    KeyRound,
    Lock,
    Mail,
    Phone,
    QrCode,
    Sparkles,
    Store,
    Tag,
    TriangleAlert,
    Truck,
    User,
    UtensilsCrossed,
} from 'lucide-vue-next';
import { computed } from 'vue';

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

const emptyBooths = computed<AvailableBoothOption[]>(() => props.availableBooths || []);
const summary = computed(() => ({
    total: props.boothSummary?.total ?? 28,
    occupied: props.boothSummary?.occupied ?? 0,
    pending: props.boothSummary?.pending ?? 0,
    available: props.boothSummary?.available ?? emptyBooths.value.length,
}));

const categoryOptions = ['Makanan Berat', 'Minuman & Pastry', 'Dessert & Camilan', 'UMKM & Kreatif'] as const;

const boothSelectOptions = computed<SelectOption[]>(() => [
    { value: '', label: 'Biar Panitia Menentukan Booth Kosong', description: 'Panitia akan memilihkan lokasi strategis yang tersedia' },
    ...emptyBooths.value.map((slot) => ({
        value: slot.code,
        label: `Booth ${slot.code}`,
        description: `${slot.zone} (${slot.zone_title})`,
    })),
]);

const categorySelectOptions = categoryOptions.map((cat) => ({ value: cat, label: cat }));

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
});

function submitRegistration() {
    form.post('/daftar-tenant', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.preferred_booth = '';
            form.redirect_to = 'info-booth';
        },
    });
}

const tenantHighlights = [
    {
        key: 'hub',
        title: 'Terintegrasi dengan Runner & Hub Bazar',
        desc: 'Pesanan dari menu Bazar F&B masuk ke dashboard tenant. Saat selesai disiapkan, runner panitia mengantar ke Hub Bazar Utama.',
        badgeClass: 'bg-[#FFF5EC] text-[#D96B27]',
    },
    {
        key: 'qris',
        title: 'Pembayaran QRIS Otomatis',
        desc: 'Pembeli bayar langsung via HP tanpa antre kembalian di booth. Omzet dan komisi tercatat otomatis per tenant.',
        badgeClass: 'bg-[#FFF5EC] text-[#D96B27]',
    },
    {
        key: 'portal',
        title: 'Portal Kasir Khusus Tenant',
        desc: 'Email & kata sandi yang didaftarkan langsung menjadi akun login Portal Tenant setelah disetujui oleh panitia.',
        badgeClass: 'bg-[#FFF5EC] text-[#D96B27]',
    },
];
</script>

<template>
    <Head title="Info Booth &amp; Pendaftaran Tenant GALAKSI 2027 - SAANS" />

    <main class="relative z-10 mx-auto w-full max-w-xl bg-[#F8F9FB] pb-24 lg:max-w-[1520px] lg:bg-transparent lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Fixed Mobile Top Bar (< 1024px, matches Bazar & Informasi) -->
        <div class="lg:hidden">
            <header
                class="fixed inset-x-0 top-0 z-30 mx-auto max-w-xl border-b border-[#EEDFB4]/70 bg-[#FBF0CE] px-4 py-3 pt-[max(0.85rem,calc(env(safe-area-inset-top)+0.4rem))]"
            >
                <div class="flex items-center justify-between gap-2.5">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <Link
                            href="/bazar"
                            aria-label="Kembali ke Bazar"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-[#1E242B] shadow-[0_3px_12px_rgba(15,23,42,0.07)] ring-1 ring-black/[0.05] transition active:scale-95"
                        >
                            <ArrowLeft class="h-5 w-5 stroke-[2.2]" />
                        </Link>
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#9A4E16]">Kemitraan Tenant</div>
                            <h1 class="truncate text-[16px] font-bold leading-tight text-[#1E242B]">Info Booth Bazar</h1>
                        </div>
                    </div>

                    <Link
                        href="/bazar"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-3 py-2 text-[11.5px] font-bold text-[#D96B27] shadow-[0_3px_12px_rgba(15,23,42,0.06)] ring-1 ring-black/[0.05] transition active:scale-95"
                    >
                        <UtensilsCrossed class="h-3.5 w-3.5" />
                        <span>Bazar</span>
                    </Link>
                </div>
            </header>
            <div class="h-[calc(70px+env(safe-area-inset-top))]" aria-hidden="true" />
        </div>

        <div class="space-y-4 px-4 pt-3 lg:space-y-0 lg:px-0 lg:pt-0">
            <!-- Mobile Quick Action CTA (< 1024px) -->
            <div class="lg:hidden">
                <a
                    href="#form-daftar-tenant"
                    class="flex h-11 w-full items-center justify-center gap-2 rounded-full bg-[#F47B25] px-5 text-[13px] font-bold text-white shadow-[0_8px_22px_rgba(244,123,37,0.24)] transition active:scale-[0.985]"
                >
                    <Store class="h-4 w-4" />
                    <span>Daftar Tenant Sekarang</span>
                </a>
            </div>

            <!-- Desktop Hero Intro (>= 1024px) -->
            <div class="hidden flex-row items-end justify-between gap-6 border-b border-slate-200/80 pb-7 lg:flex">
                <div>
                    <span class="block text-[11px] font-bold uppercase tracking-[0.18em] text-[#D96B27]"> Ketersediaan &amp; Kemitraan Tenant </span>
                    <h1 class="mt-1 text-[34px] font-bold tracking-[-0.025em] text-[#1E242B]">
                        {{ cms?.infobooth_headline || 'Info Booth & Pendaftaran Tenant' }}
                    </h1>
                    <p class="mt-2 max-w-2xl text-[14.5px] leading-relaxed text-[#5F6B7A]">
                        {{
                            cms?.infobooth_subheadline ||
                            'Pantau ketersediaan booth bazar dan daftarkan usaha tenant Anda langsung melalui formulir di bawah ini.'
                        }}
                    </p>
                </div>

                <div class="grid w-full grid-cols-2 gap-2.5 sm:flex sm:w-auto sm:flex-wrap sm:items-center">
                    <Link
                        href="/bazar"
                        class="inline-flex items-center justify-center gap-1.5 rounded-full bg-white px-4 py-2.5 text-xs font-bold text-[#1E242B] ring-1 ring-black/[0.08] transition hover:bg-slate-50 active:scale-95 sm:py-2"
                    >
                        <UtensilsCrossed class="h-3.5 w-3.5 text-[#D96B27]" />
                        <span>Menu Bazar F&amp;B</span>
                    </Link>
                    <a
                        href="#form-daftar-tenant"
                        class="inline-flex items-center justify-center gap-1.5 rounded-full bg-[#F47B25] px-5 py-2.5 text-xs font-bold text-white shadow-[0_6px_18px_rgba(244,123,37,0.25)] transition hover:bg-[#E06A18] active:scale-95 sm:py-2"
                    >
                        <Store class="h-3.5 w-3.5" />
                        <span>Daftar Tenant</span>
                    </a>
                </div>
            </div>

            <!-- 1. Ketersediaan Booth Summary Cards (Horizontal Strip on Mobile, 4-col on Desktop) -->
            <section class="no-scrollbar flex gap-2.5 overflow-x-auto pb-0.5 lg:mt-7 lg:grid lg:grid-cols-4 lg:gap-6 lg:overflow-visible">
                <div
                    class="min-w-[138px] shrink-0 rounded-[20px] border border-slate-200/75 bg-white p-3.5 shadow-[0_4px_18px_rgba(15,23,42,0.04)] lg:min-w-0 lg:p-5"
                >
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[#64748B] lg:text-[11px]">Total Kapasitas</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-[#1E242B] lg:mt-1.5 lg:text-3xl">{{ summary.total }}</div>
                    <div class="mt-0.5 text-[10px] text-[#64748B] lg:text-[11px]">4 zona bazar</div>
                </div>

                <div
                    class="min-w-[138px] shrink-0 rounded-[20px] border border-[#1F9D5B]/25 bg-[#EEF9F2] p-3.5 shadow-[0_4px_18px_rgba(31,157,91,0.06)] lg:min-w-0 lg:p-5"
                >
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[#177A46] lg:text-[11px]">Masih Kosong</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-[#136539] lg:mt-1.5 lg:text-3xl">{{ summary.available }}</div>
                    <div class="mt-0.5 text-[10px] font-medium text-[#177A46] lg:text-[11px]">Siap dipilih</div>
                </div>

                <div
                    class="min-w-[138px] shrink-0 rounded-[20px] border border-slate-200/75 bg-white p-3.5 shadow-[0_4px_18px_rgba(15,23,42,0.04)] lg:min-w-0 lg:p-5"
                >
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[#64748B] lg:text-[11px]">Sudah Terisi</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-[#1E242B] lg:mt-1.5 lg:text-3xl">{{ summary.occupied }}</div>
                    <div class="mt-0.5 text-[10px] text-[#64748B] lg:text-[11px]">Tenant aktif</div>
                </div>

                <div
                    class="min-w-[138px] shrink-0 rounded-[20px] border border-[#F3DFC8] bg-[#FFF5EC] p-3.5 shadow-[0_4px_18px_rgba(217,107,39,0.05)] lg:min-w-0 lg:p-5"
                >
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[#D96B27] lg:text-[11px]">Menunggu ACC</div>
                    <div class="mt-1 text-xl font-bold tabular-nums text-[#9A4E16] lg:mt-1.5 lg:text-3xl">{{ summary.pending }}</div>
                    <div class="mt-0.5 text-[10px] text-[#9A4E16] lg:text-[11px]">Verifikasi</div>
                </div>
            </section>

            <!-- 2. Formulir Pendaftaran Tenant (Khusus di Menu Info Booth, Terpisah dari Sponsor) -->
            <section id="form-daftar-tenant" class="mt-6 scroll-mt-24 border-t border-slate-200/70 pt-6 lg:mt-10 lg:pt-10">
                <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:gap-12">
                    <!-- Left Column: Alur & Keunggulan Tenant -->
                    <div class="lg:col-span-5">
                        <span class="block text-[11px] font-bold uppercase tracking-[0.16em] text-[#D96B27]"> Pendaftaran Tenant Bazar </span>
                        <h2 class="mt-1 text-xl font-bold tracking-[-0.02em] text-[#1E242B] sm:text-2xl">Buka Booth Usaha di {{ eventMeta.name }}</h2>
                        <p class="mt-2 text-xs leading-relaxed text-[#5F6B7A] sm:text-sm">
                            Pilih nomor booth yang masih kosong pada formulir di samping, lalu isi data usaha dan akun kasir Anda. Pengelolaan daftar
                            menu (tambah, ubah harga, foto &amp; stok tanpa batas) dilakukan langsung setelah Anda login ke Portal Tenant.
                        </p>

                        <div class="mt-6 space-y-5">
                            <div v-for="item in tenantHighlights" :key="item.key" class="flex items-start gap-4">
                                <div :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', item.badgeClass]">
                                    <Truck v-if="item.key === 'hub'" class="h-4 w-4" />
                                    <QrCode v-else-if="item.key === 'qris'" class="h-4 w-4" />
                                    <KeyRound v-else class="h-4 w-4" />
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-[#1E242B] sm:text-sm">{{ item.title }}</div>
                                    <p class="mt-0.5 text-xs leading-relaxed text-[#5F6B7A]">{{ item.desc }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Form -->
                    <div class="lg:col-span-7">
                        <div class="rounded-[24px] border border-slate-200/75 bg-white p-5 shadow-[0_12px_36px_rgba(15,23,42,0.06)] sm:p-8">
                            <div v-if="registeredTenant" class="py-4 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#EEF9F2] text-[#1F9D5B]">
                                    <CheckCircle2 class="h-6 w-6" />
                                </div>
                                <h3 class="mt-4 text-lg font-bold text-[#1E242B]">Pendaftaran Tenant Berhasil Terkirim</h3>
                                <p class="mt-1.5 text-xs leading-relaxed text-[#5F6B7A] sm:text-sm">
                                    Usaha <strong>{{ registeredTenant.name }}</strong> (kode
                                    <span class="font-mono font-bold text-[#D96B27]">{{ registeredTenant.code }}</span
                                    >) telah tercatat dan menunggu konfirmasi dari panitia. Setelah disetujui, silakan login ke Portal Tenant untuk
                                    menambahkan daftar menu &amp; foto produk Anda.
                                </p>

                                <div class="mx-auto mt-5 max-w-md rounded-2xl bg-[#F8F9FB] p-4 text-left text-xs ring-1 ring-black/[0.05]">
                                    <div class="flex justify-between py-1">
                                        <span class="text-[#64748B]">Pengajuan Booth</span>
                                        <span class="font-bold text-[#D96B27]">{{ registeredTenant.booth_number || 'Menunggu Penempatan' }}</span>
                                    </div>
                                    <div class="flex justify-between py-1">
                                        <span class="text-[#64748B]">Email Login Kasir</span>
                                        <span class="font-bold text-[#1E242B]">{{ registeredTenant.operator_email }}</span>
                                    </div>
                                    <div class="flex justify-between py-1">
                                        <span class="text-[#64748B]">Kategori</span>
                                        <span class="font-bold text-[#1E242B]">{{ registeredTenant.category }}</span>
                                    </div>
                                    <div class="flex justify-between py-1">
                                        <span class="text-[#64748B]">Status Akun</span>
                                        <span class="font-bold text-[#D96B27]">Menunggu Persetujuan Panitia</span>
                                    </div>
                                </div>

                                <div class="mt-6 flex flex-wrap justify-center gap-3">
                                    <Link
                                        href="/bazar"
                                        class="rounded-full bg-[#FFF5EC] px-5 py-2 text-xs font-bold text-[#D96B27] transition hover:bg-[#F47B25] hover:text-white"
                                    >
                                        Lihat Katalog Bazar F&amp;B
                                    </Link>
                                    <Link
                                        href="/login?role=tenant"
                                        class="rounded-full bg-[#1E242B] px-5 py-2 text-xs font-bold text-white transition hover:bg-slate-800"
                                    >
                                        Portal Login Tenant
                                    </Link>
                                </div>
                            </div>

                            <form v-else @submit.prevent="submitRegistration" class="space-y-4">
                                <div class="flex items-center justify-between border-b border-slate-100 pb-3.5">
                                    <div>
                                        <span class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#D96B27]"> Formulir Tenant Bazar </span>
                                        <h3 class="mt-0.5 text-base font-bold text-[#1E242B]">Daftarkan Usaha &amp; Booth</h3>
                                    </div>
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#FFF5EC] text-[#D96B27]">
                                        <Store class="h-4 w-4" />
                                    </span>
                                </div>

                                <!-- Preferred Booth Picker + Category -->
                                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                    <div>
                                        <FloatingSelect
                                            id="tenant-preferred-booth"
                                            v-model="form.preferred_booth"
                                            label="Nomor Booth Kosong"
                                            :options="boothSelectOptions"
                                            :icon="Store"
                                            :has-error="Boolean(form.errors.preferred_booth)"
                                        />
                                        <p v-if="form.errors.preferred_booth" class="mt-1 text-[11px] font-semibold text-rose-600">
                                            {{ form.errors.preferred_booth }}
                                        </p>
                                    </div>

                                    <FloatingSelect
                                        id="tenant-category"
                                        v-model="form.category"
                                        label="Kategori Booth"
                                        :options="categorySelectOptions"
                                        :icon="Tag"
                                    />
                                </div>

                                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                    <div>
                                        <FloatingInput
                                            id="tenant-name"
                                            v-model="form.name"
                                            label="Nama Usaha / Booth"
                                            type="text"
                                            required
                                            :icon="Store"
                                            :has-error="Boolean(form.errors.name)"
                                        />
                                        <p v-if="form.errors.name" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.name }}</p>
                                    </div>
                                    <div>
                                        <FloatingInput
                                            id="tenant-desc"
                                            v-model="form.description"
                                            label="Deskripsi Singkat (Opsional)"
                                            type="text"
                                            :icon="FileText"
                                        />
                                    </div>
                                </div>

                                <div class="border-t border-[#F0EFEA] pt-4">
                                    <div class="mb-3.5 text-xs font-extrabold text-[#14201E]">Data Penanggung Jawab &amp; Akun Kasir</div>
                                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                        <div>
                                            <FloatingInput
                                                id="tenant-operator-name"
                                                v-model="form.operator_name"
                                                label="Nama Penanggung Jawab"
                                                type="text"
                                                required
                                                :icon="User"
                                                :has-error="Boolean(form.errors.operator_name)"
                                            />
                                        </div>
                                        <div>
                                            <FloatingInput
                                                id="tenant-operator-phone"
                                                v-model="form.operator_phone"
                                                label="Nomor WhatsApp / HP"
                                                type="tel"
                                                inputmode="tel"
                                                required
                                                :icon="Phone"
                                                :has-error="Boolean(form.errors.operator_phone)"
                                            />
                                        </div>
                                        <div>
                                            <FloatingInput
                                                id="tenant-operator-email"
                                                v-model="form.operator_email"
                                                label="Email Login Kasir"
                                                type="email"
                                                inputmode="email"
                                                required
                                                :icon="Mail"
                                                :has-error="Boolean(form.errors.operator_email)"
                                            />
                                            <p v-if="form.errors.operator_email" class="mt-1 text-[11px] font-semibold text-rose-600">
                                                {{ form.errors.operator_email }}
                                            </p>
                                        </div>
                                        <div>
                                            <FloatingInput
                                                id="tenant-operator-password"
                                                v-model="form.operator_password"
                                                label="Kata Sandi (Min. 6 Karakter)"
                                                type="password"
                                                required
                                                :icon="Lock"
                                                :has-error="Boolean(form.errors.operator_password)"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div class="flex items-start gap-3 rounded-2xl border border-[#F3DFC8] bg-[#FFF5EC]/70 p-3.5 text-xs text-[#7D4D2B]">
                                    <UtensilsCrossed class="mt-0.5 h-4 w-4 shrink-0 text-[#D96B27]" />
                                    <div>
                                        <div class="font-bold text-[#1E242B]">Kelola Menu Setelah Login Tenant</div>
                                        <p class="mt-0.5 text-[11px] leading-relaxed text-[#6E5C4E]">
                                            Tambah menu tanpa batas jumlah, atur harga, stok, &amp; unggah foto produk langsung dari Portal Tenant
                                            setelah akun disetujui panitia.
                                        </p>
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
                                    class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[13.5px] font-bold text-white shadow-[0_8px_22px_rgba(244,123,37,0.28)] transition hover:bg-[#E06A18] active:scale-[0.99] disabled:opacity-60 sm:text-sm"
                                >
                                    <Sparkles class="h-4 w-4" />
                                    <span>{{ form.processing ? 'Mengirim Pendaftaran...' : 'Kirim Pendaftaran Tenant' }}</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>
</template>
