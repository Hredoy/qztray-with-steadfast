<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { computed, h, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DataTable from '@/components/app/DataTable.vue';
import FormSection from '@/components/app/FormSection.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

type Row = Record<string, string | number | null>;
interface Payload { accounts: Row[]; capital: Row[]; supplier_payments: Row[] }
interface Preview { batch_id: string; payload: Payload; errors: string[] }

const props = defineProps<{
    preview: Preview | null;
    accounts: { id: number; name: string; type: string; current_balance: number }[];
    suppliers: { id: number; name: string; due: number }[];
}>();
const { t } = useI18n();
const today = new Date().toISOString().slice(0, 10);
const form = reactive<Payload>({ accounts: [], capital: [], supplier_payments: [] });
const busy = ref(false);
const errors = computed(() => usePage().props.errors ?? {});

const sheets = {
    accounts: () => ({ name: '', type: 'cash_in_hand', opening_balance: '' }),
    capital: () => ({ account: '', type: 'deposit', amount: '', date: today, investor: '' }),
    supplier_payments: () => ({ supplier: '', account: '', amount: '', paid_at: today }),
} as const;
const fields: Record<keyof Payload, [string, string][]> = {
    accounts: [['name', 'name'], ['type', 'type'], ['opening_balance', 'openingBalance']],
    capital: [['account', 'account'], ['type', 'type'], ['amount', 'amount'], ['date', 'date'], ['investor', 'investor']],
    supplier_payments: [['supplier', 'supplier'], ['account', 'account'], ['amount', 'amount'], ['paid_at', 'date']],
};
const inputType = (k: string) => (k === 'date' || k === 'paid_at' ? 'date' : ['amount', 'opening_balance'].includes(k) ? 'number' : 'text');

const finish = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
const runPreview = () => router.post(route('finance.opening-balances.preview'), { payload: JSON.parse(JSON.stringify(form)) }, finish);
const upload = (e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (file) router.post(route('finance.opening-balances.preview'), { file }, { ...finish, forceFormData: true });
};
const apply = () => props.preview && router.post(route('finance.opening-balances.apply'), { batch_id: props.preview.batch_id, payload: props.preview.payload } as never, finish);

const cols = (keys: [string, string][]): ColumnDef<Row>[] =>
    keys.map(([k, label]) => ({
        accessorKey: k,
        header: t(`finance.opening.${label}`),
        cell: ({ row }) => (['amount', 'opening_balance'].includes(k) ? h(MoneyText, { amount: row.original[k] as number }) : String(row.original[k] ?? '')),
    }));
</script>

<template>
    <Head :title="t('finance.opening.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('finance.opening.title')" :description="t('finance.opening.description')">
                <template #actions>
                    <Button as="a" variant="outline" :href="route('finance.opening-balances.template')">{{ t('finance.opening.downloadTemplate') }}</Button>
                    <label class="text-sm"><span class="sr-only">{{ t('finance.opening.upload') }}</span>
                        <Input type="file" accept=".xlsx" :aria-label="t('finance.opening.upload')" @change="upload" />
                    </label>
                </template>
            </PageHeader>

            <FormSection v-for="(list, key) in form" :key="key" :title="t(`finance.opening.${key === 'supplier_payments' ? 'payments' : key}`)">
                <div v-for="(row, i) in list" :key="i" class="grid gap-2 sm:grid-cols-5">
                    <template v-for="[k, label] in fields[key]" :key="k">
                        <select v-if="k === 'type'" v-model="row[k]" :aria-label="t(`finance.opening.${label}`)" class="bg-background h-9 rounded-md border px-2 text-sm">
                            <option v-for="o in key === 'accounts' ? ['cash_in_hand', 'bank', 'mobile_banking'] : ['deposit', 'withdrawal']" :key="o" :value="o">{{ t(`finance.opening.types.${o}`) }}</option>
                        </select>
                        <Input v-else v-model="row[k] as string" :type="inputType(k)" step="0.01" :placeholder="t(`finance.opening.${label}`)" :aria-label="t(`finance.opening.${label}`)" :list="k === 'supplier' ? 'ob-suppliers' : k === 'account' ? 'ob-accounts' : undefined" />
                    </template>
                </div>
                <div><Button variant="outline" size="sm" @click="list.push(sheets[key]())">{{ t('finance.opening.addRow') }}</Button></div>
            </FormSection>
            <datalist id="ob-suppliers"><option v-for="s in suppliers" :key="s.id" :value="s.name">{{ s.due }}</option></datalist>
            <datalist id="ob-accounts"><option v-for="a in [...accounts.map((x) => x.name), ...form.accounts.map((x) => x.name as string)]" :key="a" :value="a" /></datalist>

            <div><Button :disabled="busy" @click="runPreview">{{ t('finance.opening.preview') }}</Button></div>
            <p v-if="errors.file || errors.payload" class="text-destructive text-sm" role="alert">{{ errors.file || errors.payload }}</p>

            <section v-if="preview" class="grid gap-4" aria-live="polite">
                <div v-if="preview.errors.length" class="border-destructive rounded-lg border p-3" role="alert">
                    <p class="text-destructive font-medium">{{ t('finance.opening.errorsTitle') }}</p>
                    <ul class="mt-1 list-disc ps-5 text-sm"><li v-for="e in preview.errors" :key="e">{{ e }}</li></ul>
                </div>
                <p v-else class="text-sm">{{ t('finance.opening.previewOk') }}</p>
                <template v-for="(list, key) in preview.payload" :key="key">
                    <div v-if="list.length">
                        <h3 class="mb-1 text-sm font-semibold">{{ t(`finance.opening.${key === 'supplier_payments' ? 'payments' : key}`) }}</h3>
                        <DataTable :columns="cols(fields[key])" :rows="list" />
                    </div>
                </template>
                <div><Button :disabled="busy || preview.errors.length > 0" @click="apply">{{ t('finance.opening.apply') }}</Button></div>
            </section>
        </div>
    </AppLayout>
</template>
