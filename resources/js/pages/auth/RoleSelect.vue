<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Bike,
    ChevronDown,
    ChevronRight,
    KeyRound,
    LoaderCircle,
    Lock,
    Mail,
    MapPin,
    ScanLine,
    ShieldCheck,
    Store,
    Users,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface DemoAccount {
    name: string;
    email: string;
    phone?: string | null;
    role: string;
}

const props = defineProps<{
    event?: {
        name?: string;
        tagline?: string;
        venue_name?: string;
    };
    canResetPassword?: boolean;
    status?: string;
    demoBuyerAccounts?: DemoAccount[];
    demoStaffAccounts?: DemoAccount[];
    demoPasswordHint?: string;
}>();

const page = usePage<{
    auth?: {
        user?: { name: string; role?: string; role_label?: string } | null;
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

const form = useForm({
    email: '',
    password: '',
    remember: false,
    intended_role: '',
});

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.has('staff') || params.has('tim')) {
        showStaffSection.value = true;
    }
});

const activePortal = computed(() => {
    const b = page.props.auth?.buyer;
    const u = page.props.auth?.user;
    if (u && u.role === 'buyer' && b?.portal_token) {
        return { name: u.name, href: `/my/${b.portal_token}` };
    }
    if (u) return { name: u.name, href: '/dashboard' };
    const pf = page.props.auth?.parentFamily;
    if (pf) return { name: pf.parent_name, href: '/parent/dashboard' };
    if (b) return { name: b.name, href: `/my/${b.portal_token}` };
    return null;
});

function submitLogin() {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
}

function fillDemo(identifier: string) {
    form.email = identifier;
    if (props.demoPasswordHint) {
        form.password = props.demoPasswordHint;
    }
}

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
    <Head :title="`Masuk — ${props.event?.name || 'GALAKSI 2027'}`" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-28 pt-3 sm:pt-6 lg:max-w-lg lg:pb-16 lg:pt-10">
        <!-- Active Session Shortcut -->
        <div
            v-if="activePortal"
            class="mb-4 flex flex-col items-center justify-between gap-3 rounded-2xl bg-[#EBF6F3] px-4 py-3 text-xs ring-1 ring-[#007B69]/20 sm:flex-row sm:px-5"
        >
            <div class="text-center sm:text-left">
                <span class="text-[#546460]">Anda sedang masuk sebagai </span>
                <strong class="text-[#005E50]">{{ activePortal.name }}</strong>
            </div>
            <Link
                :href="activePortal.href"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#007B69] px-4 py-1.5 text-xs font-extrabold text-white transition hover:bg-[#006153]"
            >
                <span>Buka Portal Saya</span>
                <ArrowRight class="h-3.5 w-3.5" />
            </Link>
        </div>

        <!-- Unified Single Login Card (Pengunjung Umum & Wali Murid SAANS) -->
        <div
            class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-8 lg:border-0 lg:shadow-[0_24px_64px_rgba(16,42,35,0.09)] lg:ring-1 lg:ring-black/[0.06]"
        >
            <div class="text-center">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69]">
                    <Users class="h-6 w-6" />
                </div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                    {{ props.event?.name || 'GALAKSI 2027' }}
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl">Masuk Akun GALAKSI</h1>
                <p class="mt-1.5 text-xs leading-relaxed text-[#546460]">
                    Satu pintu login untuk <strong>Pengunjung Umum</strong> maupun <strong>Wali Murid SAANS</strong>.
                </p>
            </div>

            <div
                v-if="status"
                class="mt-4 rounded-2xl bg-[#EBF6F3] px-4 py-2.5 text-center text-xs font-bold text-[#005E50] ring-1 ring-[#007B69]/20"
            >
                {{ status }}
            </div>

            <form @submit.prevent="submitLogin" class="mt-6 space-y-4">
                <div>
                    <FloatingInput
                        id="unified-login-email"
                        v-model="form.email"
                        label="Email atau Nomor WhatsApp"
                        type="text"
                        inputmode="email"
                        autocomplete="username"
                        required
                        autofocus
                        :icon="Mail"
                        :has-error="Boolean(form.errors.email)"
                    />
                    <InputError class="mt-1.5" :message="form.errors.email" />
                </div>

                <div>
                    <FloatingInput
                        id="unified-login-password"
                        v-model="form.password"
                        label="Kata Sandi"
                        type="password"
                        autocomplete="current-password"
                        required
                        :icon="Lock"
                        :has-error="Boolean(form.errors.password)"
                    />
                    <InputError class="mt-1.5" :message="form.errors.password" />
                </div>

                <div class="flex items-center justify-between text-xs">
                    <label class="flex cursor-pointer items-center gap-2 font-medium text-[#4D5E5A]">
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300 text-[#007B69] focus:ring-[#007B69]/30"
                        />
                        <span>Ingat saya</span>
                    </label>
                    <Link v-if="canResetPassword" :href="route('password.request')" class="font-bold text-[#007B69] hover:underline">
                        Lupa sandi?
                    </Link>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] text-sm font-extrabold text-white shadow-sm transition hover:bg-[#006153] active:scale-[0.99] disabled:opacity-60"
                >
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    <span>Masuk Sekarang</span>
                    <ArrowRight v-if="!form.processing" class="h-4 w-4" />
                </button>
            </form>

            <!-- Register CTA -->
            <div
                class="mt-5 flex flex-col items-center justify-between gap-2 rounded-2xl border border-[#DCEAE4] bg-[#F7FAF8] px-4 py-3 text-xs sm:flex-row"
            >
                <span class="text-[#5C6B68]">Belum punya akun pengunjung / wali murid?</span>
                <Link href="/register" class="inline-flex items-center gap-1 font-extrabold text-[#007B69] hover:underline">
                    <span>Daftar Akun Baru</span>
                    <ArrowRight class="h-3.5 w-3.5" />
                </Link>
            </div>

            <!-- Demo Quick-Fill (Pengunjung & Wali Murid) -->
            <div v-if="(demoBuyerAccounts?.length || 0) > 0" class="mt-4 rounded-2xl border border-dashed border-[#007B69]/25 bg-[#F4FAF8] p-3">
                <div class="mb-2 flex items-center justify-between gap-2 text-[10px] font-extrabold uppercase tracking-wider text-[#006858]">
                    <span>Akun Demo Pengunjung &amp; Wali Murid</span>
                    <span v-if="demoPasswordHint" class="font-mono lowercase text-[#60706D]">pass: {{ demoPasswordHint }}</span>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="acc in demoBuyerAccounts"
                        :key="acc.email"
                        type="button"
                        @click="fillDemo(acc.phone || acc.email)"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-white px-3 py-1 text-[11px] font-bold text-[#005E50] ring-1 ring-[#007B69]/20 transition hover:bg-[#007B69] hover:text-white"
                    >
                        <span>{{ acc.name }}</span>
                        <span class="rounded bg-[#EBF6F3] px-1.5 py-0.5 text-[9px] font-extrabold text-[#007B69]">{{ acc.role }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Collapsible Staff, Tenant & Panitia Portal -->
        <div class="mt-5 border-t border-[#E5EAE8] pt-4">
            <button
                type="button"
                @click="showStaffSection = !showStaffSection"
                class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white/85 px-4 py-3 text-left transition hover:bg-white"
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

                <div v-if="(demoStaffAccounts?.length || 0) > 0" class="mt-3 border-t border-[#EFECE4] pt-3">
                    <div class="mb-2 flex items-center justify-between gap-2 text-[10px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                        <span>Akun Demo Staf, Tenant &amp; Panitia</span>
                        <span v-if="demoPasswordHint" class="font-mono lowercase text-[#60706D]">pass: {{ demoPasswordHint }}</span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="acc in demoStaffAccounts"
                            :key="acc.email"
                            type="button"
                            @click="fillDemo(acc.email)"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[#FAF8F1] px-3 py-1 text-[11px] font-bold text-[#14201E] ring-1 ring-[#EAE0C8] transition hover:bg-[#064E3B] hover:text-[#F2C24E]"
                        >
                            <span>{{ acc.name }}</span>
                            <span class="rounded bg-white px-1.5 py-0.5 text-[9px] font-extrabold text-[#9A6E14]">{{ acc.role }}</span>
                        </button>
                    </div>
                </div>

                <div v-if="showInfoBooth" class="mt-3 border-t border-[#EFECE4] pt-3 text-xs text-[#6E7C79]">
                    Ingin mendaftar jadi Tenant Bazar?
                    <Link href="/info-booth#form-daftar-tenant" class="font-bold text-[#007B69] hover:underline">Daftar Booth di Info Booth →</Link>
                </div>
            </div>
        </div>
    </main>
</template>
