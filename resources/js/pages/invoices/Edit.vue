<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import InvoiceForm from "./partials/InvoiceForm.vue";
import type { BreadcrumbItem } from "@/types";

const props = defineProps<{
    invoice: any;
    lineEdit?: boolean;
    lines?: any[];
    deliveryCharge?: number;
    cashAccounts?: { id: number; name: string; type: string }[];
    sale?: { tax: { rate: number; inclusive: boolean }; enforce: boolean; canEditPrice: boolean };
    customers?: { id: number; name: string; phone: string; address?: string | null; loyalty_points?: number }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Invoices", href: route("invoices.index") },
    { title: "Edit", href: route("invoices.edit", props.invoice.id) },
];

const form = useForm<Record<string, any>>({
    ...(props.lineEdit
        ? {
              customer_id: props.invoice.customer_id ?? null,
              sale_type: "normal",
              items: props.lines ?? [],
              cash_account_id: null,
              payments: [] as any[], // extra payments taken now; existing ones are kept
              order_discount: "",
              order_discount_type: "fixed",
              delivery_charge: props.deliveryCharge || "",
          }
        : {}),
    wgt: props.invoice.wgt ?? "",
    name: props.invoice.name ?? "",
    phone: props.invoice.phone ?? "",
    address: props.invoice.address ?? "",
    cod: props.invoice.cod ?? "",
    ...(props.lineEdit ? {} : { total: props.invoice.total ?? "" }),
    delivery_type: props.invoice.delivery_type ?? "",
    payment_method: props.invoice.payment_method ?? "",
    notes: props.invoice.notes ?? "",
    instruction: props.invoice.instruction ?? "",
});

function submit() {
    form.put(route("invoices.update", props.invoice.id));
}
</script>

<template>
    <Head title="Edit Invoice" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Edit Invoice #{{ props.invoice.id }}</h2>
                <Link :href="route('invoices.index')" class="underline">Back</Link>
            </div>

            <div class="rounded-xl border  p-4">
                <p v-if="lineEdit" class="mb-3 text-sm text-gray-500">
                    Add, remove or change products below. Stock reserved for this invoice is released and re-reserved to match, and the
                    totals and customer balance are adjusted. Payments already recorded ({{ Number(invoice.paid_amount || 0).toFixed(2) }}) are kept.
                </p>
                <InvoiceForm :form="form" :sale="lineEdit ? sale : undefined" :customers="lineEdit ? customers : undefined" :invoice-id="invoice.id" :cash-accounts="cashAccounts" :already-paid="Number(invoice.paid_amount || 0)" />
                <div class="mt-4 flex justify-end">
                    <button
                        class="rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50"
                        :disabled="form.processing || (lineEdit && !form.items.length)"
                        @click="submit"
                    >
                        Update
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
