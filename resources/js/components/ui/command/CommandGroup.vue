<script setup lang="ts">
import { ListboxGroup, ListboxGroupLabel } from 'reka-ui';

defineProps<{ heading?: string }>();
</script>

<template>
    <ListboxGroup class="text-foreground overflow-hidden p-1">
        <ListboxGroupLabel v-if="heading" class="text-muted-foreground px-2 py-1.5 text-xs font-medium">
            {{ heading }}
        </ListboxGroupLabel>
        <slot />
    </ListboxGroup>
</template>
