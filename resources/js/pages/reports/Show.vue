<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import ReportTable, { type ReportColumn } from '@/components/app/ReportTable.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

interface Report {
    key: string; title: string; columns: ReportColumn[]; rows: Record<string, any>[]; totals: Record<string, number> | null; uses_dates: boolean;
    filters: { name: string; type: string; options?: string[] }[]; applied: Record<string, string | null>;
}
const props = defineProps<{ report: Report; catalogue: Record<string, { key: string; title: string }[]> }>();
const { t, te } = useI18n();

const f = reactive<Record<string, string>>({ from: props.report.applied.from ?? '', to: props.report.applied.to ?? '', q: props.report.applied.q ?? '' });
for (const spec of props.report.filters) f[spec.name] = props.report.applied[spec.name] ?? '';

const title = (k: string, fallback: string) => (te(`reports.titles.${k.replace('.', '_')}`) ? t(`reports.titles.${k.replace('.', '_')}`) : fallback);
const group = (g: string) => (te(`reports.groups.${g}`) ? t(`reports.groups.${g}`) : g);
const iso = (d: Date) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);

function query(): Record<string, string> {
    return Object.fromEntries(Object.entries(f).filter(([k, v]) => v !== '' && (props.report.uses_dates || (k !== 'from' && k !== 'to'))));
}
const run = () => router.get(route('reports.show', props.report.key), query(), { preserveState: true, preserveScroll: true, replace: true });
function preset(p: 'today' | '7d' | '30d' | 'month' | 'lastMonth') {
    const now = new Date();
    const start = new Date(now);
    let end = now;
    if (p === '7d') start.setDate(now.getDate() - 6);
    else if (p === '30d') start.setDate(now.getDate() - 29);
    else if (p === 'month') start.setDate(1);
    else if (p === 'lastMonth') { start.setMonth(now.getMonth() - 1, 1); end = new Date(now.getFullYear(), now.getMonth(), 0); }
    f.from = iso(start);
    f.to = iso(end);
    run();
}
const exportUrl = (fmt: 'csv' | 'pdf') => route('reports.export', { key: props.report.key, format: fmt, ...query() });
const field = 'bg-background h-11 rounded-md border px-2 text-sm sm:h-9';
</script>

<template>
    <Head :title="title(report.key, report.title)" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="title(report.key, report.title)" :description="report.uses_dates ? `${report.applied.from} → ${report.applied.to}` : t('reports.asOfNow')">
                <template #actions>
                    <Button variant="outline" size="sm" as-child><Link :href="route('reports.index')">{{ t('reports.all') }}</Link></Button>
                    <Button variant="outline" size="sm" as-child><a :href="exportUrl('csv')"><Download class="size-4" aria-hidden="true" />CSV</a></Button>
                    <Button variant="outline" size="sm" as-child><a :href="exportUrl('pdf')"><Download class="size-4" aria-hidden="true" />PDF</a></Button>
                </template>
            </PageHeader>

            <nav class="flex flex-wrap gap-1.5 text-sm" :aria-label="t('reports.title')">
                <template v-for="(items, g) in catalogue" :key="g">
                    <Link v-for="r in items" :key="r.key" :href="route('reports.show', r.key)" class="rounded-full border px-3 py-1 transition-colors" :class="r.key === report.key ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted'" :aria-current="r.key === report.key ? 'page' : undefined">
                        <span class="text-muted-foreground mr-1 text-xs" :class="r.key === report.key ? 'text-primary-foreground/80' : ''">{{ group(String(g)) }}</span>{{ title(r.key, r.title) }}
                    </Link>
                </template>
            </nav>

            <form class="flex flex-wrap items-end gap-2" @submit.prevent="run">
                <template v-if="report.uses_dates">
                    <label class="grid gap-1 text-xs">{{ t('reports.from') }}<Input v-model="f.from" type="date" class="w-40" /></label>
                    <label class="grid gap-1 text-xs">{{ t('reports.to') }}<Input v-model="f.to" type="date" class="w-40" /></label>
                </template>
                <label v-for="spec in report.filters" :key="spec.name" class="grid gap-1 text-xs">{{ te(`reports.filters.${spec.name}`) ? t(`reports.filters.${spec.name}`) : spec.name }}
                    <select v-if="spec.type === 'select'" v-model="f[spec.name]" :class="field"><option value="">{{ t('promotions.all') }}</option><option v-for="o in spec.options" :key="o" :value="o">{{ te(`reports.options.${o}`) ? t(`reports.options.${o}`) : o }}</option></select>
                    <Input v-else v-model="f[spec.name]" class="w-40" />
                </label>
                <label class="grid gap-1 text-xs">{{ t('reports.search') }}<Input v-model="f.q" class="w-44" /></label>
                <Button type="submit" size="sm" class="h-11 sm:h-9">{{ t('reports.run') }}</Button>
            </form>
            <div v-if="report.uses_dates" class="flex flex-wrap gap-1.5" role="group" :aria-label="t('reports.presets.label')">
                <Button v-for="p in (['today', '7d', '30d', 'month', 'lastMonth'] as const)" :key="p" type="button" variant="outline" size="sm" @click="preset(p)">{{ t(`reports.presets.${p}`) }}</Button>
            </div>

            <ReportTable :columns="report.columns" :rows="report.rows" :totals="report.totals" />
        </div>
    </AppLayout>
</template>
