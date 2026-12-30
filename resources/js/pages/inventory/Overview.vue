<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { h } from 'vue';
import { useI18n } from 'vue-i18n';
import DataTable from '@/components/app/DataTable.vue';
import FilterBar from '@/components/app/FilterBar.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; name: string; variant_name: string | null; sku: string | null; cost_price: number; on_hand: number; reserved: number; available: number; damaged: number }

defineProps<{
    rows: { data: Row[]; current_page: number; per_page: number; total: number };
    filters: { search?: string; low?: string };
    lowStock: number;
}>();
const { t } = useI18n();

const num = (k: keyof Row) => ({ accessorKey: k, header: () => t(`inventory.overview.${k}`), cell: ({ row }: { row: { original: Row } }) => h('span', { class: 'tabular-nums' }, String(row.original[k])) });
const columns: ColumnDef<Row, any>[] = [
    { id: 'product', header: () => t('inventory.overview.product'), cell: ({ row }) => h('span', { class: 'flex items-center gap-2' }, [h(ProductThumb, { variant: row.original.id, size: 36 }), `${row.original.name}${row.original.variant_name ? ` - ${row.original.variant_name}` : ''}`]) },
    { accessorKey: 'sku', header: () => t('inventory.count.sku') },
    num('on_hand'), num('reserved'), num('available'), num('damaged'),
    { accessorKey: 'cost_price', header: () => t('inventory.overview.cost_price'), cell: ({ row }) => h(MoneyText, { amount: row.original.cost_price }) },
];
</script>

<template>
    <Head :title="t('inventory.overview.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('inventory.overview.title')" :description="t('inventory.overview.description')" />
            <FilterBar :filters="filters" :chips="[{ key: 'low', label: t('inventory.overview.lowFilter'), options: [{ value: '1', label: t('inventory.overview.low', { n: lowStock }) }] }]" />
            <DataTable :columns="columns" :rows="rows.data" :page="rows.current_page" :per-page="rows.per_page" :total="rows.total" />
        </div>
    </AppLayout>
</template>
