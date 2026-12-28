<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Banknote,
    Coins,
    HandCoins,
    Info,
    Package,
    PackageOpen,
    PiggyBank,
    ShoppingCart,
    TrendingUp,
    Wallet,
} from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface Report {
    invested: number;
    in_stock_cost: number;
    sold_qty: number;
    revenue: number;
    cost: number;
    profit: number;
    expenses: number;
    capital_due: number;
    profit_due: number;
    contributed: number;
    paid: number;
    adjustments?: number;
    owed: number;
}

interface Position {
    recovered: number;
    recovered_pct: number | null;
    money_back: number;
    profit: number;
    expenses: number;
    in_stock: number;
    not_yet_spent: number;
    overspent: number;
    bar: {
        key: 'recovered' | 'in_stock' | 'expenses' | 'not_yet_spent';
        amount: number;
        pct: number;
    }[];
    bar_total: number;
}

const props = defineProps<{
    funder: {
        id: number;
        name: string;
        is_owner: boolean;
        return_capital: boolean;
        profit_share_pct: number | string;
        is_active: boolean;
        notes: string | null;
    };
    report: Report;
    overall: Report;
    position: Position;
    owedNow: number;
    products: {
        product_id: number | null;
        name: string;
        qty: number;
        revenue: number;
        cost: number;
        profit: number;
    }[];
    statement: {
        date: string;
        kind: 'investment' | 'purchase' | 'sale' | 'payout' | 'adjustment' | 'expense';
        ref: string;
        description: string;
        qty: number | null;
        amount: number;
        cost: number | null;
        profit: number | null;
        money_in: number;
        money_out: number;
        running_invested?: number;
        running_stock_bought?: number;
    }[];
    unsoldValue: number;
    ledger: {
        id: number;
        type: string;
        amount: number;
        date: string;
        cash_account: string | null;
        notes: string | null;
    }[];
    cashAccounts: { id: number; name: string; current_balance: number }[];
    canPay: boolean;
    today: string;
    filters: { from: string | null; to: string | null };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: route('dashboard') },
    { title: 'Investors', href: route('funders.index') },
    { title: props.funder.name, href: route('funders.show', props.funder.id) },
];

function money(v: number) {
    return Number(v || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}
const bdt = (v: number) => `BDT ${money(v)}`;
const pct = (v: number | null) =>
    v === null
        ? '—'
        : `${Number(v).toLocaleString(undefined, { maximumFractionDigits: 1 })}%`;
const owner = computed(() => props.funder.is_owner);
const who = computed(() => (owner.value ? 'owner' : 'investor'));
const share = computed(() => Number(props.funder.profit_share_pct));

/* ---------- hero ---------- */
const o = computed(() => props.overall ?? props.report);
const p = computed(() => props.position);

const cards = computed(() => [
    {
        key: 'contributed',
        label: 'Invested',
        bn: 'বিনিয়োগ',
        icon: PiggyBank,
        value: o.value.contributed,
        caption: `Cash this ${who.value} put in`,
    },
    {
        key: 'invested',
        label: 'Spent on stock',
        bn: 'স্টক কেনায় খরচ',
        icon: ShoppingCart,
        value: o.value.invested,
        caption: 'Stock bought with this money (received)',
    },
    {
        key: 'revenue',
        label: 'Sold',
        bn: 'বিক্রি',
        icon: Package,
        value: o.value.revenue,
        caption: `${o.value.sold_qty.toLocaleString()} pcs sold · cost ${bdt(o.value.cost)}`,
    },
    {
        key: 'profit',
        label: 'Profit',
        bn: 'লাভ',
        icon: TrendingUp,
        value: o.value.profit,
        caption: owner.value
            ? 'Sales minus cost of goods sold'
            : `Sales minus cost · his ${share.value}% share${o.value.expenses > 0 ? ` after ${bdt(o.value.expenses)} expenses` : ''} = ${bdt(o.value.profit_due)}`,
        tone: o.value.profit < 0 ? 'text-destructive' : '',
    },
    {
        key: 'money_back',
        label: 'Money back from sales',
        bn: 'বিক্রি থেকে ফেরত টাকা',
        icon: HandCoins,
        value: p.value.money_back,
        caption: owner.value
            ? `Cost of goods ${bdt(p.value.recovered)} + profit ${bdt(p.value.profit)}`
            : `Capital back ${bdt(p.value.recovered)} (${pct(p.value.recovered_pct)}) + profit ${bdt(p.value.profit)}`,
    },
    {
        key: 'in_stock',
        label: 'Stock unsold',
        bn: 'অবিক্রিত স্টক',
        icon: PackageOpen,
        value: p.value.in_stock,
        caption: 'Still on the shelf, at cost',
    },
]);

/* ---------- where the money is ---------- */
const segMeta: Record<
    string,
    { label: string; bn: string; swatch: string; pattern?: string }
> = {
    recovered: {
        label: 'Recovered (cost of goods sold)',
        bn: 'বিক্রি হয়ে ফেরত',
        swatch: 'bg-success',
    },
    in_stock: {
        label: 'Still in unsold stock',
        bn: 'অবিক্রিত স্টকে আছে',
        swatch: 'bg-info',
    },
    expenses: { label: 'Expenses', bn: 'খরচ', swatch: 'bg-destructive/60' },
    not_yet_spent: {
        label: 'Not yet spent on stock',
        bn: 'এখনো খরচ হয়নি',
        swatch: 'bg-muted-foreground/40',
        pattern:
            'bg-[repeating-linear-gradient(45deg,transparent_0_4px,rgb(255_255_255/0.35)_4px_8px)]',
    },
};
const segments = computed(() =>
    p.value.bar.map((s) => ({
        ...s,
        ...segMeta[s.key],
        label:
            owner.value && s.key === 'recovered'
                ? 'Sold (cost of goods)'
                : segMeta[s.key].label,
    })),
);
const barSummary = computed(() =>
    segments.value
        .map((s) => `${s.label}: ${bdt(s.amount)} (${pct(s.pct)})`)
        .join('; '),
);
const recoveredWidth = computed(() =>
    Math.min(100, Math.max(0, p.value.recovered_pct ?? 0)),
);

/* ---------- owed breakdown (all time) ---------- */
const owedRows = computed(() => [
    {
        label: props.funder.return_capital
            ? 'Capital to return (cost of his goods sold)'
            : 'Capital to return (not part of his deal)',
        value: o.value.capital_due,
        sign: '+',
    },
    {
        label:
            o.value.expenses > 0
                ? `Profit share (${share.value}% of profit after ${bdt(o.value.expenses)} expenses)`
                : `Profit share (${share.value}% of profit)`,
        value: o.value.profit_due,
        sign: '+',
    },
    { label: 'Already paid to him', value: o.value.paid, sign: '−' },
    ...(o.value.adjustments
        ? [
              {
                  label: 'Opening balance / adjustments',
                  value: Math.abs(o.value.adjustments),
                  sign: o.value.adjustments < 0 ? '−' : '+',
              },
          ]
        : []),
]);

/* ---------- statement ---------- */
const typeLabels: Record<string, string> = {
    capital_in: 'Capital received',
    capital_returned: 'Capital returned',
    profit_paid: 'Profit paid',
    adjustment: 'Adjustment',
};
const kindLabels: Record<string, string> = {
    investment: 'Investment',
    purchase: 'Purchase',
    sale: 'Sale',
    payout: 'Payout',
    adjustment: 'Adjustment',
    expense: 'Expense',
};
// tinted fill + dot carry the tone, text stays foreground (AA in both themes), like StatusBadge
const kindFill: Record<string, string> = {
    investment: 'bg-info/15',
    purchase: 'bg-warning/20',
    sale: 'bg-success/15',
    payout: 'bg-primary/10',
    adjustment: 'bg-muted',
    expense: 'bg-destructive/15',
};
const kindDot: Record<string, string> = {
    investment: 'bg-info',
    purchase: 'bg-warning',
    sale: 'bg-success',
    payout: 'bg-primary',
    adjustment: 'bg-muted-foreground',
    expense: 'bg-destructive',
};
const stmtTotals = computed(() => {
    const t = { invested: 0, bought: 0, expenses: 0, sold: 0, profit: 0 };
    for (const r of props.statement) {
        t.invested += r.money_in;
        t.bought += r.money_out;
        if (r.kind === 'expense') {
            t.expenses += r.amount;
        }
        if (r.kind === 'sale') {
            t.sold += r.amount;
            t.profit += r.profit ?? 0;
        }
    }
    return t;
});

const productTotals = computed(() =>
    props.products.reduce(
        (t, r) => ({
            qty: t.qty + r.qty,
            revenue: t.revenue + r.revenue,
            cost: t.cost + r.cost,
            profit: t.profit + r.profit,
        }),
        { qty: 0, revenue: 0, cost: 0, profit: 0 },
    ),
);

/* ---------- filter ---------- */
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');
const ranged = computed(() => !!(props.filters.from || props.filters.to));

function applyFilter() {
    router.get(
        route('funders.show', props.funder.id),
        { from: from.value || undefined, to: to.value || undefined },
        { preserveState: true },
    );
}

function clearFilter() {
    from.value = '';
    to.value = '';
    router.get(route('funders.show', props.funder.id));
}

const periodCards = computed(() => [
    { label: 'Sold', value: props.report.revenue },
    { label: 'Cost of goods sold', value: props.report.cost },
    { label: 'Profit', value: props.report.profit },
    { label: 'Expenses', value: props.report.expenses },
    { label: 'Capital received', value: props.report.contributed },
    ...(owner.value
        ? []
        : [
              { label: 'Capital due', value: props.report.capital_due },
              { label: 'Profit due', value: props.report.profit_due },
              { label: 'Paid', value: props.report.paid },
              { label: 'Owed (period)', value: props.report.owed },
          ]),
]);

/* ---------- tabs (kept per investor across form submits) ---------- */
const tab = ref('statement');
const tabKey = `funder-tab-${props.funder.id}`;
onMounted(() => {
    const saved = window.sessionStorage.getItem(tabKey);
    if (saved && ['statement', 'products', 'payments', 'terms'].includes(saved))
        tab.value = saved;
});
watch(tab, (v) => window.sessionStorage.setItem(tabKey, String(v)));

/* ---------- forms ---------- */
// server date (app timezone), not the browser's UTC date
const today = props.today;
const firstAccount = props.cashAccounts[0]?.id ?? '';

const payForm = useForm({
    type: 'profit_paid',
    amount: '',
    cash_account_id: firstAccount,
    date: today,
    notes: '',
});
const capitalForm = useForm({
    amount: '',
    cash_account_id: firstAccount,
    date: today,
    notes: '',
});
const adjustForm = useForm({ amount: '', date: today, notes: '' });

function submitPay() {
    payForm.post(route('funders.pay', props.funder.id), {
        preserveScroll: true,
        onSuccess: () => payForm.reset('amount', 'notes'),
    });
}

function submitAdjust() {
    adjustForm.post(route('funders.adjust', props.funder.id), {
        preserveScroll: true,
        onSuccess: () => adjustForm.reset('amount', 'notes'),
    });
}

function submitCapital() {
    capitalForm.post(route('funders.capital-in', props.funder.id), {
        preserveScroll: true,
        onSuccess: () => capitalForm.reset('amount', 'notes'),
    });
}

const selectClass =
    'border-input dark:bg-input/30 h-9 w-full rounded-md border bg-transparent px-3 text-sm text-foreground shadow-xs';
const th =
    'text-muted-foreground px-3 py-2 text-xs font-medium tracking-wide uppercase';
</script>

<template>
    <Head :title="funder.name" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4">
            <PageHeader
                :title="funder.name"
                :description="
                    owner
                        ? 'Owner: keeps all profit on own stock, never paid out.'
                        : `Profit share ${share}% · ${funder.return_capital ? 'capital returned on sale' : 'no capital return'}`
                "
            >
                <template #actions>
                    <span
                        v-if="owner"
                        class="rounded-full border bg-muted px-2.5 py-0.5 text-xs font-medium"
                        >owner</span
                    >
                    <span
                        v-if="!funder.is_active"
                        class="rounded-full border bg-muted px-2.5 py-0.5 text-xs font-medium"
                        >inactive</span
                    >
                    <Button as-child variant="outline" size="sm"
                        ><Link :href="route('funders.edit', funder.id)"
                            >Edit terms</Link
                        ></Button
                    >
                </template>
            </PageHeader>

            <!-- ============ hero: all-time position ============ -->
            <section aria-labelledby="overview-h" class="flex flex-col gap-3">
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <h2
                        id="overview-h"
                        class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Overview
                        <span class="font-normal normal-case"
                            >(all time · সর্বমোট)</span
                        >
                    </h2>
                </div>
                <div
                    class="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6"
                >
                    <Card
                        v-for="c in cards"
                        :key="c.key"
                        class="gap-0 py-4"
                        :data-stat="c.key"
                    >
                        <CardContent class="flex flex-col gap-1 px-4">
                            <div
                                class="flex items-center gap-1.5 text-xs leading-snug text-muted-foreground"
                            >
                                <component
                                    :is="c.icon"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="font-medium text-foreground">{{
                                    c.label
                                }}</span>
                            </div>
                            <p class="text-xs text-muted-foreground" lang="bn">
                                {{ c.bn }}
                            </p>
                            <p
                                class="mt-1 text-xl leading-tight font-semibold tabular-nums sm:text-2xl"
                                :class="c.tone"
                            >
                                <span
                                    class="text-sm font-normal text-muted-foreground"
                                    >BDT</span
                                >
                                {{ money(c.value) }}
                            </p>
                            <p
                                class="text-xs leading-relaxed text-muted-foreground"
                            >
                                {{ c.caption }}
                            </p>
                        </CardContent>
                    </Card>
                </div>
            </section>

            <div class="grid gap-4 lg:grid-cols-5">
                <!-- ============ money back + where the money is ============ -->
                <Card class="lg:col-span-3">
                    <CardHeader>
                        <CardTitle class="text-base">{{
                            owner
                                ? 'Where the stock money is'
                                : 'How much of his money has come back'
                        }}</CardTitle>
                        <CardDescription lang="bn">{{
                            owner
                                ? 'স্টকের টাকা এখন কোথায়'
                                : 'আমার ইনভেস্ট করা টাকা থেকে কত টাকা উঠে এসেছে'
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-5">
                        <div v-if="!owner" class="flex flex-col gap-2">
                            <p class="text-sm leading-relaxed">
                                Of the
                                <strong class="tabular-nums">{{
                                    bdt(overall.invested)
                                }}</strong>
                                spent on his stock,
                                <strong class="text-success tabular-nums">{{
                                    bdt(position.recovered)
                                }}</strong>
                                <template
                                    v-if="position.recovered_pct !== null"
                                >
                                    ({{
                                        pct(position.recovered_pct)
                                    }})</template
                                >
                                has come back through sales, plus
                                <strong class="tabular-nums">{{
                                    bdt(position.profit)
                                }}</strong>
                                profit on top —
                                <strong class="tabular-nums">{{
                                    bdt(position.money_back)
                                }}</strong>
                                of sales money in total.
                            </p>
                            <p
                                class="text-sm leading-relaxed text-muted-foreground"
                                lang="bn"
                            >
                                স্টক কেনায় খরচ {{ bdt(overall.invested) }} এর
                                মধ্যে {{ bdt(position.recovered) }}
                                <template v-if="position.recovered_pct !== null"
                                    >({{
                                        pct(position.recovered_pct)
                                    }})</template
                                >
                                বিক্রি থেকে উঠে এসেছে, সাথে লাভ
                                {{ bdt(position.profit) }}।
                            </p>
                            <div
                                v-if="position.recovered_pct !== null"
                                class="h-2.5 w-full overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-label="Capital recovered from sales"
                                :aria-valuenow="recoveredWidth"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                :aria-valuetext="`${pct(position.recovered_pct)} recovered`"
                            >
                                <div
                                    class="h-full rounded-full bg-success transition-[width]"
                                    :style="{ width: `${recoveredWidth}%` }"
                                />
                            </div>
                            <p v-else class="text-sm text-muted-foreground">
                                No stock bought with his money yet, so nothing
                                to recover.
                            </p>
                        </div>

                        <div class="flex flex-col gap-3">
                            <h3 class="text-sm font-medium">
                                {{
                                    owner
                                        ? 'Split of the money'
                                        : 'Where his money is now'
                                }}
                            </h3>
                            <template v-if="position.bar_total > 0">
                                <div
                                    class="flex h-4 w-full overflow-hidden rounded-full bg-muted"
                                    role="img"
                                    :aria-label="barSummary"
                                >
                                    <div
                                        v-for="s in segments"
                                        v-show="s.pct > 0"
                                        :key="s.key"
                                        class="h-full first:rounded-l-full last:rounded-r-full"
                                        :class="[s.swatch, s.pattern]"
                                        :style="{ width: `${s.pct}%` }"
                                    />
                                </div>
                                <ul class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                    <li
                                        v-for="s in segments"
                                        :key="s.key"
                                        class="flex items-start gap-2 rounded-lg border p-2.5"
                                    >
                                        <span
                                            class="mt-1 size-3 shrink-0 rounded-sm"
                                            :class="[s.swatch, s.pattern]"
                                            aria-hidden="true"
                                        />
                                        <div class="min-w-0">
                                            <p
                                                class="text-xs leading-snug font-medium"
                                            >
                                                {{ s.label }}
                                            </p>
                                            <p
                                                class="text-xs text-muted-foreground"
                                                lang="bn"
                                            >
                                                {{ s.bn }}
                                            </p>
                                            <p
                                                class="mt-0.5 text-sm font-semibold tabular-nums"
                                            >
                                                {{ bdt(s.amount) }}
                                            </p>
                                            <p
                                                class="text-xs text-muted-foreground tabular-nums"
                                            >
                                                {{ pct(s.pct) }}
                                            </p>
                                        </div>
                                    </li>
                                </ul>
                            </template>
                            <p v-else class="text-sm text-muted-foreground">
                                Nothing yet — once money comes in or stock is
                                bought, the split shows here.
                            </p>
                            <p
                                v-if="position.overspent > 0"
                                class="flex gap-2 rounded-lg border bg-info/10 px-3 py-2 text-xs leading-relaxed"
                            >
                                <Info
                                    class="mt-0.5 size-4 shrink-0 text-info"
                                    aria-hidden="true"
                                />
                                <span>
                                    Stock bought and expenses ({{
                                        bdt(overall.invested + overall.expenses)
                                    }}) are {{ bdt(position.overspent) }} more than
                                    the cash recorded as put in ({{
                                        bdt(overall.contributed)
                                    }}). That is fine if the shop covered the
                                    difference or an earlier investment wasn't
                                    recorded — so "not yet spent" shows 0.
                                </span>
                            </p>
                            <p
                                class="text-xs leading-relaxed text-muted-foreground"
                            >
                                Shares are of this bar's total. "Spent on stock"
                                is received qty × purchase unit cost; "Stock
                                unsold" uses each item's average cost, so the
                                parts may not add up exactly to the money
                                invested.
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <!-- ============ what the shop owes ============ -->
                <Card class="lg:col-span-2">
                    <CardHeader>
                        <CardTitle class="text-base">{{
                            owner ? 'Owed' : 'What the shop owes him now'
                        }}</CardTitle>
                        <CardDescription lang="bn">{{
                            owner
                                ? 'মালিককে কোনো পাওনা নেই'
                                : 'দোকানের কাছে তার এখনকার পাওনা'
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-4">
                        <template v-if="!owner">
                            <div>
                                <p
                                    class="text-xs text-muted-foreground uppercase"
                                >
                                    Owed now (all time)
                                </p>
                                <p
                                    class="mt-1 text-3xl font-semibold tabular-nums"
                                    :class="
                                        owedNow < 0 ? 'text-destructive' : ''
                                    "
                                >
                                    <span
                                        class="text-base font-normal text-muted-foreground"
                                        >BDT</span
                                    >
                                    {{ money(owedNow) }}
                                </p>
                            </div>
                            <dl class="divide-y rounded-lg border text-sm">
                                <div
                                    v-for="r in owedRows"
                                    :key="r.label"
                                    class="flex items-center justify-between gap-3 px-3 py-2"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ r.label }}
                                    </dt>
                                    <dd class="shrink-0 tabular-nums">
                                        {{ r.sign }} {{ money(r.value) }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-center justify-between gap-3 px-3 py-2 font-semibold"
                                >
                                    <dt>Owed now</dt>
                                    <dd class="tabular-nums">
                                        {{ money(owedNow) }}
                                    </dd>
                                </div>
                            </dl>
                            <Button
                                v-if="canPay"
                                variant="outline"
                                size="sm"
                                class="self-start"
                                @click="tab = 'payments'"
                            >
                                <Wallet aria-hidden="true" /> Record a payment
                            </Button>
                        </template>
                        <template v-else>
                            <p class="text-sm leading-relaxed">
                                The owner keeps all profit on own stock. Nothing
                                is owed and nothing is paid out from this page.
                            </p>
                        </template>
                        <div class="rounded-lg border bg-muted/50 p-3 text-sm">
                            <p class="mb-1 font-medium">
                                Deal terms
                                <span
                                    class="font-normal text-muted-foreground"
                                    lang="bn"
                                    >· চুক্তির শর্ত</span
                                >
                            </p>
                            <p v-if="owner" class="text-muted-foreground">
                                100% profit, no capital return (locked).
                            </p>
                            <p v-else class="text-muted-foreground">
                                Gets {{ share }}% of profit;
                                {{
                                    funder.return_capital
                                        ? 'his capital is returned as his goods sell'
                                        : 'capital is not returned on sale'
                                }}.
                            </p>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- ============ filter + period figures ============ -->
            <section aria-labelledby="period-h" class="flex flex-col gap-3">
                <h2 id="period-h" class="sr-only">Period filter</h2>
                <div
                    class="flex flex-wrap items-end gap-2 rounded-xl border p-3"
                >
                    <div>
                        <label
                            for="f-from"
                            class="mb-1 block text-xs font-medium"
                            >From</label
                        >
                        <Input
                            id="f-from"
                            v-model="from"
                            type="date"
                            class="h-8 w-auto"
                        />
                    </div>
                    <div>
                        <label for="f-to" class="mb-1 block text-xs font-medium"
                            >To</label
                        >
                        <Input
                            id="f-to"
                            v-model="to"
                            type="date"
                            class="h-8 w-auto"
                        />
                    </div>
                    <Button size="sm" @click="applyFilter">Filter</Button>
                    <Button
                        v-if="ranged"
                        size="sm"
                        variant="ghost"
                        @click="clearFilter"
                        >All time</Button
                    >
                    <p class="text-xs text-muted-foreground">
                        <template v-if="ranged">
                            <strong>Period figures</strong> for
                            {{ filters.from ?? 'start' }} →
                            {{ filters.to ?? 'today' }} are below. The overview
                            above and "Owed now" are always all time.
                        </template>
                        <template v-else
                            >Pick dates to see sales, profit and payments for a
                            period.</template
                        >
                    </p>
                </div>
                <div
                    v-if="ranged"
                    class="grid grid-cols-2 gap-3 sm:grid-cols-4"
                >
                    <div
                        v-for="c in periodCards"
                        :key="c.label"
                        class="rounded-xl border p-3"
                    >
                        <p class="text-xs text-muted-foreground">
                            {{ c.label }} (period)
                        </p>
                        <p class="font-semibold tabular-nums">
                            {{ money(c.value) }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- ============ details ============ -->
            <Tabs v-model="tab" class="flex flex-col gap-3">
                <div class="-mx-4 overflow-x-auto px-4">
                    <TabsList class="w-max">
                        <TabsTrigger value="statement">Statement</TabsTrigger>
                        <TabsTrigger value="products">Products</TabsTrigger>
                        <TabsTrigger value="payments">{{
                            owner ? 'Money in & ledger' : 'Payments & ledger'
                        }}</TabsTrigger>
                        <TabsTrigger value="terms">Deal terms</TabsTrigger>
                    </TabsList>
                </div>

                <!-- statement -->
                <TabsContent value="statement">
                    <Card class="gap-0 py-0">
                        <CardHeader class="border-b py-4 [.border-b]:pb-4">
                            <CardTitle class="text-base"
                                >Statement (all time)</CardTitle
                            >
                            <CardDescription
                                >Every investment, stock purchase, sale and
                                payout and expense in date order, with running
                                totals. "Will earn" is what has sold plus
                                unsold stock at today's sale price
                                (approximate).</CardDescription
                            >
                        </CardHeader>
                        <EmptyState
                            v-if="!statement.length && !unsoldValue"
                            title="No activity yet"
                            :description="`No investments, purchases or sales for this ${who} yet. Record money in from the payments tab to get started.`"
                        >
                            <template #icon
                                ><Banknote class="size-6" aria-hidden="true"
                            /></template>
                        </EmptyState>
                        <div v-else class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-muted/40 text-left">
                                    <tr>
                                        <th :class="th">Date</th>
                                        <th :class="th">Type</th>
                                        <th :class="th">Ref</th>
                                        <th :class="th">Description</th>
                                        <th :class="[th, 'text-right']">Qty</th>
                                        <th :class="[th, 'text-right']">
                                            Money in
                                        </th>
                                        <th :class="[th, 'text-right']">
                                            Stock bought
                                        </th>
                                        <th :class="[th, 'text-right']">
                                            Expense
                                        </th>
                                        <th :class="[th, 'text-right']">
                                            Sold (revenue)
                                        </th>
                                        <th :class="[th, 'text-right']">
                                            Profit
                                        </th>
                                        <th :class="[th, 'text-right']">
                                            Will earn (approx.)
                                        </th>
                                        <th
                                            :class="[
                                                th,
                                                'hidden text-right lg:table-cell',
                                            ]"
                                        >
                                            Total in so far
                                        </th>
                                        <th
                                            :class="[
                                                th,
                                                'hidden text-right lg:table-cell',
                                            ]"
                                        >
                                            Bought so far
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="(r, i) in statement"
                                        :key="i"
                                        class="border-t hover:bg-muted/30"
                                    >
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            {{ r.date }}
                                        </td>
                                        <td class="px-3 py-2">
                                            <span
                                                class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium text-foreground"
                                                :class="kindFill[r.kind]"
                                            >
                                                <span
                                                    class="size-1.5 rounded-full"
                                                    :class="kindDot[r.kind]"
                                                    aria-hidden="true"
                                                />{{ kindLabels[r.kind] }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            {{ r.ref }}
                                        </td>
                                        <td class="px-3 py-2">
                                            {{ r.description }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ r.qty ?? '—' }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{
                                                r.money_in
                                                    ? money(r.money_in)
                                                    : '—'
                                            }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{
                                                r.money_out
                                                    ? money(r.money_out)
                                                    : '—'
                                            }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{
                                                r.kind === 'expense'
                                                    ? money(r.amount)
                                                    : '—'
                                            }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{
                                                r.kind === 'sale'
                                                    ? money(r.amount)
                                                    : '—'
                                            }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                            :class="
                                                (r.profit ?? 0) < 0
                                                    ? 'text-destructive'
                                                    : ''
                                            "
                                        >
                                            {{
                                                r.profit !== null
                                                    ? money(r.profit)
                                                    : '—'
                                            }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{
                                                r.kind === 'sale'
                                                    ? money(r.amount)
                                                    : '—'
                                            }}
                                        </td>
                                        <td
                                            class="hidden px-3 py-2 text-right text-muted-foreground tabular-nums lg:table-cell"
                                        >
                                            {{
                                                r.running_invested !== undefined
                                                    ? money(r.running_invested)
                                                    : '—'
                                            }}
                                        </td>
                                        <td
                                            class="hidden px-3 py-2 text-right text-muted-foreground tabular-nums lg:table-cell"
                                        >
                                            {{
                                                r.running_stock_bought !==
                                                undefined
                                                    ? money(
                                                          r.running_stock_bought,
                                                      )
                                                    : '—'
                                            }}
                                        </td>
                                    </tr>
                                    <tr v-if="unsoldValue" class="border-t">
                                        <td class="px-3 py-2" colspan="10">
                                            Unsold stock in hand (at today's
                                            sale price)
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(unsoldValue) }}
                                        </td>
                                        <td
                                            class="hidden lg:table-cell"
                                            colspan="2"
                                        ></td>
                                    </tr>
                                </tbody>
                                <tfoot
                                    class="border-t bg-muted/40 font-semibold"
                                >
                                    <tr>
                                        <td class="px-3 py-2" colspan="5">
                                            Totals
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(stmtTotals.invested) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(stmtTotals.bought) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(stmtTotals.expenses) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(stmtTotals.sold) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(stmtTotals.profit) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{
                                                money(
                                                    stmtTotals.sold +
                                                        unsoldValue,
                                                )
                                            }}
                                        </td>
                                        <td
                                            class="hidden lg:table-cell"
                                            colspan="2"
                                        ></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </Card>
                </TabsContent>

                <!-- products -->
                <TabsContent value="products">
                    <Card class="gap-0 py-0">
                        <CardHeader class="border-b py-4 [.border-b]:pb-4">
                            <CardTitle class="text-base"
                                >Sales by product{{
                                    ranged ? ' (period)' : ''
                                }}</CardTitle
                            >
                            <CardDescription
                                >Which of his products sold, and what each
                                earned. Best profit first.</CardDescription
                            >
                        </CardHeader>
                        <EmptyState
                            v-if="!products.length"
                            title="No sales yet"
                            :description="
                                ranged
                                    ? 'Nothing of his sold in this period.'
                                    : 'None of his products have sold yet.'
                            "
                        >
                            <template #icon
                                ><Coins class="size-6" aria-hidden="true"
                            /></template>
                        </EmptyState>
                        <div v-else class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-muted/40 text-left">
                                    <tr>
                                        <th :class="th">Product</th>
                                        <th :class="[th, 'text-right']">Qty</th>
                                        <th :class="[th, 'text-right']">
                                            Revenue
                                        </th>
                                        <th :class="[th, 'text-right']">
                                            Cost
                                        </th>
                                        <th :class="[th, 'text-right']">
                                            Profit
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="r in products"
                                        :key="(r.product_id ?? 'x') + r.name"
                                        class="border-t hover:bg-muted/30"
                                    >
                                        <td class="px-3 py-2">{{ r.name }}</td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ r.qty }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(r.revenue) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(r.cost) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                            :class="
                                                r.profit < 0
                                                    ? 'text-destructive'
                                                    : ''
                                            "
                                        >
                                            {{ money(r.profit) }}
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot
                                    class="border-t bg-muted/40 font-semibold"
                                >
                                    <tr>
                                        <td class="px-3 py-2">Totals</td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ productTotals.qty }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(productTotals.revenue) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(productTotals.cost) }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(productTotals.profit) }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </Card>
                </TabsContent>

                <!-- payments & ledger -->
                <TabsContent value="payments" class="flex flex-col gap-4">
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <Card v-if="canPay" class="gap-3">
                            <CardHeader>
                                <CardTitle class="text-base"
                                    >Pay investor</CardTitle
                                >
                                <CardDescription
                                    >Owed now: {{ bdt(owedNow) }}. Money leaves
                                    the chosen cash account.</CardDescription
                                >
                            </CardHeader>
                            <CardContent class="flex flex-col gap-2">
                                <label for="pay-type" class="sr-only"
                                    >Payment type</label
                                >
                                <select
                                    id="pay-type"
                                    v-model="payForm.type"
                                    :class="selectClass"
                                >
                                    <option value="profit_paid">
                                        Profit paid
                                    </option>
                                    <option value="capital_returned">
                                        Capital returned
                                    </option>
                                </select>
                                <div
                                    v-if="payForm.errors.type"
                                    class="text-sm text-destructive"
                                >
                                    {{ payForm.errors.type }}
                                </div>
                                <Input
                                    v-model="payForm.amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    placeholder="Amount"
                                    aria-label="Amount"
                                />
                                <div
                                    v-if="payForm.errors.amount"
                                    class="text-sm text-destructive"
                                >
                                    {{ payForm.errors.amount }}
                                </div>
                                <select
                                    v-model="payForm.cash_account_id"
                                    :class="selectClass"
                                    aria-label="Cash account"
                                >
                                    <option
                                        v-for="a in cashAccounts"
                                        :key="a.id"
                                        :value="a.id"
                                    >
                                        {{ a.name }} (BDT
                                        {{ money(a.current_balance) }})
                                    </option>
                                </select>
                                <div
                                    v-if="payForm.errors.cash_account_id"
                                    class="text-sm text-destructive"
                                >
                                    {{ payForm.errors.cash_account_id }}
                                </div>
                                <Input
                                    v-model="payForm.date"
                                    type="date"
                                    aria-label="Date"
                                />
                                <div
                                    v-if="payForm.errors.date"
                                    class="text-sm text-destructive"
                                >
                                    {{ payForm.errors.date }}
                                </div>
                                <Input
                                    v-model="payForm.notes"
                                    placeholder="Notes"
                                    aria-label="Notes"
                                />
                                <div
                                    v-if="payForm.errors.notes"
                                    class="text-sm text-destructive"
                                >
                                    {{ payForm.errors.notes }}
                                </div>
                                <Button
                                    class="w-full"
                                    :disabled="payForm.processing"
                                    @click="submitPay"
                                    >Record payment</Button
                                >
                            </CardContent>
                        </Card>

                        <Card class="gap-3">
                            <CardHeader>
                                <CardTitle class="text-base"
                                    >Capital received</CardTitle
                                >
                                <CardDescription
                                    >Money this {{ who }} put into the business
                                    (adds to the cash account).</CardDescription
                                >
                            </CardHeader>
                            <CardContent class="flex flex-col gap-2">
                                <Input
                                    v-model="capitalForm.amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    placeholder="Amount"
                                    aria-label="Amount"
                                />
                                <div
                                    v-if="capitalForm.errors.amount"
                                    class="text-sm text-destructive"
                                >
                                    {{ capitalForm.errors.amount }}
                                </div>
                                <select
                                    v-model="capitalForm.cash_account_id"
                                    :class="selectClass"
                                    aria-label="Cash account"
                                >
                                    <option
                                        v-for="a in cashAccounts"
                                        :key="a.id"
                                        :value="a.id"
                                    >
                                        {{ a.name }}
                                    </option>
                                </select>
                                <div
                                    v-if="capitalForm.errors.cash_account_id"
                                    class="text-sm text-destructive"
                                >
                                    {{ capitalForm.errors.cash_account_id }}
                                </div>
                                <Input
                                    v-model="capitalForm.date"
                                    type="date"
                                    aria-label="Date"
                                />
                                <div
                                    v-if="capitalForm.errors.date"
                                    class="text-sm text-destructive"
                                >
                                    {{ capitalForm.errors.date }}
                                </div>
                                <Input
                                    v-model="capitalForm.notes"
                                    placeholder="Notes"
                                    aria-label="Notes"
                                />
                                <div
                                    v-if="capitalForm.errors.notes"
                                    class="text-sm text-destructive"
                                >
                                    {{ capitalForm.errors.notes }}
                                </div>
                                <Button
                                    class="w-full"
                                    :disabled="capitalForm.processing"
                                    @click="submitCapital"
                                    >Record capital in</Button
                                >
                            </CardContent>
                        </Card>

                        <Card v-if="canPay" class="gap-3">
                            <CardHeader>
                                <CardTitle class="text-base"
                                    >Opening balance / adjustment</CardTitle
                                >
                                <CardDescription>
                                    Changes what is owed without moving any
                                    cash. Positive = extra owed to the investor
                                    (e.g. an opening balance). Negative =
                                    already repaid, e.g. money paid back before
                                    go-live.
                                </CardDescription>
                            </CardHeader>
                            <CardContent class="flex flex-col gap-2">
                                <Input
                                    v-model="adjustForm.amount"
                                    type="number"
                                    step="0.01"
                                    placeholder="Amount (e.g. -5000)"
                                    aria-label="Amount"
                                />
                                <div
                                    v-if="adjustForm.errors.amount"
                                    class="text-sm text-destructive"
                                >
                                    {{ adjustForm.errors.amount }}
                                </div>
                                <Input
                                    v-model="adjustForm.date"
                                    type="date"
                                    aria-label="Date"
                                />
                                <div
                                    v-if="adjustForm.errors.date"
                                    class="text-sm text-destructive"
                                >
                                    {{ adjustForm.errors.date }}
                                </div>
                                <Input
                                    v-model="adjustForm.notes"
                                    placeholder="Notes"
                                    aria-label="Notes"
                                />
                                <div
                                    v-if="adjustForm.errors.notes"
                                    class="text-sm text-destructive"
                                >
                                    {{ adjustForm.errors.notes }}
                                </div>
                                <Button
                                    class="w-full"
                                    :disabled="adjustForm.processing"
                                    @click="submitAdjust"
                                    >Record adjustment</Button
                                >
                            </CardContent>
                        </Card>
                    </div>

                    <Card class="gap-0 py-0">
                        <CardHeader class="border-b py-4 [.border-b]:pb-4">
                            <CardTitle class="text-base"
                                >Ledger (all time)</CardTitle
                            >
                            <CardDescription
                                >Money in, payouts and adjustments recorded for
                                this {{ who }}, newest first.</CardDescription
                            >
                        </CardHeader>
                        <EmptyState
                            v-if="!ledger.length"
                            title="No entries yet"
                            description="Payments and capital received will be listed here."
                        />
                        <div v-else class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-muted/40 text-left">
                                    <tr>
                                        <th :class="th">Date</th>
                                        <th :class="th">Type</th>
                                        <th :class="[th, 'text-right']">
                                            Amount
                                        </th>
                                        <th :class="th">Cash account</th>
                                        <th :class="th">Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="e in ledger"
                                        :key="e.id"
                                        class="border-t hover:bg-muted/30"
                                    >
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            {{ e.date }}
                                        </td>
                                        <td class="px-3 py-2">
                                            {{ typeLabels[e.type] ?? e.type }}
                                        </td>
                                        <td
                                            class="px-3 py-2 text-right tabular-nums"
                                        >
                                            {{ money(e.amount) }}
                                        </td>
                                        <td class="px-3 py-2">
                                            {{ e.cash_account ?? '—' }}
                                        </td>
                                        <td class="px-3 py-2">{{ e.notes }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </Card>
                </TabsContent>

                <!-- deal terms -->
                <TabsContent value="terms">
                    <Card>
                        <CardHeader>
                            <CardTitle class="text-base"
                                >Deal terms
                                <span
                                    class="font-normal text-muted-foreground"
                                    lang="bn"
                                    >· চুক্তির শর্ত</span
                                ></CardTitle
                            >
                            <CardDescription v-if="owner"
                                >The owner's terms are locked: only the name and
                                notes can change.</CardDescription
                            >
                        </CardHeader>
                        <CardContent class="flex flex-col gap-4">
                            <dl class="grid gap-3 text-sm sm:grid-cols-3">
                                <div class="rounded-lg border p-3">
                                    <dt class="text-xs text-muted-foreground">
                                        Profit share
                                    </dt>
                                    <dd
                                        class="mt-1 text-lg font-semibold tabular-nums"
                                    >
                                        {{ owner ? 100 : share }}%
                                    </dd>
                                    <dd class="text-xs text-muted-foreground">
                                        {{
                                            owner
                                                ? 'Keeps all profit on own stock'
                                                : 'Of the profit on his goods sold'
                                        }}
                                    </dd>
                                </div>
                                <div class="rounded-lg border p-3">
                                    <dt class="text-xs text-muted-foreground">
                                        Capital return
                                    </dt>
                                    <dd class="mt-1 text-lg font-semibold">
                                        {{
                                            !owner && funder.return_capital
                                                ? 'Yes'
                                                : 'No'
                                        }}
                                    </dd>
                                    <dd class="text-xs text-muted-foreground">
                                        {{
                                            !owner && funder.return_capital
                                                ? 'Cost of his goods is owed back as they sell'
                                                : 'Capital is not paid back on sale'
                                        }}
                                    </dd>
                                </div>
                                <div class="rounded-lg border p-3">
                                    <dt class="text-xs text-muted-foreground">
                                        Status
                                    </dt>
                                    <dd class="mt-1 text-lg font-semibold">
                                        {{
                                            funder.is_active
                                                ? 'Active'
                                                : 'Inactive'
                                        }}
                                    </dd>
                                </div>
                            </dl>
                            <div>
                                <p class="text-xs text-muted-foreground">
                                    Notes
                                </p>
                                <p class="mt-1 text-sm whitespace-pre-line">
                                    {{ funder.notes || 'No notes.' }}
                                </p>
                            </div>
                            <Button
                                as-child
                                variant="outline"
                                size="sm"
                                class="self-start"
                                ><Link :href="route('funders.edit', funder.id)"
                                    >Edit terms</Link
                                ></Button
                            >
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </div>
    </AppLayout>
</template>
