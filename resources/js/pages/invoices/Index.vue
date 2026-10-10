<script setup lang="ts">
import { formatDateTime, formatStatus } from '@/lib/utils';
import { Head, Link, router } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { onBeforeUnmount, onMounted, ref, watch, computed } from "vue";
import { dashboard } from '@/routes';

const props = defineProps<{
    invoices: {
        data: any[];
        links: any[];
        meta?: any;
        total: number;
        current_page: number;
        per_page: number;
    };
    filters: { q: string; courier: string; status: string };
    courierOptions: string[];
    statusOptions: string[];
    totalInvoiceSum: number;
    recentPrintJobs: any[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: dashboard().url },
    { title: "Invoices", href: route("invoices.index") },
];

const q = ref(props.filters.q ?? "");
const courier = ref(props.filters.courier ?? "");
const status = ref(props.filters.status ?? "");

// ✅ Selected invoice IDs (keep across pagination/search)
const selected = ref<number[]>([]);

function courierOptionLabel(value: string): string {
    if (value === "steadfast") return "Steadfast";
    if (value === "pathao") return "Pathao";
    if (value === "carrybee") return "Carrybee";
    return value;
}

function statusOptionLabel(value: string): string {
    return value.replace(/_/g, " ").replace(/\b\w/g, (c) => c.toUpperCase());
}

watch([q, courier, status], ([qVal, courierVal, statusVal]) => {
    router.get(
        route("invoices.index"),
        { q: qVal || undefined, courier: courierVal || undefined, status: statusVal || undefined },
        { preserveState: true, replace: true },
    );
});

// ✅ current page invoice ids
const pageIds = computed<number[]>(() => props.invoices.data.map((r) => Number(r.id)));

// ✅ header checkbox state
const allOnPageSelected = computed(() => {
    if (!pageIds.value.length) return false;
    return pageIds.value.every((id) => selected.value.includes(id));
});

const someOnPageSelected = computed(() => {
    return pageIds.value.some((id) => selected.value.includes(id)) && !allOnPageSelected.value;
});

function toggleAllOnPage() {
    const ids = pageIds.value;
    if (!ids.length) return;

    if (allOnPageSelected.value) {
        // unselect only current page
        selected.value = selected.value.filter((id) => !ids.includes(id));
    } else {
        // add current page ids (no duplicates)
        const set = new Set(selected.value);
        ids.forEach((id) => set.add(id));
        selected.value = Array.from(set);
    }
}

function toggleOne(id: number, checked: boolean) {
    id = Number(id);
    if (checked) {
        if (!selected.value.includes(id)) selected.value.push(id);
    } else {
        selected.value = selected.value.filter((x) => x !== id);
    }
}

const from = computed(() => {
    if (!props.invoices.data.length) return 0;
    return (props.invoices.current_page - 1) * props.invoices.per_page + 1;
});

const to = computed(() => {
    return (props.invoices.current_page - 1) * props.invoices.per_page + props.invoices.data.length;
});

function destroyInvoice(id: number) {
    if (!confirm("Delete this invoice?")) return;
    router.delete(route("invoices.destroy", id));
}

function courierLabel(row: any): string {
    const c = row.courier as string | null;
    if (c === "steadfast" || row.stead_fast_id) return "Steadfast";
    if (c === "pathao" || row.pathao_consignment_id) return "Pathao";
    if (c === "carrybee" || row.carrybee_consignment_id) return "Carrybee";
    return "-";
}

function trackingIdFor(row: any): string {
    return row.stead_fast_id || row.pathao_consignment_id || row.carrybee_consignment_id || "-";
}

// ✅ Tracking modal
const trackingOpen = ref(false);
const trackingRowId = ref<number | null>(null);
const trackingRefreshing = ref(false);

const trackingRow = computed(() => props.invoices.data.find((r) => Number(r.id) === trackingRowId.value) ?? null);

function openTracking(row: any) {
    trackingRowId.value = Number(row.id);
    trackingOpen.value = true;
}

function closeTracking() {
    trackingOpen.value = false;
    trackingRowId.value = null;
}

function refreshTrackingRow() {
    if (!trackingRow.value) return;
    trackingRefreshing.value = true;
    router.post(
        route("invoices.refresh-tracking", trackingRow.value.id),
        {},
        { preserveScroll: true, onFinish: () => (trackingRefreshing.value = false) }
    );
}

// ✅ Generate PDF for selected invoices
function generateLogos() {
    if (!selected.value.length) {
        alert("Please select at least one invoice.");
        return;
    }

    const url = route("invoices.logo-labels.bulk", { ids: selected.value });
    window.open(url, "_blank");
}
function generateSlips() {
    if (!selected.value.length) {
        alert("Please select at least one invoice.");
        return;
    }

    // Opens PDF in new tab (recommended for stream)
    const url = route("invoices.packaging-slips.bulk", { ids: selected.value });
    window.open(url, "_blank");

    // if you want to clear selection after generate:
    // selected.value = [];
}

function queueSelected(type: "packaging-slip" | "logo" | "instruction" | "combined") {
    if (!selected.value.length) {
        alert("Please select at least one invoice.");
        return;
    }

    router.post(
        route("invoices.print-jobs.bulk"),
        { ids: selected.value, type },
        {
            preserveScroll: true,
            onSuccess: () => {
                selected.value = [];
            },
        }
    );
}

let printJobsPoll: number | undefined;

onMounted(() => {
    printJobsPoll = window.setInterval(() => {
        router.reload({ only: ["recentPrintJobs"], preserveScroll: true });
    }, 5000);
});

onBeforeUnmount(() => {
    if (printJobsPoll) window.clearInterval(printJobsPoll);
});
</script>

<template>
    <Head title="Invoices" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="q"
                        placeholder="Search: invoice / stead_fast_id / name / phone"
                        class="w-full max-w-xl rounded-lg border bg-background p-2 text-foreground"
                    />

                    <select v-model="courier" class="rounded-lg border bg-background p-2 text-sm text-foreground">
                        <option value="">All couriers</option>
                        <option v-for="c in courierOptions" :key="c" :value="c">{{ courierOptionLabel(c) }}</option>
                        <option value="none">Not booked</option>
                    </select>

                    <select v-model="status" class="rounded-lg border bg-background p-2 text-sm text-foreground">
                        <option value="">All statuses</option>
                        <option v-for="s in statusOptions" :key="s" :value="s">{{ statusOptionLabel(s) }}</option>
                        <option value="none">Not synced</option>
                    </select>

                    <button
                        v-if="q || courier || status"
                        type="button"
                        class="rounded-lg border px-3 py-2 text-sm text-muted-foreground hover:bg-muted"
                        @click="q = ''; courier = ''; status = ''"
                    >
                        Clear filters
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        class="rounded-lg border px-4 py-2"
                        :class="{ 'opacity-50 pointer-events-none': selected.length === 0 }"
                        @click="queueSelected('packaging-slip')"
                        type="button"
                    >
                        Queue Slip ({{ selected.length }})
                    </button>

                    <button
                        class="rounded-lg border px-4 py-2"
                        :class="{ 'opacity-50 pointer-events-none': selected.length === 0 }"
                        @click="queueSelected('logo')"
                        type="button"
                    >
                        Queue Logo ({{ selected.length }})
                    </button>

                    <button
                        class="rounded-lg border px-4 py-2"
                        :class="{ 'opacity-50 pointer-events-none': selected.length === 0 }"
                        @click="generateSlips"
                        type="button"
                    >
                        Generate Slip ({{ selected.length }})
                    </button>

                    <button
                        class="rounded-lg border px-4 py-2"
                        :class="{ 'opacity-50 pointer-events-none': selected.length === 0 }"
                        @click="generateLogos"
                        type="button"
                    >
                        Generate Logo ({{ selected.length }})
                    </button>

                    <Link
                        :href="route('invoices.create')"
                        class="rounded-lg bg-black px-4 py-2 text-white"
                    >
                        + New
                    </Link>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-sm">
                    <thead class="border-b">
                    <tr>
                        <!-- ✅ Select all on page -->
                        <th class="p-3 text-left w-10">
                            <input
                                type="checkbox"
                                :checked="allOnPageSelected"
                                :indeterminate="someOnPageSelected"
                                @change="toggleAllOnPage"
                            />
                        </th>

                        <th class="p-3 text-left">#</th>
                        <th class="p-3 text-left">Invoice</th>
                        <th class="p-3 text-left">Courier</th>
                        <th class="p-3 text-left">Tracking ID</th>
                        <th class="p-3 text-left">Name</th>
                        <th class="p-3 text-left">Phone</th>
                        <th class="p-3 text-left">COD</th>
                        <th class="p-3 text-left">Invoice Total</th>
                        <th class="p-3 text-left">Status</th>
                        <th class="p-3 text-left">Actions</th>
                    </tr>
                    </thead>

                    <tbody>
                    <tr v-for="row in invoices.data" :key="row.id" class="border-b">
                        <!-- ✅ Row checkbox -->
                        <td class="p-3">
                            <input
                                type="checkbox"
                                :checked="selected.includes(Number(row.id))"
                                @change="toggleOne(Number(row.id), ($event.target as HTMLInputElement).checked)"
                            />
                        </td>

                        <td class="p-3">{{ row.id }}</td>
                        <td class="p-3">{{ row.invoice_id }}</td>
                        <td class="p-3">{{ courierLabel(row) }}</td>
                        <td class="p-3">{{ trackingIdFor(row) }}</td>
                        <td class="p-3">{{ row.name }}</td>
                        <td class="p-3">{{ row.phone }}</td>
                        <td class="p-3">{{ Number(row.cod).toFixed(2) }}</td>
                        <td class="p-3">{{ Number(row.total).toFixed(2) }}</td>
                        <td class="p-3">
                            <span
                                v-if="row.delivery_status"
                                class="rounded px-2 py-1 text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200"
                            >
                                {{ formatStatus(row.delivery_status) }}
                            </span>
                            <span v-else class="text-xs text-muted-foreground">Not booked</span>
                        </td>
                        <td class="p-3 flex flex-wrap gap-2">
                            <Link :href="route('invoices.show', row.id)" class="underline">View</Link>
                            <Link :href="route('invoices.edit', row.id)" class="underline">Edit</Link>
                            <button
                                class="underline"
                                :class="trackingIdFor(row) === '-' ? 'text-muted-foreground pointer-events-none' : 'text-blue-600 dark:text-blue-400'"
                                @click="openTracking(row)"
                                type="button"
                            >
                                View Tracking
                            </button>
                            <button class="text-red-600 underline dark:text-red-400" @click="destroyInvoice(row.id)">Delete</button>
                        </td>
                    </tr>

                    <tr v-if="!invoices.data.length">
                        <td colspan="11" class="p-4 text-center text-muted-foreground">No invoices found.</td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="l in invoices.links"
                    :key="l.url + l.label"
                    :href="l.url || ''"
                    class="rounded border px-3 py-1"
                    :class="{
                      'bg-black text-white': l.active,
                      'opacity-50 pointer-events-none': !l.url
                    }"
                    v-html="l.label"
                />
            </div>

            <div class="flex justify-between mb-3">
                <div class="text-lg font-semibold">
                    Total Invoice Sum: {{ Number(totalInvoiceSum).toFixed(2) }}
                </div>

                <div class="text-sm text-muted-foreground">
                    Showing {{ from }} - {{ to }} of {{ invoices.total }}
                </div>
            </div>

            <div class="rounded-xl border p-4 text-sm">
                <div class="mb-3 font-semibold">Recent Print Jobs</div>

                <div v-if="!recentPrintJobs.length" class="text-muted-foreground">
                    No print jobs queued yet.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full">
                        <thead class="border-b">
                        <tr>
                            <th class="p-2 text-left">#</th>
                            <th class="p-2 text-left">Invoice</th>
                            <th class="p-2 text-left">Type</th>
                            <th class="p-2 text-left">Status</th>
                            <th class="p-2 text-left">Printer</th>
                            <th class="p-2 text-left">Queued</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr v-for="job in recentPrintJobs" :key="job.id" class="border-b">
                            <td class="p-2">{{ job.id }}</td>
                            <td class="p-2">{{ job.invoice?.invoice_id ?? job.invoice_id }}</td>
                            <td class="p-2">{{ job.type }}</td>
                            <td class="p-2">
                                <span
                                    class="rounded px-2 py-1 text-xs font-medium"
                                    :class="{
                                        'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-200': job.status === 'queued',
                                        'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200': job.status === 'printing',
                                        'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200': job.status === 'printed',
                                        'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200': job.status === 'failed',
                                    }"
                                >
                                    {{ job.status }}
                                </span>
                            </td>
                            <td class="p-2">{{ job.printer_name ?? "-" }}</td>
                            <td class="p-2">{{ job.queued_at ?? "-" }}</td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ✅ Tracking modal -->
        <div
            v-if="trackingOpen && trackingRow"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4"
            @click.self="closeTracking"
        >
            <div class="w-full max-w-md rounded-xl border bg-background p-5 text-foreground shadow-lg">
                <div class="mb-4 flex items-start justify-between">
                    <div>
                        <div class="text-lg font-semibold">Tracking — {{ trackingRow.invoice_id }}</div>
                        <div class="text-sm text-muted-foreground">{{ courierLabel(trackingRow) }} · {{ trackingIdFor(trackingRow) }}</div>
                    </div>
                    <button class="text-muted-foreground hover:text-foreground" @click="closeTracking" type="button">✕</button>
                </div>

                <div class="mb-4 flex items-center justify-between rounded-lg bg-muted p-3">
                    <div>
                        <div class="text-xs text-muted-foreground">Current status</div>
                        <div class="font-medium">{{ trackingRow.delivery_status ? formatStatus(trackingRow.delivery_status) : "Not available" }}</div>
                        <div v-if="trackingRow.delivery_status_checked_at" class="text-xs text-muted-foreground">
                            Checked at {{ formatDateTime(trackingRow.delivery_status_checked_at) }}
                        </div>
                    </div>
                    <button
                        :disabled="trackingRefreshing"
                        class="rounded-lg border px-3 py-2 text-sm hover:bg-accent disabled:opacity-50"
                        @click="refreshTrackingRow"
                        type="button"
                    >
                        {{ trackingRefreshing ? "Refreshing…" : "Refresh" }}
                    </button>
                </div>

                <div>
                    <div class="mb-2 text-sm font-semibold">History</div>
                    <div v-if="!trackingRow.tracking_logs?.length" class="text-sm text-muted-foreground">
                        No tracking history yet.
                    </div>
                    <ul v-else class="max-h-64 space-y-2 overflow-y-auto text-sm">
                        <li
                            v-for="(log, idx) in [...trackingRow.tracking_logs].reverse()"
                            :key="idx"
                            class="rounded-lg border p-2"
                        >
                            <div class="font-medium">{{ formatStatus(log.status) }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ formatDateTime(log.checked_at) }}
                                <span v-if="log.source"> · {{ log.source }}</span>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
