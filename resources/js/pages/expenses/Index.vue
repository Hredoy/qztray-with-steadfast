<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";

interface Expense {
    id: number;
    category: string;
    amount: number;
    date: string;
    description: string | null;
    is_recurring: boolean;
    recurrence_interval: string | null;
    cash_account: { id: number; name: string } | null;
    funder: { id: number; name: string } | null;
}

defineProps<{
    expenses: { data: Expense[]; links: any[]; total: number };
    categories: string[];
    totalThisMonth: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Expenses", href: route("expenses.index") },
];

function money(v: number) {
    return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function destroyExpense(id: number) {
    if (!confirm("Delete this expense?")) return;
    router.delete(route("expenses.destroy", id));
}
</script>

<template>
    <Head title="Expenses" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold">Expenses</h1>
                    <p class="text-sm text-gray-500">This month: BDT {{ money(totalThisMonth) }}</p>
                </div>
                <Link :href="route('expenses.create')" class="rounded-lg bg-black px-4 py-2 text-sm text-white">+ New Expense</Link>
            </div>

            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-sm">
                    <thead class="border-b bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="p-3 text-left">Date</th>
                            <th class="p-3 text-left">Category</th>
                            <th class="p-3 text-left">Description</th>
                            <th class="p-3 text-left">Cash Account</th>
                            <th class="p-3 text-left">Investor</th>
                            <th class="p-3 text-center">Recurring</th>
                            <th class="p-3 text-right">Amount</th>
                            <th class="p-3 text-left">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in expenses.data" :key="row.id" class="border-b">
                            <td class="p-3">{{ row.date }}</td>
                            <td class="p-3 capitalize">{{ row.category.replace('_', ' ') }}</td>
                            <td class="p-3 text-gray-500">{{ row.description ?? '—' }}</td>
                            <td class="p-3 text-gray-500">{{ row.cash_account?.name ?? '—' }}</td>
                            <td class="p-3 text-gray-500">{{ row.funder?.name ?? '—' }}</td>
                            <td class="p-3 text-center">
                                <span v-if="row.is_recurring" class="rounded bg-blue-100 px-2 py-0.5 text-xs text-blue-700">
                                    {{ row.recurrence_interval }}
                                </span>
                                <span v-else class="text-gray-400">—</span>
                            </td>
                            <td class="p-3 text-right font-medium">BDT {{ money(row.amount) }}</td>
                            <td class="flex gap-2 p-3">
                                <Link :href="route('expenses.edit', row.id)" class="underline">Edit</Link>
                                <button class="text-red-600 underline" @click="destroyExpense(row.id)">Delete</button>
                            </td>
                        </tr>
                        <tr v-if="!expenses.data.length">
                            <td colspan="8" class="p-4 text-center text-gray-500">No expenses logged yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="link in expenses.links"
                    :key="link.url + link.label"
                    :href="link.url || ''"
                    class="rounded border px-3 py-1"
                    :class="{ 'bg-black text-white': link.active, 'pointer-events-none opacity-50': !link.url }"
                    v-html="link.label"
                />
            </div>
        </div>
    </AppLayout>
</template>
