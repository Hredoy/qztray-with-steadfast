<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Pagination } from '@/components/ui/pagination';

defineProps<{ page: number; perPage: number; total: number }>();
const emit = defineEmits<{ 'update:page': [page: number] }>();
const { t } = useI18n();
</script>

<template>
    <div v-if="total > perPage" class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-muted-foreground text-sm tabular-nums">
            {{ t('ui.table.summary', { from: (page - 1) * perPage + 1, to: Math.min(page * perPage, total), total }) }}
        </p>
        <Pagination :total="total" :items-per-page="perPage" :page="page" :prev-label="t('ui.table.prev')" :next-label="t('ui.table.next')" @update:page="emit('update:page', $event)" />
    </div>
</template>
