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

interface Row {
    id: number; name: string; price_list_id: number | null; default_discount_percent: string;
    credit_limit: string; terms_days: number; customers_count: number; price_list?: { name: string } | null;
}

defineProps<{ rows: Row[]; priceLists: { id: number; name: string }[] }>();
const { t } = useI18n();
const editing = ref<number | null>(null);
const toDelete = ref<Row | null>(null);
const confirmOpen = ref(false);
const form = useForm({ name: '', price_list_id: '' as number | '', default_discount_percent: 0, credit_limit: 0, terms_days: 0 });

function edit(r: Row) {
    editing.value = r.id;
    form.name = r.name;
    form.price_list_id = r.price_list_id ?? '';
    form.default_discount_percent = Number(r.default_discount_percent);
    form.credit_limit = Number(r.credit_limit);
    form.terms_days = r.terms_days;
}
function reset() {
    editing.value = null;
    form.reset();
    form.clearErrors();
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: reset };
    form.transform((d) => ({ ...d, price_list_id: d.price_list_id === '' ? null : d.price_list_id }));
    if (editing.value) form.put(route('customer-groups.update', editing.value), opts);
    else form.post(route('customer-groups.store'), opts);
}
function remove() {
    if (!toDelete.value) return;
    router.delete(route('customer-groups.destroy', toDelete.value.id), { preserveScroll: true, onFinish: () => (confirmOpen.value = false) });
}

const columns = computed<ColumnDef<Row>[]>(() => [
    { accessorKey: 'name', header: t('customers.groups.name') },
    { id: 'pl', header: t('customers.groups.priceList'), cell: ({ row }) => row.original.price_list?.name ?? t('customers.groups.noPriceList') },
    { accessorKey: 'default_discount_percent', header: t('customers.groups.discount') },
    { accessorKey: 'credit_limit', header: t('customers.groups.creditLimit') },
    { accessorKey: 'terms_days', header: t('customers.groups.termsDays') },
    { accessorKey: 'customers_count', header: t('customers.groups.customers') },
    {
        id: 'actions',
        header: '',
        cell: ({ row }) =>
            h('div', { class: 'flex justify-end gap-2' }, [
                h(Button, { variant: 'outline', size: 'sm', onClick: () => edit(row.original) }, () => t('customers.groups.edit')),
                h(Button, { variant: 'destructive', size: 'sm', onClick: () => { toDelete.value = row.original; confirmOpen.value = true; } }, () => t('customers.groups.delete')),
            ]),
    },
]);
</script>

<template>
    <Head :title="t('customers.groups.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-4 p-4">
            <PageHeader :title="t('customers.groups.title')" :description="t('customers.groups.description')" />
            <FormSection :title="editing ? t('customers.groups.editTitle') : t('customers.groups.addTitle')">
                <form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
                    <div>
                        <Input v-model="form.name" :placeholder="t('customers.groups.name')" :aria-label="t('customers.groups.name')" />
                        <p v-if="form.errors.name" class="text-destructive mt-1 text-sm">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <select v-model="form.price_list_id" class="border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm sm:h-9" :aria-label="t('customers.groups.priceList')">
                            <option value="">{{ t('customers.groups.noPriceList') }}</option>
                            <option v-for="p in priceLists" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                        <p v-if="form.errors.price_list_id" class="text-destructive mt-1 text-sm">{{ form.errors.price_list_id }}</p>
                    </div>
                    <div>
                        <Input v-model.number="form.default_discount_percent" type="number" step="0.01" min="0" max="100" :aria-label="t('customers.groups.discount')" :placeholder="t('customers.groups.discount')" />
                        <p v-if="form.errors.default_discount_percent" class="text-destructive mt-1 text-sm">{{ form.errors.default_discount_percent }}</p>
                    </div>
                    <div>
                        <Input v-model.number="form.credit_limit" type="number" step="0.01" min="0" :aria-label="t('customers.groups.creditLimit')" :placeholder="t('customers.groups.creditLimit')" />
                        <p v-if="form.errors.credit_limit" class="text-destructive mt-1 text-sm">{{ form.errors.credit_limit }}</p>
                    </div>
                    <div>
                        <Input v-model.number="form.terms_days" type="number" min="0" :aria-label="t('customers.groups.termsDays')" :placeholder="t('customers.groups.termsDays')" />
                        <p v-if="form.errors.terms_days" class="text-destructive mt-1 text-sm">{{ form.errors.terms_days }}</p>
                    </div>
                    <div class="flex gap-2 sm:col-span-2 lg:col-span-3">
                        <Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button>
                        <Button v-if="editing" type="button" variant="outline" class="h-11 sm:h-9" @click="reset">{{ t('common.actions.cancel') }}</Button>
                    </div>
                </form>
            </FormSection>
            <p v-if="($page.props.errors as Record<string, string>).group" class="text-destructive text-sm">{{ ($page.props.errors as Record<string, string>).group }}</p>
            <DataTable :columns="columns" :rows="rows" />
            <ConfirmDialog v-model:open="confirmOpen" destructive :title="t('customers.groups.deleteTitle')" :description="toDelete?.name" @confirm="remove" />
        </div>
    </AppLayout>
</template>
