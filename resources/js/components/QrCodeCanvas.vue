<script setup lang="ts">
import { renderQrPngDataUrl, triggerDataUrlDownload } from '@/lib/qrDownload';
import { Download, Maximize2, X } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface Props {
    value: string;
    size?: number;
    withLogo?: boolean;
    zoomable?: boolean;
    fitCover?: boolean;
    downloadFileName?: string;
    downloadLabel?: string;
    showDownloadButton?: boolean;
    zoomEyebrow?: string;
    zoomTitle?: string;
    zoomHint?: string;
    caption?: string;
}

const props = withDefaults(defineProps<Props>(), {
    size: 200,
    withLogo: true,
    zoomable: true,
    fitCover: false,
    downloadFileName: '',
    downloadLabel: '',
    showDownloadButton: true,
    zoomEyebrow: 'Mode Scan Gate',
    zoomTitle: '',
    zoomHint: 'Naikkan kecerahan layar HP Anda agar pemindaian di gerbang masuk berjalan cepat.',
    caption: '',
});

const dataUrl = ref<string>('');
const showZoomModal = ref(false);

async function renderQr() {
    if (!props.value) return;

    try {
        dataUrl.value = await renderQrPngDataUrl({
            value: props.value,
            withLogo: props.withLogo,
            fitCover: props.fitCover,
            downloadLabel: props.downloadLabel,
        });
    } catch {
        dataUrl.value = '';
    }
}

function downloadQr() {
    if (!dataUrl.value) return;
    triggerDataUrlDownload(dataUrl.value, props.downloadFileName || 'qr-galaksi-2027.png');
}

function openZoom() {
    if (!props.zoomable || !dataUrl.value) return;
    showZoomModal.value = true;
}

function handleKeydown(e: KeyboardEvent) {
    if (e.key === 'Escape' && showZoomModal.value) {
        showZoomModal.value = false;
    }
}

onMounted(() => {
    renderQr();
    window.addEventListener('keydown', handleKeydown);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});
watch(() => [props.value, props.withLogo, props.downloadLabel, props.fitCover], renderQr);

defineExpose({
    downloadQr,
});
</script>

<template>
    <div class="inline-flex flex-col items-center gap-2">
        <button
            v-if="dataUrl"
            type="button"
            :disabled="!zoomable"
            @click="openZoom"
            :title="zoomable ? 'Klik untuk perbesar QR agar mudah discan' : undefined"
            :class="[
                'group relative inline-flex flex-col items-center justify-center rounded-2xl bg-white transition',
                fitCover
                    ? 'p-1 shadow-[0_6px_18px_rgba(16,42,35,0.06)] ring-1 ring-[#E2E8E5]'
                    : 'p-2.5 shadow-[0_8px_24px_rgba(16,42,35,0.08)] ring-1 ring-[#E6EAE7]',
                zoomable ? 'cursor-zoom-in hover:shadow-[0_12px_28px_rgba(0,94,80,0.12)] hover:ring-[#007B69]/45' : '',
            ]"
        >
            <img :src="dataUrl" :alt="value" :style="{ width: `${size}px`, height: 'auto' }" class="block rounded-xl" />
            <span
                v-if="caption"
                class="mt-1 select-all pb-0.5 font-mono text-xs font-extrabold tracking-[0.18em] text-[#14201E]"
            >
                {{ caption }}
            </span>
            <span
                v-if="zoomable"
                class="shadow-xs pointer-events-none absolute right-1.5 top-1.5 flex h-6 w-6 items-center justify-center rounded-full bg-white/95 text-[#005E50] opacity-90 ring-1 ring-black/[0.06] transition lg:opacity-0 lg:group-hover:opacity-100"
            >
                <Maximize2 class="h-3 w-3" />
            </span>
        </button>

        <div
            v-else
            :style="{ width: `${size}px`, height: `${size}px` }"
            class="inline-flex items-center justify-center rounded-2xl bg-slate-100 p-2 text-xs text-slate-500 ring-1 ring-[#E6EAE7]"
        >
            Memuat QR...
        </div>

        <button
            v-if="showDownloadButton && downloadFileName && dataUrl"
            type="button"
            @click="downloadQr"
            class="shadow-2xs inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-full bg-white px-3.5 py-1.5 text-[11px] font-extrabold text-[var(--galaksi-soft-text)] ring-1 ring-[#D7E2DE] transition hover:bg-[var(--galaksi-accent)] hover:text-white hover:ring-[var(--galaksi-accent)]"
        >
            <Download class="h-3.5 w-3.5" />
            <span>Unduh QR</span>
        </button>

        <!-- Full-Brightness Scan Popup Modal -->
        <Teleport to="body">
            <div
                v-if="showZoomModal && dataUrl"
                class="backdrop-blur-xs fixed inset-0 z-[100] flex items-end justify-center bg-black/75 p-0 sm:items-center sm:p-4"
                @click.self="showZoomModal = false"
            >
                <div
                    class="relative w-full max-w-sm rounded-t-[28px] bg-white p-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-center shadow-2xl sm:rounded-3xl"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-[#DCE3E0] sm:hidden" />
                    <button
                        type="button"
                        @click="showZoomModal = false"
                        aria-label="Tutup popup QR"
                        class="absolute right-4 top-4 flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-[#F3F5F4] text-[#4D5E5A] transition hover:bg-[#E7ECEA]"
                    >
                        <X class="h-4 w-4" />
                    </button>

                    <div class="text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#9A6E14]">{{ zoomEyebrow }}</div>
                    <h4 class="mt-0.5 text-base font-extrabold text-[#14201E]">
                        {{ zoomTitle || downloadLabel || 'Arahkan ke Scanner' }}
                    </h4>

                    <div class="mt-4 flex justify-center">
                        <img :src="dataUrl" :alt="value" class="w-full max-w-[300px] rounded-2xl border border-[#EFECE4] bg-white" />
                    </div>

                    <p class="mt-3 text-xs leading-relaxed text-[#60706D]">
                        {{ zoomHint }}
                    </p>

                    <div class="mt-4 flex items-center justify-center gap-2.5">
                        <button
                            v-if="downloadFileName"
                            type="button"
                            @click="downloadQr"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-[var(--galaksi-accent)] px-4 py-2 text-xs font-extrabold text-white transition hover:bg-[var(--galaksi-accent-hover)]"
                        >
                            <Download class="h-3.5 w-3.5" />
                            <span>Unduh PNG</span>
                        </button>
                        <button
                            type="button"
                            @click="showZoomModal = false"
                            class="cursor-pointer rounded-full bg-[#F3F5F4] px-4 py-2 text-xs font-bold text-[#3F514E] transition hover:bg-[#E7ECEA]"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
