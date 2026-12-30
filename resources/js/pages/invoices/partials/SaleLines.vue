<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import axios from 'axios';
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
    preorder?: { enabled: boolean; depositMinPercent: number };
    loyalty?: { enabled: boolean; redeem_value: number; min_redeem_points: number; max_redeem_percent: number };
    customers?: { id: number; loyalty_points?: number }[];
    cashAccounts?: { id: number; name: string; type: string }[];
    alreadyPaid?: number; // edit mode: payments already recorded on the invoice
}>();

const { t } = useI18n();
const continuous = ref(false);

// Day 59: pre-order mode. Lines become demand (no stock check, no reservation); payments are deposits.
const isPre = computed(() => props.form.sale_type === 'preorder');
function setPre(on: boolean) {
    props.form.sale_type = on ? 'preorder' : 'normal';
    if (!on) props.form.items = props.form.items.filter((l: any) => !l.new_product);
}
const np = ref({ name: '', variant_name: '', expected_cost: '', price: '' });
let uid = 0;
function addNewProduct() {
    const price = Number(np.value.price);
    if (!np.value.name.trim() || np.value.price === '' || Number.isNaN(price)) return;
    props.form.items.push({
        uid: `new-${++uid}`,
        new_product: { name: np.value.name.trim(), variant_name: np.value.variant_name.trim() || null, expected_cost: np.value.expected_cost === '' ? null : Number(np.value.expected_cost), price },
        name: [np.value.name.trim(), np.value.variant_name.trim()].filter(Boolean).join(' '),
        qty: 1, available: 0, base_price: price, unit_price: null, discount: '', discount_type: 'fixed', tax_rate: '',
    });
    np.value = { name: '', variant_name: '', expected_cost: '', price: '' };
}
const margin = (l: any) => {
    const c = l.new_product?.expected_cost;
    const p = Number(shown(l));
    return c == null || !p ? null : Math.round(((p - c) / p) * 1000) / 10;
};
const minDeposit = computed(() => (totals.value && props.preorder ? (Number(totals.value.grand_total) * props.preorder.depositMinPercent) / 100 : 0));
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
    if (isPre.value) return null;
    if (Number(l.qty) <= l.available) return null;
    return props.enforce ? t('sales.insufficient', { n: l.available }) : t('sales.oversell', { n: l.available });
};

const localTotals = computed<Totals | null>(() => {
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

// Day 68: promotions and the authoritative totals come from the server (same code that stores the sale).
// The local preview above stays as the instant fallback, and covers inline new pre-order products the server cannot price yet.
interface Preview { totals: Totals; lines: { discount: number; applied: { name: string; amount: number }[] }[]; order_discount: number; free_delivery: boolean; applied: { promotion_id: number; name: string; amount: number }[]; coupons: { code: string; valid: boolean; reason: string | null }[] }
const server = ref<Preview | null>(null);
const previewError = ref<string | null>(null);
const couponInput = ref('');
let previewTimer: ReturnType<typeof setTimeout> | null = null;
let previewSeq = 0;
const hasNewProduct = computed(() => props.form.items.some((l: any) => l.new_product));

function previewPayload() {
    return {
        items: props.form.items.map((l: any) => ({
            product_variant_id: l.product_variant_id, qty: Number(l.qty) || 1, unit_price: l.unit_price, discount: l.discount === '' ? null : l.discount,
            discount_type: l.discount_type, tax_rate: l.tax_rate === '' ? null : l.tax_rate,
        })),
        order_discount: props.form.order_discount === '' ? null : props.form.order_discount, order_discount_type: props.form.order_discount_type,
        delivery_charge: props.form.delivery_charge === '' ? null : props.form.delivery_charge, customer_id: props.form.customer_id,
        coupons: props.form.coupons, sale_type: props.form.sale_type,
    };
}
function schedulePreview() {
    if (previewTimer) clearTimeout(previewTimer);
    if (!props.form.items.length || hasNewProduct.value) { server.value = null; previewError.value = null; return; }
    previewTimer = setTimeout(async () => {
        const seq = ++previewSeq;
        try {
            const { data } = await axios.post(route('sales.preview'), previewPayload());
            if (seq === previewSeq) { server.value = data; previewError.value = null; }
        } catch (e: any) {
            if (seq !== previewSeq) return;
            server.value = null; // fall back to the local preview
            const errs = e?.response?.data?.errors;
            previewError.value = errs ? (Object.values(errs).flat()[0] as string) : null;
        }
    }, 300);
}
watch(() => JSON.stringify(previewPayload()), schedulePreview, { immediate: true });

const totals = computed<Totals | null>(() => server.value?.totals ?? localTotals.value);
const couponStatus = (code: string) => server.value?.coupons.find((c) => c.code === code.toUpperCase());
function addCoupon() {
    const code = couponInput.value.trim().toUpperCase();
    if (code && !props.form.coupons.includes(code)) props.form.coupons.push(code);
    couponInput.value = '';
}
const linePromo = (i: number) => server.value?.lines[i];

// Day 71: loyalty points the chosen customer can spend on this order, and what they are worth.
const points = computed(() => props.customers?.find((c) => c.id === props.form.customer_id)?.loyalty_points ?? 0);
const maxPoints = computed(() => {
    if (!props.loyalty?.enabled || !totals.value || !props.loyalty.redeem_value) return 0;
    const byCap = Math.floor((Number(totals.value.grand_total) * props.loyalty.max_redeem_percent) / 100 / props.loyalty.redeem_value + 1e-9);
    return Math.max(0, Math.min(points.value, byCap));
});
const redeemValue = computed(() => (Number(props.form.redeem_points) || 0) * (props.loyalty?.redeem_value ?? 0));
const showRedeem = computed(() => !!props.loyalty?.enabled && !!props.form.customer_id && points.value > 0);
watch(() => props.form.customer_id, () => (props.form.redeem_points = ''));

const paid = computed(() => (props.alreadyPaid ?? 0) + props.form.payments.reduce((a: number, p: any) => a + (Number(p.amount) || 0), 0) + redeemValue.value);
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
                <label v-if="preorder?.enabled" class="flex items-center gap-2 rounded-lg border p-2 text-sm">
                    <input type="checkbox" :checked="isPre" @change="setPre(($event.target as HTMLInputElement).checked)" />
                    <span class="font-medium">{{ t('sales.preorder.toggle') }}</span>
                </label>
                <p v-if="isPre" class="text-xs text-gray-500">{{ t('sales.preorder.hint') }}</p>
                <ProductSelect mode="sale" :continuous-scan="continuous" :allow-preorder="!enforce || isPre" @select="addVariant" />
                <div v-if="isPre" class="grid grid-cols-2 gap-2 rounded-lg border border-dashed p-2 sm:grid-cols-[2fr_1fr_1fr_1fr_auto]">
                    <input v-model="np.name" :placeholder="t('sales.preorder.newProductName')" class="rounded-lg border p-1.5 text-sm" />
                    <input v-model="np.variant_name" :placeholder="t('sales.preorder.newProductVariant')" class="rounded-lg border p-1.5 text-sm" />
                    <input v-model="np.expected_cost" type="number" min="0" step="0.01" :placeholder="t('sales.preorder.expectedCost')" class="rounded-lg border p-1.5 text-sm" />
                    <input v-model="np.price" type="number" min="0" step="0.01" :placeholder="t('sales.preorder.price')" class="rounded-lg border p-1.5 text-sm" />
                    <button type="button" class="rounded-lg border px-3 text-sm" @click="addNewProduct">{{ t('sales.preorder.newProduct') }} +</button>
                </div>
                <p v-if="form.errors.items" class="text-xs text-red-600">{{ form.errors.items }}</p>
                <p v-if="!form.items.length" class="text-sm text-gray-500">{{ t('sales.noLines') }}</p>

                <div v-for="(l, i) in form.items" :key="l.product_variant_id ?? l.uid" class="rounded-lg border p-3" :class="enforce && !isPre && l.available <= 0 ? 'opacity-60' : ''">
                    <div class="flex items-start justify-between gap-2">
                        <ProductThumb :variant="l.product_variant_id" :sku="l.sku" :size="48" />
                        <div class="min-w-0 flex-1">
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
                            <input :value="shown(l)" type="number" min="0" step="0.01" :disabled="!canEditPrice || !!l.new_product" :title="canEditPrice ? '' : t('sales.priceLocked')" class="mt-1 w-full rounded-lg border p-1.5 text-sm disabled:opacity-60" @input="setPrice(l, $event)" />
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
                    <p v-if="linePromo(i)?.discount" class="mt-1 text-xs text-green-700">{{ t('promotions.sale.promoOnLine', { n: money(linePromo(i)!.discount) }) }} · {{ linePromo(i)!.applied.map((a) => a.name).join(', ') }}</p>
                    <p v-if="l.new_product && margin(l) !== null" class="mt-1 text-xs" :class="margin(l)! < 0 ? 'text-red-600' : 'text-green-700'">{{ t('sales.preorder.margin', { n: margin(l) }) }}</p>
                    <p v-if="enforce && !isPre && l.available <= 0" class="mt-1 text-xs text-red-600">{{ t('sales.outOfStock') }}</p>
                    <p v-else-if="stockNote(l)" class="mt-1 text-xs" :class="enforce ? 'text-red-600' : 'text-amber-600'">{{ stockNote(l) }}</p>
                    <p v-for="k in ['qty', 'unit_price', 'product_variant_id']" :key="k" v-show="form.errors[`items.${i}.${k}`]" class="mt-1 text-xs text-red-600">{{ form.errors[`items.${i}.${k}`] }}</p>
                </div>
            </section>

            <section class="flex flex-col gap-2">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold">{{ isPre ? t('sales.preorder.deposit') : t('sales.payments') }}<span v-if="isPre && minDeposit > 0" class="ml-2 text-xs font-normal text-gray-500">{{ t('sales.preorder.depositMin', { n: money(minDeposit) }) }}</span></h3>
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
            <div v-if="showRedeem" class="mb-3 text-xs">
                <label class="block">{{ t('loyalty.sale.redeem') }}
                    <span class="mt-1 flex items-center gap-2">
                        <input v-model="form.redeem_points" type="number" min="1" :max="maxPoints" step="1" class="w-full rounded-lg border p-1.5 text-sm" />
                        <button type="button" class="rounded-lg border px-2 py-1 text-sm whitespace-nowrap" @click="form.redeem_points = maxPoints || ''">{{ t('loyalty.sale.max', { n: maxPoints }) }}</button>
                    </span>
                </label>
                <p class="text-muted-foreground mt-1">{{ t('loyalty.sale.available', { n: points, value: money(points * (loyalty?.redeem_value ?? 0)) }) }}<span v-if="redeemValue > 0"> {{ t('loyalty.sale.value', { value: money(redeemValue) }) }}</span></p>
                <p v-if="form.errors.redeem_points" class="mt-1 text-red-600">{{ form.errors.redeem_points }}</p>
            </div>
            <div v-if="form.coupons" class="mb-3 text-xs">
                <label class="block">{{ t('promotions.sale.coupon') }}
                    <span class="mt-1 flex gap-1">
                        <input v-model="couponInput" class="w-full rounded-lg border p-1.5 font-mono text-sm uppercase" @keydown.enter.prevent="addCoupon" />
                        <button type="button" class="rounded-lg border px-2 text-sm" @click="addCoupon">{{ t('promotions.sale.apply') }}</button>
                    </span>
                </label>
                <ul v-if="form.coupons.length" class="mt-1 flex flex-wrap gap-1">
                    <li v-for="c in form.coupons" :key="c" class="flex items-center gap-1 rounded-full border px-2 py-0.5 font-mono" :class="couponStatus(c) ? (couponStatus(c)!.valid ? 'border-green-600 text-green-700' : 'border-red-600 text-red-700') : ''">
                        {{ c }}<span v-if="couponStatus(c) && !couponStatus(c)!.valid" class="font-sans">· {{ t(`promotions.sale.reasons.${couponStatus(c)!.reason}`) }}</span>
                        <button type="button" :aria-label="t('promotions.remove')" @click="form.coupons.splice(form.coupons.indexOf(c), 1)">✕</button>
                    </li>
                </ul>
                <p v-if="form.errors.coupons" class="mt-1 text-red-600">{{ form.errors.coupons }}</p>
            </div>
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
            <ul v-if="server?.applied.length" class="mt-3 grid gap-0.5 text-xs text-green-700">
                <li class="font-semibold">{{ t('promotions.sale.applied') }}</li>
                <li v-for="a in server.applied" :key="a.promotion_id" class="flex justify-between"><span>{{ a.name }}</span><span>-{{ money(a.amount) }}</span></li>
            </ul>
            <p v-if="server?.free_delivery" class="mt-1 text-xs text-green-700">{{ t('promotions.sale.freeDelivery') }}</p>
            <p v-if="previewError" class="mt-2 text-xs text-red-600">{{ previewError }}</p>
            <p v-else-if="!totals && form.items.length" class="text-xs text-red-600">{{ t('sales.totalsError') }}</p>
        </aside>
    </div>
</template>
