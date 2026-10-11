<script setup lang="ts">
import { provide, useId, type HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
import { formItemKey } from './context';

const props = defineProps<{ error?: string; class?: HTMLAttributes['class'] }>();
provide(formItemKey, { id: useId(), error: () => props.error });
</script>

<template>
    <div :class="cn('grid gap-2', props.class)">
        <slot />
    </div>
</template>
