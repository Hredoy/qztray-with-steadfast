<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

type Tone = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

const props = defineProps<{ status: string }>();
const { t, te } = useI18n();

const TONES: Record<string, Tone> = {
    paid: 'success', completed: 'success', active: 'success',
    partial: 'warning', pending: 'warning', unpaid: 'warning',
    overdue: 'danger', cancelled: 'danger',
    draft: 'info', inactive: 'neutral',
};
// Tinted fill + dot carry the tone; text stays foreground so AA holds in both themes.
const FILL: Record<Tone, string> = {
    success: 'bg-success/15', warning: 'bg-warning/20', danger: 'bg-destructive/12',
    info: 'bg-info/15', neutral: 'bg-muted',
};
const DOT: Record<Tone, string> = {
    success: 'bg-success', warning: 'bg-warning', danger: 'bg-destructive', info: 'bg-info', neutral: 'bg-muted-foreground',
};
const tone = computed<Tone>(() => TONES[props.status] ?? 'neutral');
const humanize = (s: string) => {
    const w = s.replace(/[_-]+/g, ' ').trim().toLowerCase();
    return w ? w.charAt(0).toUpperCase() + w.slice(1) : t('ui.status.unknown');
};
const label = computed(() => te(`ui.status.${props.status}`) ? t(`ui.status.${props.status}`) : humanize(props.status ?? ''));
</script>

<template>
    <span class="text-foreground inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs leading-relaxed font-medium" :class="FILL[tone]">
        <span class="size-1.5 shrink-0 rounded-full" :class="DOT[tone]" aria-hidden="true" />
        {{ label }}
    </span>
</template>
