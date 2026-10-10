<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";

defineProps<{ cashAccounts: { id: number; name: string; type: string }[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Assets", href: route("assets.index") },
    { title: "New", href: route("assets.create") },
];

const form = useForm({
    name: "",
    category: "",
    cost: "",
    purchase_date: new Date().toISOString().slice(0, 10),
    notes: "",
    cash_account_id: null as number | null,
});

function submit() {
    form.post(route("assets.store"));
}
</script>

<template>
    <Head title="New Asset" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Add Asset</h2>
                <Link :href="route('assets.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border p-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Name</label>
                        <input v-model="form.name" class="w-full rounded-lg border p-2" />
                        <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Category</label>
                        <input v-model="form.category" placeholder="e.g. furniture, equipment" class="w-full rounded-lg border p-2" />
                        <div v-if="form.errors.category" class="mt-1 text-sm text-red-600">{{ form.errors.category }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Cost</label>
                        <input v-model="form.cost" type="number" min="0" step="0.01" class="w-full rounded-lg border p-2" />
                        <div v-if="form.errors.cost" class="mt-1 text-sm text-red-600">{{ form.errors.cost }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Purchase Date</label>
                        <input v-model="form.purchase_date" type="date" class="w-full rounded-lg border p-2" />
                        <div v-if="form.errors.purchase_date" class="mt-1 text-sm text-red-600">{{ form.errors.purchase_date }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Paid From (Cash Account)</label>
                        <select v-model="form.cash_account_id" class="w-full rounded-lg border bg-background p-2 text-foreground">
                            <option :value="null">— Not tracked in cash ledger —</option>
                            <option v-for="acc in cashAccounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Notes</label>
                        <textarea v-model="form.notes" rows="3" class="w-full rounded-lg border p-2"></textarea>
                    </div>
                </div>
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
