<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; number: string; status: string; name: string; phone: string; valid_until: string | null; items_count: number; grand_total: string }
const props = defineProps<{
    quotations: { data: Row[] };
    filters: { status?: string | null; q?: string };
    statuses: string[];
}>();
const { t } = useI18n();
const q = ref(props.filters.q ?? '');
const go = (status: string | null | undefined, search = q.value) =>
    router.get(route('sale-quotations.index'), { ...(status ? { status } : {}), ...(search ? { q: search } : {}) }, { preserveState: true });
</script>

<template>
    <Head :title="t('saleQuotations.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('saleQuotations.title')" :description="t('saleQuotations.description')">
                <template #actions><Button as-child><Link :href="route('sale-quotations.create')">{{ t('saleQuotations.new') }}</Link></Button></template>
            </PageHeader>
            <input v-model="q" type="search" class="bg-background h-9 max-w-sm rounded-md border px-2 text-sm" :placeholder="t('saleQuotations.search')" :aria-label="t('saleQuotations.search')" @keyup.enter="go(filters.status)" />
            <div class="flex flex-wrap gap-2" role="group">
                <Button size="sm" :variant="!filters.status ? 'default' : 'outline'" @click="go('')">{{ t('saleQuotations.open') }}</Button>
                <Button size="sm" :variant="filters.status === 'all' ? 'default' : 'outline'" @click="go('all')">{{ t('saleQuotations.all') }}</Button>
                <Button v-for="s in statuses" :key="s" size="sm" :variant="filters.status === s ? 'default' : 'outline'" @click="go(s)">{{ t(`saleQuotations.status.${s}`) }}</Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('saleQuotations.number') }}</th><th class="p-2">{{ t('saleQuotations.customer') }}</th>
                        <th class="p-2">{{ t('saleQuotations.items') }}</th><th class="p-2">{{ t('saleQuotations.grandTotal') }}</th>
                        <th class="p-2">{{ t('saleQuotations.validUntil') }}</th><th class="p-2"></th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in quotations.data" :key="r.id" class="border-t">
                            <td class="p-2"><Link :href="route('sale-quotations.show', r.id)" class="font-medium underline">{{ r.number }}</Link> <span class="bg-muted rounded-full px-2 py-0.5 text-xs">{{ t(`saleQuotations.status.${r.status}`) }}</span></td>
                            <td class="p-2">{{ r.name }} <span class="text-muted-foreground text-xs">{{ r.phone }}</span></td>
                            <td class="p-2">{{ t('saleQuotations.itemCount', { n: r.items_count }) }}</td>
                            <td class="p-2">৳{{ r.grand_total }}</td>
                            <td class="p-2">{{ r.valid_until ?? '—' }}</td>
                            <td class="p-2 text-right"><Link :href="route('sale-quotations.show', r.id)">{{ t('saleQuotations.view') }}</Link></td>
                        </tr>
                        <tr v-if="!quotations.data.length"><td colspan="6" class="text-muted-foreground p-4 text-center">{{ t('saleQuotations.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
