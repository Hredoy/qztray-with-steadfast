<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Cash Accounts", href: route("cash-accounts.index") },
    { title: "New", href: route("cash-accounts.create") },
];

const form = useForm({
    name: "",
    type: "cash_in_hand",
    opening_balance: "",
});

function submit() {
    form.post(route("cash-accounts.store"));
}
</script>

<template>
    <Head title="New Cash Account" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">New Cash Account</h2>
                <Link :href="route('cash-accounts.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border p-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Name</label>
                        <input v-model="form.name" placeholder="e.g. Cash Box, DBBL Account, bKash Merchant" class="w-full rounded-lg border p-2" />
                        <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Type</label>
                        <select v-model="form.type" class="w-full rounded-lg border bg-background p-2 text-foreground">
                            <option value="cash_in_hand">Cash in Hand</option>
                            <option value="bank">Bank</option>
                            <option value="mobile_banking">Mobile Banking</option>
                        </select>
                        <div v-if="form.errors.type" class="mt-1 text-sm text-red-600">{{ form.errors.type }}</div>
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Opening Balance (Opening Capital)</label>
                        <input v-model="form.opening_balance" type="number" min="0" step="0.01" class="w-full rounded-lg border p-2" />
                        <p class="mt-1 text-xs text-gray-500">
                            Your best estimate of what's currently in this account, as of today. This is logged as the
                            one-time "Opening Capital" entry for the account — no need to reconstruct history before today.
                        </p>
                        <div v-if="form.errors.opening_balance" class="mt-1 text-sm text-red-600">{{ form.errors.opening_balance }}</div>
                    </div>
                </div>
                <div class="mt-4 flex justify-end">
                    <button
                        class="rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50"
                        :disabled="form.processing"
                        @click="submit"
                    >
                        Create
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
