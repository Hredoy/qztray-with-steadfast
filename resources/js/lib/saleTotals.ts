// Client preview twin of app/Services/Sales/SaleTotalsCalculator.php. Keep the algorithm identical;
// both are asserted against tests/fixtures/sale-totals-cases.json. See the PHP docblock for the rules.
export type Discount = { type: 'fixed' | 'percent'; value: number } | null;
export interface TotalsLine { unit_price: number | string; qty: number; discount?: Discount; tax_rate?: number | null }
export interface TotalsInput { lines: TotalsLine[]; order_discount?: Discount; delivery_charge?: number | string }
export interface TaxMode { rate: number; inclusive: boolean }
export interface TotalsLineOut { unit_price: string; qty: number; discount: string; order_discount: string; net: string; tax: string; total: string }
export interface Totals { lines: TotalsLineOut[]; subtotal: string; discount_total: string; tax_total: string; delivery_charge: string; grand_total: string }

const num = (v: unknown): number => {
    const n = typeof v === 'string' && v.trim() !== '' ? Number(v) : v;
    if (typeof n !== 'number' || !Number.isFinite(n) || n < 0) throw new Error('amount must be a number >= 0');
    return n;
};
// Half-up to paisa; the 1e-9 nudge makes 0.005*100 = 0.49999.. land on 1 (same as PHP).
const round = (x: number) => Math.floor(x * 100 + 0.5 + 1e-9);
const cents = (v: unknown) => round(num(v));
const bp = (pct: number) => round(pct);
const halfUp = (n: number, d: number) => Math.floor((2 * n + d) / (2 * d));
const fmt = (c: number) => `${Math.floor(c / 100)}.${String(c % 100).padStart(2, '0')}`;

function discount(d: Discount | undefined, base: number): number {
    if (!d || d.value === undefined || d.value === null) return 0;
    let amount: number;
    if (d.type === 'fixed') amount = cents(d.value);
    else if (d.type === 'percent') amount = halfUp(base * bp(num(d.value)), 10000);
    else throw new Error('discount type must be fixed or percent');
    return Math.min(amount, base);
}

function allocate(total: number, weights: number[]): number[] {
    const w = weights.reduce((a, b) => a + b, 0);
    const res = weights.map(() => 0);
    if (total === 0 || w === 0) return res;
    const rem = weights.map((x, i) => {
        res[i] = Math.floor((total * x) / w);
        return (total * x) % w;
    });
    const left = total - res.reduce((a, b) => a + b, 0);
    [...rem.keys()].sort((a, b) => rem[b] - rem[a] || a - b).slice(0, left).forEach((i) => res[i]++);
    return res;
}

export function saleTotals(input: TotalsInput, tax: TaxMode): Totals {
    if (!input.lines?.length) throw new Error('At least one line is required');
    const delivery = cents(input.delivery_charge ?? 0);

    const lines = input.lines.map((l) => {
        const qty = l.qty;
        if (typeof qty !== 'number' || !Number.isInteger(qty) || qty < 1) throw new Error('qty must be a positive integer');
        const unit = cents(l.unit_price);
        const gross = unit * qty;
        const disc = discount(l.discount, gross);
        const rate = l.tax_rate ?? tax.rate;
        if (typeof rate !== 'number' || !(rate >= 0)) throw new Error('tax rate must be >= 0');
        return { unit, qty, gross, disc, amt: gross - disc, bp: bp(rate) };
    });

    const sum = lines.reduce((a, l) => a + l.amt, 0);
    const orderDisc = discount(input.order_discount, sum);
    const alloc = allocate(orderDisc, lines.map((l) => l.amt));

    const t = { subtotal: 0, discount: orderDisc, tax: 0, total: 0 };
    const out = lines.map((l, i): TotalsLineOut => {
        const amt = l.amt - alloc[i];
        const tax1 = tax.inclusive ? halfUp(amt * l.bp, 10000 + l.bp) : halfUp(amt * l.bp, 10000);
        const net = tax.inclusive ? amt - tax1 : amt;
        const total = net + tax1;
        t.subtotal += l.gross;
        t.discount += l.disc;
        t.tax += tax1;
        t.total += total;
        return { unit_price: fmt(l.unit), qty: l.qty, discount: fmt(l.disc), order_discount: fmt(alloc[i]), net: fmt(net), tax: fmt(tax1), total: fmt(total) };
    });

    return {
        lines: out,
        subtotal: fmt(t.subtotal),
        discount_total: fmt(t.discount),
        tax_total: fmt(t.tax),
        delivery_charge: fmt(delivery),
        grand_total: fmt(t.total + delivery),
    };
}
