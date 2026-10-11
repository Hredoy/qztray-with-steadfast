import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { saleTotals } from '@/lib/saleTotals';

const cases = JSON.parse(readFileSync('tests/fixtures/sale-totals-cases.json', 'utf8'));

describe('saleTotals (parity with SaleTotalsCalculator.php)', () => {
    it.each(cases)('$name', (c: any) => {
        const input = { lines: c.lines, order_discount: c.order_discount ?? null, delivery_charge: c.delivery_charge ?? 0 };
        if (c.error) return expect(() => saleTotals(input, c.tax)).toThrow();
        const r: any = saleTotals(input, c.tax);
        const { lines, ...totals } = c.expect;
        expect(r).toMatchObject(totals);
        lines.forEach((l: any, i: number) => expect(r.lines[i]).toMatchObject(l));
    });

    it('grand total reconciles over seeded random cases', () => {
        let s = 44;
        const rnd = (a: number, b: number) => { s = (s * 1664525 + 1013904223) % 4294967296; return a + (s % (b - a + 1)); };
        for (let i = 0; i < 500; i++) {
            const inclusive = rnd(0, 1) === 1;
            const lines = Array.from({ length: rnd(1, 5) }, () => ({
                unit_price: rnd(1, 5000) / 100, qty: rnd(1, 9),
                ...(rnd(0, 2) === 0 ? { discount: { type: 'percent' as const, value: rnd(0, 1000) / 10 } } : {}),
            }));
            const r = saleTotals({ lines, order_discount: rnd(0, 1) ? { type: 'fixed', value: rnd(0, 5000) / 100 } : null, delivery_charge: rnd(0, 100) }, { rate: rnd(0, 3) * 5, inclusive });
            const sum = r.lines.reduce((a, l) => a + Number(l.total), 0) + Number(r.delivery_charge);
            expect(Math.abs(sum - Number(r.grand_total))).toBeLessThan(0.001);
            const exp = Number(r.subtotal) - Number(r.discount_total) + (inclusive ? 0 : Number(r.tax_total)) + Number(r.delivery_charge);
            expect(Math.abs(exp - Number(r.grand_total))).toBeLessThan(0.001);
        }
    });
});
