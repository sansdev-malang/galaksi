<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import FloatingSelect from '@/components/FloatingSelect.vue';
import InputError from '@/components/InputError.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Calendar, CheckCircle2, ChevronLeft, GraduationCap, KeyRound, LoaderCircle, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

defineOptions({ layout: PublicLayout });

interface MatchingFamilyHint {
    id: number;
    parent_name: string;
    masked_kk: string;
    children_count: number;
    units: string[];
    has_birth_dates: boolean;
    remaining_quota: number;
}

const props = defineProps<{
    userName: string;
    userPhone?: string | null;
    eventName: string;
    portalUrl: string;
    matchingFamilies: MatchingFamilyHint[];
}>();

const isTyping = ref(false);
const skipping = ref(false);
const selectedHintFamilyId = ref<number | null>(props.matchingFamilies?.[0]?.id ?? null);

const form = useForm({
    family_id: props.matchingFamilies?.[0]?.id ?? (null as number | null),
    identifier: '',
    birth_date: '',
    access_code: '',
    relationship_label: 'Ayah / Ibu',
    redirect_to_portal: true,
});

const selectedMatchingHint = computed(() => (props.matchingFamilies || []).find((f) => f.id === selectedHintFamilyId.value) ?? null);

const isVerifyFormComplete = computed(() => {
    const hasIdentifier = Boolean(selectedMatchingHint.value) || form.identifier.trim().length > 0;
    const needsDob = !selectedMatchingHint.value || selectedMatchingHint.value.has_birth_dates;
    const hasSecondFactor = needsDob ? form.birth_date.trim().length > 0 : form.access_code.trim().length > 0;
    return hasIdentifier && hasSecondFactor;
});

function chooseManualEntry() {
    isTyping.value = false;
    selectedHintFamilyId.value = null;
    form.family_id = null;
    form.clearErrors();
}

function selectHintFamily(familyId: number) {
    isTyping.value = false;
    selectedHintFamilyId.value = familyId;
    form.family_id = familyId;
    form.clearErrors();
}

function submitVerification() {
    form.clearErrors();
    let hasError = false;

    if (!selectedMatchingHint.value && form.identifier.trim().length === 0) {
        form.setError('identifier', 'Masukkan NIS anak atau Nomor KK.');
        hasError = true;
    }

    const needsDob = !selectedMatchingHint.value || selectedMatchingHint.value.has_birth_dates;
    if (needsDob && form.birth_date.trim().length === 0) {
        form.setError('birth_date', 'Pilih tanggal lahir salah satu anak.');
        hasError = true;
    } else if (!needsDob && form.access_code.trim().length === 0) {
        form.setError('access_code', 'Masukkan Kode Akses KK.');
        hasError = true;
    }

    if (hasError) return;

    form.family_id = selectedHintFamilyId.value;
    form.redirect_to_portal = true;
    form.post('/portal/link-family', {
        preserveScroll: true,
    });
}

function skipForNow() {
    if (skipping.value) return;
    skipping.value = true;
    router.post(
        '/portal/dismiss-family-prompt',
        { choice: 'later', redirect_to_portal: true },
        {
            onFinish: () => {
                skipping.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="`Verifikasi Wali Murid — ${eventName}`" />

    <Teleport to="body">
        <main class="fixed inset-0 z-50 flex items-end justify-center bg-black/45 backdrop-blur-[2px] lg:items-center lg:p-4">
            <div
                class="galaksi-sheet-enter flex h-auto max-h-[92dvh] w-full max-w-xl flex-col overflow-y-auto overscroll-contain rounded-t-[32px] bg-white px-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] pt-5 text-[#1E242B] shadow-2xl lg:max-h-[90dvh] lg:max-w-[540px] lg:rounded-3xl lg:p-8"
            >
                <!-- Header Navigation & Step Pill -->
                <div class="flex items-center justify-between gap-3">
                    <button
                        type="button"
                        @click="skipForNow"
                        :disabled="skipping"
                        aria-label="Lewati ke Portal"
                        class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full bg-[#F3F4F6] text-[#1E242B] transition hover:bg-[#E5E7EB] active:scale-95 disabled:opacity-50"
                    >
                        <ChevronLeft class="h-5 w-5 stroke-[2.2]" />
                    </button>

                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF7EF] px-3 py-1 text-[11px] font-extrabold text-[#D96B27] ring-1 ring-[#F47B25]/25"
                    >
                        <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600" />
                        <span>Akun Tersimpan · Langkah 2/2</span>
                    </span>
                </div>

                <!-- Icon & Heading -->
                <div :class="isTyping ? 'mt-3 lg:mt-5' : 'mt-5'">
                    <div
                        :class="[
                            'h-16 w-16 items-center justify-center rounded-full bg-gradient-to-br from-[#FFF3E8] to-[#FFE2C8] text-[#F47B25] shadow-sm ring-2 ring-white',
                            isTyping ? 'hidden lg:flex' : 'flex',
                        ]"
                        aria-hidden="true"
                    >
                        <GraduationCap class="h-7 w-7 stroke-[2.1]" />
                    </div>
                    <h1
                        :class="[
                            'font-bold leading-tight tracking-[-0.02em] text-[#1E242B]',
                            isTyping ? 'text-[20px] lg:mt-4 lg:text-[24px]' : 'mt-4 text-[24px]',
                        ]"
                    >
                        Verifikasi Siswa SAANS
                    </h1>
                    <p :class="['text-[14px] leading-relaxed text-[#6B7280]', isTyping ? 'hidden lg:mt-1.5 lg:block' : 'mt-1.5']">
                        Halo <strong>{{ userName }}</strong
                        >! Masukkan <strong>NIS anak atau Nomor KK</strong> beserta <strong>Tanggal Lahir</strong> untuk mengklaim
                        <strong>2 tiket Festival gratis</strong> &amp; membuka akses kursi VVIP.
                    </p>
                </div>

                <!-- Step 2 Verification Form -->
                <form
                    @submit.prevent="submitVerification"
                    @focusin="isTyping = true"
                    novalidate
                    autocomplete="off"
                    :class="['galaksi-auth-orange flex flex-col', isTyping ? 'mt-3.5 gap-3.5 lg:mt-5 lg:gap-4' : 'mt-5 gap-4']"
                >
                    <!-- Auto-Detected Family Card if Phone/Email matches CSV -->
                    <div v-if="matchingFamilies.length > 1 && selectedMatchingHint" class="flex flex-wrap gap-1.5">
                        <button
                            v-for="hint in matchingFamilies"
                            :key="hint.id"
                            type="button"
                            @click="selectHintFamily(hint.id)"
                            :class="[
                                'cursor-pointer rounded-full px-3 py-1 text-[11px] font-bold transition',
                                selectedHintFamilyId === hint.id
                                    ? 'bg-[#F47B25] text-white'
                                    : 'bg-[#FFF7EF] text-[#9A4E16] ring-1 ring-[#F47B25]/25',
                            ]"
                        >
                            {{ hint.parent_name }} ({{ hint.units.join('·') }})
                        </button>
                    </div>

                    <div v-if="selectedMatchingHint" class="rounded-2xl border border-[#F47B25]/25 bg-[#FFF7EF] p-3.5 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-[#D96B27]">Keluarga Terdeteksi</span>
                            <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-extrabold text-[#9A4E16] ring-1 ring-[#F47B25]/20">
                                {{ selectedMatchingHint.units.join(' · ') }}
                            </span>
                        </div>
                        <div class="mt-1 font-extrabold text-[#1E242B]">{{ selectedMatchingHint.parent_name }}</div>
                        <div class="text-[11px] text-[#5F6B7A]">
                            KK <span class="font-mono font-bold">{{ selectedMatchingHint.masked_kk }}</span> ·
                            {{ selectedMatchingHint.children_count }} anak · Sisa kuota
                            <strong>{{ selectedMatchingHint.remaining_quota }} tiket</strong>
                        </div>
                        <button
                            type="button"
                            @click="chooseManualEntry"
                            class="mt-1.5 cursor-pointer text-[11px] font-bold text-[#D96B27] underline"
                        >
                            Input NIS / No. KK manual →
                        </button>
                    </div>

                    <div v-else>
                        <FloatingInput
                            id="verify-family-identifier"
                            v-model="form.identifier"
                            label="NIS Anak atau Nomor KK"
                            type="text"
                            required
                            autocomplete="off"
                            prevent-autofill
                            :icon="KeyRound"
                            :has-error="Boolean(form.errors.identifier)"
                        />
                        <InputError class="mt-1 px-1" :message="form.errors.identifier" />
                    </div>

                    <div v-if="!selectedMatchingHint || selectedMatchingHint.has_birth_dates">
                        <FloatingInput
                            id="verify-family-dob"
                            v-model="form.birth_date"
                            label="Tanggal Lahir Salah Satu Anak"
                            type="date"
                            required
                            :icon="Calendar"
                            :has-error="Boolean(form.errors.birth_date)"
                        />
                        <InputError class="mt-1 px-1" :message="form.errors.birth_date" />
                    </div>

                    <div v-else>
                        <FloatingInput
                            id="verify-family-code"
                            v-model="form.access_code"
                            label="Kode Akses KK (Jika Tgl Lahir Belum Terisi)"
                            type="text"
                            autocomplete="off"
                            prevent-autofill
                            :icon="KeyRound"
                            :has-error="Boolean(form.errors.access_code)"
                        />
                        <InputError class="mt-1 px-1" :message="form.errors.access_code" />
                    </div>

                    <FloatingSelect
                        id="verify-family-relationship"
                        v-model="form.relationship_label"
                        label="Status Wali (Opsional)"
                        :icon="Users"
                        :options="[
                            { value: 'Ayah', label: 'Ayah' },
                            { value: 'Ibu', label: 'Ibu' },
                            { value: 'Ayah / Ibu', label: 'Ayah / Ibu' },
                            { value: 'Wali Murid', label: 'Wali Murid' },
                        ]"
                    />

                    <div class="space-y-2.5 pt-1">
                        <button
                            type="submit"
                            :disabled="form.processing || !isVerifyFormComplete"
                            class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#F47B25] px-6 text-[15px] font-bold text-white shadow-[0_8px_20px_rgba(244,123,37,0.26)] transition hover:bg-[#E06A18] active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-45 disabled:shadow-none"
                        >
                            <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                            <span>{{ form.processing ? 'Memverifikasi...' : 'Verifikasi & Klaim 2 Tiket' }}</span>
                        </button>

                        <button
                            type="button"
                            @click="skipForNow"
                            :disabled="skipping"
                            class="flex h-10 w-full cursor-pointer items-center justify-center rounded-full text-[13px] font-bold text-[#6B7280] transition hover:text-[#1E242B] disabled:opacity-50"
                        >
                            Lewati, verifikasi nanti di Portal
                        </button>
                    </div>
                </form>
            </div>
        </main>
    </Teleport>
</template>
