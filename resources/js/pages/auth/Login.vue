<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Bike, ChevronLeft, KeyRound, LoaderCircle, Lock, Mail, MapPin, ScanLine, Send, ShieldCheck, Store } from 'lucide-vue-next';
import { computed, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface DemoAccount {
    name: string;
    email: string;
    role: string;
}

const props = defineProps<{
    status?: string;
    canResetPassword: boolean;
    roleKey?: string;
    demoAccounts?: DemoAccount[];
    demoPasswordHint?: string;
}>();

const roleMetaMap: Record<
    string,
    {
        eyebrow: string;
        title: string;
        description: string;
        icon: typeof ShieldCheck;
        badgeClass: string;
    }
> = {
    admin: {
        eyebrow: 'Portal Admin & Super Admin',
        title: 'Login Admin Panitia',
        description: 'Masuk untuk mengakses Dashboard eksekutif, kuota tiket, approval tenant, dan pengaturan CMS.',
        icon: ShieldCheck,
        badgeClass: 'bg-[#064E3B] text-[#F2C24E]',
    },
    tenant: {
        eyebrow: 'Portal Kasir Bazar F&B',
        title: 'Login Tenant Booth',
        description: 'Masuk untuk mengonfirmasi pesanan makanan/minuman, atur status buka booth, dan kelola stok.',
        icon: Store,
        badgeClass: 'bg-[#FCF2DC] text-[#B87D14]',
    },
    runner: {
        eyebrow: 'Portal Kurir / Logistik Bazar',
        title: 'Login Runner Pengantar',
        description: 'Masuk untuk mengambil pesanan siap dari tenant dan mengantarkannya ke Hub Bazar Utama.',
        icon: Bike,
        badgeClass: 'bg-[#E8F3FC] text-[#155E95]',
    },
    gate: {
        eyebrow: 'Portal Resepsionis & Gate',
        title: 'Login Petugas Gate & Resepsionis',
        description: 'Masuk untuk scan QR check-in e-Ticket, penukaran gelang warna, dan upgrade kelas di tempat.',
        icon: ScanLine,
        badgeClass: 'bg-[#FDECEC] text-[#B91C1C]',
    },
    hub: {
        eyebrow: 'Portal Serah Terima Bazar F&B',
        title: 'Login Petugas Hub Bazar',
        description: 'Masuk untuk memantau pesanan masuk dari Runner, verifikasi PIN pembeli, dan serah terima di Hub.',
        icon: MapPin,
        badgeClass: 'bg-[#E3F4F0] text-[#007B69]',
    },
};

const currentRoleMeta = computed(
    () =>
        roleMetaMap[props.roleKey || ''] ?? {
            eyebrow: 'Portal Petugas & Panitia',
            title: 'Masuk Akun GALAKSI',
            description: 'Masukkan email dan kata sandi akun petugas, tenant, runner, atau admin panitia.',
            icon: KeyRound,
            badgeClass: 'bg-[#E3F4F0] text-[#007B69]',
        },
);

const form = useForm({
    email: '',
    password: '',
    remember: false,
    intended_role: props.roleKey || '',
});

function fillDemo(acc: DemoAccount) {
    form.email = acc.email;
    if (props.demoPasswordHint) {
        form.password = props.demoPasswordHint;
    }
}

const showForgotModal = ref(false);
const forgotSentMessage = ref('');
const isTyping = ref(false);

const forgotForm = useForm({
    email: '',
});

function openForgotModal() {
    isTyping.value = false;
    forgotSentMessage.value = '';
    forgotForm.email = '';
    forgotForm.clearErrors();
    showForgotModal.value = true;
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

const submit = () => {
    form.intended_role = props.roleKey || '';
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head :title="`${currentRoleMeta.title} — GALAKSI 2027`" />

    <Teleport to="body">
        <main
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
            @click.self="router.visit('/masuk')"
        >
            <div
                v-if="!showForgotModal"
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[460px] lg:rounded-3xl lg:p-8"
            >
                <!-- Top-Left Circular Back Button -->
                <div class="flex items-center justify-between gap-3">
                    <Link
                        href="/masuk"
                        aria-label="Kembali ke Pilihan Login"
                        class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95"
                    >
                        <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                    </Link>
                    <div v-if="isTyping" class="relative h-10 w-10 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white lg:hidden">
                        <img
                            src="/images/hero-graha-cakrawala.png"
                            alt="GALAKSI 2027"
                            width="40"
                            height="40"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>
                </div>

                <!-- Circular Illustration Badge + Heading -->
                <div :class="isTyping ? 'mt-2.5 lg:mt-5' : 'mt-5'">
                    <div
                        :class="[
                            'relative h-16 w-16 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white',
                            isTyping ? 'hidden lg:block' : 'block',
                        ]"
                    >
                        <img
                            src="/images/hero-graha-cakrawala.png"
                            alt="GALAKSI 2027"
                            width="64"
                            height="64"
                            class="h-full w-full object-cover object-center"
                        />
                    </div>

                    <h1
                        :class="[
                            'font-bold leading-tight tracking-[-0.02em] text-[#1E242B]',
                            isTyping ? 'text-[20px] lg:mt-4 lg:text-[24px]' : 'mt-4 text-[24px]',
                        ]"
                    >
                        {{ currentRoleMeta.title }}
                    </h1>
                    <p :class="['text-[14px] leading-relaxed text-[#6B7280]', isTyping ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                        {{ currentRoleMeta.description }}
                    </p>
                </div>

                <div v-if="status" class="mt-4 rounded-2xl bg-[#EBF6F3] px-4 py-2.5 text-center text-xs font-bold text-[#005E50]">
                    {{ status }}
                </div>

                <form
                    @submit.prevent="submit"
                    @focusin="isTyping = true"
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isTyping ? 'mt-3.5 gap-4 lg:mt-5 lg:gap-5' : 'mt-5 gap-5']"
                >
                    <div :class="isTyping ? 'space-y-3 lg:space-y-3.5' : 'space-y-3.5'">
                        <div>
                            <FloatingInput
                                id="email"
                                v-model="form.email"
                                label="Email atau Nomor WhatsApp"
                                type="text"
                                required
                                autocomplete="off"
                                prevent-autofill
                                inputmode="email"
                                :icon="Mail"
                                :has-error="Boolean(form.errors.email)"
                            />
                            <InputError class="mt-1 px-1" :message="form.errors.email" />
                        </div>

                        <div>
                            <FloatingInput
                                id="password"
                                v-model="form.password"
                                label="Kata Sandi"
                                type="password"
                                required
                                autocomplete="off"
                                prevent-autofill
                                :icon="Lock"
                                :has-error="Boolean(form.errors.password)"
                            />
                            <InputError class="mt-1 px-1" :message="form.errors.password" />
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-0.5">
                            <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-[#4D5E5A]">
                                <input
                                    v-model="form.remember"
                                    type="checkbox"
                                    class="rounded border-[#DCE3E0] text-[#F47B25] focus:ring-[#F47B25]/30"
                                />
                                <span>Ingat saya</span>
                            </label>
                            <button
                                v-if="canResetPassword"
                                type="button"
                                @click="openForgotModal"
                                class="shrink-0 cursor-pointer text-xs font-bold text-[#D96B27] hover:underline"
                            >
                                Lupa kata sandi?
                            </button>
                        </div>

                        <!-- Quick Demo Account Fill (Local/Testing Only) -->
                        <div v-if="demoAccounts && demoAccounts.length > 0" class="border-t border-[#F0EFEA] pt-3">
                            <div
                                class="mb-2 flex items-center justify-between gap-2 text-[10px] font-extrabold uppercase tracking-wider text-[#9A6E14]"
                            >
                                <span class="inline-flex items-center gap-1.5">
                                    <ShieldCheck class="h-3.5 w-3.5" />
                                    <span>Isi Cepat Akun Demo ({{ currentRoleMeta.title.replace('Login ', '') }})</span>
                                </span>
                                <span v-if="demoPasswordHint" class="font-mono lowercase text-[#60706D]">pass: {{ demoPasswordHint }}</span>
                            </div>
                            <div class="max-h-28 space-y-1.5 overflow-y-auto">
                                <button
                                    v-for="acc in demoAccounts"
                                    :key="acc.email"
                                    type="button"
                                    @click="fillDemo(acc)"
                                    class="flex w-full cursor-pointer items-center justify-between rounded-xl bg-[#FAFBF9] px-3.5 py-2 text-left text-xs ring-1 ring-black/[0.05] transition hover:bg-[#FFF5EC] hover:ring-[#F47B25]/30"
                                >
                                    <div class="min-w-0 pr-2">
                                        <strong class="block truncate text-[#14201E]">{{ acc.name }}</strong>
                                        <span class="text-[10px] text-[#60706D]">{{ acc.role }}</span>
                                    </div>
                                    <span class="shrink-0 font-mono text-[10px] font-bold text-[#D96B27]">{{ acc.email }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-50"
                        >
                            <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                            <span>{{ form.processing ? 'Memverifikasi...' : 'Masuk' }}</span>
                        </button>

                        <p class="text-center text-[13px] font-medium text-[#6B7280]">
                            Pengunjung Umum atau Wali Murid?
                            <Link href="/masuk" class="font-bold text-[#D96B27] hover:underline">Masuk di sini</Link>
                        </p>
                    </div>
                </form>
            </div>

            <!-- Inline Lupa Kata Sandi Modal -->
            <div
                v-else
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[440px] lg:rounded-3xl lg:p-8"
            >
                <div class="flex items-center justify-between gap-3">
                    <button
                        type="button"
                        @click="
                            showForgotModal = false;
                            isTyping = false;
                        "
                        aria-label="Kembali ke Login"
                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95"
                    >
                        <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                    </button>
                    <div v-if="isTyping" class="h-10 w-10 overflow-hidden rounded-full bg-[#EAF4FF] shadow-sm ring-2 ring-white lg:hidden">
                        <img
                            src="/images/hero-graha-cakrawala.png"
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
                            src="/images/hero-graha-cakrawala.png"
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
                        Masukkan email atau WhatsApp terdaftar untuk menerima tautan atur ulang kata sandi.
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
                            id="role-forgot-email"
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
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-50"
                        >
                            <LoaderCircle v-if="forgotForm.processing" class="h-4 w-4 animate-spin" />
                            <Send v-else class="h-4 w-4" />
                            <span>{{ forgotForm.processing ? 'Mengirim Tautan...' : 'Kirim Tautan Atur Ulang' }}</span>
                        </button>

                        <p class="text-center text-[13px] font-medium text-[#6B7280]">
                            Sudah ingat kata sandi?
                            <button type="button" @click="showForgotModal = false" class="cursor-pointer font-bold text-[#D96B27] hover:underline">
                                Kembali masuk
                            </button>
                        </p>
                    </div>
                </form>
            </div>
        </main>
    </Teleport>
</template>
