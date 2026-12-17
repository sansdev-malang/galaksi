<script setup lang="ts">
import {
    buildChromeIntentUrl,
    closePwaModal,
    copyPwaUrl,
    dismissPwaBanner,
    handleBannerInstallClick,
    initPwaInstallListeners,
    markPwaInstalled,
    triggerNativePwaInstall,
    usePwaInstallState,
} from '@/lib/galaksiPwa';
import { Download, ExternalLink, Smartphone, X } from 'lucide-vue-next';
import { onMounted } from 'vue';

defineProps<{
    appName?: string;
}>();

const { bannerVisible, modalMode, linkCopied, isAndroidDevice } = usePwaInstallState();

onMounted(() => {
    void initPwaInstallListeners();
});
</script>

<template>
    <!-- Compact Top-Floating Install Banner (matches sans-hrd mobile-pwa-install) -->
    <Teleport to="body">
        <div
            v-if="bannerVisible"
            role="region"
            aria-label="Install Aplikasi"
            class="pointer-events-none fixed inset-x-3 top-[calc(10px+env(safe-area-inset-top,0px))] z-[90] flex justify-center lg:hidden"
        >
            <div
                class="galaksi-app-enter pointer-events-auto flex w-full max-w-[390px] items-center justify-between gap-2.5 rounded-2xl border border-slate-200/90 bg-white/95 px-2.5 py-2 text-slate-900 shadow-[0_10px_28px_rgba(15,23,42,0.14)] backdrop-blur-md"
            >
                <div class="flex min-w-0 items-center gap-2.5">
                    <img
                        src="/images/logo-galaksi-192.png"
                        :alt="appName || 'GALAKSI 2027'"
                        width="30"
                        height="30"
                        class="h-8 w-8 shrink-0 rounded-xl border border-slate-200 bg-white object-contain p-0.5"
                    />
                    <div class="min-w-0">
                        <div class="truncate text-[11.5px] font-extrabold text-slate-900">
                            {{ appName || 'GALAKSI 2027' }}
                        </div>
                        <div class="truncate text-[10px] font-medium text-slate-500">Install untuk akses cepat</div>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-1.5">
                    <button
                        type="button"
                        @click="handleBannerInstallClick"
                        class="inline-flex h-7 cursor-pointer items-center gap-1 rounded-xl bg-[#007B69] px-2.5 text-[11px] font-extrabold text-white transition active:scale-95"
                    >
                        <Download class="h-3 w-3" />
                        <span>Install</span>
                    </button>
                    <button
                        type="button"
                        @click="dismissPwaBanner"
                        aria-label="Tutup banner install"
                        class="inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 transition hover:bg-slate-200 active:scale-90"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
        </div>

        <!-- PWA Install Modal Guide -->
        <div
            v-if="modalMode"
            role="dialog"
            aria-modal="true"
            aria-labelledby="galaksi-pwa-title"
            class="fixed inset-0 z-[95] flex items-end justify-center p-0 sm:items-center sm:p-4"
        >
            <div class="backdrop-blur-xs fixed inset-0 bg-slate-950/60" @click="closePwaModal(true)" />

            <div
                class="galaksi-sheet-enter relative z-10 max-h-[85dvh] w-full max-w-md overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-white p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-slate-900 shadow-2xl sm:rounded-3xl sm:border"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-slate-200 sm:hidden" />

                <div class="mb-3 flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <img
                            src="/images/logo-galaksi-192.png"
                            :alt="appName || 'GALAKSI 2027'"
                            width="44"
                            height="44"
                            class="h-11 w-11 shrink-0 rounded-2xl border border-slate-200 bg-white object-contain p-1"
                        />
                        <div class="min-w-0">
                            <span
                                class="bg-[#007B69]/12 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase text-[#007B69]"
                            >
                                <Smartphone class="h-3 w-3" />
                                <span>Aplikasi HP (PWA)</span>
                            </span>
                            <h4 id="galaksi-pwa-title" class="mt-1 truncate text-sm font-extrabold text-slate-900">
                                {{
                                    modalMode === 'inapp'
                                        ? 'Buka di Browser Utama'
                                        : modalMode === 'ios'
                                          ? 'Pasang di Layar Utama iPhone'
                                          : modalMode === 'native'
                                            ? `Pasang Aplikasi ${appName || 'GALAKSI 2027'}`
                                            : 'Panduan Install Aplikasi'
                                }}
                            </h4>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closePwaModal(true)"
                        aria-label="Tutup"
                        class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full bg-slate-100 text-slate-500 active:scale-90"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Body Content -->
                <div v-if="modalMode === 'native'" class="space-y-4">
                    <p class="text-xs leading-relaxed text-slate-600">
                        Aplikasi belum terpasang di HP ini. Install agar lebih cepat dibuka langsung dari layar utama tanpa perlu membuka browser.
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            @click="closePwaModal(true)"
                            class="h-10 cursor-pointer rounded-xl border border-slate-300 text-xs font-bold text-slate-700 active:scale-95"
                        >
                            Nanti Saja
                        </button>
                        <button
                            type="button"
                            @click="triggerNativePwaInstall"
                            class="h-10 cursor-pointer rounded-xl bg-[#007B69] text-xs font-extrabold text-white active:scale-95"
                        >
                            Install Sekarang
                        </button>
                    </div>
                </div>

                <div v-else-if="modalMode === 'inapp'" class="space-y-3">
                    <p class="text-xs leading-relaxed text-slate-600">
                        Anda membuka link dari browser dalam aplikasi (WhatsApp/IG/TikTok), sehingga menu <strong>Install</strong> di titik tiga
                        (&#8942;) tidak tersedia.
                    </p>
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3 text-[11.5px] leading-relaxed text-slate-700">
                        <strong>Cara membuka di Chrome / Safari:</strong><br />
                        1. Ketuk titik tiga (<strong>&#8942;</strong>) di pojok atas &rarr; pilih <strong>Buka di Chrome / Browser</strong>.<br />
                        2. Atau ketuk <strong>Salin Link</strong> di bawah lalu tempel di Google Chrome / Safari.
                    </div>
                    <a
                        v-if="isAndroidDevice"
                        :href="buildChromeIntentUrl()"
                        class="flex h-10 w-full items-center justify-center gap-1.5 rounded-xl bg-[#007B69] text-xs font-extrabold text-white active:scale-95"
                    >
                        <ExternalLink class="h-3.5 w-3.5" />
                        <span>Buka di Google Chrome</span>
                    </a>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            @click="copyPwaUrl"
                            class="h-10 cursor-pointer rounded-xl border border-slate-300 text-xs font-extrabold text-[#007B69] active:scale-95"
                        >
                            {{ linkCopied ? 'Link Disalin!' : 'Salin Link' }}
                        </button>
                        <button
                            type="button"
                            @click="closePwaModal(true)"
                            class="h-10 cursor-pointer rounded-xl border border-slate-300 text-xs font-bold text-slate-700 active:scale-95"
                        >
                            Nanti Saja
                        </button>
                    </div>
                </div>

                <div v-else-if="modalMode === 'ios'" class="space-y-3">
                    <p class="text-xs leading-relaxed text-slate-600">
                        Di iPhone/iPad (Safari), aplikasi dapat dipasang ke layar utama dalam 2 langkah mudah:
                    </p>
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3 text-[11.5px] leading-relaxed text-slate-700">
                        1. Ketuk ikon <strong>Bagikan / Share</strong> (kotak panah ke atas) di bar browser Safari.<br />
                        2. Gulir ke bawah lalu pilih <strong>Tambah ke Layar Utama (Add to Home Screen)</strong>.
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            @click="closePwaModal(true)"
                            class="h-10 cursor-pointer rounded-xl border border-slate-300 text-xs font-bold text-slate-700 active:scale-95"
                        >
                            Nanti
                        </button>
                        <button
                            type="button"
                            @click="markPwaInstalled"
                            class="h-10 cursor-pointer rounded-xl bg-[#007B69] text-xs font-extrabold text-white active:scale-95"
                        >
                            Sudah Terpasang
                        </button>
                    </div>
                </div>

                <div v-else class="space-y-3">
                    <p class="text-xs leading-relaxed text-slate-600">
                        Jika opsi <strong>Install</strong> belum tampil di titik tiga (<strong>&#8942;</strong>) Chrome HP Anda:
                    </p>
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3 text-[11.5px] leading-relaxed text-slate-700">
                        &bull; <strong>Sudah terinstall:</strong> opsi berubah menjadi <em>Buka aplikasi</em>.<br />
                        &bull; <strong>Dari WhatsApp/IG/Mi Browser:</strong> ketuk <strong>&#8942;</strong> &rarr; pilih
                        <em>Buka di Chrome</em>.<br />
                        &bull; <strong>Mode Samaran:</strong> fitur install dinonaktifkan browser.<br />
                        &bull; <strong>Kunjungan pertama:</strong> muat ulang 1x lalu cek titik tiga &rarr; <em>Install app</em>.
                    </div>
                    <a
                        v-if="isAndroidDevice"
                        :href="buildChromeIntentUrl()"
                        class="flex h-10 w-full items-center justify-center gap-1.5 rounded-xl bg-[#007B69] text-xs font-extrabold text-white active:scale-95"
                    >
                        <ExternalLink class="h-3.5 w-3.5" />
                        <span>Buka di Google Chrome</span>
                    </a>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            @click="copyPwaUrl"
                            class="h-10 cursor-pointer rounded-xl border border-slate-300 text-xs font-extrabold text-[#007B69] active:scale-95"
                        >
                            {{ linkCopied ? 'Link Disalin!' : 'Salin Link' }}
                        </button>
                        <button
                            type="button"
                            @click="markPwaInstalled"
                            class="h-10 cursor-pointer rounded-xl border border-slate-300 text-xs font-bold text-slate-700 active:scale-95"
                        >
                            Sudah Terpasang
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
