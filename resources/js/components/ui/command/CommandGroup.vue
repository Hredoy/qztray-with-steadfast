<script setup lang="ts">
import { ListboxGroup, ListboxGroupLabel } from 'reka-ui';
import { inject, provide } from 'vue';
import { commandGroupKey, commandKey } from './context';

defineProps<{ heading?: string }>();
const ctx = inject(commandKey)!;
const id = Symbol('commandGroup');
provide(commandGroupKey, id);
</script>

<template>
    <ListboxGroup v-show="ctx.visibleCount(id) > 0" class="text-foreground overflow-hidden p-1">
        <ListboxGroupLabel v-if="heading" class="text-muted-foreground px-2 py-1.5 text-xs font-medium">
            {{ heading }}
        </ListboxGroupLabel>
        <slot />
    </ListboxGroup>
</template>
