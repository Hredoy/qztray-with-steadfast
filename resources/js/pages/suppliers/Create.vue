<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Suppliers", href: route("suppliers.index") },
    { title: "New", href: route("suppliers.create") },
];

const form = useForm({ name: "", phone: "", address: "", notes: "" });

function submit() {
    form.post(route("suppliers.store"));
}
</script>

<template>
    <Head title="New Supplier" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">New Supplier</h2>
                <Link :href="route('suppliers.index')" class="underline">Back</Link>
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
                        Create
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
