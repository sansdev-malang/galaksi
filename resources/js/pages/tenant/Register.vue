<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import FloatingSelect, { type SelectOption } from '@/components/FloatingSelect.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CheckCircle2, FileText, KeyRound, Lock, Mail, Phone, QrCode, Sparkles, Store, Tag, Truck, User, UtensilsCrossed } from 'lucide-vue-next';
import { computed } from 'vue';

defineOptions({ layout: PublicLayout });

interface Props {
    event: {
        name: string;
        venue_name: string;
        commission_percent: number;
    };
    availableBooths?: Array<{
        code: string;
        zone: string;
        zone_title: string;
    }>;
    registeredTenant?: {
        code: string;
        name: string;
        category: string;
        booth_number?: string;
        operator_name: string;
        operator_email: string;
        menu_count: number;
    } | null;
}

const props = defineProps<Props>();

const categoryOptions = ['Makanan Berat', 'Minuman & Pastry', 'Dessert & Camilan', 'UMKM & Kreatif'] as const;

const boothSelectOptions = computed<SelectOption[]>(() => [
    { value: '', label: 'Biar Panitia Menentukan Booth Kosong', description: 'Panitia akan memilihkan lokasi strategis yang tersedia' },
    ...(props.availableBooths || []).map((slot) => ({
        value: slot.code,
        label: `Booth ${slot.code}`,
        description: `${slot.zone} (${slot.zone_title})`,
    })),
]);

const categorySelectOptions: SelectOption[] = categoryOptions.map((cat) => ({ value: cat, label: cat }));

const form = useForm({
    name: '',
    category: 'Makanan Berat',
    preferred_booth: '',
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
        },
    });
}

const tenantHighlights = [
    {
        key: 'hub',
        title: 'Terintegrasi dengan Kurir Runner & Hub',
        desc: 'Pesanan masuk ke dashboard tenant. Begitu selesai dibuat, runner panitia langsung mengambil dan mengantarnya ke Hub Bazar Utama.',
        badgeClass: 'bg-[#E3F4F0] text-[#007B69]',
    },
    {
        key: 'qris',
        title: 'Pembayaran QRIS Otomatis',
        desc: 'Pembeli bayar langsung lewat HP tanpa perlu antre kembalian di booth, dengan laporan omzet tercatat rapi per tenant.',
        badgeClass: 'bg-[#FCF2DC] text-[#B87D14]',
    },
    {
        key: 'portal',
        title: 'Portal Kasir Khusus Tenant',
        desc: 'Email dan kata sandi yang didaftarkan langsung menjadi akun login Portal Tenant untuk konfirmasi pesanan & kelola stok.',
        badgeClass: 'bg-[#E8F3FC] text-[#155E95]',
    },
];
</script>

<template>
    <Head :title="`Pendaftaran Tenant — ${event.name}`" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-8 pt-3 sm:pt-6 lg:max-w-[1520px] lg:px-14 lg:pb-16 lg:pt-8">
        <!-- Mobile Quick Hero Card (< lg) -->
        <div class="p-4.5 mb-4 rounded-3xl bg-gradient-to-br from-[#064E3B] via-[#045E48] to-[#007B69] text-white shadow-md lg:hidden">
            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#F2C24E]">Bazar UMKM {{ event.name }}</span>
            <h1 class="mt-1 text-lg font-black tracking-tight">Daftar Tenant &amp; Booth Bazar</h1>
            <p class="mt-1 text-[11px] leading-relaxed text-emerald-100/85">
                Aktifkan menu &amp; pembayaran QRIS otomatis di {{ event.venue_name }} (komisi acara {{ event.commission_percent }}%).
            </p>
            <Link
                href="/info-booth"
                class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] ring-1 ring-white/20 active:scale-95"
            >
                <Store class="h-3.5 w-3.5" />
                <span>Lihat Denah Booth Kosong →</span>
            </Link>
        </div>

        <!-- Desktop Hero Header (>= lg) -->
        <div class="hidden flex-col justify-between gap-4 border-b border-[#EFECE4] pb-7 lg:flex lg:flex-row lg:items-end">
            <div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#C84B31]">
                    Bazar Kuliner &amp; UMKM {{ event.name }}
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl lg:text-4xl">
                    Pendaftaran Tenant &amp; Booth Bazar
                </h1>
                <p class="mt-2 max-w-2xl text-xs leading-relaxed text-[#546460] sm:text-sm">
                    Daftarkan usaha kuliner maupun produk UMKM Anda untuk bergabung di area expo {{ event.venue_name }} sekaligus mengaktifkan sistem
                    pemesanan QRIS digital.
                </p>
            </div>

            <Link
                href="/info-booth"
                class="inline-flex w-fit items-center gap-1.5 rounded-full bg-[#F3F5F4] px-4 py-2 text-xs font-bold text-[#2E3C39] transition hover:bg-[#E7ECEA]"
            >
                <Store class="h-3.5 w-3.5 text-[#007B69]" />
                <span>Lihat Denah &amp; Booth Kosong</span>
            </Link>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-6 lg:mt-9 lg:grid-cols-12 lg:gap-14">
            <!-- Left Column: Info & Workflow (Moves below form on mobile) -->
            <div class="order-2 space-y-5 lg:order-1 lg:col-span-5 lg:space-y-8">
                <div class="p-4.5 shadow-2xs rounded-3xl border border-slate-200/80 bg-white lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none">
                    <h2 class="text-xs font-extrabold uppercase tracking-[0.15em] text-[#006858]">Keuntungan Bergabung</h2>
                    <div class="mt-4 space-y-4 lg:mt-5 lg:space-y-5">
                        <div v-for="item in tenantHighlights" :key="item.key" class="flex items-start gap-3.5 lg:gap-4">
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
                </div>

                <!-- Clean Transparent Commission & Schedule Box -->
                <div
                    class="p-4.5 shadow-2xs rounded-3xl border border-slate-200/80 bg-white lg:border-0 lg:bg-[#FAFBF9] lg:p-6 lg:shadow-none lg:ring-1 lg:ring-black/[0.05]"
                >
                    <h3 class="text-xs font-extrabold uppercase tracking-[0.14em] text-[#9A6E14]">Alur Verifikasi &amp; Persiapan</h3>
                    <ol class="mt-4 space-y-3 text-xs text-[#465552]">
                        <li class="flex gap-2.5">
                            <span
                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#007B69] text-[10px] font-extrabold text-white"
                                >1</span
                            >
                            <span>Isi profil booth dan buat akun pengelola/kasir di samping.</span>
                        </li>
                        <li class="flex gap-2.5">
                            <span
                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#007B69] text-[10px] font-extrabold text-white"
                                >2</span
                            >
                            <span>Panitia memverifikasi pendaftaran dan menetapkan nomor booth resmi Anda.</span>
                        </li>
                        <li class="flex gap-2.5">
                            <span
                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#D4A024] text-[10px] font-extrabold text-[#14201E]"
                                >3</span
                            >
                            <span>Setelah aktif, Anda bisa langsung menambahkan menu tanpa batas &amp; menerima order di Portal Tenant.</span>
                        </li>
                    </ol>
                </div>
            </div>

            <!-- Right Column: Registration Form OR Success State (Topmost on mobile) -->
            <div class="order-1 lg:order-2 lg:col-span-7">
                <!-- Success Card -->
                <div
                    v-if="registeredTenant"
                    class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-6 text-center sm:p-10 lg:border-0 lg:shadow-[0_24px_60px_rgba(16,42,35,0.09)] lg:ring-1 lg:ring-black/[0.06]"
                >
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-[#E6F4F1] text-[#007B69]">
                        <CheckCircle2 class="h-7 w-7" />
                    </div>
                    <span
                        class="mt-4 inline-block rounded-full bg-[#FAF6EC] px-3.5 py-1 font-mono text-xs font-extrabold text-[#9A6E14] ring-1 ring-[#EAE0C8]"
                    >
                        {{ registeredTenant.code }}
                    </span>
                    <h2 class="mt-3 text-xl font-extrabold text-[#14201E] sm:text-2xl">Pendaftaran Tenant Berhasil Dikirim!</h2>
                    <p class="mx-auto mt-2 max-w-md text-xs leading-relaxed text-[#546460] sm:text-sm">
                        Usaha <strong>{{ registeredTenant.name }}</strong> ({{ registeredTenant.category }}) sudah masuk antrean verifikasi panitia.
                        Setelah disetujui, silakan login ke Portal Tenant untuk menambahkan daftar menu Anda.
                    </p>

                    <div class="mx-auto mt-6 max-w-md rounded-2xl bg-[#FAFBF9] p-4 text-left text-xs ring-1 ring-black/[0.05]">
                        <div class="flex justify-between py-1">
                            <span class="text-[#6E7C79]">Penanggung Jawab</span>
                            <span class="font-bold text-[#14201E]">{{ registeredTenant.operator_name }}</span>
                        </div>
                        <div class="flex justify-between py-1">
                            <span class="text-[#6E7C79]">Email Portal Tenant</span>
                            <span class="font-bold text-[#006858]">{{ registeredTenant.operator_email }}</span>
                        </div>
                        <div class="flex justify-between py-1">
                            <span class="text-[#6E7C79]">Status Saat Ini</span>
                            <span class="font-bold text-[#9A6E14]">Menunggu Verifikasi &amp; Penempatan Booth</span>
                        </div>
                    </div>

                    <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
                        <Link
                            href="/info-booth"
                            class="inline-flex items-center rounded-full bg-[#007B69] px-6 py-2.5 text-xs font-extrabold text-white transition hover:bg-[#006153]"
                        >
                            Lihat Info Booth
                        </Link>
                        <Link
                            href="/daftar-tenant"
                            class="inline-flex items-center rounded-full bg-[#F3F5F4] px-5 py-2.5 text-xs font-bold text-[#2E3C39] transition hover:bg-[#E7ECEA]"
                        >
                            Daftarkan Tenant Lain
                        </Link>
                    </div>
                </div>

                <!-- Registration Form -->
                <form
                    v-else
                    @submit.prevent="submitRegistration"
                    class="p-4.5 shadow-2xs space-y-6 rounded-3xl border border-slate-200/80 bg-white sm:p-8 lg:space-y-7 lg:border-0 lg:shadow-[0_24px_60px_rgba(16,42,35,0.08)] lg:ring-1 lg:ring-black/[0.06]"
                >
                    <!-- 1. Profil Usaha / Booth -->
                    <div>
                        <div class="border-b border-[#F0EFEA] pb-3">
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Bagian 1</span>
                            <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">Informasi Usaha / Booth</h3>
                        </div>

                        <div class="mt-4 space-y-4">
                            <div v-if="availableBooths && availableBooths.length > 0">
                                <FloatingSelect
                                    id="reg-preferred-booth"
                                    v-model="form.preferred_booth"
                                    label="Nomor Booth Kosong (Opsional)"
                                    :options="boothSelectOptions"
                                    :icon="Store"
                                    :has-error="Boolean(form.errors.preferred_booth)"
                                />
                                <p v-if="form.errors.preferred_booth" class="mt-1 text-xs font-semibold text-rose-600">
                                    {{ form.errors.preferred_booth }}
                                </p>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <FloatingInput
                                        id="reg-tenant-name"
                                        v-model="form.name"
                                        label="Nama Usaha / Brand"
                                        type="text"
                                        required
                                        :icon="Store"
                                        :has-error="Boolean(form.errors.name)"
                                    />
                                    <p v-if="form.errors.name" class="mt-1 text-xs font-semibold text-rose-600">{{ form.errors.name }}</p>
                                </div>

                                <FloatingSelect
                                    id="reg-tenant-category"
                                    v-model="form.category"
                                    label="Kategori Booth"
                                    :options="categorySelectOptions"
                                    :icon="Tag"
                                />
                            </div>

                            <div>
                                <FloatingInput
                                    id="reg-tenant-desc"
                                    v-model="form.description"
                                    label="Deskripsi Singkat Produk (Opsional)"
                                    type="text"
                                    :icon="FileText"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- 2. Kelola Menu Setelah Login -->
                    <div class="flex items-start gap-3 rounded-2xl border border-[#DCEAE4] bg-[#F7FAF8] p-3.5 text-xs text-[#45615B]">
                        <UtensilsCrossed class="mt-0.5 h-4 w-4 shrink-0 text-[#007B69]" />
                        <div>
                            <div class="font-extrabold text-[#14201E]">Kelola Menu Setelah Login Tenant</div>
                            <p class="mt-0.5 text-[11px] leading-relaxed text-[#5C6B68]">
                                Tambah menu tanpa batas jumlah, atur harga, stok, &amp; foto produk langsung melalui Portal Tenant setelah akun
                                disetujui.
                            </p>
                        </div>
                    </div>

                    <!-- 2. Akun Pengelola & Kasir Booth -->
                    <div>
                        <div class="border-b border-[#F0EFEA] pb-3">
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]">Bagian 2</span>
                            <h3 class="mt-0.5 text-base font-extrabold text-[#14201E]">Kontak &amp; Akun Kasir Portal Tenant</h3>
                        </div>

                        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <FloatingInput
                                    id="reg-op-name"
                                    v-model="form.operator_name"
                                    label="Nama Pemilik / PIC"
                                    type="text"
                                    required
                                    :icon="User"
                                    :has-error="Boolean(form.errors.operator_name)"
                                />
                                <p v-if="form.errors.operator_name" class="mt-1 text-xs font-semibold text-rose-600">
                                    {{ form.errors.operator_name }}
                                </p>
                            </div>
                            <div>
                                <FloatingInput
                                    id="reg-op-phone"
                                    v-model="form.operator_phone"
                                    label="Nomor WhatsApp / Telepon Aktif"
                                    type="tel"
                                    inputmode="tel"
                                    required
                                    :icon="Phone"
                                    :has-error="Boolean(form.errors.operator_phone)"
                                />
                                <p v-if="form.errors.operator_phone" class="mt-1 text-xs font-semibold text-rose-600">
                                    {{ form.errors.operator_phone }}
                                </p>
                            </div>
                            <div>
                                <FloatingInput
                                    id="reg-op-email"
                                    v-model="form.operator_email"
                                    label="Email Login Kasir"
                                    type="email"
                                    inputmode="email"
                                    required
                                    :icon="Mail"
                                    :has-error="Boolean(form.errors.operator_email)"
                                />
                                <p v-if="form.errors.operator_email" class="mt-1 text-xs font-semibold text-rose-600">
                                    {{ form.errors.operator_email }}
                                </p>
                            </div>
                            <div>
                                <FloatingInput
                                    id="reg-op-password"
                                    v-model="form.operator_password"
                                    label="Kata Sandi Login (Min. 6 Karakter)"
                                    type="password"
                                    required
                                    :icon="Lock"
                                    :has-error="Boolean(form.errors.operator_password)"
                                />
                                <p v-if="form.errors.operator_password" class="mt-1 text-xs font-semibold text-rose-600">
                                    {{ form.errors.operator_password }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-[#F0EFEA] pt-5">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-6 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] active:scale-[0.99] disabled:opacity-50 lg:rounded-full"
                        >
                            <Sparkles class="h-4 w-4 text-[#F2C24E]" />
                            <span>{{ form.processing ? 'Mengirim Pendaftaran...' : 'Kirim Pendaftaran Tenant' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</template>
