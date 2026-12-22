<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import { useRoleTheme } from '@/composables/useRoleTheme';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2, KeyRound, LoaderCircle, Lock, Mail, Phone, Save, UserRound } from 'lucide-vue-next';
import { ref } from 'vue';

defineOptions({ layout: PublicLayout });

const { roleTheme } = useRoleTheme();

const props = defineProps<{
    profile: {
        name: string;
        phone: string;
        email: string;
    };
    hasPasswordLogin: boolean;
    portalHref: string;
    roleLabel: string;
}>();

const mobileSection = ref<'profile' | 'password'>('profile');

const profileForm = useForm({
    name: props.profile.name,
    phone: props.profile.phone,
    email: props.profile.email,
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function submitProfile() {
    profileForm.patch(route('buyer.profile.update'), {
        preserveScroll: true,
    });
}

function submitPassword() {
    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
}
</script>

<template>
    <Head title="Profil &amp; Pengaturan Akun — GALAKSI 2027" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-32 pt-4 lg:max-w-[1520px] lg:px-14 lg:pb-16 lg:pt-8">
        <div class="mx-auto max-w-3xl">
            <Link
                :href="portalHref"
                :class="['hidden items-center gap-1.5 text-xs font-bold transition hover:underline lg:inline-flex', roleTheme.publicSoftTextClass]"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Kembali ke Beranda</span>
            </Link>

            <div class="mt-3 hidden border-b border-[#EFECE4] pb-5 lg:block">
                <span :class="['block text-[11px] font-extrabold uppercase tracking-[0.18em]', roleTheme.desktopEyebrowClass]">
                    {{ roleLabel }}
                </span>
                <h1 :class="['mt-1 inline-block text-3xl font-extrabold tracking-tight', roleTheme.publicBrandTitleClass]">
                    Profil &amp; Pengaturan Akun
                </h1>
                <p class="mt-1 text-sm text-[#546460]">
                    Perbarui nama pemegang e-Ticket, nomor WhatsApp untuk notifikasi pesanan, serta kata sandi akun Anda.
                </p>
            </div>

            <!-- Mobile Segmented Switcher -->
            <div v-if="hasPasswordLogin" class="mb-4 grid grid-cols-2 gap-1 rounded-2xl bg-slate-200/75 p-1 lg:hidden">
                <button
                    type="button"
                    @click="mobileSection = 'profile'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl py-2.5 text-xs font-extrabold transition',
                        mobileSection === 'profile' ? ['shadow-xs bg-white', roleTheme.publicSoftTextClass] : 'text-[#546460]',
                    ]"
                >
                    <UserRound class="h-3.5 w-3.5" />
                    <span>Data Profil</span>
                </button>
                <button
                    type="button"
                    @click="mobileSection = 'password'"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl py-2.5 text-xs font-extrabold transition',
                        mobileSection === 'password' ? ['shadow-xs bg-white', roleTheme.desktopEyebrowClass] : 'text-[#546460]',
                    ]"
                >
                    <KeyRound class="h-3.5 w-3.5" />
                    <span>Kata Sandi</span>
                </button>
            </div>

            <div class="space-y-4 lg:mt-6 lg:space-y-6">
                <!-- Profile Form Card -->
                <form
                    @submit.prevent="submitProfile"
                    :class="[
                        'shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-7 lg:block lg:border-0 lg:shadow-[0_14px_40px_rgba(16,42,35,0.06)] lg:ring-1 lg:ring-black/[0.06]',
                        mobileSection === 'profile' || !hasPasswordLogin ? 'block' : 'hidden',
                    ]"
                >
                    <div class="flex items-center gap-2.5 border-b border-[#F0EFEA] pb-4">
                        <span :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-xl', roleTheme.desktopIconBoxClass]">
                            <UserRound class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <h2 class="text-sm font-extrabold text-[#14201E]">Informasi Kontak &amp; Identitas</h2>
                            <p class="text-[11px] text-[#60706D]">Digunakan otomatis saat pemesanan e-Ticket &amp; Bazar F&amp;B.</p>
                        </div>
                    </div>

                    <div class="mt-5 space-y-4">
                        <div>
                            <FloatingInput
                                id="profile_name"
                                v-model="profileForm.name"
                                label="Nama Lengkap"
                                type="text"
                                required
                                autocomplete="name"
                                :icon="UserRound"
                                :has-error="Boolean(profileForm.errors.name)"
                            />
                            <InputError class="mt-1 px-1" :message="profileForm.errors.name" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <FloatingInput
                                    id="profile_phone"
                                    v-model="profileForm.phone"
                                    label="No. HP / WhatsApp"
                                    type="tel"
                                    inputmode="tel"
                                    required
                                    autocomplete="tel"
                                    :icon="Phone"
                                    :has-error="Boolean(profileForm.errors.phone)"
                                />
                                <InputError class="mt-1 px-1" :message="profileForm.errors.phone" />
                            </div>
                            <div>
                                <FloatingInput
                                    id="profile_email"
                                    v-model="profileForm.email"
                                    label="Alamat Email"
                                    type="email"
                                    inputmode="email"
                                    :required="hasPasswordLogin"
                                    autocomplete="email"
                                    :icon="Mail"
                                    :has-error="Boolean(profileForm.errors.email)"
                                />
                                <InputError class="mt-1 px-1" :message="profileForm.errors.email" />
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <span
                            v-if="profileForm.recentlySuccessful"
                            :class="['inline-flex items-center gap-1.5 text-xs font-bold', roleTheme.publicSoftTextClass]"
                        >
                            <CheckCircle2 class="h-4 w-4 shrink-0" />
                            <span>Profil berhasil disimpan.</span>
                        </span>
                        <span v-else class="hidden sm:block" />
                        <button
                            type="submit"
                            :disabled="profileForm.processing"
                            :class="[
                                'inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl px-6 py-3.5 text-sm font-extrabold shadow-md transition active:scale-[0.99] disabled:opacity-50 sm:w-auto sm:py-2.5 sm:text-xs lg:rounded-full',
                                roleTheme.publicHeaderBtnClass,
                            ]"
                        >
                            <LoaderCircle v-if="profileForm.processing" class="h-4 w-4 animate-spin" />
                            <Save v-else class="h-4 w-4" />
                            <span>{{ profileForm.processing ? 'Menyimpan...' : 'Simpan Profil' }}</span>
                        </button>
                    </div>
                </form>

                <!-- Password Card (Only for accounts with email+password login) -->
                <form
                    v-if="hasPasswordLogin"
                    @submit.prevent="submitPassword"
                    :class="[
                        'shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-7 lg:block lg:border-0 lg:shadow-[0_14px_40px_rgba(16,42,35,0.06)] lg:ring-1 lg:ring-black/[0.06]',
                        mobileSection === 'password' ? 'block' : 'hidden',
                    ]"
                >
                    <div class="flex items-center gap-2.5 border-b border-[#F0EFEA] pb-4">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#FAF3DF] text-[#9A6E14]">
                            <KeyRound class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <h2 class="text-sm font-extrabold text-[#14201E]">Ubah Kata Sandi</h2>
                            <p class="text-[11px] text-[#60706D]">Gunakan minimal 8 karakter untuk menjaga keamanan akun.</p>
                        </div>
                    </div>

                    <div class="mt-5 space-y-4">
                        <div>
                            <FloatingInput
                                id="password_current"
                                v-model="passwordForm.current_password"
                                label="Kata Sandi Saat Ini"
                                type="password"
                                required
                                autocomplete="current-password"
                                :icon="Lock"
                                :has-error="Boolean(passwordForm.errors.current_password)"
                            />
                            <InputError class="mt-1 px-1" :message="passwordForm.errors.current_password" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <FloatingInput
                                    id="password_new"
                                    v-model="passwordForm.password"
                                    label="Kata Sandi Baru (Min. 8)"
                                    type="password"
                                    required
                                    autocomplete="new-password"
                                    :icon="Lock"
                                    :has-error="Boolean(passwordForm.errors.password)"
                                />
                                <InputError class="mt-1 px-1" :message="passwordForm.errors.password" />
                            </div>
                            <div>
                                <FloatingInput
                                    id="password_confirm"
                                    v-model="passwordForm.password_confirmation"
                                    label="Konfirmasi Kata Sandi Baru"
                                    type="password"
                                    required
                                    autocomplete="new-password"
                                    :icon="KeyRound"
                                    :has-error="Boolean(passwordForm.errors.password_confirmation)"
                                />
                                <InputError class="mt-1 px-1" :message="passwordForm.errors.password_confirmation" />
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <span
                            v-if="passwordForm.recentlySuccessful"
                            :class="['inline-flex items-center gap-1.5 text-xs font-bold', roleTheme.publicSoftTextClass]"
                        >
                            <CheckCircle2 class="h-4 w-4 shrink-0" />
                            <span>Kata sandi berhasil diperbarui.</span>
                        </span>
                        <span v-else class="hidden sm:block" />
                        <button
                            type="submit"
                            :disabled="passwordForm.processing"
                            :class="[
                                'shadow-xs inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl px-6 py-3.5 text-sm font-extrabold transition active:scale-[0.99] disabled:opacity-50 sm:w-auto sm:py-2.5 sm:text-xs lg:rounded-full',
                                roleTheme.pillBgClass,
                            ]"
                        >
                            <LoaderCircle v-if="passwordForm.processing" class="h-4 w-4 animate-spin" />
                            <span>{{ passwordForm.processing ? 'Memperbarui...' : 'Perbarui Kata Sandi' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</template>
