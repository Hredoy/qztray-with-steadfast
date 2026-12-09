<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import AppLayout from "@/layouts/AppLayout.vue";
import ProductForm from "@/components/app/ProductForm.vue";
import type { BreadcrumbItem } from "@/types";

defineProps<{ categories: any[]; brands: any[]; units: any[]; taxes: any[]; funders: any[] }>();
const { t } = useI18n();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Products", href: route("products.index") },
    { title: "New", href: route("products.create") },
];
</script>

<template>
    <Head :title="t('products.newTitle')" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ t("products.newTitle") }}</h2>
                <Link :href="route('products.index')" class="underline">{{ t("products.back") }}</Link>
            </div>
            <div class="rounded-xl border p-4">
                <ProductForm :categories="categories" :brands="brands" :units="units" :taxes="taxes" :funders="funders" />
            </div>
        </div>
    </AppLayout>
</template>
