<script setup lang="ts">
import { toggleWish } from '@/lib/shop';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ id: number }>();
const { t } = useI18n();
const page = usePage<any>();
const saved = computed(() => !!page.props.shop?.wishlist?.includes(props.id));
</script>

<template>
    <button type="button" class="flex size-10 shrink-0 items-center justify-center rounded-full border border-border bg-card/90 shadow-sm backdrop-blur transition hover:scale-110 hover:text-primary" :class="saved ? 'text-primary' : 'text-muted-foreground'" :aria-pressed="saved" :aria-label="t(saved ? 'shop.ui.removeWish' : 'shop.ui.addWish')" @click.stop.prevent="toggleWish(id)">
        <svg class="size-5" viewBox="0 0 24 24" :fill="saved ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-8-4.8-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 9c0 6.2-8 11-8 11Z" /></svg>
    </button>
</template>
