<script setup lang="ts">
import type { ListboxRootEmits, ListboxRootProps } from 'reka-ui';
import { ListboxRoot, useFilter, useForwardPropsEmits } from 'reka-ui';
import { computed, provide, ref, type HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
import { commandKey } from './context';

const props = defineProps<ListboxRootProps & { class?: HTMLAttributes['class'] }>();
const emits = defineEmits<ListboxRootEmits>();
const forwarded = useForwardPropsEmits(
    computed(() => {
        const { class: _c, ...rest } = props;
        return rest;
    }),
    emits,
);

const search = ref('');
const { contains } = useFilter({ sensitivity: 'base' });
provide(commandKey, {
    search,
    matches: (text: string) => !search.value || contains(text, search.value),
});
</script>

<template>
    <ListboxRoot
        v-bind="forwarded"
        :class="cn('bg-popover text-popover-foreground flex size-full flex-col overflow-hidden rounded-md', props.class)"
    >
        <slot />
    </ListboxRoot>
</template>
