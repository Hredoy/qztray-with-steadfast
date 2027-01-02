<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import BalanceProof from './BalanceProof.vue';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    order: {
        id: number;
        number: string;
        status: string;
        type: string;
        deposit: number | null;
        hold_expired: boolean;
        name: string;
        phone: string;
        address: string;
        thana: string;
        district: string;
        payment_method: string;
        invoice_id: number | null;
        reject_reason: string | null;
        subtotal: number;
        discount_total: number;
        tax_total: number;
        delivery_charge: number;
        total: number;
        items: { name: string; qty: number; unit_price: string; line_total: string }[];
        proofs: { id: number; status: string; method: string; claimed: number; verified: number | null; url: string; trx_id: string | null; sender: string | null; duplicates: string[] }[];
    };
    cashAccounts: { id: number; name: string }[];
    invoice: { due: number; booked: boolean } | null;
}>();
const { t } = useI18n();

const cod = props.order.payment_method === 'cod';
const approve = useForm({ amount: cod ? '' : String(props.order.deposit ?? props.order.total), cash_account_id: '' as number | '' });
const reject = useForm({ reason: '' });
const due = computed(() => Math.round((props.order.total - Number(approve.amount || 0)) * 100) / 100);
const errors = computed(() => ({ ...approve.errors, ...reject.errors }) as Record<string, string>);

const submitApprove = () => {
    if (confirm(t(props.order.type === 'preorder' ? 'shop.webOrders.approvePreorderConfirm' : 'shop.webOrders.approveConfirm', { number: props.order.number }))) approve.post(`/web-orders/${props.order.id}/approve`, { preserveScroll: true });
};
</script>

<template>
    <Head :title="order.number" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="order.number" :description="[t(`shop.webOrders.status.${order.status}`), order.type === 'preorder' ? t('shop.state.preorder') : ''].filter(Boolean).join(' · ')">
                <template v-if="order.invoice_id" #actions>
                    <Link :href="`/invoices/${order.invoice_id}`" class="rounded-lg border px-3 py-2 text-sm">{{ t('shop.webOrders.invoice') }}</Link>
                </template>
            </PageHeader>
            <p v-if="order.hold_expired" role="alert" class="text-destructive text-sm">{{ t('shop.webOrders.holdExpired') }}</p>
            <p v-if="order.reject_reason" class="text-destructive text-sm">{{ order.reject_reason }}</p>
            <p v-for="(message, key) in errors" :key="key" role="alert" class="text-destructive text-sm">{{ message }}</p>

            <div class="grid gap-4 md:grid-cols-2">
                <FormSection :title="t('shop.webOrders.customer')">
                    <p class="text-sm">
                        {{ order.name }}<br />
                        <a :href="`tel:${order.phone}`" class="underline">{{ order.phone }}</a><br />
                        {{ [order.address, order.thana, order.district].filter(Boolean).join(', ') }}
                    </p>
                    <ul class="divide-y text-sm">
                        <li v-for="(i, n) in order.items" :key="n" class="flex justify-between gap-2 py-2">
                            <span class="flex min-w-0 items-center gap-2"><ProductThumb :variant="i.product_variant_id" :size="48" />{{ i.name }} × {{ i.qty }}</span><span>৳{{ Number(i.line_total) }}</span>
                        </li>
                        <li v-if="order.discount_total" class="flex justify-between py-2"><span>{{ t('shop.checkout.discount') }}</span><span>−৳{{ order.discount_total }}</span></li>
                        <li v-if="order.tax_total" class="flex justify-between py-2"><span>{{ t('shop.checkout.tax') }}</span><span>৳{{ order.tax_total }}</span></li>
                        <li class="flex justify-between py-2"><span>{{ t('shop.checkout.delivery') }}</span><span>৳{{ order.delivery_charge }}</span></li>
                        <li class="flex justify-between py-2 font-semibold"><span>{{ t('shop.checkout.total') }}</span><span>৳{{ order.total }}</span></li>
                    </ul>
                </FormSection>

                <FormSection :title="t('shop.webOrders.payment')">
                    <p class="text-sm font-medium">{{ t(`shop.checkout.methods.${order.payment_method}`) }}</p>
                    <p v-if="order.deposit" class="text-sm">{{ t('shop.webOrders.minDeposit', { amount: order.deposit }) }}</p>
                    <div v-for="p in order.proofs" :key="p.url" class="space-y-2 text-sm">
                        <p v-if="p.duplicates.length" role="alert" class="border-destructive text-destructive rounded-lg border p-2">
                            {{ t('shop.webOrders.duplicate', { list: p.duplicates.join(', ') }) }}
                        </p>
                        <p class="font-medium">{{ t(`shop.checkout.methods.${p.method}`) }} · ৳{{ p.verified ?? p.claimed }} · {{ t(`shop.webOrders.status.${p.status}`) }}</p>
                        <p v-if="p.trx_id">{{ t('shop.webOrders.trx') }}: <span class="font-mono">{{ p.trx_id }}</span></p>
                        <p v-if="p.sender">{{ t('shop.webOrders.sender') }}: {{ p.sender }}</p>
                        <a :href="p.url" target="_blank" rel="noopener"><img :src="p.url" :alt="t('shop.webOrders.proof')" class="max-h-96 w-full rounded-lg border object-contain" /></a>
                        <BalanceProof v-if="order.status === 'approved' && p.status === 'pending' && invoice" :order-id="order.id" :proof-id="p.id" :claimed="p.claimed" :due="invoice.due" :booked="invoice.booked" :cash-accounts="cashAccounts" />
                    </div>
                </FormSection>
            </div>

            <template v-if="order.status === 'pending'">
                <form @submit.prevent="submitApprove">
                    <FormSection :title="t('shop.webOrders.approve')">
                        <label class="block text-sm">
                            {{ t('shop.webOrders.received') }}
                            <Input v-model="approve.amount" type="number" min="0" step="0.01" :required="!cod" />
                        </label>
                        <label class="block text-sm">
                            {{ t('shop.webOrders.account') }}
                            <select v-model="approve.cash_account_id" :required="Number(approve.amount) > 0" class="bg-background h-9 w-full rounded-lg border px-2">
                                <option value="">{{ t('shop.webOrders.chooseAccount') }}</option>
                                <option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                            </select>
                        </label>
                        <p v-if="due > 0" class="text-muted-foreground text-sm">{{ t('shop.webOrders.due', { amount: due }) }}</p>
                        <div><Button type="submit" :disabled="approve.processing" class="h-11 sm:h-9">{{ t('shop.webOrders.approve') }}</Button></div>
                    </FormSection>
                </form>
                <form @submit.prevent="reject.post(`/web-orders/${order.id}/reject`, { preserveScroll: true })">
                    <FormSection :title="t('shop.webOrders.reject')">
                        <label class="block text-sm">
                            {{ t('shop.webOrders.reason') }}
                            <Input v-model="reject.reason" maxlength="255" required />
                        </label>
                        <div><Button type="submit" variant="destructive" :disabled="reject.processing" class="h-11 sm:h-9">{{ t('shop.webOrders.reject') }}</Button></div>
                    </FormSection>
                </form>
            </template>
        </div>
    </AppLayout>
</template>
