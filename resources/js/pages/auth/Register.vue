<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, LoaderCircle, Lock, Mail, Phone, Store, User } from 'lucide-vue-next';
import { computed, ref } from 'vue';

defineOptions({ layout: PublicLayout });

const isTyping = ref(false);

const page = usePage<{
    publicShell?: {
        visibility?: {
            pages?: Record<string, boolean>;
        };
    };
}>();

const showInfoBooth = computed(() => page.props.publicShell?.visibility?.pages?.info_booth ?? true);

const form = useForm({
    name: '',
    phone: '',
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

    <Teleport to="body">
        <main
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
            @click.self="router.visit('/masuk')"
        >
            <div
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[460px] lg:rounded-3xl lg:p-8"
            >
                <!-- Top-Left Circular Back Button -->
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

                <!-- Left-Aligned Circular Illustration Badge + Heading -->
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
                        Buat akun
                    </h1>
                    <p :class="['text-[14px] leading-relaxed text-[#6B7280]', isTyping ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                        Sepertinya ini pertama kalinya kamu di sini!<br />
                        Buat akun baru untuk melanjutkan
                    </p>
                </div>

                <!-- Quick Shortcut for Tenant Booth Registration (hidden when Info Booth is disabled) -->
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
                    @submit.prevent="submit"
                    @focusin="isTyping = true"
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isTyping ? 'mt-3.5 gap-4 lg:mt-5 lg:gap-5' : 'mt-5 gap-5']"
                >
                    <div :class="isTyping ? 'space-y-3 lg:space-y-3.5' : 'space-y-3.5'">
                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <FloatingInput
                                    id="name"
                                    v-model="form.name"
                                    label="Nama Lengkap"
                                    type="text"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    :icon="User"
                                    :has-error="Boolean(form.errors.name)"
                                />
                                <InputError class="mt-1 px-1" :message="form.errors.name" />
                            </div>

                            <div>
                                <FloatingInput
                                    id="phone"
                                    v-model="form.phone"
                                    label="Nomor WhatsApp"
                                    type="tel"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    inputmode="tel"
                                    :icon="Phone"
                                    :has-error="Boolean(form.errors.phone)"
                                />
                                <InputError class="mt-1 px-1" :message="form.errors.phone" />
                            </div>
                        </div>

                        <div>
                            <FloatingInput
                                id="email"
                                v-model="form.email"
                                label="Alamat Email"
                                type="email"
                                required
                                autocomplete="off"
                                prevent-autofill
                                inputmode="email"
                                :icon="Mail"
                                :has-error="Boolean(form.errors.email)"
                            />
                            <InputError class="mt-1 px-1" :message="form.errors.email" />
                        </div>

                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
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

                            <div>
                                <FloatingInput
                                    id="password_confirmation"
                                    v-model="form.password_confirmation"
                                    label="Konfirmasi Sandi"
                                    type="password"
                                    required
                                    autocomplete="off"
                                    prevent-autofill
                                    :icon="Lock"
                                    :has-error="Boolean(form.errors.password_confirmation)"
                                />
                                <InputError class="mt-1 px-1" :message="form.errors.password_confirmation" />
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
                            <span>{{ form.processing ? 'Membuat Akun...' : 'Daftar' }}</span>
                        </button>

                        <p class="text-center text-[13px] font-medium text-[#6B7280]">
                            Sudah punya akun?
                            <Link href="/masuk" class="font-bold text-[#D96B27] hover:underline">Masuk</Link>
                        </p>
                    </div>
                </form>
            </div>
        </main>
    </Teleport>
</template>
