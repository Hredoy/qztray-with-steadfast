<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; name: string; phone: string | null; limit: number; due: number; current: number; d30: number; d60: number; d90: number }
const props = defineProps<{ rows: Row[]; totals: Record<string, number>; filters: { q: string } }>();
const { t } = useI18n();
const q = ref(props.filters.q);
const money = (v: number) => Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const search = () => router.get(route('receivables.index'), q.value ? { q: q.value } : {}, { preserveState: true });
const cols = ['current', 'd30', 'd60', 'd90'] as const;
</script>

<template>
    <Head :title="t('receivables.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('receivables.title')" :description="t('receivables.description')" />
            <input v-model="q" type="search" class="w-full max-w-sm rounded-lg border p-2 text-sm" :placeholder="t('receivables.search')" @keyup.enter="search" />
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left">
                            <th class="p-2">{{ t('receivables.customer') }}</th>
                            <th class="p-2 text-right">{{ t('receivables.limit') }}</th>
                            <th v-for="c in cols" :key="c" class="p-2 text-right">{{ t(`receivables.${c}`) }}</th>
                            <th class="p-2 text-right">{{ t('receivables.due') }}</th>
                            <th class="p-2" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.id" class="border-t">
                            <td class="p-2"><Link :href="route('customers.show', r.id)" class="underline">{{ r.name }}</Link><div class="text-muted-foreground text-xs">{{ r.phone }}</div></td>
                            <td class="p-2 text-right">{{ r.limit ? money(r.limit) : '—' }}</td>
                            <td v-for="c in cols" :key="c" class="p-2 text-right">{{ r[c] ? money(r[c]) : '' }}</td>
                            <td class="p-2 text-right font-medium">{{ money(r.due) }}</td>
                            <td class="p-2"><Link :href="route('receivables.statement', r.id)" class="underline">{{ t('receivables.statement') }}</Link></td>
                        </tr>
                        <tr v-if="!rows.length"><td colspan="8" class="text-muted-foreground p-4 text-center">{{ t('receivables.empty') }}</td></tr>
                        <tr v-else class="border-t font-semibold">
                            <td class="p-2" colspan="2">{{ t('receivables.total') }}</td>
                            <td v-for="c in cols" :key="c" class="p-2 text-right">{{ money(totals[c]) }}</td>
                            <td class="p-2 text-right">{{ money(totals.due) }}</td><td />
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
