<script setup lang="ts">
import { fixed } from '@/lib/img';
import FileDrop from '@/components/app/FileDrop.vue';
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

interface Row { id: number; name: string; rate?: string; image_url?: string | null }

const props = defineProps<{ kind: 'brands' | 'units' | 'taxes'; rows: Row[] }>();
const { t } = useI18n();
const isTax = computed(() => props.kind === 'taxes');
const editing = ref<number | null>(null);
const toDelete = ref<Row | null>(null);
const confirmOpen = ref(false);
const form = useForm({ name: '', rate: '', image: null as File | null, remove_image: false });
const isBrand = computed(() => props.kind === 'brands');
const current = ref<string | null>(null);
const fileKey = ref(0);
const pick = (files: File[]) => (form.image = files[0] ?? null);

function edit(r: Row) {
    editing.value = r.id;
    form.name = r.name;
    form.rate = r.rate ?? '';
    form.image = null;
    form.remove_image = false;
    current.value = r.image_url ?? null;
    fileKey.value++;
}
function reset() {
    editing.value = null;
    form.reset();
    current.value = null;
    fileKey.value++;
    form.clearErrors();
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: reset };
    form.transform((d) => (editing.value ? { ...d, _method: 'put' } : d));
    if (editing.value) form.post(route(`${props.kind}.update`, editing.value), opts);
    else form.post(route(`${props.kind}.store`), opts);
}
function remove() {
    if (!toDelete.value) return;
    router.delete(route(`${props.kind}.destroy`, toDelete.value.id), { onFinish: () => (confirmOpen.value = false) });
}

const columns = computed<ColumnDef<Row>[]>(() => [
    { accessorKey: 'name', header: t('catalog.name'), cell: ({ row }) => h('span', { class: 'flex items-center gap-2' }, [row.original.image_url ? h('img', { src: row.original.image_url, alt: '', class: 'size-8 rounded object-cover' }) : null, row.original.name]) },
    ...(isTax.value ? [{ accessorKey: 'rate', header: t('catalog.rate') } as ColumnDef<Row>] : []),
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
    <Head :title="t(`catalog.${kind}.title`)" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t(`catalog.${kind}.title`)" :description="t(`catalog.${kind}.description`)" />
            <FormSection :title="editing ? t('catalog.editTitle') : t('catalog.addTitle')">
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                    <div>
                        <Input v-model="form.name" :placeholder="t('catalog.name')" :aria-label="t('catalog.name')" />
                        <p v-if="form.errors.name" class="text-destructive mt-1 text-sm">{{ form.errors.name }}</p>
                    </div>
                    <div v-if="isTax">
                        <Input v-model="form.rate" type="number" step="0.01" min="0" max="100" :placeholder="t('catalog.rate')" :aria-label="t('catalog.rate')" />
                        <p v-if="form.errors.rate" class="text-destructive mt-1 text-sm">{{ form.errors.rate }}</p>
                    </div>
                    <div v-if="isBrand" class="flex flex-wrap items-center gap-3 sm:col-span-2">
                        <img v-if="current && !form.remove_image" v-bind="fixed(current, 64)" alt="" class="size-16 rounded-md border object-cover" />
                        <FileDrop :key="fileKey" class="w-full" accept="image/jpeg,image/png,image/webp" :max-mb="4" :label="t('catalog.image')" @change="pick" />
                        <label v-if="current" class="flex min-h-11 items-center gap-2 text-sm sm:min-h-9">
                            <input v-model="form.remove_image" type="checkbox" class="size-4" />
                            {{ t('catalog.removeImage') }}
                        </label>
                        <p v-if="form.errors.image" class="text-destructive w-full text-sm">{{ form.errors.image }}</p>
                    </div>
                    <div class="flex gap-2 sm:col-span-2">
                        <Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button>
                        <Button v-if="editing" type="button" variant="outline" class="h-11 sm:h-9" @click="reset">{{ t('common.actions.cancel') }}</Button>
                    </div>
                </form>
            </FormSection>
            <DataTable :columns="columns" :rows="rows" />
            <ConfirmDialog v-model:open="confirmOpen" destructive :title="t('catalog.deleteTitle')" :description="toDelete?.name" @confirm="remove" />
        </div>
    </AppLayout>
</template>
