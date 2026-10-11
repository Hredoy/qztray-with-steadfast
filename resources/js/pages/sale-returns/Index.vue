<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; number: string; created_at: string; total: string; invoice: { id: number; invoice_id: string } | null; customer: { name: string } | null }
defineProps<{ returns: { data: Row[] } }>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('saleReturns.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('saleReturns.title')" :description="t('saleReturns.description')" />
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('saleReturns.number') }}</th><th class="p-2">{{ t('saleReturns.invoice') }}</th>
                        <th class="p-2">{{ t('saleReturns.customer') }}</th><th class="p-2">{{ t('saleReturns.date') }}</th><th class="p-2 text-right">{{ t('saleReturns.total') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in returns.data" :key="r.id" class="border-t">
                            <td class="p-2"><Link :href="route('sale-returns.show', r.id)" class="font-medium underline">{{ r.number }}</Link></td>
                            <td class="p-2">{{ r.invoice?.invoice_id }}</td><td class="p-2">{{ r.customer?.name }}</td>
                            <td class="p-2">{{ r.created_at.slice(0, 10) }}</td><td class="p-2 text-right">{{ r.total }}</td>
                        </tr>
                        <tr v-if="!returns.data.length"><td colspan="5" class="text-muted-foreground p-4 text-center">{{ t('saleReturns.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
