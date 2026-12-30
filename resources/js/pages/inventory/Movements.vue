<script setup lang="ts">
import { h } from 'vue';
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import DataTable from '@/components/app/DataTable.vue';
import FilterBar from '@/components/app/FilterBar.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; variant_id: number; at: string; name: string; variant_name: string | null; sku: string | null; type: string; qty: number; on_hand_after: number; reason: string | null; user: string | null; ref: string | null }

const props = defineProps<{
    rows: { data: Row[]; current_page: number; per_page: number; total: number };
    filters: { variant?: string; type?: string; from?: string; to?: string };
    types: string[];
}>();
const { t } = useI18n();

const chips = computed(() => [{ key: 'type', label: t('inventory.movements.type'), options: props.types.map((v) => ({ value: v, label: v.replace(/_/g, ' ') })) }]);
const columns: ColumnDef<Row, any>[] = [
    { accessorKey: 'at', header: () => t('inventory.movements.date') },
    { id: 'product', header: () => t('inventory.overview.product'), cell: ({ row }) => h('span', { class: 'flex items-center gap-2' }, [h(ProductThumb, { variant: row.original.variant_id, size: 36 }), `${row.original.name}${row.original.variant_name ? ` - ${row.original.variant_name}` : ''}`]) },
    { accessorKey: 'type', header: () => t('inventory.movements.type'), cell: ({ row }) => row.original.type.replace(/_/g, ' ') },
    { accessorKey: 'qty', header: () => t('inventory.movements.qty') },
    { accessorKey: 'on_hand_after', header: () => t('inventory.movements.after') },
    { accessorKey: 'ref', header: () => t('inventory.movements.ref'), cell: ({ row }) => row.original.ref ?? '—' },
    { accessorKey: 'user', header: () => t('inventory.movements.user'), cell: ({ row }) => row.original.user ?? '—' },
];
</script>

<template>
    <Head :title="t('inventory.movements.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('inventory.movements.title')" :description="t('inventory.movements.description')" />
            <FilterBar :filters="filters" :chips="chips" date-range />
            <DataTable :columns="columns" :rows="rows.data" :page="rows.current_page" :per-page="rows.per_page" :total="rows.total" />
        </div>
    </AppLayout>
</template>
