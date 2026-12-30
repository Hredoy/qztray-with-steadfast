<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Change { id: number; old_price: string | null; new_price: string; source: string; created_at: string; list: string; user: string | null; variant_id: number; sku: string | null; variant_name: string | null; product: string }
const props = defineProps<{
    changes: { data: Change[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: Record<string, string | undefined>;
    lists: { id: number; name: string }[];
    variants: { id: number; sku: string | null; variant_name: string | null; product: string }[];
}>();
const { t } = useI18n();
const f = reactive({ variant: props.filters.variant ?? '', list: props.filters.list ?? '', source: props.filters.source ?? '', from: props.filters.from ?? '', to: props.filters.to ?? '' });
const apply = () => router.get(route('prices.history'), Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true });
const sel = 'bg-background h-9 rounded-md border px-2 text-sm';
</script>

<template>
    <Head :title="t('prices.hist.history')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('prices.hist.history')" :description="t('prices.hist.historyDesc')">
                <template #actions><Button as="a" variant="outline" :href="route('prices.index')">{{ t('prices.title') }}</Button></template>
            </PageHeader>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="apply">
                <select v-model="f.variant" :class="sel" :aria-label="t('prices.variant')">
                    <option value="">{{ t('prices.hist.allVariants') }}</option>
                    <option v-for="v in variants" :key="v.id" :value="String(v.id)">{{ v.product }} {{ v.variant_name }} {{ v.sku }}</option>
                </select>
                <select v-model="f.list" :class="sel" :aria-label="t('prices.hist.list')">
                    <option value="">{{ t('prices.hist.allLists') }}</option>
                    <option v-for="l in lists" :key="l.id" :value="String(l.id)">{{ l.name }}</option>
                </select>
                <select v-model="f.source" :class="sel" :aria-label="t('prices.hist.source')">
                    <option value="">{{ t('prices.hist.allSources') }}</option>
                    <option v-for="s in ['manual', 'copy', 'import']" :key="s" :value="s">{{ t(`prices.hist.sources.${s}`) }}</option>
                </select>
                <input v-model="f.from" type="date" :class="sel" :aria-label="t('prices.hist.fromDate')" />
                <input v-model="f.to" type="date" :class="sel" :aria-label="t('prices.hist.toDate')" />
                <Button type="submit">{{ t('prices.hist.filter') }}</Button>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('prices.hist.date') }}</th><th class="p-2">{{ t('prices.variant') }}</th><th class="p-2">{{ t('prices.hist.list') }}</th>
                        <th class="p-2">{{ t('prices.hist.old') }}</th><th class="p-2">{{ t('prices.hist.new') }}</th><th class="p-2">{{ t('prices.hist.source') }}</th><th class="p-2">{{ t('prices.hist.user') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="c in changes.data" :key="c.id" class="border-t">
                            <td class="p-2">{{ c.created_at }}</td>
                            <td class="p-2"><ProductThumb :variant="c.variant_id" :sku="c.sku" :size="32" class="mr-2" />{{ c.product }} {{ c.variant_name }} <span class="text-muted-foreground text-xs">{{ c.sku }}</span></td>
                            <td class="p-2">{{ c.list }}</td>
                            <td class="p-2">{{ c.old_price ?? '—' }}</td>
                            <td class="p-2">{{ c.new_price }}</td>
                            <td class="p-2">{{ t(`prices.hist.sources.${c.source}`) }}</td>
                            <td class="p-2">{{ c.user ?? t('prices.hist.system') }}</td>
                        </tr>
                        <tr v-if="!changes.data.length"><td colspan="7" class="text-muted-foreground p-4 text-center">{{ t('prices.hist.none') }}</td></tr>
                    </tbody>
                </table>
            </div>
            <nav class="flex flex-wrap gap-1">
                <template v-for="(l, i) in changes.links" :key="i">
                    <Link v-if="l.url" :href="l.url" class="rounded border px-2 py-1 text-sm" :class="{ 'bg-muted': l.active }" v-html="l.label" />
                </template>
            </nav>
        </div>
    </AppLayout>
</template>
