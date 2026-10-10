<script setup lang="ts">
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const props = defineProps<{ amount: number | string }>();
const { money } = useLocale();
const negative = computed(() => Number(props.amount) < 0);
</script>

<template>
    <span class="tabular-nums" :class="negative ? 'text-destructive' : ''">{{ money(amount) }}</span>
</template>
