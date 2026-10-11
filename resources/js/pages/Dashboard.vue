<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import SalesGrowthChart from '@/components/SalesGrowthChart.vue';
import PreorderCard, { type PreorderSummary } from '@/components/PreorderCard.vue';
import type { BreadcrumbItem } from '@/types';
import { dashboard } from '@/routes';
import {
    Users,
    Receipt,
    Wallet,
    PackageX,
    ClipboardList,
    FileWarning,
    Truck,
    PackageCheck,
    Ban,
    Clock,
    Banknote,
} from 'lucide-vue-next';

interface RecentInvoice {
    id: number;
    invoice_id: string | null;
    name: string | null;
    phone: string | null;
    total: number | string;
    cod: number | string;
    courier: string | null;
    delivery_status: string | null;
    created_at: string;
}

interface RecentBooking extends RecentInvoice {
    delivery_status_checked_at: string | null;
}

interface StatusBreakdownRow {
    delivery_status: string;
    count: number;
}

const props = defineProps<{
    preorder?: PreorderSummary | null;
    business: {
        totalCustomers: number;
        totalInvoices: number;
        totalRevenue: number;
        todayInvoices: number;
        todayRevenue: number;
        monthRevenue: number;
        totalProducts: number;
        totalStock: number;
        lowStockCount: number;
        outOfStockCount: number;
        orderNotesTotal: number;
        orderNotesWithDueCount: number;
        orderNotesDue: number;
        orderNotesPaid: number;
        pendingImports: number;
        confirmedImports: number;
        recentInvoices: RecentInvoice[];
    };
    courier: {
        notBooked: number;
        byCourier: { steadfast: number; pathao: number; carrybee: number };
        delivered: number;
        cancelled: number;
        inTransit: number;
        codPendingDelivery: number;
        codCollected: number;
        statusBreakdown: StatusBreakdownRow[];
        recentBookings: RecentBooking[];
    };
    salesGrowth: {
        granularity: 'monthly' | 'daily';
        start: string;
        end: string;
        series: { period: string; label: string; total: number; orders: number; purchases: number }[];
        totalSales: number;
        totalOrders: number;
        totalPurchases: number;
        totalProfit: number;
    };
    money: {
        periodStart: string;
        periodEnd: string;
        revenue: number;
        expenses: number;
        netProfit: number;
        inventoryValuation: number;
        payablesAging: { '0_30': number; '31_60': number; '60_plus': number; total: number };
        productMargins: { product: string | null; variant: string | null; sale_price: number; cost_price: number; margin: number }[];
        cashAccountsBalance: number;
        cashFlow: { period: string; cash_in: number; cash_out: number }[];
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard().url },
];

function formatMoney(value: number | string | null | undefined) {
    return '৳' + Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

function courierLabel(row: { courier: string | null }): string {
    if (row.courier === 'steadfast') return 'Steadfast';
    if (row.courier === 'pathao') return 'Pathao';
    if (row.courier === 'carrybee') return 'Carrybee';
    return '-';
}
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
            <!-- Business overview -->
            <div>
                <h2 class="mb-3 text-sm font-semibold tracking-wide text-muted-foreground uppercase">Business Overview</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Total Revenue
                                <Wallet class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ formatMoney(business.totalRevenue) }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ formatMoney(business.monthRevenue) }} this month</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Today's Sales
                                <Banknote class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ formatMoney(business.todayRevenue) }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ business.todayInvoices }} invoice(s) today</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Total Invoices
                                <Receipt class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ business.totalInvoices.toLocaleString() }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ business.totalCustomers.toLocaleString() }} customers</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Customers
                                <Users class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ business.totalCustomers.toLocaleString() }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">All-time registered</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Products / Stock
                                <ClipboardList class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ business.totalStock.toLocaleString() }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ business.totalProducts.toLocaleString() }} products</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Low / Out of Stock
                                <PackageX class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ business.lowStockCount }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ business.outOfStockCount }} out of stock</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Order Notes Due
                                <FileWarning class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ formatMoney(business.orderNotesDue) }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ business.orderNotesWithDueCount }} order note(s) awaiting collection</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Purchases
                                <ClipboardList class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ business.pendingImports }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">pending · {{ business.confirmedImports }} confirmed</p>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <PreorderCard v-if="preorder" :summary="preorder" />

            <!-- Sales growth -->
            <div>
                <h2 class="mb-3 text-sm font-semibold tracking-wide text-muted-foreground uppercase">Sales Growth</h2>
                <Card>
                    <CardContent class="pt-6">
                        <SalesGrowthChart :initial="salesGrowth" />
                    </CardContent>
                </Card>
            </div>

            <!-- Money & Financials -->
            <div>
                <h2 class="mb-3 text-sm font-semibold tracking-wide text-muted-foreground uppercase">
                    Money &amp; Financials ({{ money.periodStart }} to {{ money.periodEnd }})
                </h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader class="flex flex-row items-center justify-between pb-2">
                            <CardTitle class="text-sm font-medium">Revenue − Expenses</CardTitle>
                            <Banknote class="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ formatMoney(money.netProfit) }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Rev {{ formatMoney(money.revenue) }} − Exp {{ formatMoney(money.expenses) }}. Excludes COGS — no per-sale line items yet.
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader class="flex flex-row items-center justify-between pb-2">
                            <CardTitle class="text-sm font-medium">Inventory Valuation</CardTitle>
                            <PackageCheck class="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ formatMoney(money.inventoryValuation) }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">stock × cost price, all variants</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader class="flex flex-row items-center justify-between pb-2">
                            <CardTitle class="text-sm font-medium">Cash on Hand</CardTitle>
                            <Wallet class="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ formatMoney(money.cashAccountsBalance) }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">across all cash accounts</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader class="flex flex-row items-center justify-between pb-2">
                            <CardTitle class="text-sm font-medium">Supplier Payables</CardTitle>
                            <FileWarning class="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ formatMoney(money.payablesAging.total) }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">
                                0-30d {{ formatMoney(money.payablesAging['0_30']) }} ·
                                31-60d {{ formatMoney(money.payablesAging['31_60']) }} ·
                                60d+ {{ formatMoney(money.payablesAging['60_plus']) }}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle class="text-sm font-medium">Cash Flow (last 6 months)</CardTitle></CardHeader>
                        <CardContent>
                            <table class="w-full text-sm">
                                <thead class="text-left text-muted-foreground">
                                    <tr><th class="py-1">Month</th><th class="py-1 text-right">In</th><th class="py-1 text-right">Out</th></tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in money.cashFlow" :key="row.period" class="border-t">
                                        <td class="py-1.5">{{ row.period }}</td>
                                        <td class="py-1.5 text-right text-green-600">{{ formatMoney(row.cash_in) }}</td>
                                        <td class="py-1.5 text-right text-red-600">{{ formatMoney(row.cash_out) }}</td>
                                    </tr>
                                    <tr v-if="!money.cashFlow.length">
                                        <td colspan="3" class="py-3 text-center text-muted-foreground">No cash ledger activity yet.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle class="text-sm font-medium">Lowest-Margin Products</CardTitle></CardHeader>
                        <CardContent>
                            <table class="w-full text-sm">
                                <thead class="text-left text-muted-foreground">
                                    <tr><th class="py-1">Product</th><th class="py-1 text-right">Sale</th><th class="py-1 text-right">Cost</th><th class="py-1 text-right">Margin</th></tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in money.productMargins" :key="(row.product ?? '') + (row.variant ?? '')" class="border-t">
                                        <td class="py-1.5">{{ row.product }}<span v-if="row.variant" class="text-muted-foreground"> / {{ row.variant }}</span></td>
                                        <td class="py-1.5 text-right">{{ formatMoney(row.sale_price) }}</td>
                                        <td class="py-1.5 text-right">{{ formatMoney(row.cost_price) }}</td>
                                        <td class="py-1.5 text-right" :class="row.margin < 15 ? 'text-red-600' : 'text-green-600'">{{ row.margin }}%</td>
                                    </tr>
                                    <tr v-if="!money.productMargins.length">
                                        <td colspan="4" class="py-3 text-center text-muted-foreground">No priced products yet.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <!-- Courier overview -->
            <div>
                <h2 class="mb-3 text-sm font-semibold tracking-wide text-muted-foreground uppercase">Courier &amp; Delivery</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                In Transit
                                <Truck class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ courier.inTransit }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ courier.notBooked }} not booked yet</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Delivered
                                <PackageCheck class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ courier.delivered }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ courier.cancelled }} cancelled</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                COD Collected
                                <Wallet class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-2xl font-bold">{{ formatMoney(courier.codCollected) }}</div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ formatMoney(courier.codPendingDelivery) }} pending</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="flex items-center justify-between text-sm font-medium text-muted-foreground">
                                Bookings by Courier
                                <Clock class="h-4 w-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="space-y-1 text-sm">
                                <div class="flex justify-between"><span class="text-muted-foreground">Steadfast</span><span class="font-medium">{{ courier.byCourier.steadfast }}</span></div>
                                <div class="flex justify-between"><span class="text-muted-foreground">Pathao</span><span class="font-medium">{{ courier.byCourier.pathao }}</span></div>
                                <div class="flex justify-between"><span class="text-muted-foreground">Carrybee</span><span class="font-medium">{{ courier.byCourier.carrybee }}</span></div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <!-- Delivery status breakdown -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Delivery Status Breakdown</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div v-if="!courier.statusBreakdown.length" class="text-sm text-muted-foreground">
                            No delivery status data yet.
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="row in courier.statusBreakdown"
                                :key="row.delivery_status"
                                class="flex items-center justify-between rounded-lg border p-2 text-sm"
                            >
                                <span class="flex items-center gap-2 capitalize">
                                    <PackageCheck v-if="['delivered', 'partial_delivered'].includes(row.delivery_status)" class="h-4 w-4 text-green-600" />
                                    <Ban v-else-if="row.delivery_status === 'cancelled'" class="h-4 w-4 text-red-600" />
                                    <Truck v-else class="h-4 w-4 text-blue-600" />
                                    {{ row.delivery_status.replace(/_/g, ' ') }}
                                </span>
                                <span class="font-semibold">{{ row.count }}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Recent courier bookings -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Recent Courier Bookings</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div v-if="!courier.recentBookings.length" class="text-sm text-muted-foreground">
                            No courier bookings yet.
                        </div>
                        <div v-else class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead>
                                <tr class="border-b text-left text-muted-foreground">
                                    <th class="py-1.5 pr-2 font-medium">Invoice</th>
                                    <th class="py-1.5 pr-2 font-medium">Courier</th>
                                    <th class="py-1.5 pr-2 font-medium">Status</th>
                                    <th class="py-1.5 font-medium">COD</th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr v-for="row in courier.recentBookings" :key="row.id" class="border-b last:border-0">
                                    <td class="py-1.5 pr-2">
                                        <Link :href="route('invoices.show', row.id)" class="underline">{{ row.invoice_id ?? row.id }}</Link>
                                    </td>
                                    <td class="py-1.5 pr-2">{{ courierLabel(row) }}</td>
                                    <td class="py-1.5 pr-2 capitalize">{{ row.delivery_status?.replace(/_/g, ' ') ?? '-' }}</td>
                                    <td class="py-1.5">{{ formatMoney(row.cod) }}</td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Recent invoices -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Recent Invoices</CardTitle>
                </CardHeader>
                <CardContent>
                    <div v-if="!business.recentInvoices.length" class="text-sm text-muted-foreground">
                        No invoices yet.
                    </div>
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                            <tr class="border-b text-left text-muted-foreground">
                                <th class="py-1.5 pr-2 font-medium">Invoice</th>
                                <th class="py-1.5 pr-2 font-medium">Customer</th>
                                <th class="py-1.5 pr-2 font-medium">Courier</th>
                                <th class="py-1.5 pr-2 font-medium">Status</th>
                                <th class="py-1.5 pr-2 font-medium">Total</th>
                                <th class="py-1.5 font-medium">Created</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr v-for="row in business.recentInvoices" :key="row.id" class="border-b last:border-0">
                                <td class="py-1.5 pr-2">
                                    <Link :href="route('invoices.show', row.id)" class="underline">{{ row.invoice_id ?? row.id }}</Link>
                                </td>
                                <td class="py-1.5 pr-2">{{ row.name ?? '-' }}</td>
                                <td class="py-1.5 pr-2">{{ courierLabel(row) }}</td>
                                <td class="py-1.5 pr-2 capitalize">{{ row.delivery_status?.replace(/_/g, ' ') ?? 'Not booked' }}</td>
                                <td class="py-1.5 pr-2">{{ formatMoney(row.total) }}</td>
                                <td class="py-1.5 text-muted-foreground">{{ row.created_at }}</td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
