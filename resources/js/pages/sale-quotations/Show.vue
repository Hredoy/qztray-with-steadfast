<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Item { product_variant_id: number | null; name: string; sku: string | null; qty: number; unit_price: string; discount: string; discount_type: string; line_total: string }
const props = defineProps<{
    quotation: {
        id: number; number: string; status: string; locked: boolean; name: string; phone: string; address: string; valid_until: string | null; notes: string | null;
        converted_invoice_id: number | null; subtotal: string; discount_total: string; tax_total: string; delivery_charge: string; grand_total: string; items: Item[];
    };
    transitions: string[];
    can_convert: boolean;
    whatsapp_url: string | null;
}>();
const { t } = useI18n();
const act = (status: string) => router.post(route('sale-quotations.status', props.quotation.id), { status }, { preserveScroll: true });
const hasFree = props.quotation.items.some((i) => !i.product_variant_id);
</script>

<template>
    <Head :title="quotation.number" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="quotation.number" :description="`${quotation.name} · ${quotation.phone}`">
                <template #actions>
                    <span class="bg-muted rounded-full px-2 py-0.5 text-xs font-medium">{{ t(`saleQuotations.status.${quotation.status}`) }}</span>
                    <Button v-if="!quotation.locked" as-child variant="outline"><Link :href="route('sale-quotations.edit', quotation.id)">{{ t('saleQuotations.edit') }}</Link></Button>
                    <Button as-child variant="outline"><a :href="route('sale-quotations.pdf', quotation.id)">{{ t('saleQuotations.pdf') }}</a></Button>
                    <Button v-if="whatsapp_url" as-child variant="outline"><a :href="whatsapp_url" target="_blank" rel="noopener">{{ t('saleQuotations.whatsapp') }}</a></Button>
                </template>
            </PageHeader>
            <p v-if="quotation.locked" class="text-muted-foreground text-sm">{{ t('saleQuotations.locked') }}</p>
            <p v-if="!whatsapp_url" class="text-muted-foreground text-xs">{{ t('saleQuotations.noPhone') }}</p>
            <Button v-if="quotation.converted_invoice_id" as-child variant="outline" class="w-fit"><Link :href="route('invoices.show', quotation.converted_invoice_id)">{{ t('saleQuotations.viewInvoice') }}</Link></Button>
            <div v-if="transitions.length || can_convert" class="flex flex-wrap gap-2">
                <Button v-if="can_convert" size="sm" :disabled="hasFree" @click="router.post(route('sale-quotations.convert', quotation.id))">{{ t('saleQuotations.convert') }}</Button>
                <Button v-for="s in transitions" :key="s" size="sm" :variant="s === 'rejected' ? 'destructive' : 'outline'" @click="act(s)">{{ t(`saleQuotations.action.${s}`) }}</Button>
            </div>
            <p v-if="hasFree && can_convert" class="text-xs text-amber-600">{{ t('saleQuotations.freeText') }}</p>
            <dl class="grid gap-1 text-sm">
                <div><dt class="text-muted-foreground inline">{{ t('saleQuotations.address') }}: </dt><dd class="inline">{{ quotation.address }}</dd></div>
                <div><dt class="text-muted-foreground inline">{{ t('saleQuotations.validUntil') }}: </dt><dd class="inline">{{ quotation.valid_until ?? '—' }}</dd></div>
                <div v-if="quotation.notes"><dt class="text-muted-foreground inline">{{ t('saleQuotations.notes') }}: </dt><dd class="inline">{{ quotation.notes }}</dd></div>
            </dl>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2">{{ t('saleQuotations.items') }}</th><th class="p-2">{{ t('saleQuotations.qty') }}</th><th class="p-2">{{ t('saleQuotations.price') }}</th>
                        <th class="p-2">{{ t('saleQuotations.discount') }}</th><th class="p-2">{{ t('saleQuotations.lineTotal') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="(i, n) in quotation.items" :key="n" class="border-t">
                            <td class="p-2 whitespace-pre-line"><ProductThumb :variant="i.product_variant_id" :sku="i.sku" class="mr-2" />{{ i.name }} <span class="text-muted-foreground text-xs">{{ i.sku }}</span></td>
                            <td class="p-2">{{ i.qty }}</td><td class="p-2">{{ i.unit_price }}</td>
                            <td class="p-2">{{ i.discount }}{{ i.discount_type === 'percent' ? '%' : '' }}</td><td class="p-2">{{ i.line_total }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <dl class="ml-auto grid grid-cols-2 gap-x-6 gap-y-1 text-sm">
                <dt>{{ t('saleQuotations.subtotal') }}</dt><dd class="text-right">৳{{ quotation.subtotal }}</dd>
                <dt>{{ t('saleQuotations.discountTotal') }}</dt><dd class="text-right">-৳{{ quotation.discount_total }}</dd>
                <dt>{{ t('saleQuotations.taxTotal') }}</dt><dd class="text-right">৳{{ quotation.tax_total }}</dd>
                <dt>{{ t('saleQuotations.deliveryCharge') }}</dt><dd class="text-right">৳{{ quotation.delivery_charge }}</dd>
                <dt class="font-semibold">{{ t('saleQuotations.grandTotal') }}</dt><dd class="text-right font-semibold">৳{{ quotation.grand_total }}</dd>
            </dl>
        </div>
    </AppLayout>
</template>
