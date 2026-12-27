<script setup lang="ts">
import { useI18n } from 'vue-i18n';

defineProps<{ state: 'in_stock' | 'preorder' | 'out' }>();

const { t } = useI18n();
const styles = {
    in_stock: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200',
    preorder: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    out: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <span class="w-fit rounded px-2 py-0.5 text-xs" :class="styles[state]">{{ t(`shop.state.${state}`) }}</span>
</template>
