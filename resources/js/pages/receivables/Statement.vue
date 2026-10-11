<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { date: string; type: string; ref: string; debit: number; credit: number; balance: number }
const props = defineProps<{
    customer: { id: number; name: string };
    statement: { opening: number; rows: Row[]; closing: number; from: string | null; to: string | null };
}>();
const { t } = useI18n();
const from = ref(props.statement.from ?? '');
const to = ref(props.statement.to ?? '');
const money = (v: number) => Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const query = () => ({ ...(from.value ? { from: from.value } : {}), ...(to.value ? { to: to.value } : {}) });
const apply = () => router.get(route('receivables.statement', props.customer.id), query(), { preserveState: true });
const pdfUrl = () => route('receivables.statement.pdf', { customer: props.customer.id, ...query() });
</script>

<template>
    <Head :title="t('receivables.statementTitle')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('receivables.statementTitle')" :description="customer.name">
                <template #actions><Button as-child variant="outline"><a :href="pdfUrl()">{{ t('receivables.pdf') }}</a></Button></template>
            </PageHeader>
            <div class="flex flex-wrap items-end gap-2">
                <label class="text-sm">{{ t('receivables.from') }} <input v-model="from" type="date" class="rounded-lg border p-2" /></label>
                <label class="text-sm">{{ t('receivables.to') }} <input v-model="to" type="date" class="rounded-lg border p-2" /></label>
                <Button @click="apply">{{ t('receivables.apply') }}</Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('receivables.date') }}</th><th class="p-2">{{ t('receivables.type') }}</th><th class="p-2">{{ t('receivables.ref') }}</th>
                        <th class="p-2 text-right">{{ t('receivables.charges') }}</th><th class="p-2 text-right">{{ t('receivables.credits') }}</th><th class="p-2 text-right">{{ t('receivables.balance') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr class="border-t font-medium"><td class="p-2" colspan="5">{{ t('receivables.opening') }}</td><td class="p-2 text-right">{{ money(statement.opening) }}</td></tr>
                        <tr v-for="(r, n) in statement.rows" :key="n" class="border-t">
                            <td class="p-2">{{ r.date }}</td><td class="p-2">{{ t(`receivables.types.${r.type}`) }}</td><td class="p-2">{{ r.ref }}</td>
                            <td class="p-2 text-right">{{ r.debit ? money(r.debit) : '' }}</td><td class="p-2 text-right">{{ r.credit ? money(r.credit) : '' }}</td><td class="p-2 text-right">{{ money(r.balance) }}</td>
                        </tr>
                        <tr v-if="!statement.rows.length"><td colspan="6" class="text-muted-foreground p-4 text-center">{{ t('receivables.noEntries') }}</td></tr>
                        <tr class="border-t font-semibold"><td class="p-2" colspan="5">{{ t('receivables.closing') }}</td><td class="p-2 text-right">{{ money(statement.closing) }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
