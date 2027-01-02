<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import FileDrop from '@/components/app/FileDrop.vue';
import PushButton from '@/components/PushButton.vue';
import { clearCart } from '@/lib/cart';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    order: {
        number: string;
        pay_now: number;
        pay_by: string | null;
        expired: boolean;
        status: string;
        type: string;
        stage: string | null;
        payment_method: string;
        reject_reason: string | null;
        items: { name: string; qty: number; line_total: number }[];
        delivery_charge: number;
        total: number;
        paid: number;
        due: number;
        arrival: string | null;
        parcels: { courier: string; code: string | null }[];
        proof_pending: boolean;
        balance_reject_reason: string | null;
        can_pay: boolean;
    };
    methods: string[];
    payment: Record<string, any>;
    token: string;
}>();

const { t } = useI18n();
const form = useForm({ payment_method: props.methods[0] ?? '', trx_id: '', sender: '', screenshot: null as File | null, website: '' });
const errors = () => Object.values(form.errors as Record<string, string>);
const submit = () => form.post(`/o/${props.token}/pay`, { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
const field = 'min-h-11 w-full rounded-lg border border-input bg-background px-3 py-2';
const choice = 'flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 has-[:checked]:border-primary has-[:checked]:bg-primary/10';
const failed = computed(() => ['rejected', 'cancelled'].includes(props.order.status) || ['returned', 'cancelled'].includes(props.order.stage ?? ''));

onMounted(() => {
    if (new URLSearchParams(location.search).has('placed')) clearCart();
});
</script>

<template>
    <Head :title="order.number" />
    <ShopLayout>
        <div class="mx-auto max-w-2xl space-y-4">
            <h1 class="text-2xl font-semibold break-words">{{ t('shop.order.title', { number: order.number }) }}</h1>
            <p class="rounded-2xl p-4 font-medium" :class="failed ? 'bg-destructive/10' : 'bg-primary/10'">{{ order.expired ? t('shop.order.expired') : order.pay_by ? t('shop.order.payWithin', { time: new Date(order.pay_by).toLocaleString() }) : order.stage ? t(`shop.order.stage.${order.stage}`) : t(`shop.order.status.${order.status}`) }}</p>
            <p v-if="order.reject_reason" class="text-destructive">{{ order.reject_reason }}</p>
            <p v-if="order.arrival" class="text-sm">{{ t('shop.arrival', { note: order.arrival }) }}</p>
            <PushButton v-if="!failed" url="/push/device" :order-token="token" switches />
            <ul v-if="order.parcels.length" class="divide-y rounded-2xl border text-sm">
                <li v-for="p in order.parcels" :key="p.courier + p.code" class="flex justify-between p-3"><span>{{ p.courier }}</span><span class="font-mono break-all">{{ p.code }}</span></li>
            </ul>
            <ul class="divide-y rounded-2xl border text-sm">
                <li v-for="(item, i) in order.items" :key="i" class="flex items-center justify-between gap-3 p-3"><span class="flex min-w-0 items-center gap-2"><ProductThumb :variant="item.product_variant_id" :size="48" />{{ item.name }} × {{ item.qty }}</span><span>৳{{ item.line_total }}</span></li>
                <li class="flex justify-between p-3"><span>{{ t('shop.checkout.delivery') }}</span><span>৳{{ order.delivery_charge }}</span></li>
                <li class="flex justify-between p-3 font-semibold"><span>{{ t('shop.checkout.total') }}</span><span>৳{{ order.total }}</span></li>
                <template v-if="order.status !== 'rejected' && (order.stage || order.type === 'preorder')">
                    <li class="flex justify-between p-3"><span>{{ t(order.stage ? 'shop.order.paid' : 'shop.order.deposit') }}</span><span>৳{{ order.paid }}</span></li>
                    <li class="flex justify-between bg-primary/10 p-3 text-lg font-bold"><span>{{ t('shop.order.due') }}</span><span class="text-primary">৳{{ order.due }}</span></li>
                </template>
            </ul>
            <p class="rounded-2xl border p-4 text-sm font-medium">{{ t(`shop.checkout.methods.${order.payment_method}`) }}</p>

            <p v-if="order.proof_pending" class="rounded-2xl border p-4 text-sm" role="status">{{ t('shop.order.proofPending') }}</p>
            <p v-if="order.balance_reject_reason" class="text-sm text-destructive">{{ t('shop.order.proofRejected', { reason: order.balance_reject_reason }) }}</p>
            <p v-for="message in errors()" :key="message" class="text-sm text-destructive" role="alert">{{ message }}</p>

            <form v-if="order.can_pay && methods.length" class="space-y-3 rounded-2xl border p-4 text-sm" @submit.prevent="submit">
                <h2 class="text-base font-semibold">{{ t(order.status === 'pending' ? 'shop.order.payFirst' : 'shop.order.payBalance') }}</h2>
                <label v-for="m in methods" :key="m" :class="choice"><input v-model="form.payment_method" type="radio" :value="m" class="accent-primary" /> {{ t(`shop.checkout.methods.${m}`) }}</label>
                <p>{{ t('shop.checkout.sendTo', { amount: `৳${order.pay_now}` }) }}</p>
                <p class="font-semibold break-words whitespace-pre-line">{{ payment[form.payment_method] }}</p>
                <FileDrop accept="image/jpeg,image/png,image/webp" :max-mb="5" :label="t('shop.checkout.screenshot')" @change="form.screenshot = $event[0] ?? null" />
                <label class="block">{{ t('shop.checkout.trx') }}<input v-model="form.trx_id" maxlength="40" :class="field" /></label>
                <label class="block">{{ t('shop.checkout.sender') }}<input v-model="form.sender" type="tel" maxlength="20" :class="field" /></label>
                <input v-model="form.website" type="text" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute -left-[9999px]" />
                <button type="submit" class="min-h-12 w-full rounded-full bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-50" :disabled="form.processing || !form.screenshot">{{ t('shop.order.send') }}</button>
            </form>

            <p class="text-sm text-muted-foreground">{{ t('shop.order.keepLink') }}</p>
        </div>
    </ShopLayout>
</template>
