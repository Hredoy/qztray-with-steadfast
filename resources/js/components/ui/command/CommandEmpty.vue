<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

defineProps<{ class?: HTMLAttributes['class'] }>();
</script>

<template>
    <div :class="cn('text-muted-foreground py-6 text-center text-sm', $props.class)">
        <slot />
    </div>
</template>
