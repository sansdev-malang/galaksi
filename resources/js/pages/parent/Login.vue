<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, KeyRound, ShieldCheck, TriangleAlert } from 'lucide-vue-next';

defineOptions({ layout: PublicLayout });

interface DemoFamily {
    kk_number: string;
    access_code: string;
    parent_name: string;
    children: Array<{ name: string; unit: string; class_name?: string }>;
}

defineProps<{
    demoFamilies: DemoFamily[];
}>();

const form = useForm({
    kk_number: '',
    access_code: '',
});

function fillDemo(f: DemoFamily) {
    form.kk_number = f.kk_number;
    form.access_code = f.access_code;
}

function submit() {
    form.post('/parent/login');
}
</script>

<template>
    <Head title="Login Wali Murid — GALAKSI 2027" />

    <main class="relative z-10 mx-auto max-w-lg px-4 pb-24 pt-6 sm:pt-10 lg:pb-16">
        <div class="rounded-3xl bg-white p-6 shadow-[0_24px_64px_rgba(16,42,35,0.09)] ring-1 ring-black/[0.06] sm:p-9">
            <div class="mb-3">
                <Link
                    href="/masuk"
                    class="inline-flex items-center gap-1.5 text-xs font-bold text-[#60706D] transition hover:text-[#007B69]"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Pilih Peran Lain</span>
                </Link>
            </div>
            <div class="text-center">
                    <img
                        src="/images/logo-galaksi.png"
                        alt="Logo GALAKSI"
                        class="mx-auto mb-3 h-20 w-20 object-contain drop-shadow-[0_10px_20px_rgba(142,101,18,0.16)]"
                    />
                    <span class="block text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">
                        Portal Wali Murid SAANS
                    </span>
                    <h1 class="text-galaksi-gold mt-1 inline-block text-2xl font-extrabold tracking-tight sm:text-3xl">
                        Masuk Akun Keluarga
                    </h1>
                    <p class="mt-1.5 text-xs leading-relaxed text-[#546460]">
                        Setiap keluarga berhak mengklaim 2 tiket Festival gratis lintas unit PG–SMP serta akses pemilihan kursi VVIP.
                    </p>
                </div>

                <form @submit.prevent="submit" class="mt-7 space-y-4">
                    <div>
                        <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Nomor Kartu Keluarga Terdaftar</label>
                        <input
                            v-model="form.kk_number"
                            type="text"
                            required
                            placeholder="Contoh: 3573011205120001"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 text-sm font-semibold text-[#14201E] outline-none transition focus:border-[#007B69] focus:bg-white"
                        />
                    </div>

                    <div>
                        <label class="mb-1.5 block text-xs font-bold text-[#2E3C39]">Kode Akses Keluarga</label>
                        <input
                            v-model="form.access_code"
                            type="text"
                            required
                            placeholder="Contoh: KK-SALEH01"
                            class="w-full rounded-xl border border-[#DCE3E0] bg-[#FAFBF9] px-4 py-3 font-mono text-sm font-extrabold uppercase text-[#005E50] outline-none transition focus:border-[#007B69] focus:bg-white"
                        />
                    </div>

                    <div v-if="form.errors.kk_number" class="flex items-center gap-2 rounded-xl bg-[#FFF7ED] px-3.5 py-2.5 text-xs font-semibold text-[#9A4D10] ring-1 ring-[#F4D9BA]">
                        <TriangleAlert class="h-4 w-4 shrink-0 text-[#D97706]" />
                        <span>{{ form.errors.kk_number }}</span>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#007B69] px-5 py-3.5 text-sm font-extrabold text-white shadow-[0_10px_24px_rgba(0,123,105,0.20)] transition hover:bg-[#006153] disabled:opacity-50"
                    >
                        <KeyRound class="h-4 w-4 text-[#F2C24E]" />
                        <span>{{ form.processing ? 'Memverifikasi Akun...' : 'Masuk Dashboard Wali Murid' }}</span>
                    </button>
                </form>

                <!-- Quick Demo Fill (Local/Testing) -->
                <div v-if="demoFamilies.length > 0" class="mt-7 border-t border-[#F0EFEA] pt-5">
                    <div class="mb-3 flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-[#9A6E14]">
                        <ShieldCheck class="h-3.5 w-3.5" />
                        <span>Isi Cepat Akun Demo Wali Murid</span>
                    </div>
                    <div class="space-y-2">
                        <button
                            v-for="f in demoFamilies"
                            :key="f.kk_number"
                            type="button"
                            @click="fillDemo(f)"
                            class="flex w-full cursor-pointer items-center justify-between rounded-2xl bg-[#FAFBF9] px-4 py-2.5 text-left text-xs ring-1 ring-black/[0.05] transition hover:bg-[#F3FAF8] hover:ring-[#007B69]/30"
                        >
                            <div class="min-w-0 pr-2">
                                <strong class="text-[#14201E]">{{ f.parent_name }}</strong>
                                <span class="ml-1.5 text-[11px] text-[#60706D]">({{ f.children.map((c) => c.unit).join(', ') }})</span>
                            </div>
                            <span class="shrink-0 font-mono font-extrabold text-[#006858]">{{ f.access_code }}</span>
                        </button>
                    </div>
                </div>
            </div>

        <div class="mt-6 text-center text-xs text-[#6E7C79]">
            Bukan Wali Murid SAANS?
            <Link href="/e-ticket" class="font-bold text-[#007B69] hover:underline">Pesan Tiket Umum di sini →</Link>
        </div>
    </main>
</template>
