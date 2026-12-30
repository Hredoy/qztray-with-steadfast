<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Item { id: number; name: string; qty: number; returnable: number; unit: number }
const props = defineProps<{
    invoice: { id: number; invoice_id: string; grand_total: number; paid_amount: number; has_customer: boolean };
    refundOnly: boolean;
    items: Item[];
    accounts: { id: number; name: string }[];
}>();
const { t } = useI18n();
const form = useForm({
    invoice_id: props.invoice.id,
    reason: '',
    refund_method: 'none',
    refund_amount: '' as number | '',
    cash_account_id: '' as number | '',
    amount: '' as number | '',
    items: Object.fromEntries(props.items.map((i) => [i.id, { qty: 0, condition: 'restock' }])) as Record<number, { qty: number; condition: string }>,
});
const err = (k: string) => (form.errors as Record<string, string>)[k];
const inp = 'bg-background h-9 rounded-md border px-2 text-sm';
</script>

<template>
    <Head :title="t('saleReturns.new')" />
    <AppLayout>
        <form class="flex flex-1 flex-col gap-4 p-4" @submit.prevent="form.post(route('sale-returns.store'))">
            <PageHeader :title="t('saleReturns.new')" :description="invoice.invoice_id" />
            <p v-if="err('invoice')" class="text-destructive text-sm">{{ err('invoice') }}</p>
            <p v-if="err('items')" class="text-destructive text-sm">{{ err('items') }}</p>
            <template v-if="refundOnly">
                <p class="text-muted-foreground text-sm">{{ t('saleReturns.refundOnlyNote') }}</p>
                <label class="grid max-w-xs gap-1 text-sm">{{ t('saleReturns.amount') }}
                    <input v-model.number="form.amount" type="number" min="0" step="0.01" :class="inp" />
                    <span v-if="err('amount')" class="text-destructive text-xs">{{ err('amount') }}</span>
                </label>
            </template>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('saleReturns.product') }}</th><th class="p-2">{{ t('saleReturns.unitPrice') }}</th><th class="p-2">{{ t('saleReturns.sold') }}</th>
                        <th class="p-2">{{ t('saleReturns.returnable') }}</th><th class="p-2">{{ t('saleReturns.qty') }}</th><th class="p-2">{{ t('saleReturns.condition') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="i in items" :key="i.id" class="border-t">
                            <td class="p-2"><ProductThumb :variant="i.product_variant_id" class="mr-2" />{{ i.name }}</td><td class="p-2">{{ i.unit }}</td><td class="p-2">{{ i.qty }}</td><td class="p-2">{{ i.returnable }}</td>
                            <td class="p-2">
                                <input v-model.number="form.items[i.id].qty" type="number" min="0" :max="i.returnable" :class="[inp, 'w-24']" />
                                <div v-if="err(`items.${i.id}`)" class="text-destructive text-xs">{{ err(`items.${i.id}`) }}</div>
                            </td>
                            <td class="p-2">
                                <select v-model="form.items[i.id].condition" :class="inp">
                                    <option value="restock">{{ t('saleReturns.restock') }}</option>
                                    <option value="damaged">{{ t('saleReturns.damaged') }}</option>
                                </select>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="grid gap-1 text-sm sm:col-span-3">{{ t('saleReturns.reason') }}<input v-model="form.reason" :class="inp" /></label>
                <label class="grid gap-1 text-sm">{{ t('saleReturns.refundMethod') }}
                    <select v-model="form.refund_method" :class="inp">
                        <option value="none">{{ t('saleReturns.none') }}</option>
                        <option value="cash_account">{{ t('saleReturns.cashAccount') }}</option>
                        <option v-if="invoice.has_customer" value="customer_credit">{{ t('saleReturns.customerCredit') }}</option>
                    </select>
                    <span v-if="err('refund_method')" class="text-destructive text-xs">{{ err('refund_method') }}</span>
                </label>
                <label v-if="form.refund_method === 'cash_account'" class="grid gap-1 text-sm">{{ t('saleReturns.account') }}
                    <select v-model="form.cash_account_id" :class="inp">
                        <option value="" disabled>-</option>
                        <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                    <span v-if="err('cash_account_id')" class="text-destructive text-xs">{{ err('cash_account_id') }}</span>
                </label>
                <label v-if="form.refund_method !== 'none'" class="grid gap-1 text-sm">{{ t('saleReturns.refundAmount') }}
                    <input v-model.number="form.refund_amount" type="number" min="0" step="0.01" :class="inp" />
                    <span v-if="err('refund_amount')" class="text-destructive text-xs">{{ err('refund_amount') }}</span>
                </label>
            </div>
            <div><Button type="submit" :disabled="form.processing">{{ t('saleReturns.save') }}</Button></div>
        </form>
    </AppLayout>
</template>
