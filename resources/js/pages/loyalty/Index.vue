<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; code: string | null; name: string; phone: string; points: number; spent: number; tier: string | null }
const props = defineProps<{
    rows: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { q: string };
    enabled: boolean;
    settings: { redeem_value: number; earn_per_100: number };
}>();
const { t } = useI18n();
const { number } = useLocale();
const q = ref(props.filters.q ?? '');
let timer: ReturnType<typeof setTimeout> | null = null;
watch(q, (v) => {
    if (timer) clearTimeout(timer);
    timer = setTimeout(() => router.get(route('loyalty.index'), v ? { q: v } : {}, { preserveState: true, replace: true }), 300);
});
</script>

<template>
    <Head :title="t('loyalty.members.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('loyalty.members.title')" :description="enabled ? t('loyalty.members.rate', { earn: settings.earn_per_100, value: settings.redeem_value }) : t('loyalty.members.disabled')">
                <template #actions><Button variant="outline" size="sm" as-child><Link :href="route('settings.loyalty')">{{ t('loyalty.members.settings') }}</Link></Button></template>
            </PageHeader>
            <Input v-model="q" :placeholder="t('loyalty.members.search')" class="max-w-sm" :aria-label="t('loyalty.members.search')" />
            <EmptyState v-if="!rows.data.length" :title="t('loyalty.members.empty')" />
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-muted-foreground text-left"><th class="p-2">{{ t('loyalty.members.customer') }}</th><th class="p-2">{{ t('loyalty.members.tier') }}</th><th class="p-2 text-right">{{ t('loyalty.members.spent') }}</th><th class="p-2 text-right">{{ t('loyalty.members.points') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="r in rows.data" :key="r.id" class="border-t">
                            <td class="p-2"><Link :href="route('customers.show', r.id)" class="font-medium underline-offset-2 hover:underline">{{ r.name }}</Link><p class="text-muted-foreground text-xs">{{ r.code }} · {{ r.phone }}</p></td>
                            <td class="p-2">{{ r.tier ?? '—' }}</td>
                            <td class="p-2 text-right"><MoneyText :amount="r.spent" /></td>
                            <td class="p-2 text-right font-semibold tabular-nums">{{ number(r.points) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
