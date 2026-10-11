<script setup lang="ts">
import { useI18n } from 'vue-i18n';

defineProps<{ rows: any[] }>();
const { t } = useI18n();
</script>

<template>
    <h4 class="font-medium">{{ t('products.costHistory') }}</h4>
    <p v-if="!rows.length" class="text-sm text-muted-foreground">{{ t('products.costNone') }}</p>
    <table v-else class="w-full text-sm">
        <thead><tr class="text-left"><th>{{ t('products.date') }}</th><th>{{ t('products.variant') }}</th><th>{{ t('products.costOld') }}</th><th>{{ t('products.costNewCol') }}</th><th>{{ t('products.costSource') }}</th><th>{{ t('products.costBy') }}</th></tr></thead>
        <tbody>
            <tr v-for="h in rows" :key="h.id"><td>{{ h.created_at }}</td><td>{{ h.variant_name ?? t('products.defaultVariant') }}</td><td>{{ h.old_cost ?? '—' }}</td><td>{{ h.new_cost }}</td><td>{{ h.source }}</td><td>{{ h.user ?? '—' }}</td></tr>
        </tbody>
    </table>
</template>
