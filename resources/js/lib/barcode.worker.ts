// Off-main-thread decoder (zxing-wasm) with the same image variants as the salepro scanner.
// variant 0 = plain frame, 1 = padded + contrast stretch, 2 = + binarise, 3 = rotated 90°,
// 4 = padded + stretch + sharpen, 6 = centre zoom 60%, 7 = upscale, 8 = centre zoom 45% + sharpen.
import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader';

type Msg = { id?: number; warm?: boolean; bitmap?: ImageBitmap; variant?: number };

function pad(src: OffscreenCanvas, frac: number) {
    const px = Math.round(Math.max(src.width, src.height) * frac);
    const c = new OffscreenCanvas(src.width + 2 * px, src.height + 2 * px);
    const x = c.getContext('2d')!;
    x.fillStyle = '#fff';
    x.fillRect(0, 0, c.width, c.height);
    x.drawImage(src, px, px);
    return c;
}

function rot(src: OffscreenCanvas) {
    const c = new OffscreenCanvas(src.height, src.width);
    const x = c.getContext('2d')!;
    x.translate(c.width, 0);
    x.rotate(Math.PI / 2);
    x.drawImage(src, 0, 0);
    return c;
}

function zoom(src: OffscreenCanvas, f: number, long: number) {
    const sw = src.width * f, sh = src.height * f;
    const k = long / Math.max(sw, sh);
    const c = new OffscreenCanvas(Math.round(sw * k), Math.round(sh * k));
    const x = c.getContext('2d')!;
    x.imageSmoothingQuality = 'high';
    x.drawImage(src, (src.width - sw) / 2, (src.height - sh) / 2, sw, sh, 0, 0, c.width, c.height);
    return c;
}

const getId = (c: OffscreenCanvas) => c.getContext('2d')!.getImageData(0, 0, c.width, c.height);

/** Greyscale + 1%/99% contrast stretch, optional Otsu binarisation. */
function stretch(id: ImageData, bin = false) {
    const d = id.data, n = d.length / 4, h = new Uint32Array(256);
    for (let i = 0; i < n; i++) {
        const g = (d[i * 4] * 0.299 + d[i * 4 + 1] * 0.587 + d[i * 4 + 2] * 0.114) | 0;
        d[i * 4] = g;
        h[g]++;
    }
    let lo = 0, hi = 255, a = 0;
    const cut = n * 0.01;
    for (let i = 0; i < 256; i++) { a += h[i]; if (a >= cut) { lo = i; break; } }
    a = 0;
    for (let i = 255; i >= 0; i--) { a += h[i]; if (a >= cut) { hi = i; break; } }
    if (hi <= lo) hi = lo + 1;
    const scale = (v: number) => Math.max(0, Math.min(255, ((v - lo) * 255 / (hi - lo)) | 0));
    let thr = 128;
    if (bin) {
        const h2 = new Uint32Array(256);
        let sum = 0, sB = 0, wB = 0, best = 0;
        for (let i = 0; i < n; i++) h2[scale(d[i * 4])]++;
        for (let t = 0; t < 256; t++) sum += t * h2[t];
        for (let t = 0; t < 256; t++) {
            wB += h2[t];
            if (!wB) continue;
            const wF = n - wB;
            if (!wF) break;
            sB += t * h2[t];
            const mB = sB / wB, mF = (sum - sB) / wF, v = wB * wF * (mB - mF) * (mB - mF);
            if (v > best) { best = v; thr = t; }
        }
    }
    for (let i = 0; i < n; i++) {
        let g = scale(d[i * 4]);
        if (bin) g = g > thr ? 255 : 0;
        d[i * 4] = d[i * 4 + 1] = d[i * 4 + 2] = g;
        d[i * 4 + 3] = 255;
    }
    return id;
}

function sharpen(id: ImageData) {
    const w = id.width, h = id.height, d = id.data, o = new Uint8ClampedArray(d.length);
    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            const i = (y * w + x) * 4;
            if (!x || !y || x === w - 1 || y === h - 1) { o[i] = d[i]; o[i + 3] = 255; continue; }
            const v = 5 * d[i] - d[i - 4] - d[i + 4] - d[i - w * 4] - d[i + w * 4];
            o[i] = o[i + 1] = o[i + 2] = v < 0 ? 0 : v > 255 ? 255 : v;
            o[i + 3] = 255;
        }
    }
    return new ImageData(o, w, h);
}

self.onmessage = async (e: MessageEvent<Msg>) => {
    const m = e.data;
    if (m.warm) {
        try { await prepareZXingModule({ fireImmediately: true }); } catch { /* ignore */ }
        return;
    }
    try {
        const bm = m.bitmap!, v = m.variant ?? 0;
        const c = new OffscreenCanvas(bm.width, bm.height);
        c.getContext('2d')!.drawImage(bm, 0, 0);
        bm.close();
        let id: ImageData;
        if (v === 0) id = getId(c);
        else if (v === 1) id = stretch(getId(pad(c, 0.08)));
        else if (v === 2) id = stretch(getId(pad(c, 0.08)), true);
        else if (v === 3) id = getId(rot(c));
        else if (v === 4) id = sharpen(stretch(getId(pad(c, 0.1))));
        else if (v === 6) id = stretch(getId(zoom(c, 0.6, 2400)));
        else if (v === 7) id = getId(zoom(c, 1, 2800));
        else if (v === 8) id = sharpen(stretch(getId(zoom(c, 0.45, 2400))));
        else id = stretch(getId(rot(pad(c, 0.08))));
        const r = await readBarcodes(id, {
            tryHarder: true, tryRotate: true, tryInvert: true, tryDownscale: true, tryDenoise: v >= 1, maxNumberOfSymbols: 1,
        });
        const hit = r.find((x) => x.isValid !== false && x.text);
        (self as unknown as Worker).postMessage({ id: m.id, res: hit ? { text: hit.text, format: String(hit.format) } : null });
    } catch (err) {
        (self as unknown as Worker).postMessage({ id: m.id, res: null, err: String(err) });
    }
};
