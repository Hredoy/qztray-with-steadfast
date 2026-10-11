<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps<{
    purchase: {
        id: number; supplier: string | null; status: string; editable: boolean; invoice_number: string | null; invoice_date: string | null;
        total_amount: number; amount_paid: number; due: number;
        items: { id: number; name: string; sku: string | null; quantity: number; unit_cost: number; set_cost: boolean; last_cost: number | null; received: number }[];
        costs: { type: string; amount: number }[];
    };
}>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('purchasing.purchase')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="`${t('purchasing.purchase')} #${purchase.id}`" />
            <div class="text-sm">{{ purchase.supplier }} · {{ purchase.invoice_number }} · {{ t(`purchasing.purchaseStatus.${purchase.status}`) }}</div>
            <table class="text-sm">
                <thead><tr><th class="p-2 text-left">{{ t('purchasing.product') }}</th><th class="p-2">{{ t('purchasing.qty') }}</th><th class="p-2">{{ t('purchasing.unitCost') }}</th><th class="p-2">{{ t('purchasing.received') }}</th></tr></thead>
                <tbody>
                    <tr v-for="i in purchase.items" :key="i.id" class="border-t">
                        <td class="p-2">{{ i.name }}</td><td class="p-2 text-center">{{ i.quantity }}</td>
                        <td class="p-2 text-center">{{ i.unit_cost }}</td><td class="p-2 text-center">{{ i.received }}</td>
                    </tr>
                </tbody>
            </table>
            <div class="text-sm">{{ t('purchasing.total') }}: {{ purchase.total_amount }} · {{ t('purchasing.amountPaid') }}: {{ purchase.amount_paid }} · {{ t('purchasing.due') }}: {{ purchase.due }}</div>
            <Link v-if="purchase.editable" :href="route('purchases.edit', purchase.id)" class="w-fit rounded-lg border px-4 py-2 text-sm">{{ t('purchasing.editPurchase') }}</Link>
        </div>
    </AppLayout>
</template>
