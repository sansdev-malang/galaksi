<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, KeyRound, LoaderCircle, Save, UserRound } from 'lucide-vue-next';

defineOptions({ layout: PublicLayout });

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

    <main class="relative z-10 mx-auto w-full max-w-[1520px] px-4 pb-28 pt-6 sm:px-8 sm:pt-8 lg:px-14 lg:pb-16">
        <div class="mx-auto max-w-3xl">
            <Link
                :href="portalHref"
                class="inline-flex items-center gap-1.5 text-xs font-bold text-[#007B69] transition hover:underline"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Kembali ke Home Portal</span>
            </Link>

            <div class="mt-3 border-b border-[#EFECE4] pb-5">
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                    {{ roleLabel }}
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl">
                    Profil &amp; Pengaturan Akun
                </h1>
                <p class="mt-1 text-xs text-[#546460] sm:text-sm">
                    Perbarui nama pemegang e-Ticket, nomor WhatsApp untuk notifikasi pesanan, serta kata sandi akun Anda.
                </p>
            </div>

            <div class="mt-6 space-y-6">
                <!-- Profile Form Card -->
                <form
                    @submit.prevent="submitProfile"
                    class="rounded-3xl bg-white p-6 shadow-[0_14px_40px_rgba(16,42,35,0.06)] ring-1 ring-black/[0.06] sm:p-7"
                >
                    <div class="flex items-center gap-2.5 border-b border-[#F0EFEA] pb-4">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#EBF6F3] text-[#007B69]">
                            <UserRound class="h-4 w-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-extrabold text-[#14201E]">Informasi Kontak &amp; Identitas</h2>
                            <p class="text-[11px] text-[#60706D]">Digunakan otomatis saat pemesanan e-Ticket &amp; Bazar F&amp;B.</p>
                        </div>
                    </div>

                    <div class="mt-5 space-y-4">
                        <div>
                            <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Nama Lengkap</label>
                            <input
                                v-model="profileForm.name"
                                type="text"
                                required
                                placeholder="Nama lengkap Anda"
                                class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                            />
                            <InputError class="mt-1" :message="profileForm.errors.name" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">No. HP / WhatsApp</label>
                                <input
                                    v-model="profileForm.phone"
                                    type="tel"
                                    required
                                    placeholder="0812xxxxxxxx"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                />
                                <InputError class="mt-1" :message="profileForm.errors.phone" />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Alamat Email</label>
                                <input
                                    v-model="profileForm.email"
                                    type="email"
                                    :required="hasPasswordLogin"
                                    placeholder="email@contoh.com"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                />
                                <InputError class="mt-1" :message="profileForm.errors.email" />
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <button
                            type="submit"
                            :disabled="profileForm.processing"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-full bg-[#007B69] px-6 py-2.5 text-xs font-extrabold text-white shadow-xs transition hover:bg-[#006153] disabled:opacity-50"
                        >
                            <LoaderCircle v-if="profileForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ profileForm.processing ? 'Menyimpan...' : 'Simpan Profil' }}</span>
                        </button>
                    </div>
                </form>

                <!-- Password Card (Only for accounts with email+password login) -->
                <form
                    v-if="hasPasswordLogin"
                    @submit.prevent="submitPassword"
                    class="rounded-3xl bg-white p-6 shadow-[0_14px_40px_rgba(16,42,35,0.06)] ring-1 ring-black/[0.06] sm:p-7"
                >
                    <div class="flex items-center gap-2.5 border-b border-[#F0EFEA] pb-4">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#FAF3DF] text-[#9A6E14]">
                            <KeyRound class="h-4 w-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-extrabold text-[#14201E]">Ubah Kata Sandi</h2>
                            <p class="text-[11px] text-[#60706D]">Gunakan minimal 8 karakter untuk menjaga keamanan akun.</p>
                        </div>
                    </div>

                    <div class="mt-5 space-y-4">
                        <div>
                            <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Kata Sandi Saat Ini</label>
                            <input
                                v-model="passwordForm.current_password"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="••••••••"
                                class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                            />
                            <InputError class="mt-1" :message="passwordForm.errors.current_password" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Kata Sandi Baru</label>
                                <input
                                    v-model="passwordForm.password"
                                    type="password"
                                    required
                                    autocomplete="new-password"
                                    placeholder="Minimal 8 karakter"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                />
                                <InputError class="mt-1" :message="passwordForm.errors.password" />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Konfirmasi Kata Sandi Baru</label>
                                <input
                                    v-model="passwordForm.password_confirmation"
                                    type="password"
                                    required
                                    autocomplete="new-password"
                                    placeholder="Ulangi kata sandi baru"
                                    class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-3.5 py-2.5 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                                />
                                <InputError class="mt-1" :message="passwordForm.errors.password_confirmation" />
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex items-center justify-between gap-3">
                        <span v-if="passwordForm.recentlySuccessful" class="text-xs font-bold text-[#007B69]">
                            Kata sandi berhasil diperbarui.
                        </span>
                        <span v-else />
                        <button
                            type="submit"
                            :disabled="passwordForm.processing"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-full bg-[#064E3B] px-6 py-2.5 text-xs font-extrabold text-[#F2C24E] shadow-xs transition hover:brightness-110 disabled:opacity-50"
                        >
                            <LoaderCircle v-if="passwordForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <span>{{ passwordForm.processing ? 'Memperbarui...' : 'Perbarui Kata Sandi' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</template>
