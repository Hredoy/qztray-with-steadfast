<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ orderId: number; proofId: number; claimed: number; due: number; booked: boolean; cashAccounts: { id: number; name: string }[] }>();
const { t } = useI18n();
const approve = useForm({ amount: String(Math.min(props.claimed, props.due)), cash_account_id: '' as number | '' });
const reject = useForm({ reason: '' });
const url = `/web-orders/${props.orderId}/proofs/${props.proofId}`;
const messages = () => Object.values({ ...approve.errors, ...reject.errors } as Record<string, string>);

const submit = () => {
    if (confirm(t('shop.webOrders.balanceConfirm', { amount: approve.amount }))) approve.post(`${url}/approve`, { preserveScroll: true });
};
</script>

<template>
    <div class="space-y-3 border-t pt-3">
        <p v-if="booked" role="alert" class="border-destructive text-destructive rounded-lg border p-2">{{ t('shop.webOrders.booked') }}</p>
        <p v-for="message in messages()" :key="message" role="alert" class="text-destructive">{{ message }}</p>
        <form class="space-y-2" @submit.prevent="submit">
            <label class="block">{{ t('shop.webOrders.received') }}<Input v-model="approve.amount" type="number" min="0.01" step="0.01" required /></label>
            <label class="block">
                {{ t('shop.webOrders.account') }}
                <select v-model="approve.cash_account_id" required class="bg-background h-9 w-full rounded-lg border px-2">
                    <option value="">{{ t('shop.webOrders.chooseAccount') }}</option>
                    <option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                </select>
            </label>
            <Button type="submit" :disabled="approve.processing" class="h-11 sm:h-9">{{ t('shop.webOrders.approve') }}</Button>
        </form>
        <form class="space-y-2" @submit.prevent="reject.post(`${url}/reject`, { preserveScroll: true })">
            <label class="block">{{ t('shop.webOrders.reason') }}<Input v-model="reject.reason" maxlength="255" required /></label>
            <Button type="submit" variant="destructive" :disabled="reject.processing" class="h-11 sm:h-9">{{ t('shop.webOrders.reject') }}</Button>
        </form>
    </div>
</template>
