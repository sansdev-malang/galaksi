<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, KeyRound, LoaderCircle, Mail, Send } from 'lucide-vue-next';

defineOptions({ layout: PublicLayout });

defineProps<{
    status?: string;
}>();

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <Head title="Lupa Kata Sandi — GALAKSI 2027" />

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
                    <KeyRound class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <span class="hidden text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14] lg:block">
                        Pemulihan Akun GALAKSI
                    </span>
                    <h1 class="text-galaksi-gold text-xl font-extrabold tracking-tight lg:mt-0.5 lg:inline-block lg:text-2xl">
                        Lupa Kata Sandi
                    </h1>
                    <p class="mt-0.5 text-[11px] leading-snug text-[#546460]">
                        Masukkan <strong>Email</strong> atau <strong>Nomor WhatsApp</strong> terdaftar untuk menerima tautan atur ulang sandi via
                        WhatsApp &amp; Email.
                    </p>
                </div>
            </div>

            <div
                v-if="status"
                class="mt-4 rounded-2xl bg-[#EBF6F3] px-4 py-2.5 text-center text-xs font-bold text-[#005E50] ring-1 ring-[#007B69]/20"
            >
                {{ status }}
            </div>

            <form @submit.prevent="submit" class="mt-4 space-y-3.5">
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

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] text-sm font-extrabold text-white shadow-sm transition hover:bg-[#006153] active:scale-[0.99] disabled:opacity-60 lg:rounded-full"
                >
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    <Send v-else class="h-4 w-4" />
                    <span>{{ form.processing ? 'Mengirim Tautan...' : 'Kirim Tautan Atur Ulang' }}</span>
                </button>
            </form>

            <div class="mt-4 text-center text-xs text-[#6E7C79]">
                Sudah ingat kata sandi?
                <Link href="/masuk" class="font-bold text-[#007B69] hover:underline">Masuk Akun →</Link>
            </div>
        </div>
    </main>
</template>
