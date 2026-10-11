<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { ref } from "vue";
import BarcodeInput from "@/components/BarcodeInput.vue";

const props = defineProps<{
    product: any;
    categories: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Products", href: route("products.index") },
    { title: "Edit", href: route("products.edit", props.product.id) },
];

const form = useForm({
    name: props.product.name,
    sku: props.product.sku ?? "",
    description: props.product.description ?? "",
    category_id: props.product.category_id,
    image: null as File | null,
});

function onImageChange(e: Event) {
    form.image = (e.target as HTMLInputElement).files?.[0] ?? null;
}

function submit() {
    router.post(
        route("products.update", props.product.id),
        { ...form.data(), _method: "put" },
        { forceFormData: true, onError: (errors) => (form.errors = errors) }
    );
}

const adjustReason = ref<Record<number, string>>({});
const adjustStock = ref<Record<number, number | string>>({});

function submitAdjustment(variantId: number) {
    const reason = adjustReason.value[variantId];
    const newStock = adjustStock.value[variantId];
    if (!reason || newStock === undefined || newStock === "") {
        alert("Enter a new stock count and a reason.");
        return;
    }
    router.post(
        route("product-variants.adjust-stock", variantId),
        { new_stock: newStock, reason },
        { preserveScroll: true }
    );
}
</script>

<template>
    <Head title="Edit Product" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Edit Product</h2>
                <Link :href="route('products.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border p-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Name</label>
                        <input v-model="form.name" class="w-full rounded-lg border p-2" />
                        <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">SKU</label>
                        <BarcodeInput v-model="form.sku" />
                        <div v-if="form.errors.sku" class="mt-1 text-sm text-red-600">{{ form.errors.sku }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Category</label>
                        <select v-model="form.category_id" class="w-full rounded-lg border bg-background p-2 text-foreground">
                            <option :value="null">— No category —</option>
                            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Image</label>
                        <input type="file" accept="image/*" class="w-full rounded-lg border p-2" @change="onImageChange" />
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Description</label>
                        <textarea v-model="form.description" rows="3" class="w-full rounded-lg border p-2"></textarea>
                    </div>
                </div>
                <div class="mt-4 flex justify-end">
                    <button
                        class="rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50"
                        :disabled="form.processing"
                        @click="submit"
                    >
                        Update
                    </button>
                </div>
            </div>

            <div class="mt-6 rounded-xl border p-4">
                <h3 class="mb-3 font-medium">Stock Reconciliation</h3>
                <p class="mb-3 text-xs text-gray-500">
                    Physically count what's on the shelf and correct the system stock to match. The before/after and
                    reason are logged.
                </p>
                <div class="space-y-3">
                    <div v-for="v in product.variants" :key="v.id" class="flex flex-wrap items-center gap-2 rounded-lg border p-2">
                        <span class="min-w-[140px] font-medium">{{ v.variant_name ?? '(default)' }}</span>
                        <span class="text-sm text-gray-500">Current: {{ v.stock }}</span>
                        <input
                            v-model="adjustStock[v.id]"
                            type="number"
                            min="0"
                            placeholder="New count"
                            class="w-28 rounded border p-1.5 text-sm"
                        />
                        <input
                            v-model="adjustReason[v.id]"
                            placeholder="Reason (e.g. physical count 2026-09-24)"
                            class="flex-1 rounded border p-1.5 text-sm"
                        />
                        <button class="rounded bg-black px-3 py-1.5 text-sm text-white" @click="submitAdjustment(v.id)">
                            Save Count
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
