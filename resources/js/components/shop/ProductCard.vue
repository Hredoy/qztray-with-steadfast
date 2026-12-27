<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import StateBadge from './StateBadge.vue';

defineProps<{ product: { id: number; name: string; image: string | null; price: number; from: boolean; state: 'in_stock' | 'preorder' | 'out' } }>();

const { t } = useI18n();
</script>

<template>
    <Link :href="`/shop/p/${product.id}`" class="flex min-w-0 flex-col gap-2 rounded-2xl">
        <img v-if="product.image" :src="product.image" :alt="product.name" loading="lazy" class="aspect-square w-full rounded-2xl bg-muted object-cover" />
        <div v-else class="flex aspect-square w-full items-center justify-center overflow-hidden rounded-2xl bg-muted p-3 text-center text-sm text-muted-foreground">{{ product.name }}</div>
        <div class="flex flex-1 flex-col gap-1 px-1">
            <h2 class="line-clamp-2 text-sm break-words">{{ product.name }}</h2>
            <p class="font-bold text-primary">{{ product.from ? t('shop.from', { price: `৳${product.price}` }) : `৳${product.price}` }}</p>
            <StateBadge :state="product.state" />
        </div>
    </Link>
</template>
