<script setup lang="ts">
import Blocks from '@/components/shop/Blocks.vue';
import ProductCard from '@/components/shop/ProductCard.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    blocks: any[];
    products: { data: any[]; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
    categories: { id: number; name: string }[];
    filters: { q: string; category: number | null };
}>();

const { t } = useI18n();
const heading = computed(() => {
    if (props.filters.q) return t('shop.results', { q: props.filters.q });
    return props.categories.find((c) => c.id === props.filters.category)?.name ?? t('shop.latest');
});
const categoryUrl = (id: number | null) => {
    const params = new URLSearchParams();
    if (props.filters.q) params.set('q', props.filters.q);
    if (id) params.set('category', String(id));
    return params.size ? `/?${params}` : '/';
};
const pill = 'inline-flex min-h-11 items-center rounded-full border px-5';
</script>

<template>
    <Head :title="t('shop.title')" />
    <ShopLayout :key="filters.q" :search="filters.q">
        <Blocks v-if="blocks.length" :blocks="blocks" />
        <template v-else>
        <nav v-if="categories.length" class="mb-6 rounded-2xl border p-4" :aria-label="t('shop.categories')">
            <ul class="flex gap-3 overflow-x-auto p-1">
                <li v-for="c in [{ id: null, name: t('shop.all') }, ...categories]" :key="c.id ?? 0" class="shrink-0">
                    <Link :href="categoryUrl(c.id)" class="flex w-20 flex-col items-center gap-2 rounded-lg text-center text-xs" :aria-current="filters.category === c.id ? 'page' : undefined">
                        <span class="mt-1 flex size-14 items-center justify-center rounded-full bg-primary/10 text-xl font-semibold" :class="filters.category === c.id ? 'ring-2 ring-primary' : ''" aria-hidden="true">{{ Array.from(c.name)[0] }}</span>
                        <span class="line-clamp-2 break-words">{{ c.name }}</span>
                    </Link>
                </li>
            </ul>
        </nav>

        <h1 id="products" class="mb-3 scroll-mt-32 text-xl font-semibold break-words">{{ heading }}</h1>
        <p v-if="!products.data.length" class="py-12 text-center text-muted-foreground">{{ t('shop.empty') }}</p>
        <div v-else class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
            <ProductCard v-for="p in products.data" :key="p.id" :product="p" />
        </div>

        <nav v-if="products.last_page > 1" class="mt-6 flex items-center justify-center gap-4 text-sm">
            <Link v-if="products.prev_page_url" :href="products.prev_page_url" :class="pill">{{ t('shop.previous') }}</Link>
            <span>{{ products.current_page }} / {{ products.last_page }}</span>
            <Link v-if="products.next_page_url" :href="products.next_page_url" :class="pill">{{ t('shop.next') }}</Link>
        </nav>
        </template>
    </ShopLayout>
</template>
