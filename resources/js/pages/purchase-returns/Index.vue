<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; number: string; returned_at: string; total: string; supplier: { name: string } | null; purchase_import: { invoice_number: string | null; id: number } | null }
defineProps<{ returns: { data: Row[] } }>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('purchaseReturns.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('purchaseReturns.title')" :description="t('purchaseReturns.description')">
                <template #actions><Button as-child><Link :href="route('purchase-returns.create')">{{ t('purchaseReturns.new') }}</Link></Button></template>
            </PageHeader>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('purchaseReturns.number') }}</th><th class="p-2">{{ t('purchaseReturns.supplier') }}</th>
                        <th class="p-2">{{ t('purchaseReturns.purchase') }}</th><th class="p-2">{{ t('purchaseReturns.date') }}</th><th class="p-2 text-right">{{ t('purchaseReturns.total') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in returns.data" :key="r.id" class="border-t">
                            <td class="p-2"><Link :href="route('purchase-returns.show', r.id)" class="font-medium underline">{{ r.number }}</Link></td>
                            <td class="p-2">{{ r.supplier?.name }}</td>
                            <td class="p-2">{{ r.purchase_import?.invoice_number ?? `#${r.purchase_import?.id}` }}</td>
                            <td class="p-2">{{ r.returned_at }}</td><td class="p-2 text-right">{{ r.total }}</td>
                        </tr>
                        <tr v-if="!returns.data.length"><td colspan="5" class="text-muted-foreground p-4 text-center">{{ t('purchaseReturns.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
