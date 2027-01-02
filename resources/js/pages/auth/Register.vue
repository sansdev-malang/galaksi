<script setup lang="ts">
import RegisterFormContent, { type RegisterAccountFormData } from '@/components/RegisterFormContent.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronLeft } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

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

const form = useForm<RegisterAccountFormData>({
    name: '',
    phone: '',
    email: '',
    password: '',
    password_confirmation: '',
    account_type: 'general',
});

onMounted(() => {
    if (typeof window === 'undefined') return;
    const type = new URLSearchParams(window.location.search).get('type');
    if (type === 'parent' || type === 'wali') {
        form.account_type = 'parent';
    }
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};

function updateRegisterField<K extends keyof RegisterAccountFormData>(field: K, value: RegisterAccountFormData[K]) {
    form[field] = value;
}
</script>

<template>
    <Head title="Daftar Akun — GALAKSI 2027" />

    <Teleport to="body">
        <main
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4"
            @click.self="router.visit('/masuk')"
        >
            <div
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[540px] lg:rounded-3xl lg:p-8"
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
                            src="/images/avatar-login.png"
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
                            src="/images/avatar-login.png"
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
                        Pilih jenis akun untuk melanjutkan ke portal GALAKSI
                    </p>
                </div>

                <RegisterFormContent
                    :form="form"
                    :show-info-booth="showInfoBooth"
                    :is-typing="isTyping"
                    id-prefix="reg"
                    login-href="/masuk"
                    @submit="submit"
                    @typing="isTyping = true"
                    @update-field="updateRegisterField"
                />
            </div>
        </main>
    </Teleport>
</template>
