<script setup lang="ts">
import { ListboxItem, type ListboxItemEmits, type ListboxItemProps } from 'reka-ui';
import { inject, type HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
import { commandKey } from './context';

const props = defineProps<ListboxItemProps & { class?: HTMLAttributes['class']; label?: string }>();
const emits = defineEmits<ListboxItemEmits>();
const ctx = inject(commandKey)!;
</script>

<template>
    <ListboxItem
        v-if="ctx.matches(label ?? String(value))"
        :value="props.value"
        :disabled="props.disabled"
        :class="cn('data-highlighted:bg-accent data-highlighted:text-accent-foreground relative flex min-h-11 cursor-default items-center gap-2 rounded-sm px-2 py-1.5 text-sm outline-hidden select-none data-disabled:pointer-events-none data-disabled:opacity-50 sm:min-h-9 [&_svg]:size-4 [&_svg]:shrink-0', props.class)"
        @select="emits('select', $event)"
    >
        <slot />
    </ListboxItem>
</template>
