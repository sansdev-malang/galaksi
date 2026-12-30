<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Bike,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    KeyRound,
    LoaderCircle,
    Lock,
    Mail,
    MapPin,
    Phone,
    ScanLine,
    Send,
    ShieldCheck,
    Store,
    User,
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
const showEmailForm = ref(Boolean(props.status));
const selectedRoleKey = ref<string>('');
const roleDemoCache = ref<Record<string, DemoAccount[]>>({});
const roleDemoHint = ref<string>(props.demoPasswordHint || '');
const showRegisterModal = ref(false);
const showForgotModal = ref(false);
const forgotSentMessage = ref('');
const isTyping = ref(false);

const form = useForm({
    email: '',
    password: '',
    remember: false,
    intended_role: '',
});

const registerForm = useForm({
    name: '',
    phone: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const forgotForm = useForm({
    email: '',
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
    if (pf) return { name: pf.parent_name, href: b?.portal_token ? `/my/${b.portal_token}` : '/parent/vvip' };
    if (b) return { name: b.name, href: `/my/${b.portal_token}` };
    return null;
});

function submitLogin() {
    form.intended_role = selectedRoleKey.value || '';
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
}

function closeLoginModal() {
    isTyping.value = false;
    showEmailForm.value = false;
    form.clearErrors();
}

function openVisitorLoginModal() {
    isTyping.value = false;
    selectedRoleKey.value = '';
    form.intended_role = '';
    form.email = '';
    form.password = '';
    form.clearErrors();
    showRegisterModal.value = false;
    showForgotModal.value = false;
    showEmailForm.value = true;
}

async function openRoleLoginModal(roleKey: string) {
    isTyping.value = false;
    selectedRoleKey.value = roleKey;
    form.intended_role = roleKey;
    form.email = '';
    form.password = '';
    form.clearErrors();
    showRegisterModal.value = false;
    showForgotModal.value = false;
    showEmailForm.value = true;

    if (roleDemoCache.value[roleKey]) {
        return;
    }

    try {
        const res = await fetch(`/masuk/demo-accounts?role=${encodeURIComponent(roleKey)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data = (await res.json()) as { enabled?: boolean; accounts?: DemoAccount[]; passwordHint?: string };
        roleDemoCache.value[roleKey] = Array.isArray(data.accounts) ? data.accounts : [];
        if (typeof data.passwordHint === 'string' && data.passwordHint !== '') {
            roleDemoHint.value = data.passwordHint;
        }
    } catch {
        // Ignore non-critical demo autofill fetch errors
    }
}

function openRegisterModal() {
    isTyping.value = false;
    showEmailForm.value = false;
    showForgotModal.value = false;
    registerForm.reset();
    registerForm.clearErrors();
    showRegisterModal.value = true;
}

function openForgotModal() {
    isTyping.value = false;
    showEmailForm.value = false;
    showRegisterModal.value = false;
    forgotSentMessage.value = '';
    forgotForm.email = '';
    forgotForm.clearErrors();
    showForgotModal.value = true;
}

function submitRegister() {
    registerForm.post(route('register'), {
        onFinish: () => registerForm.reset('password', 'password_confirmation'),
    });
}

function submitForgotPassword() {
    forgotSentMessage.value = '';
    forgotForm.post(route('password.email'), {
        preserveScroll: true,
        onSuccess: () => {
            forgotSentMessage.value = 'Tautan atur ulang kata sandi telah dikirim jika email atau nomor WhatsApp terdaftar.';
        },
    });
}

function fillDemo(identifier: string) {
    form.email = identifier;
    const hint = roleDemoHint.value || props.demoPasswordHint;
    if (hint) {
        form.password = hint;
    }
}

const operatorRoles = [
    {
        key: 'tenant',
        modalTitle: 'Login Tenant Booth',
        title: 'Tenant F&B / Pemilik Booth',
        desc: 'Konfirmasi pesanan bazar online dan atur status buka booth.',
        modalDesc: 'Masuk untuk mengonfirmasi pesanan makanan/minuman, atur status buka booth, dan kelola stok.',
        href: '/login?role=tenant',
        icon: Store,
    },
    {
        key: 'runner',
        modalTitle: 'Login Runner Pengantar',
        title: 'Runner / Kurir Bazar',
        desc: 'Ambil pesanan siap dari booth dan antar ke Hub Bazar Utama.',
        modalDesc: 'Masuk untuk mengambil pesanan siap dari tenant dan mengantarkannya ke Hub Bazar Utama.',
        href: '/login?role=runner',
        icon: Bike,
    },
    {
        key: 'gate',
        modalTitle: 'Login Petugas Gate & Resepsionis',
        title: 'Petugas Gate & Resepsionis',
        desc: 'Scan QR check-in e-Ticket, penukaran gelang, dan proses upgrade kelas di tempat.',
        modalDesc: 'Masuk untuk scan QR check-in e-Ticket, penukaran gelang warna, dan upgrade kelas di tempat.',
        href: '/login?role=gate',
        icon: ScanLine,
    },
    {
        key: 'hub',
        modalTitle: 'Login Petugas Hub Bazar',
        title: 'Petugas Hub Bazar Utama',
        desc: 'Pantau kiriman kurir runner, verifikasi PIN pengambilan, dan serah terima order Bazar F&B.',
        modalDesc: 'Masuk untuk memantau pesanan masuk dari Runner, verifikasi PIN pembeli, dan serah terima di Hub.',
        href: '/login?role=hub',
        icon: MapPin,
    },
    {
        key: 'admin',
        modalTitle: 'Login Admin Panitia',
        title: 'Admin & Super Admin Panitia',
        desc: 'Dashboard eksekutif, transaksi tiket, approval tenant, dan pengaturan sistem.',
        modalDesc: 'Masuk untuk mengakses Dashboard eksekutif, kuota tiket, approval tenant, dan pengaturan CMS.',
        href: '/login?role=admin',
        icon: ShieldCheck,
    },
];

const activeLoginRole = computed(() => operatorRoles.find((r) => r.key === selectedRoleKey.value) ?? null);
const activeModalDemoAccounts = computed(() =>
    selectedRoleKey.value ? roleDemoCache.value[selectedRoleKey.value] || [] : props.demoBuyerAccounts || [],
);
const activeModalDemoLabel = computed(() =>
    activeLoginRole.value ? `Akun Demo (${activeLoginRole.value.modalTitle.replace('Login ', '')})` : 'Akun Demo Pengunjung & Wali Murid',
);
const activeModalPasswordHint = computed(() => roleDemoHint.value || props.demoPasswordHint || '');
</script>

<template>
    <Head :title="`Masuk — ${props.event?.name || 'GALAKSI 2027'}`" />

    <main
        class="relative z-10 mx-auto w-full max-w-xl bg-white pb-28 lg:my-6 lg:max-w-[460px] lg:overflow-hidden lg:rounded-3xl lg:pb-8 lg:shadow-[0_20px_54px_rgba(16,42,35,0.09)] lg:ring-1 lg:ring-black/[0.06]"
    >
        <!-- Top Brand Logo Header -->
        <div
            class="flex flex-col items-center justify-center bg-gradient-to-b from-[#FBF0CE] via-[#FFF9E8] to-white px-5 pb-4 pt-[max(1.75rem,calc(env(safe-area-inset-top)+0.75rem))] text-center lg:pt-6"
        >
            <img
                src="/images/logo-galaksi.webp"
                alt="Logo GALAKSI"
                width="52"
                height="52"
                decoding="sync"
                fetchpriority="high"
                class="h-12 w-12 object-contain"
            />
        </div>

        <!-- Full-Bleed Wavy Illustration (Wandr-inspired) -->
        <div class="relative w-full overflow-hidden bg-[#FBF0CE]">
            <svg viewBox="0 0 390 22" preserveAspectRatio="none" aria-hidden="true" class="pointer-events-none relative z-10 -mb-4 block h-6 w-full">
                <path d="M0 0H390V10C325 22 260 2 195 12C130 22 65 2 0 12V0Z" fill="#FFFFFF" />
            </svg>
            <img
                src="/images/hero-login.jpg"
                alt="Ilustrasi Graha Cakrawala GALAKSI"
                width="1080"
                height="692"
                decoding="sync"
                fetchpriority="high"
                class="block h-[220px] w-full object-cover object-center sm:h-[240px]"
            />
            <svg viewBox="0 0 390 26" preserveAspectRatio="none" aria-hidden="true" class="pointer-events-none relative z-10 -mt-5 block h-7 w-full">
                <path d="M0 14C65 2 130 24 195 12C260 0 325 20 390 8V26H0Z" fill="#FFFFFF" />
            </svg>
        </div>

        <!-- Lower Clean Action Area -->
        <div class="px-6 pt-3 sm:px-8">
            <h1 class="text-center text-[24px] font-extrabold tracking-[-0.025em] text-[#1E242B]">Masuk ke GALAKSI</h1>

            <!-- Active Session Shortcut -->
            <div
                v-if="activePortal"
                class="mt-4 flex items-center justify-between gap-2 rounded-full bg-[#EBF6F3] px-4 py-2 text-xs ring-1 ring-[#007B69]/20"
            >
                <div class="min-w-0 truncate">
                    <span class="text-[#546460]">Masuk sebagai </span>
                    <strong class="text-[#005E50]">{{ activePortal.name }}</strong>
                </div>
                <Link
                    :href="activePortal.href"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#007B69] px-3.5 py-1 text-[11px] font-extrabold text-white transition hover:bg-[#006153]"
                >
                    <span>Buka Portal</span>
                    <ArrowRight class="h-3 w-3" />
                </Link>
            </div>

            <div
                v-if="status"
                class="mt-4 rounded-2xl bg-[#EBF6F3] px-4 py-2.5 text-center text-xs font-bold text-[#005E50] ring-1 ring-[#007B69]/20"
            >
                {{ status }}
            </div>

            <!-- Wandr-style Pill Action Buttons -->
            <div class="mt-5 space-y-3">
                <button
                    type="button"
                    @click="openVisitorLoginModal"
                    class="flex h-12 w-full cursor-pointer items-center justify-center gap-2.5 rounded-full bg-[#231915] px-5 text-[14px] font-semibold text-white shadow-sm transition hover:bg-[#140E0C] active:scale-[0.985]"
                >
                    <Mail class="h-[18px] w-[18px]" />
                    <span>Masuk dengan Email / WhatsApp</span>
                </button>

                <!-- Secondary Pill: Portal Tim & Panitia -->
                <button
                    type="button"
                    @click="showStaffSection = !showStaffSection"
                    class="flex h-12 w-full cursor-pointer items-center justify-center gap-2.5 rounded-full bg-[#EFEFEF] px-5 text-[14px] font-semibold text-[#1E242B] transition hover:bg-[#E5E5E5] active:scale-[0.985]"
                >
                    <KeyRound class="h-[18px] w-[18px] text-[#4B5563]" />
                    <span>Portal Tim &amp; Panitia</span>
                    <ChevronDown :class="['h-4 w-4 text-[#6B7280] transition-transform duration-200', showStaffSection ? 'rotate-180' : '']" />
                </button>

                <!-- Collapsible Staff, Tenant & Panitia List -->
                <div v-if="showStaffSection" class="rounded-3xl border border-slate-200/80 bg-white p-4 shadow-sm">
                    <div class="divide-y divide-[#EFECE4]">
                        <button
                            v-for="role in operatorRoles"
                            :key="role.key"
                            type="button"
                            @click="openRoleLoginModal(role.key)"
                            class="group flex w-full cursor-pointer items-center justify-between gap-3.5 py-3 text-left transition first:pt-1 last:pb-1"
                        >
                            <div class="flex min-w-0 items-start gap-3">
                                <component :is="role.icon" class="mt-0.5 h-4 w-4 shrink-0 text-[#D96B27] transition group-hover:scale-110" />
                                <div class="min-w-0">
                                    <div class="text-xs font-extrabold text-[#14201E] transition group-hover:text-[#D96B27] sm:text-sm">
                                        {{ role.title }}
                                    </div>
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-[#5C6B68]">
                                        {{ role.desc }}
                                    </p>
                                </div>
                            </div>

                            <span
                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#F3F6F5] text-[#5C6B68] transition group-hover:translate-x-0.5 group-hover:bg-[#D96B27] group-hover:text-white"
                            >
                                <ChevronRight class="h-3.5 w-3.5" />
                            </span>
                        </button>
                    </div>

                    <div v-if="showInfoBooth" class="mt-3 border-t border-[#EFECE4] pt-3 text-xs text-[#6E7C79]">
                        Ingin mendaftar jadi Tenant Bazar?
                        <Link href="/info-booth#form-daftar-tenant" class="font-bold text-[#D96B27] hover:underline">
                            Daftar Booth di Info Booth →
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Register Footer Link (matches "Don't have account? Sign up") -->
            <p class="mt-6 text-center text-[13px] font-medium text-[#5F6B7A]">
                Belum punya akun?
                <button type="button" @click="openRegisterModal" class="cursor-pointer font-bold text-[#D96B27] hover:underline">Daftar</button>
            </p>
        </div>
    </main>

    <!-- Login Bottom Sheet Modal (matches QR-Code e-Ticket sheet style) -->
    <Teleport to="body">
        <div
            v-if="showEmailForm || form.errors.email || form.errors.password"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
            @click.self="closeLoginModal"
        >
            <div
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[440px] lg:rounded-3xl lg:p-8"
            >
                <!-- Top-Left Circular Back Button (+ Compact Top-Right Avatar when typing on mobile) -->
                <div class="flex items-center justify-between gap-3">
                    <button
                        type="button"
                        @click="closeLoginModal"
                        aria-label="Kembali"
                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95"
                    >
                        <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                    </button>
                    <div
                        v-if="isTyping"
                        class="flex h-10 w-10 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-[#FFF3E8] to-[#FFE2C8] text-[#F47B25] shadow-sm ring-2 ring-white lg:hidden"
                        aria-hidden="true"
                    >
                        <component v-if="activeLoginRole" :is="activeLoginRole.icon" class="h-5 w-5 stroke-[2.1]" />
                        <img
                            v-else
                            src="/images/avatar-login.png"
                            alt="Avatar"
                            width="40"
                            height="40"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>
                </div>

                <!-- Left-Aligned Circular Avatar Badge + Heading -->
                <div :class="isTyping ? 'mt-2.5 lg:mt-5' : 'mt-5'">
                    <div
                        :class="[
                            'h-16 w-16 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-[#FFF3E8] to-[#FFE2C8] text-[#F47B25] shadow-sm ring-2 ring-white',
                            isTyping ? 'hidden lg:flex' : 'flex',
                        ]"
                        aria-hidden="true"
                    >
                        <component v-if="activeLoginRole" :is="activeLoginRole.icon" class="h-7 w-7 stroke-[2.1]" />
                        <img
                            v-else
                            src="/images/avatar-login.png"
                            alt="Avatar"
                            width="64"
                            height="64"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>
                    <h2
                        :class="[
                            'font-bold leading-tight tracking-[-0.02em] text-[#1E242B]',
                            isTyping ? 'text-[20px] lg:mt-4 lg:text-[24px]' : 'mt-4 text-[24px]',
                        ]"
                    >
                        {{ activeLoginRole ? activeLoginRole.modalTitle : 'Masuk ke akun' }}
                    </h2>
                    <p :class="['text-[14px] leading-relaxed text-[#6B7280]', isTyping ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                        <template v-if="activeLoginRole">
                            {{ activeLoginRole.modalDesc }}
                        </template>
                        <template v-else>
                            Selamat datang kembali di GALAKSI!<br />
                            Masukkan email atau WhatsApp untuk melanjutkan
                        </template>
                    </p>
                </div>

                <div
                    v-if="status"
                    class="mt-4 rounded-2xl bg-[#EBF6F3] px-4 py-2.5 text-center text-xs font-bold text-[#005E50] ring-1 ring-[#007B69]/20"
                >
                    {{ status }}
                </div>

                <form
                    @submit.prevent="submitLogin"
                    @focusin="isTyping = true"
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isTyping ? 'mt-3.5 gap-4 lg:mt-5 lg:gap-5' : 'mt-5 gap-5']"
                >
                    <div :class="isTyping ? 'space-y-3 lg:space-y-3.5' : 'space-y-3.5'">
                        <div>
                            <FloatingInput
                                id="unified-login-email"
                                v-model="form.email"
                                label="Email atau Nomor WhatsApp"
                                type="text"
                                inputmode="email"
                                autocomplete="off"
                                prevent-autofill
                                required
                                :icon="Mail"
                                :has-error="Boolean(form.errors.email)"
                            />
                            <InputError class="mt-1 px-1" :message="form.errors.email" />
                        </div>

                        <div>
                            <FloatingInput
                                id="unified-login-password"
                                v-model="form.password"
                                label="Kata Sandi"
                                type="password"
                                autocomplete="off"
                                prevent-autofill
                                required
                                :icon="Lock"
                                :has-error="Boolean(form.errors.password)"
                            />
                            <InputError class="mt-1 px-1" :message="form.errors.password" />
                        </div>

                        <div class="flex items-center justify-between pt-0.5 text-xs">
                            <label class="flex cursor-pointer items-center gap-2 font-medium text-[#4D5E5A]">
                                <input
                                    v-model="form.remember"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-[#F47B25] focus:ring-[#F47B25]/30"
                                />
                                <span>Ingat saya</span>
                            </label>
                            <button
                                v-if="canResetPassword"
                                type="button"
                                @click="openForgotModal"
                                class="cursor-pointer font-bold text-[#D96B27] hover:underline"
                            >
                                Lupa sandi?
                            </button>
                        </div>

                        <!-- Demo Quick-Fill (Sesuai Peran Aktif) -->
                        <div
                            v-if="activeModalDemoAccounts.length > 0"
                            class="rounded-2xl border border-dashed border-[#007B69]/25 bg-[#F4FAF8] p-2.5"
                        >
                            <div
                                class="mb-1.5 flex items-center justify-between gap-2 text-[10px] font-extrabold uppercase tracking-wider text-[#006858]"
                            >
                                <span>{{ activeModalDemoLabel }}</span>
                                <span v-if="activeModalPasswordHint" class="font-mono lowercase text-[#60706D]">
                                    pass: {{ activeModalPasswordHint }}
                                </span>
                            </div>
                            <div class="flex max-h-24 flex-wrap gap-1.5 overflow-y-auto">
                                <button
                                    v-for="acc in activeModalDemoAccounts"
                                    :key="acc.email"
                                    type="button"
                                    @click="fillDemo(selectedRoleKey ? acc.email : acc.phone || acc.email)"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-[11px] font-bold text-[#005E50] ring-1 ring-[#007B69]/20 transition hover:bg-[#007B69] hover:text-white"
                                >
                                    <span>{{ acc.name }}</span>
                                    <span class="rounded bg-[#EBF6F3] px-1.5 py-0.5 text-[9px] font-extrabold text-[#007B69]">{{ acc.role }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-60"
                        >
                            <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                            <span>{{ form.processing ? 'Memverifikasi...' : 'Masuk' }}</span>
                        </button>
                        <p v-if="!activeLoginRole" class="text-center text-[13px] font-medium text-[#5F6B7A]">
                            Belum punya akun?
                            <button type="button" @click="openRegisterModal" class="cursor-pointer font-bold text-[#D96B27] hover:underline">
                                Daftar
                            </button>
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Register Bottom Sheet Modal -->
    <Teleport to="body">
        <div
            v-if="showRegisterModal"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
            @click.self="showRegisterModal = false"
        >
            <div
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[460px] lg:rounded-3xl lg:p-8"
            >
                <div class="flex items-center justify-between gap-3">
                    <button
                        type="button"
                        @click="
                            showRegisterModal = false;
                            isTyping = false;
                        "
                        aria-label="Kembali"
                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95"
                    >
                        <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                    </button>
                    <div v-if="isTyping" class="h-10 w-10 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white lg:hidden">
                        <img
                            src="/images/avatar-login.png"
                            alt="GALAKSI 2027"
                            width="40"
                            height="40"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>
                </div>

                <div :class="isTyping ? 'mt-2.5 lg:mt-5' : 'mt-5'">
                    <div
                        :class="[
                            'h-16 w-16 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white',
                            isTyping ? 'hidden lg:block' : 'block',
                        ]"
                    >
                        <img
                            src="/images/avatar-login.png"
                            alt="GALAKSI 2027"
                            width="64"
                            height="64"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>
                    <h2
                        :class="[
                            'font-bold leading-tight tracking-[-0.02em] text-[#1E242B]',
                            isTyping ? 'text-[20px] lg:mt-4 lg:text-[24px]' : 'mt-4 text-[24px]',
                        ]"
                    >
                        Buat akun
                    </h2>
                    <p :class="['text-[14px] leading-relaxed text-[#6B7280]', isTyping ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                        Sepertinya ini pertama kalinya kamu di sini!<br />
                        Buat akun baru untuk melanjutkan
                    </p>
                </div>

                <Link
                    v-if="showInfoBooth"
                    href="/info-booth#form-daftar-tenant"
                    :class="[
                        'items-center justify-between gap-2 rounded-2xl bg-[#FFF7EF] px-3.5 py-2.5 text-[12px] ring-1 ring-[#F47B25]/20 transition hover:bg-[#FFEFE0]',
                        isTyping ? 'hidden lg:mt-4 lg:flex' : 'mt-4 flex',
                    ]"
                >
                    <div class="flex min-w-0 items-center gap-2 text-[#4B5563]">
                        <Store class="h-3.5 w-3.5 shrink-0 text-[#D96B27]" />
                        <span class="truncate">Mendaftar sebagai <strong>Tenant Booth Bazar</strong>?</span>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-0.5 font-bold text-[#D96B27]">
                        Daftar Booth
                        <ChevronRight class="h-3.5 w-3.5" />
                    </span>
                </Link>

                <form
                    @submit.prevent="submitRegister"
                    @focusin="isTyping = true"
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isTyping ? 'mt-3.5 gap-4 lg:mt-5 lg:gap-5' : 'mt-5 gap-5']"
                >
                    <div :class="isTyping ? 'space-y-3 lg:space-y-3.5' : 'space-y-3.5'">
                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <FloatingInput
                                    id="modal-reg-name"
                                    v-model="registerForm.name"
                                    label="Nama Lengkap"
                                    type="text"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    :icon="User"
                                    :has-error="Boolean(registerForm.errors.name)"
                                />
                                <InputError class="mt-1 px-1" :message="registerForm.errors.name" />
                            </div>

                            <div>
                                <FloatingInput
                                    id="modal-reg-phone"
                                    v-model="registerForm.phone"
                                    label="Nomor WhatsApp"
                                    type="tel"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    inputmode="tel"
                                    :icon="Phone"
                                    :has-error="Boolean(registerForm.errors.phone)"
                                />
                                <InputError class="mt-1 px-1" :message="registerForm.errors.phone" />
                            </div>
                        </div>

                        <div>
                            <FloatingInput
                                id="modal-reg-email"
                                v-model="registerForm.email"
                                label="Alamat Email"
                                type="email"
                                required
                                autocomplete="off"
                                prevent-autofill
                                inputmode="email"
                                :icon="Mail"
                                :has-error="Boolean(registerForm.errors.email)"
                            />
                            <InputError class="mt-1 px-1" :message="registerForm.errors.email" />
                        </div>

                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <FloatingInput
                                    id="modal-reg-password"
                                    v-model="registerForm.password"
                                    label="Kata Sandi"
                                    type="password"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    :icon="Lock"
                                    :has-error="Boolean(registerForm.errors.password)"
                                />
                                <InputError class="mt-1 px-1" :message="registerForm.errors.password" />
                            </div>

                            <div>
                                <FloatingInput
                                    id="modal-reg-password-confirmation"
                                    v-model="registerForm.password_confirmation"
                                    label="Konfirmasi Sandi"
                                    type="password"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    :icon="Lock"
                                    :has-error="Boolean(registerForm.errors.password_confirmation)"
                                />
                                <InputError class="mt-1 px-1" :message="registerForm.errors.password_confirmation" />
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 pt-2">
                        <button
                            type="submit"
                            :disabled="registerForm.processing"
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-50"
                        >
                            <LoaderCircle v-if="registerForm.processing" class="h-4 w-4 animate-spin" />
                            <span>{{ registerForm.processing ? 'Membuat Akun...' : 'Daftar' }}</span>
                        </button>
                        <p class="text-center text-[13px] font-medium text-[#5F6B7A]">
                            Sudah punya akun?
                            <button
                                type="button"
                                @click="
                                    showRegisterModal = false;
                                    showEmailForm = true;
                                "
                                class="cursor-pointer font-bold text-[#D96B27] hover:underline"
                            >
                                Masuk
                            </button>
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Forgot Password Bottom Sheet Modal -->
    <Teleport to="body">
        <div
            v-if="showForgotModal"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
            @click.self="showForgotModal = false"
        >
            <div
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[440px] lg:rounded-3xl lg:p-8"
            >
                <div class="flex items-center justify-between gap-3">
                    <button
                        type="button"
                        @click="
                            showForgotModal = false;
                            showEmailForm = true;
                            isTyping = false;
                        "
                        aria-label="Kembali ke Masuk"
                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95"
                    >
                        <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                    </button>
                    <div v-if="isTyping" class="h-10 w-10 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white lg:hidden">
                        <img
                            src="/images/avatar-login.png"
                            alt="GALAKSI 2027"
                            width="40"
                            height="40"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>
                </div>

                <div :class="isTyping ? 'mt-2.5 lg:mt-5' : 'mt-5'">
                    <div
                        :class="[
                            'h-16 w-16 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white',
                            isTyping ? 'hidden lg:block' : 'block',
                        ]"
                    >
                        <img
                            src="/images/avatar-login.png"
                            alt="GALAKSI 2027"
                            width="64"
                            height="64"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>
                    <h2
                        :class="[
                            'font-bold leading-tight tracking-[-0.02em] text-[#1E242B]',
                            isTyping ? 'text-[20px] lg:mt-4 lg:text-[24px]' : 'mt-4 text-[24px]',
                        ]"
                    >
                        Lupa kata sandi
                    </h2>
                    <p :class="['text-[14px] leading-relaxed text-[#6B7280]', isTyping ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                        Masukkan <strong>Email</strong> atau <strong>Nomor WhatsApp</strong> terdaftar untuk menerima tautan atur ulang sandi via
                        WhatsApp &amp; Email.
                    </p>
                </div>

                <div
                    v-if="forgotSentMessage"
                    class="mt-4 rounded-2xl bg-[#EBF6F3] px-4 py-2.5 text-center text-xs font-bold text-[#005E50] ring-1 ring-[#007B69]/20"
                >
                    {{ forgotSentMessage }}
                </div>

                <form
                    @submit.prevent="submitForgotPassword"
                    @focusin="isTyping = true"
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isTyping ? 'mt-3.5 gap-4 lg:mt-5 lg:gap-5' : 'mt-5 gap-5']"
                >
                    <div>
                        <FloatingInput
                            id="modal-forgot-email"
                            v-model="forgotForm.email"
                            label="Email atau Nomor WhatsApp"
                            type="text"
                            required
                            autocomplete="off"
                            prevent-autofill
                            inputmode="email"
                            :icon="Mail"
                            :has-error="Boolean(forgotForm.errors.email)"
                        />
                        <InputError class="mt-1 px-1" :message="forgotForm.errors.email" />
                    </div>

                    <div class="space-y-3 pt-2">
                        <button
                            type="submit"
                            :disabled="forgotForm.processing"
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-60"
                        >
                            <LoaderCircle v-if="forgotForm.processing" class="h-4 w-4 animate-spin" />
                            <Send v-else class="h-4 w-4" />
                            <span>{{ forgotForm.processing ? 'Mengirim Tautan...' : 'Kirim Tautan Atur Ulang' }}</span>
                        </button>
                        <p class="text-center text-[13px] font-medium text-[#5F6B7A]">
                            Sudah ingat kata sandi?
                            <button
                                type="button"
                                @click="
                                    showForgotModal = false;
                                    showEmailForm = true;
                                "
                                class="cursor-pointer font-bold text-[#D96B27] hover:underline"
                            >
                                Masuk Akun
                            </button>
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
