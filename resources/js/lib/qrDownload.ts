import QRCode from 'qrcode';

export interface RenderQrOptions {
    value: string;
    withLogo?: boolean;
    fitCover?: boolean;
    downloadLabel?: string;
}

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

export async function renderQrPngDataUrl(options: RenderQrOptions): Promise<string> {
    const { value, withLogo = true, fitCover = false, downloadLabel = '' } = options;
    if (!value) return '';

    const qrPx = 520;
    const pad = fitCover ? 10 : 40;
    const footerH = downloadLabel ? 54 : 0;
    const canvasW = qrPx + pad * 2;
    const canvasH = qrPx + pad * 2 + footerH;

    const qrCanvas = document.createElement('canvas');
    await QRCode.toCanvas(qrCanvas, value, {
        width: qrPx,
        margin: fitCover ? 1 : 3,
        errorCorrectionLevel: withLogo ? 'H' : 'M',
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
        return qrCanvas.toDataURL('image/png');
    }

    // Solid white background preserves QR quiet zone across all viewers
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, canvasW, canvasH);
    ctx.drawImage(qrCanvas, pad, pad, qrPx, qrPx);

    if (withLogo) {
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

    if (downloadLabel) {
        ctx.fillStyle = '#14201E';
        ctx.font = 'bold 26px ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(downloadLabel, canvasW / 2, pad + qrPx + 24);
    }

    return exportCanvas.toDataURL('image/png');
}

export function triggerDataUrlDownload(dataUrl: string, fileName = 'qr-galaksi-2027.png') {
    if (!dataUrl || typeof window === 'undefined') return;
    try {
        const [header, base64] = dataUrl.split(',');
        const mimeMatch = header.match(/data:([^;]+);base64/i);
        const mime = mimeMatch ? mimeMatch[1] : 'image/png';
        const binary = window.atob(base64);
        const bytes = new Uint8Array(binary.length);
        for (let i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }
        const blob = new Blob([bytes], { type: mime });
        const objectUrl = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = objectUrl;
        link.download = fileName;
        link.rel = 'noopener';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        window.setTimeout(() => URL.revokeObjectURL(objectUrl), 10000);
    } catch {
        const link = document.createElement('a');
        link.href = dataUrl;
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
}

export async function downloadTicketQrPng(options: RenderQrOptions & { fileName: string }): Promise<void> {
    const dataUrl = await renderQrPngDataUrl(options);
    triggerDataUrlDownload(dataUrl, options.fileName);
}
