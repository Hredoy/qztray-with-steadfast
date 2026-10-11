<script setup lang="ts">
import { useI18n } from 'vue-i18n';

defineProps<{ status: string }>();
const { t } = useI18n();
const FILL: Record<string, string> = {
    draft: 'bg-info/15', sent: 'bg-warning/20', quoted: 'bg-warning/20',
    accepted: 'bg-success/15', rejected: 'bg-destructive/12', expired: 'bg-muted',
};
</script>

<template>
    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium" :class="FILL[status] ?? 'bg-muted'">{{ t(`purchasing.status.${status}`) }}</span>
</template>
