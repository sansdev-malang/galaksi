<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CalendarClock, Lock } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    featureKey: string;
    featureLabel: string;
    message?: string;
}>();

const page = usePage();
const eventName = computed(() => ((page.props.publicShell as any)?.event_name as string | undefined) || 'GALAKSI 2027');
</script>

<template>
    <Head :title="`${featureLabel} Belum Tersedia — ${eventName}`" />

    <PublicLayout :title="featureLabel">
        <section class="mx-auto flex min-h-[68vh] max-w-2xl items-center justify-center px-4 py-12">
            <div class="w-full rounded-3xl border border-stone-200/90 bg-white p-7 text-center shadow-sm sm:p-10">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl border border-amber-200 bg-amber-50 text-amber-700">
                    <Lock class="h-6 w-6" />
                </div>

                <div
                    class="mt-5 inline-flex items-center gap-1.5 rounded-full border border-stone-200 bg-stone-50 px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-stone-600"
                >
                    <CalendarClock class="h-3.5 w-3.5 text-amber-600" />
                    Segera Hadir / Dinonaktifkan Sementara
                </div>

                <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-stone-900 sm:text-3xl">
                    {{ featureLabel }}
                </h1>

                <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-stone-600">
                    {{
                        props.message ||
                        'Menu atau halaman ini sedang dinonaktifkan sementara oleh panitia. Silakan kembali ke beranda untuk informasi lainnya.'
                    }}
                </p>

                <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
                    <Link
                        href="/"
                        class="inline-flex items-center gap-2 rounded-full bg-stone-950 px-5 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-stone-800"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" />
                        Kembali ke Beranda
                    </Link>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
