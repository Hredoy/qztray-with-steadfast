<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { computed, ref } from "vue";

interface Row {
    funder_id: number;
    name: string;
    is_owner: boolean;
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
    rows: Row[];
    outstanding: Record<string, number>;
    filters: { from: string | null; to: string | null };
    totalCash: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Investors", href: route("funders.index") },
];

function money(v: number) {
    return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const from = ref(props.filters.from ?? "");
const to = ref(props.filters.to ?? "");
const ranged = computed(() => !!(props.filters.from || props.filters.to));

function owedNow(id: number) {
    return Number(props.outstanding[id] ?? 0);
}

const totalOwed = computed(() => props.rows.reduce((s, r) => s + Math.max(0, owedNow(r.funder_id)), 0));

function applyFilter() {
    router.get(route("funders.index"), { from: from.value || undefined, to: to.value || undefined }, { preserveState: true });
}

function clearFilter() {
    from.value = "";
    to.value = "";
    router.get(route("funders.index"));
}
</script>

<template>
    <Head title="Investors" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-xl font-semibold">Investors</h1>
                    <p class="text-sm text-gray-500">
                        Cash on hand: BDT {{ money(totalCash) }} · Owed to investors now: BDT {{ money(totalOwed) }} · Free cash: BDT
                        {{ money(totalCash - totalOwed) }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Link :href="route('funders.assign')" class="rounded-lg border px-4 py-2 text-sm">Assign products</Link>
                    <Link :href="route('funders.create')" class="rounded-lg bg-black px-4 py-2 text-sm text-white">+ New Investor</Link>
                </div>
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
                        Showing <strong>period figures</strong> for {{ filters.from ?? "start" }} → {{ filters.to ?? "today" }}: sales, profit,
                        dues and payments in that period only (period "Owed" can be negative). "Owed now" is always the all-time balance.
                    </template>
                    <template v-else>All-time figures.</template>
                </p>
            </div>

            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500 uppercase dark:bg-gray-900">
                        <tr>
                            <th class="p-2">Name</th>
                            <th class="p-2 text-right">Invested</th>
                            <th class="p-2 text-right">In stock</th>
                            <th class="p-2 text-right">Sold qty</th>
                            <th class="p-2 text-right">Revenue</th>
                            <th class="p-2 text-right">Profit</th>
                            <th class="p-2 text-right">Capital due</th>
                            <th class="p-2 text-right">Profit due</th>
                            <th class="p-2 text-right">Paid</th>
                            <th class="p-2 text-right">{{ ranged ? "Owed (period)" : "Owed" }}</th>
                            <th class="p-2 text-right">Owed now</th>
                            <th class="p-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.funder_id" class="border-t">
                            <td class="p-2 font-medium">
                                <Link :href="route('funders.show', r.funder_id)" class="underline">{{ r.name }}</Link>
                                <span v-if="r.is_owner" class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">owner</span>
                            </td>
                            <td class="p-2 text-right">{{ money(r.invested) }}</td>
                            <td class="p-2 text-right">{{ money(r.in_stock_cost) }}</td>
                            <td class="p-2 text-right">{{ r.sold_qty }}</td>
                            <td class="p-2 text-right">{{ money(r.revenue) }}</td>
                            <td class="p-2 text-right">{{ money(r.profit) }}</td>
                            <td class="p-2 text-right">{{ r.is_owner ? "—" : money(r.capital_due) }}</td>
                            <td class="p-2 text-right">{{ r.is_owner ? "—" : money(r.profit_due) }}</td>
                            <td class="p-2 text-right">{{ r.is_owner ? "—" : money(r.paid) }}</td>
                            <td class="p-2 text-right">{{ r.is_owner ? "—" : money(r.owed) }}</td>
                            <td class="p-2 text-right font-semibold">{{ r.is_owner ? "—" : money(owedNow(r.funder_id)) }}</td>
                            <td class="p-2 text-right">
                                <Link :href="route('funders.edit', r.funder_id)" class="text-xs underline">Edit</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="text-xs text-gray-500">
                Note: "Invested" is received quantity × the purchase line's unit cost (it excludes extra costs, discounts and tax), while
                "In stock" uses each item's average cost — the two use different cost bases and are not meant to add up.
            </p>
        </div>
    </AppLayout>
</template>
