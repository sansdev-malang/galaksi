<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Store, UserPlus } from 'lucide-vue-next';

defineOptions({ layout: PublicLayout });

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Daftar Akun — GALAKSI 2027" />

    <main class="relative z-10 mx-auto max-w-xl px-4 pb-6 pt-3 sm:pt-8 lg:max-w-lg lg:pb-16">
        <div
            class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-8 lg:border-0 lg:shadow-[0_24px_64px_rgba(16,42,35,0.09)] lg:ring-1 lg:ring-black/[0.06]"
        >
            <div class="text-center">
                <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69]">
                    <UserPlus class="h-6 w-6" />
                </div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]"> Registrasi Akun Baru </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl">Buat Akun GALAKSI</h1>
                <p class="mt-1.5 text-xs leading-relaxed text-[#546460]">
                    Daftarkan akun baru atau lanjutkan ke pendaftaran Tenant Booth Bazar jika ingin membuka lapak usaha.
                </p>
            </div>

            <!-- Quick Shortcut for Tenant Booth Registration -->
            <Link
                href="/info-booth#form-daftar-tenant"
                class="mt-5 flex items-center justify-between gap-3 rounded-2xl bg-[#FAF6EC] px-4 py-3 text-xs ring-1 ring-[#EAE0C8] transition hover:bg-[#F5ECD5]"
            >
                <div class="flex items-center gap-2.5">
                    <Store class="h-4 w-4 shrink-0 text-[#9A6E14]" />
                    <span>Ingin mendaftar sebagai <strong>Tenant Booth Bazar F&amp;B</strong>?</span>
                </div>
                <span class="shrink-0 font-extrabold text-[#9A6E14]">Daftar Booth →</span>
            </Link>

            <form @submit.prevent="submit" class="mt-6 space-y-4">
                <div>
                    <label for="name" class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Nama Lengkap</label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        autofocus
                        autocomplete="name"
                        placeholder="Nama lengkap Anda"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm font-medium text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                    />
                    <InputError class="mt-1" :message="form.errors.name" />
                </div>

                <div>
                    <label for="email" class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Alamat Email</label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="email"
                        placeholder="email@contoh.com"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm font-medium text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                    />
                    <InputError class="mt-1" :message="form.errors.email" />
                </div>

                <div>
                    <label for="password" class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Kata Sandi</label>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="Minimal 8 karakter"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                    />
                    <InputError class="mt-1" :message="form.errors.password" />
                </div>

                <div>
                    <label for="password_confirmation" class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Konfirmasi Kata Sandi</label>
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="Ulangi kata sandi"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                    />
                    <InputError class="mt-1" :message="form.errors.password_confirmation" />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-5 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:opacity-50 lg:rounded-full"
                >
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    <span>{{ form.processing ? 'Membuat Akun...' : 'Daftar Sekarang' }}</span>
                </button>
            </form>
        </div>

        <div class="mt-6 text-center text-xs text-[#6E7C79]">
            Sudah punya akun?
            <Link href="/masuk" class="font-bold text-[#007B69] hover:underline">Pilih Peran &amp; Login di sini →</Link>
        </div>
    </main>
</template>
