<script setup lang="ts">
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const props = defineProps<{ amount: number | string | null }>();
const { money } = useLocale();
const valid = computed(() => props.amount !== null && props.amount !== '' && Number.isFinite(Number(props.amount)));
const negative = computed(() => valid.value && Number(props.amount) < 0);
</script>

<template>
    <span class="tabular-nums" :class="negative ? 'text-destructive' : ''">{{ valid ? money(amount as number) : '—' }}</span>
</template>
