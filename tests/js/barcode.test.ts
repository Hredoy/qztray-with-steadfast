import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import BarcodeInput from '@/components/BarcodeInput.vue';
import ProductSelect from '@/components/ProductSelect.vue';
import { useBarcodeWedge } from '@/composables/useBarcodeWedge';

const get = vi.hoisted(() => vi.fn());
vi.mock('axios', () => ({ default: { get } }));
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k }) }));

const Scanner = defineComponent({ props: ['isOpen', 'continuous'], emits: ['scanned', 'close'], template: '<i class="scanner" />' });
const stubs = { BarcodeScanner: Scanner };

let clock = 0;
beforeEach(() => {
    clock = 1000;
    vi.spyOn(performance, 'now').mockImplementation(() => clock);
    vi.stubGlobal('route', () => '/lookup');
    get.mockReset();
});
afterEach(() => vi.restoreAllMocks());

type Wedge = { onKeydown: (e: KeyboardEvent) => void };
const key = (w: Wedge, k: string, gap: number) => {
    clock += gap;
    w.onKeydown(new KeyboardEvent('keydown', { key: k, cancelable: true }));
};
const type = (w: Wedge, s: string, gap: number) => [...s].forEach((c) => key(w, c, gap));

describe('useBarcodeWedge', () => {
    it('emits exactly once for a fast burst + Enter', () => {
        const on = vi.fn();
        const w = useBarcodeWedge(on);
        type(w, '8901234', 5);
        key(w, 'Enter', 5);
        key(w, 'Enter', 5);
        expect(on).toHaveBeenCalledOnce();
        expect(on).toHaveBeenCalledWith('8901234');
    });

    it('ignores slow human typing', () => {
        const on = vi.fn();
        const w = useBarcodeWedge(on);
        type(w, '8901234', 200);
        key(w, 'Enter', 200);
        expect(on).not.toHaveBeenCalled();
    });
});

describe('BarcodeInput', () => {
    it('emits enter with the typed value and updates v-model', async () => {
        const w = mount(BarcodeInput, { props: { modelValue: '' }, global: { stubs } });
        await w.find('input').setValue('123');
        await w.find('input').trigger('keydown.enter');
        expect(w.emitted('enter')![0]).toEqual(['123']);
        expect(w.emitted('update:modelValue')![0]).toEqual(['123']);
    });

    it('scanner result sets the model and emits scanned', () => {
        const w = mount(BarcodeInput, { props: { modelValue: '' }, global: { stubs } });
        w.findComponent(Scanner).vm.$emit('scanned', '999');
        expect(w.emitted('scanned')![0]).toEqual(['999']);
        expect(w.emitted('update:modelValue')!.at(-1)).toEqual(['999']);
    });

    it('generate button fetches a code of the requested type; hidden without the prop', async () => {
        const plain = mount(BarcodeInput, { props: { modelValue: '' }, global: { stubs } });
        expect(plain.find('[data-generate]').exists()).toBe(false);

        get.mockResolvedValueOnce({ data: { code: '2000000000017' } });
        const w = mount(BarcodeInput, { props: { modelValue: '', generate: 'ean13' }, global: { stubs } });
        await w.find('[data-generate]').trigger('click');
        await flushPromises();
        expect(get).toHaveBeenCalledWith('/lookup', { params: { type: 'ean13' } });
        expect(w.emitted('update:modelValue')!.at(-1)).toEqual(['2000000000017']);
    });
});

describe('ProductSelect continuous scan', () => {
    const v = (id: number) => ({ variant_id: id, product_id: 1, name: 'P' + id, in_stock: true, available: 5, price: 1, last_cost: 1 });

    it('each scan looks up and emits select', async () => {
        get.mockResolvedValueOnce({ data: [v(1)] }).mockResolvedValueOnce({ data: [v(2)] });
        const w = mount(ProductSelect, { props: { continuousScan: true }, global: { stubs } });
        const scanner = w.findComponent(Scanner);
        scanner.vm.$emit('scanned', 'AAA111');
        await flushPromises();
        scanner.vm.$emit('scanned', 'BBB222');
        await flushPromises();
        expect(get).toHaveBeenNthCalledWith(1, '/lookup', { params: { code: 'AAA111' } });
        expect(w.emitted('select')!.map((e) => (e[0] as { variant_id: number }).variant_id)).toEqual([1, 2]);
    });

    it('emits notFound when lookup is empty', async () => {
        get.mockResolvedValueOnce({ data: [] });
        const w = mount(ProductSelect, { props: { continuousScan: true }, global: { stubs } });
        w.findComponent(Scanner).vm.$emit('scanned', 'ZZZ');
        await flushPromises();
        expect(w.emitted('notFound')![0]).toEqual(['ZZZ']);
        expect(w.emitted('select')).toBeUndefined();
    });
});
