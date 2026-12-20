<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ChevronRight, LoaderCircle, Lock, Mail, Phone, Store, User, UserPlus } from 'lucide-vue-next';
import { computed } from 'vue';

defineOptions({ layout: PublicLayout });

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

    <main class="relative z-10 mx-auto w-full max-w-xl px-4 pb-20 pt-2.5 sm:pt-4 lg:max-w-[540px] lg:py-3">
        <div class="lg:rounded-3xl lg:bg-white lg:p-6 lg:shadow-[0_20px_54px_rgba(16,42,35,0.09)] lg:ring-1 lg:ring-black/[0.06]">
            <!-- Compact Header -->
            <div class="mb-3 flex items-center gap-3 px-0.5 lg:mb-4 lg:justify-center lg:text-center">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69] lg:hidden">
                    <UserPlus class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <span class="hidden text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14] lg:block">Registrasi Akun Baru</span>
                    <h1 class="text-galaksi-gold text-xl font-extrabold tracking-tight lg:inline-block lg:text-2xl">Buat Akun GALAKSI</h1>
                    <p class="mt-0.5 text-[11px] leading-snug text-[#546460]">
                        Satu akun untuk pesan e-Ticket, Bazar Kuliner, &amp; klaim hak Wali Murid.
                    </p>
                </div>
            </div>

            <!-- Quick Shortcut for Tenant Booth Registration (hidden when Info Booth is disabled) -->
            <Link
                v-if="showInfoBooth"
                href="/info-booth#form-daftar-tenant"
                class="mb-3 flex items-center justify-between gap-2 rounded-2xl bg-[#FAF6EC] px-3.5 py-2 text-[11px] ring-1 ring-[#EAE0C8] transition hover:bg-[#F5ECD5]"
            >
                <div class="flex min-w-0 items-center gap-2">
                    <Store class="h-3.5 w-3.5 shrink-0 text-[#9A6E14]" />
                    <span class="truncate">Mendaftar sebagai <strong>Tenant Booth Bazar</strong>?</span>
                </div>
                <span class="inline-flex shrink-0 items-center gap-0.5 font-extrabold text-[#9A6E14]">
                    Daftar Booth
                    <ChevronRight class="h-3.5 w-3.5" />
                </span>
            </Link>

            <form
                @submit.prevent="submit"
                class="shadow-2xs space-y-3 rounded-2xl border border-slate-200/80 bg-white p-4 lg:rounded-none lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none"
            >
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <FloatingInput
                            id="name"
                            v-model="form.name"
                            label="Nama Lengkap"
                            type="text"
                            required
                            autofocus
                            autocomplete="name"
                            :icon="User"
                            :has-error="Boolean(form.errors.name)"
                        />
                        <InputError class="mt-1 px-1" :message="form.errors.name" />
                    </div>

                    <div>
                        <FloatingInput
                            id="phone"
                            v-model="form.phone"
                            label="Nomor WhatsApp Aktif"
                            type="tel"
                            required
                            autocomplete="tel"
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
                        autocomplete="email"
                        inputmode="email"
                        :icon="Mail"
                        :has-error="Boolean(form.errors.email)"
                    />
                    <InputError class="mt-1 px-1" :message="form.errors.email" />
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <FloatingInput
                            id="password"
                            v-model="form.password"
                            label="Kata Sandi (Min. 8)"
                            type="password"
                            required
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
                            label="Konfirmasi Kata Sandi"
                            type="password"
                            required
                            autocomplete="new-password"
                            :icon="Lock"
                            :has-error="Boolean(form.errors.password_confirmation)"
                        />
                        <InputError class="mt-1 px-1" :message="form.errors.password_confirmation" />
                    </div>
                </div>

                <div class="pt-0.5">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] active:scale-[0.99] disabled:opacity-50 lg:rounded-full"
                    >
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                        <span>{{ form.processing ? 'Membuat Akun...' : 'Daftar Sekarang' }}</span>
                    </button>
                </div>
            </form>

            <div class="mt-3.5 hidden text-center text-xs text-[#6E7C79] lg:block">
                Sudah punya akun?
                <Link href="/masuk" class="font-bold text-[#007B69] hover:underline">Login di sini →</Link>
            </div>
        </div>

        <div class="mt-3 text-center text-xs text-[#6E7C79] lg:hidden">
            Sudah punya akun?
            <Link href="/masuk" class="font-bold text-[#007B69] hover:underline">Login di sini →</Link>
        </div>
    </main>
</template>
