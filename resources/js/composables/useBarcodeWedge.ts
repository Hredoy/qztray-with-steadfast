// USB/BT scanners type fast (< maxGapMs between keys) and end with Enter; humans don't.
export function useBarcodeWedge(onCode: (c: string) => void, opts = { maxGapMs: 35, minLen: 6 }) {
    let buf = '';
    let last = 0;

    function onKeydown(e: KeyboardEvent) {
        const now = performance.now();
        if (e.key === 'Enter') {
            if (buf.length >= opts.minLen) {
                e.preventDefault();
                onCode(buf);
            }
            buf = '';
            return;
        }
        if (e.key.length !== 1) return;
        buf = now - last > opts.maxGapMs ? e.key : buf + e.key;
        last = now;
    }

    return { onKeydown };
}
