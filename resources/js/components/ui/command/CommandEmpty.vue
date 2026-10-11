<script setup lang="ts">
import { inject, type HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
import { commandKey } from './context';

defineProps<{ class?: HTMLAttributes['class'] }>();
const ctx = inject(commandKey)!;
</script>

<template>
    <div v-if="ctx.visibleCount() === 0" :class="cn('text-muted-foreground py-6 text-center text-sm', $props.class)">
        <slot />
    </div>
</template>
