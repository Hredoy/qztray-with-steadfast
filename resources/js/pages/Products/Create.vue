<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { ref } from "vue";
import BarcodeInput from "@/components/BarcodeInput.vue";
import axios from "axios";

const props = defineProps<{ categories: { id: number; name: string }[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Products", href: route("products.index") },
    { title: "New", href: route("products.create") },
];

const localCategories = ref([...props.categories]);
const newCategoryName = ref("");
const creatingCategory = ref(false);

const form = useForm({
    name: "",
    sku: "",
    description: "",
    category_id: null as number | null,
    cost_price: "",
    sale_price: "",
    image: null as File | null,
    force_create: false,
});

async function addCategory() {
    if (!newCategoryName.value.trim()) return;
    creatingCategory.value = true;
    try {
        const res = await axios.post(route("categories.store"), { name: newCategoryName.value.trim() });
        const category = res.data?.category ?? null;
        if (category) {
            localCategories.value.push(category);
            form.category_id = category.id;
        }
        newCategoryName.value = "";
    } catch (e: any) {
        alert(e?.response?.data?.errors?.name?.[0] ?? "Failed to create category");
    } finally {
        creatingCategory.value = false;
    }
}

function onImageChange(e: Event) {
    form.image = (e.target as HTMLInputElement).files?.[0] ?? null;
}

function submit(force = false) {
    form.force_create = force;
    form.post(route("products.store"), { forceFormData: true });
}
</script>

<template>
    <Head title="New Product" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">New Product</h2>
                <Link :href="route('products.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border p-4">
                <div
                    v-if="form.errors.duplicate"
                    class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200"
                >
                    <p>{{ form.errors.duplicate }}</p>
                    <button class="mt-2 rounded bg-amber-600 px-3 py-1 text-white" @click="submit(true)">
                        Create anyway
                    </button>
                </div>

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
                        <div class="flex gap-2">
                            <select v-model="form.category_id" class="w-full rounded-lg border bg-background p-2 text-foreground">
                                <option :value="null">— No category —</option>
                                <option v-for="c in localCategories" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                        </div>
                        <div class="mt-2 flex gap-2">
                            <input v-model="newCategoryName" placeholder="New category name" class="w-full rounded-lg border p-1.5 text-sm" />
                            <button
                                type="button"
                                class="rounded-lg border px-3 py-1.5 text-sm disabled:opacity-50"
                                :disabled="creatingCategory"
                                @click="addCategory"
                            >
                                + Add
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Image</label>
                        <input type="file" accept="image/*" class="w-full rounded-lg border p-2" @change="onImageChange" />
                        <div v-if="form.errors.image" class="mt-1 text-sm text-red-600">{{ form.errors.image }}</div>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Cost Price</label>
                        <input v-model="form.cost_price" type="number" min="0" step="0.01" class="w-full rounded-lg border p-2" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Sale Price</label>
                        <input v-model="form.sale_price" type="number" min="0" step="0.01" class="w-full rounded-lg border p-2" />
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
                        @click="submit(false)"
                    >
                        Create
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
