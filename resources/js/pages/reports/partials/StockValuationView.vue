<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Link, router } from '@inertiajs/vue3';
import { AlertTriangle, ArrowDown, ArrowUp, ChevronsUpDown, Download, Filter, PackageSearch, RotateCcw, Search, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import type { ReportColumn } from '@/components/app/ReportTable.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/composables/useLocale';

interface Purchase { id: number; supplier: string | null; number: string | null; date: string; total: number; items: number; status: string }
interface Summary { purchased: number; purchase_cost: number; sale_value: number; sold: number; revenue: number; realized: number; remaining: number; expected: number; total_profit: number; margin: number; no_cost: number }
interface Report {
    key: string; title: string; columns: ReportColumn[]; rows: Record<string, any>[]; totals: Record<string, number> | null;
    applied: Record<string, string | null>; batch?: boolean; summary?: Summary | null;
}
const props = defineProps<{
    report: Report; purchases: Purchase[]; title: string; catalogue: Record<string, { key: string; title: string }[]>;
    groupLabel: (g: string) => string; titleOf: (k: string, fallback: string) => string;
}>();
const { t, te } = useI18n();
const { money, number, date } = useLocale();

/* ---------- filter state ---------- */
const parseIds = (s: string | null | undefined) => (s ? s.split(',').map((x) => Number(x)).filter((x) => Number.isFinite(x) && x > 0) : []);
const applied = ref<number[]>(parseIds(props.report.applied.purchases));
const draft = ref<number[]>([...applied.value]);
const q = ref(props.report.applied.q ?? '');
const stock = ref<'' | 'in_stock' | 'out'>((props.report.applied.stock as '' | 'in_stock' | 'out' | null) ?? '');
const open = ref(false);
const filtersOpen = ref(false);
const loading = ref(false);

function query(): Record<string, string> {
    const raw: Record<string, string> = { q: q.value.trim(), stock: stock.value, purchases: applied.value.join(',') };
    return Object.fromEntries(Object.entries(raw).filter(([, v]) => v !== ''));
}
function run() {
    router.get(route('reports.show', props.report.key), query(), {
        preserveState: true, preserveScroll: true, replace: true,
        onStart: () => (loading.value = true), onFinish: () => (loading.value = false),
    });
}
const exportUrl = (fmt: 'csv' | 'pdf') => route('reports.export', { key: props.report.key, format: fmt, ...query() });
const sameSet = (a: number[], b: number[]) => a.length === b.length && a.every((x) => b.includes(x));
function applyPurchases() {
    open.value = false;
    if (sameSet(draft.value, applied.value)) return;
    applied.value = [...draft.value];
    run();
}
watch(open, (o) => { if (o) draft.value = [...applied.value]; else applyPurchases(); });
function removeChip(id: number) {
    applied.value = applied.value.filter((x) => x !== id);
    draft.value = [...applied.value];
    run();
}
function setStock(v: '' | 'in_stock' | 'out') { stock.value = v; run(); }
let timer: ReturnType<typeof setTimeout> | undefined;
watch(q, () => { clearTimeout(timer); timer = setTimeout(run, 450); });
onBeforeUnmount(() => clearTimeout(timer));
function reset() {
    clearTimeout(timer);
    q.value = ''; stock.value = ''; applied.value = []; draft.value = [];
    run();
}
const dirty = computed(() => !!(q.value || stock.value || applied.value.length));
const activeCount = computed(() => (q.value ? 1 : 0) + (stock.value ? 1 : 0) + (applied.value.length ? 1 : 0));

/* ---------- purchases picker ---------- */
const pLabel = (p: Purchase) => p.number || `#${p.id}`;
const pSearch = (p: Purchase) => `${pLabel(p)} ${p.id} ${p.supplier ?? ''}`;
const byId = computed(() => new Map(props.purchases.map((p) => [p.id, p])));
const chips = computed(() => applied.value.map((id) => {
    const p = byId.value.get(id);
    return { id, label: p ? `${pLabel(p)}${p.supplier ? ' · ' + p.supplier : ''}` : `#${id}` };
}));
const selectAll = () => (draft.value = props.purchases.map((p) => p.id));
const clearDraft = () => (draft.value = []);

/* ---------- table ---------- */
const batch = computed(() => !!props.report.batch);
const cols = computed(() => props.report.columns);
const numeric = (c: ReportColumn) => ['number', 'money', 'percent'].includes(c.type);
const label = (c: ReportColumn) => (te(`reports.cols.${c.key}`) ? t(`reports.cols.${c.key}`) : c.label);
const SIGNED = ['realized', 'expected', 'total_profit', 'profit'];
const signed = (v: number, plain: (n: number) => string) => `${v > 0 ? '+' : v < 0 ? '−' : ''}${plain(Math.abs(v))}`;
function fmt(v: any, c: ReportColumn): string {
    if (v === null || v === undefined || v === '') return '—';
    const n = Number(v);
    const plain = c.type === 'money' ? money : c.type === 'percent' ? (x: number) => `${number(Math.round(x * 10) / 10)}%` : number;
    switch (c.type) {
        case 'money': case 'percent': case 'number': return SIGNED.includes(c.key) ? signed(n, plain) : plain(n);
        case 'date': return date(String(v));
        default: return String(v);
    }
}
const tone = (c: ReportColumn, v: any) => {
    if (!SIGNED.includes(c.key) || v === null || v === undefined) return '';
    const n = Number(v);
    return n > 0 ? 'text-green-600 dark:text-green-400' : n < 0 ? 'text-red-600 dark:text-red-400' : 'text-muted-foreground';
};
const sortKey = ref<string | null>(null);
const dir = ref<'asc' | 'desc'>('desc');
const sorted = computed(() => {
    if (!sortKey.value) return props.report.rows;
    const k = sortKey.value, m = dir.value === 'asc' ? 1 : -1;
    return [...props.report.rows].sort((a, b) => {
        const x = a[k], y = b[k];
        if (typeof x === 'number' && typeof y === 'number') return (x - y) * m;
        return String(x ?? '').localeCompare(String(y ?? ''), undefined, { numeric: true }) * m;
    });
});
function sortBy(c: ReportColumn) {
    if (sortKey.value === c.key) dir.value = dir.value === 'desc' ? 'asc' : 'desc';
    else { sortKey.value = c.key; dir.value = numeric(c) ? 'desc' : 'asc'; }
}
const ariaSort = (c: ReportColumn) => (sortKey.value === c.key ? (dir.value === 'asc' ? 'ascending' : 'descending') : 'none');
const pct = (r: Record<string, any>) => (Number(r.purchased) > 0 ? Math.min(100, Math.max(0, (Number(r.sold) / Number(r.purchased)) * 100)) : 0);
const cardCols = computed(() => cols.value.filter((c) => !['name', 'sku', 'total_profit'].includes(c.key)));
const totalProfitCol = computed(() => cols.value.find((c) => c.key === 'total_profit'));
const totalCols = computed(() => cols.value.filter((c) => c.sum && props.report.totals && props.report.totals[c.key] !== undefined));
const mobileSort = computed({
    get: () => sortKey.value ?? '',
    set: (k: string) => {
        const c = cols.value.find((x) => x.key === k);
        if (c) { sortKey.value = k; dir.value = numeric(c) ? 'desc' : 'asc'; } else sortKey.value = null;
    },
});
const defKey = (k: string) => (k === 'total_profit' ? 'total' : k);

/* ---------- KPI cards ---------- */
interface Kpi { key: string; label: string; value: string; sub?: string; tone?: string; strong?: boolean; hint?: string }
const kpis = computed<Kpi[]>(() => {
    const s = props.report.summary;
    const tn = (n: number) => (n > 0 ? 'text-green-600 dark:text-green-400' : n < 0 ? 'text-red-600 dark:text-red-400' : '');
    if (batch.value && s) {
        return [
            { key: 'purchased', label: t('reports.sv.kpi.purchased'), value: number(s.purchased), sub: t('reports.sv.kpi.atCost', { v: money(s.purchase_cost) }) },
            { key: 'sold', label: t('reports.sv.kpi.sold'), value: number(s.sold), sub: t('reports.sv.kpi.salesOf', { v: money(s.revenue) }), hint: t('reports.sv.def.sold') },
            { key: 'realized', label: t('reports.cols.realized'), value: signed(s.realized, money), sub: t('reports.sv.kpi.margin', { v: number(Math.round(s.margin * 10) / 10) }), tone: tn(s.realized), hint: t('reports.sv.def.realized') },
            { key: 'remaining', label: t('reports.cols.remaining'), value: number(s.remaining), sub: t('reports.sv.kpi.unsold') },
            { key: 'expected', label: t('reports.cols.expected'), value: signed(s.expected, money), tone: tn(s.expected), sub: t('reports.sv.kpi.atCurrent'), hint: t('reports.sv.def.expected') },
            { key: 'total', label: t('reports.cols.total_profit'), value: signed(s.total_profit, money), tone: tn(s.total_profit), strong: true, sub: t('reports.sv.kpi.totalSub'), hint: t('reports.sv.def.total') },
        ];
    }
    const tt = props.report.totals ?? {};
    const sum = (k: string) => props.report.rows.reduce((a, r) => a + (Number(r[k]) || 0), 0);
    const cost = tt.value ?? sum('value'), retail = tt.retail ?? sum('retail'), units = tt.on_hand ?? sum('on_hand');
    return [
        { key: 'items', label: t('reports.sv.kpi.items'), value: number(props.report.rows.length) },
        { key: 'units', label: t('reports.sv.kpi.units'), value: number(units) },
        { key: 'cost', label: t('reports.cols.value'), value: money(cost) },
        { key: 'retail', label: t('reports.cols.retail'), value: money(retail) },
        { key: 'potential', label: t('reports.sv.kpi.potential'), value: signed(retail - cost, money), tone: tn(retail - cost), strong: true, sub: t('reports.sv.kpi.potentialSub') },
    ];
});
const soldPct = computed(() => {
    const s = props.report.summary;
    return s && s.purchased > 0 ? Math.min(100, Math.max(0, (s.sold / s.purchased) * 100)) : 0;
});
const pill = 'focus-visible:ring-ring inline-flex h-11 items-center rounded-md px-3 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:outline-none sm:h-8';
const stockOptions = computed(() => [
    { v: '' as const, l: t('reports.sv.stockAll') },
    { v: 'in_stock' as const, l: t('reports.options.in_stock') },
    { v: 'out' as const, l: t('reports.options.out') },
]);
</script>

<template>
    <div class="flex flex-1 flex-col gap-4 p-4" :aria-busy="loading">
        <PageHeader :title="title" :description="batch ? t('reports.sv.batchDesc', { n: applied.length }) : t('reports.asOfNow')">
            <template #actions>
                <Button variant="outline" size="sm" as-child><Link :href="route('reports.index')">{{ t('reports.all') }}</Link></Button>
                <Button variant="outline" size="sm" as-child><a :href="exportUrl('csv')"><Download class="size-4" aria-hidden="true" />CSV</a></Button>
                <Button variant="outline" size="sm" as-child><a :href="exportUrl('pdf')"><Download class="size-4" aria-hidden="true" />PDF</a></Button>
            </template>
        </PageHeader>

        <!-- report type nav: horizontally scrollable on small screens -->
        <nav class="-mx-4 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0" :aria-label="t('reports.title')">
            <div class="flex gap-1.5 text-sm sm:flex-wrap">
                <template v-for="(items, g) in catalogue" :key="g">
                    <Link v-for="r in items" :key="r.key" :href="route('reports.show', r.key)" class="focus-visible:ring-ring shrink-0 rounded-full border px-3 py-1.5 whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:outline-none sm:py-1" :class="r.key === report.key ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted'" :aria-current="r.key === report.key ? 'page' : undefined">
                        <span class="mr-1 text-xs" :class="r.key === report.key ? 'text-primary-foreground/80' : 'text-muted-foreground'">{{ groupLabel(String(g)) }}</span>{{ titleOf(r.key, r.title) }}
                    </Link>
                </template>
            </div>
        </nav>

        <!-- filters -->
        <Card class="py-0">
            <CardContent class="grid gap-3 p-3 sm:p-4">
                <div class="flex items-center justify-between gap-2 md:hidden">
                    <Button type="button" variant="outline" class="h-11" :aria-expanded="filtersOpen" aria-controls="sv-filters" @click="filtersOpen = !filtersOpen">
                        <Filter class="size-4" aria-hidden="true" />{{ t('reports.sv.filters') }}
                        <Badge v-if="activeCount" variant="secondary">{{ activeCount }}</Badge>
                    </Button>
                    <Button v-if="dirty" type="button" variant="ghost" class="h-11" @click="reset"><RotateCcw class="size-4" aria-hidden="true" />{{ t('reports.sv.reset') }}</Button>
                </div>
                <div id="sv-filters" class="gap-3 md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_auto] md:items-end" :class="filtersOpen ? 'grid' : 'hidden md:grid'">
                    <div class="grid gap-1">
                        <span class="text-muted-foreground text-xs font-medium">{{ t('reports.filters.purchases') }}</span>
                        <Popover v-model:open="open">
                            <PopoverTrigger as-child>
                                <button type="button" role="combobox" aria-haspopup="listbox" :aria-expanded="open" :aria-label="t('reports.filters.purchases')" class="bg-background focus-visible:ring-ring flex h-11 w-full items-center justify-between gap-2 rounded-md border px-3 text-left text-sm focus-visible:ring-2 focus-visible:outline-none sm:h-9">
                                    <span class="truncate" :class="applied.length ? '' : 'text-muted-foreground'">{{ applied.length ? t('reports.sv.nSelected', { n: applied.length }) : t('reports.sv.allStock') }}</span>
                                    <ChevronsUpDown class="size-4 shrink-0 opacity-50" aria-hidden="true" />
                                </button>
                            </PopoverTrigger>
                            <PopoverContent class="w-[min(92vw,30rem)] p-0" align="start">
                                <Command v-model="draft" multiple>
                                    <CommandInput :placeholder="t('reports.sv.searchPurchases')" />
                                    <div class="flex items-center justify-between gap-2 border-b px-3 py-1.5 text-xs">
                                        <span class="text-muted-foreground" aria-live="polite">{{ t('reports.sv.nSelected', { n: draft.length }) }}</span>
                                        <span class="flex gap-1">
                                            <Button type="button" variant="ghost" size="sm" class="h-8" @click="selectAll">{{ t('reports.sv.selectAll') }}</Button>
                                            <Button type="button" variant="ghost" size="sm" class="h-8" :disabled="!draft.length" @click="clearDraft">{{ t('reports.sv.clear') }}</Button>
                                        </span>
                                    </div>
                                    <CommandList class="max-h-72">
                                        <CommandEmpty>{{ t('reports.sv.noPurchases') }}</CommandEmpty>
                                        <CommandGroup>
                                            <CommandItem v-for="p in purchases" :key="p.id" :value="p.id" :label="pSearch(p)" class="items-start gap-3 py-2">
                                                <span class="pointer-events-none mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-[4px] border" :class="draft.includes(p.id) ? 'bg-primary border-primary text-primary-foreground' : 'border-input'" aria-hidden="true">
                                                    <svg v-if="draft.includes(p.id)" viewBox="0 0 16 16" class="size-3" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 8.5l3.2 3L13 4.5" /></svg>
                                                </span>
                                                <span class="grid min-w-0 flex-1 gap-0.5">
                                                    <span class="flex items-baseline justify-between gap-2"><span class="truncate font-medium">{{ pLabel(p) }}</span><span class="shrink-0 text-xs tabular-nums">{{ money(p.total) }}</span></span>
                                                    <span class="text-muted-foreground flex justify-between gap-2 text-xs"><span class="truncate">{{ p.supplier || '—' }}</span><span class="shrink-0">{{ date(p.date) }} · {{ t('reports.sv.nItems', { n: p.items }) }}</span></span>
                                                </span>
                                            </CommandItem>
                                        </CommandGroup>
                                    </CommandList>
                                    <div class="flex justify-end border-t p-2"><Button type="button" size="sm" class="h-11 sm:h-9" @click="applyPurchases">{{ t('reports.sv.apply') }}</Button></div>
                                </Command>
                            </PopoverContent>
                        </Popover>
                    </div>

                    <label class="grid gap-1">
                        <span class="text-muted-foreground text-xs font-medium">{{ t('reports.sv.product') }}</span>
                        <span class="relative">
                            <Search class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden="true" />
                            <Input v-model="q" type="search" class="h-11 pl-9 sm:h-9" :placeholder="t('reports.sv.searchProducts')" @keydown.enter.prevent="run" />
                        </span>
                    </label>

                    <div class="grid gap-1">
                        <span id="sv-stock-label" class="text-muted-foreground text-xs font-medium">{{ t('reports.filters.stock') }}</span>
                        <div class="bg-muted inline-flex w-full gap-0.5 rounded-lg p-0.5 md:w-auto" role="radiogroup" aria-labelledby="sv-stock-label">
                            <button v-for="o in stockOptions" :key="o.v" type="button" role="radio" :aria-checked="stock === o.v" :class="[pill, 'flex-1 justify-center md:flex-none', stock === o.v ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground']" @click="setStock(o.v)">{{ o.l }}</button>
                        </div>
                    </div>
                </div>

                <div v-if="chips.length" class="flex flex-wrap items-center gap-1.5" role="list" :aria-label="t('reports.filters.purchases')">
                    <Badge v-for="c in chips" :key="c.id" variant="secondary" class="h-7 max-w-full gap-1 pr-1" role="listitem">
                        <span class="truncate">{{ c.label }}</span>
                        <button type="button" class="hover:bg-background/60 focus-visible:ring-ring flex size-5 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:outline-none" :aria-label="t('reports.sv.remove', { n: c.label })" @click="removeChip(c.id)"><X class="size-3" aria-hidden="true" /></button>
                    </Badge>
                    <Button type="button" variant="ghost" size="sm" class="h-7" @click="reset">{{ t('reports.sv.clearAll') }}</Button>
                </div>
                <div v-else-if="dirty" class="hidden justify-end md:flex"><Button type="button" variant="ghost" size="sm" @click="reset"><RotateCcw class="size-4" aria-hidden="true" />{{ t('reports.sv.reset') }}</Button></div>
            </CardContent>
        </Card>

        <!-- cost-0 warning -->
        <div v-if="batch && report.summary && report.summary.no_cost > 0" class="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200" role="status">
            <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>{{ t('reports.sv.noCostWarn', { n: report.summary.no_cost }) }}</p>
        </div>

        <!-- KPI cards -->
        <section :aria-label="t('reports.sv.summary')" class="grid grid-cols-2 gap-3 transition-opacity md:grid-cols-3" :class="[batch ? 'xl:grid-cols-6' : 'lg:grid-cols-5', loading ? 'opacity-60' : '']">
            <Card v-for="k in kpis" :key="k.key" class="gap-0 py-3" :class="k.strong ? 'border-primary/40 bg-primary/5 col-span-2 md:col-span-1' : ''">
                <CardContent class="px-3 sm:px-4">
                    <p class="text-muted-foreground text-xs leading-relaxed" :title="k.hint">{{ k.label }}</p>
                    <p class="mt-1 truncate font-semibold tabular-nums" :class="[k.tone, k.strong ? 'text-2xl' : 'text-xl']">{{ k.value }}</p>
                    <p v-if="k.sub" class="text-muted-foreground mt-0.5 truncate text-xs tabular-nums">{{ k.sub }}</p>
                </CardContent>
            </Card>
        </section>

        <div v-if="batch && report.summary" class="grid gap-1.5">
            <div class="flex justify-between text-xs"><span class="text-muted-foreground">{{ t('reports.sv.soldVsRemaining') }}</span><span class="tabular-nums">{{ number(Math.round(soldPct)) }}% {{ t('reports.sv.soldShort') }}</span></div>
            <div class="bg-muted h-2 w-full overflow-hidden rounded-full" role="progressbar" :aria-valuenow="Math.round(soldPct)" aria-valuemin="0" aria-valuemax="100" :aria-label="t('reports.sv.soldVsRemaining')">
                <div class="bg-primary h-full rounded-full transition-[width]" :style="{ width: soldPct + '%' }" />
            </div>
            <details class="text-muted-foreground text-xs">
                <summary class="focus-visible:ring-ring w-fit cursor-pointer rounded select-none focus-visible:ring-2 focus-visible:outline-none">{{ t('reports.sv.howCalc') }}</summary>
                <ul class="mt-1.5 list-disc space-y-1 pl-5 leading-relaxed">
                    <li>{{ t('reports.sv.def.realized') }}</li>
                    <li>{{ t('reports.sv.def.expected') }}</li>
                    <li>{{ t('reports.sv.def.total') }}</li>
                    <li>{{ t('reports.sv.def.sold') }}</li>
                </ul>
            </details>
        </div>

        <!-- loading skeleton -->
        <div v-if="loading" class="grid gap-2" role="status" :aria-label="t('reports.sv.loading')">
            <Skeleton v-for="i in 6" :key="i" class="h-12 w-full" />
        </div>

        <EmptyState v-else-if="!report.rows.length" :title="t('reports.empty')" :description="t('reports.sv.emptyHint')">
            <template #icon><PackageSearch class="size-6" aria-hidden="true" /></template>
            <Button v-if="dirty" type="button" variant="outline" class="h-11 sm:h-9" @click="reset"><RotateCcw class="size-4" aria-hidden="true" />{{ t('reports.sv.reset') }}</Button>
        </EmptyState>

        <template v-else>
            <!-- mobile: cards -->
            <div class="grid gap-3 md:hidden">
                <div class="flex items-center gap-2">
                    <label class="sr-only" for="sv-sort">{{ t('reports.sv.sortBy') }}</label>
                    <select id="sv-sort" v-model="mobileSort" class="bg-background h-11 min-w-0 flex-1 rounded-md border px-2 text-sm">
                        <option value="">{{ t('reports.sv.sortBy') }}</option>
                        <option v-for="c in cols" :key="c.key" :value="c.key">{{ label(c) }}</option>
                    </select>
                    <Button type="button" variant="outline" class="h-11 w-11 p-0" :disabled="!sortKey" :aria-label="dir === 'asc' ? t('reports.sv.ascending') : t('reports.sv.descending')" @click="dir = dir === 'asc' ? 'desc' : 'asc'">
                        <component :is="dir === 'asc' ? ArrowUp : ArrowDown" class="size-4" aria-hidden="true" />
                    </Button>
                </div>
                <ul class="grid gap-3">
                    <li v-for="(r, i) in sorted" :key="i">
                        <Card class="gap-3 py-3">
                            <CardContent class="grid gap-3 px-3">
                                <div class="flex items-start justify-between gap-3">
                                    <ProductThumb :variant="r.variant_id" :sku="r.sku" />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-medium">{{ r.name }}</p>
                                        <p v-if="r.sku" class="text-muted-foreground truncate text-xs">{{ r.sku }}</p>
                                    </div>
                                    <p v-if="totalProfitCol" class="shrink-0 text-right">
                                        <span class="text-muted-foreground block text-xs">{{ label(totalProfitCol) }}</span>
                                        <span class="text-base font-semibold tabular-nums" :class="tone(totalProfitCol, r.total_profit)">{{ fmt(r.total_profit, totalProfitCol) }}</span>
                                    </p>
                                </div>
                                <div v-if="batch" class="grid gap-1">
                                    <div class="text-muted-foreground flex justify-between text-xs tabular-nums"><span>{{ t('reports.sv.soldOf', { s: number(Number(r.sold)), p: number(Number(r.purchased)) }) }}</span><span>{{ number(Math.round(pct(r))) }}%</span></div>
                                    <div class="bg-muted h-1.5 overflow-hidden rounded-full"><div class="bg-primary h-full rounded-full" :style="{ width: pct(r) + '%' }" /></div>
                                </div>
                                <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                                    <div v-for="c in cardCols" :key="c.key" class="min-w-0">
                                        <dt class="text-muted-foreground text-xs">{{ label(c) }}</dt>
                                        <dd class="truncate tabular-nums" :class="tone(c, r[c.key])">{{ fmt(r[c.key], c) }}</dd>
                                    </div>
                                </dl>
                            </CardContent>
                        </Card>
                    </li>
                </ul>
                <Card v-if="report.totals" class="bg-muted/60 gap-2 py-3">
                    <CardContent class="px-3">
                        <p class="mb-2 text-sm font-semibold">{{ t('reports.total') }}</p>
                        <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                            <div v-for="c in totalCols" :key="c.key" class="min-w-0">
                                <dt class="text-muted-foreground text-xs">{{ label(c) }}</dt>
                                <dd class="truncate font-medium tabular-nums" :class="tone(c, report.totals![c.key])">{{ fmt(report.totals![c.key], c) }}</dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>
            </div>

            <!-- desktop: table -->
            <div class="hidden max-h-[70vh] overflow-auto rounded-xl border md:block">
                <table class="w-full min-w-max border-separate border-spacing-0 text-sm">
                    <caption class="sr-only">{{ title }}</caption>
                    <thead>
                        <tr>
                            <th v-for="(c, ci) in cols" :key="c.key" scope="col" :aria-sort="ariaSort(c)" class="bg-muted sticky top-0 border-b p-0 font-medium" :class="[numeric(c) ? 'text-right' : 'text-left', ci === 0 ? 'left-0 z-30' : 'z-20']">
                                <button type="button" class="hover:bg-accent focus-visible:ring-ring inline-flex h-9 w-full items-center gap-1 px-3 whitespace-nowrap focus-visible:ring-2 focus-visible:ring-inset focus-visible:outline-none" :class="numeric(c) ? 'justify-end' : 'justify-start'" :title="te(`reports.sv.def.${defKey(c.key)}`) ? t(`reports.sv.def.${defKey(c.key)}`) : undefined" @click="sortBy(c)">
                                    {{ label(c) }}
                                    <component :is="sortKey === c.key ? (dir === 'asc' ? ArrowUp : ArrowDown) : ChevronsUpDown" class="size-3.5 opacity-60" aria-hidden="true" />
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in sorted" :key="i" class="group">
                            <td v-for="(c, ci) in cols" :key="c.key" class="border-b px-3 py-2" :class="[
                                numeric(c) ? 'text-right tabular-nums' : '', tone(c, r[c.key]), SIGNED.includes(c.key) ? 'font-medium' : '',
                                ci === 0
                                    ? 'sticky left-0 z-10 max-w-64 font-medium group-hover:bg-muted ' + (i % 2 ? 'bg-[color-mix(in_oklab,var(--muted)_30%,var(--background))]' : 'bg-background')
                                    : 'group-hover:bg-muted/60 ' + (i % 2 ? 'bg-muted/30' : ''),
                            ]">
                                <span v-if="ci === 0" class="block truncate" :title="String(r[c.key])">{{ r[c.key] }}</span>
                                <div v-else-if="batch && c.key === 'sold'" class="grid justify-items-end gap-1">
                                    <span>{{ fmt(r.sold, c) }}</span>
                                    <span class="bg-muted block h-1 w-16 overflow-hidden rounded-full" aria-hidden="true"><span class="bg-primary block h-full rounded-full" :style="{ width: pct(r) + '%' }" /></span>
                                </div>
                                <template v-else>{{ fmt(r[c.key], c) }}</template>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="report.totals">
                        <tr class="font-semibold">
                            <td v-for="(c, ci) in cols" :key="c.key" class="bg-muted sticky bottom-0 border-t-2 px-3 py-2" :class="[numeric(c) ? 'text-right tabular-nums' : '', tone(c, report.totals[c.key]), ci === 0 ? 'left-0 z-20' : 'z-10']">{{ ci === 0 ? t('reports.total') : fmt(report.totals[c.key], c) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </template>
    </div>
</template>
