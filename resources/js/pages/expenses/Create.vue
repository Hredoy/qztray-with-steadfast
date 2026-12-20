<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import ExpenseForm from "./partials/ExpenseForm.vue";
import type { BreadcrumbItem } from "@/types";

const props = defineProps<{
    categories: string[];
    cashAccounts: { id: number; name: string; type: string }[];
    funders: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Expenses", href: route("expenses.index") },
    { title: "New", href: route("expenses.create") },
];

const form = useForm({
    category: "",
    amount: "",
    date: new Date().toISOString().slice(0, 10),
    description: "",
    is_recurring: false,
    recurrence_interval: "monthly",
    cash_account_id: null as number | null,
    funder_id: null as number | null,
});

function submit() {
    form.post(route("expenses.store"));
}
</script>

<template>
    <Head title="New Expense" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Log Expense</h2>
                <Link :href="route('expenses.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border p-4">
                <ExpenseForm :form="form" :categories="categories" :cash-accounts="cashAccounts" :funders="funders" />
                <div class="mt-4 flex justify-end">
                    <button
                        class="rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50"
                        :disabled="form.processing"
                        @click="submit"
                    >
                        Save
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
