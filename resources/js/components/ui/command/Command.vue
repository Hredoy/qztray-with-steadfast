<script setup lang="ts">
import type { ListboxRootEmits, ListboxRootProps } from 'reka-ui';
import { ListboxRoot, useFilter, useForwardPropsEmits } from 'reka-ui';
import { computed, provide, reactive, ref, type HTMLAttributes } from 'vue';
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
const items = reactive(new Map<symbol, { text: string; group?: symbol }>());
const matches = (text: string) => !search.value || contains(text, search.value);
provide(commandKey, {
    search,
    matches,
    register: (id, text, group) => items.set(id, { text, group }),
    unregister: (id) => items.delete(id),
    visibleCount: (group) =>
        [...items.values()].filter((i) => (!group || i.group === group) && matches(i.text)).length,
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
