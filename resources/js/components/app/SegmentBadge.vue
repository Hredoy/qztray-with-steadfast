<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ segment: string }>();
const { t } = useI18n();
// Same tinted-fill + dot pattern as StatusBadge: tone is carried by the fill and dot, text stays foreground.
const FILL: Record<string, string> = {
    champion: 'bg-success/15', loyal: 'bg-info/15', new: 'bg-info/15', regular: 'bg-muted', at_risk: 'bg-warning/20', lost: 'bg-destructive/12', none: 'bg-muted',
};
const DOT: Record<string, string> = {
    champion: 'bg-success', loyal: 'bg-info', new: 'bg-info', regular: 'bg-muted-foreground', at_risk: 'bg-warning', lost: 'bg-destructive', none: 'bg-muted-foreground',
};
const fill = computed(() => FILL[props.segment] ?? 'bg-muted');
const dot = computed(() => DOT[props.segment] ?? 'bg-muted-foreground');
</script>

<template>
    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium" :class="fill">
        <span class="size-1.5 rounded-full" :class="dot" aria-hidden="true" />
        {{ t(`customers.segments.${segment}`) }}
    </span>
</template>
