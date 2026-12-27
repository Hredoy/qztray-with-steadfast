<script setup lang="ts">
import { clearCart } from '@/lib/cart';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    order: {
        number: string;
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
const onFile = (e: Event) => (form.screenshot = (e.target as HTMLInputElement).files?.[0] ?? null);
const submit = () => form.post(`/o/${props.token}/pay`, { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
const field = 'w-full rounded-lg border bg-background p-2';

onMounted(() => {
    if (new URLSearchParams(location.search).has('placed')) clearCart();
});
</script>

<template>
    <Head :title="order.number" />
    <ShopLayout>
        <div class="mx-auto max-w-lg space-y-4">
            <h1 class="text-2xl font-semibold">{{ t('shop.order.title', { number: order.number }) }}</h1>
            <p class="rounded-lg border p-3">{{ order.stage ? t(`shop.order.stage.${order.stage}`) : t(`shop.order.status.${order.status}`) }}</p>
            <p v-if="order.reject_reason" class="text-red-600">{{ order.reject_reason }}</p>
            <p v-if="order.arrival" class="text-sm">{{ t('shop.arrival', { note: order.arrival }) }}</p>
            <ul v-if="order.parcels.length" class="divide-y rounded-lg border text-sm">
                <li v-for="p in order.parcels" :key="p.courier + p.code" class="flex justify-between p-3"><span>{{ p.courier }}</span><span class="font-mono break-all">{{ p.code }}</span></li>
            </ul>
            <ul class="divide-y rounded-lg border text-sm">
                <li v-for="(item, i) in order.items" :key="i" class="flex justify-between p-3"><span>{{ item.name }} × {{ item.qty }}</span><span>৳{{ item.line_total }}</span></li>
                <li class="flex justify-between p-3"><span>{{ t('shop.checkout.delivery') }}</span><span>৳{{ order.delivery_charge }}</span></li>
                <li class="flex justify-between p-3 font-semibold"><span>{{ t('shop.checkout.total') }}</span><span>৳{{ order.total }}</span></li>
                <template v-if="order.status !== 'rejected' && (order.stage || order.type === 'preorder')">
                    <li class="flex justify-between p-3"><span>{{ t(order.stage ? 'shop.order.paid' : 'shop.order.deposit') }}</span><span>৳{{ order.paid }}</span></li>
                    <li class="flex justify-between p-3 font-semibold"><span>{{ t('shop.order.due') }}</span><span>৳{{ order.due }}</span></li>
                </template>
            </ul>
            <p class="text-sm">{{ t(`shop.checkout.methods.${order.payment_method}`) }}</p>

            <p v-if="order.proof_pending" class="rounded-lg border p-3 text-sm" role="status">{{ t('shop.order.proofPending') }}</p>
            <p v-if="order.balance_reject_reason" class="text-sm text-red-600">{{ t('shop.order.proofRejected', { reason: order.balance_reject_reason }) }}</p>
            <p v-for="message in errors()" :key="message" class="text-sm text-red-600" role="alert">{{ message }}</p>

            <form v-if="order.can_pay && methods.length" class="space-y-3 rounded-lg border p-3 text-sm" @submit.prevent="submit">
                <h2 class="text-base font-semibold">{{ t('shop.order.payBalance') }}</h2>
                <label v-for="m in methods" :key="m" class="flex items-center gap-2"><input v-model="form.payment_method" type="radio" :value="m" /> {{ t(`shop.checkout.methods.${m}`) }}</label>
                <p>{{ t('shop.checkout.sendTo', { amount: `৳${order.due}` }) }}</p>
                <p class="whitespace-pre-line font-semibold">{{ payment[form.payment_method] }}</p>
                <label class="block">{{ t('shop.checkout.screenshot') }}
                    <input type="file" accept="image/jpeg,image/png,image/webp" required class="mt-1 block w-full" @change="onFile" />
                </label>
                <label class="block">{{ t('shop.checkout.trx') }}<input v-model="form.trx_id" maxlength="40" :class="field" /></label>
                <label class="block">{{ t('shop.checkout.sender') }}<input v-model="form.sender" type="tel" maxlength="20" :class="field" /></label>
                <input v-model="form.website" type="text" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute -left-[9999px]" />
                <button type="submit" class="w-full rounded-lg bg-foreground p-3 font-semibold text-background disabled:opacity-50" :disabled="form.processing">{{ t('shop.order.send') }}</button>
            </form>

            <p class="text-sm text-muted-foreground">{{ t('shop.order.keepLink') }}</p>
        </div>
    </ShopLayout>
</template>
