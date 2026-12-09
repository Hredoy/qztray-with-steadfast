<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { ref } from "vue";
import ProductForm from "@/components/app/ProductForm.vue";

const props = defineProps<{
    product: any;
    categories: any[];
    brands: any[];
    units: any[];
    taxes: any[];
    funders: any[];
    levels: any[];
    movements: any[];
    costHistory: any[];
    images?: any[];
}>();
const { t } = useI18n();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Products", href: route("products.index") },
    { title: "Edit", href: route("products.edit", props.product.id) },
];

const adjustReason = ref<Record<number, string>>({});
const adjustStock = ref<Record<number, number | string>>({});

function submitAdjustment(variantId: number) {
    const reason = adjustReason.value[variantId];
    const newStock = adjustStock.value[variantId];
    if (!reason || newStock === undefined || newStock === "") {
        alert(t("products.adjustMissing"));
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
    <Head :title="t('products.editTitle')" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ t("products.editTitle") }}</h2>
                <Link :href="route('products.index')" class="underline">{{ t("products.back") }}</Link>
            </div>

            <div class="rounded-xl border p-4">
                <ProductForm
                    :product="product"
                    :categories="categories"
                    :brands="brands"
                    :funders="funders"
                    :units="units"
                    :taxes="taxes"
                    :levels="levels"
                    :movements="movements"
                    :cost-history="costHistory"
                    :images="images"
                />
            </div>

            <div class="mt-6 rounded-xl border p-4">
                <h3 class="mb-3 font-medium">{{ t("products.reconTitle") }}</h3>
                <p class="mb-3 text-xs text-gray-500">{{ t("products.reconHelp") }}</p>
                <div class="space-y-3">
                    <div v-for="v in product.variants" :key="v.id" class="flex flex-wrap items-center gap-2 rounded-lg border p-2">
                        <span class="min-w-[140px] font-medium">{{ v.variant_name ?? t("products.defaultVariant") }}</span>
                        <span class="text-sm text-gray-500">{{ t("products.current") }}: {{ v.stock }}</span>
                        <input
                            v-model="adjustStock[v.id]"
                            type="number"
                            min="0"
                            :placeholder="t('products.newCount')"
                            class="w-28 rounded border bg-background p-1.5 text-sm"
                        />
                        <input
                            v-model="adjustReason[v.id]"
                            :placeholder="t('products.reason')"
                            class="flex-1 rounded border bg-background p-1.5 text-sm"
                        />
                        <button class="rounded bg-black px-3 py-1.5 text-sm text-white" @click="submitAdjustment(v.id)">
                            {{ t("products.saveCount") }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
