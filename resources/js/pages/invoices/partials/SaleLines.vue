<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import ProductSelect, { type LookupVariant } from '@/components/ProductSelect.vue';
import { saleTotals, type Totals } from '@/lib/saleTotals';

// Day 46: line editor + payments + live totals sidebar. The form it mutates is the Inertia form of Create.vue;
// the server recomputes everything (SaleCreator), the preview here is saleTotals.ts.
const props = defineProps<{
    form: any;
    tax: { rate: number; inclusive: boolean };
    enforce: boolean;
    canEditPrice: boolean;
    cashAccounts?: { id: number; name: string; type: string }[];
}>();

const { t } = useI18n();
const continuous = ref(false);
const money = (n: number | string) => `৳${Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

function addVariant(v: LookupVariant) {
    const existing = props.form.items.find((l: any) => l.product_variant_id === v.variant_id);
    if (existing) {
        existing.qty = Number(existing.qty) + 1;
        return;
    }
    props.form.items.push({
        product_variant_id: v.variant_id,
        name: [v.name, v.variant_name].filter(Boolean).join(' '),
        sku: v.sku,
        qty: 1,
        available: v.available,
        base_price: v.price,
        unit_price: null, // null = let the server resolve (customer group price); only set when the user overrides
        discount: '',
        discount_type: 'fixed',
        tax_rate: '',
    });
}

const shown = (l: any) => (l.unit_price ?? l.base_price);
function setPrice(l: any, e: Event) {
    const raw = (e.target as HTMLInputElement).value;
    l.unit_price = raw === '' ? null : Number(raw);
}

const stockNote = (l: any) => {
    if (Number(l.qty) <= l.available) return null;
    return props.enforce ? t('sales.insufficient', { n: l.available }) : t('sales.oversell', { n: l.available });
};

const totals = computed<Totals | null>(() => {
    if (!props.form.items.length) return null;
    try {
        return saleTotals(
            {
                lines: props.form.items.map((l: any) => ({
                    unit_price: shown(l),
                    qty: Number(l.qty),
                    discount: Number(l.discount) > 0 ? { type: l.discount_type, value: Number(l.discount) } : null,
                    tax_rate: l.tax_rate === '' || l.tax_rate === null ? null : Number(l.tax_rate),
                })),
                order_discount: Number(props.form.order_discount) > 0 ? { type: props.form.order_discount_type, value: Number(props.form.order_discount) } : null,
                delivery_charge: Number(props.form.delivery_charge) || 0,
            },
            props.tax,
        );
    } catch {
        return null;
    }
});

const paid = computed(() => props.form.payments.reduce((a: number, p: any) => a + (Number(p.amount) || 0), 0));
const due = computed(() => (totals.value ? Number(totals.value.grand_total) - paid.value : 0));

function addPayment(amount: number | string = '') {
    props.form.payments.push({ amount, method: 'cash', cash_account_id: props.cashAccounts?.[0]?.id ?? null });
}
const payInFull = () => {
    const rest = Math.max(0, due.value);
    if (rest > 0) addPayment(rest.toFixed(2));
};

// Keep the legacy walk-in payment_method valid for the server rule when payments exist.
watch(() => props.form.payments.length, (n) => { if (n) props.form.payment_method = props.form.payments[0].method; });
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-[1fr_20rem]">
        <div class="flex flex-col gap-4">
            <section class="flex flex-col gap-2">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold">{{ t('sales.lines') }}</h3>
                    <label class="flex items-center gap-1 text-xs"><input v-model="continuous" type="checkbox" /> {{ t('sales.continuousScan') }}</label>
                </div>
                <ProductSelect mode="sale" :continuous-scan="continuous" :allow-preorder="!enforce" @select="addVariant" />
                <p v-if="form.errors.items" class="text-xs text-red-600">{{ form.errors.items }}</p>
                <p v-if="!form.items.length" class="text-sm text-gray-500">{{ t('sales.noLines') }}</p>

                <div v-for="(l, i) in form.items" :key="l.product_variant_id" class="rounded-lg border p-3" :class="enforce && l.available <= 0 ? 'opacity-60' : ''">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium">{{ l.name }}</p>
                            <p v-if="l.sku" class="text-xs text-gray-400">{{ l.sku }}</p>
                        </div>
                        <button type="button" class="text-xs text-red-600" @click="form.items.splice(i, 1)">✕</button>
                    </div>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-5">
                        <label class="text-xs">{{ t('sales.qty') }}
                            <input v-model.number="l.qty" type="number" min="1" step="1" class="mt-1 w-full rounded-lg border p-1.5 text-sm" />
                        </label>
                        <label class="text-xs">{{ t('sales.price') }}
                            <input :value="shown(l)" type="number" min="0" step="0.01" :disabled="!canEditPrice" :title="canEditPrice ? '' : t('sales.priceLocked')" class="mt-1 w-full rounded-lg border p-1.5 text-sm disabled:opacity-60" @input="setPrice(l, $event)" />
                        </label>
                        <label class="text-xs">{{ t('sales.discount') }}
                            <span class="mt-1 flex gap-1">
                                <input v-model="l.discount" type="number" min="0" step="0.01" class="w-full rounded-lg border p-1.5 text-sm" />
                                <select v-model="l.discount_type" class="rounded-lg border bg-background p-1 text-sm">
                                    <option value="fixed">৳</option>
                                    <option value="percent">%</option>
                                </select>
                            </span>
                        </label>
                        <label class="text-xs">{{ t('sales.tax') }}
                            <input v-model="l.tax_rate" type="number" min="0" step="0.01" :placeholder="String(tax.rate)" class="mt-1 w-full rounded-lg border p-1.5 text-sm" />
                        </label>
                        <div class="text-xs">{{ t('sales.lineTotal') }}
                            <p class="mt-2 text-sm font-semibold">{{ totals ? money(totals.lines[i].total) : '-' }}</p>
                        </div>
                    </div>
                    <p v-if="enforce && l.available <= 0" class="mt-1 text-xs text-red-600">{{ t('sales.outOfStock') }}</p>
                    <p v-else-if="stockNote(l)" class="mt-1 text-xs" :class="enforce ? 'text-red-600' : 'text-amber-600'">{{ stockNote(l) }}</p>
                    <p v-for="k in ['qty', 'unit_price', 'product_variant_id']" :key="k" v-show="form.errors[`items.${i}.${k}`]" class="mt-1 text-xs text-red-600">{{ form.errors[`items.${i}.${k}`] }}</p>
                </div>
            </section>

            <section class="flex flex-col gap-2">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold">{{ t('sales.payments') }}</h3>
                    <div class="flex gap-2 text-xs">
                        <button type="button" class="underline" @click="payInFull">{{ t('sales.payInFull') }}</button>
                        <button type="button" class="underline" @click="addPayment()">{{ t('sales.addPayment') }}</button>
                    </div>
                </div>
                <div v-for="(p, i) in form.payments" :key="i" class="grid grid-cols-2 gap-2 rounded-lg border p-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
                    <input v-model="p.amount" type="number" min="0" step="0.01" :placeholder="t('sales.amount')" class="rounded-lg border p-1.5 text-sm" />
                    <select v-model="p.method" class="rounded-lg border bg-background p-1.5 text-sm">
                        <option v-for="m in ['cash', 'bkash', 'nagad', 'bank']" :key="m" :value="m">{{ t(`sales.${m}`) }}</option>
                    </select>
                    <select v-model="p.cash_account_id" class="rounded-lg border bg-background p-1.5 text-sm">
                        <option :value="null">{{ t('sales.noAccount') }}</option>
                        <option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                    <button type="button" class="text-xs text-red-600" @click="form.payments.splice(i, 1)">✕</button>
                </div>
                <p v-if="form.errors.payments" class="text-xs text-red-600">{{ form.errors.payments }}</p>
            </section>
        </div>

        <aside class="h-fit rounded-xl border p-4 text-sm lg:sticky lg:top-4">
            <h3 class="mb-2 font-semibold">{{ t('sales.summary') }}</h3>
            <p v-if="tax.inclusive" class="mb-2 text-xs text-gray-500">{{ t('sales.taxInclusive') }}</p>
            <label class="mb-2 block text-xs">{{ t('sales.orderDiscount') }}
                <span class="mt-1 flex gap-1">
                    <input v-model="form.order_discount" type="number" min="0" step="0.01" class="w-full rounded-lg border p-1.5 text-sm" />
                    <select v-model="form.order_discount_type" class="rounded-lg border bg-background p-1 text-sm"><option value="fixed">৳</option><option value="percent">%</option></select>
                </span>
            </label>
            <label class="mb-3 block text-xs">{{ t('sales.deliveryCharge') }}
                <input v-model="form.delivery_charge" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border p-1.5 text-sm" />
            </label>
            <template v-if="totals">
                <dl class="grid grid-cols-2 gap-y-1">
                    <dt>{{ t('sales.subtotal') }}</dt><dd class="text-right">{{ money(totals.subtotal) }}</dd>
                    <dt>{{ t('sales.discountTotal') }}</dt><dd class="text-right">-{{ money(totals.discount_total) }}</dd>
                    <dt>{{ t('sales.taxTotal') }}</dt><dd class="text-right">{{ money(totals.tax_total) }}</dd>
                    <dt>{{ t('sales.deliveryCharge') }}</dt><dd class="text-right">{{ money(totals.delivery_charge) }}</dd>
                    <dt class="font-semibold">{{ t('sales.grandTotal') }}</dt><dd class="text-right font-semibold">{{ money(totals.grand_total) }}</dd>
                    <dt>{{ t('sales.paid') }}</dt><dd class="text-right">{{ money(paid) }}</dd>
                    <dt>{{ t('sales.due') }}</dt><dd class="text-right" :class="due < 0 ? 'text-red-600' : ''">{{ money(due) }}</dd>
                </dl>
                <p v-if="Number(form.delivery_type) !== 1" class="mt-2 text-xs text-gray-500">{{ t('sales.codNote', { n: money(Math.max(0, due)) }) }}</p>
            </template>
            <p v-else-if="form.items.length" class="text-xs text-red-600">{{ t('sales.totalsError') }}</p>
        </aside>
    </div>
</template>
