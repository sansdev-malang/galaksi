<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, KeyRound, LoaderCircle, Lock, Mail, Search, ShieldCheck, Ticket } from 'lucide-vue-next';
import { ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface DemoTicket {
    ticket_code: string;
    holder_name: string;
    tier_name: string | null;
    query: string;
}

interface DemoBuyer {
    name: string;
    phone: string;
    email: string | null;
    query: string;
}

interface DemoAccount {
    name: string;
    email: string;
    role: string;
}

const props = defineProps<{
    demoTickets?: DemoTicket[];
    demoBuyers?: DemoBuyer[];
    demoAccounts?: DemoAccount[];
    demoPasswordHint?: string;
    canResetPassword?: boolean;
}>();

const loginMode = ref<'ticket' | 'account'>('ticket');

const lookupForm = useForm({
    query: '',
});

const accountForm = useForm({
    email: '',
    password: '',
    remember: false,
    intended_role: 'buyer',
});

function fillDemo(t: DemoTicket) {
    loginMode.value = 'ticket';
    lookupForm.query = t.query;
}

function fillDemoBuyer(b: DemoBuyer) {
    loginMode.value = 'ticket';
    lookupForm.query = b.query;
}

function fillDemoAccount(acc: DemoAccount) {
    loginMode.value = 'account';
    accountForm.email = acc.email;
    if (props.demoPasswordHint) {
        accountForm.password = props.demoPasswordHint;
    }
}

function submitLookup() {
    lookupForm.post('/portal/lookup');
}

function submitAccount() {
    accountForm.post(route('login'), {
        onFinish: () => accountForm.reset('password'),
    });
}
</script>

<template>
    <Head title="Login Pembeli Tiket &amp; Akun Umum — GALAKSI 2027" />

    <main class="relative z-10 mx-auto max-w-xl bg-[#F8F9FB] px-4 pb-28 pt-4 sm:pt-6 lg:max-w-lg lg:bg-transparent lg:pb-16 lg:pt-8">
        <div
            class="rounded-[22px] border border-slate-200/75 bg-white p-5 shadow-[0_4px_20px_rgba(15,23,42,0.045)] sm:p-8 lg:border-0 lg:shadow-[0_24px_64px_rgba(15,23,42,0.08)] lg:ring-1 lg:ring-black/[0.06]"
        >
            <div class="mb-4 hidden lg:block">
                <Link href="/masuk" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#5F6B7A] transition hover:text-[#D96B27]">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Pilihan Login</span>
                </Link>
            </div>

            <div class="text-center">
                <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-[#FFF5EC] text-[#D96B27]">
                    <Ticket class="h-6 w-6" />
                </div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A4E16]">
                    Portal Pengunjung &amp; Pembeli Umum
                </span>
                <h1 class="mt-1 inline-block text-2xl font-extrabold tracking-tight text-[#1E242B] sm:text-3xl">Masuk Akun &amp; e-Ticket Saya</h1>
                <p class="mt-1.5 text-xs leading-relaxed text-[#5F6B7A]">
                    Cek e-Ticket QR dan pesanan Bazar F&amp;B Anda memakai kode tiket/HP, atau masuk dengan akun email terdaftar.
                </p>
            </div>

            <!-- Mode Switcher -->
            <div class="mt-5 grid grid-cols-2 gap-1 rounded-2xl bg-slate-200/70 p-1 lg:mt-6 lg:bg-slate-100">
                <button
                    type="button"
                    @click="loginMode = 'ticket'"
                    :class="[
                        'cursor-pointer rounded-xl py-2.5 text-xs font-extrabold transition',
                        loginMode === 'ticket' ? 'shadow-xs bg-white text-[#D96B27]' : 'text-[#5F6B7A] hover:text-[#1E242B]',
                    ]"
                >
                    Kode e-Ticket / No. HP
                </button>
                <button
                    type="button"
                    @click="loginMode = 'account'"
                    :class="[
                        'cursor-pointer rounded-xl py-2.5 text-xs font-extrabold transition',
                        loginMode === 'account' ? 'shadow-xs bg-white text-[#D96B27]' : 'text-[#5F6B7A] hover:text-[#1E242B]',
                    ]"
                >
                    Email / No. WA &amp; Sandi
                </button>
            </div>

            <!-- Form 1: Magic Lookup via Kode Tiket / No HP / Email -->
            <form v-if="loginMode === 'ticket'" @submit.prevent="submitLookup" class="mt-5 space-y-4">
                <div>
                    <FloatingInput
                        id="buyer_lookup"
                        v-model="lookupForm.query"
                        label="Kode e-Ticket, No. HP, atau Email"
                        type="text"
                        required
                        autofocus
                        :icon="Search"
                        :has-error="Boolean(lookupForm.errors.query)"
                    />
                    <InputError class="mt-1 px-1" :message="lookupForm.errors.query" />
                </div>

                <button
                    type="submit"
                    :disabled="lookupForm.processing"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#F47B25] px-5 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(244,123,37,0.25)] transition hover:bg-[#E06816] disabled:opacity-50 lg:rounded-full"
                >
                    <LoaderCircle v-if="lookupForm.processing" class="h-4 w-4 animate-spin" />
                    <span>{{ lookupForm.processing ? 'Membuka Portal...' : 'Masuk ke Portal e-Ticket Saya' }}</span>
                </button>

                <!-- Quick Demo Tickets / Buyers if available -->
                <div v-if="(demoTickets && demoTickets.length > 0) || (demoBuyers && demoBuyers.length > 0)" class="border-t border-[#F0EFEA] pt-4">
                    <div class="mb-2.5 flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                        <ShieldCheck class="h-3.5 w-3.5" />
                        <span>Isi Cepat Akun / Tiket Demo</span>
                    </div>
                    <div class="space-y-2">
                        <button
                            v-for="t in demoTickets"
                            :key="t.ticket_code"
                            type="button"
                            @click="fillDemo(t)"
                            class="flex w-full cursor-pointer items-center justify-between rounded-2xl bg-[#FAFBF9] px-4 py-2 text-left text-xs ring-1 ring-black/[0.05] transition hover:bg-[#F3FAF8] hover:ring-[#007B69]/30"
                        >
                            <div class="min-w-0 pr-2">
                                <strong class="text-[#14201E]">{{ t.holder_name }}</strong>
                                <span v-if="t.tier_name" class="ml-1.5 text-[11px] text-[#60706D]">({{ t.tier_name }})</span>
                            </div>
                            <span class="shrink-0 font-mono font-extrabold text-[#006858]">{{ t.ticket_code }}</span>
                        </button>
                        <button
                            v-for="b in demoBuyers"
                            :key="b.phone"
                            type="button"
                            @click="fillDemoBuyer(b)"
                            class="flex w-full cursor-pointer items-center justify-between rounded-2xl bg-[#FAFBF9] px-4 py-2 text-left text-xs ring-1 ring-black/[0.05] transition hover:bg-[#F3FAF8] hover:ring-[#007B69]/30"
                        >
                            <div class="min-w-0 pr-2">
                                <strong class="text-[#14201E]">{{ b.name }}</strong>
                                <span class="ml-1.5 text-[11px] text-[#60706D]">(Portal Pembeli)</span>
                            </div>
                            <span class="shrink-0 font-mono font-extrabold text-[#006858]">{{ b.phone }}</span>
                        </button>
                    </div>
                </div>
            </form>

            <!-- Form 2: Registered General Account Email/WA & Password -->
            <form v-else @submit.prevent="submitAccount" autocomplete="off" class="mt-5 space-y-4">
                <div>
                    <FloatingInput
                        id="buyer_email"
                        v-model="accountForm.email"
                        label="Email atau Nomor WhatsApp"
                        type="text"
                        required
                        autocomplete="off"
                        prevent-autofill
                        inputmode="email"
                        :icon="Mail"
                        :has-error="Boolean(accountForm.errors.email)"
                    />
                    <InputError class="mt-1 px-1" :message="accountForm.errors.email" />
                </div>

                <div>
                    <FloatingInput
                        id="buyer_password"
                        v-model="accountForm.password"
                        label="Kata Sandi"
                        type="password"
                        required
                        autocomplete="off"
                        prevent-autofill
                        :icon="Lock"
                        :has-error="Boolean(accountForm.errors.password)"
                    />
                    <InputError class="mt-1 px-1" :message="accountForm.errors.password" />
                </div>

                <div class="flex items-center justify-between gap-2">
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-[#5F6B7A]">
                        <input v-model="accountForm.remember" type="checkbox" class="rounded border-slate-300 text-[#D96B27]" />
                        <span>Ingat saya di perangkat ini</span>
                    </label>
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="shrink-0 text-[11px] font-semibold text-[#D96B27] hover:underline"
                    >
                        Lupa kata sandi?
                    </Link>
                </div>

                <button
                    type="submit"
                    :disabled="accountForm.processing"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#F47B25] px-5 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(244,123,37,0.25)] transition hover:bg-[#E06816] disabled:opacity-50 lg:rounded-full"
                >
                    <KeyRound v-if="!accountForm.processing" class="h-4 w-4 text-white/90" />
                    <LoaderCircle v-else class="h-4 w-4 animate-spin" />
                    <span>{{ accountForm.processing ? 'Memverifikasi...' : 'Masuk Akun Umum' }}</span>
                </button>

                <!-- Quick Demo Account Fill -->
                <div v-if="demoAccounts && demoAccounts.length > 0" class="border-t border-[#F0EFEA] pt-4">
                    <div class="mb-2.5 flex items-center justify-between text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                        <span class="inline-flex items-center gap-1.5"><ShieldCheck class="h-3.5 w-3.5" /> Isi Cepat Akun Demo</span>
                        <span v-if="demoPasswordHint" class="font-mono lowercase text-[#60706D]">pass: {{ demoPasswordHint }}</span>
                    </div>
                    <div class="space-y-2">
                        <button
                            v-for="acc in demoAccounts"
                            :key="acc.email"
                            type="button"
                            @click="fillDemoAccount(acc)"
                            class="flex w-full cursor-pointer items-center justify-between rounded-2xl bg-[#FAFBF9] px-4 py-2.5 text-left text-xs ring-1 ring-black/[0.05] transition hover:bg-[#F3FAF8] hover:ring-[#007B69]/30"
                        >
                            <div class="min-w-0 pr-2">
                                <strong class="block truncate text-[#14201E]">{{ acc.name }}</strong>
                                <span class="text-[11px] text-[#60706D]">{{ acc.role }}</span>
                            </div>
                            <span class="shrink-0 font-mono text-[11px] font-bold text-[#006858]">{{ acc.email }}</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="mt-6 text-center text-xs text-[#5F6B7A]">
            Belum pernah beli tiket atau belum punya akun?
            <Link href="/e-ticket" class="font-bold text-[#D96B27] hover:underline">Pesan e-Ticket di sini →</Link>
        </div>
    </main>
</template>
