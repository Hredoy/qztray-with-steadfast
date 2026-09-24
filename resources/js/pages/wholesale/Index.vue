<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { ExternalLink, RefreshCw, Save } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface Category {
    id: string;
    name: string;
}

interface Variation {
    id: string;
    sku: string | null;
    name: string | null;
    stock: number;
    movedrop_price: number;
    customer_price: number;
}

interface WholesaleProduct {
    id: string;
    sku: string | null;
    title: string;
    description: string | null;
    image: string | null;
    stock: number;
    movedrop_price: number;
    customer_price: number;
    delivery_charge: number;
    local_delivery_charge: number;
    markup_percent: number;
    variations: Variation[];
}

interface WholesaleOrder {
    id: number;
    order_number: string;
    product_name: string;
    quantity: number;
    total: string | number;
    customer_name: string;
    customer_phone: string;
    status: string;
    tracking_code: string | null;
    tracking_status: string | null;
    created_at: string;
}

const props = defineProps<{
    configured: boolean;
    collectionUrl: string;
    categories: Category[];
    products: WholesaleProduct[];
    filters: { category_id: string };
    markup: {
        low: number;
        mid: number;
        high: number;
        mid_threshold: number;
        high_threshold: number;
    };
    orders: WholesaleOrder[];
    error: string | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: route('dashboard') },
    { title: 'Wholesale Products', href: route('wholesale-products.index') },
];

const selectedCategory = ref(props.filters.category_id ?? '');
const orderForms = reactive<Record<number, { status: string; tracking_code: string; tracking_status: string }>>({});

props.orders.forEach((order) => {
    orderForms[order.id] = {
        status: order.status,
        tracking_code: order.tracking_code ?? '',
        tracking_status: order.tracking_status ?? '',
    };
});

const selectedCategoryName = computed(() => {
    return props.categories.find((category) => category.id === selectedCategory.value)?.name ?? 'All categories';
});

function applyCategory() {
    router.get(
        route('wholesale-products.index'),
        { category_id: selectedCategory.value || undefined },
        { preserveState: true, replace: true },
    );
}

function updateOrder(order: WholesaleOrder) {
    router.put(route('wholesale-orders.update', order.id), orderForms[order.id], {
        preserveScroll: true,
    });
}

function money(value: number | string | null) {
    return Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}
</script>

<template>
    <Head title="Wholesale Products" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 p-4">
            <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                <div>
                    <h1 class="text-xl font-semibold">Wholesale Products</h1>
                    <p class="mt-1 text-sm text-gray-500">
                        MoveDrop catalog with customer selling prices and marked-up delivery charges.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('customer-dashboard')"
                        class="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-gray-50"
                    >
                        <ExternalLink class="h-4 w-4" />
                        Customer dashboard
                    </Link>
                    <a
                        :href="collectionUrl"
                        target="_blank"
                        class="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-gray-50"
                    >
                        <ExternalLink class="h-4 w-4" />
                        Postman collection
                    </a>
                </div>
            </div>

            <div v-if="!configured" class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                Add <span class="font-semibold">MOVEDROP_BASE_URL</span> and optionally
                <span class="font-semibold">MOVEDROP_API_TOKEN</span> in your environment to connect the MoveDrop API.
            </div>

            <div v-if="error" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                {{ error }}
            </div>

            <div class="grid gap-3 md:grid-cols-4">
                <div class="rounded-lg border p-4">
                    <div class="text-sm text-gray-500">Low price profit</div>
                    <div class="mt-1 text-2xl font-semibold">{{ markup.low }}%</div>
                    <div class="mt-1 text-xs text-gray-500">Below BDT {{ money(markup.mid_threshold) }}</div>
                </div>
                <div class="rounded-lg border p-4">
                    <div class="text-sm text-gray-500">Mid price profit</div>
                    <div class="mt-1 text-2xl font-semibold">{{ markup.mid }}%</div>
                    <div class="mt-1 text-xs text-gray-500">From BDT {{ money(markup.mid_threshold) }}</div>
                </div>
                <div class="rounded-lg border p-4">
                    <div class="text-sm text-gray-500">High price profit</div>
                    <div class="mt-1 text-2xl font-semibold">{{ markup.high }}%</div>
                    <div class="mt-1 text-xs text-gray-500">From BDT {{ money(markup.high_threshold) }}</div>
                </div>
                <div class="rounded-lg border p-4">
                    <div class="text-sm text-gray-500">Showing category</div>
                    <div class="mt-1 truncate text-lg font-semibold">{{ selectedCategoryName }}</div>
                    <div class="mt-1 text-xs text-gray-500">{{ products.length }} products loaded</div>
                </div>
            </div>

            <div class="flex flex-col gap-2 rounded-lg border p-4 md:flex-row md:items-end">
                <div class="w-full md:max-w-sm">
                    <label class="mb-1 block text-sm font-medium">MoveDrop category</label>
                    <select v-model="selectedCategory" class="w-full rounded-lg border bg-background p-2 text-foreground">
                        <option value="">All categories</option>
                        <option v-for="category in categories" :key="category.id" :value="category.id">
                            {{ category.name }}
                        </option>
                    </select>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-black px-4 py-2 text-sm text-white disabled:opacity-50"
                    :disabled="!configured"
                    @click="applyCategory"
                >
                    <RefreshCw class="h-4 w-4" />
                    Load products
                </button>
            </div>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <div v-for="product in products" :key="product.id" class="overflow-hidden rounded-lg border bg-white">
                    <div class="aspect-[4/3] bg-gray-100">
                        <img
                            v-if="product.image"
                            :src="product.image"
                            :alt="product.title"
                            class="h-full w-full object-cover"
                        />
                    </div>
                    <div class="space-y-3 p-4">
                        <div>
                            <h2 class="line-clamp-2 font-semibold">{{ product.title }}</h2>
                            <p class="mt-1 text-xs text-gray-500">{{ product.sku ?? product.id }}</p>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div>
                                <div class="text-gray-500">MoveDrop price</div>
                                <div class="font-medium">BDT {{ money(product.movedrop_price) }}</div>
                            </div>
                            <div>
                                <div class="text-gray-500">Customer price</div>
                                <div class="font-semibold">BDT {{ money(product.customer_price) }}</div>
                            </div>
                            <div>
                                <div class="text-gray-500">Delivery</div>
                                <div>BDT {{ money(product.delivery_charge) }}</div>
                            </div>
                            <div>
                                <div class="text-gray-500">Local delivery</div>
                                <div>BDT {{ money(product.local_delivery_charge) }}</div>
                            </div>
                        </div>
                        <div class="text-xs text-gray-500">
                            {{ product.markup_percent }}% extra added to product, delivery, and local delivery charges.
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="configured && !products.length" class="rounded-lg border p-6 text-center text-sm text-gray-500">
                No products found for this category.
            </div>

            <section class="mt-2">
                <h2 class="mb-3 text-lg font-semibold">Customer Orders</h2>
                <div class="overflow-x-auto rounded-lg border">
                    <table class="min-w-full text-sm">
                        <thead class="border-b bg-gray-50">
                            <tr>
                                <th class="p-3 text-left">Order</th>
                                <th class="p-3 text-left">Customer</th>
                                <th class="p-3 text-left">Product</th>
                                <th class="p-3 text-right">Total</th>
                                <th class="p-3 text-left">Tracking</th>
                                <th class="p-3 text-left">Update</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="order in orders" :key="order.id" class="border-b">
                                <td class="p-3 font-medium">{{ order.order_number }}</td>
                                <td class="p-3">
                                    {{ order.customer_name }}
                                    <div class="text-xs text-gray-500">{{ order.customer_phone }}</div>
                                </td>
                                <td class="p-3">
                                    {{ order.product_name }}
                                    <div class="text-xs text-gray-500">Qty {{ order.quantity }}</div>
                                </td>
                                <td class="p-3 text-right">BDT {{ money(order.total) }}</td>
                                <td class="p-3">
                                    <input v-model="orderForms[order.id].tracking_code" class="mb-2 w-40 rounded border p-2" placeholder="Tracking code" />
                                    <input v-model="orderForms[order.id].tracking_status" class="w-40 rounded border p-2" placeholder="Tracking status" />
                                </td>
                                <td class="p-3">
                                    <select v-model="orderForms[order.id].status" class="mb-2 w-36 rounded border bg-background p-2 text-foreground">
                                        <option value="pending">Pending</option>
                                        <option value="processing">Processing</option>
                                        <option value="shipped">Shipped</option>
                                        <option value="completed">Completed</option>
                                        <option value="cancelled">Cancelled</option>
                                    </select>
                                    <button
                                        type="button"
                                        class="flex items-center gap-2 rounded-lg border px-3 py-2 hover:bg-gray-50"
                                        @click="updateOrder(order)"
                                    >
                                        <Save class="h-4 w-4" />
                                        Save
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!orders.length">
                                <td colspan="6" class="p-6 text-center text-gray-500">No wholesale orders yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
