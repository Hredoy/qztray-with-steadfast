<script setup lang="ts">
import { Inbox } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
defineProps<{ title?: string; description?: string }>();
</script>

<template>
    <div class="flex flex-col items-center justify-center gap-2 px-4 py-12 text-center">
        <div class="bg-muted text-muted-foreground flex size-12 items-center justify-center rounded-full">
            <slot name="icon"><Inbox class="size-6" aria-hidden="true" /></slot>
        </div>
        <p class="text-sm leading-relaxed font-medium">{{ title ?? t('ui.table.empty') }}</p>
        <p class="text-muted-foreground max-w-sm text-sm leading-relaxed">{{ description ?? t('ui.table.emptyHint') }}</p>
        <div v-if="$slots.default" class="mt-2"><slot /></div>
    </div>
</template>
