<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import QuotationStatus from '@/components/app/QuotationStatus.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; number: string; status: string; valid_until: string | null; items_count: number; supplier: { name: string } | null }
const props = defineProps<{
    quotations: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { status?: string | null };
    statuses: string[];
}>();
const { t } = useI18n();
const filter = (s: string) => router.get(route('purchase-quotations.index'), s ? { status: s } : {}, { preserveState: true });
</script>

<template>
    <Head :title="t('purchasing.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('purchasing.title')" :description="t('purchasing.description')">
                <template #actions><Button as-child><Link :href="route('purchase-quotations.create')">{{ t('purchasing.new') }}</Link></Button></template>
            </PageHeader>
            <div class="flex flex-wrap gap-2" role="group">
                <Button size="sm" :variant="!props.filters.status ? 'default' : 'outline'" @click="filter('')">{{ t('purchasing.open') }}</Button>
                <Button size="sm" :variant="props.filters.status === 'all' ? 'default' : 'outline'" @click="filter('all')">{{ t('purchasing.all') }}</Button>
                <Button v-for="s in statuses" :key="s" size="sm" :variant="props.filters.status === s ? 'default' : 'outline'" @click="filter(s)">{{ t(`purchasing.status.${s}`) }}</Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('purchasing.number') }}</th><th class="p-2">{{ t('purchasing.supplier') }}</th>
                        <th class="p-2">{{ t('purchasing.items') }}</th><th class="p-2">{{ t('purchasing.validUntil') }}</th><th class="p-2"></th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="q in quotations.data" :key="q.id" class="border-t">
                            <td class="p-2"><Link :href="route('purchase-quotations.show', q.id)" class="font-medium underline">{{ q.number }}</Link> <QuotationStatus :status="q.status" /></td>
                            <td class="p-2">{{ q.supplier?.name }}</td>
                            <td class="p-2">{{ t('purchasing.itemCount', { n: q.items_count }) }}</td>
                            <td class="p-2">{{ q.valid_until ?? '—' }}</td>
                            <td class="p-2 text-right"><Link :href="route('purchase-quotations.show', q.id)">{{ t('purchasing.view') }}</Link></td>
                        </tr>
                        <tr v-if="!quotations.data.length"><td colspan="5" class="text-muted-foreground p-4 text-center">{{ t('purchasing.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
