<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { computed } from "vue";
import { useI18n } from "vue-i18n";

interface Import {
    id: number;
    invoice_number: string | null;
    invoice_date: string | null;
    total_amount: number;
    amount_paid: number;
    due: number;
    status: string;
}

interface Payment {
    id: number;
    amount: number;
    method: string | null;
    paid_at: string;
    notes: string | null;
    allocations: { id: number; allocated_amount: number; purchase_import: { id: number; invoice_number: string | null } }[];
}

const props = defineProps<{
    supplier: any;
    imports: Import[];
    payments: Payment[];
    totalDue: number;
    cashAccounts: { id: number; name: string; type: string }[];
    preselect?: number | null;
}>();
const { t } = useI18n();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Suppliers", href: route("suppliers.index") },
    { title: props.supplier.name, href: route("suppliers.show", props.supplier.id) },
];

function money(v: number) {
    return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const dueImports = computed(() => props.imports.filter((i) => Number(i.due) > 0));

const form = useForm({
    purchase_import_ids: (props.preselect ? [props.preselect] : []) as number[],
    amount: "",
    method: "cash",
    reference: "",
    paid_at: new Date().toISOString().slice(0, 10),
    notes: "",
    cash_account_id: null as number | null,
});

const selectedDueTotal = computed(() =>
    dueImports.value.filter((i) => form.purchase_import_ids.includes(i.id)).reduce((sum, i) => sum + Number(i.due), 0)
);

function toggleImport(id: number) {
    const idx = form.purchase_import_ids.indexOf(id);
    if (idx === -1) form.purchase_import_ids.push(id);
    else form.purchase_import_ids.splice(idx, 1);
}

function submitPayment() {
    form.post(route("suppliers.bulk-payment", props.supplier.id), {
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <Head :title="supplier.name" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold">{{ supplier.name }}</h1>
                    <p class="text-sm text-gray-500">{{ supplier.phone }} · {{ supplier.address }}</p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-lg font-semibold" :class="totalDue > 0 ? 'text-red-600' : 'text-green-600'">
                        Due: BDT {{ money(totalDue) }}
                    </span>
                    <Link :href="route('suppliers.statement', supplier.id)" class="underline">{{ t('supplierLedger.statement') }}</Link>
                    <Link :href="route('suppliers.edit', supplier.id)" class="underline">Edit</Link>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="overflow-x-auto rounded-xl border">
                    <h2 class="border-b p-3 font-medium">Purchase Invoices</h2>
                    <table class="min-w-full text-sm">
                        <thead class="border-b bg-gray-50 dark:bg-gray-800">
                            <tr>
                                <th class="w-8 p-2"></th>
                                <th class="p-2 text-left">Invoice</th>
                                <th class="p-2 text-left">Date</th>
                                <th class="p-2 text-right">Total</th>
                                <th class="p-2"></th>
                                <th class="p-2 text-right">Due</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="imp in imports" :key="imp.id" class="border-b">
                                <td class="p-2">
                                    <input
                                        v-if="Number(imp.due) > 0"
                                        type="checkbox"
                                        :checked="form.purchase_import_ids.includes(imp.id)"
                                        @change="toggleImport(imp.id)"
                                    />
                                </td>
                                <td class="p-2">
                                    <Link :href="route('purchase-imports.show', imp.id)" class="underline">
                                        {{ imp.invoice_number ?? `#${imp.id}` }}
                                    </Link>
                                </td>
                                <td class="p-2 text-gray-500">{{ imp.invoice_date ?? '—' }}</td>
                                <td class="p-2 text-right">BDT {{ money(imp.total_amount) }}</td>
                                <td class="p-2 text-right"><Link :href="route('purchase-returns.create', { purchase: imp.id })" class="text-xs underline">{{ t('purchaseReturns.return') }}</Link></td>
                                <td class="p-2 text-right" :class="Number(imp.due) > 0 ? 'text-red-600' : 'text-green-600'">
                                    BDT {{ money(imp.due) }}
                                </td>
                            </tr>
                            <tr v-if="!imports.length">
                                <td colspan="6" class="p-4 text-center text-gray-500">No purchase invoices yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="rounded-xl border p-4">
                    <h2 class="mb-3 font-medium">Record Bulk Payment</h2>
                    <p class="mb-3 text-xs text-gray-500">
                        Check the invoices this payment covers, enter the one total actually paid — it auto-allocates
                        oldest-invoice-first. Selected due total: <strong>BDT {{ money(selectedDueTotal) }}</strong>
                    </p>

                    <div class="space-y-3">
                        <div>
                            <label class="mb-1 block text-sm font-medium">Amount Paid</label>
                            <input v-model="form.amount" type="number" min="0" step="0.01" class="w-full rounded-lg border p-2" />
                            <div v-if="form.errors.amount" class="mt-1 text-sm text-red-600">{{ form.errors.amount }}</div>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">Method</label>
                            <select v-model="form.method" class="w-full rounded-lg border bg-background p-2 text-foreground">
                                <option value="cash">Cash</option>
                                <option value="bkash">bKash</option>
                                <option value="bank">Bank Transfer</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">Paid From (Cash Account)</label>
                            <select v-model="form.cash_account_id" class="w-full rounded-lg border bg-background p-2 text-foreground">
                                <option :value="null">— Not tracked in cash ledger —</option>
                                <option v-for="acc in cashAccounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">{{ t('supplierLedger.reference') }}</label>
                            <input v-model="form.reference" maxlength="100" class="w-full rounded-lg border p-2" />
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">Date</label>
                            <input v-model="form.paid_at" type="date" class="w-full rounded-lg border p-2" />
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">Notes</label>
                            <input v-model="form.notes" class="w-full rounded-lg border p-2" />
                        </div>
                        <div v-if="form.errors.purchase_import_ids" class="text-sm text-red-600">
                            {{ form.errors.purchase_import_ids }}
                        </div>
                        <button
                            class="w-full rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50"
                            :disabled="form.processing || !form.purchase_import_ids.length"
                            @click="submitPayment"
                        >
                            Record Payment
                        </button>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border">
                <h2 class="border-b p-3 font-medium">Payment History</h2>
                <table class="min-w-full text-sm">
                    <thead class="border-b bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="p-2 text-left">Date</th>
                            <th class="p-2 text-left">Method</th>
                            <th class="p-2 text-right">Amount</th>
                            <th class="p-2 text-left">Allocated To</th>
                            <th class="p-2 text-left">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in payments" :key="p.id" class="border-b">
                            <td class="p-2">{{ p.paid_at }}</td>
                            <td class="p-2 capitalize">{{ p.method ?? '—' }}</td>
                            <td class="p-2 text-right font-medium">BDT {{ money(p.amount) }}</td>
                            <td class="p-2 text-xs text-gray-500">
                                <span v-for="a in p.allocations" :key="a.id" class="mr-2">
                                    {{ a.purchase_import.invoice_number ?? `#${a.purchase_import.id}` }}: BDT {{ money(a.allocated_amount) }}
                                </span>
                            </td>
                            <td class="p-2 text-gray-500">{{ p.notes ?? '—' }}</td>
                        </tr>
                        <tr v-if="!payments.length">
                            <td colspan="5" class="p-4 text-center text-gray-500">No payments recorded yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
