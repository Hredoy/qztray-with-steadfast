<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import ProductThumb from '@/components/app/ProductThumb.vue';
import ProductSelect, { type LookupVariant } from '@/components/ProductSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; at: string; from: string; to: string; qty: number; reason: string; user: string | null }
type Side = 'from' | 'to';

const props = defineProps<{
    rows: { data: Row[]; current_page: number; per_page: number; total: number };
    available: Record<string, number>;
}>();
const { t } = useI18n();

const form = useForm({ from_variant_id: null as number | null, to_variant_id: null as number | null, qty: '' as number | '', reason: '' });
const picked = reactive<Record<Side, LookupVariant | null>>({ from: null, to: null });
const confirm = ref(false);

const label = (v: LookupVariant) => `${v.name}${v.variant_name ? ` - ${v.variant_name}` : ''}`;
const free = (v: LookupVariant) => props.available[v.variant_id] ?? 0;
function pick(side: Side, v: LookupVariant | null) {
    picked[side] = v;
    form[`${side}_variant_id`] = v?.variant_id ?? null;
    form.clearErrors(`${side}_variant_id`, 'qty');
}

const ready = computed(() => picked.from && picked.to && picked.from.variant_id !== picked.to.variant_id && Number(form.qty) >= 1 && form.reason.trim() !== '');
const submit = () =>
    form.post(route('inventory.transfers.store'), {
        preserveScroll: true,
        onFinish: () => (confirm.value = false),
        onSuccess: () => {
            form.reset();
            picked.from = picked.to = null;
        },
    });

const columns: ColumnDef<Row, any>[] = [
    { accessorKey: 'at', header: () => t('inventory.transfer.date') },
    { accessorKey: 'from', header: () => t('inventory.transfer.from') },
    { accessorKey: 'to', header: () => t('inventory.transfer.to') },
    { accessorKey: 'qty', header: () => t('inventory.transfer.qty') },
    { accessorKey: 'reason', header: () => t('inventory.transfer.reason') },
    { accessorKey: 'user', header: () => t('inventory.transfer.user'), cell: ({ row }) => row.original.user ?? '—' },
];
</script>

<template>
    <Head :title="t('inventory.transfer.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('inventory.transfer.title')" :description="t('inventory.transfer.description')" />

            <form class="flex flex-col gap-4 rounded-lg border p-3" @submit.prevent="confirm = true">
                <div class="grid gap-4 md:grid-cols-2">
                    <fieldset v-for="side in (['from', 'to'] as const)" :key="side">
                        <legend class="mb-1 text-sm font-medium">{{ t(`inventory.transfer.${side}`) }}</legend>
                        <div v-if="picked[side]" class="flex items-center gap-3 rounded-lg border p-2">
                            <ProductThumb :variant="picked[side]!.variant_id" />
                            <div class="min-w-0 flex-1 text-sm">
                                <p class="truncate font-medium">{{ label(picked[side]!) }}</p>
                                <p class="text-muted-foreground">{{ t('inventory.transfer.available', { n: free(picked[side]!) }) }}</p>
                            </div>
                            <Button type="button" variant="outline" size="sm" @click="pick(side, null)">{{ t('inventory.transfer.change') }}</Button>
                        </div>
                        <template v-else>
                            <ProductSelect :countable="side === 'from'" @select="(v) => pick(side, v)" />
                            <p class="text-muted-foreground mt-1 text-xs">{{ t('inventory.transfer.pick') }}</p>
                        </template>
                        <p v-if="form.errors[`${side}_variant_id`]" class="text-destructive mt-1 text-sm" role="alert">{{ form.errors[`${side}_variant_id`] }}</p>
                    </fieldset>
                </div>

                <div class="grid gap-4 md:grid-cols-[10rem_1fr]">
                    <label class="text-sm font-medium">
                        {{ t('inventory.transfer.qty') }}
                        <Input v-model.number="form.qty" type="number" min="1" :max="picked.from ? free(picked.from) : undefined" step="1" inputmode="numeric" class="mt-1" />
                    </label>
                    <label class="text-sm font-medium">
                        {{ t('inventory.transfer.reason') }}
                        <Input v-model="form.reason" maxlength="255" class="mt-1" />
                    </label>
                </div>
                <p v-if="form.errors.qty || form.errors.reason" class="text-destructive text-sm" role="alert">{{ form.errors.qty || form.errors.reason }}</p>

                <div><Button type="submit" :disabled="!ready || form.processing">{{ t('inventory.transfer.submit') }}</Button></div>
            </form>

            <h2 class="font-semibold">{{ t('inventory.transfer.history') }}</h2>
            <DataTable :columns="columns" :rows="rows.data" :page="rows.current_page" :per-page="rows.per_page" :total="rows.total" />

            <ConfirmDialog
                v-model:open="confirm"
                :title="t('inventory.transfer.confirmTitle')"
                :description="picked.from && picked.to ? t('inventory.transfer.confirmBody', { qty: form.qty, from: label(picked.from), to: label(picked.to) }) : ''"
                :confirm-label="t('inventory.transfer.submit')"
                :loading="form.processing"
                @confirm="submit"
            />
        </div>
    </AppLayout>
</template>
