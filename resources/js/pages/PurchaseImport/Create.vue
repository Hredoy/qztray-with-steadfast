<script setup lang="ts">
import FileDrop from '@/components/app/FileDrop.vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { ref } from 'vue';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: route('dashboard') },
    { title: 'Purchases', href: route('purchase-imports.index') },
    { title: 'Import Invoice', href: route('purchase-imports.create') },
];

const selectedFile = ref<File | null>(null);
const uploading = ref(false);
const error = ref('');

function pick(files: File[]) {
    selectedFile.value = files[0] ?? null;
    error.value = '';
}

function submit() {
    if (!selectedFile.value) {
        error.value = 'Please select a PDF file.';
        return;
    }
    uploading.value = true;
    error.value = '';

    const form = new FormData();
    form.append('pdf', selectedFile.value);

    router.post(route('purchase-imports.extract'), form, {
        onError: (errors) => {
            error.value = errors.pdf ?? errors.error ?? 'Something went wrong.';
            uploading.value = false;
        },
        onFinish: () => {
            uploading.value = false;
        },
    });
}
</script>

<template>
    <Head title="Import Invoice PDF" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col items-center justify-center p-8">
            <div class="w-full max-w-xl rounded-xl border p-8 shadow-sm">
                <h1 class="mb-2 text-xl font-semibold">Import Purchase Invoice</h1>
                <p class="mb-6 text-sm text-gray-500">
                    Upload a PDF invoice. Gemini AI will extract the product list, variants, quantities, and costs.
                    You can review and edit before confirming.
                </p>

                <FileDrop accept="application/pdf" :max-mb="20" label="Invoice PDF" @change="pick" />

                <p v-if="error" class="mt-2 text-sm text-red-600">{{ error }}</p>

                <button
                    class="mt-6 w-full rounded-lg bg-black py-3 text-white font-medium transition hover:bg-gray-800 disabled:opacity-50"
                    :disabled="uploading || !selectedFile"
                    @click="submit"
                >
                    <span v-if="uploading" class="flex items-center justify-center gap-2">
                        <svg class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
                        </svg>
                        Extracting with Gemini AI…
                    </span>
                    <span v-else>Upload & Extract</span>
                </button>
            </div>
        </div>
    </AppLayout>
</template>
