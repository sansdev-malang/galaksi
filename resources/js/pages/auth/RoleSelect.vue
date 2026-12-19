<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Bike, ChevronDown, ChevronRight, KeyRound, MapPin, ScanLine, ShieldCheck, Store, Ticket, Users } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

defineOptions({ layout: PublicLayout });

const page = usePage<{
    auth?: {
        user?: { name: string; role_label?: string } | null;
        parentFamily?: { parent_name: string } | null;
        buyer?: { name: string; portal_token: string } | null;
    };
    publicShell?: {
        visibility?: {
            pages?: Record<string, boolean>;
        };
    };
}>();

const showInfoBooth = computed(() => page.props.publicShell?.visibility?.pages?.info_booth ?? true);
const showStaffSection = ref(false);

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.has('staff') || params.has('tim')) {
        showStaffSection.value = true;
    }
});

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
        title: 'Pengunjung & Pembeli Tiket',
        badge: 'Umum',
        desc: 'Cek QR e-Ticket, pantau pesanan Bazar F&B, atau login dengan akun email Anda.',
        href: '/buyer/login',
        icon: Ticket,
    },
    {
        key: 'parent',
        title: 'Wali Murid SAANS',
        badge: 'PAUD · SD · SMP',
        desc: 'Khusus orang tua siswa SAANS untuk klaim 2 tiket Festival gratis & pilih kursi VVIP.',
        href: '/parent/login',
        icon: Users,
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
    <Head title="Login — GALAKSI 2027" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-28 pt-3 sm:pt-6 lg:max-w-2xl lg:pb-16 lg:pt-12">
        <!-- Seamless Centered Header (Desktop Focus; App Bar handles title on Mobile) -->
        <div class="mx-auto hidden max-w-xl text-center lg:block">
            <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]"> Portal Pengunjung GALAKSI 2027 </span>
            <h1 class="text-galaksi-gold mt-1 inline-block text-4xl font-extrabold tracking-tight">Masuk ke Akun Anda</h1>
            <p class="mt-2 text-sm leading-relaxed text-[#546460]">
                Pilih akses pengunjung umum atau akun keluarga Wali Murid SAANS untuk mulai mengelola tiket &amp; pesanan Anda.
            </p>
        </div>

        <!-- Mobile Intro Caption -->
        <p class="px-1 text-xs leading-relaxed text-[#546460] lg:hidden">
            Pilih akses masuk Anda di bawah ini untuk melihat e-Ticket, pesanan Bazar, atau klaim tiket Wali Murid SAANS.
        </p>

        <!-- Active Session Shortcut -->
        <div
            v-if="activePortal"
            class="mt-3 flex flex-col items-center justify-between gap-3 rounded-2xl bg-[#EBF6F3] px-4 py-3 text-xs ring-1 ring-[#007B69]/20 sm:flex-row sm:px-5 lg:mt-6"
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

        <!-- Primary Visitor Entry Card (Focused & Simple: Only 2 clear choices) -->
        <div class="mt-3.5 space-y-3 lg:mt-8">
            <Link
                v-for="role in visitorRoles"
                :key="role.key"
                :href="role.href"
                class="shadow-2xs group flex items-center justify-between gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-4 transition hover:border-[#007B69]/40 hover:shadow-[0_14px_34px_rgba(16,42,35,0.08)] sm:p-5"
            >
                <div class="flex min-w-0 items-start gap-3.5">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69] transition group-hover:bg-[#007B69] group-hover:text-white"
                    >
                        <component :is="role.icon" class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-extrabold text-[#14201E] transition group-hover:text-[#007B69] sm:text-base">
                                {{ role.title }}
                            </span>
                            <span class="rounded-full bg-[#FAF6EC] px-2 py-0.5 text-[10px] font-bold text-[#9A6E14] ring-1 ring-[#EAE0C8]">
                                {{ role.badge }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs leading-relaxed text-[#5C6B68]">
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

        <!-- Register CTA -->
        <div
            class="mt-4 flex flex-col items-center justify-between gap-2 rounded-2xl border border-[#DCEAE4] bg-[#F7FAF8] px-4 py-3 text-xs sm:flex-row"
        >
            <span class="text-[#5C6B68]">Belum punya akun pengunjung?</span>
            <Link href="/register" class="inline-flex items-center gap-1 font-extrabold text-[#007B69] hover:underline">
                <span>Daftar Akun Baru</span>
                <ArrowRight class="h-3.5 w-3.5" />
            </Link>
        </div>

        <!-- Collapsible Staff, Tenant & Panitia Portal (Hidden by default so visitors stay focused) -->
        <div class="mt-6 border-t border-[#E5EAE8] pt-5">
            <button
                type="button"
                @click="showStaffSection = !showStaffSection"
                class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white/80 px-4 py-3 text-left transition hover:bg-white"
            >
                <div class="flex min-w-0 items-center gap-2.5">
                    <KeyRound class="h-4 w-4 shrink-0 text-[#9A6E14]" />
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold text-[#2E3C39]">Portal Tim Pelaksana, Tenant &amp; Panitia</div>
                        <div class="text-[11px] text-[#6E7C79]">Khusus petugas operasional, tenant booth bazar, runner, dan admin</div>
                    </div>
                </div>
                <ChevronDown
                    :class="[
                        'h-4 w-4 shrink-0 text-[#6E7C79] transition-transform duration-200',
                        showStaffSection ? 'rotate-180 text-[#9A6E14]' : '',
                    ]"
                />
            </button>

            <div v-if="showStaffSection" class="shadow-2xs mt-3 rounded-2xl border border-slate-200/80 bg-white p-4">
                <div class="divide-y divide-[#EFECE4]">
                    <Link
                        v-for="role in operatorRoles"
                        :key="role.key"
                        :href="role.href"
                        class="group flex items-center justify-between gap-3.5 py-3.5 transition first:pt-1 last:pb-1"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <component
                                :is="role.icon"
                                class="mt-0.5 h-4 w-4 shrink-0 text-[#9A6E14] transition group-hover:scale-110 group-hover:text-[#007B69]"
                            />
                            <div class="min-w-0">
                                <div class="text-xs font-extrabold text-[#14201E] transition group-hover:text-[#007B69] sm:text-sm">
                                    {{ role.title }}
                                </div>
                                <p class="mt-0.5 text-[11px] leading-relaxed text-[#5C6B68]">
                                    {{ role.desc }}
                                </p>
                            </div>
                        </div>

                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#F3F6F5] text-[#5C6B68] transition group-hover:translate-x-0.5 group-hover:bg-[#007B69] group-hover:text-white"
                        >
                            <ChevronRight class="h-3.5 w-3.5" />
                        </span>
                    </Link>
                </div>

                <div v-if="showInfoBooth" class="mt-3 border-t border-[#EFECE4] pt-3 text-xs text-[#6E7C79]">
                    Ingin mendaftar jadi Tenant Bazar?
                    <Link href="/info-booth#form-daftar-tenant" class="font-bold text-[#007B69] hover:underline">Daftar Booth di Info Booth →</Link>
                </div>
            </div>
        </div>
    </main>
</template>
