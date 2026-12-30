<script setup lang="ts">
import { ImageOff } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = withDefaults(defineProps<{ variant?: number | string | null; product?: number | string | null; sku?: string | null; size?: number }>(), { size: 40 });

const query = computed(() => {
    if (props.variant) return `variant=${props.variant}`;
    if (props.product) return `product=${props.product}`;
    return props.sku ? `sku=${encodeURIComponent(props.sku)}` : null;
});
const missing = ref(false);
watch(query, () => (missing.value = false));
// Widths the server offers; the second one keeps high-density screens sharp.
const src = (px: number) => `/photo/${[64, 96, 128, 192, 256, 384].find((w) => w >= px) ?? 384}?${query.value}`;
const box = computed(() => ({ width: `${props.size}px`, height: `${props.size}px` }));
</script>

<template>
    <img v-if="query && !missing" :src="src(size)" :srcset="`${src(size)} 1x, ${src(size * 2)} 2x`" :style="box" alt="" loading="lazy" class="inline-block shrink-0 rounded-md border bg-white object-contain align-middle" @error="missing = true" />
    <span v-else :style="box" class="text-muted-foreground bg-muted inline-flex shrink-0 items-center justify-center rounded-md border align-middle" aria-hidden="true"><ImageOff class="size-1/2 opacity-50" /></span>
</template>
