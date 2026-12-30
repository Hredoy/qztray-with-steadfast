<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import QuotationStatus from '@/components/app/QuotationStatus.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Item { variant_id: number | null; name: string; sku: string | null; qty: number; quoted_price: string | null; moq: number | null; lead_time_days: number | null; is_free_stock: boolean }
const props = defineProps<{
    quotation: { id: number; number: string; status: string; locked: boolean; supplier: { name: string } | null; valid_until: string | null; notes: string | null; items: Item[] };
    transitions: string[];
    can_accept: boolean;
    purchase_id: number | null;
    whatsapp_url: string | null;
    share_text: string;
}>();
const { t } = useI18n();
const act = (status: string) => router.post(route('purchase-quotations.status', props.quotation.id), { status }, { preserveScroll: true });
</script>

<template>
    <Head :title="quotation.number" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="quotation.number" :description="quotation.supplier?.name">
                <template #actions>
                    <QuotationStatus :status="quotation.status" />
                    <Button v-if="!quotation.locked" as-child variant="outline"><Link :href="route('purchase-quotations.edit', quotation.id)">{{ t('purchasing.edit') }}</Link></Button>
                    <Button as-child variant="outline"><a :href="route('purchase-quotations.pdf', quotation.id)">{{ t('purchasing.pdf') }}</a></Button>
                    <Button v-if="whatsapp_url" as-child variant="outline"><a :href="whatsapp_url" target="_blank" rel="noopener">{{ t('purchasing.whatsapp') }}</a></Button>
                </template>
            </PageHeader>
            <p v-if="quotation.locked" class="text-muted-foreground text-sm">{{ t('purchasing.locked') }}</p>
            <p v-if="!whatsapp_url" class="text-muted-foreground text-xs">{{ t('purchasing.noPhone') }}</p>
            <Button v-if="purchase_id" as-child variant="outline" class="w-fit"><Link :href="route('purchases.show', purchase_id)">{{ t('purchasing.viewPurchase') }}</Link></Button>
            <div v-if="transitions.length || can_accept" class="flex flex-wrap gap-2">
                <Button v-if="can_accept" size="sm" @click="router.post(route('purchase-quotations.accept', quotation.id))">{{ t('purchasing.accept') }}</Button>
                <Button v-for="s in transitions" :key="s" size="sm" :variant="s === 'rejected' ? 'destructive' : 'default'" @click="act(s)">{{ t(`purchasing.action.${s}`) }}</Button>
            </div>
            <dl class="grid gap-1 text-sm">
                <div><dt class="text-muted-foreground inline">{{ t('purchasing.validUntil') }}: </dt><dd class="inline">{{ quotation.valid_until ?? '—' }}</dd></div>
                <div v-if="quotation.notes"><dt class="text-muted-foreground inline">{{ t('purchasing.notes') }}: </dt><dd class="inline">{{ quotation.notes }}</dd></div>
            </dl>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('purchasing.product') }}</th><th class="p-2">{{ t('purchasing.qty') }}</th><th class="p-2">{{ t('purchasing.moq') }}</th>
                        <th class="p-2">{{ t('purchasing.leadTime') }}</th><th class="p-2">{{ t('purchasing.quotedPrice') }}</th><th class="p-2">{{ t('purchasing.freeStock') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="(i, n) in quotation.items" :key="n" class="border-t">
                            <td class="p-2"><ProductThumb :variant="i.variant_id" :sku="i.sku" class="mr-2" />{{ i.name }} <span v-if="!i.variant_id" class="bg-info/15 rounded px-1 text-xs">{{ t('purchasing.newProductTag') }}</span> <span class="text-muted-foreground text-xs">{{ i.sku }}</span></td>
                            <td class="p-2">{{ i.qty }}</td><td class="p-2">{{ i.moq ?? '—' }}</td><td class="p-2">{{ i.lead_time_days ?? '—' }}</td>
                            <td class="p-2">{{ i.quoted_price ?? '—' }}</td><td class="p-2">{{ i.is_free_stock ? '✓' : '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
