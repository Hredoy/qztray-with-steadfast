<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, Banknote, Boxes, ClipboardList, FileWarning, PackageX, Receipt, Truck, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatCard from '@/components/app/StatCard.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import PreorderCard, { type PreorderSummary } from '@/components/PreorderCard.vue';
import SalesGrowthChart from '@/components/SalesGrowthChart.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

interface RecentInvoice { id: number; invoice_id: string | null; name: string | null; phone: string | null; total: number | string; cod: number | string; courier: string | null; delivery_status: string | null; created_at: string }
interface RecentBooking extends RecentInvoice { delivery_status_checked_at: string | null }
interface StatusBreakdownRow { delivery_status: string; count: number }

interface Delta { [k: string]: number | null }
interface Summary {
    period: string; from: string; to: string; previous: { from: string; to: string };
    sales: { revenue: number; orders: number; average: number; discounts: number; returns: number; delta: Delta };
    customers: { new: number; delta: number | null };
    purchases: { total: number; count: number; delta: number | null };
    series: { date: string; revenue: number; orders: number }[];
    profit?: { gross: number; expenses: number; net: number; margin: number; delta: Delta };
    cash?: { in: number; out: number; net: number; delta: Delta };
}
const props = defineProps<{
    widgets: string[];
    period: string;
    summary: Summary | null;
    preorder?: PreorderSummary | null;
    business: {
        totalCustomers: number; totalInvoices: number; totalRevenue: number; todayInvoices: number; todayRevenue: number; monthRevenue: number; totalProducts: number; totalStock: number;
        lowStockCount: number; outOfStockCount: number; orderNotesTotal: number; orderNotesWithDueCount: number; orderNotesDue: number; orderNotesPaid: number;
        pendingImports: number; confirmedImports: number; recentInvoices: RecentInvoice[];
    };
    courier: {
        notBooked: number; byCourier: { steadfast: number; pathao: number; carrybee: number }; delivered: number; cancelled: number; inTransit: number;
        codPendingDelivery: number; codCollected: number; statusBreakdown: StatusBreakdownRow[]; recentBookings: RecentBooking[];
    };
    salesGrowth: null | {
        granularity: 'monthly' | 'daily'; start: string; end: string; series: { period: string; label: string; total: number; orders: number; purchases: number }[];
        totalSales: number; totalOrders: number; totalPurchases: number; totalProfit: number;
    };
    money: null | {
        periodStart: string; periodEnd: string; revenue: number; expenses: number; netProfit: number; inventoryValuation: number;
        payablesAging: { '0_30': number; '31_60': number; '60_plus': number; total: number };
        productMargins: { product: string | null; variant: string | null; sale_price: number; cost_price: number; margin: number }[];
        cashAccountsBalance: number; owed_to_investors: number; free_cash: number; cashFlow: { period: string; cash_in: number; cash_out: number }[];
    };
}>();

const { t } = useI18n();
const { money: formatMoney, number } = useLocale();
const breadcrumbs: BreadcrumbItem[] = [{ title: t('dashboard.title'), href: dashboard().url }];
const courierLabel = (c: string | null) => (c ? c.charAt(0).toUpperCase() + c.slice(1) : '—');
const status = (s: string | null) => (s ? s.replace(/_/g, ' ') : t('dashboard.notBooked'));

// "Needs attention": the things that wait on a person. Zero-count tiles stay quiet so the real work stands out.
const attention = computed(() => [
    { key: 'unbooked', icon: Truck, n: props.courier.notBooked, href: route('invoices.index', { courier: 'none' }) },
    { key: 'ready', icon: Boxes, n: props.preorder?.ready_to_ship ?? 0, href: route('invoices.index', { sale_type: 'preorder', fulfillment: 'ready' }) },
    { key: 'outOfStock', icon: PackageX, n: props.business.outOfStockCount, href: route('reports.show', 'inventory.low_stock') },
    { key: 'lowStock', icon: AlertTriangle, n: Math.max(0, props.business.lowStockCount - props.business.outOfStockCount), href: route('reports.show', 'inventory.low_stock') },
    { key: 'notesDue', icon: FileWarning, n: props.business.orderNotesWithDueCount, href: route('order-notes.index') },
    { key: 'pendingPurchases', icon: ClipboardList, n: props.business.pendingImports, href: route('purchase-imports.index') },
]);
const can = (w: string) => props.widgets.includes(w);
const PERIODS = ['today', '7d', '30d', 'month', 'last_month'] as const;
const setPeriod = (p: string) => router.get(route('dashboard'), p === 'month' ? {} : { period: p }, { preserveScroll: true, preserveState: true, replace: true, only: ['summary', 'period'] });
const delta = (d: number | null | undefined) => (d === null || d === undefined ? undefined : d);
const hasAttention = computed(() => attention.value.some((a) => a.n > 0));
</script>

<template>
    <Head :title="t('dashboard.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4">
            <PageHeader :title="t('dashboard.title')" :description="t('dashboard.subtitle')">
                <template #actions>
                    <Button variant="outline" size="sm" as-child><Link :href="route('reports.index')">{{ t('dashboard.reports') }}</Link></Button>
                    <Button size="sm" as-child><Link :href="route('invoices.create')">{{ t('dashboard.newSale') }}</Link></Button>
                </template>
            </PageHeader>

            <!-- Needs attention -->
            <section :aria-label="t('dashboard.attention.title')">
                <h2 class="text-muted-foreground mb-2 text-sm font-semibold tracking-wide uppercase">{{ t('dashboard.attention.title') }}</h2>
                <p v-if="!hasAttention" class="bg-success/10 text-success rounded-xl border px-4 py-3 text-sm font-medium">{{ t('dashboard.attention.allClear') }}</p>
                <div v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <template v-for="a in attention" :key="a.key">
                        <Link v-if="a.n > 0" :href="a.href" class="focus-visible:ring-ring group hover:bg-muted/50 flex flex-col gap-1 rounded-xl border p-3 transition-colors focus-visible:ring-2 focus-visible:outline-none">
                            <component :is="a.icon" class="text-warning size-5" aria-hidden="true" />
                            <span class="text-2xl leading-none font-semibold tabular-nums">{{ number(a.n) }}</span>
                            <span class="text-muted-foreground flex items-center justify-between gap-1 text-xs leading-snug">{{ t(`dashboard.attention.${a.key}`) }}<ArrowRight class="size-3.5 opacity-0 transition-opacity group-hover:opacity-100" aria-hidden="true" /></span>
                        </Link>
                    </template>
                </div>
            </section>

            <!-- Headline numbers for the chosen period, each compared with the period before it -->
            <section v-if="summary" :aria-label="t('dashboard.kpis')" class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap gap-1.5" role="group" :aria-label="t('dashboard.periods.label')">
                        <Button v-for="p in PERIODS" :key="p" type="button" size="sm" :variant="period === p ? 'default' : 'outline'" :aria-pressed="period === p" @click="setPeriod(p)">{{ t(`dashboard.periods.${p}`) }}</Button>
                    </div>
                    <p class="text-muted-foreground text-xs">{{ summary.from }} → {{ summary.to }} · {{ t('dashboard.vs', { from: summary.previous.from, to: summary.previous.to }) }}</p>
                </div>
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatCard :label="t('dashboard.revenue')" :value="formatMoney(summary.sales.revenue)" :delta="delta(summary.sales.delta.revenue)" />
                    <StatCard :label="t('dashboard.orders')" :value="number(summary.sales.orders)" :delta="delta(summary.sales.delta.orders)" />
                    <StatCard :label="t('dashboard.average')" :value="formatMoney(summary.sales.average)" :delta="delta(summary.sales.delta.average)" />
                    <StatCard :label="t('dashboard.newCustomers')" :value="number(summary.customers.new)" :delta="delta(summary.customers.delta)" />
                </div>
                <div v-if="summary.profit && summary.cash" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatCard :label="t('dashboard.grossProfit')" :value="formatMoney(summary.profit.gross)" :delta="delta(summary.profit.delta.gross)" />
                    <StatCard :label="t('dashboard.netProfit')" :value="formatMoney(summary.profit.net)" :delta="delta(summary.profit.delta.net)" />
                    <StatCard :label="t('dashboard.cashIn')" :value="formatMoney(summary.cash.in)" :delta="delta(summary.cash.delta.in)" />
                    <StatCard :label="t('dashboard.cashOut')" :value="formatMoney(summary.cash.out)" :delta="delta(summary.cash.delta.out)" />
                </div>
                <p v-if="summary.profit" class="text-muted-foreground text-xs">{{ t('dashboard.profitNote', { margin: summary.profit.margin, expenses: formatMoney(summary.profit.expenses) }) }}</p>
            </section>

            <PreorderCard v-if="preorder && can('preorder')" :summary="preorder" />

            <!-- Sales growth -->
            <section v-if="salesGrowth">
                <h2 class="text-muted-foreground mb-2 text-sm font-semibold tracking-wide uppercase">{{ t('dashboard.salesGrowth') }}</h2>
                <Card><CardContent class="pt-6"><SalesGrowthChart :initial="salesGrowth" /></CardContent></Card>
            </section>

            <!-- Money -->
            <section v-if="money">
                <h2 class="text-muted-foreground mb-2 text-sm font-semibold tracking-wide uppercase">{{ t('dashboard.money') }} <span class="font-normal normal-case">({{ money.periodStart }} → {{ money.periodEnd }})</span></h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard :label="t('dashboard.inventoryValue')" :value="formatMoney(money.inventoryValuation)" />
                    <StatCard :label="t('dashboard.supplierPayables')" :value="formatMoney(money.payablesAging.total)" />
                    <StatCard :label="t('dashboard.codPending')" :value="formatMoney(courier.codPendingDelivery)" />
                    <StatCard :label="t('dashboard.freeCash')" :value="formatMoney(money.free_cash)" />
                </div>
                <p class="text-muted-foreground mt-2 text-xs">{{ t('dashboard.aging', { a: formatMoney(money.payablesAging['0_30']), b: formatMoney(money.payablesAging['31_60']), c: formatMoney(money.payablesAging['60_plus']) }) }}</p>
                <p class="text-muted-foreground mt-1 text-xs">{{ t('dashboard.freeCashHint', { cash: formatMoney(money.cashAccountsBalance), owed: formatMoney(money.owed_to_investors) }) }}</p>

                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle class="text-base">{{ t('dashboard.cashFlow') }}</CardTitle></CardHeader>
                        <CardContent>
                            <EmptyState v-if="!money.cashFlow.length" :title="t('dashboard.noCashFlow')" />
                            <table v-else class="w-full text-sm">
                                <thead class="text-muted-foreground text-left"><tr><th class="py-1">{{ t('dashboard.month') }}</th><th class="py-1 text-right">{{ t('dashboard.in') }}</th><th class="py-1 text-right">{{ t('dashboard.out') }}</th></tr></thead>
                                <tbody>
                                    <tr v-for="row in money.cashFlow" :key="row.period" class="border-t">
                                        <td class="py-1.5">{{ row.period }}</td>
                                        <td class="text-success py-1.5 text-right"><MoneyText :amount="row.cash_in" /></td>
                                        <td class="text-destructive py-1.5 text-right"><MoneyText :amount="row.cash_out" /></td>
                                    </tr>
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle class="text-base">{{ t('dashboard.lowMargin') }}</CardTitle></CardHeader>
                        <CardContent>
                            <EmptyState v-if="!money.productMargins.length" :title="t('dashboard.noPriced')" />
                            <table v-else class="w-full text-sm">
                                <thead class="text-muted-foreground text-left"><tr><th class="py-1">{{ t('dashboard.product') }}</th><th class="py-1 text-right">{{ t('dashboard.sale') }}</th><th class="py-1 text-right">{{ t('dashboard.cost') }}</th><th class="py-1 text-right">{{ t('dashboard.margin') }}</th></tr></thead>
                                <tbody>
                                    <tr v-for="row in money.productMargins.slice(0, 8)" :key="(row.product ?? '') + (row.variant ?? '')" class="border-t">
                                        <td class="py-1.5"><ProductThumb :variant="row.variant_id" :size="32" class="mr-2" />{{ row.product }}<span v-if="row.variant" class="text-muted-foreground"> / {{ row.variant }}</span></td>
                                        <td class="py-1.5 text-right"><MoneyText :amount="row.sale_price" /></td><td class="py-1.5 text-right"><MoneyText :amount="row.cost_price" /></td>
                                        <td class="py-1.5 text-right font-medium" :class="row.margin < 15 ? 'text-destructive' : 'text-success'">{{ row.margin }}%</td>
                                    </tr>
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                </div>
            </section>

            <!-- Couriers and recent activity -->
            <section v-if="can('courier')">
                <h2 class="text-muted-foreground mb-2 text-sm font-semibold tracking-wide uppercase">{{ t('dashboard.delivery') }}</h2>
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatCard :label="t('dashboard.inTransit')" :value="number(courier.inTransit)" />
                    <StatCard :label="t('dashboard.delivered')" :value="number(courier.delivered)" />
                    <StatCard :label="t('dashboard.codCollected')" :value="formatMoney(courier.codCollected)" />
                    <StatCard :label="t('dashboard.cancelled')" :value="number(courier.cancelled)" />
                </div>
                <p class="text-muted-foreground mt-2 text-xs">Steadfast {{ courier.byCourier.steadfast }} · Pathao {{ courier.byCourier.pathao }} · Carrybee {{ courier.byCourier.carrybee }}</p>
            </section>

            <div class="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle class="text-base">{{ t('dashboard.statusBreakdown') }}</CardTitle></CardHeader>
                    <CardContent>
                        <EmptyState v-if="!courier.statusBreakdown.length" :title="t('dashboard.noStatus')" />
                        <ul v-else class="grid gap-2">
                            <li v-for="row in courier.statusBreakdown" :key="row.delivery_status" class="flex items-center justify-between rounded-lg border p-2 text-sm">
                                <span class="capitalize">{{ status(row.delivery_status) }}</span><span class="font-semibold tabular-nums">{{ number(row.count) }}</span>
                            </li>
                        </ul>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle class="text-base">{{ t('dashboard.recentBookings') }}</CardTitle></CardHeader>
                    <CardContent>
                        <EmptyState v-if="!courier.recentBookings.length" :title="t('dashboard.noBookings')" />
                        <div v-else class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead><tr class="text-muted-foreground border-b text-left"><th class="py-1.5 pr-2 font-medium">{{ t('dashboard.invoice') }}</th><th class="py-1.5 pr-2 font-medium">{{ t('dashboard.courier') }}</th><th class="py-1.5 pr-2 font-medium">{{ t('dashboard.status') }}</th><th class="py-1.5 text-right font-medium">COD</th></tr></thead>
                                <tbody>
                                    <tr v-for="row in courier.recentBookings" :key="row.id" class="border-b last:border-0">
                                        <td class="py-1.5 pr-2"><Link :href="route('invoices.show', row.id)" class="underline">{{ row.invoice_id ?? row.id }}</Link></td>
                                        <td class="py-1.5 pr-2">{{ courierLabel(row.courier) }}</td>
                                        <td class="py-1.5 pr-2 capitalize">{{ status(row.delivery_status) }}</td>
                                        <td class="py-1.5 text-right"><MoneyText :amount="row.cod" /></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader><CardTitle class="flex items-center justify-between text-base">{{ t('dashboard.recentInvoices') }}<Link :href="route('invoices.index')" class="text-sm font-normal underline">{{ t('dashboard.viewAll') }}</Link></CardTitle></CardHeader>
                <CardContent>
                    <EmptyState v-if="!business.recentInvoices.length" :title="t('dashboard.noInvoices')" />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead><tr class="text-muted-foreground border-b text-left">
                                <th class="py-1.5 pr-2 font-medium">{{ t('dashboard.invoice') }}</th><th class="py-1.5 pr-2 font-medium">{{ t('dashboard.customer') }}</th><th class="py-1.5 pr-2 font-medium">{{ t('dashboard.courier') }}</th>
                                <th class="py-1.5 pr-2 font-medium">{{ t('dashboard.status') }}</th><th class="py-1.5 pr-2 text-right font-medium">{{ t('dashboard.total') }}</th><th class="py-1.5 font-medium">{{ t('dashboard.created') }}</th>
                            </tr></thead>
                            <tbody>
                                <tr v-for="row in business.recentInvoices" :key="row.id" class="border-b last:border-0">
                                    <td class="py-1.5 pr-2"><Link :href="route('invoices.show', row.id)" class="underline">{{ row.invoice_id ?? row.id }}</Link></td>
                                    <td class="py-1.5 pr-2">{{ row.name ?? '—' }}</td>
                                    <td class="py-1.5 pr-2">{{ courierLabel(row.courier) }}</td>
                                    <td class="py-1.5 pr-2"><StatusBadge :status="row.delivery_status ?? 'pending'" /></td>
                                    <td class="py-1.5 pr-2 text-right"><MoneyText :amount="row.total" /></td>
                                    <td class="text-muted-foreground py-1.5">{{ formatDateTime(row.created_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
