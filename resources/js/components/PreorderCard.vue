<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export interface PreorderSummary {
    deposits_held: number;
    open_preorders: number;
    awaiting_purchase: number;
    awaiting_arrival: number;
    ready_to_ship: number;
    oldest_days: number | null;
}
defineProps<{ summary: PreorderSummary }>();
const { t } = useI18n();
const money = (n: number) => '৳' + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <div>
        <h2 class="mb-3 text-sm font-semibold tracking-wide text-muted-foreground uppercase">{{ t('preorder.dashboard.title') }}</h2>
        <Card>
            <CardHeader>
                <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                    {{ t('preorder.dashboard.depositsHeld') }}
                    <Link :href="'/preorders'" class="text-xs underline">{{ t('preorder.dashboard.open', { n: summary.open_preorders }) }}</Link>
                </CardTitle>
            </CardHeader>
            <CardContent>
                <div class="text-2xl font-bold">{{ money(summary.deposits_held) }}</div>
                <p class="mt-1 text-xs text-muted-foreground">{{ t('preorder.dashboard.liability') }}</p>
                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
                    <div><dt class="text-muted-foreground">{{ t('preorder.dashboard.awaitingPurchase') }}</dt><dd class="font-medium">{{ summary.awaiting_purchase }}</dd></div>
                    <div><dt class="text-muted-foreground">{{ t('preorder.dashboard.awaitingArrival') }}</dt><dd class="font-medium">{{ summary.awaiting_arrival }}</dd></div>
                    <div><dt class="text-muted-foreground">{{ t('preorder.dashboard.readyToShip') }}</dt><dd class="font-medium">{{ summary.ready_to_ship }}</dd></div>
                    <div><dt class="text-muted-foreground">{{ t('preorder.dashboard.oldest') }}</dt><dd class="font-medium">{{ summary.oldest_days === null ? '—' : t('preorder.dashboard.days', { n: summary.oldest_days }) }}</dd></div>
                </dl>
            </CardContent>
        </Card>
    </div>
</template>
