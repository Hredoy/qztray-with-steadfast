<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import { useLocale } from '@/composables/useLocale';

export interface ReportColumn { key: string; label: string; type: 'text' | 'date' | 'number' | 'money' | 'percent'; sum?: boolean }
const props = defineProps<{ columns: ReportColumn[]; rows: Record<string, any>[]; totals?: Record<string, number> | null; selectKey?: string }>();
const selected = defineModel<(number | string)[]>('selected', { default: () => [] });
const { t, te } = useI18n();
const { money, number, date } = useLocale();

const sortKey = ref<string | null>(null);
const dir = ref<'asc' | 'desc'>('desc');
const numeric = (c: ReportColumn) => ['number', 'money', 'percent'].includes(c.type);
const label = (c: ReportColumn) => (te(`reports.cols.${c.key}`) ? t(`reports.cols.${c.key}`) : c.label);

const sorted = computed(() => {
    if (!sortKey.value) return props.rows;
    const k = sortKey.value;
    const m = dir.value === 'asc' ? 1 : -1;
    return [...props.rows].sort((a, b) => {
        const x = a[k], y = b[k];
        if (typeof x === 'number' && typeof y === 'number') return (x - y) * m;
        return String(x ?? '').localeCompare(String(y ?? ''), undefined, { numeric: true }) * m;
    });
});
function sortBy(c: ReportColumn) {
    if (sortKey.value === c.key) dir.value = dir.value === 'desc' ? 'asc' : 'desc';
    else { sortKey.value = c.key; dir.value = numeric(c) ? 'desc' : 'asc'; }
}
function fmt(v: any, c: ReportColumn): string {
    if (v === null || v === undefined || v === '') return '';
    switch (c.type) {
        case 'money': return money(Number(v));
        case 'percent': return `${number(Math.round(Number(v) * 10) / 10)}%`;
        case 'number': return number(Number(v));
        case 'date': return date(String(v));
        default: return String(v);
    }
}
const idOf = (r: Record<string, any>) => r[props.selectKey as string];
const allOn = computed(() => props.rows.length > 0 && props.rows.every((r) => selected.value.includes(idOf(r))));
const toggleAll = (on: boolean) => (selected.value = on ? props.rows.map(idOf) : []);
const toggleRow = (r: Record<string, any>, on: boolean) => (selected.value = on ? [...new Set([...selected.value, idOf(r)])] : selected.value.filter((x) => x !== idOf(r)));
const ariaSort = (c: ReportColumn) => (sortKey.value === c.key ? (dir.value === 'asc' ? 'ascending' : 'descending') : 'none');
</script>

<template>
    <EmptyState v-if="!rows.length" :title="t('reports.empty')" :description="t('reports.emptyHint')" />
    <div v-else class="max-h-[70vh] overflow-auto rounded-xl border">
        <table class="w-full min-w-max text-sm">
            <thead class="bg-muted sticky top-0 z-10">
                <tr>
                    <th v-if="selectKey" scope="col" class="w-10 px-3"><input type="checkbox" class="size-5" :checked="allOn" :aria-label="t('reports.selectAll')" @change="toggleAll(($event.target as HTMLInputElement).checked)" /></th>
                    <th v-for="c in columns" :key="c.key" scope="col" :aria-sort="ariaSort(c)" class="p-0 font-medium" :class="numeric(c) ? 'text-right' : 'text-left'">
                        <button type="button" class="hover:bg-accent focus-visible:ring-ring inline-flex h-11 w-full items-center gap-1 px-3 whitespace-nowrap focus-visible:ring-2 focus-visible:outline-none sm:h-9" :class="numeric(c) ? 'justify-end' : 'justify-start'" @click="sortBy(c)">
                            {{ label(c) }}
                            <component :is="sortKey === c.key ? (dir === 'asc' ? ArrowUp : ArrowDown) : ChevronsUpDown" class="size-3.5 opacity-60" aria-hidden="true" />
                        </button>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(r, i) in sorted" :key="i" class="hover:bg-muted/40 border-t">
                    <td v-if="selectKey" class="px-3"><input type="checkbox" class="size-5" :checked="selected.includes(idOf(r))" :aria-label="String(r.name ?? '')" @change="toggleRow(r, ($event.target as HTMLInputElement).checked)" /></td>
                    <td v-for="c in columns" :key="c.key" class="px-3 py-2" :class="[numeric(c) ? 'text-right tabular-nums' : '', Number(r[c.key]) < 0 && numeric(c) ? 'text-destructive' : '']"><ProductThumb v-if="c.key === 'name' && (r.sku || r.variant_id)" :variant="r.variant_id" :sku="r.sku" :size="32" class="mr-2" />{{ fmt(r[c.key], c) }}</td>
                </tr>
            </tbody>
            <tfoot v-if="totals" class="bg-muted/60 sticky bottom-0 font-semibold">
                <tr class="border-t-2">
                    <td v-if="selectKey" />
                    <td v-for="(c, i) in columns" :key="c.key" class="px-3 py-2" :class="numeric(c) ? 'text-right tabular-nums' : ''">{{ i === 0 ? t('reports.total') : fmt(totals[c.key], c) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
