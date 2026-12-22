<script setup lang="ts">
import { Download, Maximize2, X } from 'lucide-vue-next';
import QRCode from 'qrcode';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface Props {
    value: string;
    size?: number;
    withLogo?: boolean;
    zoomable?: boolean;
    fitCover?: boolean;
    downloadFileName?: string;
    downloadLabel?: string;
    zoomEyebrow?: string;
    zoomTitle?: string;
    zoomHint?: string;
}

const props = withDefaults(defineProps<Props>(), {
    size: 200,
    withLogo: true,
    zoomable: true,
    fitCover: false,
    downloadFileName: '',
    downloadLabel: '',
    zoomEyebrow: 'Mode Scan Gate',
    zoomTitle: '',
    zoomHint: 'Naikkan kecerahan layar HP Anda agar pemindaian di gerbang masuk berjalan cepat.',
});

const dataUrl = ref<string>('');
const showZoomModal = ref(false);

function drawRoundedRectPath(ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h - r);
    ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    ctx.lineTo(x + r, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
}

function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = (err) => reject(err);
        img.src = src;
    });
}

async function renderQr() {
    if (!props.value) return;

    try {
        const qrPx = 520;
        const pad = props.fitCover ? 10 : 40;
        const footerH = props.downloadLabel ? 54 : 0;
        const canvasW = qrPx + pad * 2;
        const canvasH = qrPx + pad * 2 + footerH;

        const qrCanvas = document.createElement('canvas');
        await QRCode.toCanvas(qrCanvas, props.value, {
            width: qrPx,
            margin: props.fitCover ? 1 : 3,
            errorCorrectionLevel: props.withLogo ? 'H' : 'M',
            color: {
                dark: '#0A241E',
                light: '#FFFFFF',
            },
        });

        const exportCanvas = document.createElement('canvas');
        exportCanvas.width = canvasW;
        exportCanvas.height = canvasH;
        const ctx = exportCanvas.getContext('2d');
        if (!ctx) {
            dataUrl.value = qrCanvas.toDataURL('image/png');
            return;
        }

        // Solid white background preserves QR quiet zone across all viewers
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, canvasW, canvasH);
        ctx.drawImage(qrCanvas, pad, pad, qrPx, qrPx);

        if (props.withLogo) {
            try {
                const logoImg = await loadImage('/images/logo-galaksi.webp');
                const badgeSize = Math.round(qrPx * 0.215);
                const badgeX = (canvasW - badgeSize) / 2;
                const badgeY = pad + (qrPx - badgeSize) / 2;
                const logoPad = 12;

                ctx.save();
                drawRoundedRectPath(ctx, badgeX, badgeY, badgeSize, badgeSize, 20);
                ctx.fillStyle = '#FFFFFF';
                ctx.fill();
                ctx.lineWidth = 3;
                ctx.strokeStyle = '#E7E2D4';
                ctx.stroke();
                ctx.restore();

                ctx.drawImage(logoImg, badgeX + logoPad, badgeY + logoPad, badgeSize - logoPad * 2, badgeSize - logoPad * 2);
            } catch {
                // Keep plain high-contrast QR if logo asset fails to load
            }
        }

        if (props.downloadLabel) {
            ctx.fillStyle = '#14201E';
            ctx.font = 'bold 26px ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(props.downloadLabel, canvasW / 2, pad + qrPx + 24);
        }

        dataUrl.value = exportCanvas.toDataURL('image/png');
    } catch {
        dataUrl.value = '';
    }
}

function downloadQr() {
    if (!dataUrl.value) return;
    const link = document.createElement('a');
    link.href = dataUrl.value;
    link.download = props.downloadFileName || 'qr-galaksi-2027.png';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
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
                'group relative inline-flex items-center justify-center rounded-2xl bg-white transition',
                fitCover
                    ? 'p-1 shadow-[0_6px_18px_rgba(16,42,35,0.06)] ring-1 ring-[#E2E8E5]'
                    : 'p-2.5 shadow-[0_8px_24px_rgba(16,42,35,0.08)] ring-1 ring-[#E6EAE7]',
                zoomable ? 'cursor-zoom-in hover:shadow-[0_12px_28px_rgba(0,94,80,0.12)] hover:ring-[#007B69]/45' : '',
            ]"
        >
            <img :src="dataUrl" :alt="value" :style="{ width: `${size}px`, height: 'auto' }" class="block rounded-xl" />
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
            v-if="downloadFileName && dataUrl"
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
