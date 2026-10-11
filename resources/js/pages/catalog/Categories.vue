<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { computed, h, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DataTable from '@/components/app/DataTable.vue';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; name: string; parent_id: number | null; products_count: number; children_count: number }

const props = defineProps<{ rows: Row[] }>();
const { t } = useI18n();
const editing = ref<number | null>(null);
const toDelete = ref<Row | null>(null);
const confirmOpen = ref(false);
const form = useForm({ name: '', parent_id: '' as number | '' });

// Depth-first flatten so children render under their parent with an indent.
const tree = computed(() => {
    const out: (Row & { depth: number })[] = [];
    const walk = (parent: number | null, depth: number) =>
        props.rows.filter((r) => r.parent_id === parent).forEach((r) => { out.push({ ...r, depth }); walk(r.id, depth + 1); });
    walk(null, 0);
    return out;
});

function edit(r: Row) {
    editing.value = r.id;
    form.name = r.name;
    form.parent_id = r.parent_id ?? '';
}
function reset() {
    editing.value = null;
    form.reset();
    form.clearErrors();
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: reset };
    form.transform((d) => ({ ...d, parent_id: d.parent_id === '' ? null : d.parent_id }));
    if (editing.value) form.put(route('categories.update', editing.value), opts);
    else form.post(route('categories.store'), opts);
}
function remove() {
    if (!toDelete.value) return;
    router.delete(route('categories.destroy', toDelete.value.id), { preserveScroll: true, onFinish: () => (confirmOpen.value = false) });
}

const columns = computed<ColumnDef<Row & { depth: number }>[]>(() => [
    { accessorKey: 'name', header: t('catalog.name'), cell: ({ row }) => h('span', { style: { paddingInlineStart: `${row.original.depth * 1.25}rem` } }, row.original.name) },
    { accessorKey: 'products_count', header: t('catalog.categories.products') },
    { accessorKey: 'children_count', header: t('catalog.categories.children') },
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
</script>

<template>
    <Head :title="t('catalog.categories.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('catalog.categories.title')" :description="t('catalog.categories.description')" />
            <FormSection :title="editing ? t('catalog.editTitle') : t('catalog.addTitle')">
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                    <div>
                        <Input v-model="form.name" :placeholder="t('catalog.name')" :aria-label="t('catalog.name')" />
                        <p v-if="form.errors.name" class="text-destructive mt-1 text-sm">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <select v-model="form.parent_id" class="border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm sm:h-9" :aria-label="t('catalog.categories.parent')">
                            <option value="">{{ t('catalog.categories.none') }}</option>
                            <option v-for="c in tree.filter((x) => x.id !== editing)" :key="c.id" :value="c.id">{{ '— '.repeat(c.depth) + c.name }}</option>
                        </select>
                        <p v-if="form.errors.parent_id" class="text-destructive mt-1 text-sm">{{ form.errors.parent_id }}</p>
                    </div>
                    <div class="flex gap-2 sm:col-span-2">
                        <Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button>
                        <Button v-if="editing" type="button" variant="outline" class="h-11 sm:h-9" @click="reset">{{ t('common.actions.cancel') }}</Button>
                    </div>
                </form>
            </FormSection>
            <p v-if="($page.props.errors as Record<string, string>).category" class="text-destructive text-sm">{{ ($page.props.errors as Record<string, string>).category }}</p>
            <DataTable :columns="columns" :rows="tree" />
            <ConfirmDialog v-model:open="confirmOpen" destructive :title="t('catalog.deleteTitle')" :description="toDelete?.name" @confirm="remove" />
        </div>
    </AppLayout>
</template>
