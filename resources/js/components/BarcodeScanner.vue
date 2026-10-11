<script setup lang="ts">
/**
 * Camera barcode scanner (engine ported from the salepro project).
 *
 * Decode pipeline: native BarcodeDetector first, zxing-wasm in a Web Worker as fallback with progressively
 * heavier image variants after misses. GTIN check digits are verified, UPC-E is expanded to UPC-A and weak
 * symbologies (Code 39, Codabar, ITF) need the same value twice. Torch, zoom, tap-to-focus, camera switch.
 *
 * <BarcodeScanner :is-open="open" @scanned="onScan" @close="open = false" />            single scan, closes itself
 * <BarcodeScanner :is-open="open" continuous @scanned="addByCode" @close="open = false" /> stays open (POS style)
 */
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { checksumState, fmtKey, isStrongFormat, normalizeCode, readOk } from '@/lib/barcode';
import BarcodeWorker from '@/lib/barcode.worker?worker';

const props = withDefaults(defineProps<{
    isOpen: boolean;
    title?: string;
    /** Keep the camera open after a scan, with counter + flash + toast. */
    continuous?: boolean;
    /** false = keep open after a scan without the counter. Ignored when continuous. */
    closeOnScan?: boolean;
    /** Continuous: ignore the same code while it stays in view / within this many ms. */
    duplicateMs?: number;
    beep?: boolean;
    expandUpcE?: boolean;
}>(), { title: 'Scan Barcode', continuous: false, closeOnScan: true, duplicateMs: 1500, beep: true, expandUpcE: true });

export interface ScanMeta { format: string; count: number }

const emit = defineEmits<{
    scanned: [value: string, meta: ScanMeta];
    close: [];
}>();

const videoRef = ref<HTMLVideoElement | null>(null);
const error = ref('');
const status = ref('');
const lastRead = ref('');
const scanning = ref(false);
const devices = ref<MediaDeviceInfo[]>([]);
const activeId = ref<string | undefined>();
const count = ref(0);
const lastCode = ref('');
const flash = ref(false);
const torchSupported = ref(false);
const torchOn = ref(false);
const zoom = ref({ supported: false, min: 1, max: 1, step: 0.1, value: 1 });

const keepOpen = computed(() => props.continuous || !props.closeOnScan);

let stream: MediaStream | null = null;
let startToken = 0;
let running = false;
let accepted = false;
let loopHandle: number | null = null;
let loopBusy = false;
let loopMisses = 0;
let loopLastStart = 0;
let plainCount = 0;
let sizeIdx = 0;
let emaMs = 0;
let goodStreak = 0;
let lastAccepted: { value: string; at: number; seen: number } | null = null;
let candidate: { value: string; at: number; hits: number } | null = null;
let refocusTimer: ReturnType<typeof setTimeout> | null = null;
let audioCtx: AudioContext | null = null;
let worker: Worker | null = null;
let workerFailed = false;
let workerSeq = 0;
const pending = new Map<number, (r: { text: string; format: string } | null) => void>();
let detectorPromise: Promise<any> | null = null;

const LOOP_INTERVAL_MS = 100;
const SIZES = [1920, 1600, 1280];
// after the first misses: cycle heavier variants with plain frames in between
const VARIANTS = [6, 0, 7, 0, 1, 0, 2, 0, 3, 0, 4, 0, 8, 0, 5, 0];

/* ── decoders ────────────────────────────────────────── */

function getDetector(): Promise<any> {
    const BD = (window as any).BarcodeDetector;
    if (!BD) return Promise.resolve(null);
    detectorPromise ??= Promise.resolve()
        .then(() => BD.getSupportedFormats?.())
        .then((f: string[] | undefined) => (f?.length ? new BD({ formats: f }) : new BD()))
        .catch(() => null);
    return detectorPromise;
}

async function nativeRead(source: ImageBitmap): Promise<{ text: string; format: string } | null> {
    try {
        const d = await getDetector();
        const res: any[] = d ? await d.detect(source) : [];
        for (const r of res) {
            const t = normalizeCode(r.rawValue, r.format, props.expandUpcE);
            if (t && readOk(t, r.format)) return { text: t, format: r.format };
        }
    } catch { /* fall through to wasm */ }
    return null;
}

function getWorker(): Worker | null {
    if (worker || workerFailed) return worker;
    try {
        if (!window.OffscreenCanvas || !window.createImageBitmap) throw new Error('no worker support');
        worker = new BarcodeWorker();
        worker.onmessage = (e) => {
            const cb = pending.get(e.data.id);
            pending.delete(e.data.id);
            cb?.(e.data.res);
        };
        worker.onerror = () => {
            workerFailed = true;
            worker?.terminate();
            worker = null;
            flushPending();
        };
        worker.postMessage({ warm: true });
    } catch {
        workerFailed = true;
        worker = null;
    }
    return worker;
}

function flushPending() {
    pending.forEach((cb) => cb(null));
    pending.clear();
}

function killWorker() {
    worker?.terminate();
    worker = null;
    flushPending();
}

function workerRead(bitmap: ImageBitmap, variant: number): Promise<{ text: string; format: string } | null> {
    const w = getWorker();
    if (!w) { bitmap.close(); return Promise.resolve(null); }
    return new Promise((resolve) => {
        const id = ++workerSeq;
        pending.set(id, resolve);
        try { w.postMessage({ id, bitmap, variant }, [bitmap]); }
        catch { pending.delete(id); resolve(null); }
    });
}

/* ── frame loop ──────────────────────────────────────── */

function adaptSize(ms: number) {
    emaMs = emaMs ? emaMs * 0.7 + ms * 0.3 : ms;
    if (emaMs > 200 && sizeIdx < SIZES.length - 1) { sizeIdx++; emaMs = 0; goodStreak = 0; }
    else if (emaMs < 50) { if (++goodStreak > 30 && sizeIdx > 0) { sizeIdx--; goodStreak = 0; emaMs = 0; } }
    else goodStreak = 0;
}

const pickVariant = () => (loopMisses < 3 ? 0 : VARIANTS[Math.floor((loopMisses - 3) / 2) % VARIANTS.length]);

function scheduleFrame() {
    const v = videoRef.value;
    if (!running || !v) return;
    loopHandle = v.requestVideoFrameCallback ? v.requestVideoFrameCallback(onFrame) : requestAnimationFrame(onFrame);
}

function stopFrameLoop() {
    running = false;
    const v = videoRef.value;
    try {
        if (loopHandle != null) {
            if (v?.cancelVideoFrameCallback) v.cancelVideoFrameCallback(loopHandle);
            else cancelAnimationFrame(loopHandle);
        }
    } catch { /* ignore */ }
    loopHandle = null;
    loopBusy = false;
}

function onFrame() {
    loopHandle = null;
    const v = videoRef.value;
    if (!running || !v) return;
    const now = performance.now();
    if (loopBusy || accepted || document.hidden || now - loopLastStart < LOOP_INTERVAL_MS || !v.videoWidth || v.readyState < 2) {
        return scheduleFrame();
    }
    loopBusy = true;
    loopLastStart = now;
    const variant = pickVariant();
    // regularly probe at full resolution so tiny codes are never starved
    const longSide = variant !== 0 || ++plainCount % 3 === 0 ? SIZES[0] : SIZES[sizeIdx];
    const k = Math.min(1, longSide / Math.max(v.videoWidth, v.videoHeight));
    const opts = { resizeWidth: Math.max(1, Math.round(v.videoWidth * k)), resizeHeight: Math.max(1, Math.round(v.videoHeight * k)), resizeQuality: 'low' as const };

    createImageBitmap(v, opts)
        .catch(() => createImageBitmap(v))
        .then(async (bm) => {
            const first = variant === 0 ? await nativeRead(bm) : null;
            if (first) { bm.close(); return first; }
            return workerRead(bm, variant);
        })
        .then((r) => {
            if (variant === 0) adaptSize(performance.now() - now);
            if (r?.text) {
                const t = normalizeCode(r.text, r.format, props.expandUpcE);
                if (readOk(t, r.format)) { loopMisses = 0; onLiveDecode(t, r.format); }
                else loopMisses++;
            } else loopMisses++;
        })
        .catch(() => { loopMisses++; })
        .then(() => { loopBusy = false; scheduleFrame(); });
}

/* ── accepting reads ─────────────────────────────────── */

function feedback() {
    try { navigator.vibrate?.(120); } catch { /* ignore */ }
    try {
        const AC = window.AudioContext || (window as any).webkitAudioContext;
        if (!AC) return;
        audioCtx ??= new AC();
        const o = audioCtx.createOscillator(), g = audioCtx.createGain();
        o.type = 'square';
        o.frequency.value = 1100;
        g.gain.value = 0.08;
        o.connect(g);
        g.connect(audioCtx.destination);
        o.start();
        o.stop(audioCtx.currentTime + 0.12);
    } catch { /* ignore */ }
}

function acceptValue(text: string, fmt: string) {
    if (accepted) return;
    const now = Date.now();
    lastAccepted = { value: text, at: now, seen: now };
    candidate = null;
    count.value++;
    lastCode.value = text;
    if (props.beep) feedback();
    const meta: ScanMeta = { format: fmt, count: count.value };
    if (keepOpen.value) {
        if (props.continuous) {
            flash.value = false;
            nextTick(() => { flash.value = true; setTimeout(() => (flash.value = false), 450); });
            status.value = `Scanned ${text}`;
        }
        emit('scanned', text, meta);
        return;
    }
    accepted = true;
    stop();
    emit('scanned', text, meta);
    emit('close');
}

/** Live-camera filter: GTIN check digit, de-dupe, weak symbologies must repeat. */
function onLiveDecode(text: string, fmt: string) {
    if (accepted) return;
    const k = fmtKey(fmt), now = Date.now();
    lastRead.value = `Last read: ${text}${fmt ? `  [${fmt}]` : ''}`;
    const dupMs = keepOpen.value ? props.duplicateMs : 3000;
    if (lastAccepted && text === lastAccepted.value && now - (keepOpen.value ? lastAccepted.seen : lastAccepted.at) < dupMs) {
        lastAccepted.seen = now; // still in view: extend suppression window
        return;
    }
    if (!readOk(text, fmt)) return;
    if (isStrongFormat(fmt) || (!k && checksumState(text) === 'valid')) return acceptValue(text, fmt);
    if (candidate && text === candidate.value && now - candidate.at <= 4000) candidate.hits++;
    else candidate = { value: text, at: now, hits: 1 };
    candidate.at = now;
    if (candidate.hits >= 2) acceptValue(text, fmt);
    else status.value = 'Reading… hold steady';
}

/* ── camera ──────────────────────────────────────────── */

const getTrack = () => stream?.getVideoTracks()[0] ?? null;
const caps = (): any => { try { return (getTrack() as any)?.getCapabilities?.() ?? {}; } catch { return {}; } };
const applyAdvanced = (o: Record<string, unknown>) =>
    getTrack()?.applyConstraints({ advanced: [o] } as MediaTrackConstraints) ?? Promise.reject(new Error('no track'));

function setupCameraControls() {
    const c = caps();
    if (!c.focusMode || c.focusMode.includes('continuous')) applyAdvanced({ focusMode: 'continuous' }).catch(() => {});
    if (c.zoom && typeof c.zoom.max === 'number' && c.zoom.max > c.zoom.min) {
        zoom.value = { supported: true, min: c.zoom.min, max: c.zoom.max, step: c.zoom.step || 0.1, value: c.zoom.min };
        applyAdvanced({ zoom: c.zoom.min }).catch(() => {});
    } else zoom.value.supported = false;
    torchSupported.value = !!c.torch;
    torchOn.value = false;
}

function onZoom(e: Event) {
    const v = parseFloat((e.target as HTMLInputElement).value);
    zoom.value.value = v;
    applyAdvanced({ zoom: v }).catch(() => {});
}

function toggleTorch() {
    const next = !torchOn.value;
    applyAdvanced({ torch: next }).then(() => (torchOn.value = next)).catch(() => {});
}

function tapRefocus(ev: MouseEvent) {
    const modes: string[] = caps().focusMode ?? [];
    const o: Record<string, unknown> = {
        focusMode: modes.includes('single-shot') ? 'single-shot' : modes.includes('manual') ? 'manual' : 'continuous',
    };
    try {
        const r = (ev.currentTarget as HTMLElement).getBoundingClientRect();
        o.pointsOfInterest = [{ x: Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width)), y: Math.min(1, Math.max(0, (ev.clientY - r.top) / r.height)) }];
    } catch { /* ignore */ }
    status.value = 'Refocusing…';
    applyAdvanced(o).catch(() => applyAdvanced({ focusMode: o.focusMode })).catch(() => {});
    if (refocusTimer) clearTimeout(refocusTimer);
    refocusTimer = setTimeout(() => { applyAdvanced({ focusMode: 'continuous' }).catch(() => {}); status.value = ''; }, 1200);
}

function friendlyError(err: any): string {
    const s = err?.name ? `${err.name} ${err.message ?? ''}` : String(err);
    if (!window.isSecureContext && !['localhost', '127.0.0.1'].includes(location.hostname)) {
        return 'Camera needs a secure connection. Open this page over HTTPS (or localhost) to use the scanner.';
    }
    if (/NotAllowed|Permission|denied/i.test(s)) return 'Camera permission denied. Allow camera access for this site and try again.';
    if (/NotFound|DevicesNotFound|no camera/i.test(s)) return 'No camera found on this device.';
    if (/NotReadable|TrackStart|in use/i.test(s)) return 'Camera is busy or unavailable (another app may be using it).';
    return `Unable to start scanner: ${s}`;
}

function release() {
    stream?.getTracks().forEach((t) => t.stop());
    stream = null;
    const v = videoRef.value;
    if (v) { try { v.pause(); v.srcObject = null; } catch { /* ignore */ } }
}

async function start(deviceId?: string) {
    error.value = '';
    status.value = 'Starting camera…';
    accepted = false;
    candidate = null;
    const token = ++startToken;
    if (!navigator.mediaDevices?.getUserMedia) {
        error.value = friendlyError('NotAllowedError insecure context or unsupported browser');
        return;
    }
    stopFrameLoop();
    release();
    // Full HD @ up to 60fps, falling back to 720p, then to bare constraints
    const attempts: ({ w: number; h: number } | null)[] = [{ w: 1920, h: 1080 }, { w: 1280, h: 720 }, null];
    for (let i = 0; i < attempts.length; i++) {
        const a = attempts[i];
        const video: MediaTrackConstraints = a
            ? { width: { ideal: a.w }, height: { ideal: a.h }, frameRate: { ideal: 60, max: 60 }, ...(deviceId ? { deviceId: { exact: deviceId } } : { facingMode: { ideal: 'environment' } }) }
            : deviceId ? { deviceId: { exact: deviceId } } : { facingMode: 'environment' };
        try {
            const s = await navigator.mediaDevices.getUserMedia({ video, audio: false });
            if (token !== startToken) { s.getTracks().forEach((t) => t.stop()); return; }
            stream = s;
            const v = videoRef.value;
            if (!v) { release(); return; }
            v.srcObject = s;
            await v.play().catch(() => {});
            if (token !== startToken) return;
            running = true;
            loopMisses = 0; sizeIdx = 0; emaMs = 0; goodStreak = 0;
            scanning.value = true;
            status.value = 'Hold the barcode 15–25 cm away. Tap the image to refocus.';
            setupCameraControls();
            await listCameras();
            getWorker();
            scheduleFrame();
            return;
        } catch (err: any) {
            const s2 = String(err?.name || err?.message || err);
            if (i + 1 < attempts.length && !/NotAllowed|Permission|denied|NotFound/i.test(s2) && token === startToken) continue;
            if (token === startToken) { error.value = friendlyError(err); status.value = ''; }
            return;
        }
    }
}

async function listCameras() {
    try {
        const all = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput');
        devices.value = all;
        activeId.value = (getTrack()?.getSettings().deviceId as string | undefined) ?? activeId.value;
    } catch {
        devices.value = [];
    }
}

async function switchCamera(deviceId: string) {
    activeId.value = deviceId;
    await start(deviceId);
}

function stop() {
    startToken++;
    stopFrameLoop();
    killWorker();
    if (refocusTimer) clearTimeout(refocusTimer);
    release();
    scanning.value = false;
    torchSupported.value = false;
    zoom.value.supported = false;
}

function close() {
    stop();
    emit('close');
}

watch(() => props.isOpen, async (val) => {
    if (val) {
        count.value = 0;
        lastCode.value = '';
        lastRead.value = '';
        lastAccepted = null;
        activeId.value = undefined;
        await nextTick(); // <video> must be in the DOM
        start();
    } else stop();
});

onUnmounted(stop);
</script>

<template>
    <Teleport to="body">
        <div
            v-if="isOpen"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/70 sm:items-center"
            @click.self="close"
        >
            <div class="flex max-h-dvh w-full max-w-md flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl dark:bg-gray-900 sm:rounded-2xl">

                <!-- Header -->
                <div class="flex items-center justify-between border-b px-4 py-3 dark:border-gray-700">
                    <div class="flex items-center gap-2">
                        <svg class="h-5 w-5 text-gray-600 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                d="M7 8v8M10 8v8M13 8v5M16 8v8M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/>
                        </svg>
                        <span class="text-sm font-medium">{{ title }}</span>
                    </div>
                    <button class="rounded-full p-2 hover:bg-gray-100 dark:hover:bg-gray-800" aria-label="Close" @click="close">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <!-- Viewfinder -->
                <div class="relative aspect-[4/3] min-h-0 bg-black" @click="tapRefocus">
                    <video ref="videoRef" class="h-full w-full object-cover" autoplay muted playsinline />

                    <!-- Wide, short aim frame (linear codes are wide) -->
                    <div v-if="scanning" class="pointer-events-none absolute left-1/2 top-1/2 h-[32%] w-[88%] -translate-x-1/2 -translate-y-1/2 rounded-md shadow-[0_0_0_100vmax_rgba(0,0,0,0.35)]">
                        <span class="absolute left-0 top-0 h-6 w-6 rounded-tl border-l-4 border-t-4 border-green-400"/>
                        <span class="absolute right-0 top-0 h-6 w-6 rounded-tr border-r-4 border-t-4 border-green-400"/>
                        <span class="absolute bottom-0 left-0 h-6 w-6 rounded-bl border-b-4 border-l-4 border-green-400"/>
                        <span class="absolute bottom-0 right-0 h-6 w-6 rounded-br border-b-4 border-r-4 border-green-400"/>
                        <div class="animate-scan absolute left-[6%] right-[6%] top-1/2 h-0.5 bg-red-500/80"/>
                    </div>

                    <!-- Success flash (continuous) -->
                    <div v-if="flash" class="pointer-events-none absolute inset-0 animate-flash bg-green-400/45"/>
                </div>

                <!-- Controls -->
                <div class="space-y-2 overflow-y-auto px-4 py-3 text-sm">
                    <p v-if="error" class="rounded-md bg-red-600 px-3 py-2 text-white">{{ error }}</p>
                    <p v-else class="min-h-5 text-center text-gray-600 dark:text-gray-300">{{ status || 'Starting camera…' }}</p>
                    <p v-if="lastRead" class="truncate text-center font-mono text-xs text-gray-500">{{ lastRead }}</p>
                    <p v-if="continuous" class="text-center font-semibold text-green-700 dark:text-green-400">
                        Scanned: {{ count }}<span v-if="lastCode"> &nbsp;|&nbsp; Last: {{ lastCode }}</span>
                    </p>

                    <div v-if="zoom.supported" class="flex items-center gap-3">
                        <span class="text-xs text-gray-500">Zoom</span>
                        <input type="range" class="h-8 flex-1" :min="zoom.min" :max="zoom.max" :step="zoom.step" :value="zoom.value" @input="onZoom">
                        <span class="w-10 text-right text-xs tabular-nums">{{ zoom.value.toFixed(1) }}x</span>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button v-if="torchSupported" type="button"
                            class="min-h-11 flex-1 rounded-lg border px-3 text-sm font-medium"
                            :class="torchOn ? 'border-yellow-400 bg-yellow-400 text-black' : 'border-gray-300 dark:border-gray-600'"
                            @click="toggleTorch">
                            Flash {{ torchOn ? 'on' : 'off' }}
                        </button>
                        <select v-if="devices.length > 1" :value="activeId"
                            class="min-h-11 flex-1 rounded-lg border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-600"
                            @change="switchCamera(($event.target as HTMLSelectElement).value)">
                            <option v-for="(d, i) in devices" :key="d.deviceId" :value="d.deviceId" class="text-black">
                                {{ d.label || `Camera ${i + 1}` }}
                            </option>
                        </select>
                        <button v-if="continuous" type="button"
                            class="min-h-11 flex-1 rounded-lg bg-green-600 px-3 text-sm font-semibold text-white"
                            @click="close">
                            Done ({{ count }})
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
@keyframes scan {
    0%, 100% { transform: translateY(-22px); opacity: 0.5; }
    50%      { transform: translateY(22px);  opacity: 1;   }
}
.animate-scan { animation: scan 1.8s ease-in-out infinite; }
@keyframes flash { from { opacity: 1; } to { opacity: 0; } }
.animate-flash { animation: flash 0.45s ease-out forwards; }
@media (prefers-reduced-motion: reduce) {
    .animate-scan { animation: none; }
    .animate-flash { animation: none; opacity: 0.6; }
}
</style>
