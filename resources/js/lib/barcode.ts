// Barcode helpers ported from the salepro scanner engine:
// GTIN check digits, UPC-E expansion and "how much do we trust this read" rules.

export function gtinValid(digits: string): boolean {
    // EAN-8 / UPC-A / EAN-13 / GTIN-14: weights 3,1 from the right (check digit excluded)
    const n = digits.length;
    let sum = 0;
    for (let i = 0; i < n - 1; i++) {
        sum += (digits.charCodeAt(n - 2 - i) - 48) * (i % 2 === 0 ? 3 : 1);
    }
    return (10 - (sum % 10)) % 10 === digits.charCodeAt(n - 1) - 48;
}

export function upceToUpca(e: string): string {
    const ns = e.charAt(0);
    const m = e.substring(1, 7);
    const chk = e.charAt(7);
    const last = m.charAt(5);
    let body: string;
    if (last === '0' || last === '1' || last === '2') body = m.substring(0, 2) + last + '0000' + m.substring(2, 5);
    else if (last === '3') body = m.substring(0, 3) + '00000' + m.substring(3, 5);
    else if (last === '4') body = m.substring(0, 4) + '00000' + m.charAt(4);
    else body = m.substring(0, 5) + '0000' + last;
    return ns + body + chk;
}

export type ChecksumState = 'valid' | 'invalid' | 'unknown';

export function checksumState(text: string): ChecksumState {
    if (!/^\d+$/.test(text)) return 'unknown';
    const n = text.length;
    if (n === 12 || n === 13 || n === 14) return gtinValid(text) ? 'valid' : 'invalid';
    if (n === 8) {
        if (gtinValid(text)) return 'valid';
        if ((text[0] === '0' || text[0] === '1') && gtinValid(upceToUpca(text))) return 'valid';
        return 'invalid';
    }
    return 'unknown';
}

export const fmtKey = (f?: string) => String(f ?? '').toLowerCase().replace(/[^a-z0-9]/g, '');
const isGtinFmt = (k: string) => k === 'ean13' || k === 'ean8' || k === 'upca' || k === 'upce';

/** Symbologies with their own checksum / error correction: one read is enough. */
const STRONG = new Set([
    'code128', 'ean13', 'ean8', 'upca', 'upce', 'code93', 'databar', 'databarexpanded', 'rss14', 'rssexpanded',
    'qrcode', 'datamatrix', 'pdf417', 'aztec', 'maxicode', 'microqrcode', 'rmqrcode',
]);
export const isStrongFormat = (fmt?: string) => STRONG.has(fmtKey(fmt));

/** UPC-E → UPC-A, and a leading-zero EAN-13 → UPC-A, matching how products are normally stored. */
export function normalizeCode(text: string, fmt?: string, expandUpcE = true): string {
    text = String(text ?? '').trim();
    if (!expandUpcE) return text;
    const f = fmtKey(fmt);
    if ((f === 'ean13' || f === 'upca') && /^0\d{12}$/.test(text)) return text.substring(1);
    if (f === 'upce') {
        if (/^\d{8}$/.test(text)) return upceToUpca(text);
        if (/^0\d{12}$/.test(text)) return text.substring(1);
    }
    return text;
}

/** False only for a GTIN-type (or unknown-format numeric) read with a wrong check digit. */
export function readOk(text: string, fmt?: string): boolean {
    const k = fmtKey(fmt);
    return !k || isGtinFmt(k) ? checksumState(text) !== 'invalid' : true;
}
