<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { ref, computed } from 'vue';
import axios from 'axios';

interface Variant {
    id: number;
    variant_name: string | null;
    sku: string | null;
    has_barcode: boolean;
}

interface Product {
    id: number;
    name: string;
    variants: Variant[];
}

const props = defineProps<{ products: Product[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Products', href: '/products' },
    { title: 'Barcodes', href: '/products/barcodes' },
];

// qty map: variant_id → quantity (0 = not selected)
const quantities = ref<Record<number, number>>({});

// init all quantities to 0
props.products.forEach(p =>
    p.variants.forEach(v => (quantities.value[v.id] = 0))
);

const missingCount = computed(() =>
    props.products.flatMap(p => p.variants).filter(v => !v.has_barcode).length
);

const selectedCount = computed(() =>
    Object.values(quantities.value).filter(q => q > 0).length
);

const totalLabels = computed(() =>
    Object.values(quantities.value).reduce((sum, q) => sum + (q > 0 ? q : 0), 0)
);

const generating = ref(false);
const printing   = ref(false);

async function generateAll() {
    generating.value = true;
    try {
        const { data } = await axios.post('/products/barcodes/generate-all');
        alert(`Generated ${data.generated} barcode(s).`);
        router.reload({ only: ['products'] });
    } finally {
        generating.value = false;
    }
}

function setAll(qty: number) {
    props.products.forEach(p =>
        p.variants.forEach(v => {
            if (v.has_barcode || qty > 0) {
                quantities.value[v.id] = qty;
            }
        })
    );
}

async function printPdf() {
    const items = Object.entries(quantities.value)
        .filter(([, q]) => q > 0)
        .map(([id, quantity]) => ({ variant_id: Number(id), quantity }));

    if (!items.length) {
        alert('Set quantity > 0 for at least one variant.');
        return;
    }

    printing.value = true;
    try {
        const response = await axios.post(
            '/products/barcodes/print-pdf',
            { items },
            { responseType: 'blob' }
        );
        const url = URL.createObjectURL(new Blob([response.data], { type: 'application/pdf' }));
        window.open(url, '_blank');
        // revoke after brief delay so new tab can load it
        setTimeout(() => URL.revokeObjectURL(url), 10_000);
    } catch (e) {
        alert('Failed to generate PDF. Please try again.');
    } finally {
        printing.value = false;
    }
}
</script>

<template>
    <Head title="Barcode Labels" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">

            <!-- Header -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold">Barcode Labels</h1>
                    <p class="text-sm text-gray-500 mt-0.5">
                        Set quantities then click Print PDF — fits up to 78 labels per A4 page.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        v-if="missingCount > 0"
                        :disabled="generating"
                        @click="generateAll"
                        class="rounded-lg border border-amber-400 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-700 hover:bg-amber-100 disabled:opacity-60"
                    >
                        {{ generating ? 'Generating…' : `Generate ${missingCount} Missing Barcode(s)` }}
                    </button>

                    <button
                        :disabled="printing || totalLabels === 0"
                        @click="printPdf"
                        class="rounded-lg bg-black px-4 py-2 text-sm font-medium text-white hover:bg-gray-800 disabled:opacity-60"
                    >
                        {{ printing ? 'Generating PDF…' : `Print PDF (${totalLabels} label${totalLabels !== 1 ? 's' : ''})` }}
                    </button>
                </div>
            </div>

            <!-- Quick set row -->
            <div class="flex items-center gap-2 text-sm">
                <span class="text-gray-500">Set all qty:</span>
                <button @click="setAll(0)"  class="rounded border px-2 py-0.5 hover:bg-gray-50">0</button>
                <button @click="setAll(1)"  class="rounded border px-2 py-0.5 hover:bg-gray-50">1</button>
                <button @click="setAll(5)"  class="rounded border px-2 py-0.5 hover:bg-gray-50">5</button>
                <button @click="setAll(10)" class="rounded border px-2 py-0.5 hover:bg-gray-50">10</button>
                <button @click="setAll(20)" class="rounded border px-2 py-0.5 hover:bg-gray-50">20</button>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-sm">
                    <thead class="border-b bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="p-3 text-left">Product / Variant</th>
                            <th class="p-3 text-left">Barcode (SKU)</th>
                            <th class="p-3 text-center w-36">Quantity to Print</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="product in products" :key="product.id">
                            <!-- product header row -->
                            <tr class="border-b bg-gray-100/60 dark:bg-gray-700/40">
                                <td colspan="3" class="px-3 py-2 font-semibold text-gray-700 dark:text-gray-300"><ProductThumb :product="product.id" :size="32" class="mr-2" />
                                    {{ product.name }}
                                </td>
                            </tr>

                            <!-- variant rows -->
                            <tr
                                v-for="v in product.variants"
                                :key="v.id"
                                class="border-b hover:bg-gray-50 dark:hover:bg-gray-800/50"
                            >
                                <td class="p-3 pl-7 text-gray-600 dark:text-gray-400"><ProductThumb :variant="v.id" :size="32" class="mr-2" />
                                    {{ v.variant_name ?? '(default)' }}
                                </td>
                                <td class="p-3">
                                    <span v-if="v.has_barcode" class="inline-flex items-center gap-1">
                                        <span class="font-mono text-xs bg-gray-100 dark:bg-gray-700 px-2 py-0.5 rounded">
                                            {{ v.sku }}
                                        </span>
                                    </span>
                                    <span v-else class="text-amber-600 text-xs font-medium">
                                        ⚠ No barcode — click Generate above
                                    </span>
                                </td>
                                <td class="p-3 text-center">
                                    <input
                                        v-if="v.has_barcode"
                                        type="number"
                                        min="0"
                                        max="999"
                                        v-model.number="quantities[v.id]"
                                        class="w-20 rounded-lg border px-2 py-1 text-center text-sm focus:outline-none focus:ring-2 focus:ring-black dark:bg-gray-800 dark:border-gray-600"
                                    />
                                    <span v-else class="text-gray-300 text-xs">—</span>
                                </td>
                            </tr>
                        </template>

                        <tr v-if="!products.length">
                            <td colspan="3" class="p-6 text-center text-gray-500">
                                No products found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Summary footer -->
            <div v-if="totalLabels > 0" class="text-sm text-gray-500 text-right">
                {{ selectedCount }} variant(s) selected &middot;
                {{ totalLabels }} label(s) &middot;
                {{ Math.ceil(totalLabels / 78) }} page(s)
            </div>

        </div>
    </AppLayout>
</template>
