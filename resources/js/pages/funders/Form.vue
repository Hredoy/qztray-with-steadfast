<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";

interface Funder {
    id: number;
    name: string;
    is_owner: boolean;
    return_capital: boolean;
    profit_share_pct: number | string;
    is_active: boolean;
    notes: string | null;
}

const props = defineProps<{ funder: Funder | null }>();

const isOwner = !!props.funder?.is_owner;

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Investors", href: route("funders.index") },
    props.funder
        ? { title: props.funder.name, href: route("funders.edit", props.funder.id) }
        : { title: "New", href: route("funders.create") },
];

const form = useForm({
    name: props.funder?.name ?? "",
    return_capital: props.funder?.return_capital ?? true,
    profit_share_pct: props.funder ? String(props.funder.profit_share_pct) : "0",
    is_active: props.funder?.is_active ?? true,
    notes: props.funder?.notes ?? "",
});

function submit() {
    if (props.funder) {
        form.put(route("funders.update", props.funder.id));
    } else {
        form.post(route("funders.store"));
    }
}
</script>

<template>
    <Head :title="funder ? `Edit ${funder.name}` : 'New Investor'" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ funder ? `Edit ${funder.name}` : "New Investor" }}</h2>
                <Link :href="funder ? route('funders.show', funder.id) : route('funders.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border p-4">
                <p v-if="isOwner" class="mb-4 rounded bg-gray-100 p-2 text-sm dark:bg-gray-800">
                    This is the owner row. Its terms are locked: the owner keeps 100% of the profit on their own stock, gets no
                    capital back and is never paid out. Only the name and notes can be changed.
                </p>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Name</label>
                        <input v-model="form.name" class="w-full rounded-lg border p-2" />
                        <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Profit share (%)</label>
                        <input v-model="form.profit_share_pct" type="number" min="0" max="100" step="0.01" :disabled="isOwner" class="w-full rounded-lg border p-2 disabled:opacity-50" />
                        <p class="mt-1 text-xs text-gray-500">Share of the profit on this investor's products that is paid to them.</p>
                        <div v-if="form.errors.profit_share_pct" class="mt-1 text-sm text-red-600">{{ form.errors.profit_share_pct }}</div>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.return_capital" type="checkbox" :disabled="isOwner" />
                        Return capital (the cost of each item sold is paid back to the investor)
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.is_active" type="checkbox" :disabled="isOwner" />
                        Active (shown on purchase and product forms)
                    </label>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Notes</label>
                        <textarea v-model="form.notes" rows="3" class="w-full rounded-lg border p-2"></textarea>
                        <div v-if="form.errors.notes" class="mt-1 text-sm text-red-600">{{ form.errors.notes }}</div>
                    </div>
                </div>
                <div class="mt-4 flex justify-end">
                    <button class="rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50" :disabled="form.processing" @click="submit">
                        {{ funder ? "Save" : "Create" }}
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
