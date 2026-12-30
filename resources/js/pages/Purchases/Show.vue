<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    purchase: {
        id: number; supplier: string | null; funder: string | null; status: string; editable: boolean; invoice_number: string | null; invoice_date: string | null;
        total_amount: number; amount_paid: number; due: number;
        items: { id: number; name: string; sku: string | null; quantity: number; unit_cost: number; set_cost: boolean; last_cost: number | null; received: number }[];
        costs: { type: string; amount: number }[];
    };
}>();
const { t } = useI18n();

const canReceive = computed(() => ['draft', 'ordered', 'partial'].includes(props.purchase.status));
// one key per page render: a double click or retry re-sends the same key and the server ignores it
const form = useForm({
    idempotency_key: crypto.randomUUID(),
    allow_over: false,
    lines: props.purchase.items.map((i) => ({ item_id: i.id, quantity: Math.max(0, i.quantity - i.received) })),
});
const error = computed(() => (form.errors as Record<string, string>).error);
function receive() {
    form.post(route('purchases.receive', props.purchase.id), {
        preserveScroll: true,
        onSuccess: () => form.defaults({ idempotency_key: crypto.randomUUID() }).reset(),
    });
}
</script>

<template>
    <Head :title="t('purchasing.purchase')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="`${t('purchasing.purchase')} #${purchase.id}`" />
            <div class="text-sm">{{ [purchase.supplier, purchase.funder, purchase.invoice_number].filter(Boolean).join(' · ') }} · {{ t(`purchasing.purchaseStatus.${purchase.status}`) }}</div>
            <table class="text-sm">
                <thead>
                    <tr>
                        <th class="p-2 text-left">{{ t('purchasing.product') }}</th><th class="p-2">{{ t('purchasing.qty') }}</th>
                        <th class="p-2">{{ t('purchasing.unitCost') }}</th><th class="p-2">{{ t('purchasing.received') }}</th>
                        <th v-if="canReceive" class="p-2">{{ t('purchasing.receiveQty') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(i, n) in purchase.items" :key="i.id" class="border-t">
                        <td class="p-2"><ProductThumb :variant="i.product_variant_id" class="mr-2" />{{ i.name }}</td><td class="p-2 text-center">{{ i.quantity }}</td>
                        <td class="p-2 text-center">{{ i.unit_cost }}</td><td class="p-2 text-center">{{ i.received }}</td>
                        <td v-if="canReceive" class="p-2">
                            <input v-model.number="form.lines[n].quantity" type="number" min="0" class="bg-background h-9 w-20 rounded-md border px-2" :aria-label="t('purchasing.receiveQty')" />
                        </td>
                    </tr>
                </tbody>
            </table>
            <div class="text-sm">{{ t('purchasing.total') }}: {{ purchase.total_amount }} · {{ t('purchasing.amountPaid') }}: {{ purchase.amount_paid }} · {{ t('purchasing.due') }}: {{ purchase.due }}</div>
            <form v-if="canReceive" class="flex flex-wrap items-center gap-3" @submit.prevent="receive">
                <label class="flex items-center gap-2 text-sm"><input v-model="form.allow_over" type="checkbox" />{{ t('purchasing.allowOver') }}</label>
                <Button type="submit" :disabled="form.processing">{{ t('purchasing.receive') }}</Button>
                <span v-if="error" class="text-destructive text-sm">{{ error }}</span>
            </form>
            <Link v-if="purchase.editable" :href="route('purchases.edit', purchase.id)" class="w-fit rounded-lg border px-4 py-2 text-sm">{{ t('purchasing.editPurchase') }}</Link>
        </div>
    </AppLayout>
</template>
