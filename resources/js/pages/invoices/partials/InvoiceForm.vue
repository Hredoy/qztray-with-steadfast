<script setup lang="ts">
import { computed, ref, watch } from "vue";
import axios from "axios";
import { useI18n } from "vue-i18n";
import SaleLines from "./SaleLines.vue";
import CustomerCombobox from "@/components/app/CustomerCombobox.vue";

const props = defineProps<{
    form: any;
    submitText?: string;
    cashAccounts?: { id: number; name: string; type: string }[];
    // Present on Create only: switches to the line-based sale form (Day 46). Edit/legacy invoices omit it.
    sale?: { tax: { rate: number; inclusive: boolean }; enforce: boolean; canEditPrice: boolean; preorder?: { enabled: boolean; depositMinPercent: number }; loyalty?: { enabled: boolean; redeem_value: number; min_redeem_points: number; max_redeem_percent: number } };
    alreadyPaid?: number;
    invoiceId?: number; // set on Edit: the customer of a saved invoice is shown but cannot be switched (ledger entries are tied to it)
    customers?: { id: number; name: string; phone: string; address?: string | null; loyalty_points?: number }[];
}>();

const { t } = useI18n();

function pickCustomer() {
    const c = props.customers?.find((x) => x.id === props.form.customer_id);
    if (!c) return;
    props.form.name = c.name;
    props.form.phone = c.phone;
    props.form.address = c.address || props.form.address;
}

const submitLabel = computed(() => props.submitText ?? "Save");

// ================= Fraud check =================
const fraudLoading = ref(false);
const fraudResult = ref<any>(null);
const fraudError = ref<string | null>(null);

let timer: number | null = null;
let lastChecked = "";
let abortCtrl: AbortController | null = null;

function normalizePhone(p: string): string {
    return (p || "").trim().replace(/[^\d+]/g, "");
}

function isReadyForCheck(p: string): boolean {
    const x = normalizePhone(p);
    const digits = x.replace(/\D/g, "");
    return digits.length === 11 || digits.length === 13;
}

async function checkFraud() {
    const phone = props.form.phone;
    if (!isReadyForCheck(phone)) return;

    const key = normalizePhone(phone);
    if (key === lastChecked) return;
    lastChecked = key;

    fraudLoading.value = true;
    fraudError.value = null;
    fraudResult.value = null;

    if (abortCtrl) abortCtrl.abort();
    abortCtrl = new AbortController();

    try {
        const res = await axios.post(
            "/api/fraud-check",
            { phone },
            { signal: abortCtrl.signal }
        );

        fraudResult.value = res.data;
        props.form.fraud_check = res.data;
        props.form.fraud_approved = !!res.data.approved;
    } catch (e: any) {
        if (e?.name === "CanceledError" || e?.code === "ERR_CANCELED") return;

        fraudError.value =
            e?.response?.data?.reason ||
            e?.response?.data?.message ||
            "Fraud check failed";

        props.form.fraud_check = null;
        props.form.fraud_approved = true; // fallback allow
    } finally {
        fraudLoading.value = false;
    }
}

function onPhoneBlur() {
    checkFraud();
}

watch(
    () => props.form.phone,
    () => {
        if (timer) window.clearTimeout(timer);
        timer = window.setTimeout(() => {
            checkFraud();
        }, 600);
    }
);

const fraudBadgeClass = computed(() => {
    if (fraudLoading.value) return "text-gray-500";
    if (fraudError.value) return "text-red-600";
    if (!fraudResult.value) return "text-gray-500";
    return fraudResult.value.approved ? "text-green-600" : "text-red-600";
});

// ================= Delivery Type + COD =================

// Ensure defaults (optional but helpful)
if (props.form.delivery_type == null) props.form.delivery_type = 2; // default Delivery
if (props.form.cod == null) props.form.cod = 0;

const isPickup = computed(() => Number(props.form.delivery_type) === 1);
const showCod = computed(() => !isPickup.value && !props.sale);
const showPaymentMethod = computed(() => isPickup.value && !props.sale);

// When Pickup → force COD = 0 and clear error
watch(
    () => props.form.delivery_type,
    (val) => {
        const type = Number(val);
        if (type === 1) {
            props.form.cod = 0;
            // clear existing cod error if any
            if (props.form?.errors) props.form.errors.cod = null;
        }
    },
    { immediate: true }
);

// Optional: tiny client-side validation for COD (server validation still needed)
const codLocalError = computed(() => {
    if (!showCod.value) return null;

    const v = props.form.cod;
    if (v === "" || v === null || typeof v === "undefined") return "COD is required";
    const n = Number(v);
    if (Number.isNaN(n)) return "COD must be a number";
    if (n < 0) return "COD must be minimum 0";
    return null;
});
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <div v-if="sale && customers" class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium">{{ t('sales.customer') }}</label>
            <CustomerCombobox v-model="form.customer_id" :customers="customers"   :walk-in-label="t('sales.walkInCustomer')" :disabled="!!invoiceId" @change="pickCustomer" />
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Name</label>
            <input v-model="form.name" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Phone</label>
            <input v-model="form.phone" class="w-full rounded-lg border p-2" @blur="onPhoneBlur" />

            <div class="mt-1 text-sm" :class="fraudBadgeClass">
                <span v-if="fraudLoading">Checking fraud…</span>
                <span v-else-if="fraudError">⚠️ {{ fraudError }}</span>

                <span v-else-if="fraudResult">
          <span v-if="fraudResult.approved">✅ {{ fraudResult.note }}</span>
          <span v-else>⛔ {{ fraudResult.reason }}</span>

          <span v-if="fraudResult.customer_stats" class="ml-2 text-xs text-gray-500">
            (S: {{ fraudResult.customer_stats.success }},
            C: {{ fraudResult.customer_stats.cancel }},
            T: {{ fraudResult.customer_stats.total }})
          </span>
        </span>

                <span v-else class="text-gray-500">Enter phone to check</span>
            </div>

            <div v-if="form.errors.phone" class="mt-1 text-sm text-red-600">
                {{ form.errors.phone }}
            </div>
        </div>

        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium">Address</label>
            <input v-model="form.address" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.address" class="mt-1 text-sm text-red-600">{{ form.errors.address }}</div>
        </div>

        <!-- ✅ Delivery Type Dropdown -->
        <div>
            <label class="mb-1 block text-sm font-medium">Delivery Type</label>
            <select v-model="form.delivery_type" class="w-full rounded-lg border bg-background p-2 text-foreground">
                <option :value="1">Pickup (Walk-in / Local Sale)</option>
                <option :value="2">Delivery</option>
            </select>
            <div v-if="form.errors.delivery_type" class="mt-1 text-sm text-red-600">
                {{ form.errors.delivery_type }}
            </div>
        </div>

        <!-- ✅ COD (only for Delivery) -->
        <div v-if="showCod">
            <label class="mb-1 block text-sm font-medium">COD</label>
            <input v-model="form.cod" type="number" min="0" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.cod" class="mt-1 text-sm text-red-600">{{ form.errors.cod }}</div>
            <div v-else-if="codLocalError" class="mt-1 text-sm text-red-600">{{ codLocalError }}</div>
        </div>

        <!-- ✅ Payment Method (only for Pickup / walk-in sales) -->
        <div v-if="showPaymentMethod">
            <label class="mb-1 block text-sm font-medium">Payment Method</label>
            <select v-model="form.payment_method" class="w-full rounded-lg border bg-background p-2 text-foreground">
                <option value="">Select payment method</option>
                <option value="cash">Cash</option>
                <option value="bkash">bKash</option>
                <option value="nagad">Nagad</option>
                <option value="bank">Bank Transfer</option>
            </select>
            <div v-if="form.errors.payment_method" class="mt-1 text-sm text-red-600">
                {{ form.errors.payment_method }}
            </div>
        </div>

        <!-- ✅ Cash Account (only for Pickup / walk-in sales, if accounts are set up) -->
        <div v-if="showPaymentMethod && cashAccounts?.length">
            <label class="mb-1 block text-sm font-medium">Deposited To</label>
            <select v-model="form.cash_account_id" class="w-full rounded-lg border bg-background p-2 text-foreground">
                <option :value="null">— Not tracked in cash ledger —</option>
                <option v-for="acc in cashAccounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
            </select>
            <div v-if="form.errors.cash_account_id" class="mt-1 text-sm text-red-600">
                {{ form.errors.cash_account_id }}
            </div>
        </div>

        <div v-if="!sale">
            <label class="mb-1 block text-sm font-medium">Total Invoice</label>
            <input v-model="form.total" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.total" class="mt-1 text-sm text-red-600">{{ form.errors.total }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Weight (KG)</label>
            <input v-model="form.wgt" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.wgt" class="mt-1 text-sm text-red-600">{{ form.errors.wgt }}</div>
        </div>

        <div v-if="!sale">
            <label class="mb-1 block text-sm font-medium">Product Instruction</label>
            <textarea v-model="form.instruction" rows="4" class="w-full rounded-lg border p-2"></textarea>
            <div v-if="form.errors.instruction" class="mt-1 text-sm text-red-600">{{ form.errors.instruction }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Delivery Notes</label>
            <textarea v-model="form.notes" rows="4" class="w-full rounded-lg border p-2"></textarea>
            <div v-if="form.errors.notes" class="mt-1 text-sm text-red-600">{{ form.errors.notes }}</div>
        </div>

        <div v-if="sale" class="md:col-span-2">
            <SaleLines :form="form" :tax="sale.tax" :enforce="sale.enforce" :can-edit-price="sale.canEditPrice" :preorder="sale.preorder" :loyalty="sale.loyalty" :customers="customers" :cash-accounts="cashAccounts" :already-paid="alreadyPaid" />
        </div>
    </div>
</template>
