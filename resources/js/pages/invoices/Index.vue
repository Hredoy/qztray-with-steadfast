<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { createReusableTemplate } from '@vueuse/core';
import { Check, Copy, Ellipsis, MapPin, Pencil, Plus, Search, SlidersHorizontal, Trash2 } from 'lucide-vue-next';
import { computed, h, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BulkShipDialog from './partials/BulkShipDialog.vue';
import DataTable from '@/components/app/DataTable.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import JourneyTrack from '@/components/app/JourneyTrack.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatStatus } from '@/lib/utils';

interface Row {
    id: number; invoice_id: string; name: string; phone: string; created_at: string;
    courier: string | null; stead_fast_id: string | null; pathao_consignment_id: string | null; carrybee_consignment_id: string | null;
    delivery_type: number | string; delivery_status: string | null; tracking_logs: { status: string; checked_at: string }[] | null;
    total: string | number; grand_total: string | number; paid_amount: string | number; due_amount: string | number;
    fulfillment: string; payment_status: string; stock_state: string;
}

const props = defineProps<{
    invoices: { data: Row[]; current_page: number; per_page: number; total: number };
    filters: Record<string, string | undefined>;
    stageCounts: Record<string, number>;
    fulfillmentOptions: string[];
    paymentOptions: string[];
    customers: { id: number; name: string }[];
    courierOptions: string[];
    couriers: { id: number; name: string; driver: string }[];
    statusOptions: string[];
    totalInvoiceSum: number;
    preorderEnabled?: boolean;
    recentPrintJobs: any[];
}>();
const { t } = useI18n();
const { money } = useLocale();

// Stage tabs. Pre-order stages show only when they hold something (or are the current filter).
const preorderStates = ['pre_ordered', 'in_procurement', 'partially_arrived', 'ready'];
const stages = computed(() => ['', ...props.fulfillmentOptions.filter((s) => !preorderStates.includes(s) || props.stageCounts[s] || props.filters.fulfillment === s)]);

// Every filter change keeps the rest of the query and whatever is typed in the search box.
const search = ref(props.filters.search ?? '');
let timer: ReturnType<typeof setTimeout> | undefined;
let composing = false as boolean; // don't search mid-IME (Bangla) composition
function visit(patch: Record<string, string> = {}) {
    clearTimeout(timer);
    timer = undefined;
    const q: Record<string, string> = { ...Object.fromEntries(new URLSearchParams(location.search)), search: search.value, ...patch };
    delete q.page;
    delete q.q;
    for (const k of Object.keys(q)) if (!q[k]) delete q[k];
    router.get(location.pathname, q, { preserveState: true, preserveScroll: true, replace: true });
}
function onType() {
    clearTimeout(timer);
    timer = setTimeout(() => !composing && visit(), 300);
}
onBeforeUnmount(() => clearTimeout(timer));
watch(() => props.filters.search, (v) => {
    if (timer === undefined && !composing && (v ?? '') !== search.value.trim()) search.value = v ?? '';
});

const secondary = ['payment', 'courier', 'status', 'customer_id', 'from', 'to', 'all'];
const activeCount = computed(() => secondary.filter((k) => props.filters[k]).length);
const showFilters = ref(false);
const clearSecondary = () => visit(Object.fromEntries(secondary.map((k) => [k, ''])));
const clearAll = () => {
    search.value = '';
    visit(Object.fromEntries([...secondary, 'fulfillment', 'sale_type'].map((k) => [k, ''])));
};
const isFiltered = computed(() => Object.values(props.filters).some(Boolean));
const value = (e: Event) => (e.target as HTMLInputElement).value;

const selects = computed(() => [
    { key: 'payment', label: t('fulfillment.list.payment'), all: t('fulfillment.list.allPayments'), options: props.paymentOptions.map((v) => [v, t(`ui.status.${v}`)]) },
    { key: 'courier', label: t('fulfillment.list.courier'), all: t('fulfillment.list.allCouriers'), options: [...props.courierOptions.map((v) => [v, formatStatus(v)]), ['none', t('fulfillment.list.notBooked')]] },
    { key: 'status', label: t('fulfillment.list.deliveryStatus'), all: t('fulfillment.list.allStatuses'), options: [...props.statusOptions.map((v) => [v, formatStatus(v)]), ['none', t('fulfillment.list.notSynced')]] },
    { key: 'customer_id', label: t('fulfillment.list.customer'), all: t('fulfillment.list.allCustomers'), options: props.customers.map((c) => [String(c.id), c.name]) },
]);

const selected = ref<number[]>([]);
const toggle = (id: number, on: boolean) => { selected.value = on ? [...new Set([...selected.value, id])] : selected.value.filter((x) => x !== id); };
const pageIds = computed(() => props.invoices.data.map((r) => r.id));
const allOnPage = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => selected.value.includes(id)));
const toggleAll = (on: boolean) => { selected.value = on ? [...new Set([...selected.value, ...pageIds.value])] : selected.value.filter((id) => !pageIds.value.includes(id)); };
const checked = (e: Event) => (e.target as HTMLInputElement).checked;

const printSlips = () => window.open(route('invoices.packaging-slips.bulk', { ids: selected.value }), '_blank');
const printFulfillment = () => window.open(route('invoices.fulfillment-slips.bulk', { ids: selected.value }), '_blank');
const printLogos = () => window.open(route('invoices.logo-labels.bulk', { ids: selected.value }), '_blank');
const printReceipts = () => window.open(route('invoices.receipts.bulk', { ids: selected.value }), '_blank');
const queueUsb = (type: 'packaging-slip' | 'thermal' | 'fulfillment') => router.post(route('invoices.print-jobs.bulk'), { ids: selected.value, type }, { preserveScroll: true, onSuccess: () => (selected.value = []) });

const moves = [['start', 'fulfillment.moveToFulfillment'], ['deliver', 'fulfillment.markDelivered'], ['pickup', 'fulfillment.markPickedUp']] as const;
const moving = ref(false);
const shipOpen = ref(false);
function move(action: string, label: string) {
    if (!confirm(t('fulfillment.list.confirmMove', { action: label, n: selected.value.length }))) return;
    moving.value = true;
    router.post(route('invoices.fulfillment.bulk'), { ids: selected.value, action }, { preserveScroll: true, onSuccess: () => (selected.value = []), onFinish: () => (moving.value = false) });
}

function destroyInvoice(id: number) {
    if (confirm(t('fulfillment.list.confirmDelete'))) router.delete(route('invoices.destroy', id), { preserveScroll: true, onSuccess: () => toggle(id, false) });
}
const trackingId = (r: Row) => r.stead_fast_id || r.pathao_consignment_id || r.carrybee_consignment_id || '';
const courierName = (r: Row) => (r.courier ? formatStatus(r.courier) : '—');

const copied = ref('');
async function copy(id: string) {
    // The clipboard API only exists on https/localhost; elsewhere show the id to copy by hand.
    if (!navigator.clipboard) return void prompt(t('fulfillment.list.copy'), id);
    await navigator.clipboard.writeText(id);
    copied.value = id;
    setTimeout(() => (copied.value = ''), 1500);
}

// Tracking dialog
const trackingOpen = ref<number | null>(null);
const trackingRow = computed(() => props.invoices.data.find((r) => r.id === trackingOpen.value) ?? null);

// Cells shared by the desktop table and the phone cards.
const [DefineInvoiceNo, InvoiceNo] = createReusableTemplate<{ row: Row }>();
const [DefineCustomer, Customer] = createReusableTemplate<{ row: Row }>();
const [DefineCourier, Courier] = createReusableTemplate<{ row: Row }>();
const [DefineAmount, Amount] = createReusableTemplate<{ row: Row }>();
const [DefineActions, Actions] = createReusableTemplate<{ row: Row }>();
const focusRing = 'rounded outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';

const journey = (r: Row) => ({ state: r.fulfillment, pickup: Number(r.delivery_type) === 1, tracking: r.delivery_status });

const columns = computed<ColumnDef<Row, any>[]>(() => [
    {
        id: 'select',
        header: () => h('input', { type: 'checkbox', class: 'size-5', 'aria-label': t('fulfillment.list.selectAll'), checked: allOnPage.value, onChange: (e: Event) => toggleAll(checked(e)) }),
        cell: ({ row }) => h('input', { type: 'checkbox', class: 'size-5', 'aria-label': t('fulfillment.list.selectRow', { id: row.original.invoice_id }), checked: selected.value.includes(row.original.id), onChange: (e: Event) => toggle(row.original.id, checked(e)) }),
    },
    { id: 'invoice', header: () => t('fulfillment.list.invoice'), cell: ({ row }) => h(InvoiceNo, { row: row.original }) },
    { id: 'customer', header: () => t('fulfillment.list.name'), cell: ({ row }) => h(Customer, { row: row.original }) },
    { id: 'journey', header: () => t('fulfillment.list.fulfillment'), cell: ({ row }) => h(JourneyTrack, journey(row.original)) },
    { id: 'courier', header: () => t('fulfillment.list.courier'), cell: ({ row }) => h(Courier, { row: row.original }) },
    { id: 'total', header: () => t('fulfillment.list.total'), cell: ({ row }) => h(Amount, { row: row.original }) },
    { id: 'actions', header: () => h('span', { class: 'sr-only' }, t('fulfillment.list.actions')), cell: ({ row }) => h(Actions, { row: row.original }) },
]);
</script>

<template>
    <Head :title="t('fulfillment.list.title')" />

    <DefineInvoiceNo v-slot="{ row }">
        <div>
            <Link :href="route('invoices.show', row.id)" class="inline-flex min-h-11 items-center font-medium underline-offset-4 hover:underline md:min-h-0" :class="focusRing">{{ row.invoice_id }}</Link>
            <div class="text-muted-foreground text-xs">{{ formatDateTime(row.created_at) }}</div>
            <span v-if="row.stock_state === 'legacy'" class="bg-muted text-muted-foreground rounded-full border px-2 text-xs">{{ t('fulfillment.list.legacy') }}</span>
        </div>
    </DefineInvoiceNo>

    <DefineCustomer v-slot="{ row }">
        <div class="max-w-52 min-w-0">
            <div class="truncate" :title="row.name">{{ row.name }}</div>
            <a :href="`tel:${row.phone}`" class="text-muted-foreground inline-flex min-h-11 items-center text-sm tabular-nums underline-offset-4 hover:underline md:min-h-0" :class="focusRing">{{ row.phone }}</a>
        </div>
    </DefineCustomer>

    <DefineCourier v-slot="{ row }">
        <div class="text-sm">
            <div :class="row.courier ? '' : 'text-muted-foreground'">{{ row.courier ? courierName(row) : t('fulfillment.list.notBooked') }}</div>
            <button v-if="trackingId(row)" type="button" class="text-muted-foreground hover:text-foreground inline-flex min-h-11 items-center gap-1.5 font-mono text-xs md:min-h-6" :class="focusRing" :aria-label="`${t('fulfillment.list.copy')} ${trackingId(row)}`" @click="copy(trackingId(row))">
                {{ trackingId(row) }}
                <component :is="copied === trackingId(row) ? Check : Copy" class="size-3.5 shrink-0" aria-hidden="true" />
            </button>
        </div>
    </DefineCourier>

    <DefineAmount v-slot="{ row }">
        <div>
            <MoneyText class="font-semibold" :amount="Number(row.grand_total) || Number(row.total)" />
            <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                <StatusBadge :status="row.payment_status" />
                <span v-if="Number(row.due_amount) > 0" class="font-medium">{{ t('fulfillment.list.due') }} <MoneyText :amount="Number(row.due_amount)" /></span>
                <span v-if="Number(row.due_amount) > 0 && Number(row.paid_amount) > 0" class="text-muted-foreground">{{ t('fulfillment.list.paidAmount') }} <MoneyText :amount="Number(row.paid_amount)" /></span>
            </div>
        </div>
    </DefineAmount>

    <DefineActions v-slot="{ row }">
        <div class="flex items-center justify-end gap-1">
            <Button as-child variant="outline" class="h-11 md:h-8"><Link :href="route('invoices.show', row.id)">{{ t('fulfillment.list.view') }}</Link></Button>
            <DropdownMenu :modal="false">
                <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="icon" class="size-11 md:size-8" :aria-label="t('fulfillment.list.more', { id: row.invoice_id })"><Ellipsis /></Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem as-child class="min-h-11 md:min-h-8">
                        <Link :href="route('invoices.edit', row.id)"><Pencil />{{ t('fulfillment.list.edit') }}</Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem v-if="trackingId(row)" class="min-h-11 md:min-h-8" @select="trackingOpen = row.id"><MapPin />{{ t('fulfillment.list.tracking') }}</DropdownMenuItem>
                    <DropdownMenuItem variant="destructive" class="min-h-11 md:min-h-8" @select="destroyInvoice(row.id)"><Trash2 />{{ t('fulfillment.list.delete') }}</DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </DefineActions>

    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('fulfillment.list.title')" :description="`${t('fulfillment.list.sum')}: ${money(totalInvoiceSum)}`">
                <template #actions>
                    <Button as-child class="h-11 md:h-9"><Link :href="route('invoices.create')"><Plus />{{ t('fulfillment.list.new') }}</Link></Button>
                </template>
            </PageHeader>

            <nav class="flex flex-wrap gap-1.5" :aria-label="t('fulfillment.list.fulfillment')">
                <button v-for="s in stages" :key="s" type="button" :aria-pressed="(filters.fulfillment ?? '') === s"
                    class="focus-visible:ring-ring/50 inline-flex min-h-11 items-center gap-2 rounded-md border px-3 text-sm outline-none focus-visible:ring-[3px] md:min-h-9"
                    :class="(filters.fulfillment ?? '') === s ? 'border-primary bg-primary text-primary-foreground font-medium' : 'bg-card hover:bg-accent'"
                    @click="visit({ fulfillment: s })">
                    {{ s ? t(`fulfillment.status.${s}`) : t('fulfillment.list.allStages') }}
                    <span class="text-xs tabular-nums opacity-75">{{ stageCounts[s || 'all'] ?? 0 }}</span>
                </button>
            </nav>

            <div class="flex flex-wrap items-center gap-2">
                <div class="relative min-w-0 flex-1 basis-56">
                    <Search class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden="true" />
                    <Input v-model="search" type="search" class="h-11 pl-9 md:h-9" :placeholder="t('fulfillment.list.search')" :aria-label="t('fulfillment.list.search')"
                        @input="onType" @keydown.enter="visit()" @compositionstart="composing = true" @compositionend="composing = false; onType()" />
                </div>
                <div v-if="preorderEnabled" class="flex gap-1">
                    <Button v-for="[type, key] in [['', 'sales.preorder.all'], ['preorder', 'sales.preorder.list']]" :key="type" :variant="(filters.sale_type ?? '') === type ? 'secondary' : 'ghost'" class="h-11 md:h-9" :aria-pressed="(filters.sale_type ?? '') === type" @click="visit({ sale_type: type })">{{ t(key) }}</Button>
                </div>
                <Button variant="outline" class="h-11 md:h-9" :aria-expanded="showFilters" aria-controls="invoice-filters" @click="showFilters = !showFilters">
                    <SlidersHorizontal />{{ t('fulfillment.list.filters') }}
                    <span v-if="activeCount" class="bg-primary text-primary-foreground rounded-full px-1.5 text-xs tabular-nums">{{ activeCount }}</span>
                </Button>
            </div>

            <div v-if="showFilters" id="invoice-filters" class="bg-card grid gap-3 rounded-lg border p-3 sm:grid-cols-2 lg:grid-cols-4">
                <label v-for="s in selects" :key="s.key" class="text-muted-foreground grid min-w-0 gap-1 text-xs">
                    {{ s.label }}
                    <select class="bg-background text-foreground focus-visible:ring-ring/50 h-11 w-full rounded-md border px-2 text-sm outline-none focus-visible:ring-[3px] md:h-9" :value="filters[s.key] ?? ''" @change="visit({ [s.key]: value($event) })">
                        <option value="">{{ s.all }}</option>
                        <option v-for="[v, label] in s.options" :key="v" :value="v">{{ label }}</option>
                    </select>
                </label>
                <label v-for="k in ['from', 'to']" :key="k" class="text-muted-foreground grid min-w-0 gap-1 text-xs">
                    {{ t(`ui.filter.${k}`) }}
                    <Input type="date" class="text-foreground h-11 md:h-9" :model-value="filters[k] ?? ''" @change="visit({ [k]: value($event) })" />
                </label>
                <label class="flex min-h-11 items-center gap-2 self-end text-sm md:min-h-9">
                    <input type="checkbox" class="size-5" :checked="!!filters.all" @change="visit({ all: checked($event) ? '1' : '' })" />{{ t('fulfillment.list.showCancelled') }}
                </label>
                <Button variant="ghost" class="h-11 self-end md:h-9" :disabled="!activeCount" @click="clearSecondary">{{ t('fulfillment.list.clearFilters') }}</Button>
            </div>

            <div v-if="selected.length" class="bg-muted flex flex-wrap items-center gap-2 rounded-lg border p-2" role="toolbar" :aria-label="t('fulfillment.list.bulkNote')">
                <span class="px-1 text-sm font-medium">{{ t('fulfillment.list.selected', { n: selected.length }) }}</span>
                <Button variant="outline" class="h-11 md:h-9" @click="printSlips">{{ t('fulfillment.list.printSlips') }}</Button>
                <Button variant="outline" class="h-11 md:h-9" @click="queueUsb('packaging-slip')">{{ t('fulfillment.list.queueSlips') }}</Button>
                <Button variant="outline" class="h-11 md:h-9" @click="printReceipts">{{ t('fulfillment.list.printReceipts') }}</Button>
                <Button variant="outline" class="h-11 md:h-9" @click="queueUsb('thermal')">{{ t('fulfillment.list.usbReceipts') }}</Button>
                <Button variant="outline" class="h-11 md:h-9" @click="printFulfillment">{{ t('fulfillment.list.printFulfillment') }}</Button>
                <Button variant="outline" class="h-11 md:h-9" @click="queueUsb('fulfillment')">{{ t('fulfillment.list.usbFulfillment') }}</Button>
                <Button variant="outline" class="h-11 md:h-9" @click="printLogos">{{ t('fulfillment.list.logoLabels') }}</Button>
                <Button v-for="[action, key] in moves" :key="action" variant="secondary" class="h-11 md:h-9" :disabled="moving" @click="move(action, t(key))">{{ t(key) }}</Button>
                <Button variant="secondary" class="h-11 md:h-9" @click="shipOpen = true">{{ t('fulfillment.bulkShip.title') }}</Button>
                <Button variant="ghost" class="h-11 md:h-9" @click="selected = []">{{ t('ui.filter.clear') }}</Button>
                <span class="text-muted-foreground text-xs">{{ t('fulfillment.list.bulkNote') }}</span>
            </div>

            <EmptyState v-if="!invoices.total" class="rounded-lg border" :title="t('fulfillment.list.emptyTitle')" :description="t(isFiltered ? 'fulfillment.list.emptyFiltered' : 'fulfillment.list.emptyHint')">
                <Button v-if="isFiltered" variant="outline" class="h-11 md:h-9" @click="clearAll">{{ t('fulfillment.list.clearFilters') }}</Button>
                <Button v-else as-child class="h-11 md:h-9"><Link :href="route('invoices.create')">{{ t('fulfillment.list.new') }}</Link></Button>
            </EmptyState>
            <template v-else>
                <label class="flex min-h-11 w-fit items-center gap-3 px-3 text-sm md:hidden">
                    <input type="checkbox" class="size-5" :checked="allOnPage" @change="toggleAll(checked($event))" />{{ t('fulfillment.list.selectAll') }}
                </label>
                <DataTable :columns="columns" :rows="invoices.data" :page="invoices.current_page" :per-page="invoices.per_page" :total="invoices.total">
                    <template #mobile-card="{ row }">
                        <div class="flex items-start gap-1">
                            <label class="-mt-1 -ml-2 flex size-11 shrink-0 items-center justify-center">
                                <input type="checkbox" class="size-5" :aria-label="t('fulfillment.list.selectRow', { id: row.invoice_id })" :checked="selected.includes(row.id)" @change="toggle(row.id, checked($event))" />
                            </label>
                            <div class="min-w-0 flex-1 space-y-2">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <InvoiceNo :row="row" />
                                    <Amount :row="row" />
                                </div>
                                <Customer :row="row" />
                                <JourneyTrack v-bind="journey(row)" />
                                <div class="flex flex-wrap items-end justify-between gap-2">
                                    <Courier :row="row" class="min-w-0 break-all" />
                                    <Actions :row="row" class="ml-auto" />
                                </div>
                            </div>
                        </div>
                    </template>
                </DataTable>
            </template>
            <span class="sr-only" aria-live="polite">{{ copied ? t('fulfillment.list.copied') : '' }}</span>
        </div>

        <BulkShipDialog v-model:open="shipOpen" :ids="selected" :couriers="couriers" @done="selected = []" />

        <Dialog :open="!!trackingRow" @update:open="trackingOpen = null">
            <DialogContent v-if="trackingRow">
                <DialogHeader>
                    <DialogTitle>{{ t('fulfillment.list.tracking') }}: {{ trackingRow.invoice_id }}</DialogTitle>
                    <DialogDescription>{{ courierName(trackingRow) }} · {{ trackingId(trackingRow) }}</DialogDescription>
                </DialogHeader>
                <div class="text-sm">{{ trackingRow.delivery_status ? formatStatus(trackingRow.delivery_status) : t('fulfillment.list.notSynced') }}</div>
                <div class="text-sm font-semibold">{{ t('fulfillment.list.history') }}</div>
                <p v-if="!trackingRow.tracking_logs?.length" class="text-muted-foreground text-sm">{{ t('fulfillment.list.noHistory') }}</p>
                <ul v-else class="max-h-64 space-y-2 overflow-y-auto text-sm">
                    <li v-for="(log, i) in [...trackingRow.tracking_logs].reverse()" :key="i" class="rounded-lg border p-2">
                        <div class="font-medium">{{ formatStatus(log.status) }}</div>
                        <div class="text-muted-foreground text-xs">{{ formatDateTime(log.checked_at) }}</div>
                    </li>
                </ul>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
