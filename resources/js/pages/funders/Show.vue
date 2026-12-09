<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { computed, ref } from "vue";

interface Report {
    invested: number;
    in_stock_cost: number;
    sold_qty: number;
    revenue: number;
    cost: number;
    profit: number;
    capital_due: number;
    profit_due: number;
    contributed: number;
    paid: number;
    owed: number;
}

const props = defineProps<{
    funder: { id: number; name: string; is_owner: boolean; return_capital: boolean; profit_share_pct: number | string; is_active: boolean; notes: string | null };
    report: Report;
    owedNow: number;
    products: { product_id: number | null; name: string; qty: number; revenue: number; cost: number; profit: number }[];
    statement: {
        date: string;
        kind: "investment" | "purchase" | "sale" | "payout" | "adjustment";
        ref: string;
        description: string;
        qty: number | null;
        amount: number;
        cost: number | null;
        profit: number | null;
        money_in: number;
        money_out: number;
    }[];
    ledger: { id: number; type: string; amount: number; date: string; cash_account: string | null; notes: string | null }[];
    cashAccounts: { id: number; name: string; current_balance: number }[];
    canPay: boolean;
    today: string;
    filters: { from: string | null; to: string | null };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Investors", href: route("funders.index") },
    { title: props.funder.name, href: route("funders.show", props.funder.id) },
];

function money(v: number) {
    return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const typeLabels: Record<string, string> = {
    capital_in: "Capital received",
    capital_returned: "Capital returned",
    profit_paid: "Profit paid",
    adjustment: "Adjustment",
};

const kindLabels: Record<string, string> = { investment: "Investment", purchase: "Purchase", sale: "Sale", payout: "Payout", adjustment: "Adjustment" };
const kindClasses: Record<string, string> = {
    investment: "bg-blue-100 text-blue-800",
    purchase: "bg-amber-100 text-amber-800",
    sale: "bg-green-100 text-green-800",
    payout: "bg-purple-100 text-purple-800",
    adjustment: "bg-gray-100 text-gray-800",
};
const stmtTotals = computed(() => {
    const t = { invested: 0, bought: 0, sold: 0, profit: 0 };
    for (const r of props.statement) {
        t.invested += r.money_in;
        t.bought += r.money_out;
        if (r.kind === "sale") {
            t.sold += r.amount;
            t.profit += r.profit ?? 0;
        }
    }
    return t;
});

const from = ref(props.filters.from ?? "");
const to = ref(props.filters.to ?? "");
const ranged = computed(() => !!(props.filters.from || props.filters.to));

function applyFilter() {
    router.get(route("funders.show", props.funder.id), { from: from.value || undefined, to: to.value || undefined }, { preserveState: true });
}

function clearFilter() {
    from.value = "";
    to.value = "";
    router.get(route("funders.show", props.funder.id));
}

// server date (app timezone), not the browser's UTC date
const today = props.today;
const firstAccount = props.cashAccounts[0]?.id ?? "";

const payForm = useForm({ type: "profit_paid", amount: "", cash_account_id: firstAccount, date: today, notes: "" });
const capitalForm = useForm({ amount: "", cash_account_id: firstAccount, date: today, notes: "" });
const adjustForm = useForm({ amount: "", date: today, notes: "" });

function submitPay() {
    payForm.post(route("funders.pay", props.funder.id), { preserveScroll: true, onSuccess: () => payForm.reset("amount", "notes") });
}

function submitAdjust() {
    adjustForm.post(route("funders.adjust", props.funder.id), { preserveScroll: true, onSuccess: () => adjustForm.reset("amount", "notes") });
}

function submitCapital() {
    capitalForm.post(route("funders.capital-in", props.funder.id), { preserveScroll: true, onSuccess: () => capitalForm.reset("amount", "notes") });
}
</script>

<template>
    <Head :title="funder.name" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl font-semibold">
                        {{ funder.name }}
                        <span v-if="funder.is_owner" class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">owner</span>
                        <span v-if="!funder.is_active" class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">inactive</span>
                    </h1>
                    <p class="text-sm text-gray-500">
                        <template v-if="funder.is_owner">Owner: keeps all profit on own stock, never paid out.</template>
                        <template v-else>
                            Profit share {{ Number(funder.profit_share_pct) }}% · {{ funder.return_capital ? "capital returned on sale" : "no capital return" }}
                        </template>
                    </p>
                </div>
                <Link :href="route('funders.edit', funder.id)" class="rounded-lg border px-4 py-2 text-sm">Edit terms</Link>
            </div>

            <div v-if="!funder.is_owner" class="rounded-xl border p-4">
                <p class="text-xs text-gray-500 uppercase">Owed now (all time)</p>
                <p class="mt-1 text-2xl font-semibold">BDT {{ money(owedNow) }}</p>
            </div>

            <div class="flex flex-wrap items-end gap-2 rounded-xl border p-3">
                <div>
                    <label class="mb-1 block text-xs font-medium">From</label>
                    <input v-model="from" type="date" class="rounded border p-1.5 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium">To</label>
                    <input v-model="to" type="date" class="rounded border p-1.5 text-sm" />
                </div>
                <button class="rounded bg-black px-3 py-1.5 text-sm text-white" @click="applyFilter">Filter</button>
                <button v-if="ranged" class="text-sm underline" @click="clearFilter">All time</button>
                <p class="text-xs text-gray-500">
                    <template v-if="ranged">
                        <strong>Period figures</strong> for {{ filters.from ?? "start" }} → {{ filters.to ?? "today" }}. "Owed now" above is
                        always the all-time balance.
                    </template>
                    <template v-else>All-time figures.</template>
                </p>
            </div>

            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Invested</p><p class="font-semibold">{{ money(report.invested) }}</p></div>
                <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">In stock</p><p class="font-semibold">{{ money(report.in_stock_cost) }}</p></div>
                <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Revenue{{ ranged ? " (period)" : "" }}</p><p class="font-semibold">{{ money(report.revenue) }}</p></div>
                <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Cost sold{{ ranged ? " (period)" : "" }}</p><p class="font-semibold">{{ money(report.cost) }}</p></div>
                <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Profit{{ ranged ? " (period)" : "" }}</p><p class="font-semibold">{{ money(report.profit) }}</p></div>
                <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Capital received{{ ranged ? " (period)" : "" }}</p><p class="font-semibold">{{ money(report.contributed) }}</p></div>
                <template v-if="!funder.is_owner">
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Capital due{{ ranged ? " (period)" : "" }}</p><p class="font-semibold">{{ money(report.capital_due) }}</p></div>
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Profit due{{ ranged ? " (period)" : "" }}</p><p class="font-semibold">{{ money(report.profit_due) }}</p></div>
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Paid{{ ranged ? " (period)" : "" }}</p><p class="font-semibold">{{ money(report.paid) }}</p></div>
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">{{ ranged ? "Owed (period)" : "Owed" }}</p><p class="font-semibold">{{ money(report.owed) }}</p></div>
                </template>
            </div>
            <p class="text-xs text-gray-500">
                Note: "Invested" is received quantity × the purchase line's unit cost (it excludes extra costs, discounts and tax), while
                "In stock" uses each item's average cost — the two use different cost bases. Both are all-time / current, not filtered by date.
            </p>

            <div class="grid gap-4 lg:grid-cols-2">
                <div v-if="canPay" class="space-y-2 rounded-xl border p-4">
                    <h3 class="font-medium">Pay investor</h3>
                    <select v-model="payForm.type" class="w-full rounded border bg-background p-1.5 text-sm text-foreground">
                        <option value="profit_paid">Profit paid</option>
                        <option value="capital_returned">Capital returned</option>
                    </select>
                    <div v-if="payForm.errors.type" class="text-sm text-red-600">{{ payForm.errors.type }}</div>
                    <input v-model="payForm.amount" type="number" min="0" step="0.01" placeholder="Amount" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="payForm.errors.amount" class="text-sm text-red-600">{{ payForm.errors.amount }}</div>
                    <select v-model="payForm.cash_account_id" class="w-full rounded border bg-background p-1.5 text-sm text-foreground">
                        <option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }} (BDT {{ money(a.current_balance) }})</option>
                    </select>
                    <div v-if="payForm.errors.cash_account_id" class="text-sm text-red-600">{{ payForm.errors.cash_account_id }}</div>
                    <input v-model="payForm.date" type="date" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="payForm.errors.date" class="text-sm text-red-600">{{ payForm.errors.date }}</div>
                    <input v-model="payForm.notes" placeholder="Notes" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="payForm.errors.notes" class="text-sm text-red-600">{{ payForm.errors.notes }}</div>
                    <button class="w-full rounded bg-black px-3 py-1.5 text-sm text-white disabled:opacity-50" :disabled="payForm.processing" @click="submitPay">
                        Record payment
                    </button>
                </div>

                <div class="space-y-2 rounded-xl border p-4">
                    <h3 class="font-medium">Capital received</h3>
                    <p class="text-xs text-gray-500">Money this {{ funder.is_owner ? "owner" : "investor" }} put into the business (adds to the cash account).</p>
                    <input v-model="capitalForm.amount" type="number" min="0" step="0.01" placeholder="Amount" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="capitalForm.errors.amount" class="text-sm text-red-600">{{ capitalForm.errors.amount }}</div>
                    <select v-model="capitalForm.cash_account_id" class="w-full rounded border bg-background p-1.5 text-sm text-foreground">
                        <option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                    <div v-if="capitalForm.errors.cash_account_id" class="text-sm text-red-600">{{ capitalForm.errors.cash_account_id }}</div>
                    <input v-model="capitalForm.date" type="date" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="capitalForm.errors.date" class="text-sm text-red-600">{{ capitalForm.errors.date }}</div>
                    <input v-model="capitalForm.notes" placeholder="Notes" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="capitalForm.errors.notes" class="text-sm text-red-600">{{ capitalForm.errors.notes }}</div>
                    <button class="w-full rounded bg-black px-3 py-1.5 text-sm text-white disabled:opacity-50" :disabled="capitalForm.processing" @click="submitCapital">
                        Record capital in
                    </button>
                </div>

                <div v-if="canPay" class="space-y-2 rounded-xl border p-4">
                    <h3 class="font-medium">Opening balance / adjustment</h3>
                    <p class="text-xs text-gray-500">
                        Changes what is owed without moving any cash. Positive = extra owed to the investor (e.g. an opening balance).
                        Negative = already repaid, e.g. money paid back before go-live.
                    </p>
                    <input v-model="adjustForm.amount" type="number" step="0.01" placeholder="Amount (e.g. -5000)" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="adjustForm.errors.amount" class="text-sm text-red-600">{{ adjustForm.errors.amount }}</div>
                    <input v-model="adjustForm.date" type="date" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="adjustForm.errors.date" class="text-sm text-red-600">{{ adjustForm.errors.date }}</div>
                    <input v-model="adjustForm.notes" placeholder="Notes" class="w-full rounded border p-1.5 text-sm" />
                    <div v-if="adjustForm.errors.notes" class="text-sm text-red-600">{{ adjustForm.errors.notes }}</div>
                    <button class="w-full rounded bg-black px-3 py-1.5 text-sm text-white disabled:opacity-50" :disabled="adjustForm.processing" @click="submitAdjust">
                        Record adjustment
                    </button>
                </div>
            </div>

            <div class="rounded-xl border">
                <h3 class="border-b p-3 font-medium">Sales by product{{ ranged ? " (period)" : "" }}</h3>
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="p-2">Product</th>
                            <th class="p-2 text-right">Qty</th>
                            <th class="p-2 text-right">Revenue</th>
                            <th class="p-2 text-right">Cost</th>
                            <th class="p-2 text-right">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in products" :key="(p.product_id ?? 'x') + p.name" class="border-t">
                            <td class="p-2">{{ p.name }}</td>
                            <td class="p-2 text-right">{{ p.qty }}</td>
                            <td class="p-2 text-right">{{ money(p.revenue) }}</td>
                            <td class="p-2 text-right">{{ money(p.cost) }}</td>
                            <td class="p-2 text-right">{{ money(p.profit) }}</td>
                        </tr>
                        <tr v-if="!products.length"><td colspan="5" class="p-3 text-gray-500">No sales.</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="rounded-xl border">
                <h3 class="border-b p-3 font-medium">Statement (all time)</h3>
                <div class="grid gap-3 border-b p-3 sm:grid-cols-5">
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Invested (cash in)</p><p class="font-semibold">{{ money(stmtTotals.invested) }}</p></div>
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Bought stock</p><p class="font-semibold">{{ money(stmtTotals.bought) }}</p></div>
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Sold (revenue)</p><p class="font-semibold">{{ money(stmtTotals.sold) }}</p></div>
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Profit</p><p class="font-semibold">{{ money(stmtTotals.profit) }}</p></div>
                    <div class="rounded-xl border p-3"><p class="text-xs text-gray-500">Stock still unsold</p><p class="font-semibold">{{ money(report.in_stock_cost) }}</p></div>
                </div>
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="p-2">Date</th>
                            <th class="p-2">Type</th>
                            <th class="p-2">Ref</th>
                            <th class="p-2">Description</th>
                            <th class="p-2 text-right">Qty</th>
                            <th class="p-2 text-right">Money in</th>
                            <th class="p-2 text-right">Stock bought</th>
                            <th class="p-2 text-right">Sold (revenue)</th>
                            <th class="p-2 text-right">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in statement" :key="i" class="border-t">
                            <td class="p-2">{{ r.date }}</td>
                            <td class="p-2"><span class="rounded px-1.5 py-0.5 text-xs" :class="kindClasses[r.kind]">{{ kindLabels[r.kind] }}</span></td>
                            <td class="p-2">{{ r.ref }}</td>
                            <td class="p-2">{{ r.description }}</td>
                            <td class="p-2 text-right">{{ r.qty ?? "—" }}</td>
                            <td class="p-2 text-right">{{ r.money_in ? money(r.money_in) : "—" }}</td>
                            <td class="p-2 text-right">{{ r.money_out ? money(r.money_out) : "—" }}</td>
                            <td class="p-2 text-right">{{ r.kind === "sale" ? money(r.amount) : "—" }}</td>
                            <td class="p-2 text-right">{{ r.profit !== null ? money(r.profit) : "—" }}</td>
                        </tr>
                        <tr v-if="!statement.length"><td colspan="9" class="p-3 text-gray-500">No activity yet: no investments, purchases or sales for this {{ funder.is_owner ? "owner" : "investor" }}.</td></tr>
                    </tbody>
                    <tfoot v-if="statement.length" class="border-t font-semibold">
                        <tr>
                            <td class="p-2" colspan="5">Totals</td>
                            <td class="p-2 text-right">{{ money(stmtTotals.invested) }}</td>
                            <td class="p-2 text-right">{{ money(stmtTotals.bought) }}</td>
                            <td class="p-2 text-right">{{ money(stmtTotals.sold) }}</td>
                            <td class="p-2 text-right">{{ money(stmtTotals.profit) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="rounded-xl border">
                <h3 class="border-b p-3 font-medium">Ledger (all time)</h3>
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="p-2">Date</th>
                            <th class="p-2">Type</th>
                            <th class="p-2 text-right">Amount</th>
                            <th class="p-2">Cash account</th>
                            <th class="p-2">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="e in ledger" :key="e.id" class="border-t">
                            <td class="p-2">{{ e.date }}</td>
                            <td class="p-2">{{ typeLabels[e.type] ?? e.type }}</td>
                            <td class="p-2 text-right">{{ money(e.amount) }}</td>
                            <td class="p-2">{{ e.cash_account ?? "—" }}</td>
                            <td class="p-2">{{ e.notes }}</td>
                        </tr>
                        <tr v-if="!ledger.length"><td colspan="5" class="p-3 text-gray-500">No entries yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
