<script setup lang="ts">
import { Search } from 'lucide-vue-next';
import { ListboxFilter } from 'reka-ui';
import { inject, type HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
import { commandKey } from './context';

defineProps<{ placeholder?: string; class?: HTMLAttributes['class'] }>();
const ctx = inject(commandKey)!;
</script>

<template>
    <div class="flex h-11 items-center gap-2 border-b px-3">
        <Search class="size-4 shrink-0 opacity-50" aria-hidden="true" />
        <ListboxFilter
            v-model="ctx.search.value"
            :placeholder="placeholder"
            :class="cn('placeholder:text-muted-foreground flex h-full w-full bg-transparent text-sm outline-hidden', $props.class)"
        />
    </div>
</template>
