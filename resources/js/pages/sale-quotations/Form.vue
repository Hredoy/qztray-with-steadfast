<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import ProductSelect, { type LookupVariant } from '@/components/ProductSelect.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { saleTotals, type Totals } from '@/lib/saleTotals';

interface Line {
    product_variant_id: number | null; name: string; sku: string | null; qty: number; unit_price: number | string;
    discount: number | string; discount_type: 'fixed' | 'percent'; tax_rate: number | string | null;
}
const props = defineProps<{
    quotation: Record<string, any> | null;
    customers: { id: number; name: string; phone: string; address: string | null }[];
    sale: { tax: { rate: number; inclusive: boolean }; canEditPrice: boolean };
}>();
const { t } = useI18n();
const q = props.quotation;

const form = useForm({
    customer_id: (q?.customer_id ?? null) as number | null,
    name: q?.name ?? '', phone: q?.phone ?? '', address: q?.address ?? '',
    valid_until: q?.valid_until ?? '', notes: q?.notes ?? '',
    order_discount: q?.order_discount ?? 0, order_discount_type: (q?.order_discount_type ?? 'fixed') as 'fixed' | 'percent',
    delivery_charge: q?.delivery_charge ?? 0,
    items: (q?.items ?? []).map((i: any): Line => ({ ...i, tax_rate: i.tax_rate ?? '' })) as Line[],
});

function pickCustomer() {
    const c = props.customers.find((x) => x.id === form.customer_id);
    if (!c) return;
    form.name = c.name;
    form.phone = c.phone;
    form.address = c.address ?? form.address;
}

function addVariant(v: LookupVariant) {
    const existing = form.items.find((l) => l.product_variant_id === v.variant_id);
    if (existing) existing.qty = Number(existing.qty) + 1;
    else form.items.push({ product_variant_id: v.variant_id, name: [v.name, v.variant_name].filter(Boolean).join(' '), sku: v.sku, qty: 1, unit_price: v.price, discount: '', discount_type: 'fixed', tax_rate: '' });
}

const money = (n: number | string) => `৳${Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const totals = computed<Totals | null>(() => {
    if (!form.items.length) return null;
    try {
        return saleTotals({
            lines: form.items.map((l) => ({
                unit_price: Number(l.unit_price) || 0, qty: Number(l.qty),
                discount: Number(l.discount) > 0 ? { type: l.discount_type, value: Number(l.discount) } : null,
                tax_rate: l.tax_rate === '' || l.tax_rate === null ? null : Number(l.tax_rate),
            })),
            order_discount: Number(form.order_discount) > 0 ? { type: form.order_discount_type, value: Number(form.order_discount) } : null,
            delivery_charge: Number(form.delivery_charge) || 0,
        }, props.sale.tax);
    } catch {
        return null;
    }
});

function submit() {
    form.transform((d) => ({
        ...d, valid_until: d.valid_until || null, notes: d.notes || null,
        items: d.items.map((l) => ({ ...l, discount: l.discount === '' ? 0 : l.discount, tax_rate: l.tax_rate === '' ? null : l.tax_rate })),
    }));
    if (q) form.put(route('sale-quotations.update', q.id));
    else form.post(route('sale-quotations.store'));
}
const inp = 'bg-background h-9 rounded-md border px-2 text-sm';
const err = (k: string) => (form.errors as Record<string, string>)[k];
</script>

<template>
    <Head :title="q ? t('saleQuotations.edit') : t('saleQuotations.new')" />
    <AppLayout>
        <form class="flex flex-1 flex-col gap-4 p-4" @submit.prevent="submit">
            <PageHeader :title="q ? t('saleQuotations.edit') : t('saleQuotations.new')" />
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="grid gap-1 text-sm sm:col-span-3">{{ t('saleQuotations.customer') }}
                    <select v-model="form.customer_id" :class="inp" @change="pickCustomer">
                        <option :value="null">{{ t('saleQuotations.walkIn') }}</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }} · {{ c.phone }}</option>
                    </select>
                </label>
                <label class="grid gap-1 text-sm">{{ t('saleQuotations.name') }}<input v-model="form.name" type="text" :class="inp" required /><span class="text-destructive text-xs">{{ form.errors.name }}</span></label>
                <label class="grid gap-1 text-sm">{{ t('saleQuotations.phone') }}<input v-model="form.phone" type="text" :class="inp" required /><span class="text-destructive text-xs">{{ form.errors.phone }}</span></label>
                <label class="grid gap-1 text-sm">{{ t('saleQuotations.address') }}<input v-model="form.address" type="text" :class="inp" required /><span class="text-destructive text-xs">{{ form.errors.address }}</span></label>
                <label class="grid gap-1 text-sm">{{ t('saleQuotations.validUntil') }}<input v-model="form.valid_until" type="date" :class="inp" /></label>
                <label class="grid gap-1 text-sm sm:col-span-2">{{ t('saleQuotations.notes') }}<input v-model="form.notes" type="text" :class="inp" /></label>
            </div>

            <div class="grid gap-2">
                <h2 class="text-sm font-semibold">{{ t('saleQuotations.items') }}</h2>
                <ProductSelect mode="any" continuous-scan @select="addVariant" />
                <p v-if="form.errors.items" class="text-destructive text-xs">{{ form.errors.items }}</p>
                <p v-if="!form.items.length" class="text-muted-foreground text-sm">{{ t('saleQuotations.noLines') }}</p>
            </div>

            <div v-for="(l, i) in form.items" :key="i" class="grid gap-2 rounded-lg border p-3">
                <div class="flex items-start justify-between gap-2">
                    <ProductThumb :variant="l.product_variant_id" :sku="l.sku" :size="48" />
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium whitespace-pre-line">{{ l.name }}</p>
                        <p v-if="l.sku" class="text-muted-foreground text-xs">{{ l.sku }}</p>
                        <p v-if="!l.product_variant_id" class="text-xs text-amber-600">{{ t('saleQuotations.freeText') }}</p>
                    </div>
                    <Button type="button" variant="ghost" size="sm" @click="form.items.splice(i, 1)">{{ t('saleQuotations.remove') }}</Button>
                </div>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
                    <label class="text-xs">{{ t('saleQuotations.qty') }}<input v-model.number="l.qty" type="number" min="1" step="1" :class="[inp, 'w-full']" /></label>
                    <label class="text-xs">{{ t('saleQuotations.price') }}<input v-model="l.unit_price" type="number" min="0" step="0.01" :disabled="!sale.canEditPrice && !!l.product_variant_id" :title="sale.canEditPrice ? '' : t('saleQuotations.priceLocked')" :class="[inp, 'w-full disabled:opacity-60']" /></label>
                    <label class="text-xs">{{ t('saleQuotations.discount') }}
                        <span class="flex gap-1">
                            <input v-model="l.discount" type="number" min="0" step="0.01" :class="[inp, 'w-full']" />
                            <select v-model="l.discount_type" :class="inp"><option value="fixed">৳</option><option value="percent">%</option></select>
                        </span>
                    </label>
                    <label class="text-xs">{{ t('saleQuotations.tax') }}<input v-model="l.tax_rate" type="number" min="0" step="0.01" :placeholder="String(sale.tax.rate)" :class="[inp, 'w-full']" /></label>
                    <div class="text-xs">{{ t('saleQuotations.lineTotal') }}<p class="mt-2 text-sm font-semibold">{{ totals ? money(totals.lines[i].total) : '-' }}</p></div>
                </div>
                <span v-for="k in ['qty', 'unit_price', 'name', 'product_variant_id']" :key="k" v-show="err(`items.${i}.${k}`)" class="text-destructive text-xs">{{ err(`items.${i}.${k}`) }}</span>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <label class="grid gap-1 text-sm">{{ t('saleQuotations.orderDiscount') }}
                    <span class="flex gap-1">
                        <input v-model="form.order_discount" type="number" min="0" step="0.01" :class="[inp, 'w-full']" />
                        <select v-model="form.order_discount_type" :class="inp"><option value="fixed">৳</option><option value="percent">%</option></select>
                    </span>
                </label>
                <label class="grid gap-1 text-sm">{{ t('saleQuotations.deliveryCharge') }}<input v-model="form.delivery_charge" type="number" min="0" step="0.01" :class="inp" /></label>
            </div>
            <dl v-if="totals" class="ml-auto grid grid-cols-2 gap-x-6 gap-y-1 text-sm">
                <dt>{{ t('saleQuotations.subtotal') }}</dt><dd class="text-right">{{ money(totals.subtotal) }}</dd>
                <dt>{{ t('saleQuotations.discountTotal') }}</dt><dd class="text-right">-{{ money(totals.discount_total) }}</dd>
                <dt>{{ t('saleQuotations.taxTotal') }}</dt><dd class="text-right">{{ money(totals.tax_total) }}</dd>
                <dt>{{ t('saleQuotations.deliveryCharge') }}</dt><dd class="text-right">{{ money(totals.delivery_charge) }}</dd>
                <dt class="font-semibold">{{ t('saleQuotations.grandTotal') }}</dt><dd class="text-right font-semibold">{{ money(totals.grand_total) }}</dd>
            </dl>
            <p v-else-if="form.items.length" class="text-destructive text-xs">{{ t('saleQuotations.totalsError') }}</p>

            <div><Button type="submit" :disabled="form.processing">{{ t('saleQuotations.save') }}</Button></div>
        </form>
    </AppLayout>
</template>
