<script setup lang="ts">
import { ListboxContent } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

defineProps<{ class?: HTMLAttributes['class'] }>();
</script>

<template>
    <ListboxContent :class="cn('max-h-80 scroll-py-1 overflow-x-hidden overflow-y-auto p-1', $props.class)">
        <slot />
    </ListboxContent>
</template>
