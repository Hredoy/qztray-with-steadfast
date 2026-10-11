<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; amount: number; at: string | null; invoice: { id: number; number: string } | null; customer: string | null }
defineProps<{
    promotion: { id: number; name: string; code: string | null; status: string; redemptions_count: number; usage_limit: number | null };
    redemptions: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    total_discount: number;
}>();
const { t } = useI18n();
const money = (n: number) => '৳' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head :title="promotion.name" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="promotion.name" :description="t('promotions.redemptionsDescription', { n: promotion.redemptions_count, total: money(total_discount) })">
                <template #actions>
                    <Button variant="outline" as-child><Link :href="route('promotions.index')">{{ t('promotions.back') }}</Link></Button>
                    <Button as-child><Link :href="route('promotions.edit', promotion.id)">{{ t('promotions.edit') }}</Link></Button>
                </template>
            </PageHeader>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('promotions.when') }}</th><th class="p-2">{{ t('promotions.invoice') }}</th>
                        <th class="p-2">{{ t('promotions.customer') }}</th><th class="p-2 text-right">{{ t('promotions.discount') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in redemptions.data" :key="r.id" class="border-t">
                            <td class="p-2">{{ r.at }}</td>
                            <td class="p-2"><Link v-if="r.invoice" :href="route('invoices.show', r.invoice.id)" class="underline">{{ r.invoice.number }}</Link><span v-else>—</span></td>
                            <td class="p-2">{{ r.customer ?? '—' }}</td>
                            <td class="p-2 text-right">{{ money(r.amount) }}</td>
                        </tr>
                        <tr v-if="!redemptions.data.length"><td colspan="4" class="text-muted-foreground p-4 text-center">{{ t('promotions.noRedemptions') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
