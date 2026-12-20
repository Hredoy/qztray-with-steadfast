<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import ExpenseForm from "./partials/ExpenseForm.vue";
import type { BreadcrumbItem } from "@/types";

const props = defineProps<{
    expense: any;
    categories: string[];
    cashAccounts: { id: number; name: string; type: string }[];
    funders: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Expenses", href: route("expenses.index") },
    { title: "Edit", href: route("expenses.edit", props.expense.id) },
];

const form = useForm({
    category: props.expense.category,
    amount: props.expense.amount,
    date: props.expense.date,
    description: props.expense.description ?? "",
    is_recurring: props.expense.is_recurring,
    recurrence_interval: props.expense.recurrence_interval ?? "monthly",
    cash_account_id: props.expense.cash_account_id,
    funder_id: props.expense.funder_id,
});

function submit() {
    form.put(route("expenses.update", props.expense.id));
}
</script>

<template>
    <Head title="Edit Expense" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Edit Expense</h2>
                <Link :href="route('expenses.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border p-4">
                <ExpenseForm :form="form" :categories="categories" :cash-accounts="cashAccounts" :funders="funders" :lock-cash-account="!!expense.cash_account_id" />
                <p v-if="expense.cash_account_id" class="mt-2 text-xs text-gray-500">
                    Cash account is locked after saving to keep the ledger audit trail simple.
                </p>
                <div class="mt-4 flex justify-end">
                    <button
                        class="rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50"
                        :disabled="form.processing"
                        @click="submit"
                    >
                        Update
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
