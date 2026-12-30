<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps<{
    purchaseReturn: {
        id: number; number: string; returned_at: string; total: number; credit_applied: number; notes: string | null;
        supplier: { id: number; name: string } | null; purchase: { id: number; invoice_number: string | null } | null;
        items: { name: string; quantity: number; unit_cost: number; total: number }[];
    };
}>();
const { t } = useI18n();
</script>

<template>
    <Head :title="purchaseReturn.number" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="purchaseReturn.number" :description="purchaseReturn.supplier?.name" />
            <dl class="grid gap-1 text-sm">
                <div><dt class="text-muted-foreground inline">{{ t('purchaseReturns.purchase') }}: </dt><dd class="inline"><Link v-if="purchaseReturn.purchase" :href="route('purchase-imports.show', purchaseReturn.purchase.id)" class="underline">{{ purchaseReturn.purchase.invoice_number ?? `#${purchaseReturn.purchase.id}` }}</Link></dd></div>
                <div><dt class="text-muted-foreground inline">{{ t('purchaseReturns.date') }}: </dt><dd class="inline">{{ purchaseReturn.returned_at }}</dd></div>
                <div><dt class="text-muted-foreground inline">{{ t('purchaseReturns.credit') }}: </dt><dd class="inline">{{ purchaseReturn.total }} ({{ t('purchaseReturns.appliedToDue') }}: {{ purchaseReturn.credit_applied }})</dd></div>
                <div v-if="purchaseReturn.notes"><dt class="text-muted-foreground inline">{{ t('purchaseReturns.notes') }}: </dt><dd class="inline">{{ purchaseReturn.notes }}</dd></div>
            </dl>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th class="p-2">{{ t('purchaseReturns.product') }}</th><th class="p-2">{{ t('purchaseReturns.qty') }}</th><th class="p-2">{{ t('purchaseReturns.unitCost') }}</th><th class="p-2 text-right">{{ t('purchaseReturns.total') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, n) in purchaseReturn.items" :key="n" class="border-t"><td class="p-2"><ProductThumb :variant="i.product_variant_id" class="mr-2" />{{ i.name }}</td><td class="p-2">{{ i.quantity }}</td><td class="p-2">{{ i.unit_cost }}</td><td class="p-2 text-right">{{ i.total }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
