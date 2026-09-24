<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { PackageCheck, Search, ShoppingCart } from 'lucide-vue-next';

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
    image: string | null;
    stock: number;
    customer_price: number;
    delivery_charge: number;
    local_delivery_charge: number;
    variations: Variation[];
}

interface WholesaleOrder {
    id: number;
    order_number: string;
    product_name: string;
    quantity: number;
    total: string | number;
    customer_name: string;
    status: string;
    tracking_code: string | null;
    tracking_status: string | null;
    created_at: string;
}

const props = defineProps<{
    configured: boolean;
    categories: Category[];
    products: WholesaleProduct[];
    filters: { category_id: string; track: string; phone: string };
    orders: WholesaleOrder[];
    error: string | null;
}>();

const selectedCategory = ref(props.filters.category_id ?? '');
const trackingNumber = ref(props.filters.track ?? '');
const trackingPhone = ref(props.filters.phone ?? '');
const selectedProduct = ref<WholesaleProduct | null>(null);
const selectedVariationId = ref('');

const form = useForm({
    movedrop_product_id: '',
    movedrop_variation_id: '',
    sku: '',
    product_name: '',
    variation_name: '',
    quantity: 1,
    unit_price: 0,
    delivery_charge: 0,
    local_delivery_charge: 0,
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    customer_address: '',
    notes: '',
});

const selectedVariation = computed(() => {
    return selectedProduct.value?.variations.find((variation) => variation.id === selectedVariationId.value) ?? null;
});

const orderTotal = computed(() => {
    return Number(form.unit_price || 0) * Number(form.quantity || 1)
        + Number(form.delivery_charge || 0)
        + Number(form.local_delivery_charge || 0);
});

function chooseProduct(product: WholesaleProduct) {
    selectedProduct.value = product;
    selectedVariationId.value = product.variations[0]?.id ?? '';
    applyProductToForm();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function applyProductToForm() {
    if (!selectedProduct.value) return;

    const variation = selectedVariation.value;

    form.movedrop_product_id = selectedProduct.value.id;
    form.movedrop_variation_id = variation?.id ?? '';
    form.sku = variation?.sku ?? selectedProduct.value.sku ?? '';
    form.product_name = selectedProduct.value.title;
    form.variation_name = variation?.name ?? '';
    form.unit_price = variation?.customer_price ?? selectedProduct.value.customer_price;
    form.delivery_charge = selectedProduct.value.delivery_charge;
    form.local_delivery_charge = selectedProduct.value.local_delivery_charge;
}

function loadCategory() {
    router.get(
        route('customer-dashboard'),
        {
            category_id: selectedCategory.value || undefined,
            track: trackingNumber.value || undefined,
            phone: trackingPhone.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function searchTracking() {
    router.get(
        route('customer-dashboard'),
        {
            category_id: selectedCategory.value || undefined,
            track: trackingNumber.value || undefined,
            phone: trackingPhone.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function submitOrder() {
    applyProductToForm();
    form.post(route('customer-dashboard.orders.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('customer_name', 'customer_phone', 'customer_email', 'customer_address', 'notes');
        },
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
    <Head title="Customer Dashboard" />

    <main class="min-h-screen bg-slate-50 text-slate-950">
        <header class="border-b bg-white">
            <div class="mx-auto flex max-w-7xl flex-col gap-4 px-4 py-5 md:flex-row md:items-center md:justify-between">
                <div>
                    <div class="flex items-center gap-2 text-lg font-semibold">
                        <PackageCheck class="h-5 w-5" />
                        Wholesale Customer Dashboard
                    </div>
                    <p class="mt-1 text-sm text-slate-500">Browse wholesale products, place orders, and track updates.</p>
                </div>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input v-model="trackingNumber" class="rounded-lg border px-3 py-2 text-sm" placeholder="Order number" />
                    <input v-model="trackingPhone" class="rounded-lg border px-3 py-2 text-sm" placeholder="Phone" />
                    <button type="button" class="inline-flex items-center justify-center gap-2 rounded-lg bg-black px-4 py-2 text-sm text-white" @click="searchTracking">
                        <Search class="h-4 w-4" />
                        Track
                    </button>
                </div>
            </div>
        </header>

        <div class="mx-auto grid max-w-7xl gap-4 px-4 py-5 lg:grid-cols-[1fr_380px]">
            <section class="space-y-4">
                <div v-if="!configured" class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    Store catalog is waiting for MoveDrop connection.
                </div>

                <div v-if="error" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                    {{ error }}
                </div>

                <div v-if="orders.length" class="rounded-lg border bg-white p-4">
                    <h2 class="mb-3 font-semibold">Tracking</h2>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div v-for="order in orders" :key="order.id" class="rounded-lg border p-3">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-medium">{{ order.order_number }}</div>
                                    <div class="text-sm text-slate-500">{{ order.product_name }}</div>
                                </div>
                                <span class="rounded-full bg-slate-100 px-2 py-1 text-xs capitalize">{{ order.status }}</span>
                            </div>
                            <div class="mt-3 text-sm">
                                <div>Tracking: {{ order.tracking_code ?? 'Not assigned yet' }}</div>
                                <div>Status: {{ order.tracking_status ?? order.status }}</div>
                                <div>Total: BDT {{ money(order.total) }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col gap-2 rounded-lg border bg-white p-4 sm:flex-row sm:items-end">
                    <div class="w-full sm:max-w-xs">
                        <label class="mb-1 block text-sm font-medium">Category</label>
                        <select v-model="selectedCategory" class="w-full rounded-lg border p-2">
                            <option value="">All categories</option>
                            <option v-for="category in categories" :key="category.id" :value="category.id">
                                {{ category.name }}
                            </option>
                        </select>
                    </div>
                    <button type="button" class="rounded-lg border px-4 py-2 text-sm hover:bg-slate-50" @click="loadCategory">
                        Load category
                    </button>
                </div>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <article v-for="product in products" :key="product.id" class="overflow-hidden rounded-lg border bg-white">
                        <div class="aspect-[4/3] bg-slate-100">
                            <img v-if="product.image" :src="product.image" :alt="product.title" class="h-full w-full object-cover" />
                        </div>
                        <div class="space-y-3 p-4">
                            <h2 class="line-clamp-2 font-semibold">{{ product.title }}</h2>
                            <div class="grid grid-cols-2 gap-2 text-sm">
                                <div>
                                    <div class="text-slate-500">Price</div>
                                    <div class="font-semibold">BDT {{ money(product.customer_price) }}</div>
                                </div>
                                <div>
                                    <div class="text-slate-500">Stock</div>
                                    <div>{{ product.stock }}</div>
                                </div>
                                <div>
                                    <div class="text-slate-500">Delivery</div>
                                    <div>BDT {{ money(product.delivery_charge) }}</div>
                                </div>
                                <div>
                                    <div class="text-slate-500">Local</div>
                                    <div>BDT {{ money(product.local_delivery_charge) }}</div>
                                </div>
                            </div>
                            <button type="button" class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-black px-4 py-2 text-sm text-white" @click="chooseProduct(product)">
                                <ShoppingCart class="h-4 w-4" />
                                Order
                            </button>
                        </div>
                    </article>
                </div>

                <div v-if="configured && !products.length" class="rounded-lg border bg-white p-6 text-center text-sm text-slate-500">
                    No products found for this category.
                </div>
            </section>

            <aside class="h-fit rounded-lg border bg-white p-4">
                <h2 class="font-semibold">Place Order</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ selectedProduct ? selectedProduct.title : 'Select a product to start.' }}
                </p>

                <form class="mt-4 space-y-3" @submit.prevent="submitOrder">
                    <div v-if="selectedProduct?.variations.length">
                        <label class="mb-1 block text-sm font-medium">Variation</label>
                        <select v-model="selectedVariationId" class="w-full rounded-lg border p-2" @change="applyProductToForm">
                            <option v-for="variation in selectedProduct.variations" :key="variation.id" :value="variation.id">
                                {{ variation.name ?? variation.sku ?? variation.id }} - BDT {{ money(variation.customer_price) }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Quantity</label>
                        <input v-model="form.quantity" type="number" min="1" class="w-full rounded-lg border p-2" />
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3 text-sm">
                        <div class="flex justify-between"><span>Unit price</span><span>BDT {{ money(form.unit_price) }}</span></div>
                        <div class="flex justify-between"><span>Delivery</span><span>BDT {{ money(form.delivery_charge) }}</span></div>
                        <div class="flex justify-between"><span>Local delivery</span><span>BDT {{ money(form.local_delivery_charge) }}</span></div>
                        <div class="mt-2 flex justify-between border-t pt-2 font-semibold"><span>Total</span><span>BDT {{ money(orderTotal) }}</span></div>
                    </div>
                    <input v-model="form.customer_name" class="w-full rounded-lg border p-2" placeholder="Name" />
                    <input v-model="form.customer_phone" class="w-full rounded-lg border p-2" placeholder="Phone" />
                    <input v-model="form.customer_email" type="email" class="w-full rounded-lg border p-2" placeholder="Email optional" />
                    <textarea v-model="form.customer_address" rows="3" class="w-full rounded-lg border p-2" placeholder="Delivery address"></textarea>
                    <textarea v-model="form.notes" rows="2" class="w-full rounded-lg border p-2" placeholder="Order notes optional"></textarea>

                    <div v-if="Object.keys(form.errors).length" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                        Please check the order details and try again.
                    </div>

                    <button
                        type="submit"
                        class="w-full rounded-lg bg-black px-4 py-2 text-sm text-white disabled:opacity-50"
                        :disabled="!selectedProduct || form.processing"
                    >
                        Submit order
                    </button>
                </form>
            </aside>
        </div>
    </main>
</template>
