<script setup lang="ts">
import { ArrowDownRight, ArrowUpRight } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { Card, CardContent } from '@/components/ui/card';
import { useLocale } from '@/composables/useLocale';

const { t } = useI18n();
const { number } = useLocale();
defineProps<{ label: string; value: string; delta?: number }>();
</script>

<template>
    <Card class="py-4">
        <CardContent class="flex items-end justify-between gap-3 px-4">
            <div class="min-w-0">
                <p class="text-muted-foreground text-xs leading-relaxed">{{ label }}</p>
                <p class="mt-1 truncate text-2xl leading-tight font-semibold tabular-nums">{{ value }}</p>
                <p v-if="delta !== undefined" class="mt-1 flex items-center gap-1 text-xs tabular-nums">
                    <component :is="delta >= 0 ? ArrowUpRight : ArrowDownRight" class="size-3.5" :class="delta >= 0 ? 'text-success' : 'text-destructive'" aria-hidden="true" />
                    <span class="font-medium">{{ number(Math.abs(delta)) }}%</span>
                    <span class="text-muted-foreground">{{ t('ui.stat.vsPrevious') }}</span>
                </p>
            </div>
            <div v-if="$slots.sparkline" class="h-10 w-24 shrink-0"><slot name="sparkline" /></div>
        </CardContent>
    </Card>
</template>
