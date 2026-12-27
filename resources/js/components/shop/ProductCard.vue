<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import StateBadge from './StateBadge.vue';

defineProps<{ product: { id: number; name: string; image: string | null; price: number; from: boolean; state: 'in_stock' | 'preorder' | 'out' } }>();

const { t } = useI18n();
</script>

<template>
    <Link :href="`/shop/p/${product.id}`" class="flex flex-col overflow-hidden rounded-lg border">
        <img v-if="product.image" :src="product.image" :alt="product.name" loading="lazy" class="aspect-square w-full object-cover" />
        <div v-else class="flex aspect-square w-full items-center justify-center bg-muted p-3 text-center text-sm text-muted-foreground">{{ product.name }}</div>
        <div class="flex flex-1 flex-col gap-1 p-3">
            <h2 class="text-sm font-medium">{{ product.name }}</h2>
            <p class="font-semibold">{{ product.from ? t('shop.from', { price: `৳${product.price}` }) : `৳${product.price}` }}</p>
            <StateBadge :state="product.state" />
        </div>
    </Link>
</template>
