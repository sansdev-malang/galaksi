<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import type { InertiaForm } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, ChevronRight, GraduationCap, LoaderCircle, Lock, Mail, Phone, Store, User, Users } from 'lucide-vue-next';
import { computed } from 'vue';

export interface RegisterAccountFormData {
    name: string;
    phone: string;
    email: string;
    password: string;
    password_confirmation: string;
    account_type: 'general' | 'parent';
}

const props = withDefaults(
    defineProps<{
        form: InertiaForm<RegisterAccountFormData>;
        showInfoBooth: boolean;
        isTyping: boolean;
        idPrefix?: string;
        loginHref?: string;
    }>(),
    {
        idPrefix: 'reg',
        loginHref: '',
    },
);

const emit = defineEmits<{
    submit: [];
    typing: [];
    switchToLogin: [];
    updateField: [field: keyof RegisterAccountFormData, value: RegisterAccountFormData[keyof RegisterAccountFormData]];
}>();

const isFormComplete = computed(() => {
    return (
        props.form.name.trim().length > 0 &&
        props.form.phone.trim().length > 0 &&
        props.form.email.trim().length > 0 &&
        props.form.password.length > 0 &&
        props.form.password_confirmation.length > 0
    );
});

function validateAndSubmit() {
    props.form.clearErrors();
    let hasError = false;

    if (props.form.name.trim().length < 2) {
        props.form.setError('name', 'Nama lengkap wajib diisi minimal 2 huruf.');
        hasError = true;
    }

    const phoneDigits = props.form.phone.replace(/\D/g, '');
    if (phoneDigits.length < 9) {
        props.form.setError('phone', 'Masukkan nomor WhatsApp aktif minimal 9 digit angka.');
        hasError = true;
    }

    const emailTrimmed = props.form.email.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailTrimmed)) {
        props.form.setError('email', 'Masukkan alamat email yang valid.');
        hasError = true;
    }

    if (props.form.password.length < 8) {
        props.form.setError('password', 'Kata sandi minimal 8 karakter.');
        hasError = true;
    }

    if (props.form.password_confirmation !== props.form.password) {
        props.form.setError('password_confirmation', 'Konfirmasi kata sandi tidak cocok.');
        hasError = true;
    }

    if (hasError) return;

    emit('submit');
}
</script>

<template>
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
        @submit.prevent="validateAndSubmit"
        @focusin="emit('typing')"
        novalidate
        autocomplete="off"
        :class="['galaksi-auth-orange flex flex-col', isTyping ? 'mt-3.5 gap-3.5 lg:mt-4 lg:gap-4' : 'mt-4 gap-4']"
    >
        <!-- Account Type Switcher: Pengunjung Umum vs Wali Murid SAANS -->
        <div>
            <div class="grid grid-cols-2 gap-1.5 rounded-2xl bg-[#F3F4F6] p-1" role="radiogroup" aria-label="Jenis akun pendaftar">
                <button
                    type="button"
                    role="radio"
                    :aria-checked="form.account_type === 'general'"
                    @click="emit('updateField', 'account_type', 'general')"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-extrabold transition',
                        form.account_type === 'general'
                            ? 'bg-white text-[#1E242B] shadow-sm ring-1 ring-black/[0.06]'
                            : 'text-[#5F6B7A] hover:text-[#1E242B]',
                    ]"
                >
                    <Users class="h-3.5 w-3.5 shrink-0" :class="form.account_type === 'general' ? 'text-[#D96B27]' : ''" />
                    <span>Pengunjung Umum</span>
                </button>
                <button
                    type="button"
                    role="radio"
                    :aria-checked="form.account_type === 'parent'"
                    @click="emit('updateField', 'account_type', 'parent')"
                    :class="[
                        'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-extrabold transition',
                        form.account_type === 'parent'
                            ? 'bg-white text-[#1E242B] shadow-sm ring-1 ring-[#F47B25]/25'
                            : 'text-[#5F6B7A] hover:text-[#1E242B]',
                    ]"
                >
                    <GraduationCap class="h-3.5 w-3.5 shrink-0" :class="form.account_type === 'parent' ? 'text-[#D96B27]' : ''" />
                    <span>Wali Murid SAANS</span>
                </button>
            </div>

            <p v-if="form.account_type === 'parent'" class="mt-2 flex items-center gap-1.5 px-1 text-[11.5px] text-[#B45309]">
                <GraduationCap class="h-3.5 w-3.5 shrink-0 text-[#D96B27]" />
                <span class="truncate">Verifikasi <strong>NIS/KK &amp; tgl lahir</strong> → gratis 2 tiket festival.</span>
            </p>
            <p v-else class="mt-2 flex items-center gap-1.5 px-1 text-[11.5px] text-[#6B7280]">
                <Users class="h-3.5 w-3.5 shrink-0 text-[#6B7280]" />
                <span class="truncate">Tamu umum &amp; alumni — langsung masuk Portal e-Ticket.</span>
            </p>
        </div>

        <div :class="isTyping ? 'space-y-3 lg:space-y-3.5' : 'space-y-3.5'">
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div>
                    <FloatingInput
                        :id="`${idPrefix}-name`"
                        :model-value="form.name"
                        label="Nama Lengkap"
                        type="text"
                        required
                        autocomplete="off"
                        prevent-autofill
                        :icon="User"
                        :has-error="Boolean(form.errors.name)"
                        @update:model-value="emit('updateField', 'name', $event)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.name" />
                </div>

                <div>
                    <FloatingInput
                        :id="`${idPrefix}-phone`"
                        :model-value="form.phone"
                        label="Nomor WhatsApp"
                        type="tel"
                        required
                        autocomplete="off"
                        prevent-autofill
                        inputmode="tel"
                        :icon="Phone"
                        :has-error="Boolean(form.errors.phone)"
                        @update:model-value="emit('updateField', 'phone', $event)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.phone" />
                </div>
            </div>

            <div>
                <FloatingInput
                    :id="`${idPrefix}-email`"
                    :model-value="form.email"
                    label="Alamat Email"
                    type="email"
                    required
                    autocomplete="off"
                    prevent-autofill
                    inputmode="email"
                    :icon="Mail"
                    :has-error="Boolean(form.errors.email)"
                    @update:model-value="emit('updateField', 'email', $event)"
                />
                <InputError class="mt-1 px-1" :message="form.errors.email" />
            </div>

            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                <div>
                    <FloatingInput
                        :id="`${idPrefix}-password`"
                        :model-value="form.password"
                        label="Kata Sandi"
                        type="password"
                        required
                        autocomplete="off"
                        prevent-autofill
                        :icon="Lock"
                        :has-error="Boolean(form.errors.password)"
                        @update:model-value="emit('updateField', 'password', $event)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.password" />
                </div>

                <div>
                    <FloatingInput
                        :id="`${idPrefix}-password-confirmation`"
                        :model-value="form.password_confirmation"
                        label="Konfirmasi Sandi"
                        type="password"
                        required
                        autocomplete="off"
                        prevent-autofill
                        :icon="Lock"
                        :has-error="Boolean(form.errors.password_confirmation)"
                        @update:model-value="emit('updateField', 'password_confirmation', $event)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.password_confirmation" />
                </div>
            </div>
        </div>

        <div class="space-y-3 pt-1">
            <button
                type="submit"
                :disabled="form.processing || !isFormComplete"
                class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-45 disabled:shadow-none"
            >
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                <span>
                    {{ form.processing ? 'Menyimpan Akun...' : form.account_type === 'parent' ? 'Lanjut Verifikasi Siswa' : 'Buat Akun Pengunjung' }}
                </span>
                <ArrowRight v-if="!form.processing && form.account_type === 'parent'" class="h-4 w-4" />
            </button>

            <p class="text-center text-[13px] font-medium text-[#5F6B7A]">
                Sudah punya akun?
                <Link v-if="loginHref" :href="loginHref" class="font-bold text-[#D96B27] hover:underline">Masuk</Link>
                <button v-else type="button" @click="emit('switchToLogin')" class="cursor-pointer font-bold text-[#D96B27] hover:underline">
                    Masuk
                </button>
            </p>
        </div>
    </form>
</template>
