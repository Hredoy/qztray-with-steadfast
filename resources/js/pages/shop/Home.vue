<script setup lang="ts">
import Blocks from '@/components/shop/Blocks.vue';
import CategoryRail from '@/components/shop/CategoryRail.vue';
import ProductCard from '@/components/shop/ProductCard.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    blocks: any[];
    products: { data: any[]; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
    categories: { id: number; name: string; image?: string | null }[];
    filters: { q: string; category: number | null };
}>();

const { t } = useI18n();
const heading = computed(() => props.filters.q ? t('shop.results', { q: props.filters.q }) : props.categories.find((c) => c.id === props.filters.category)?.name ?? t('shop.latest'));
const pill = 'inline-flex min-h-11 items-center rounded-full border border-border px-5 font-medium transition hover:border-primary hover:text-primary';
</script>

<template>
    <Head :title="t('shop.title')" />
    <ShopLayout :key="filters.q" :search="filters.q">
        <Blocks v-if="blocks.length" :blocks="blocks" />
        <template v-else>
            <CategoryRail v-if="categories.length" :categories="categories" :current="filters.category" class="mb-8" />

            <div class="mb-5 flex items-center justify-between gap-3 border-b border-border pb-4">
                <h1 id="products" class="scroll-mt-32 text-xl font-bold tracking-tight sm:text-2xl">{{ heading }}</h1>
                <span class="text-sm text-muted-foreground">{{ products.data.length }} {{ products.data.length === 1 ? 'item' : 'items' }}</span>
            </div>
            <div v-if="!products.data.length" class="rounded-3xl border border-dashed border-border bg-muted/35 px-6 py-16 text-center text-muted-foreground">{{ t('shop.empty') }}</div>
            <div v-else class="grid grid-cols-2 gap-x-4 gap-y-7 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-8"><ProductCard v-for="p in products.data" :key="p.id" :product="p" /></div>

            <nav v-if="products.last_page > 1" class="mt-8 flex items-center justify-center gap-4 text-sm">
                <Link v-if="products.prev_page_url" :href="products.prev_page_url" :class="pill">{{ t('shop.previous') }}</Link>
                <span class="font-medium text-muted-foreground">{{ products.current_page }} / {{ products.last_page }}</span>
                <Link v-if="products.next_page_url" :href="products.next_page_url" :class="pill">{{ t('shop.next') }}</Link>
            </nav>
        </template>
    </ShopLayout>
</template>
