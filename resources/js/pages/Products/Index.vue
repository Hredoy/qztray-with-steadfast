<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { ref } from 'vue';

interface Variant {
    id: number;
    variant_name: string | null;
    sku: string | null;
    cost_price: number;
    sale_price: number;
    stock: number;
    total_purchased: number;
    price_details: PriceDetail[];
}

interface PriceRecord {
    id: number;
    purchase_import_id: number;
    invoice_number: string | null;
    supplier: string | null;
    quantity: number;
    unit_cost: number;
    total_cost: number;
    created_at: string | null;
}

interface PriceDetail {
    unit_cost: number;
    sale_price: number;
    quantity: number;
    total_cost: number;
    records: PriceRecord[];
}

interface Product {
    id: number;
    name: string;
    sku: string | null;
    category: string | null;
    image_path: string | null;
    total_stock: number;
    total_purchased: number;
    variants: Variant[];
}

defineProps<{ products: Product[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: route('dashboard') },
    { title: 'Products', href: route('products.index') },
];

const expanded = ref<Set<number>>(new Set());

function toggle(id: number) {
    if (expanded.value.has(id)) {
        expanded.value.delete(id);
    } else {
        expanded.value.add(id);
    }
}

function money(value: number | string | null) {
    return Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}
</script>

<template>
    <Head title="Products" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex items-center justify-between">
                <h1 class="text-xl font-semibold">Products & Stock</h1>
                <div class="flex items-center gap-2">
                    <Link :href="route('products.barcodes')" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium hover:bg-gray-50">
                        Barcode Labels
                    </Link>
                    <Link :href="route('purchase-imports.create')" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium hover:bg-gray-50">
                        + Import Invoice
                    </Link>
                    <Link :href="route('products.create')" class="rounded-lg bg-black px-4 py-2 text-white text-sm">
                        + New Product
                    </Link>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-sm">
                    <thead class="border-b bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="w-8 p-3"></th>
                            <th class="p-3 text-left">Product</th>
                            <th class="p-3 text-left">SKU</th>
                            <th class="p-3 text-left">Category</th>
                            <th class="p-3 text-center">Variants</th>
                            <th class="p-3 text-right">Purchased</th>
                            <th class="p-3 text-right">Total Stock</th>
                            <th class="p-3 text-left">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="product in products" :key="product.id">
                            <tr
                                class="border-b cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800"
                                @click="toggle(product.id)"
                            >
                                <td class="p-3 text-gray-400">
                                    <svg
                                        class="h-4 w-4 transition-transform"
                                        :class="{ 'rotate-90': expanded.has(product.id) }"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                    </svg>
                                </td>
                                <td class="p-3 font-medium">
                                    <img v-if="product.image_path" :src="product.image_path" class="mr-2 inline-block h-6 w-6 rounded object-cover align-middle" />
                                    {{ product.name }}
                                </td>
                                <td class="p-3 text-gray-500">{{ product.sku ?? '—' }}</td>
                                <td class="p-3 text-gray-500">{{ product.category ?? '—' }}</td>
                                <td class="p-3 text-center text-gray-500">{{ product.variants.length }}</td>
                                <td class="p-3 text-right text-gray-500">{{ product.total_purchased }}</td>
                                <td class="p-3 text-right font-semibold" :class="product.total_stock === 0 ? 'text-red-500' : ''">
                                    {{ product.total_stock }}
                                </td>
                                <td class="p-3" @click.stop>
                                    <Link :href="route('products.edit', product.id)" class="underline">Edit</Link>
                                </td>
                            </tr>

                            <!-- Variant rows -->
                            <template v-if="expanded.has(product.id)">
                                <template v-for="v in product.variants" :key="v.id">
                                    <tr class="border-b bg-gray-50/50 dark:bg-gray-900/30">
                                        <td class="p-3"></td>
                                        <td class="p-3 pl-8 text-gray-600">
                                            {{ v.variant_name ?? '(default)' }}
                                        </td>
                                        <td class="p-3 text-gray-500 text-xs">{{ v.sku ?? '—' }}</td>
                                        <td class="p-3 text-center text-xs text-gray-500">
                                            Cost: BDT {{ money(v.cost_price) }}
                                            &nbsp;|&nbsp;
                                            Sale: BDT {{ money(v.sale_price) }}
                                        </td>
                                        <td class="p-3 text-right text-gray-500">{{ v.total_purchased }}</td>
                                        <td class="p-3 text-right" :class="v.stock === 0 ? 'text-red-500' : 'text-green-600'">
                                            {{ v.stock }}
                                        </td>
                                    </tr>
                                    <tr v-if="v.price_details.length" class="border-b bg-white dark:bg-gray-950">
                                        <td class="p-3"></td>
                                        <td colspan="7" class="p-3 pl-8">
                                            <div class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800">
                                                <table class="min-w-full text-xs">
                                                    <thead class="bg-gray-50 text-gray-500 dark:bg-gray-900">
                                                        <tr>
                                                            <th class="p-2 text-left">Unit Cost</th>
                                                            <th class="p-2 text-left">Sale Price</th>
                                                            <th class="p-2 text-right">Qty</th>
                                                            <th class="p-2 text-right">Total Cost</th>
                                                            <th class="p-2 text-left">Recent Records</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <tr v-for="detail in v.price_details" :key="detail.unit_cost" class="border-t">
                                                            <td class="p-2 font-medium">BDT {{ money(detail.unit_cost) }}</td>
                                                            <td class="p-2">BDT {{ money(detail.sale_price) }}</td>
                                                            <td class="p-2 text-right">{{ detail.quantity }}</td>
                                                            <td class="p-2 text-right">BDT {{ money(detail.total_cost) }}</td>
                                                            <td class="p-2">
                                                                <div class="flex flex-wrap gap-1.5">
                                                                    <Link
                                                                        v-for="record in detail.records"
                                                                        :key="record.id"
                                                                        :href="route('purchase-imports.show', record.purchase_import_id)"
                                                                        class="rounded border border-gray-200 px-2 py-1 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-900"
                                                                    >
                                                                        {{ record.invoice_number ?? `Import #${record.purchase_import_id}` }}
                                                                        <span class="text-gray-500">
                                                                            / {{ record.quantity }} pcs
                                                                        </span>
                                                                    </Link>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-else class="border-b bg-white dark:bg-gray-950">
                                        <td class="p-3"></td>
                                        <td colspan="7" class="p-3 pl-8 text-xs text-gray-500">
                                            No confirmed purchase records linked to this variant yet.
                                        </td>
                                    </tr>
                                </template>
                            </template>
                        </template>

                        <tr v-if="!products.length">
                            <td colspan="8" class="p-6 text-center text-gray-500">
                                No products yet. <Link :href="route('purchase-imports.create')" class="underline text-blue-600">Import your first invoice.</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
