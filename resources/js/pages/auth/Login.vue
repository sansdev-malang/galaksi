<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Bike, KeyRound, LoaderCircle, Lock, Mail, MapPin, ScanLine, ShieldCheck, Store } from 'lucide-vue-next';
import { computed } from 'vue';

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

const submit = () => {
    form.intended_role = props.roleKey || '';
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head :title="`${currentRoleMeta.title} — GALAKSI 2027`" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-20 pt-2.5 sm:pt-4 lg:max-w-[460px] lg:py-3">
        <div class="lg:rounded-3xl lg:bg-white lg:p-6 lg:shadow-[0_20px_54px_rgba(16,42,35,0.09)] lg:ring-1 lg:ring-black/[0.06]">
            <div class="mb-3 hidden lg:block">
                <Link href="/masuk" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#60706D] transition hover:text-[#007B69]">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Pilihan Login</span>
                </Link>
            </div>
            <div class="mb-3 flex items-center gap-3 px-0.5 lg:mb-4 lg:block lg:px-0 lg:text-center">
                <div
                    :class="[
                        'flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl lg:mx-auto lg:mb-2 lg:h-11 lg:w-11',
                        currentRoleMeta.badgeClass,
                    ]"
                >
                    <component :is="currentRoleMeta.icon" class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <span class="hidden text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14] lg:block">
                        {{ currentRoleMeta.eyebrow }}
                    </span>
                    <h1 class="text-galaksi-gold text-xl font-extrabold tracking-tight lg:mt-0.5 lg:inline-block lg:text-2xl">
                        {{ currentRoleMeta.title }}
                    </h1>
                    <p class="mt-0.5 text-[11px] leading-snug text-[#546460]">
                        {{ currentRoleMeta.description }}
                    </p>
                </div>
            </div>

            <div v-if="status" class="mt-3 rounded-xl bg-[#EBF6F3] px-3.5 py-2 text-center text-xs font-bold text-[#005E50]">
                {{ status }}
            </div>

            <form
                @submit.prevent="submit"
                class="shadow-2xs space-y-3 rounded-2xl border border-slate-200/80 bg-white p-4 lg:rounded-none lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none"
            >
                <div>
                    <FloatingInput
                        id="email"
                        v-model="form.email"
                        label="Email atau Nomor WhatsApp"
                        type="text"
                        required
                        autofocus
                        autocomplete="username"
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
                        autocomplete="current-password"
                        :icon="Lock"
                        :has-error="Boolean(form.errors.password)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.password" />
                </div>

                <div class="flex items-center justify-between gap-2">
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-[#4D5E5A]">
                        <input v-model="form.remember" type="checkbox" class="rounded border-[#DCE3E0] text-[#007B69]" />
                        <span>Ingat saya di perangkat ini</span>
                    </label>
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="shrink-0 text-[11px] font-semibold text-[#007B69] hover:underline"
                    >
                        Lupa kata sandi?
                    </Link>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] active:scale-[0.99] disabled:opacity-50 lg:rounded-full"
                >
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    <span>{{ form.processing ? 'Memverifikasi...' : `Masuk Sebagai ${currentRoleMeta.title.replace('Login ', '')}` }}</span>
                </button>
            </form>

            <!-- Quick Demo Account Fill (Local/Testing Only) -->
            <div v-if="demoAccounts && demoAccounts.length > 0" class="mt-4 border-t border-[#F0EFEA] pt-3">
                <div class="mb-2 flex items-center justify-between gap-2 text-[10px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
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
                        class="flex w-full cursor-pointer items-center justify-between rounded-xl bg-[#FAFBF9] px-3.5 py-2 text-left text-xs ring-1 ring-black/[0.05] transition hover:bg-[#F3FAF8] hover:ring-[#007B69]/30"
                    >
                        <div class="min-w-0 pr-2">
                            <strong class="block truncate text-[#14201E]">{{ acc.name }}</strong>
                            <span class="text-[10px] text-[#60706D]">{{ acc.role }}</span>
                        </div>
                        <span class="shrink-0 font-mono text-[10px] font-bold text-[#006858]">{{ acc.email }}</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="mt-3 text-center text-xs text-[#6E7C79]">
            Pengunjung Umum atau Wali Murid SAANS?
            <Link href="/masuk" class="font-bold text-[#007B69] hover:underline">Masuk Akun di sini →</Link>
        </div>
    </main>
</template>
