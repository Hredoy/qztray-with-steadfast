<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";

interface SupplierRow {
    id: number;
    name: string;
    phone: string | null;
    address: string | null;
    total_due: number;
}

defineProps<{ suppliers: SupplierRow[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Suppliers", href: route("suppliers.index") },
];

function money(v: number) {
    return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
</script>

<template>
    <Head title="Suppliers" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex items-center justify-between">
                <h1 class="text-xl font-semibold">Suppliers</h1>
                <Link :href="route('suppliers.create')" class="rounded-lg bg-black px-4 py-2 text-sm text-white">+ New Supplier</Link>
            </div>

            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-sm">
                    <thead class="border-b bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="p-3 text-left">Name</th>
                            <th class="p-3 text-left">Phone</th>
                            <th class="p-3 text-left">Address</th>
                            <th class="p-3 text-right">Total Due</th>
                            <th class="p-3 text-left">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in suppliers" :key="row.id" class="border-b">
                            <td class="p-3 font-medium">{{ row.name }}</td>
                            <td class="p-3 text-gray-500">{{ row.phone ?? '—' }}</td>
                            <td class="p-3 text-gray-500">{{ row.address ?? '—' }}</td>
                            <td class="p-3 text-right font-medium" :class="row.total_due > 0 ? 'text-red-600' : ''">
                                BDT {{ money(row.total_due) }}
                            </td>
                            <td class="p-3">
                                <Link :href="route('suppliers.show', row.id)" class="underline">View</Link>
                            </td>
                        </tr>
                        <tr v-if="!suppliers.length">
                            <td colspan="5" class="p-4 text-center text-gray-500">No suppliers yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
