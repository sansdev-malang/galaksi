<script setup lang="ts">
import { openPwaInstallSheet, usePwaInstallState } from '@/lib/galaksiPwa';
import { ChevronRight, Download, Smartphone } from 'lucide-vue-next';

defineProps<{
    appName?: string;
    compact?: boolean;
}>();

const { shouldShowPwaTriggers } = usePwaInstallState();
</script>

<template>
    <template v-if="shouldShowPwaTriggers">
        <!-- Compact Dashed Strip Variant -->
        <button
            v-if="compact"
            type="button"
            @click="openPwaInstallSheet"
            class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-2xl border border-dashed border-[#007B69]/40 bg-[#007B69]/[0.06] px-4 py-2.5 text-left transition hover:opacity-95 active:scale-[0.99] lg:hidden"
        >
            <div class="flex min-w-0 items-center gap-2.5">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#007B69]/15 text-[#007B69]">
                    <Smartphone class="h-4 w-4" />
                </span>
                <div class="min-w-0">
                    <p class="truncate text-[11.5px] font-bold text-slate-800">
                        Install Aplikasi <span class="text-[#007B69]">{{ appName || 'GALAKSI 2027' }}</span>
                    </p>
                    <p class="truncate text-[10px] text-slate-500">Simpan ke layar utama agar lebih praktis</p>
                </div>
            </div>
            <span class="inline-flex shrink-0 items-center gap-0.5 text-[11px] font-extrabold text-[#007B69]">
                <span>Pasang</span>
                <ChevronRight class="h-3.5 w-3.5" />
            </span>
        </button>

        <!-- Full Card Variant (matches sans-hrd mobile-pwa-card) -->
        <section v-else class="shadow-2xs flex items-center justify-between gap-3 rounded-3xl border border-emerald-200/80 bg-white p-3.5 lg:hidden">
            <div class="flex min-w-0 items-center gap-3">
                <img
                    src="/images/logo-galaksi-192.png"
                    :alt="appName || 'GALAKSI 2027'"
                    width="44"
                    height="44"
                    class="shadow-2xs h-11 w-11 shrink-0 rounded-2xl border border-slate-200/80 bg-white object-contain p-1"
                />
                <div class="min-w-0">
                    <span
                        class="inline-block rounded-full bg-emerald-50 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-[#007B69]"
                    >
                        Aplikasi HP
                    </span>
                    <h3 class="mt-0.5 truncate text-xs font-extrabold text-slate-900">Pasang {{ appName || 'GALAKSI 2027' }}</h3>
                    <p class="truncate text-[10.5px] text-slate-500">Install di layar utama untuk akses cepat</p>
                </div>
            </div>
            <button
                type="button"
                @click="openPwaInstallSheet"
                class="shadow-xs inline-flex h-9 shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-[#007B69] px-3.5 text-xs font-extrabold text-white transition hover:bg-[#006153] active:scale-95"
            >
                <Download class="h-3.5 w-3.5 shrink-0" />
                <span>Install</span>
            </button>
        </section>
    </template>
</template>
