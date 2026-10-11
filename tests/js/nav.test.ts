import { describe, expect, it } from 'vitest';
import { visibleNavGroups } from '@/navigation/nav';

const labels = (flags: Record<string, boolean>) => visibleNavGroups(flags).flatMap((g) => g.items.map((i) => i.labelKey));

describe('nav deprecations', () => {
    it('shows Order Notes + Wholesale Products until their flags flip', () => {
        expect(labels({})).toEqual(expect.arrayContaining(['nav.orderNotes', 'nav.wholesaleProducts']));
    });

    it('swaps Order Notes for Sale Quotations under sales.quotations', () => {
        const l = labels({ 'sales.quotations': true });
        expect(l).not.toContain('nav.orderNotes');
        expect(l).toContain('nav.items.saleQuotations');
    });

    it('hides Wholesale Products under sales.wholesale_deprecated', () => {
        expect(labels({ 'sales.wholesale_deprecated': true })).not.toContain('nav.wholesaleProducts');
    });
});
