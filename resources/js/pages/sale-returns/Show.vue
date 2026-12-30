<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps<{
    saleReturn: {
        id: number; number: string; reason: string | null; created_at: string; total: number; refund_method: string; refund_amount: number;
        invoice: { id: number; invoice_id: string } | null; customer: { id: number; name: string } | null;
        items: { name: string; qty: number; unit_price: number; total: number; condition: string }[];
    };
}>();
const { t } = useI18n();
</script>

<template>
    <Head :title="saleReturn.number" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="saleReturn.number" :description="saleReturn.customer?.name">
                <template #actions><Button as-child><a :href="route('sale-returns.pdf', saleReturn.id)">{{ t('saleReturns.creditNote') }}</a></Button></template>
            </PageHeader>
            <dl class="grid gap-1 text-sm">
                <div><dt class="text-muted-foreground inline">{{ t('saleReturns.invoice') }}: </dt><dd class="inline"><Link v-if="saleReturn.invoice" :href="`/invoices/${saleReturn.invoice.id}`" class="underline">{{ saleReturn.invoice.invoice_id }}</Link></dd></div>
                <div><dt class="text-muted-foreground inline">{{ t('saleReturns.date') }}: </dt><dd class="inline">{{ saleReturn.created_at }}</dd></div>
                <div><dt class="text-muted-foreground inline">{{ t('saleReturns.refund') }}: </dt><dd class="inline">{{ saleReturn.refund_method }} {{ saleReturn.refund_amount }}</dd></div>
                <div v-if="saleReturn.reason"><dt class="text-muted-foreground inline">{{ t('saleReturns.reason') }}: </dt><dd class="inline">{{ saleReturn.reason }}</dd></div>
            </dl>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th class="p-2">{{ t('saleReturns.product') }}</th><th class="p-2">{{ t('saleReturns.qty') }}</th><th class="p-2">{{ t('saleReturns.condition') }}</th><th class="p-2">{{ t('saleReturns.unitPrice') }}</th><th class="p-2 text-right">{{ t('saleReturns.total') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, n) in saleReturn.items" :key="n" class="border-t"><td class="p-2"><ProductThumb :variant="i.product_variant_id" class="mr-2" />{{ i.name }}</td><td class="p-2">{{ i.qty }}</td><td class="p-2">{{ t(`saleReturns.${i.condition}`) }}</td><td class="p-2">{{ i.unit_price }}</td><td class="p-2 text-right">{{ i.total }}</td></tr>
                        <tr class="border-t font-medium"><td class="p-2" colspan="4">{{ t('saleReturns.total') }}</td><td class="p-2 text-right">{{ saleReturn.total }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
