<script setup lang="ts">
import ProductCard from '@/components/shop/ProductCard.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    products: { data: any[]; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
    categories: { id: number; name: string }[];
    filters: { q: string; category: number | null };
}>();

const { t } = useI18n();
const categoryUrl = (id: number | null) => {
    const params = new URLSearchParams();
    if (props.filters.q) params.set('q', props.filters.q);
    if (id) params.set('category', String(id));
    return params.size ? `/?${params}` : '/';
};
</script>

<template>
    <Head :title="t('shop.title')" />
    <ShopLayout :key="filters.q" :search="filters.q">
        <nav v-if="categories.length" class="mb-4 flex gap-2 overflow-x-auto text-sm" :aria-label="t('shop.categories')">
            <Link
                v-for="c in [{ id: null, name: t('shop.all') }, ...categories]"
                :key="c.id ?? 0"
                :href="categoryUrl(c.id)"
                class="whitespace-nowrap rounded-full border px-3 py-1"
                :class="filters.category === c.id ? 'bg-foreground text-background' : ''"
                :aria-current="filters.category === c.id ? 'page' : undefined"
            >
                {{ c.name }}
            </Link>
        </nav>

        <p v-if="!products.data.length" class="py-12 text-center text-muted-foreground">{{ t('shop.empty') }}</p>
        <div v-else class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <ProductCard v-for="p in products.data" :key="p.id" :product="p" />
        </div>

        <nav v-if="products.last_page > 1" class="mt-6 flex items-center justify-center gap-4 text-sm">
            <Link v-if="products.prev_page_url" :href="products.prev_page_url" class="rounded-lg border px-3 py-1">{{ t('shop.previous') }}</Link>
            <span>{{ products.current_page }} / {{ products.last_page }}</span>
            <Link v-if="products.next_page_url" :href="products.next_page_url" class="rounded-lg border px-3 py-1">{{ t('shop.next') }}</Link>
        </nav>
    </ShopLayout>
</template>
