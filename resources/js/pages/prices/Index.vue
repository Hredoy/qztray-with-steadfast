<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { computed, h, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DataTable from '@/components/app/DataTable.vue';
import FilterBar, { type FilterChip } from '@/components/app/FilterBar.vue';
import FormSection from '@/components/app/FormSection.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

interface Named { id: number; name: string }
interface PList { id: number; code: string; name: string }
interface Row { id: number; sku: string | null; name: string; prices: Record<number, number | null> }
interface Preview { errors: string[]; changes: { variant_id: number; list_id: number; price: number }[]; count: number }

const props = defineProps<{
    lists: PList[]; rows: Row[]; meta: { page: number; per_page: number; total: number };
    filters: Record<string, string | undefined>; zeroCount: number;
    categories: Named[]; brands: Named[]; preview: Preview | null; roundings: string[];
}>();
const { t } = useI18n();
const canEdit = computed(() => !!(usePage().props as any).can?.prices_edit);

const chips = computed<FilterChip[]>(() => [
    { key: 'zero', label: t('prices.zero'), options: [{ value: '1', label: t('prices.zeroChip', { n: props.zeroCount }) }] },
    { key: 'category', label: t('products.category'), options: props.categories.map((c) => ({ value: String(c.id), label: c.name })) },
    { key: 'brand', label: t('products.brand'), options: props.brands.map((b) => ({ value: String(b.id), label: b.name })) },
]);

function save(row: Row, list: PList, e: Event) {
    const el = e.target as HTMLInputElement;
    const old = row.prices[list.id];
    if (el.value === '' || Number(el.value) === old) return;
    router.post(route('prices.update'), { variant_id: row.id, list_id: list.id, price: el.value }, { preserveScroll: true, preserveState: true });
}

const columns = computed<ColumnDef<Row>[]>(() => [
    { id: 'name', header: t('prices.variant'), cell: ({ row }) => h('div', [h('div', row.original.name), h('div', { class: 'text-muted-foreground text-xs' }, row.original.sku ?? ''),
        h(Link, { href: route('prices.history', { variant: row.original.id }), class: 'text-xs underline' }, () => t('prices.hist.viewHistory'))]) },
    ...props.lists.map((l): ColumnDef<Row> => ({
        id: `list_${l.id}`, header: l.name,
        cell: ({ row }) => {
            const v = row.original.prices[l.id];
            const bad = !v || v <= 0;
            if (!canEdit.value) return v ? h(MoneyText, { amount: v }) : h('span', { class: 'text-muted-foreground' }, '—');
            return h('div', { class: 'flex items-center gap-2' }, [
                h(Input, {
                    type: 'number', step: '0.01', min: 0, defaultValue: v ?? '', placeholder: '—', class: ['h-9 w-28', bad ? 'border-destructive bg-destructive/10' : ''],
                    'aria-label': `${row.original.name} ${l.name}`, onChange: (e: Event) => save(row.original, l, e),
                }),
                bad ? h('span', { class: 'text-destructive text-xs' }, t(v === null ? 'prices.missing' : 'prices.zeroLabel')) : h(MoneyText, { amount: v, class: 'text-muted-foreground text-xs' }),
            ]);
        },
    })),
]);

const copy = useForm({ from: props.lists[0]?.id ?? '', to: props.lists[1]?.id ?? '', percent: 0, rounding: 'none' });
const confirmOpen = ref(false);
const listName = (id: number | string) => props.lists.find((l) => l.id === Number(id))?.name ?? '';
const canCopy = computed(() => copy.from && copy.to && copy.from !== copy.to);
const runCopy = () => copy.post(route('prices.copy'), { preserveScroll: true, onFinish: () => (confirmOpen.value = false) });

const upload = (e: Event) => {
    const el = e.target as HTMLInputElement;
    if (el.files?.[0]) router.post(route('prices.import.preview'), { file: el.files[0] }, { forceFormData: true, preserveScroll: true });
    el.value = '';
};
const applyImport = () => props.preview && router.post(route('prices.import.apply'), { changes: props.preview.changes } as never, { preserveScroll: true });
const sel = 'bg-background h-9 rounded-md border px-2 text-sm';
</script>

<template>
    <Head :title="t('prices.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('prices.title')" :description="t('prices.description')">
                <template #actions>
                    <Button as="a" variant="outline" :href="route('prices.history')">{{ t('prices.hist.history') }}</Button>
                    <Button as="a" variant="outline" :href="route('prices.export')">{{ t('prices.export') }}</Button>
                    <label v-if="canEdit" class="text-sm"><span class="sr-only">{{ t('prices.import') }}</span>
                        <Input type="file" accept=".xlsx" :aria-label="t('prices.import')" @change="upload" />
                    </label>
                </template>
            </PageHeader>

            <p v-if="!canEdit" class="text-muted-foreground text-sm" role="status">{{ t('prices.hist.readOnly') }}</p>
            <FormSection v-if="preview && canEdit" :title="t('prices.importPreview')">
                <ul v-if="preview.errors.length" class="text-destructive list-disc pl-5 text-sm" role="alert">
                    <li v-for="(e, i) in preview.errors" :key="i">{{ e }}</li>
                </ul>
                <p v-else class="text-sm">{{ t('prices.importReady', { n: preview.count }) }}</p>
                <div><Button :disabled="!!preview.errors.length || !preview.count" @click="applyImport">{{ t('prices.applyImport') }}</Button></div>
            </FormSection>

            <FormSection v-if="canEdit" :title="t('prices.copyTitle')">
                <div class="flex flex-wrap items-end gap-3">
                    <label class="grid gap-1 text-sm">{{ t('prices.from') }}
                        <select v-model="copy.from" :class="sel"><option v-for="l in lists" :key="l.id" :value="l.id">{{ l.name }}</option></select></label>
                    <label class="grid gap-1 text-sm">{{ t('prices.to') }}
                        <select v-model="copy.to" :class="sel"><option v-for="l in lists" :key="l.id" :value="l.id">{{ l.name }}</option></select></label>
                    <label class="grid gap-1 text-sm">{{ t('prices.percent') }}
                        <Input v-model="copy.percent" type="number" step="0.01" class="h-9 w-28" /></label>
                    <label class="grid gap-1 text-sm">{{ t('prices.rounding') }}
                        <select v-model="copy.rounding" :class="sel"><option v-for="r in roundings" :key="r" :value="r">{{ t(`prices.roundings.${r}`) }}</option></select></label>
                    <Button :disabled="!canCopy" @click="confirmOpen = true">{{ t('prices.copy') }}</Button>
                </div>
                <p v-if="copy.errors.from || copy.errors.percent" class="text-destructive text-sm">{{ copy.errors.from ?? copy.errors.percent }}</p>
            </FormSection>
            <ConfirmDialog v-model:open="confirmOpen" :title="t('prices.confirmTitle')" :loading="copy.processing"
                :description="t('prices.confirmBody', { from: listName(copy.from), to: listName(copy.to), percent: copy.percent })" @confirm="runCopy" />

            <FilterBar :filters="filters" :chips="chips" />
            <DataTable :columns="columns" :rows="rows" :page="meta.page" :per-page="meta.per_page" :total="meta.total" />
        </div>
    </AppLayout>
</template>
