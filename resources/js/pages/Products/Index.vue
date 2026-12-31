<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { ChevronRight } from 'lucide-vue-next';
import { computed, h, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DataTable from '@/components/app/DataTable.vue';
import FilterBar, { type FilterChip } from '@/components/app/FilterBar.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface Variant { id: number; variant_name: string | null; sku: string | null; cost_price: number; sale_price: number; stock: number }
interface Product {
    id: number; name: string; sku: string | null; status: string; category: string | null;
    image_path: string | null; total_stock: number; variants: Variant[];
}
interface Named { id: number; name: string }

const props = defineProps<{
    products: { data: Product[]; current_page: number; per_page: number; total: number };
    filters: Record<string, string | undefined>;
    categories: Named[];
    brands: Named[];
    canDelete: boolean;
}>();
const { t } = useI18n();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: route('dashboard') },
    { title: 'Products', href: route('products.index') },
];

const chips = computed<FilterChip[]>(() => [
    { key: 'category_id', label: t('products.category'), options: props.categories.map((c) => ({ value: String(c.id), label: c.name })) },
    { key: 'brand_id', label: t('products.brand'), options: props.brands.map((b) => ({ value: String(b.id), label: b.name })) },
    { key: 'status', label: t('products.status'), options: [...['active', 'inactive'].map((s) => ({ value: s, label: t(`products.${s}`) })), { value: 'all', label: t('products.list.statusAll') }] },
    { key: 'stock', label: t('products.stock'), options: ['in', 'low', 'out'].map((s) => ({ value: s, label: t(`products.list.stock_${s}`) })) },
    { key: 'sort', label: t('products.list.sort'), options: ['name', 'stock', 'price', 'newest'].map((s) => ({ value: s, label: t(`products.list.sort_${s}`) })) },
]);

const expanded = ref<number[]>([]);
const selected = ref<number[]>([]);
const toggle = (list: typeof expanded, id: number) => {
    list.value = list.value.includes(id) ? list.value.filter((i) => i !== id) : [...list.value, id];
};
const toggleRow = (id: number) => toggle(selected, id);
const allSelected = computed(() => props.products.data.length > 0 && props.products.data.every((p) => selected.value.includes(p.id)));
const toggleAll = () => (selected.value = allSelected.value ? [] : props.products.data.map((p) => p.id));
const money = (v: number | string | null) => Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function variantList(p: Product) {
    return h('ul', { class: 'mt-2 grid gap-1 text-xs' }, p.variants.map((v) =>
        h('li', { key: v.id, class: 'bg-muted/50 flex flex-wrap justify-between gap-x-4 rounded px-2 py-1' }, [
            h('span', v.variant_name ?? t('products.defaultVariant')),
            h('span', { class: 'text-muted-foreground tabular-nums' }, `${t('products.list.stockLabel')}: ${v.stock} · ${t('products.costPrice')}: ${money(v.cost_price)} · ${t('products.salePrice')}: ${money(v.sale_price)}`),
        ])));
}

const columns = computed<ColumnDef<Product>[]>(() => [
    {
        id: 'select',
        header: () => h('input', { type: 'checkbox', class: 'size-5', checked: allSelected.value, 'aria-label': t('products.list.selectAll'), onChange: toggleAll }),
        cell: ({ row }) => h('input', { type: 'checkbox', class: 'size-5', checked: selected.value.includes(row.original.id), 'aria-label': row.original.name, onChange: () => toggleRow(row.original.id) }),
    },
    {
        id: 'name',
        header: t('products.name'),
        cell: ({ row }) => {
            const p = row.original;
            const open = expanded.value.includes(p.id);
            return h('div', [
                h('button', { type: 'button', class: 'inline-flex items-center gap-1 font-medium', 'aria-expanded': open, onClick: () => toggle(expanded, p.id) }, [
                    h(ChevronRight, { class: ['size-4 transition-transform', open ? 'rotate-90' : ''] }), h(ProductThumb, { product: p.id, size: 40, class: 'mx-1' }), p.name,
                ]),
                open ? variantList(p) : null,
            ]);
        },
    },
    { id: 'sku', header: t('products.sku'), cell: ({ row }) => row.original.sku ?? '—' },
    { id: 'category', header: t('products.category'), cell: ({ row }) => row.original.category ?? '—' },
    { id: 'status', header: t('products.status'), cell: ({ row }) => h(StatusBadge, { status: row.original.status }) },
    { id: 'stock', header: t('products.list.stockLabel'), cell: ({ row }) => h('span', { class: ['tabular-nums font-semibold', row.original.total_stock <= 0 ? 'text-destructive' : ''] }, String(row.original.total_stock)) },
    { id: 'actions', header: '', cell: ({ row }) => h('div', { class: 'flex items-center gap-3' }, [
        h(Link, { href: route('products.edit', row.original.id), class: 'underline' }, () => t('catalog.edit')),
        props.canDelete ? h('button', { type: 'button', class: 'text-destructive underline', onClick: () => askDelete([row.original.id], row.original.name) }, t('products.list.delete')) : null,
    ]) },
]);

// Bulk actions
const pending = ref<{ action: 'status' | 'category' | 'delete'; status?: string; category_id?: string; ids: number[]; name?: string } | null>(null);
const confirmOpen = ref(false);
const bulkCategory = ref('');
function ask(p: Omit<NonNullable<typeof pending.value>, 'ids'>) { pending.value = { ...p, ids: selected.value }; confirmOpen.value = true; }
function askDelete(ids: number[], name?: string) { pending.value = { action: 'delete', ids, name }; confirmOpen.value = true; }
function apply() {
    if (!pending.value) return;
    const { name: _name, ...payload } = pending.value;
    router.post(route('products.bulk'), payload, {
        preserveScroll: true,
        onSuccess: () => (selected.value = []),
        onFinish: () => (confirmOpen.value = false),
    });
}
const confirmText = computed(() => {
    const p = pending.value;
    if (!p) return '';
    if (p.action === 'delete') return t('products.list.deleteBody', { what: p.name ?? t('products.list.selected', { count: p.ids.length }) });
    const what = p.action === 'status' ? t(`products.${p.status}`) : (props.categories.find((c) => String(c.id) === p.category_id)?.name ?? '');
    return t('products.list.confirmBody', { count: p.ids.length, what });
});
</script>

<template>
    <Head :title="t('nav.products')" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <PageHeader :title="t('products.list.title')">
                <template #actions>
                    <Button as-child variant="outline"><Link :href="route('products.import')">{{ t('nav.items.productImport') }}</Link></Button>
                    <Button as-child variant="outline"><Link :href="route('products.barcodes')">{{ t('products.list.barcodes') }}</Link></Button>
                    <Button as-child><Link :href="route('products.create')">{{ t('products.newTitle') }}</Link></Button>
                </template>
            </PageHeader>

            <FilterBar :filters="filters" :chips="chips" scan />

            <div v-if="selected.length" class="bg-muted flex flex-wrap items-center gap-2 rounded-lg border p-2" role="region" :aria-label="t('products.list.bulk')">
                <span class="text-sm font-medium">{{ t('products.list.selected', { count: selected.length }) }}</span>
                <Button size="sm" variant="outline" class="h-11 sm:h-8" @click="ask({ action: 'status', status: 'active' })">{{ t('products.list.setActive') }}</Button>
                <Button size="sm" variant="outline" class="h-11 sm:h-8" @click="ask({ action: 'status', status: 'inactive' })">{{ t('products.list.setInactive') }}</Button>
                <select v-model="bulkCategory" class="bg-background h-11 rounded-md border px-2 text-sm sm:h-8" :aria-label="t('products.category')">
                    <option value="">{{ t('products.list.pickCategory') }}</option>
                    <option v-for="c in categories" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                </select>
                <Button size="sm" variant="outline" class="h-11 sm:h-8" :disabled="!bulkCategory" @click="ask({ action: 'category', category_id: bulkCategory })">{{ t('products.list.setCategory') }}</Button>
                <Button v-if="canDelete" size="sm" variant="destructive" class="h-11 sm:h-8" @click="askDelete(selected)">{{ t('products.list.delete') }}</Button>
            </div>

            <DataTable :columns="columns" :rows="products.data" :page="products.current_page" :per-page="products.per_page" :total="products.total">
                <template #mobile-card="{ row }">
                    <div class="flex items-start gap-3">
                        <input type="checkbox" class="mt-1 size-5" :checked="selected.includes(row.id)" :aria-label="row.name" @change="toggleRow(row.id)" />
                        <ProductThumb :product="row.id" :size="56" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <Link :href="route('products.edit', row.id)" class="truncate font-medium underline">{{ row.name }}</Link>
                                <StatusBadge :status="row.status" />
                            </div>
                            <p class="text-muted-foreground text-xs">{{ row.category ?? '—' }} · {{ row.sku ?? '—' }}</p>
                            <p class="text-sm font-semibold" :class="row.total_stock <= 0 ? 'text-destructive' : ''">{{ t('products.list.stockLabel') }}: {{ row.total_stock }}</p>
                            <details class="mt-1 text-xs">
                                <summary class="min-h-11 cursor-pointer py-3">{{ t('products.list.variants', { count: row.variants.length }) }}</summary>
                                <ul class="grid gap-1">
                                    <li v-for="v in row.variants" :key="v.id" class="bg-muted/50 flex flex-wrap justify-between gap-x-3 rounded px-2 py-1">
                                        <span>{{ v.variant_name ?? t('products.defaultVariant') }}</span>
                                        <span class="text-muted-foreground tabular-nums">{{ v.stock }} · {{ money(v.sale_price) }}</span>
                                    </li>
                                </ul>
                            </details>
                            <Button v-if="canDelete" size="sm" variant="outline" class="text-destructive h-11" @click="askDelete([row.id], row.name)">{{ t('products.list.delete') }}</Button>
                        </div>
                    </div>
                </template>
            </DataTable>
        </div>

        <ConfirmDialog v-model:open="confirmOpen" :title="pending?.action === 'delete' ? t('products.list.deleteTitle') : t('products.list.confirmTitle')" :description="confirmText" :destructive="pending?.action === 'delete'" :confirm-label="pending?.action === 'delete' ? t('products.list.delete') : undefined" @confirm="apply" />
    </AppLayout>
</template>
