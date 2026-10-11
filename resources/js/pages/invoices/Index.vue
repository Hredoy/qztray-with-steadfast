<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { computed, h, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DataTable from '@/components/app/DataTable.vue';
import FilterBar from '@/components/app/FilterBar.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatStatus } from '@/lib/utils';

interface Row {
    id: number; invoice_id: string; name: string; phone: string; created_at: string;
    courier: string | null; stead_fast_id: string | null; pathao_consignment_id: string | null; carrybee_consignment_id: string | null;
    delivery_status: string | null; delivery_status_checked_at: string | null; tracking_logs: { status: string; checked_at: string; source?: string }[] | null;
    total: string | number; grand_total: string | number; due_amount: string | number;
    fulfillment_status: string | null; payment_status: string; stock_state: string;
}

const props = defineProps<{
    invoices: { data: Row[]; current_page: number; per_page: number; total: number };
    filters: Record<string, string | undefined>;
    fulfillmentOptions: string[];
    paymentOptions: string[];
    customers: { id: number; name: string }[];
    courierOptions: string[];
    statusOptions: string[];
    totalInvoiceSum: number;
    preorderEnabled?: boolean;
    recentPrintJobs: any[];
}>();
const { t } = useI18n();

const chips = computed(() => [
    { key: 'fulfillment', label: t('fulfillment.list.fulfillment'), options: props.fulfillmentOptions.map((v) => ({ value: v, label: t(`fulfillment.status.${v}`) })) },
    { key: 'payment', label: t('fulfillment.list.payment'), options: props.paymentOptions.map((v) => ({ value: v, label: t(`ui.status.${v}`) })) },
]);

// Extra filters (courier / courier status / customer) merge into the current query; FilterBar keeps unknown keys.
function setParam(key: string, value: string) {
    const q = Object.fromEntries(new URLSearchParams(location.search));
    delete q.page;
    if (value) q[key] = value; else delete q[key];
    router.get(location.pathname, q, { preserveState: true, preserveScroll: true, replace: true });
}
const selectClass = 'bg-background h-11 rounded-md border px-2 text-sm sm:h-9';

const selected = ref<number[]>([]);
const toggle = (id: number, on: boolean) => { selected.value = on ? [...new Set([...selected.value, id])] : selected.value.filter((x) => x !== id); };
const pageIds = computed(() => props.invoices.data.map((r) => r.id));
const allOnPage = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => selected.value.includes(id)));
const toggleAll = (on: boolean) => { selected.value = on ? [...new Set([...selected.value, ...pageIds.value])] : selected.value.filter((id) => !pageIds.value.includes(id)); };

// Bulk actions are print-only: they never change an invoice.
function needSelection(): boolean {
    if (!selected.value.length) alert(t('fulfillment.list.noneSelected'));
    return selected.value.length > 0;
}
const printSlips = () => needSelection() && window.open(route('invoices.packaging-slips.bulk', { ids: selected.value }), '_blank');
const printLogos = () => needSelection() && window.open(route('invoices.logo-labels.bulk', { ids: selected.value }), '_blank');
const queueSlips = () => needSelection() && router.post(route('invoices.print-jobs.bulk'), { ids: selected.value, type: 'packaging-slip' }, { preserveScroll: true, onSuccess: () => (selected.value = []) });

function destroyInvoice(id: number) {
    if (confirm(t('fulfillment.list.confirmDelete'))) router.delete(route('invoices.destroy', id));
}
const trackingId = (r: Row) => r.stead_fast_id || r.pathao_consignment_id || r.carrybee_consignment_id || '';
const courierName = (r: Row) => (r.courier ? r.courier.charAt(0).toUpperCase() + r.courier.slice(1) : '—');

const chipsFor = (r: Row) => [
    r.fulfillment_status ? h('span', { class: 'rounded-full border px-2.5 py-0.5 text-xs font-medium' }, t(`fulfillment.status.${r.fulfillment_status}`)) : null,
    h(StatusBadge, { status: r.payment_status }),
    r.stock_state === 'legacy' ? h('span', { class: 'bg-muted text-muted-foreground rounded-full border px-2 py-0.5 text-xs' }, t('fulfillment.list.legacy')) : null,
];

const columns = computed<ColumnDef<Row, any>[]>(() => [
    {
        id: 'select',
        header: () => h('input', { type: 'checkbox', class: 'size-5', 'aria-label': t('fulfillment.list.selectAll'), checked: allOnPage.value, onChange: (e: Event) => toggleAll((e.target as HTMLInputElement).checked) }),
        cell: ({ row }) => h('input', { type: 'checkbox', class: 'size-5', 'aria-label': t('fulfillment.list.selectRow', { id: row.original.invoice_id }), checked: selected.value.includes(row.original.id), onChange: (e: Event) => toggle(row.original.id, (e.target as HTMLInputElement).checked) }),
    },
    { id: 'invoice', header: () => t('fulfillment.list.invoice'), cell: ({ row }) => h(Link, { href: route('invoices.show', row.original.id), class: 'font-medium underline' }, () => row.original.invoice_id) },
    { id: 'customer', header: () => t('fulfillment.list.name'), cell: ({ row }) => `${row.original.name} · ${row.original.phone}` },
    { id: 'status', header: () => t('fulfillment.list.fulfillment'), cell: ({ row }) => h('div', { class: 'flex flex-wrap gap-1' }, chipsFor(row.original)) },
    { id: 'courier', header: () => t('fulfillment.list.courier'), cell: ({ row }) => [courierName(row.original), trackingId(row.original)].filter((x) => x && x !== '—').join(' · ') || '—' },
    { id: 'total', header: () => t('fulfillment.list.total'), cell: ({ row }) => h(MoneyText, { amount: Number(row.original.grand_total) || Number(row.original.total) }) },
    { id: 'due', header: () => t('fulfillment.list.due'), cell: ({ row }) => h(MoneyText, { amount: Number(row.original.due_amount) }) },
    {
        id: 'actions', header: () => t('fulfillment.list.actions'),
        cell: ({ row }) => h('div', { class: 'flex gap-2 text-sm' }, [
            h(Link, { href: route('invoices.edit', row.original.id), class: 'underline' }, () => t('fulfillment.list.edit')),
            trackingId(row.original) ? h('button', { type: 'button', class: 'underline', onClick: () => (trackingOpen.value = row.original.id) }, t('fulfillment.list.tracking')) : null,
            h('button', { type: 'button', class: 'text-destructive underline', onClick: () => destroyInvoice(row.original.id) }, t('fulfillment.list.delete')),
        ]),
    },
]);

// Tracking modal
const trackingOpen = ref<number | null>(null);
const trackingRow = computed(() => props.invoices.data.find((r) => r.id === trackingOpen.value) ?? null);
</script>

<template>
    <Head :title="t('fulfillment.list.title')" />

    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('fulfillment.list.title')" :description="`${t('fulfillment.list.sum')}: ${Number(totalInvoiceSum).toFixed(2)}`">
                <template #actions>
                    <Button as-child><Link :href="route('invoices.create')">{{ t('fulfillment.list.new') }}</Link></Button>
                </template>
            </PageHeader>
            <div v-if="preorderEnabled" class="flex gap-2 text-sm" role="tablist">
                <button v-for="tab in [['', 'sales.preorder.all'], ['preorder', 'sales.preorder.list']]" :key="tab[0]" type="button" role="tab" :aria-selected="(filters.sale_type ?? '') === tab[0]" class="h-9 rounded-md border px-3" :class="(filters.sale_type ?? '') === tab[0] ? 'bg-primary text-primary-foreground' : ''" @click="setParam('sale_type', tab[0])">{{ t(tab[1]) }}</button>
            </div>

            <FilterBar :filters="filters" :chips="chips" date-range />
            <label class="flex w-fit items-center gap-2 text-sm"><input type="checkbox" class="size-4" :checked="!!filters.all" @change="setParam('all', ($event.target as HTMLInputElement).checked ? '1' : '')" />{{ t('fulfillment.list.showCancelled') }}</label>

            <div class="flex flex-wrap gap-2">
                <select :class="selectClass" :value="filters.courier ?? ''" :aria-label="t('fulfillment.list.courier')" @change="setParam('courier', ($event.target as HTMLSelectElement).value)">
                    <option value="">{{ t('fulfillment.list.allCouriers') }}</option>
                    <option v-for="c in courierOptions" :key="c" :value="c">{{ c }}</option>
                    <option value="none">{{ t('fulfillment.list.notBooked') }}</option>
                </select>
                <select :class="selectClass" :value="filters.status ?? ''" :aria-label="t('fulfillment.list.deliveryStatus')" @change="setParam('status', ($event.target as HTMLSelectElement).value)">
                    <option value="">{{ t('fulfillment.list.allStatuses') }}</option>
                    <option v-for="s in statusOptions" :key="s" :value="s">{{ formatStatus(s) }}</option>
                    <option value="none">{{ t('fulfillment.list.notSynced') }}</option>
                </select>
                <select :class="selectClass" :value="filters.customer_id ?? ''" :aria-label="t('fulfillment.list.customer')" @change="setParam('customer_id', ($event.target as HTMLSelectElement).value)">
                    <option value="">{{ t('fulfillment.list.allCustomers') }}</option>
                    <option v-for="c in customers" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                </select>
            </div>

            <div class="flex flex-wrap items-center gap-2" role="toolbar" :aria-label="t('fulfillment.list.bulkNote')">
                <span class="text-muted-foreground text-sm">{{ t('fulfillment.list.selected', { n: selected.length }) }}</span>
                <Button variant="outline" :disabled="!selected.length" @click="printSlips">{{ t('fulfillment.list.printSlips') }}</Button>
                <Button variant="outline" :disabled="!selected.length" @click="queueSlips">{{ t('fulfillment.list.queueSlips') }}</Button>
                <Button variant="outline" :disabled="!selected.length" @click="printLogos">{{ t('fulfillment.list.logoLabels') }}</Button>
                <span class="text-muted-foreground text-xs">{{ t('fulfillment.list.bulkNote') }}</span>
            </div>

            <DataTable :columns="columns" :rows="invoices.data" :page="invoices.current_page" :per-page="invoices.per_page" :total="invoices.total">
                <template #mobile-card="{ row }">
                    <div class="flex items-start gap-3">
                        <input type="checkbox" class="mt-1 size-5" :aria-label="t('fulfillment.list.selectRow', { id: row.invoice_id })" :checked="selected.includes(row.id)" @change="toggle(row.id, ($event.target as HTMLInputElement).checked)" />
                        <div class="min-w-0 flex-1">
                            <div class="flex justify-between gap-2">
                                <Link :href="route('invoices.show', row.id)" class="font-medium underline">{{ row.invoice_id }}</Link>
                                <MoneyText :amount="Number(row.grand_total) || Number(row.total)" />
                            </div>
                            <div class="text-muted-foreground truncate text-sm">{{ row.name }} · {{ row.phone }}</div>
                            <div class="mt-2 flex flex-wrap gap-1">
                                <span v-if="row.fulfillment_status" class="rounded-full border px-2.5 py-0.5 text-xs font-medium">{{ t(`fulfillment.status.${row.fulfillment_status}`) }}</span>
                                <StatusBadge :status="row.payment_status" />
                                <span v-if="row.stock_state === 'legacy'" class="bg-muted text-muted-foreground rounded-full border px-2 py-0.5 text-xs">{{ t('fulfillment.list.legacy') }}</span>
                            </div>
                            <div class="mt-2 flex gap-4 text-sm">
                                <Link :href="route('invoices.edit', row.id)" class="py-2 underline">{{ t('fulfillment.list.edit') }}</Link>
                                <button v-if="trackingId(row)" type="button" class="py-2 underline" @click="trackingOpen = row.id">{{ t('fulfillment.list.tracking') }}</button>
                            </div>
                        </div>
                    </div>
                </template>
            </DataTable>
        </div>

        <div v-if="trackingRow" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" role="dialog" aria-modal="true" @click.self="trackingOpen = null">
            <div class="bg-background w-full max-w-md rounded-xl border p-5 shadow-lg">
                <div class="mb-3 flex items-start justify-between">
                    <div>
                        <div class="text-lg font-semibold">{{ t('fulfillment.list.tracking') }} — {{ trackingRow.invoice_id }}</div>
                        <div class="text-muted-foreground text-sm">{{ courierName(trackingRow) }} · {{ trackingId(trackingRow) }}</div>
                    </div>
                    <Button variant="ghost" :aria-label="t('fulfillment.list.close')" @click="trackingOpen = null">✕</Button>
                </div>
                <div class="mb-3 text-sm">{{ trackingRow.delivery_status ? formatStatus(trackingRow.delivery_status) : t('fulfillment.list.notSynced') }}</div>
                <div class="mb-2 text-sm font-semibold">{{ t('fulfillment.list.history') }}</div>
                <p v-if="!trackingRow.tracking_logs?.length" class="text-muted-foreground text-sm">{{ t('fulfillment.list.noHistory') }}</p>
                <ul v-else class="max-h-64 space-y-2 overflow-y-auto text-sm">
                    <li v-for="(log, i) in [...trackingRow.tracking_logs].reverse()" :key="i" class="rounded-lg border p-2">
                        <div class="font-medium">{{ formatStatus(log.status) }}</div>
                        <div class="text-muted-foreground text-xs">{{ formatDateTime(log.checked_at) }}</div>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
