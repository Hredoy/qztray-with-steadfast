<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";

interface AssetRow {
    id: number;
    name: string;
    category: string | null;
    cost: number;
    purchase_date: string;
    status: string;
    notes: string | null;
    cash_account: { id: number; name: string } | null;
}

const props = defineProps<{
    assets: AssetRow[];
    statuses: string[];
    totalValue: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Assets", href: route("assets.index") },
];

function money(v: number) {
    return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function setStatus(asset: AssetRow, status: string) {
    router.put(route("assets.update", asset.id), { status, notes: asset.notes ?? "" }, { preserveScroll: true });
}

function destroyAsset(id: number) {
    if (!confirm("Remove this asset?")) return;
    router.delete(route("assets.destroy", id));
}
</script>

<template>
    <Head title="Assets" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold">Assets</h1>
                    <p class="text-sm text-gray-500">In-use value: BDT {{ money(totalValue) }}</p>
                </div>
                <Link :href="route('assets.create')" class="rounded-lg bg-black px-4 py-2 text-sm text-white">+ New Asset</Link>
            </div>

            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-sm">
                    <thead class="border-b bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="p-3 text-left">Name</th>
                            <th class="p-3 text-left">Category</th>
                            <th class="p-3 text-left">Purchased</th>
                            <th class="p-3 text-right">Cost</th>
                            <th class="p-3 text-left">Cash Account</th>
                            <th class="p-3 text-left">Status</th>
                            <th class="p-3 text-left">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in assets" :key="row.id" class="border-b">
                            <td class="p-3 font-medium">{{ row.name }}</td>
                            <td class="p-3 text-gray-500">{{ row.category ?? '—' }}</td>
                            <td class="p-3">{{ row.purchase_date }}</td>
                            <td class="p-3 text-right">BDT {{ money(row.cost) }}</td>
                            <td class="p-3 text-gray-500">{{ row.cash_account?.name ?? '—' }}</td>
                            <td class="p-3">
                                <select
                                    :value="row.status"
                                    class="rounded border bg-background p-1 text-xs text-foreground"
                                    @change="setStatus(row, ($event.target as HTMLSelectElement).value)"
                                >
                                    <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ') }}</option>
                                </select>
                            </td>
                            <td class="p-3">
                                <button class="text-red-600 underline" @click="destroyAsset(row.id)">Delete</button>
                            </td>
                        </tr>
                        <tr v-if="!assets.length">
                            <td colspan="7" class="p-4 text-center text-gray-500">No assets registered yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
