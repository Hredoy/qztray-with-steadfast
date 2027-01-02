<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import FileDrop from '@/components/app/FileDrop.vue';
import { cart, removeFromCart } from '@/lib/cart';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ customer?: Record<string, string | null> | null;
    methods: string[];
    payment: Record<string, any>;
}>();

const { t } = useI18n();
const form = useForm({
    client_key: crypto.randomUUID(),
    name: props.customer?.name ?? '',
    phone: props.customer?.phone ?? '',
    address: props.customer?.address ?? '',
    thana: props.customer?.thana ?? '',
    district: props.customer?.district ?? '',
    zone: props.customer?.zone ?? 'inside',
    coupon: '',
    payment_method: props.methods[0] ?? '',
    trx_id: '',
    sender: '',
    screenshot: null as File | null,
    website: '',
    items: [] as { variant_id: number; qty: number }[],
});
const quote = ref<any>(null);
const quoteErrors = ref<Record<string, string[]>>({});
const items = computed(() => cart.map((i) => ({ variant_id: i.variant_id, qty: i.qty })));
const coupon = ref('');
const errors = computed(() => form.errors as Record<string, string>);
const lineError = (i: number) => quoteErrors.value[`items.${i}.qty`]?.[0] ?? errors.value[`items.${i}.qty`];
const preorder = computed(() => quote.value?.type === 'preorder');
const payable = computed(() => props.methods.filter((m) => !(preorder.value && m === 'cod' && !quote.value.preorder_cod)));
// Unless the shop allows it, a pre-order cannot be paid on delivery: move to the first online method.
watch(payable, (list) => {
    if (!list.includes(form.payment_method)) form.payment_method = list[0] ?? '';
});
// Cash on delivery pre-orders pay nothing now.
const deposit = computed(() => (form.payment_method === 'cod' ? 0 : quote.value?.deposit));
const online = computed(() => form.payment_method && form.payment_method !== 'cod');

let latest = 0;
async function refresh() {
    const run = ++latest;
    if (!items.value.length) return void (quote.value = null);
    try {
        const { data } = await axios.post('/checkout/quote', { items: items.value, zone: form.zone, coupon: coupon.value || null });
        if (run !== latest) return;
        quote.value = data;
        quoteErrors.value = {};
    } catch (e: any) {
        if (run !== latest) return;
        quote.value = null;
        quoteErrors.value = e.response?.data?.errors ?? { form: [t('shop.checkout.failed')] };
    }
}
watch([items, () => form.zone, coupon], refresh, { immediate: true, deep: true });

function submit() {
    form.transform((d) => ({ ...d, coupon: coupon.value, items: items.value })).post('/checkout', { forceFormData: true, preserveScroll: true });
}

const field = 'min-h-11 w-full rounded-lg border border-input bg-background px-3 py-2';
const choice = 'flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 has-[:checked]:border-primary has-[:checked]:bg-primary/10';
const card = 'space-y-3 rounded-2xl border p-4';
</script>

<template>
    <Head :title="t('shop.checkout.title')" />
    <ShopLayout>
        <h1 class="mb-4 text-2xl font-semibold">{{ t('shop.checkout.title') }}</h1>

        <div v-if="!cart.length" class="py-12 text-center text-muted-foreground">
            <p>{{ t('shop.checkout.empty') }}</p>
            <Link href="/" class="inline-flex min-h-11 items-center underline">{{ t('shop.back') }}</Link>
        </div>

        <form v-else class="grid gap-6 lg:grid-cols-[3fr_2fr] lg:items-start" @submit.prevent="submit">
            <!-- First in the DOM so phones review the items before the fields. -->
            <section class="min-w-0 space-y-3 p-1 lg:sticky lg:top-24 lg:order-2 lg:max-h-[calc(100vh-7rem)] lg:overflow-y-auto">
                <ul class="divide-y rounded-2xl border">
                    <li v-for="(item, i) in cart" :key="item.variant_id" class="p-3">
                        <div class="flex items-center gap-2">
                            <ProductThumb :variant="item.variant_id" :size="48" />
                            <span class="min-w-0 flex-1 text-sm break-words">{{ quote?.lines[i]?.name ?? item.name }}</span>
                            <input v-model.number="item.qty" type="number" min="1" max="10" class="h-11 w-16 rounded-lg border border-input bg-background px-2" :aria-label="t('shop.checkout.qty')" />
                            <span v-if="quote?.lines[i]" class="w-20 text-right text-sm">৳{{ quote.lines[i].line_total }}</span>
                            <button type="button" class="size-11 shrink-0 rounded-full" :aria-label="t('shop.checkout.remove')" @click="removeFromCart(i)">✕</button>
                        </div>
                        <p v-if="lineError(i)" class="mt-1 text-sm text-destructive">{{ lineError(i) }}</p>
                    </li>
                </ul>
                <label class="block text-sm">{{ t('shop.checkout.coupon') }}
                    <input :value="coupon" maxlength="40" :class="field" @change="coupon = ($event.target as HTMLInputElement).value.trim()" />
                </label>
                <p v-if="quoteErrors.coupon || errors.coupon" class="text-sm text-destructive">{{ quoteErrors.coupon?.[0] ?? errors.coupon }}</p>
                <p v-if="quoteErrors.form" class="text-sm text-destructive">{{ quoteErrors.form[0] }}</p>

                <dl v-if="quote" class="space-y-1 rounded-2xl border p-4 text-sm">
                    <div class="flex justify-between"><dt>{{ t('shop.checkout.subtotal') }}</dt><dd>৳{{ quote.subtotal }}</dd></div>
                    <div v-if="quote.discount_total" class="flex justify-between"><dt>{{ t('shop.checkout.discount') }}</dt><dd>−৳{{ quote.discount_total }}</dd></div>
                    <div v-if="quote.tax_total" class="flex justify-between"><dt>{{ t('shop.checkout.tax') }}</dt><dd>৳{{ quote.tax_total }}</dd></div>
                    <div class="flex justify-between"><dt>{{ t('shop.checkout.delivery') }}</dt><dd>৳{{ quote.delivery_charge }}</dd></div>
                    <div class="flex justify-between text-base font-semibold"><dt>{{ t('shop.checkout.total') }}</dt><dd class="text-primary">৳{{ quote.total }}</dd></div>
                    <template v-if="preorder">
                        <div class="flex justify-between font-semibold"><dt>{{ t('shop.checkout.payNow') }}</dt><dd>৳{{ deposit }}</dd></div>
                        <div class="flex justify-between"><dt>{{ t('shop.checkout.balance') }}</dt><dd>৳{{ Math.round((quote.total - deposit) * 100) / 100 }}</dd></div>
                    </template>
                </dl>
            </section>

            <section class="min-w-0 space-y-4 lg:order-1">
                <div :class="card">
                    <h2 class="text-lg font-semibold">{{ t('shop.checkout.delivery') }}</h2>
                    <div v-for="key in ['name', 'phone', 'address', 'thana', 'district'] as const" :key="key">
                        <label class="block text-sm">{{ t(`shop.checkout.${key}`) }} <span v-if="key === 'thana' || key === 'district'" class="text-muted-foreground">({{ t('shop.checkout.optional') }})</span>
                            <input v-model="form[key]" :type="key === 'phone' ? 'tel' : 'text'" :maxlength="{ name: 120, phone: 20, address: 150, thana: 50, district: 50 }[key]" :required="key !== 'thana' && key !== 'district'" :class="field" />
                        </label>
                        <p v-if="errors[key]" class="text-sm text-destructive">{{ errors[key] }}</p>
                    </div>
                    <fieldset class="grid gap-2 text-sm sm:grid-cols-2">
                        <legend class="mb-1">{{ t('shop.checkout.zone') }}</legend>
                        <label v-for="z in ['inside', 'outside']" :key="z" :class="choice"><input v-model="form.zone" type="radio" :value="z" class="accent-primary" /> {{ t(`shop.checkout.${z}`) }}</label>
                    </fieldset>
                </div>

                <div :class="card">
                    <h2 class="text-lg font-semibold">{{ t('shop.checkout.payment') }}</h2>
                    <fieldset class="space-y-2 text-sm">
                        <legend class="sr-only">{{ t('shop.checkout.payment') }}</legend>
                        <label v-for="m in payable" :key="m" :class="choice"><input v-model="form.payment_method" type="radio" :value="m" class="accent-primary" /> {{ t(`shop.checkout.methods.${m}`) }}</label>
                        <p v-if="!payable.length" class="text-destructive">{{ t('shop.checkout.noMethods') }}</p>
                        <p v-if="errors.payment_method" class="text-destructive">{{ errors.payment_method }}</p>
                    </fieldset>

                    <div v-if="online" class="space-y-3 rounded-lg bg-muted p-3">
                        <p class="text-sm">{{ t('shop.checkout.sendTo', { amount: quote ? `৳${quote.deposit ?? quote.total}` : '' }) }}</p>
                        <p class="font-semibold break-words whitespace-pre-line">{{ payment[form.payment_method] }}</p>
                        <p class="text-sm">{{ t('shop.checkout.payLater') }}</p>
                        <FileDrop accept="image/jpeg,image/png,image/webp" :max-mb="5" :label="t('shop.checkout.screenshot')" @change="form.screenshot = $event[0] ?? null" />
                        <p v-if="errors.screenshot" class="text-sm text-destructive">{{ errors.screenshot }}</p>
                        <label class="block text-sm">{{ t('shop.checkout.trx') }}<input v-model="form.trx_id" maxlength="40" :class="field" /></label>
                        <label class="block text-sm">{{ t('shop.checkout.sender') }}<input v-model="form.sender" type="tel" maxlength="20" :class="field" /></label>
                    </div>
                </div>

                <input v-model="form.website" type="text" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute -left-[9999px]" />
                <dl v-if="quote" class="space-y-1 lg:hidden">
                    <div class="flex justify-between font-semibold"><dt>{{ t('shop.checkout.total') }}</dt><dd class="text-primary">৳{{ quote.total }}</dd></div>
                    <div v-if="preorder" class="flex justify-between text-sm font-semibold"><dt>{{ t('shop.checkout.payNow') }}</dt><dd class="text-primary">৳{{ deposit }}</dd></div>
                </dl>
                <button type="submit" class="min-h-12 w-full rounded-full bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-50" :disabled="form.processing || !quote || !payable.length">
                    {{ t('shop.checkout.place') }}
                </button>
            </section>
        </form>
    </ShopLayout>
</template>
