<script setup lang="ts" generic="T">
import { router } from '@inertiajs/vue3';
import { FlexRender, getCoreRowModel, useVueTable, type ColumnDef } from '@tanstack/vue-table';
import { ArrowDown, ArrowUp, ChevronsUpDown, Rows3 } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DataTableFooter from './DataTableFooter.vue';
import EmptyState from './EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

const props = defineProps<{
    columns: ColumnDef<T, any>[]; rows: T[]; loading?: boolean;
    sort?: string; dir?: 'asc' | 'desc'; page?: number; perPage?: number; total?: number;
}>();
const emit = defineEmits<{ 'update:sort': [sort: string, dir: 'asc' | 'desc']; 'update:page': [page: number] }>();
const { t } = useI18n();
const density = ref<'comfortable' | 'compact'>('comfortable');
const table = useVueTable({
    get data() { return props.rows; }, get columns() { return props.columns; },
    getCoreRowModel: getCoreRowModel(), manualSorting: true, manualPagination: true,
});

function visit(patch: Record<string, string | number>) {
    const q = Object.fromEntries(new URLSearchParams(location.search));
    router.get(location.pathname, { ...q, ...patch }, { preserveState: true, preserveScroll: true, replace: true });
}
function setSort(id: string) {
    const d = props.sort === id && props.dir === 'asc' ? 'desc' : 'asc';
    emit('update:sort', id, d);
    visit({ sort: id, dir: d, page: 1 });
}
const rowKey = (r: T, i: number) => (r as { id?: string | number }).id ?? i;
function setPage(p: number) { emit('update:page', p); visit({ page: p }); }
function toggleDensity() {
    density.value = density.value === 'compact' ? 'comfortable' : 'compact';
    document.documentElement.dataset.density = density.value;
}
</script>
<template>
    <div class="flex flex-col gap-3">
        <div class="flex justify-end">
            <Button variant="ghost" size="sm" class="focus-visible:ring-primary/70 hidden md:inline-flex" :aria-label="t('ui.table.density')" @click="toggleDensity"><Rows3 />{{ t(`ui.table.${density}`) }}</Button>
        </div>
        <div v-if="loading" class="grid gap-2" role="status" :aria-label="t('ui.table.loading')">
            <Skeleton v-for="i in 5" :key="i" class="h-10 w-full" />
        </div>
        <EmptyState v-else-if="!rows.length" class="rounded-lg border" />
        <template v-else>
            <div v-if="$slots['mobile-card']" class="grid gap-2 md:hidden">
                <div v-for="(r, i) in rows" :key="rowKey(r, i)" class="bg-card rounded-lg border p-3"><slot name="mobile-card" :row="r" /></div>
            </div>
            <div class="rounded-lg border" :class="$slots['mobile-card'] ? 'hidden md:block' : ''">
                <Table>
                    <TableHeader>
                        <TableRow v-for="hg in table.getHeaderGroups()" :key="hg.id">
                            <TableHead v-for="h in hg.headers" :key="h.id" :class="density === 'compact' ? 'h-8' : 'h-10'"
                                :aria-sort="sort === h.column.id ? (dir === 'asc' ? 'ascending' : 'descending') : undefined">
                                <button v-if="h.column.columnDef.enableSorting" type="button" class="focus-visible:ring-primary/70 -mx-1 inline-flex min-h-11 items-center gap-1 rounded px-1 outline-none focus-visible:ring-[3px] md:min-h-0" @click="setSort(h.column.id)">
                                    <FlexRender :render="h.column.columnDef.header" :props="h.getContext()" />
                                    <component :is="sort === h.column.id ? (dir === 'asc' ? ArrowUp : ArrowDown) : ChevronsUpDown" class="size-3.5" aria-hidden="true" />
                                    <span class="sr-only">{{ t(`ui.table.sorted.${sort === h.column.id ? dir : 'none'}`) }}</span>
                                </button>
                                <FlexRender v-else-if="!h.isPlaceholder" :render="h.column.columnDef.header" :props="h.getContext()" />
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in table.getRowModel().rows" :key="row.id" :class="density === 'compact' ? 'h-8' : 'h-10'">
                            <TableCell v-for="c in row.getVisibleCells()" :key="c.id" class="py-1"><FlexRender :render="c.column.columnDef.cell" :props="c.getContext()" /></TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </template>
        <DataTableFooter v-if="total && perPage" :page="page ?? 1" :per-page="perPage" :total="total" @update:page="setPage" />
    </div>
</template>
