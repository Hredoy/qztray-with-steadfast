<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SegmentBadge from '@/components/app/SegmentBadge.vue';
import StatCard from '@/components/app/StatCard.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

const { t } = useI18n();
const { money, number } = useLocale();

const props = defineProps<{
    customer: any;
    segment: string;
    can?: { adjustLoyalty: boolean };
    loyalty: { enabled: boolean; points: number; tier: string | null; value: number; history: { id: number; type: string; points: number; balance_after: number; note: string | null; created_at: string }[] } | null;
    orders: any[];
    ledger: any[];
    returns: any[];
    totals: { spend: number; paid: number; due: number };
    ledgerBalance: number;
    cashAccounts: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: route('dashboard') },
    { title: t('customers.profile.title'), href: route('customers.index') },
    { title: props.customer.name, href: route('customers.show', props.customer.id) },
];

const collect = useForm({ amount: '', cash_account_id: '', method: 'cash', ref: '' });
const submitCollect = () => collect.post(route('receivables.collect', props.customer.id), { preserveScroll: true, onSuccess: () => collect.reset('amount', 'ref') });

function destroyCustomer() {
    if (confirm(t('customers.profile.confirmDelete'))) router.delete(route('customers.destroy', props.customer.id));
}

const adjust = useForm({ points: '' as number | string, note: '' });
const submitAdjust = () => adjust.post(route('loyalty.adjust', props.customer.id), { preserveScroll: true, onSuccess: () => adjust.reset() });

// The delivery-history lookup calls an outside service, so it runs on demand rather than on every page view.
const fraud = ref<any>(null);
const fraudState = ref<'idle' | 'running' | 'failed'>('idle');
async function runFraud() {
    fraudState.value = 'running';
    try {
        fraud.value = (await axios.post('/api/fraud-check', { phone: props.customer.phone })).data;
        fraudState.value = 'idle';
    } catch (e: any) {
        fraud.value = e?.response?.data ?? null;
        fraudState.value = 'failed';
    }
}
const when = (d: string | null) => (d ? formatDateTime(d) : t('customers.profile.never'));
</script>

<template>
    <Head :title="customer.name" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-4 p-4">
            <PageHeader :title="customer.name" :description="`${customer.code ?? ''} · ${customer.phone}`">
                <template #actions>
                    <SegmentBadge :segment="segment" />
                    <Button variant="outline" size="sm" as-child><a :href="route('receivables.statement.pdf', customer.id)">{{ t('customers.profile.statementPdf') }}</a></Button>
                    <Button variant="outline" size="sm" as-child><Link :href="route('customers.edit', customer.id)">{{ t('customers.profile.edit') }}</Link></Button>
                    <Button variant="outline" size="sm" class="text-destructive" @click="destroyCustomer">{{ t('customers.profile.delete') }}</Button>
                </template>
            </PageHeader>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <StatCard :label="t('customers.profile.orderCount')" :value="number(customer.orders_count)" />
                <StatCard :label="t('customers.profile.spent')" :value="money(customer.total_spent)" />
                <StatCard :label="t('customers.profile.balance')" :value="money(ledgerBalance)" />
                <StatCard :label="t('customers.profile.credit')" :value="money(customer.credit_balance ?? 0)" />
            </div>

            <Tabs default-value="overview">
                <TabsList class="flex w-full flex-wrap justify-start">
                    <TabsTrigger value="overview">{{ t('customers.profile.overview') }}</TabsTrigger>
                    <TabsTrigger value="orders">{{ t('customers.profile.orders') }} ({{ orders.length }})</TabsTrigger>
                    <TabsTrigger value="ledger">{{ t('customers.profile.ledger') }}</TabsTrigger>
                    <TabsTrigger value="returns">{{ t('customers.profile.returns') }} ({{ returns.length }})</TabsTrigger>
                    <TabsTrigger value="notes">{{ t('customers.profile.notes') }}</TabsTrigger>
                </TabsList>

                <TabsContent value="overview" class="mt-4 grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle class="text-base">{{ t('customers.profile.contact') }}</CardTitle></CardHeader>
                        <CardContent class="grid gap-2 text-sm">
                            <p><span class="text-muted-foreground">{{ t('customers.phone') }}:</span> {{ customer.phone }}</p>
                            <p v-if="customer.email"><span class="text-muted-foreground">{{ t('customers.email') }}:</span> {{ customer.email }}</p>
                            <p><span class="text-muted-foreground">{{ t('customers.type') }}:</span> {{ t(`customers.types.${customer.type}`) }}</p>
                            <p><span class="text-muted-foreground">{{ t('customers.group') }}:</span> {{ customer.group?.name ?? t('customers.noGroup') }}</p>
                            <p><span class="text-muted-foreground">{{ t('customers.profile.firstOrder') }}:</span> {{ when(customer.first_order_at) }}</p>
                            <p><span class="text-muted-foreground">{{ t('customers.profile.lastOrder') }}:</span> {{ when(customer.last_order_at) }}</p>
                            <div>
                                <p class="text-muted-foreground">{{ t('customers.profile.addresses') }}</p>
                                <p v-for="a in customer.addresses" :key="a.id">{{ a.address }}</p>
                            </div>
                            <p v-if="customer.notes" class="bg-muted rounded-lg p-2 whitespace-pre-wrap">{{ customer.notes }}</p>
                        </CardContent>
                    </Card>

                    <div class="flex flex-col gap-4">
                        <Card v-if="loyalty">
                            <CardHeader><CardTitle class="flex items-center justify-between text-base">{{ t('loyalty.customer.title') }}<span v-if="loyalty.tier" class="bg-muted rounded-full border px-2 py-0.5 text-xs font-medium">{{ loyalty.tier }}</span></CardTitle></CardHeader>
                            <CardContent class="grid gap-3 text-sm">
                                <p><span class="text-2xl font-semibold tabular-nums">{{ number(loyalty.points) }}</span> <span class="text-muted-foreground">{{ t('loyalty.customer.points') }} · {{ t('loyalty.customer.worth', { n: money(loyalty.value) }) }}</span></p>
                                <form v-if="can?.adjustLoyalty" class="grid gap-2" @submit.prevent="submitAdjust">
                                    <p class="text-muted-foreground text-xs">{{ t('loyalty.customer.adjustHint') }}</p>
                                    <div class="grid grid-cols-[6rem_1fr_auto] gap-2">
                                        <input v-model="adjust.points" type="number" step="1" required :placeholder="t('loyalty.customer.delta')" class="bg-background h-11 rounded-md border px-2 sm:h-9" />
                                        <input v-model="adjust.note" required :placeholder="t('loyalty.customer.note')" class="bg-background h-11 rounded-md border px-2 sm:h-9" />
                                        <Button type="submit" size="sm" :disabled="adjust.processing" class="h-11 sm:h-9">{{ t('loyalty.customer.apply') }}</Button>
                                    </div>
                                    <p v-for="(e, k) in adjust.errors" :key="k" class="text-destructive">{{ e }}</p>
                                </form>
                                <div>
                                    <p class="text-muted-foreground mb-1 text-xs">{{ t('loyalty.customer.history') }}</p>
                                    <p v-if="!loyalty.history.length" class="text-muted-foreground">{{ t('loyalty.customer.none') }}</p>
                                    <ul class="grid gap-1">
                                        <li v-for="h in loyalty.history" :key="h.id" class="flex justify-between gap-2">
                                            <span>{{ t(`loyalty.customer.${h.type === 'adjust' ? 'adjustType' : h.type}`) }} <span class="text-muted-foreground text-xs">{{ h.note }}</span></span>
                                            <span class="tabular-nums" :class="h.points < 0 ? 'text-destructive' : 'text-success'">{{ h.points > 0 ? '+' : '' }}{{ h.points }}</span>
                                        </li>
                                    </ul>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader><CardTitle class="text-base">{{ t('customers.profile.fraud') }}</CardTitle></CardHeader>
                            <CardContent class="grid gap-2 text-sm">
                                <p class="text-muted-foreground text-xs">{{ t('customers.profile.fraudHint') }}</p>
                                <div><Button size="sm" variant="outline" :disabled="fraudState === 'running'" @click="runFraud">{{ fraudState === 'running' ? t('customers.profile.fraudRunning') : t('customers.profile.fraudRun') }}</Button></div>
                                <p v-if="fraudState === 'failed'" class="text-destructive">{{ fraud?.reason ?? t('customers.profile.fraudFailed') }}</p>
                                <div v-else-if="fraud">
                                    <p>{{ fraud.approved ? '✅' : '⛔' }} {{ fraud.approved ? fraud.note : fraud.reason }}</p>
                                    <p v-if="fraud.customer_stats" class="text-muted-foreground text-xs">S: {{ fraud.customer_stats.success }} · C: {{ fraud.customer_stats.cancel }} · T: {{ fraud.customer_stats.total }}</p>
                                </div>
                            </CardContent>
                        </Card>

                        <form @submit.prevent="submitCollect">
                            <Card>
                                <CardHeader><CardTitle class="text-base">{{ t('receivables.collect.title') }}</CardTitle></CardHeader>
                                <CardContent class="grid gap-2 text-sm">
                                    <div class="grid grid-cols-2 gap-2">
                                        <label class="grid gap-1">{{ t('receivables.collect.amount') }}<input v-model="collect.amount" type="number" step="0.01" min="0.01" required class="bg-background h-11 rounded-md border px-2 sm:h-9" /></label>
                                        <label class="grid gap-1">{{ t('receivables.collect.account') }}
                                            <select v-model="collect.cash_account_id" required class="bg-background h-11 rounded-md border px-2 sm:h-9">
                                                <option value="" disabled />
                                                <option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                                            </select>
                                        </label>
                                        <label class="grid gap-1">{{ t('receivables.collect.method') }}
                                            <select v-model="collect.method" class="bg-background h-11 rounded-md border px-2 sm:h-9">
                                                <option v-for="m in ['cash', 'bkash', 'nagad', 'bank']" :key="m" :value="m">{{ m }}</option>
                                            </select>
                                        </label>
                                        <label class="grid gap-1">{{ t('receivables.collect.ref') }}<input v-model="collect.ref" class="bg-background h-11 rounded-md border px-2 sm:h-9" /></label>
                                    </div>
                                    <p class="text-muted-foreground text-xs">{{ t('receivables.collect.hint') }}</p>
                                    <p v-for="(e, k) in collect.errors" :key="k" class="text-destructive">{{ e }}</p>
                                    <div class="flex items-center justify-between gap-2">
                                        <Link :href="route('receivables.statement', customer.id)" class="text-sm underline">{{ t('receivables.collect.viewStatement') }}</Link>
                                        <Button type="submit" :disabled="collect.processing" class="h-11 sm:h-9">{{ t('receivables.collect.submit') }}</Button>
                                    </div>
                                </CardContent>
                            </Card>
                        </form>
                    </div>
                </TabsContent>

                <TabsContent value="orders" class="mt-4">
                    <EmptyState v-if="!orders.length" :title="t('customers.profile.noOrders')" />
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="text-muted-foreground text-left"><th class="p-2">{{ t('customers.profile.invoice') }}</th><th class="p-2">{{ t('customers.profile.date') }}</th><th class="p-2">{{ t('customers.profile.status') }}</th><th class="p-2 text-right">{{ t('customers.profile.total') }}</th><th class="p-2 text-right">{{ t('customers.profile.due') }}</th></tr></thead>
                            <tbody>
                                <tr v-for="o in orders" :key="o.id" class="border-t">
                                    <td class="p-2"><Link :href="route('invoices.show', o.id)" class="font-medium underline-offset-2 hover:underline">{{ o.invoice_id }}</Link><span v-if="o.sale_type === 'preorder'" class="bg-muted ml-2 rounded-full border px-2 text-xs">{{ t('sales.preorder.list') }}</span></td>
                                    <td class="text-muted-foreground p-2">{{ formatDateTime(o.created_at) }}</td>
                                    <td class="p-2"><StatusBadge :status="o.fulfillment_status ?? 'legacy'" /> <StatusBadge :status="o.payment_status" /></td>
                                    <td class="p-2 text-right"><MoneyText :amount="o.grand_total" /></td>
                                    <td class="p-2 text-right"><MoneyText :amount="o.due_amount" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </TabsContent>

                <TabsContent value="ledger" class="mt-4">
                    <EmptyState v-if="!ledger.length" :title="t('customers.profile.noLedger')" />
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="text-muted-foreground text-left"><th class="p-2">{{ t('customers.profile.date') }}</th><th class="p-2">{{ t('customers.profile.type') }}</th><th class="p-2">{{ t('customers.profile.note') }}</th><th class="p-2 text-right">{{ t('customers.profile.debit') }}</th><th class="p-2 text-right">{{ t('customers.profile.credit2') }}</th><th class="p-2 text-right">{{ t('customers.profile.balanceCol') }}</th></tr></thead>
                            <tbody>
                                <tr v-for="l in ledger" :key="l.id" class="border-t">
                                    <td class="text-muted-foreground p-2">{{ formatDateTime(l.created_at) }}</td><td class="p-2">{{ l.type }}</td><td class="p-2">{{ l.note }}</td>
                                    <td class="p-2 text-right"><MoneyText v-if="Number(l.debit)" :amount="l.debit" /></td>
                                    <td class="p-2 text-right"><MoneyText v-if="Number(l.credit)" :amount="l.credit" /></td>
                                    <td class="p-2 text-right font-medium"><MoneyText :amount="l.balance_after" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </TabsContent>

                <TabsContent value="returns" class="mt-4">
                    <EmptyState v-if="!returns.length" :title="t('customers.profile.noReturns')" />
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="text-muted-foreground text-left"><th class="p-2">{{ t('customers.profile.number') }}</th><th class="p-2">{{ t('customers.profile.invoice') }}</th><th class="p-2">{{ t('customers.profile.date') }}</th><th class="p-2 text-right">{{ t('customers.profile.total') }}</th><th class="p-2 text-right">{{ t('customers.profile.refund') }}</th></tr></thead>
                            <tbody>
                                <tr v-for="r in returns" :key="r.id" class="border-t">
                                    <td class="p-2 font-medium">{{ r.number }}</td>
                                    <td class="p-2"><Link v-if="r.invoice" :href="route('invoices.show', r.invoice.id)" class="underline">{{ r.invoice.number }}</Link></td>
                                    <td class="text-muted-foreground p-2">{{ r.created_at }}</td>
                                    <td class="p-2 text-right"><MoneyText :amount="r.total" /></td><td class="p-2 text-right"><MoneyText :amount="r.refund_amount" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </TabsContent>

                <TabsContent value="notes" class="mt-4">
                    <EmptyState v-if="!customer.order_notes.length" :title="t('customers.profile.noNotes')" />
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="text-muted-foreground text-left"><th class="p-2">#</th><th class="p-2"></th><th class="p-2 text-right">{{ t('customers.profile.paid') }}</th><th class="p-2 text-right">{{ t('customers.profile.due') }}</th><th class="p-2 text-right">{{ t('customers.profile.total') }}</th><th class="p-2">{{ t('customers.profile.invoice') }}</th></tr></thead>
                            <tbody>
                                <tr v-for="n in customer.order_notes" :key="n.id" class="border-t">
                                    <td class="p-2">{{ n.id }}</td><td class="p-2 whitespace-pre-wrap">{{ n.product_list }}</td>
                                    <td class="p-2 text-right"><MoneyText :amount="n.paid" /></td><td class="p-2 text-right"><MoneyText :amount="n.due" /></td><td class="p-2 text-right"><MoneyText :amount="n.total" /></td>
                                    <td class="p-2"><Link v-if="n.invoice" :href="route('invoices.show', n.invoice.id)" class="underline">{{ n.invoice.invoice_id }}</Link><span v-else>—</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </TabsContent>
            </Tabs>
        </div>
    </AppLayout>
</template>
