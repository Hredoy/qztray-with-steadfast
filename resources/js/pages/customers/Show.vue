<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { useI18n } from "vue-i18n";

const { t } = useI18n();

const props = defineProps<{ customer: any; totals: { spend: number; paid: number; due: number }; ledgerBalance: number; cashAccounts: { id: number; name: string }[] }>();

const collect = useForm({ amount: '', cash_account_id: '', method: 'cash', ref: '' });
function submitCollect() {
    collect.post(route('receivables.collect', props.customer.id), { preserveScroll: true, onSuccess: () => collect.reset('amount', 'ref') });
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Customers", href: route("customers.index") },
    { title: "View", href: route("customers.show", props.customer.id) },
];

function destroyCustomer() {
    if (!confirm("Delete this customer?")) return;
    router.delete(route("customers.destroy", props.customer.id));
}
</script>

<template>
    <Head title="Customer Details" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-4 p-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ customer.name }}</h2>
                <div class="flex gap-3">
                    <Link :href="route('customers.edit', customer.id)" class="underline">Edit</Link>
                    <button class="text-red-600 underline" @click="destroyCustomer">Delete</button>
                    <Link :href="route('customers.index')" class="underline">Back</Link>
                </div>
            </div>

            <div class="rounded-xl border p-4 text-sm">
                <div class="grid gap-3 md:grid-cols-2">
                    <div><span class="font-medium">Name:</span> {{ customer.name }}</div>
                    <div><span class="font-medium">Phone:</span> {{ customer.phone }}</div>
                    <div><span class="font-medium">{{ t("customers.group") }}:</span> {{ customer.group?.name ?? t("customers.noGroup") }}</div>
                    <div class="md:col-span-2">
                        <span class="font-medium">Addresses:</span>
                        <div v-for="address in customer.addresses" :key="address.id">{{ address.address }}</div>
                    </div>
                </div>
            </div>

            <div class="grid gap-3 md:grid-cols-3">
                <div class="rounded-xl border p-4">
                    <div class="text-sm text-gray-500">Total Spend</div>
                    <div class="text-xl font-semibold">{{ Number(totals.spend).toFixed(2) }}</div>
                </div>
                <div class="rounded-xl border p-4">
                    <div class="text-sm text-gray-500">Total Paid</div>
                    <div class="text-xl font-semibold">{{ Number(totals.paid).toFixed(2) }}</div>
                </div>
                <div class="rounded-xl border p-4">
                    <div class="text-sm text-gray-500">Total Due</div>
                    <div class="text-xl font-semibold">{{ Number(totals.due).toFixed(2) }}</div>
                </div>
            </div>

            <form class="space-y-2 rounded-xl border p-4 text-sm" @submit.prevent="submitCollect">
                <div class="flex items-center justify-between">
                    <h3 class="font-semibold">{{ t("receivables.collect.title") }}</h3>
                    <span>{{ t("receivables.collect.balance") }}: <b>{{ Number(ledgerBalance).toFixed(2) }}</b>
                        · <Link :href="route('receivables.statement', customer.id)" class="underline">{{ t("receivables.collect.viewStatement") }}</Link></span>
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    <label>{{ t("receivables.collect.amount") }} <input v-model="collect.amount" type="number" step="0.01" min="0.01" required class="block rounded-lg border p-2" /></label>
                    <label>{{ t("receivables.collect.account") }}
                        <select v-model="collect.cash_account_id" required class="block rounded-lg border p-2">
                            <option value="" disabled />
                            <option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                        </select>
                    </label>
                    <label>{{ t("receivables.collect.method") }}
                        <select v-model="collect.method" class="block rounded-lg border p-2">
                            <option v-for="m in ['cash', 'bkash', 'nagad', 'bank']" :key="m" :value="m">{{ m }}</option>
                        </select>
                    </label>
                    <label>{{ t("receivables.collect.ref") }} <input v-model="collect.ref" class="block rounded-lg border p-2" /></label>
                    <button type="submit" :disabled="collect.processing" class="rounded-lg bg-black px-4 py-2 text-white">{{ t("receivables.collect.submit") }}</button>
                </div>
                <p class="text-gray-500">{{ t("receivables.collect.hint") }}</p>
                <p v-for="(e, k) in collect.errors" :key="k" class="text-red-600">{{ e }}</p>
            </form>

            <div class="rounded-xl border p-4">
                <h3 class="mb-3 font-semibold">Order Notes</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="border-b">
                            <tr>
                                <th class="p-2 text-left">#</th>
                                <th class="p-2 text-left">Product List</th>
                                <th class="p-2 text-left">Paid</th>
                                <th class="p-2 text-left">Due</th>
                                <th class="p-2 text-left">Total</th>
                                <th class="p-2 text-left">Invoice</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="note in customer.order_notes" :key="note.id" class="border-b">
                                <td class="p-2">{{ note.id }}</td>
                                <td class="whitespace-pre-wrap p-2">{{ note.product_list }}</td>
                                <td class="p-2">{{ Number(note.paid).toFixed(2) }}</td>
                                <td class="p-2">{{ Number(note.due).toFixed(2) }}</td>
                                <td class="p-2">{{ Number(note.total).toFixed(2) }}</td>
                                <td class="p-2">
                                    <Link v-if="note.invoice" :href="route('invoices.show', note.invoice.id)" class="underline">
                                        {{ note.invoice.invoice_id }}
                                    </Link>
                                    <span v-else>-</span>
                                </td>
                            </tr>
                            <tr v-if="!customer.order_notes.length">
                                <td colspan="6" class="p-3 text-center text-gray-500">No order notes found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-xl border p-4">
                <h3 class="mb-3 font-semibold">Invoices</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="border-b">
                            <tr>
                                <th class="p-2 text-left">Invoice</th>
                                <th class="p-2 text-left">COD</th>
                                <th class="p-2 text-left">Total</th>
                                <th class="p-2 text-left">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="invoice in customer.invoices" :key="invoice.id" class="border-b">
                                <td class="p-2">{{ invoice.invoice_id }}</td>
                                <td class="p-2">{{ Number(invoice.cod).toFixed(2) }}</td>
                                <td class="p-2">{{ Number(invoice.total).toFixed(2) }}</td>
                                <td class="p-2">
                                    <Link :href="route('invoices.show', invoice.id)" class="underline">View</Link>
                                </td>
                            </tr>
                            <tr v-if="!customer.invoices.length">
                                <td colspan="4" class="p-3 text-center text-gray-500">No invoices found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
