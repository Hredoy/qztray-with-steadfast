<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import axios from 'axios';
import { computed, h, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DataTable from '@/components/app/DataTable.vue';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

interface Opt { id: number; name: string }
interface Rules { brand_id?: number | ''; category_id?: number | ''; status?: string; in_stock?: boolean; price_min?: number | string; price_max?: number | string }
interface Row { id: number; name: string; rules: Rules | null; products_count: number }

defineProps<{ rows: Row[]; brands: Opt[]; categories: Opt[] }>();
const { t } = useI18n();
const editing = ref<number | null>(null);
const toDelete = ref<Row | null>(null);
const confirmOpen = ref(false);
const previewCount = ref<number | null>(null);
const blank = (): { name: string; rules: Rules } => ({ name: '', rules: { brand_id: '', category_id: '', status: '', in_stock: false, price_min: '', price_max: '' } });
const form = useForm(blank());

function edit(r: Row) {
    editing.value = r.id;
    form.name = r.name;
    form.rules = { ...blank().rules, ...(r.rules ?? {}) };
    previewCount.value = null;
}
function reset() {
    editing.value = null;
    form.defaults(blank()).reset();
    form.clearErrors();
    previewCount.value = null;
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: reset };
    if (editing.value) form.put(route('collections.update', editing.value), opts);
    else form.post(route('collections.store'), opts);
}
async function preview() {
    previewCount.value = (await axios.post(route('collections.preview'), { name: form.name || 'x', rules: form.data().rules })).data.count;
}
function remove() {
    if (!toDelete.value) return;
    router.delete(route('collections.destroy', toDelete.value.id), { onFinish: () => (confirmOpen.value = false) });
}

const columns = computed<ColumnDef<Row>[]>(() => [
    { accessorKey: 'name', header: t('catalog.name') },
    { accessorKey: 'products_count', header: t('catalog.collections.count') },
    {
        id: 'actions',
        header: '',
        cell: ({ row }) =>
            h('div', { class: 'flex justify-end gap-2' }, [
                h(Button, { variant: 'outline', size: 'sm', onClick: () => edit(row.original) }, () => t('catalog.edit')),
                h(Button, { variant: 'destructive', size: 'sm', onClick: () => { toDelete.value = row.original; confirmOpen.value = true; } }, () => t('catalog.delete')),
            ]),
    },
]);
const sel = 'border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm sm:h-9';
</script>

<template>
    <Head :title="t('catalog.collections.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('catalog.collections.title')" :description="t('catalog.collections.description')" />
            <FormSection :title="editing ? t('catalog.editTitle') : t('catalog.addTitle')">
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                    <div class="sm:col-span-2">
                        <Input v-model="form.name" :placeholder="t('catalog.name')" :aria-label="t('catalog.name')" />
                        <p v-if="form.errors.name" class="text-destructive mt-1 text-sm">{{ form.errors.name }}</p>
                    </div>
                    <select v-model="form.rules.brand_id" :class="sel" :aria-label="t('catalog.collections.brand')">
                        <option value="">{{ t('catalog.collections.brand') }}: {{ t('catalog.collections.any') }}</option>
                        <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </select>
                    <select v-model="form.rules.category_id" :class="sel" :aria-label="t('catalog.collections.category')">
                        <option value="">{{ t('catalog.collections.category') }}: {{ t('catalog.collections.any') }}</option>
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <select v-model="form.rules.status" :class="sel" :aria-label="t('catalog.collections.status')">
                        <option value="">{{ t('catalog.collections.status') }}: {{ t('catalog.collections.any') }}</option>
                        <option value="active">active</option>
                        <option value="inactive">inactive</option>
                        <option value="draft">draft</option>
                    </select>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.rules.in_stock" type="checkbox" /> {{ t('catalog.collections.inStock') }}</label>
                    <Input v-model="form.rules.price_min" type="number" min="0" step="0.01" :placeholder="t('catalog.collections.priceMin')" :aria-label="t('catalog.collections.priceMin')" />
                    <Input v-model="form.rules.price_max" type="number" min="0" step="0.01" :placeholder="t('catalog.collections.priceMax')" :aria-label="t('catalog.collections.priceMax')" />
                    <div class="flex items-center gap-2 sm:col-span-2">
                        <Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button>
                        <Button type="button" variant="outline" class="h-11 sm:h-9" @click="preview">{{ t('catalog.collections.preview') }}</Button>
                        <Button v-if="editing" type="button" variant="outline" class="h-11 sm:h-9" @click="reset">{{ t('common.actions.cancel') }}</Button>
                        <span v-if="previewCount !== null" class="text-sm">{{ t('catalog.collections.matches', { n: previewCount }) }}</span>
                    </div>
                </form>
            </FormSection>
            <DataTable :columns="columns" :rows="rows" />
            <ConfirmDialog v-model:open="confirmOpen" destructive :title="t('catalog.deleteTitle')" :description="toDelete?.name" @confirm="remove" />
        </div>
    </AppLayout>
</template>
