<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ChevronLeft, LoaderCircle, Mail, Send } from 'lucide-vue-next';
import { ref } from 'vue';

defineOptions({ layout: PublicLayout });

const isTyping = ref(false);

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

    <Teleport to="body">
        <main
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
            @click.self="router.visit('/masuk')"
        >
            <div
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[440px] lg:rounded-3xl lg:p-8"
            >
                <div class="flex items-center justify-between gap-3">
                    <Link
                        href="/masuk"
                        aria-label="Kembali ke Masuk"
                        class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95"
                    >
                        <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                    </Link>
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
                    <h1
                        :class="[
                            'font-bold leading-tight tracking-[-0.02em] text-[#1E242B]',
                            isTyping ? 'text-[20px] lg:mt-4 lg:text-[24px]' : 'mt-4 text-[24px]',
                        ]"
                    >
                        Lupa kata sandi
                    </h1>
                    <p :class="['text-[14px] leading-relaxed text-[#6B7280]', isTyping ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                        Masukkan <strong>Email</strong> atau <strong>Nomor WhatsApp</strong> terdaftar untuk menerima tautan atur ulang sandi via
                        WhatsApp &amp; Email.
                    </p>
                </div>

                <div
                    v-if="status"
                    class="mt-4 rounded-2xl bg-[#EBF6F3] px-4 py-2.5 text-center text-xs font-bold text-[#005E50] ring-1 ring-[#007B69]/20"
                >
                    {{ status }}
                </div>

                <form
                    @submit.prevent="submit"
                    @focusin="isTyping = true"
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isTyping ? 'mt-3.5 gap-4 lg:mt-5 lg:gap-5' : 'mt-5 gap-5']"
                >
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

                    <div class="space-y-3 pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:opacity-60"
                        >
                            <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                            <Send v-else class="h-4 w-4" />
                            <span>{{ form.processing ? 'Mengirim Tautan...' : 'Kirim Tautan Atur Ulang' }}</span>
                        </button>

                        <p class="text-center text-[13px] font-medium text-[#6B7280]">
                            Sudah ingat kata sandi?
                            <Link href="/masuk" class="font-bold text-[#D96B27] hover:underline">Masuk Akun</Link>
                        </p>
                    </div>
                </form>
            </div>
        </main>
    </Teleport>
</template>
