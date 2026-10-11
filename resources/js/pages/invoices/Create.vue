<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import InvoiceForm from "./partials/InvoiceForm.vue";
import type { BreadcrumbItem } from "@/types";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Invoices", href: route("invoices.index") },
    { title: "Create", href: route("invoices.create") },
];

defineProps<{
    cashAccounts?: { id: number; name: string; type: string }[];
    customers?: { id: number; name: string; phone: string; address?: string | null; loyalty_points?: number }[];
    sale: { tax: { rate: number; inclusive: boolean }; enforce: boolean; canEditPrice: boolean; preorder?: { enabled: boolean; depositMinPercent: number }; loyalty?: { enabled: boolean; redeem_value: number; min_redeem_points: number; max_redeem_percent: number } };
}>();

const form = useForm({
    wgt: "0.1",
    name: "",
    phone: "",
    address: "",
    cod: "",
    customer_id: null as number | null,
    sale_type: "normal",
    coupons: [] as string[],
    redeem_points: "" as number | string,
    items: [] as any[],
    payments: [] as any[],
    order_discount: "",
    order_discount_type: "fixed",
    delivery_charge: "",
    delivery_type: "",
    payment_method: "",
    cash_account_id: null as number | null,
    total: "",
    notes: "",
    instruction: "",
});

function submit() {
    form.post(route("invoices.store"));
}
</script>

<template>
    <Head title="Create Invoice" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Create Invoice</h2>
                <Link :href="route('invoices.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border  p-4">
                <InvoiceForm :form="form" :cash-accounts="cashAccounts" :customers="customers" :sale="sale" />
                <div class="mt-4 flex justify-end gap-2">
                    <button
                        class="rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50"
                        :disabled="form.processing || !form.items.length"
                        @click="submit"
                    >
                        Create
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
