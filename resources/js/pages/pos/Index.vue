<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { Minus, Pause, Plus, Printer, Trash2, UserRound, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import ProductSelect, { type LookupVariant } from '@/components/ProductSelect.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { saleTotals, type Totals } from '@/lib/saleTotals';

interface Session { id: number; opened_at: string; cash_account: string; cash_account_id: number; sales: number; total: number; opening_float: number; cash_in: number; expected_cash: number; by_method: Record<string, number> }
interface Line { product_variant_id: number; name: string; sku: string | null; qty: number; available: number; base_price: number; unit_price: number | null; discount: number | string; discount_type: 'fixed' | 'percent' }
interface Cust { id: number; name: string; phone: string; code?: string; loyalty_points: number; credit_balance?: number }
interface Preview { totals: Totals; lines: { discount: number; applied: { name: string }[] }[]; applied: { promotion_id: number; name: string; amount: number }[]; coupons: { code: string; valid: boolean; reason: string | null }[]; free_delivery: boolean }

const props = defineProps<{
    session: Session | null;
    accounts: { id: number; name: string; type: string }[];
    heldCount: number;
    sale: { tax: { rate: number; inclusive: boolean }; canEditPrice: boolean; loyalty: { enabled: boolean; redeem_value: number; min_redeem_points: number; max_redeem_percent: number } };
}>();
const { t } = useI18n();
const { money, number } = useLocale();

// ---- cart ----------------------------------------------------------------------------------------------------------
const lines = ref<Line[]>([]);
const customer = ref<Cust | null>(null);
const coupons = ref<string[]>([]);
const couponInput = ref('');
const orderDiscount = ref<number | string>('');
const orderDiscountType = ref<'fixed' | 'percent'>('fixed');
const redeemPoints = ref<number | string>('');
const note = ref('');
const cash = ref<number | string>('');          // cash handed over (may exceed what is due: the rest is change)
const other = reactive<Record<string, { amount: number | string; account: number | null }>>({
    bkash: { amount: '', account: null }, nagad: { amount: '', account: null }, bank: { amount: '', account: null },
});
const busy = ref(false);
const error = ref<string | null>(null);

function addVariant(v: LookupVariant) {
    error.value = null;
    const existing = lines.value.find((l) => l.product_variant_id === v.variant_id);
    if (existing) { existing.qty += 1; return; }
    lines.value.push({ product_variant_id: v.variant_id, name: [v.name, v.variant_name].filter(Boolean).join(' '), sku: v.sku, qty: 1, available: v.available, base_price: v.price, unit_price: null, discount: '', discount_type: 'fixed' });
}
const bump = (l: Line, d: number) => { l.qty = Math.max(1, l.qty + d); };
const remove = (i: number) => lines.value.splice(i, 1);
const shown = (l: Line) => l.unit_price ?? l.base_price;
const overStock = (l: Line) => l.qty > l.available;

// ---- totals: instant local preview, replaced by the server's answer (promotions, coupons) as soon as it arrives -------
const server = ref<Preview | null>(null);
const localTotals = computed<Totals | null>(() => {
    if (!lines.value.length) return null;
    try {
        return saleTotals({
            lines: lines.value.map((l) => ({ unit_price: shown(l), qty: l.qty, discount: Number(l.discount) > 0 ? { type: l.discount_type, value: Number(l.discount) } : null, tax_rate: null })),
            order_discount: Number(orderDiscount.value) > 0 ? { type: orderDiscountType.value, value: Number(orderDiscount.value) } : null, delivery_charge: 0,
        }, props.sale.tax);
    } catch { return null; }
});
const totals = computed<Totals | null>(() => server.value?.totals ?? localTotals.value);
const grand = computed(() => Number(totals.value?.grand_total ?? 0));

function payload() {
    return {
        items: lines.value.map((l) => ({ product_variant_id: l.product_variant_id, qty: l.qty, unit_price: l.unit_price, discount: l.discount === '' ? null : l.discount, discount_type: l.discount_type })),
        order_discount: orderDiscount.value === '' ? null : orderDiscount.value, order_discount_type: orderDiscountType.value, customer_id: customer.value?.id ?? null, coupons: coupons.value,
    };
}
let timer: ReturnType<typeof setTimeout> | null = null;
let seq = 0;
watch(() => JSON.stringify(payload()), () => {
    if (timer) clearTimeout(timer);
    if (!lines.value.length) { server.value = null; return; }
    timer = setTimeout(async () => {
        const mine = ++seq;
        try {
            const { data } = await axios.post(route('sales.preview'), payload());
            if (mine === seq) { server.value = data; error.value = null; }
        } catch (e: any) {
            if (mine !== seq) return;
            server.value = null;
            const errs = e?.response?.data?.errors;
            error.value = errs ? (Object.values(errs).flat()[0] as string) : null;
        }
    }, 250);
});
const couponState = (c: string) => server.value?.coupons.find((x) => x.code === c.toUpperCase());
function addCoupon() {
    const c = couponInput.value.trim().toUpperCase();
    if (c && !coupons.value.includes(c)) coupons.value.push(c);
    couponInput.value = '';
}

// ---- loyalty -------------------------------------------------------------------------------------------------------
const loyaltyOn = computed(() => props.sale.loyalty.enabled && !!customer.value && customer.value.loyalty_points > 0);
const maxPoints = computed(() => {
    if (!loyaltyOn.value || !props.sale.loyalty.redeem_value) return 0;
    const cap = Math.floor((grand.value * props.sale.loyalty.max_redeem_percent) / 100 / props.sale.loyalty.redeem_value + 1e-9);
    return Math.max(0, Math.min(customer.value!.loyalty_points, cap));
});
const redeemValue = computed(() => (Number(redeemPoints.value) || 0) * props.sale.loyalty.redeem_value);

// ---- payment ---------------------------------------------------------------------------------------------------------
const otherTotal = computed(() => Object.values(other).reduce((a, o) => a + (Number(o.amount) || 0), 0));
const dueAfterOthers = computed(() => Math.max(0, grand.value - redeemValue.value - otherTotal.value));
const cashApplied = computed(() => Math.min(Number(cash.value) || 0, dueAfterOthers.value));
const paid = computed(() => cashApplied.value + otherTotal.value + redeemValue.value);
const remaining = computed(() => Math.max(0, Math.round((grand.value - paid.value) * 100) / 100));
const change = computed(() => Math.max(0, (Number(cash.value) || 0) - cashApplied.value));
const canCheckout = computed(() => !!props.session && lines.value.length > 0 && !!totals.value && !busy.value && (remaining.value <= 0.004 || !!customer.value) && !lines.value.some(overStock));
const exactCash = () => { cash.value = dueAfterOthers.value.toFixed(2); };
const quick = computed(() => { const d = dueAfterOthers.value; return d > 0 ? [...new Set([Math.ceil(d / 100) * 100, Math.ceil(d / 500) * 500, Math.ceil(d / 1000) * 1000].filter((x) => x >= d))].slice(0, 3) : []; });

// ---- customer search -------------------------------------------------------------------------------------------------
const custQuery = ref('');
const custResults = ref<Cust[]>([]);
let custTimer: ReturnType<typeof setTimeout> | null = null;
watch(custQuery, (q) => {
    if (custTimer) clearTimeout(custTimer);
    if (q.trim().length < 2) { custResults.value = []; return; }
    custTimer = setTimeout(async () => { custResults.value = (await axios.get(route('pos.customers'), { params: { q } })).data; }, 250);
});
function pickCustomer(c: Cust) { customer.value = c; custQuery.value = ''; custResults.value = []; redeemPoints.value = ''; }
const clearCustomer = () => { customer.value = null; redeemPoints.value = ''; };

// ---- checkout / receipt ------------------------------------------------------------------------------------------------
const done = ref<null | { number: string; total: number; change: number; receipt_url: string }>(null);
function resetCart() {
    lines.value = []; customer.value = null; coupons.value = []; couponInput.value = ''; orderDiscount.value = ''; redeemPoints.value = ''; note.value = ''; cash.value = '';
    Object.values(other).forEach((o) => { o.amount = ''; o.account = null; }); server.value = null; error.value = null;
}
async function checkout() {
    if (!canCheckout.value) return;
    busy.value = true;
    error.value = null;
    const payments: any[] = [];
    if (cashApplied.value > 0) payments.push({ amount: Number(cashApplied.value.toFixed(2)), method: 'cash' });
    for (const [m, o] of Object.entries(other)) if (Number(o.amount) > 0) payments.push({ amount: Number(o.amount), method: m, cash_account_id: o.account });
    try {
        const { data } = await axios.post(route('pos.checkout'), { ...payload(), payments, redeem_points: Number(redeemPoints.value) || null, note: note.value || null, cash_tendered: Number(cash.value) || 0 });
        done.value = { number: data.invoice.number, total: data.invoice.total, change: data.change, receipt_url: data.receipt_url };
        resetCart();
        router.reload({ only: ['session', 'heldCount'] });
    } catch (e: any) {
        const errs = e?.response?.data?.errors;
        error.value = errs ? (Object.values(errs).flat()[0] as string) : (e?.response?.data?.message ?? t('pos.failed'));
    } finally { busy.value = false; }
}
const printReceipt = () => done.value && window.open(done.value.receipt_url, '_blank', 'noopener');

// ---- hold / resume ---------------------------------------------------------------------------------------------------------
const heldOpen = ref(false);
const held = ref<{ id: number; label: string | null; total: number; lines: number; customer: string | null; at: string }[]>([]);
const heldN = ref(props.heldCount);
async function loadHeld() { held.value = (await axios.get(route('pos.held'))).data; heldN.value = held.value.length; }
async function hold() {
    if (!lines.value.length) return;
    const label = customer.value?.name ?? '';
    await axios.post(route('pos.hold'), { cart: { items: lines.value, customer: customer.value, coupons: coupons.value, order_discount: orderDiscount.value, order_discount_type: orderDiscountType.value, redeem_points: redeemPoints.value, note: note.value }, label, total: grand.value });
    resetCart();
    heldN.value += 1;
}
async function resume(id: number) {
    if (lines.value.length && !confirm(t('pos.replaceCart'))) return;
    const { cart } = (await axios.post(route('pos.held.resume', id))).data;
    resetCart();
    lines.value = cart.items; customer.value = cart.customer ?? null; coupons.value = cart.coupons ?? []; orderDiscount.value = cart.order_discount ?? '';
    orderDiscountType.value = cart.order_discount_type ?? 'fixed'; redeemPoints.value = cart.redeem_points ?? ''; note.value = cart.note ?? '';
    heldOpen.value = false;
    await loadHeld();
}
async function discard(id: number) { await axios.delete(route('pos.held.discard', id)); await loadHeld(); }
async function openHeld() { await loadHeld(); heldOpen.value = true; }

// ---- register -----------------------------------------------------------------------------------------------------------------
const openForm = reactive({ cash_account_id: props.accounts.find((a) => a.type === 'cash_in_hand')?.id ?? props.accounts[0]?.id ?? null, opening_float: '0' });
const closeOpen = ref(false);
const closeSummary = ref<Session | null>(null);
const counted = ref<number | string>('');
const closeNote = ref('');
const variance = computed(() => (counted.value === '' || !closeSummary.value ? null : Math.round((Number(counted.value) - closeSummary.value.expected_cash) * 100) / 100));
const openRegister = () => router.post(route('pos.register.open'), openForm, { preserveScroll: true });
async function startClose() { closeSummary.value = (await axios.get(route('pos.register.summary'))).data; counted.value = ''; closeNote.value = ''; closeOpen.value = true; }
const confirmClose = () => router.post(route('pos.register.close'), { counted_cash: Number(counted.value), notes: closeNote.value || null }, { onSuccess: () => { closeOpen.value = false; resetCart(); } });

// ---- keyboard: F2 scan box, F9 checkout --------------------------------------------------------------------------------------
function onKey(e: KeyboardEvent) {
    if (e.key === 'F9') { e.preventDefault(); checkout(); }
    if (e.key === 'F2') { e.preventDefault(); (document.querySelector('[data-pos-scan] input') as HTMLInputElement | null)?.focus(); }
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
const methodKeys = ['bkash', 'nagad', 'bank'] as const;
</script>

<template>
    <Head :title="t('pos.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-3 p-3 sm:p-4">
            <!-- No shift open -->
            <div v-if="!session" class="mx-auto mt-6 w-full max-w-md rounded-xl border p-5">
                <h1 class="text-lg font-semibold">{{ t('pos.openTitle') }}</h1>
                <p class="text-muted-foreground mt-1 text-sm">{{ t('pos.openHint') }}</p>
                <form class="mt-4 grid gap-3" @submit.prevent="openRegister">
                    <label class="grid gap-1 text-sm">{{ t('pos.drawer') }}
                        <select v-model="openForm.cash_account_id" class="bg-background h-11 rounded-md border px-2"><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
                    </label>
                    <label class="grid gap-1 text-sm">{{ t('pos.openingFloat') }}<Input v-model="openForm.opening_float" type="number" min="0" step="0.01" class="h-11" /></label>
                    <Button type="submit" class="h-11">{{ t('pos.openRegister') }}</Button>
                </form>
            </div>

            <template v-else>
                <!-- Shift bar -->
                <div class="bg-muted/40 flex flex-wrap items-center justify-between gap-2 rounded-xl border px-3 py-2 text-sm">
                    <p><span class="font-semibold">{{ session.cash_account }}</span> · {{ t('pos.openSince', { time: session.opened_at.slice(11, 16) }) }} · {{ t('pos.shiftSales', { n: session.sales, total: money(session.total) }) }}</p>
                    <div class="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" class="h-9" :disabled="!lines.length" @click="hold"><Pause class="size-4" aria-hidden="true" />{{ t('pos.hold') }}</Button>
                        <Button variant="outline" size="sm" class="h-9" @click="openHeld">{{ t('pos.held', { n: heldN }) }}</Button>
                        <Button variant="outline" size="sm" class="h-9" @click="startClose">{{ t('pos.closeRegister') }}</Button>
                    </div>
                </div>

                <div class="grid flex-1 gap-3 lg:grid-cols-[1fr_24rem]">
                    <!-- Scan + cart -->
                    <section class="flex min-w-0 flex-col gap-3">
                        <div data-pos-scan><ProductSelect mode="sale" :continuous-scan="true" @select="addVariant" /></div>
                        <p class="text-muted-foreground -mt-1 text-xs">{{ t('pos.scanHint') }}</p>

                        <EmptyState v-if="!lines.length" :title="t('pos.emptyCart')" :description="t('pos.emptyHint')" />
                        <ul v-else class="grid gap-2">
                            <li v-for="(l, i) in lines" :key="l.product_variant_id" class="rounded-xl border p-3" :class="overStock(l) ? 'border-destructive' : ''">
                                <div class="flex items-start justify-between gap-2">
                                    <ProductThumb :variant="l.product_variant_id" :size="48" /><div class="min-w-0 flex-1"><p class="truncate font-medium">{{ l.name }}</p><p class="text-muted-foreground text-xs">{{ l.sku }} · {{ money(shown(l)) }}</p></div>
                                    <p class="font-semibold tabular-nums">{{ totals ? money(totals.lines[i]?.total ?? 0) : '' }}</p>
                                </div>
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <div class="flex items-center rounded-lg border">
                                        <button type="button" class="hover:bg-muted flex size-11 items-center justify-center sm:size-9" :aria-label="t('pos.less')" @click="bump(l, -1)"><Minus class="size-4" aria-hidden="true" /></button>
                                        <input v-model.number="l.qty" type="number" min="1" class="w-14 border-x bg-transparent p-1 text-center tabular-nums" :aria-label="t('sales.qty')" />
                                        <button type="button" class="hover:bg-muted flex size-11 items-center justify-center sm:size-9" :aria-label="t('pos.more')" @click="bump(l, 1)"><Plus class="size-4" aria-hidden="true" /></button>
                                    </div>
                                    <span class="flex items-center gap-1 text-xs">{{ t('sales.discount') }}
                                        <input v-model="l.discount" type="number" min="0" step="0.01" class="bg-background w-20 rounded-md border p-1.5 text-sm" />
                                        <select v-model="l.discount_type" class="bg-background rounded-md border p-1.5 text-sm"><option value="fixed">৳</option><option value="percent">%</option></select>
                                    </span>
                                    <span v-if="server?.lines[i]?.discount" class="text-success text-xs">{{ t('promotions.sale.promoOnLine', { n: money(server.lines[i].discount) }) }}</span>
                                    <span v-if="overStock(l)" class="text-destructive text-xs font-medium">{{ t('pos.onlyInStock', { n: l.available }) }}</span>
                                    <button type="button" class="text-muted-foreground hover:text-destructive ml-auto flex size-11 items-center justify-center sm:size-9" :aria-label="t('pos.remove')" @click="remove(i)"><Trash2 class="size-4" aria-hidden="true" /></button>
                                </div>
                            </li>
                        </ul>
                    </section>

                    <!-- Customer, totals, payment -->
                    <aside class="flex flex-col gap-3 lg:sticky lg:top-3 lg:self-start">
                        <div class="rounded-xl border p-3 text-sm">
                            <div v-if="customer" class="flex items-center justify-between gap-2">
                                <p class="flex min-w-0 items-center gap-2"><UserRound class="size-4 shrink-0" aria-hidden="true" /><span class="truncate font-medium">{{ customer.name }}</span><span class="text-muted-foreground text-xs">{{ customer.phone }}</span></p>
                                <button type="button" class="text-muted-foreground flex size-9 items-center justify-center" :aria-label="t('pos.removeCustomer')" @click="clearCustomer"><X class="size-4" aria-hidden="true" /></button>
                            </div>
                            <div v-else class="relative">
                                <Input v-model="custQuery" :placeholder="t('pos.customerSearch')" class="h-11 sm:h-9" :aria-label="t('pos.customerSearch')" />
                                <ul v-if="custResults.length" class="bg-popover absolute z-20 mt-1 w-full overflow-hidden rounded-lg border shadow-md">
                                    <li v-for="c in custResults" :key="c.id"><button type="button" class="hover:bg-muted flex w-full flex-col px-3 py-2 text-left" @click="pickCustomer(c)"><span class="font-medium">{{ c.name }}</span><span class="text-muted-foreground text-xs">{{ c.phone }} · {{ c.code }}</span></button></li>
                                </ul>
                                <p class="text-muted-foreground mt-1 text-xs">{{ t('pos.walkIn') }}</p>
                            </div>
                        </div>

                        <div class="rounded-xl border p-3 text-sm">
                            <div class="mb-2 flex gap-1">
                                <Input v-model="couponInput" class="h-9 font-mono uppercase" :placeholder="t('promotions.sale.coupon')" :aria-label="t('promotions.sale.coupon')" @keydown.enter.prevent="addCoupon" />
                                <Button type="button" variant="outline" size="sm" class="h-9" @click="addCoupon">{{ t('promotions.sale.apply') }}</Button>
                            </div>
                            <ul v-if="coupons.length" class="mb-2 flex flex-wrap gap-1 text-xs">
                                <li v-for="c in coupons" :key="c" class="flex items-center gap-1 rounded-full border px-2 py-0.5 font-mono" :class="couponState(c) ? (couponState(c)!.valid ? 'border-success text-success' : 'border-destructive text-destructive') : ''">
                                    {{ c }}<span v-if="couponState(c) && !couponState(c)!.valid" class="font-sans">· {{ t(`promotions.sale.reasons.${couponState(c)!.reason}`) }}</span>
                                    <button type="button" :aria-label="t('promotions.remove')" @click="coupons.splice(coupons.indexOf(c), 1)">✕</button>
                                </li>
                            </ul>
                            <label class="flex items-center gap-2 text-xs">{{ t('sales.orderDiscount') }}
                                <input v-model="orderDiscount" type="number" min="0" step="0.01" class="bg-background w-20 rounded-md border p-1.5 text-sm" />
                                <select v-model="orderDiscountType" class="bg-background rounded-md border p-1.5 text-sm"><option value="fixed">৳</option><option value="percent">%</option></select>
                            </label>
                            <dl v-if="totals" class="mt-3 grid grid-cols-2 gap-y-1">
                                <dt>{{ t('sales.subtotal') }}</dt><dd class="text-right tabular-nums">{{ money(totals.subtotal) }}</dd>
                                <dt v-if="Number(totals.discount_total)">{{ t('sales.discountTotal') }}</dt><dd v-if="Number(totals.discount_total)" class="text-success text-right tabular-nums">-{{ money(totals.discount_total) }}</dd>
                                <dt v-if="Number(totals.tax_total)">{{ t('sales.taxTotal') }}</dt><dd v-if="Number(totals.tax_total)" class="text-right tabular-nums">{{ money(totals.tax_total) }}</dd>
                            </dl>
                            <div class="mt-2 flex items-baseline justify-between border-t pt-2"><span class="font-semibold">{{ t('sales.grandTotal') }}</span><span class="text-2xl font-bold tabular-nums">{{ money(grand) }}</span></div>
                            <ul v-if="server?.applied.length" class="text-success mt-1 grid gap-0.5 text-xs"><li v-for="a in server.applied" :key="a.promotion_id" class="flex justify-between"><span>{{ a.name }}</span><span>-{{ money(a.amount) }}</span></li></ul>
                        </div>

                        <div class="rounded-xl border p-3 text-sm">
                            <div v-if="loyaltyOn" class="mb-3">
                                <label class="grid gap-1 text-xs">{{ t('loyalty.sale.redeem') }} <span class="text-muted-foreground">({{ t('loyalty.sale.available', { n: customer!.loyalty_points, value: money(customer!.loyalty_points * sale.loyalty.redeem_value) }) }})</span>
                                    <span class="flex gap-1"><input v-model="redeemPoints" type="number" min="1" :max="maxPoints" class="bg-background w-full rounded-md border p-1.5 text-sm" /><Button type="button" variant="outline" size="sm" @click="redeemPoints = maxPoints || ''">{{ t('loyalty.sale.max', { n: maxPoints }) }}</Button></span>
                                </label>
                            </div>
                            <label class="grid gap-1 text-xs font-medium">{{ t('pos.cash') }}
                                <span class="flex gap-1"><input v-model="cash" type="number" min="0" step="0.01" inputmode="decimal" class="bg-background h-11 w-full rounded-md border px-2 text-lg tabular-nums" /><Button type="button" variant="outline" class="h-11" @click="exactCash">{{ t('pos.exact') }}</Button></span>
                            </label>
                            <div v-if="quick.length" class="mt-1 flex gap-1"><Button v-for="q in quick" :key="q" type="button" variant="outline" size="sm" @click="cash = q">{{ money(q) }}</Button></div>
                            <div v-for="m in methodKeys" :key="m" class="mt-2 grid grid-cols-[5rem_1fr_1fr] items-center gap-1">
                                <span class="text-xs">{{ t(`sales.${m}`) }}</span>
                                <input v-model="other[m].amount" type="number" min="0" step="0.01" class="bg-background rounded-md border p-1.5 text-sm" :aria-label="t(`sales.${m}`)" />
                                <select v-model="other[m].account" class="bg-background rounded-md border p-1.5 text-sm" :aria-label="t('sales.noAccount')"><option :value="null">{{ t('sales.noAccount') }}</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
                            </div>
                            <dl class="mt-3 grid grid-cols-2 gap-y-1">
                                <dt>{{ t('sales.paid') }}</dt><dd class="text-right tabular-nums">{{ money(paid) }}</dd>
                                <dt :class="remaining > 0 ? 'text-destructive font-medium' : ''">{{ t('sales.due') }}</dt><dd class="text-right tabular-nums" :class="remaining > 0 ? 'text-destructive font-medium' : ''">{{ money(remaining) }}</dd>
                                <dt v-if="change > 0" class="text-success font-semibold">{{ t('pos.change') }}</dt><dd v-if="change > 0" class="text-success text-right text-lg font-bold tabular-nums">{{ money(change) }}</dd>
                            </dl>
                            <p v-if="remaining > 0 && customer" class="text-muted-foreground mt-1 text-xs">{{ t('pos.onCredit', { n: money(remaining) }) }}</p>
                        </div>

                        <p v-if="error" class="text-destructive text-sm" role="alert">{{ error }}</p>
                        <Button class="h-14 text-base" :disabled="!canCheckout" @click="checkout">{{ busy ? t('pos.working') : t('pos.charge', { n: money(grand) }) }} <kbd class="ml-2 hidden rounded border px-1.5 text-xs opacity-70 sm:inline">F9</kbd></Button>
                    </aside>
                </div>
            </template>
        </div>

        <!-- Sale done -->
        <Dialog :open="done !== null" @update:open="(o: boolean) => !o && (done = null)">
            <DialogContent>
                <DialogHeader><DialogTitle>{{ t('pos.saleDone') }}</DialogTitle></DialogHeader>
                <div v-if="done" class="grid gap-1 text-center">
                    <p class="text-muted-foreground text-sm">{{ done.number }}</p>
                    <p class="text-3xl font-bold tabular-nums">{{ money(done.total) }}</p>
                    <p v-if="done.change > 0" class="text-success text-lg font-semibold">{{ t('pos.giveChange', { n: money(done.change) }) }}</p>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="printReceipt"><Printer class="size-4" aria-hidden="true" />{{ t('pos.printReceipt') }}</Button>
                    <Button @click="done = null">{{ t('pos.newSale') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Held carts -->
        <Dialog :open="heldOpen" @update:open="(o: boolean) => (heldOpen = o)">
            <DialogContent>
                <DialogHeader><DialogTitle>{{ t('pos.heldTitle') }}</DialogTitle></DialogHeader>
                <p v-if="!held.length" class="text-muted-foreground text-sm">{{ t('pos.noHeld') }}</p>
                <ul class="grid gap-2">
                    <li v-for="h in held" :key="h.id" class="flex items-center justify-between gap-2 rounded-lg border p-2 text-sm">
                        <span><span class="font-medium">{{ h.label || t('pos.unnamed') }}</span><br /><span class="text-muted-foreground text-xs">{{ t('pos.heldLines', { n: h.lines }) }} · {{ money(h.total) }} · {{ h.at.slice(11, 16) }}</span></span>
                        <span class="flex gap-1"><Button size="sm" @click="resume(h.id)">{{ t('pos.resume') }}</Button><Button size="sm" variant="outline" @click="discard(h.id)">{{ t('pos.discard') }}</Button></span>
                    </li>
                </ul>
            </DialogContent>
        </Dialog>

        <!-- Close register -->
        <Dialog :open="closeOpen" @update:open="(o: boolean) => (closeOpen = o)">
            <DialogContent>
                <DialogHeader><DialogTitle>{{ t('pos.closeTitle') }}</DialogTitle></DialogHeader>
                <dl v-if="closeSummary" class="grid grid-cols-2 gap-y-1 text-sm">
                    <dt>{{ t('pos.shiftSalesLabel') }}</dt><dd class="text-right tabular-nums">{{ closeSummary.sales }} · {{ money(closeSummary.total) }}</dd>
                    <template v-for="(v, m) in closeSummary.by_method" :key="m"><dt class="text-muted-foreground">{{ t(`sales.${m}`) }}</dt><dd class="text-muted-foreground text-right tabular-nums">{{ money(v) }}</dd></template>
                    <dt>{{ t('pos.openingFloat') }}</dt><dd class="text-right tabular-nums">{{ money(closeSummary.opening_float) }}</dd>
                    <dt class="font-semibold">{{ t('pos.expectedCash') }}</dt><dd class="text-right font-semibold tabular-nums">{{ money(closeSummary.expected_cash) }}</dd>
                </dl>
                <label class="grid gap-1 text-sm">{{ t('pos.countedCash') }}<Input v-model="counted" type="number" min="0" step="0.01" class="h-11" /></label>
                <p v-if="variance !== null" class="text-sm font-medium" :class="variance === 0 ? 'text-success' : 'text-destructive'">{{ variance === 0 ? t('pos.matches') : t('pos.difference', { n: money(variance) }) }}</p>
                <label class="grid gap-1 text-sm">{{ t('pos.notes') }}<Input v-model="closeNote" /></label>
                <DialogFooter><Button variant="outline" @click="closeOpen = false">{{ t('fulfillment.close') }}</Button><Button :disabled="counted === ''" @click="confirmClose">{{ t('pos.closeRegister') }}</Button></DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
