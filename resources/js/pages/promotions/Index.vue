<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row {
    id: number; name: string; code: string | null; kind: string; value_type: string; value: string | number; buy_qty: number | null; get_qty: number | null;
    starts_at: string | null; ends_at: string | null; status: string; priority: number; redemptions_count: number; usage_limit: number | null;
}
defineProps<{ rows: Row[]; filters: { status?: string | null }; statuses: string[] }>();
const { t } = useI18n();

const chip: Record<string, string> = {
    active: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200',
    scheduled: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200',
    expired: 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
    exhausted: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
    disabled: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
};
const filter = (s: string) => router.get(route('promotions.index'), { status: s }, { preserveState: true });
const summary = (r: Row) => {
    if (r.kind === 'bxgy') return t('promotions.summary.bxgy', { buy: r.buy_qty, get: r.get_qty, pct: Number(r.value) || 100 });
    if (r.kind === 'free_delivery') return t('promotions.kinds.free_delivery');
    return r.value_type === 'percent' ? `${Number(r.value)}%` : `৳${Number(r.value)}`;
};
const toggle = (r: Row) => router.post(route('promotions.toggle', r.id), {}, { preserveScroll: true });
function destroy(r: Row) {
    if (confirm(t('promotions.confirmDelete', { name: r.name }))) router.delete(route('promotions.destroy', r.id));
}
</script>

<template>
    <Head :title="t('promotions.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('promotions.title')" :description="t('promotions.description')">
                <template #actions><Button as-child><Link :href="route('promotions.create')">{{ t('promotions.new') }}</Link></Button></template>
            </PageHeader>
            <div class="flex flex-wrap gap-2" role="group">
                <Button size="sm" :variant="filters.status === 'all' ? 'default' : 'outline'" @click="filter('all')">{{ t('promotions.all') }}</Button>
                <Button v-for="s in statuses" :key="s" size="sm" :variant="filters.status === s ? 'default' : 'outline'" @click="filter(s)">{{ t(`promotions.status.${s}`) }}</Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('promotions.name') }}</th><th class="p-2">{{ t('promotions.kind') }}</th><th class="p-2">{{ t('promotions.offer') }}</th>
                        <th class="p-2">{{ t('promotions.window') }}</th><th class="p-2 text-right">{{ t('promotions.used') }}</th><th class="p-2"></th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.id" class="border-t">
                            <td class="p-2">
                                <Link :href="route('promotions.show', r.id)" class="font-medium underline-offset-2 hover:underline">{{ r.name }}</Link>
                                <span :class="['ml-2 rounded-full px-2 py-0.5 text-xs font-medium', chip[r.status]]">{{ t(`promotions.status.${r.status}`) }}</span>
                                <p v-if="r.code" class="text-muted-foreground font-mono text-xs">{{ r.code }}</p>
                            </td>
                            <td class="p-2">{{ t(`promotions.kinds.${r.kind}`) }}</td>
                            <td class="p-2">{{ summary(r) }}</td>
                            <td class="text-muted-foreground p-2 text-xs">{{ r.starts_at ?? '—' }} → {{ r.ends_at ?? '—' }}</td>
                            <td class="p-2 text-right">{{ r.redemptions_count }}<span v-if="r.usage_limit"> / {{ r.usage_limit }}</span></td>
                            <td class="space-x-2 p-2 text-right whitespace-nowrap">
                                <button type="button" class="underline" @click="toggle(r)">{{ r.status === 'disabled' ? t('promotions.enable') : t('promotions.disable') }}</button>
                                <Link :href="route('promotions.edit', r.id)" class="underline">{{ t('promotions.edit') }}</Link>
                                <button type="button" class="text-red-600 underline" @click="destroy(r)">{{ t('promotions.delete') }}</button>
                            </td>
                        </tr>
                        <tr v-if="!rows.length"><td colspan="6" class="text-muted-foreground p-4 text-center">{{ t('promotions.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
