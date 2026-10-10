<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";

const props = defineProps<{ supplier: any }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Suppliers", href: route("suppliers.index") },
    { title: "Edit", href: route("suppliers.edit", props.supplier.id) },
];

const form = useForm({
    name: props.supplier.name,
    phone: props.supplier.phone ?? "",
    address: props.supplier.address ?? "",
    notes: props.supplier.notes ?? "",
});

function submit() {
    form.put(route("suppliers.update", props.supplier.id));
}
</script>

<template>
    <Head title="Edit Supplier" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Edit Supplier</h2>
                <Link :href="route('suppliers.show', supplier.id)" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border p-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Name</label>
                        <input v-model="form.name" class="w-full rounded-lg border p-2" />
                        <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Phone</label>
                        <input v-model="form.phone" class="w-full rounded-lg border p-2" />
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Address</label>
                        <input v-model="form.address" class="w-full rounded-lg border p-2" />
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
                        Update
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
