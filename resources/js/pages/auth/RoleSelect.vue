<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Bike, ChevronRight, KeyRound, MapPin, ScanLine, ShieldCheck, Store, Ticket } from 'lucide-vue-next';
import { computed } from 'vue';

defineOptions({ layout: PublicLayout });

const page = usePage<{
    auth?: {
        user?: { name: string; role_label?: string } | null;
        parentFamily?: { parent_name: string } | null;
        buyer?: { name: string; portal_token: string } | null;
    };
}>();

const activePortal = computed(() => {
    const u = page.props.auth?.user;
    if (u) return { name: u.name, href: '/dashboard' };
    const pf = page.props.auth?.parentFamily;
    if (pf) return { name: pf.parent_name, href: '/parent/dashboard' };
    const b = page.props.auth?.buyer;
    if (b) return { name: b.name, href: `/my/${b.portal_token}` };
    return null;
});

const visitorRoles = [
    {
        key: 'buyer',
        title: 'Pembeli Tiket & Akun Umum',
        desc: 'Cek QR e-Ticket, riwayat pesanan Bazar F&B, atau login akun umum.',
        href: '/buyer/login',
        icon: Ticket,
    },
    {
        key: 'parent',
        title: 'Wali Murid SAANS (Per KK)',
        desc: 'Masuk pakai Nomor KK & Kode Akses untuk klaim 2 tiket Festival gratis & kursi VVIP.',
        href: '/parent/login',
        icon: KeyRound,
    },
];

const operatorRoles = [
    {
        key: 'tenant',
        title: 'Tenant F&B / Pemilik Booth',
        desc: 'Konfirmasi pesanan bazar online dan atur status buka booth.',
        href: '/login?role=tenant',
        icon: Store,
    },
    {
        key: 'runner',
        title: 'Runner / Kurir Bazar',
        desc: 'Ambil pesanan siap dari booth dan antar ke Hub Bazar Utama.',
        href: '/login?role=runner',
        icon: Bike,
    },
    {
        key: 'gate',
        title: 'Petugas Gate & Resepsionis',
        desc: 'Scan QR check-in e-Ticket, penukaran gelang, dan proses upgrade kelas di tempat.',
        href: '/login?role=gate',
        icon: ScanLine,
    },
    {
        key: 'hub',
        title: 'Petugas Hub Bazar Utama',
        desc: 'Pantau kiriman kurir runner, verifikasi PIN pengambilan, dan serah terima order Bazar F&B.',
        href: '/login?role=hub',
        icon: MapPin,
    },
    {
        key: 'admin',
        title: 'Admin & Super Admin Panitia',
        desc: 'Dashboard eksekutif, transaksi tiket, approval tenant, dan pengaturan sistem.',
        href: '/login?role=admin',
        icon: ShieldCheck,
    },
];
</script>

<template>
    <Head title="Pilih Portal Masuk — GALAKSI 2027" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-24 pt-4 lg:max-w-[1520px] lg:px-14 lg:pb-16 lg:pt-12">
        <!-- Seamless Centered Header (Desktop Focus; App Bar handles title on Mobile) -->
        <div class="mx-auto hidden max-w-2xl text-center lg:block">
            <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]"> Portal Akses GALAKSI 2027 </span>
            <h1 class="text-galaksi-gold mt-1 inline-block text-4xl font-extrabold tracking-tight">Pilih Akun untuk Masuk</h1>
            <p class="mt-2 text-sm leading-relaxed text-[#546460]">
                Pilih kategori pengguna di bawah ini agar langsung diarahkan ke halaman login dan portal masing-masing.
            </p>
        </div>

        <!-- Active Session Shortcut -->
        <div
            v-if="activePortal"
            class="mx-auto flex max-w-3xl flex-col items-center justify-between gap-3 rounded-2xl bg-[#EBF6F3] px-5 py-3.5 text-xs ring-1 ring-[#007B69]/20 sm:flex-row lg:mt-7"
        >
            <div class="text-center sm:text-left">
                <span class="text-[#546460]">Anda sedang masuk sebagai </span>
                <strong class="text-[#005E50]">{{ activePortal.name }}</strong>
            </div>
            <Link
                :href="activePortal.href"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#007B69] px-4 py-1.5 text-xs font-extrabold text-white transition hover:bg-[#006153]"
            >
                <span>Lanjut ke Portal Saya</span>
                <ArrowRight class="h-3.5 w-3.5" />
            </Link>
        </div>

        <!-- Balanced 2-Column App Card / Borderless Editorial Layout -->
        <div class="mx-auto mt-4 grid max-w-5xl grid-cols-1 gap-4 lg:mt-10 lg:grid-cols-2 lg:gap-16">
            <!-- Left Column: Visitors & Parents -->
            <div
                class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 lg:rounded-none lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none"
            >
                <div class="border-b border-[#E5EAE8] pb-3">
                    <span class="text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#007B69]"> Pengunjung &amp; Keluarga </span>
                    <p class="mt-0.5 text-xs text-[#6E7C79]">Untuk pembeli e-Ticket umum, peserta bazar, dan wali murid SAANS.</p>
                </div>

                <div class="divide-y divide-[#EFECE4]">
                    <Link
                        v-for="role in visitorRoles"
                        :key="role.key"
                        :href="role.href"
                        class="group flex items-center justify-between gap-4 py-5 transition"
                    >
                        <div class="flex min-w-0 items-start gap-4">
                            <component :is="role.icon" class="mt-0.5 h-5 w-5 shrink-0 text-[#007B69] transition group-hover:scale-110" />
                            <div class="min-w-0">
                                <div class="text-sm font-extrabold text-[#14201E] transition group-hover:text-[#007B69] sm:text-base">
                                    {{ role.title }}
                                </div>
                                <p class="mt-0.5 text-xs leading-relaxed text-[#5C6B68]">
                                    {{ role.desc }}
                                </p>
                            </div>
                        </div>

                        <span
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#F3F6F5] text-[#5C6B68] transition group-hover:translate-x-0.5 group-hover:bg-[#007B69] group-hover:text-white"
                        >
                            <ChevronRight class="h-4 w-4" />
                        </span>
                    </Link>
                </div>

                <div class="mt-4 border-t border-[#EFECE4] pt-4 text-xs text-[#6E7C79]">
                    Belum punya akun umum?
                    <Link href="/register" class="font-bold text-[#007B69] hover:underline">Daftar Akun Baru →</Link>
                </div>
            </div>

            <!-- Right Column: Operators, Tenants & Panitia -->
            <div
                class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 lg:rounded-none lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none"
            >
                <div class="border-b border-[#E5EAE8] pb-3">
                    <span class="text-[11px] font-extrabold uppercase tracking-[0.16em] text-[#9A6E14]"> Tim Pelaksana &amp; Tenant </span>
                    <p class="mt-0.5 text-xs text-[#6E7C79]">Khusus pengelola booth bazar, kurir runner, petugas gate, dan panitia.</p>
                </div>

                <div class="divide-y divide-[#EFECE4]">
                    <Link
                        v-for="role in operatorRoles"
                        :key="role.key"
                        :href="role.href"
                        class="group flex items-center justify-between gap-4 py-4 transition"
                    >
                        <div class="flex min-w-0 items-start gap-4">
                            <component
                                :is="role.icon"
                                class="mt-0.5 h-5 w-5 shrink-0 text-[#9A6E14] transition group-hover:scale-110 group-hover:text-[#007B69]"
                            />
                            <div class="min-w-0">
                                <div class="text-sm font-extrabold text-[#14201E] transition group-hover:text-[#007B69] sm:text-base">
                                    {{ role.title }}
                                </div>
                                <p class="mt-0.5 text-xs leading-relaxed text-[#5C6B68]">
                                    {{ role.desc }}
                                </p>
                            </div>
                        </div>

                        <span
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#F3F6F5] text-[#5C6B68] transition group-hover:translate-x-0.5 group-hover:bg-[#007B69] group-hover:text-white"
                        >
                            <ChevronRight class="h-4 w-4" />
                        </span>
                    </Link>
                </div>

                <div class="mt-4 border-t border-[#EFECE4] pt-4 text-xs text-[#6E7C79]">
                    Ingin mendaftar jadi Tenant Bazar?
                    <Link href="/info-booth#form-daftar-tenant" class="font-bold text-[#007B69] hover:underline">Daftar Booth di Info Booth →</Link>
                </div>
            </div>
        </div>
    </main>
</template>
