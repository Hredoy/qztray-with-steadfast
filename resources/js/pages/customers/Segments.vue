<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SegmentBadge from '@/components/app/SegmentBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/utils';

interface Row { id: number; code: string | null; name: string; phone: string; type: string; group: string | null; orders_count: number; total_spent: number; last_order_at: string | null; due: number; segment: string; last_reminded: string | null }
const props = defineProps<{
    rows: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    counts: Record<string, number>;
    filters: Record<string, any>;
    groups: { id: number; name: string }[];
}>();
const { t } = useI18n();
const { number } = useLocale();

const f = reactive({
    segment: props.filters.segment ?? '', type: props.filters.type ?? '', group: props.filters.group ?? '', q: props.filters.q ?? '',
    owing: !!props.filters.owing, min_spent: props.filters.min_spent ?? '', inactive_days: props.filters.inactive_days ?? '',
});
function apply(over: Record<string, any> = {}) {
    Object.assign(f, over);
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== false && v !== null));
    router.get(route('customers.segments'), params, { preserveState: true, preserveScroll: true, replace: true });
}
const reset = () => apply({ segment: '', type: '', group: '', q: '', owing: false, min_spent: '', inactive_days: '' });
const total = computed(() => Object.values(props.counts).reduce((a, b) => a + b, 0));
const SEGMENTS = ['champion', 'loyal', 'new', 'regular', 'at_risk', 'lost', 'none'];

const busy = ref<number | null>(null);
async function remind(r: Row) {
    busy.value = r.id;
    try {
        const { data } = await axios.post(route('receivables.remind', r.id));
        r.last_reminded = new Date().toISOString();
        window.open(data.link, '_blank', 'noopener');
    } finally {
        busy.value = null;
    }
}
const field = 'bg-background h-11 rounded-md border px-2 text-sm sm:h-9';
</script>

<template>
    <Head :title="t('customers.segmentsPage.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('customers.segmentsPage.title')" :description="t('customers.segmentsPage.description')">
                <template #actions><Button variant="outline" size="sm" as-child><Link :href="route('customers.index')">{{ t('customers.duplicates.back') }}</Link></Button></template>
            </PageHeader>

            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7" role="group" :aria-label="t('customers.segmentsPage.title')">
                <button v-for="s in SEGMENTS" :key="s" type="button" class="hover:bg-muted rounded-xl border p-3 text-left transition-colors" :class="f.segment === s ? 'border-primary ring-primary ring-1' : ''" :aria-pressed="f.segment === s" @click="apply({ segment: f.segment === s ? '' : s })">
                    <SegmentBadge :segment="s" />
                    <p class="mt-2 text-xl font-semibold tabular-nums">{{ number(counts[s] ?? 0) }}</p>
                    <p class="text-muted-foreground text-xs">{{ total ? Math.round(((counts[s] ?? 0) / total) * 100) : 0 }}%</p>
                </button>
            </div>

            <form class="flex flex-wrap items-end gap-2" @submit.prevent="apply()">
                <label class="grid gap-1 text-xs">{{ t('customers.segmentsPage.search') }}<Input v-model="f.q" class="w-48" /></label>
                <label class="grid gap-1 text-xs">{{ t('customers.type') }}
                    <select v-model="f.type" :class="field"><option value="">{{ t('promotions.all') }}</option><option v-for="k in ['retail', 'wholesale', 'business']" :key="k" :value="k">{{ t(`customers.types.${k}`) }}</option></select>
                </label>
                <label class="grid gap-1 text-xs">{{ t('customers.group') }}
                    <select v-model="f.group" :class="field"><option value="">{{ t('promotions.all') }}</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                </label>
                <label class="grid gap-1 text-xs">{{ t('customers.segmentsPage.minSpent') }}<Input v-model="f.min_spent" type="number" min="0" class="w-28" /></label>
                <label class="grid gap-1 text-xs">{{ t('customers.segmentsPage.inactive') }}<Input v-model="f.inactive_days" type="number" min="1" class="w-28" /></label>
                <label class="flex h-11 items-center gap-2 text-sm sm:h-9"><input v-model="f.owing" type="checkbox" class="size-4" />{{ t('customers.segmentsPage.owing') }}</label>
                <Button type="submit" size="sm" class="h-11 sm:h-9">{{ t('customers.segmentsPage.apply') }}</Button>
                <Button type="button" variant="outline" size="sm" class="h-11 sm:h-9" @click="reset">{{ t('customers.segmentsPage.reset') }}</Button>
            </form>

            <EmptyState v-if="!rows.data.length" :title="t('customers.segmentsPage.empty')" />
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-muted-foreground text-left">
                        <th class="p-2">{{ t('loyalty.members.customer') }}</th><th class="p-2">{{ t('customers.segmentsPage.segment') }}</th>
                        <th class="p-2 text-right">{{ t('customers.profile.orderCount') }}</th><th class="p-2 text-right">{{ t('customers.profile.spent') }}</th>
                        <th class="p-2">{{ t('customers.profile.lastOrder') }}</th><th class="p-2 text-right">{{ t('customers.profile.due') }}</th><th class="p-2"></th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in rows.data" :key="r.id" class="border-t">
                            <td class="p-2"><Link :href="route('customers.show', r.id)" class="font-medium underline-offset-2 hover:underline">{{ r.name }}</Link><p class="text-muted-foreground text-xs">{{ r.code }} · {{ r.phone }}</p></td>
                            <td class="p-2"><SegmentBadge :segment="r.segment" /></td>
                            <td class="p-2 text-right tabular-nums">{{ r.orders_count }}</td>
                            <td class="p-2 text-right"><MoneyText :amount="r.total_spent" /></td>
                            <td class="text-muted-foreground p-2 text-xs">{{ r.last_order_at ? formatDateTime(r.last_order_at) : '—' }}</td>
                            <td class="p-2 text-right"><MoneyText v-if="r.due > 0" :amount="r.due" class="font-medium" /><span v-else class="text-muted-foreground">—</span></td>
                            <td class="p-2 text-right whitespace-nowrap">
                                <Button v-if="r.due > 0" size="sm" variant="outline" :disabled="busy === r.id" @click="remind(r)">{{ t('customers.segmentsPage.remind') }}</Button>
                                <p v-if="r.last_reminded" class="text-muted-foreground mt-1 text-xs">{{ t('customers.segmentsPage.reminded', { when: formatDateTime(r.last_reminded) }) }}</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="rows.links.length > 3" class="flex flex-wrap gap-1" :aria-label="t('ui.table.pagination')">
                <Link v-for="(l, i) in rows.links" :key="i" :href="l.url ?? ''" preserve-scroll class="rounded-md border px-3 py-1 text-sm" :class="[l.active ? 'bg-primary text-primary-foreground' : '', !l.url ? 'pointer-events-none opacity-50' : '']"><span v-html="l.label" /></Link>
            </nav>
        </div>
    </AppLayout>
</template>
