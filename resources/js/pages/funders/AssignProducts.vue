<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { computed, ref } from "vue";

const props = defineProps<{
    products: { id: number; name: string; funder_id: number | null; funder: string | null }[];
    funders: { id: number; name: string; is_owner: boolean }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Investors", href: route("funders.index") },
    { title: "Assign products", href: route("funders.assign") },
];

const search = ref("");
const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    return q ? props.products.filter((p) => p.name.toLowerCase().includes(q)) : props.products;
});

const form = useForm<{ product_ids: number[]; funder_id: number | ""; update_past_sales: boolean }>({
    product_ids: [],
    funder_id: "",
    update_past_sales: true,
});

const allShownSelected = computed(() => filtered.value.length > 0 && filtered.value.every((p) => form.product_ids.includes(p.id)));

function toggleAllShown() {
    const ids = filtered.value.map((p) => p.id);
    form.product_ids = allShownSelected.value
        ? form.product_ids.filter((id) => !ids.includes(id))
        : Array.from(new Set([...form.product_ids, ...ids]));
}

function submit() {
    form.post(route("funders.assign.store"), { preserveScroll: true, onSuccess: () => form.reset("product_ids") });
}
</script>

<template>
    <Head title="Assign products to investor" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold">Assign products to investor</h1>
                    <p class="text-sm text-gray-500">Tag products with the owner or investor whose money paid for them.</p>
                </div>
                <Link :href="route('funders.index')" class="underline">Back</Link>
            </div>

            <div class="flex flex-wrap items-end gap-3 rounded-xl border p-3">
                <div>
                    <label class="mb-1 block text-xs font-medium">Funder</label>
                    <select v-model="form.funder_id" class="rounded border bg-background p-1.5 text-sm text-foreground">
                        <option value="" disabled>Select…</option>
                        <option v-for="f in funders" :key="f.id" :value="f.id">{{ f.name }}</option>
                    </select>
                    <div v-if="form.errors.funder_id" class="mt-1 text-sm text-red-600">{{ form.errors.funder_id }}</div>
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.update_past_sales" type="checkbox" />
                    Also update past sales of these products
                </label>
                <button
                    class="rounded bg-black px-3 py-1.5 text-sm text-white disabled:opacity-50"
                    :disabled="form.processing || !form.product_ids.length || !form.funder_id"
                    @click="submit"
                >
                    Assign {{ form.product_ids.length }} product(s)
                </button>
                <div v-if="form.errors.product_ids" class="text-sm text-red-600">{{ form.errors.product_ids }}</div>
            </div>

            <input v-model="search" placeholder="Search products by name" class="w-full rounded-lg border p-2 text-sm" />

            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="w-8 p-2"><input type="checkbox" :checked="allShownSelected" @change="toggleAllShown" /></th>
                            <th class="p-2">Product</th>
                            <th class="p-2">Current funder</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in filtered" :key="p.id" class="border-t">
                            <td class="p-2"><input v-model="form.product_ids" type="checkbox" :value="p.id" /></td>
                            <td class="p-2">{{ p.name }}</td>
                            <td class="p-2 text-gray-500">{{ p.funder ?? "Owner" }}</td>
                        </tr>
                        <tr v-if="!filtered.length"><td colspan="3" class="p-3 text-gray-500">No products found.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
