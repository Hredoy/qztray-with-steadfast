<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';
import {
    PaginationEllipsis,
    PaginationList,
    PaginationListItem,
    PaginationNext,
    PaginationPrev,
    PaginationRoot,
    useForwardPropsEmits,
    type PaginationRootEmits,
    type PaginationRootProps,
} from 'reka-ui';

const props = defineProps<PaginationRootProps & { prevLabel?: string; nextLabel?: string }>();
const emits = defineEmits<PaginationRootEmits>();
const forwarded = useForwardPropsEmits(
    computed(() => {
        const { prevLabel: _p, nextLabel: _n, ...rest } = props;
        return rest;
    }),
    emits,
);
const btn =
    'inline-flex size-11 items-center justify-center rounded-md border text-sm tabular-nums hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-40 sm:size-9';
</script>

<template>
    <PaginationRoot v-bind="forwarded">
        <PaginationList v-slot="{ items }" class="flex flex-wrap items-center gap-1">
            <PaginationPrev :class="btn" :aria-label="prevLabel"><ChevronLeft class="size-4" /></PaginationPrev>
            <template v-for="(item, i) in items" :key="i">
                <PaginationListItem
                    v-if="item.type === 'page'"
                    :value="item.value"
                    :class="[btn, 'data-[selected]:bg-primary data-[selected]:text-primary-foreground']"
                >
                    {{ item.value }}
                </PaginationListItem>
                <PaginationEllipsis v-else :index="i" class="text-muted-foreground px-1">&hellip;</PaginationEllipsis>
            </template>
            <PaginationNext :class="btn" :aria-label="nextLabel"><ChevronRight class="size-4" /></PaginationNext>
        </PaginationList>
    </PaginationRoot>
</template>
