<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Bike, KeyRound, LoaderCircle, MapPin, ScanLine, ShieldCheck, Store } from 'lucide-vue-next';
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
    form.password = 'password';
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

    <main class="relative z-10 mx-auto max-w-lg px-4 pb-24 pt-6 sm:pt-10 lg:pb-16">
        <div class="rounded-3xl bg-white p-6 shadow-[0_24px_64px_rgba(16,42,35,0.09)] ring-1 ring-black/[0.06] sm:p-9">
            <div class="mb-4">
                <Link
                    href="/masuk"
                    class="inline-flex items-center gap-1.5 text-xs font-bold text-[#60706D] transition hover:text-[#007B69]"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Pilih Peran Lain</span>
                </Link>
            </div>
                <div class="text-center">
                    <div :class="['mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl', currentRoleMeta.badgeClass]">
                        <component :is="currentRoleMeta.icon" class="h-6 w-6" />
                    </div>
                    <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                        {{ currentRoleMeta.eyebrow }}
                    </span>
                    <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl">
                        {{ currentRoleMeta.title }}
                    </h1>
                    <p class="mt-1.5 text-xs leading-relaxed text-[#546460]">
                        {{ currentRoleMeta.description }}
                    </p>
                </div>

                <div v-if="status" class="mt-4 rounded-xl bg-[#EBF6F3] px-3.5 py-2.5 text-center text-xs font-bold text-[#005E50]">
                    {{ status }}
                </div>

                <form @submit.prevent="submit" class="mt-6 space-y-4">
                    <div>
                        <label for="email" class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Alamat Email Akun</label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                            autofocus
                            autocomplete="email"
                            placeholder="nama@galaksi.test"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm font-medium text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                        />
                        <InputError class="mt-1" :message="form.errors.email" />
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between">
                            <label for="password" class="block text-xs font-bold text-[#2E3C39]">Kata Sandi</label>
                            <Link
                                v-if="canResetPassword"
                                :href="route('password.request')"
                                class="text-[11px] font-semibold text-[#007B69] hover:underline"
                            >
                                Lupa kata sandi?
                            </Link>
                        </div>
                        <input
                            id="password"
                            v-model="form.password"
                            type="password"
                            required
                            autocomplete="current-password"
                            placeholder="••••••••"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                        />
                        <InputError class="mt-1" :message="form.errors.password" />
                    </div>

                    <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-[#4D5E5A]">
                        <input v-model="form.remember" type="checkbox" class="rounded border-[#DCE3E0] text-[#007B69]" />
                        <span>Ingat saya di perangkat ini</span>
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-5 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:opacity-50"
                    >
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                        <span>{{ form.processing ? 'Memverifikasi...' : `Masuk Sebagai ${currentRoleMeta.title.replace('Login ', '')}` }}</span>
                    </button>
                </form>

                <!-- Quick Demo Account Fill (Local/Testing Only) -->
                <div v-if="demoAccounts && demoAccounts.length > 0" class="mt-7 border-t border-[#F0EFEA] pt-5">
                    <div class="mb-3 flex items-center justify-between gap-2 text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                        <span class="inline-flex items-center gap-1.5">
                            <ShieldCheck class="h-3.5 w-3.5" />
                            <span>Isi Cepat Akun Demo ({{ currentRoleMeta.title.replace('Login ', '') }})</span>
                        </span>
                        <span class="font-mono lowercase text-[#60706D]">pass: password</span>
                    </div>
                    <div class="space-y-2">
                        <button
                            v-for="acc in demoAccounts"
                            :key="acc.email"
                            type="button"
                            @click="fillDemo(acc)"
                            class="flex w-full cursor-pointer items-center justify-between rounded-2xl bg-[#FAFBF9] px-4 py-2.5 text-left text-xs ring-1 ring-black/[0.05] transition hover:bg-[#F3FAF8] hover:ring-[#007B69]/30"
                        >
                            <div class="min-w-0 pr-2">
                                <strong class="block truncate text-[#14201E]">{{ acc.name }}</strong>
                                <span class="text-[11px] text-[#60706D]">{{ acc.role }}</span>
                            </div>
                            <span class="shrink-0 font-mono text-[11px] font-bold text-[#006858]">{{ acc.email }}</span>
                        </button>
                    </div>
                </div>
            </div>

        <div class="mt-6 text-center text-xs text-[#6E7C79]">
            Wali Murid Sekolah Alam Anak Saleh?
            <Link href="/parent/login" class="font-bold text-[#007B69] hover:underline">Masuk Portal KK di sini →</Link>
        </div>
    </main>
</template>
