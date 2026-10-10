<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { ref } from "vue";

interface Account {
    id: number;
    name: string;
    type: string;
    opening_balance: number;
    current_balance: number;
    ledger_entries_count: number;
}

const props = defineProps<{ accounts: Account[]; totalCash: number }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Cash Accounts", href: route("cash-accounts.index") },
];

function money(v: number) {
    return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const openTxnFor = ref<number | null>(null);
const txnForm = useForm({ type: "deposit", amount: "", date: new Date().toISOString().slice(0, 10), notes: "" });

function submitTxn(accountId: number) {
    txnForm.post(route("cash-accounts.capital-transactions.store", accountId), {
        onSuccess: () => {
            openTxnFor.value = null;
            txnForm.reset();
        },
    });
}
</script>

<template>
    <Head title="Cash Accounts" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold">Cash Accounts</h1>
                    <p class="text-sm text-gray-500">Total cash on hand: BDT {{ money(totalCash) }}</p>
                </div>
                <Link :href="route('cash-accounts.create')" class="rounded-lg bg-black px-4 py-2 text-sm text-white">+ New Account</Link>
            </div>

            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                <div v-for="acc in accounts" :key="acc.id" class="rounded-xl border p-4">
                    <div class="flex items-center justify-between">
                        <h3 class="font-medium">{{ acc.name }}</h3>
                        <span class="rounded bg-gray-100 px-2 py-0.5 text-xs capitalize dark:bg-gray-800">{{ acc.type.replace('_', ' ') }}</span>
                    </div>
                    <p class="mt-2 text-2xl font-semibold">BDT {{ money(acc.current_balance) }}</p>
                    <p class="text-xs text-gray-500">Opening: BDT {{ money(acc.opening_balance) }} · {{ acc.ledger_entries_count }} entries</p>

                    <button class="mt-3 text-sm underline" @click="openTxnFor = openTxnFor === acc.id ? null : acc.id">
                        + Deposit / Withdraw
                    </button>

                    <div v-if="openTxnFor === acc.id" class="mt-3 space-y-2 border-t pt-3">
                        <select v-model="txnForm.type" class="w-full rounded border bg-background p-1.5 text-sm text-foreground">
                            <option value="deposit">Deposit (capital in)</option>
                            <option value="withdrawal">Withdrawal (capital out)</option>
                        </select>
                        <input v-model="txnForm.amount" type="number" min="0" step="0.01" placeholder="Amount" class="w-full rounded border p-1.5 text-sm" />
                        <input v-model="txnForm.date" type="date" class="w-full rounded border p-1.5 text-sm" />
                        <input v-model="txnForm.notes" placeholder="Notes" class="w-full rounded border p-1.5 text-sm" />
                        <button
                            class="w-full rounded bg-black px-3 py-1.5 text-sm text-white disabled:opacity-50"
                            :disabled="txnForm.processing"
                            @click="submitTxn(acc.id)"
                        >
                            Record
                        </button>
                    </div>
                </div>

                <p v-if="!accounts.length" class="text-gray-500">No cash accounts yet — create one to start tracking cash position.</p>
            </div>
        </div>
    </AppLayout>
</template>
