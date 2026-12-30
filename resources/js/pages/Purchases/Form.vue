<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import CostField from '@/components/app/CostField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import BarcodeInput from '@/components/BarcodeInput.vue';
import ProductSelect, { type LookupVariant } from '@/components/ProductSelect.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Line {
    product_variant_id: number | null; name: string; product_name: string; variant_name: string; sku: string;
    quantity: number; unit_cost: number | string; last_cost: number | null; new_cost: number | string | null; // new_cost null = use existing
}
const props = defineProps<{
    purchase: any | null;
    suppliers: { id: number; name: string }[];
    warehouses: { id: number; name: string; is_default: boolean }[];
    funders: { id: number; name: string; is_owner: boolean }[];
    costTypes: string[];
}>();
const { t } = useI18n();

const fromItem = (i: any): Line => ({
    product_variant_id: i.product_variant_id, name: [i.product_name, i.variant_name].filter(Boolean).join(' '),
    product_name: i.product_name ?? '', variant_name: i.variant_name ?? '', sku: i.sku ?? '', quantity: i.quantity,
    unit_cost: i.unit_cost, last_cost: i.last_cost ?? null, new_cost: i.set_cost ? i.unit_cost : null,
});
const blank = (): Line => ({ product_variant_id: null, name: '', product_name: '', variant_name: '', sku: '', quantity: 1, unit_cost: 0, last_cost: null, new_cost: null });

const p = props.purchase;
const form = useForm({
    supplier_id: (p?.supplier_id ?? '') as number | '',
    invoice_date: p?.invoice_date ?? new Date().toISOString().slice(0, 10),
    invoice_number: p?.invoice_number ?? '',
    warehouse_id: (p?.warehouse_id ?? props.warehouses.find((w) => w.is_default)?.id ?? '') as number | '',
    funder_id: (p?.funder_id ?? props.funders.find((f) => f.is_owner)?.id ?? '') as number | '',
    expected_at: p?.expected_at ?? '',
    notes: p?.notes ?? '',
    discount: p?.discount ?? 0,
    tax: p?.tax ?? 0,
    amount_paid: p?.amount_paid ?? 0,
    status: 'ordered' as 'draft' | 'ordered',
    lines: (p?.items ?? []).map(fromItem) as Line[],
    costs: (p?.costs ?? []) as { type: string; amount: number | string }[],
});

function addVariant(v: LookupVariant) {
    const existing = form.lines.find((l) => l.product_variant_id === v.variant_id);
    if (existing) return void existing.quantity++;
    form.lines.push({
        ...blank(), product_variant_id: v.variant_id, name: [v.name, v.variant_name].filter(Boolean).join(' '),
        last_cost: v.last_cost, unit_cost: v.last_cost ?? 0,
    });
}

// "use existing" keeps the last cost as the line price; "set new" uses the typed price and applies it at receive.
function setCost(l: Line, v: number | string | null) {
    l.new_cost = v;
    if (v === null && l.last_cost !== null) l.unit_cost = l.last_cost;
    else if (v !== null && v !== '') l.unit_cost = v;
}

const subtotal = computed(() => form.lines.reduce((s, l) => s + Number(l.quantity) * Number(l.unit_cost), 0));
const total = computed(() => subtotal.value - Number(form.discount) + Number(form.tax));

function submit(status: 'draft' | 'ordered') {
    form.status = status;
    form.transform((d) => ({
        supplier_id: d.supplier_id, invoice_date: d.invoice_date || null, invoice_number: d.invoice_number || null,
        warehouse_id: d.warehouse_id || null, funder_id: d.funder_id || null, expected_at: d.expected_at || null, notes: d.notes || null,
        discount: d.discount || 0, tax: d.tax || 0, amount_paid: d.amount_paid || 0, status: d.status,
        items: d.lines.map((l) => ({
            product_variant_id: l.product_variant_id, product_name: l.product_variant_id ? null : l.product_name,
            variant_name: l.product_variant_id ? null : l.variant_name || null, sku: l.product_variant_id ? null : l.sku || null,
            quantity: l.quantity, unit_cost: l.unit_cost, set_cost: l.new_cost !== null,
        })),
        costs: d.costs.filter((c) => Number(c.amount) > 0),
    }));
    if (p) form.put(route('purchases.update', p.id));
    else form.post(route('purchases.store'));
}
const inp = 'bg-background h-9 rounded-md border px-2 text-sm';
const err = (k: string) => (form.errors as Record<string, string>)[k];
</script>

<template>
    <Head :title="purchase ? t('purchasing.editPurchase') : t('purchasing.newPurchase')" />
    <AppLayout>
        <form class="flex flex-1 flex-col gap-4 p-4" @submit.prevent="submit('ordered')">
            <PageHeader :title="purchase ? t('purchasing.editPurchase') : t('purchasing.newPurchase')" />
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="grid gap-1 text-sm">{{ t('purchasing.supplier') }}
                    <select v-model="form.supplier_id" :class="inp" required>
                        <option value="" disabled>{{ t('purchasing.selectSupplier') }}</option>
                        <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                    <span v-if="form.errors.supplier_id" class="text-destructive text-xs">{{ form.errors.supplier_id }}</span>
                </label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.invoiceDate') }}<input v-model="form.invoice_date" type="date" :class="inp" /></label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.supplierRef') }}<input v-model="form.invoice_number" type="text" :class="inp" /></label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.funder') }}
                    <select v-model="form.funder_id" :class="inp"><option v-for="f in funders" :key="f.id" :value="f.id">{{ f.name }}</option></select>
                    <span v-if="form.errors.funder_id" class="text-destructive text-xs">{{ form.errors.funder_id }}</span>
                </label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.warehouse') }}
                    <select v-model="form.warehouse_id" :class="inp"><option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option></select>
                </label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.expectedAt') }}<input v-model="form.expected_at" type="date" :class="inp" /></label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.notes') }}<input v-model="form.notes" type="text" :class="inp" /></label>
            </div>

            <div class="grid gap-2">
                <h2 class="text-sm font-semibold">{{ t('purchasing.items') }}</h2>
                <ProductSelect mode="purchase" continuous-scan @select="addVariant" />
                <Button type="button" variant="outline" size="sm" class="w-fit" @click="form.lines.push(blank())">{{ t('purchasing.addNewProduct') }}</Button>
                <p v-if="form.errors.items" class="text-destructive text-xs">{{ form.errors.items }}</p>
            </div>

            <div v-for="(l, n) in form.lines" :key="n" class="grid gap-2 rounded-lg border p-3 sm:grid-cols-6">
                <div class="sm:col-span-2">
                    <div v-if="l.product_variant_id" class="flex items-center gap-2 text-sm font-medium"><ProductThumb :variant="l.product_variant_id" />{{ l.name }}</div>
                    <template v-else>
                        <input v-model="l.product_name" type="text" :class="[inp, 'w-full']" :placeholder="t('purchasing.draftName')" :aria-label="t('purchasing.draftName')" />
                        <input v-model="l.variant_name" type="text" :class="[inp, 'mt-1 w-full']" :placeholder="t('purchasing.variantName')" :aria-label="t('purchasing.variantName')" />
                        <BarcodeInput v-model="l.sku" generate="sku" :placeholder="t('purchasing.barcode')" class="mt-1" />
                    </template>
                    <span v-if="err(`items.${n}.product_variant_id`)" class="text-destructive text-xs">{{ err(`items.${n}.product_variant_id`) }}</span>
                </div>
                <input v-model.number="l.quantity" type="number" min="1" :class="inp" :aria-label="t('purchasing.qty')" :placeholder="t('purchasing.qty')" />
                <input v-model="l.unit_cost" type="number" min="0" step="0.01" :class="inp" :aria-label="t('purchasing.unitCost')" :placeholder="t('purchasing.unitCost')" />
                <CostField v-if="l.product_variant_id" :last-cost="l.last_cost" :model-value="l.new_cost" @update:model-value="setCost(l, $event)" />
                <Button type="button" variant="ghost" size="sm" @click="form.lines.splice(n, 1)">{{ t('purchasing.remove') }}</Button>
            </div>

            <div class="grid gap-2">
                <h2 class="text-sm font-semibold">{{ t('purchasing.extraCosts') }}</h2>
                <div v-for="(c, n) in form.costs" :key="n" class="flex gap-2">
                    <select v-model="c.type" :class="inp"><option v-for="ty in costTypes" :key="ty" :value="ty">{{ t(`purchasing.costType.${ty}`) }}</option></select>
                    <input v-model="c.amount" type="number" min="0" step="0.01" :class="inp" :aria-label="t('purchasing.amount')" />
                    <Button type="button" variant="ghost" size="sm" @click="form.costs.splice(n, 1)">{{ t('purchasing.remove') }}</Button>
                </div>
                <Button type="button" variant="outline" size="sm" class="w-fit" @click="form.costs.push({ type: costTypes[0], amount: '' })">{{ t('purchasing.addCost') }}</Button>
            </div>

            <div class="grid gap-3 sm:grid-cols-4">
                <label class="grid gap-1 text-sm">{{ t('purchasing.discount') }}<input v-model="form.discount" type="number" min="0" step="0.01" :class="inp" /></label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.tax') }}<input v-model="form.tax" type="number" min="0" step="0.01" :class="inp" /></label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.amountPaid') }}<input v-model="form.amount_paid" type="number" min="0" step="0.01" :class="inp" /></label>
                <div class="text-sm">{{ t('purchasing.total') }}<div class="text-lg font-semibold">{{ total.toFixed(2) }}</div></div>
            </div>

            <div class="flex gap-2">
                <Button type="submit" :disabled="form.processing">{{ t('purchasing.saveOrdered') }}</Button>
                <Button type="button" variant="outline" :disabled="form.processing" @click="submit('draft')">{{ t('purchasing.saveDraft') }}</Button>
            </div>
        </form>
    </AppLayout>
</template>
