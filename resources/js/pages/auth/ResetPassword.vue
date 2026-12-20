<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2, LoaderCircle, Lock, Mail } from 'lucide-vue-next';

defineOptions({ layout: PublicLayout });

interface Props {
    token: string;
    email: string;
}

const props = defineProps<Props>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <Head title="Atur Ulang Kata Sandi — GALAKSI 2027" />

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-20 pt-2.5 sm:pt-4 lg:max-w-[460px] lg:py-3">
        <div
            class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 lg:border-0 lg:shadow-[0_20px_54px_rgba(16,42,35,0.09)] lg:ring-1 lg:ring-black/[0.06]"
        >
            <div class="mb-3 hidden lg:block">
                <Link href="/masuk" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#60706D] transition hover:text-[#007B69]">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Halaman Masuk</span>
                </Link>
            </div>

            <div class="flex items-center gap-3 text-left lg:block lg:text-center">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69] lg:mx-auto lg:mb-2">
                    <Lock class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <span class="hidden text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14] lg:block">
                        Buat Kata Sandi Baru
                    </span>
                    <h1 class="text-galaksi-gold text-xl font-extrabold tracking-tight lg:mt-0.5 lg:inline-block lg:text-2xl">
                        Atur Ulang Kata Sandi
                    </h1>
                    <p class="mt-0.5 text-[11px] leading-snug text-[#546460]">Masukkan kata sandi baru untuk akun GALAKSI Anda.</p>
                </div>
            </div>

            <form @submit.prevent="submit" class="mt-4 space-y-3">
                <div>
                    <FloatingInput
                        id="email"
                        v-model="form.email"
                        label="Alamat Email"
                        type="email"
                        autocomplete="email"
                        readonly
                        :icon="Mail"
                        :has-error="Boolean(form.errors.email)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.email" />
                </div>

                <div>
                    <FloatingInput
                        id="password"
                        v-model="form.password"
                        label="Kata Sandi Baru (Min. 8 karakter)"
                        type="password"
                        required
                        autofocus
                        autocomplete="new-password"
                        :icon="Lock"
                        :has-error="Boolean(form.errors.password)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.password" />
                </div>

                <div>
                    <FloatingInput
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        label="Konfirmasi Kata Sandi Baru"
                        type="password"
                        required
                        autocomplete="new-password"
                        :icon="Lock"
                        :has-error="Boolean(form.errors.password_confirmation)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.password_confirmation" />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] text-sm font-extrabold text-white shadow-sm transition hover:bg-[#006153] active:scale-[0.99] disabled:opacity-60 lg:rounded-full"
                >
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    <CheckCircle2 v-else class="h-4 w-4" />
                    <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Kata Sandi Baru' }}</span>
                </button>
            </form>
        </div>
    </main>
</template>
