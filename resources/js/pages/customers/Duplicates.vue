<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; code: string | null; name: string; phone: string; orders_count: number; total_spent: string | number; last_order_at: string | null }
defineProps<{ groups: Row[][] }>();
const { t } = useI18n();

function merge(keep: Row, drop: Row) {
    if (!confirm(t('customers.duplicates.confirm', { keep: `${keep.name} (${keep.code})`, drop: `${drop.name} (${drop.code})` }))) return;
    router.post(route('customers.merge'), { keep_id: keep.id, drop_id: drop.id }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('customers.duplicates.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('customers.duplicates.title')" :description="t('customers.duplicates.description')">
                <template #actions><Button variant="outline" as-child><Link :href="route('customers.index')">{{ t('customers.duplicates.back') }}</Link></Button></template>
            </PageHeader>
            <p v-if="!groups.length" class="text-muted-foreground text-sm">{{ t('customers.duplicates.none') }}</p>
            <div v-for="(g, i) in groups" :key="i" class="rounded-xl border p-3">
                <div v-for="c in g" :key="c.id" class="flex flex-wrap items-center justify-between gap-2 border-b py-2 text-sm last:border-b-0">
                    <div>
                        <Link :href="route('customers.show', c.id)" class="font-medium underline-offset-2 hover:underline">{{ c.name }}</Link>
                        <span class="text-muted-foreground ml-2 font-mono text-xs">{{ c.code }}</span>
                        <p class="text-muted-foreground text-xs">{{ c.phone }} · {{ t('customers.duplicates.orders', { n: c.orders_count }) }} · ৳{{ Number(c.total_spent).toFixed(2) }}</p>
                    </div>
                    <div class="flex gap-2">
                        <Button v-for="other in g.filter((x) => x.id !== c.id)" :key="other.id" size="sm" variant="outline" @click="merge(c, other)">
                            {{ t('customers.duplicates.merge', { name: other.name }) }}
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
