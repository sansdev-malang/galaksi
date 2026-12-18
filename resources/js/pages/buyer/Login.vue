<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, KeyRound, LoaderCircle, Search, ShieldCheck, Ticket } from 'lucide-vue-next';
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

defineProps<{
    demoTickets?: DemoTicket[];
    demoBuyers?: DemoBuyer[];
    demoAccounts?: DemoAccount[];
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
    accountForm.password = 'password';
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

    <main class="relative z-10 mx-auto max-w-xl px-4 pb-6 pt-3 sm:pt-8 lg:max-w-lg lg:pb-16">
        <div
            class="shadow-2xs rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-8 lg:border-0 lg:shadow-[0_24px_64px_rgba(16,42,35,0.09)] lg:ring-1 lg:ring-black/[0.06]"
        >
            <div class="mb-4 hidden lg:block">
                <Link href="/masuk" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#60706D] transition hover:text-[#007B69]">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Pilih Peran Lain</span>
                </Link>
            </div>

            <div class="text-center">
                <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-[#E3F4F0] text-[#007B69]">
                    <Ticket class="h-6 w-6" />
                </div>
                <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                    Portal Pengunjung &amp; Pembeli Umum
                </span>
                <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl">Masuk Akun &amp; e-Ticket Saya</h1>
                <p class="mt-1.5 text-xs leading-relaxed text-[#546460]">
                    Cek e-Ticket QR dan pesanan Bazar F&amp;B Anda memakai kode tiket/HP, atau masuk dengan akun email terdaftar.
                </p>
            </div>

            <!-- Mode Switcher -->
            <div class="mt-5 grid grid-cols-2 gap-1 rounded-2xl bg-slate-200/70 p-1 lg:mt-6 lg:bg-[#F3F5F4]">
                <button
                    type="button"
                    @click="loginMode = 'ticket'"
                    :class="[
                        'cursor-pointer rounded-xl py-2.5 text-xs font-extrabold transition',
                        loginMode === 'ticket' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#546460] hover:text-[#14201E]',
                    ]"
                >
                    Kode e-Ticket / No. HP
                </button>
                <button
                    type="button"
                    @click="loginMode = 'account'"
                    :class="[
                        'cursor-pointer rounded-xl py-2.5 text-xs font-extrabold transition',
                        loginMode === 'account' ? 'shadow-xs bg-white text-[#005E50]' : 'text-[#546460] hover:text-[#14201E]',
                    ]"
                >
                    Email &amp; Kata Sandi
                </button>
            </div>

            <!-- Form 1: Magic Lookup via Kode Tiket / No HP / Email -->
            <form v-if="loginMode === 'ticket'" @submit.prevent="submitLookup" class="mt-5 space-y-4">
                <div>
                    <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Kode e-Ticket, Nomor HP, atau Email Pembelian</label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[#7A8885]" />
                        <input
                            v-model="lookupForm.query"
                            type="text"
                            required
                            autofocus
                            placeholder="Mis. GLK-XXXXXX atau 0812xxxxxxxx"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] py-3 pl-10 pr-4 text-sm font-medium text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                        />
                    </div>
                    <InputError class="mt-1" :message="lookupForm.errors.query" />
                </div>

                <button
                    type="submit"
                    :disabled="lookupForm.processing"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-5 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:opacity-50 lg:rounded-full"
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

            <!-- Form 2: Registered General Account Email & Password -->
            <form v-else @submit.prevent="submitAccount" class="mt-5 space-y-4">
                <div>
                    <label for="buyer_email" class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Alamat Email</label>
                    <input
                        id="buyer_email"
                        v-model="accountForm.email"
                        type="email"
                        required
                        autocomplete="email"
                        placeholder="email@contoh.com"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm font-medium text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                    />
                    <InputError class="mt-1" :message="accountForm.errors.email" />
                </div>

                <div>
                    <div class="mb-1.5 flex items-center justify-between">
                        <label for="buyer_password" class="block text-xs font-bold text-[#2E3C39]">Kata Sandi</label>
                        <Link
                            v-if="canResetPassword"
                            :href="route('password.request')"
                            class="text-[11px] font-semibold text-[#007B69] hover:underline"
                        >
                            Lupa kata sandi?
                        </Link>
                    </div>
                    <input
                        id="buyer_password"
                        v-model="accountForm.password"
                        type="password"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
                        class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                    />
                    <InputError class="mt-1" :message="accountForm.errors.password" />
                </div>

                <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-[#4D5E5A]">
                    <input v-model="accountForm.remember" type="checkbox" class="rounded border-[#DCE3E0] text-[#007B69]" />
                    <span>Ingat saya di perangkat ini</span>
                </label>

                <button
                    type="submit"
                    :disabled="accountForm.processing"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-5 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:opacity-50 lg:rounded-full"
                >
                    <KeyRound v-if="!accountForm.processing" class="h-4 w-4 text-[#F2C24E]" />
                    <LoaderCircle v-else class="h-4 w-4 animate-spin" />
                    <span>{{ accountForm.processing ? 'Memverifikasi...' : 'Masuk Akun Umum' }}</span>
                </button>

                <!-- Quick Demo Account Fill -->
                <div v-if="demoAccounts && demoAccounts.length > 0" class="border-t border-[#F0EFEA] pt-4">
                    <div class="mb-2.5 flex items-center justify-between text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                        <span class="inline-flex items-center gap-1.5"><ShieldCheck class="h-3.5 w-3.5" /> Isi Cepat Akun Demo</span>
                        <span class="font-mono lowercase text-[#60706D]">pass: password</span>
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

        <div class="mt-6 text-center text-xs text-[#6E7C79]">
            Belum pernah beli tiket atau belum punya akun?
            <Link href="/e-ticket" class="font-bold text-[#007B69] hover:underline">Pesan e-Ticket di sini →</Link>
        </div>
    </main>
</template>
