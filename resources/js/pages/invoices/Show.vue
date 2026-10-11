<script setup lang="ts">
import { formatDateTime, formatStatus } from '@/lib/utils';
import { Head, Link, router } from "@inertiajs/vue3";
import axios from "axios";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";

const props = defineProps<{
    invoice: any; walink: string; printJobs: any[];
    fulfillment: string;
    couriers: { id: number; code: string; name: string; driver: string }[];
    shipments: any[];
    preorder?: { held: number; default: string; cashAccounts: { id: number; name: string }[]; targets: { id: number; invoice_id: string; grand_total: number }[] } | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: "/dashboard" },
    { title: "Invoices", href: "/invoices" },
    { title: "View", href: `/invoices/${props.invoice.id}` },
];


function destroyInvoice() {
    if (!confirm("Delete this invoice?")) return;
    router.delete(`/invoices/${props.invoice.id}`);
}

/** Fulfillment actions (Day 50): state machine lives on the server, we only post transitions. */
const { t } = useI18n();
const tab = ref<"details" | "shipments">("details");
const shipOpen = ref(false);
const reasonAction = ref<"return" | "cancel" | null>(null);
const reason = ref("");
// Pre-order cancel (Day 63): staff choose what happens to the deposit; anything but the policy default needs a reason.
const depositOpen = ref(false);
const depositForm = ref({ amount: "" as number | string, method: "cash", cash_account_id: null as number | null });
const canDeposit = computed(() => !!props.preorder && Number(depositForm.value.amount) > 0 && Number(depositForm.value.amount) <= Number(props.invoice.due_amount) + 0.001 && !busy.value);
function openDeposit() {
    depositForm.value = { amount: props.invoice.due_amount > 0 ? Number(props.invoice.due_amount) : "", method: "cash", cash_account_id: props.preorder?.cashAccounts[0]?.id ?? null };
    depositOpen.value = true;
}
function submitDeposit() {
    if (!canDeposit.value) return;
    post(route("invoices.preorder-deposit", props.invoice.id), depositForm.value, () => (depositOpen.value = false));
}
const preCancelOpen = ref(false);
const preChoice = ref<"refund" | "credit" | "transfer">("refund");
const preReason = ref("");
const preAccount = ref<number | null>(null);
const preTarget = ref<number | null>(null);
const overridden = computed(() => !!props.preorder && preChoice.value !== props.preorder.default);
const canPreCancel = computed(() => {
    if (!props.preorder || busy.value) return false;
    if (overridden.value && !preReason.value.trim()) return false;
    if (props.preorder.held <= 0) return true;
    return preChoice.value === "refund" ? !!preAccount.value : preChoice.value === "transfer" ? !!preTarget.value : true;
});
function openPreCancel() {
    preChoice.value = (props.preorder?.default as "refund" | "credit" | "transfer") ?? "refund";
    preAccount.value = props.preorder?.cashAccounts[0]?.id ?? null;
    preTarget.value = props.preorder?.targets[0]?.id ?? null;
    preReason.value = "";
    preCancelOpen.value = true;
}
function submitPreCancel() {
    if (!canPreCancel.value) return;
    post(route("invoices.preorder-cancel", props.invoice.id), {
        choice: preChoice.value, reason: preReason.value, cash_account_id: preChoice.value === "refund" ? preAccount.value : null,
        target_invoice_id: preChoice.value === "transfer" ? preTarget.value : null,
    }, () => (preCancelOpen.value = false));
}
const busy = ref(false);
const shipForm = ref({
    courier_id: null as number | null,
    cod_amount: props.invoice.cod ?? 0,
    cost: "" as number | string,
    options: { recipient_city: "", recipient_zone: "", recipient_area: "" } as Record<string, any>,
});
const selectedCourier = computed(() => props.couriers.find((c) => c.id === shipForm.value.courier_id));
const needsArea = computed(() => ["pathao", "carrybee"].includes(selectedCourier.value?.driver ?? ""));

type Opt = { id: number; name: string };
const geo = ref<{ cities: Opt[]; zones: Opt[]; areas: Opt[] }>({ cities: [], zones: [], areas: [] });
const isPathao = computed(() => selectedCourier.value?.driver === "pathao");
const norm = (rows: any[], idKey: string, nameKey: string): Opt[] => (rows ?? []).map((r) => ({ id: r[idKey], name: r[nameKey] }));
async function loadGeo(level: "cities" | "zones" | "areas") {
    const o = shipForm.value.options;
    const p = isPathao.value;
    const url =
        level === "cities" ? route(p ? "pathao.cities" : "carrybee.cities")
        : level === "zones" ? route(p ? "pathao.zones" : "carrybee.zones", o.recipient_city)
        : p ? route("pathao.areas", o.recipient_zone) : route("carrybee.areas", [o.recipient_city, o.recipient_zone]);
    const key = level === "cities" ? ["city_id", "city_name"] : level === "zones" ? ["zone_id", "zone_name"] : ["area_id", "area_name"];
    try {
        const { data } = await axios.get(url);
        geo.value[level] = p ? norm(data.data, key[0], key[1]) : norm(data.data, "id", "name");
    } catch {
        geo.value[level] = []; // dialog falls back to typing the id
    }
}
watch(selectedCourier, () => {
    geo.value = { cities: [], zones: [], areas: [] };
    shipForm.value.options = { recipient_city: "", recipient_zone: "", recipient_area: "" };
    needsArea.value && loadGeo("cities");
});
watch(() => shipForm.value.options.recipient_city, (c) => {
    shipForm.value.options.recipient_zone = "";
    shipForm.value.options.recipient_area = "";
    geo.value.zones = [];
    geo.value.areas = [];
    c && loadGeo("zones");
});
watch(() => shipForm.value.options.recipient_zone, (z) => {
    shipForm.value.options.recipient_area = "";
    geo.value.areas = [];
    z && loadGeo("areas");
});

function post(url: string, data: Record<string, any> = {}, onSuccess?: () => void) {
    busy.value = true;
    router.post(url, data, { preserveScroll: true, onSuccess, onFinish: () => (busy.value = false) });
}
function transition(action: "start" | "deliver") {
    post(route("invoices.fulfillment", [props.invoice.id, action]));
}
function submitReason() {
    if (!reasonAction.value || !reason.value.trim()) return;
    post(route("invoices.fulfillment", [props.invoice.id, reasonAction.value]), { reason: reason.value }, () => {
        reasonAction.value = null;
        reason.value = "";
    });
}
function submitShip() {
    if (!shipForm.value.courier_id) return;
    const { options, cost, ...rest } = shipForm.value;
    const opts = Object.fromEntries(Object.entries(options).filter(([, v]) => v !== ""));
    post(route("invoices.ship", props.invoice.id), { ...rest, cost: cost === "" ? null : cost, options: opts }, () => (shipOpen.value = false));
}
function trackShipment(id: number) {
    post(route("shipments.track", id));
}

const trackingRefreshing = ref(false);
function refreshTracking() {
    trackingRefreshing.value = true;
    router.post(
        route("invoices.refresh-tracking", props.invoice.id),
        {},
        { preserveScroll: true, onFinish: () => (trackingRefreshing.value = false) }
    );
}

type PrintStatus = "idle" | "printing" | "success" | "error";
const slipStatus         = ref<PrintStatus>("idle");
const logoStatus         = ref<PrintStatus>("idle");
const instructionStatus  = ref<PrintStatus>("idle");
const combinedStatus     = ref<PrintStatus>("idle");
const printMessage = ref("");

function queuePrint(type: "packaging-slip" | "logo" | "instruction" | "combined") {
    const status = type === "logo" ? logoStatus : type === "instruction" ? instructionStatus : type === "combined" ? combinedStatus : slipStatus;
    status.value = "printing";
    printMessage.value = "";
    router.post(
        route("invoices.print-jobs.store", props.invoice.id),
        { type },
        {
            preserveScroll: true,
            onSuccess: () => {
                status.value = "success";
                printMessage.value = "Print job queued.";
            },
            onError: () => {
                status.value = "error";
                printMessage.value = "Print queue failed.";
            },
            onFinish: () => {
                setTimeout(() => { status.value = "idle"; printMessage.value = ""; }, 4000);
            },
        }
    );
}

function retryPrintJob(printJobId: number) {
    router.post(route("print-jobs.retry", printJobId), {}, { preserveScroll: true });
}

let printJobsPoll: number | undefined;

onMounted(() => {
    printJobsPoll = window.setInterval(() => {
        router.reload({ only: ["printJobs"], preserveScroll: true });
    }, 5000);
});

onBeforeUnmount(() => {
    if (printJobsPoll) window.clearInterval(printJobsPoll);
});

/** Print modal */
const printOpen = ref(false);
const printTitle = ref("Print");
const printUrl = ref<string>("");

function openPrint(type: "instruction" | "logo" | "packaging-slip") {
    printOpen.value = true;
    const bust = `?v=${Date.now()}`;

    if (type === "instruction") {
        printTitle.value = "Instruction & Payslip";
        printUrl.value = `/invoices/${props.invoice.id}/print/instruction-pdf${bust}`;
    } else if (type === "logo") {
        printTitle.value = "Print Logo";
        printUrl.value = `/invoices/${props.invoice.id}/print/logo-pdf${bust}`;
    } else {
        printTitle.value = "Print Packaging Slip";
        printUrl.value = `/invoices/${props.invoice.id}/print/packaging-slip${bust}`;
    }
}

function closePrint() {
    printOpen.value = false;
    printUrl.value = "";
}

function doPrint() {
    const iframe = document.getElementById("print-frame") as HTMLIFrameElement | null;
    if (!iframe?.contentWindow) return;
    iframe.contentWindow.focus();
    iframe.contentWindow.print();
}
</script>

<template>
    <Head title="Invoice Details" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="p-4">
            <!-- Flash messages are shown as toasts by AppLayout -->
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Invoice #{{ props.invoice.id }}</h2>

                <div class="flex flex-wrap gap-3">
                    <span class="rounded-lg bg-blue-50 px-4 py-2 text-sm font-medium text-blue-800 dark:bg-blue-900/40 dark:text-blue-200">
                        {{ t(`fulfillment.status.${fulfillment}`) }}
                    </span>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button :disabled="busy" class="rounded-lg bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                                {{ t('fulfillment.action') }}
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem v-if="['confirmed', 'ready'].includes(fulfillment)" @select="transition('start')">{{ t('fulfillment.moveToFulfillment') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="fulfillment === 'fulfilling'" @select="shipOpen = true">{{ t('fulfillment.ship') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="fulfillment === 'shipped'" @select="transition('deliver')">{{ t('fulfillment.markDelivered') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="['shipped', 'delivered'].includes(fulfillment)" @select="reasonAction = 'return'">{{ t('fulfillment.return') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="['confirmed', 'fulfilling'].includes(fulfillment)" @select="reasonAction = 'cancel'">{{ t('fulfillment.cancel') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="preorder && Number(invoice.due_amount) > 0" @select="openDeposit">{{ t('preorder.deposit.add') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="preorder" @select="openPreCancel">{{ t('fulfillment.cancel') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="['returned', 'cancelled'].includes(fulfillment)" disabled>{{ t('fulfillment.noActions') }}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <Link v-if="['shipped', 'delivered'].includes(fulfillment)" :href="route('sale-returns.create', { invoice: invoice.id })" class="rounded-lg border px-3 py-2 text-sm">{{ t('saleReturns.button') }}</Link>
                    <button v-if="invoice.stead_fast_id || invoice.pathao_consignment_id || invoice.carrybee_consignment_id" :disabled="trackingRefreshing" class="rounded-lg border px-3 py-2 text-sm disabled:opacity-50" @click="refreshTracking">
                        {{ trackingRefreshing ? t('fulfillment.refreshing') : t('fulfillment.refreshStatus') }}
                    </button>
                    <!-- Direct USB Print: Packaging Slip (3×4 in) -->
                    <button
                        :disabled="slipStatus === 'printing'"
                        :class="[
                            'rounded-lg px-4 py-2 text-white font-medium transition disabled:opacity-50',
                            slipStatus === 'success' ? 'bg-green-600' : slipStatus === 'error' ? 'bg-red-600' : 'bg-purple-600 hover:bg-purple-700'
                        ]"
                        @click="queuePrint('packaging-slip')"
                    >
                        {{ slipStatus === 'printing' ? 'Printing…' : slipStatus === 'success' ? '✓ Printed' : slipStatus === 'error' ? '✗ Failed' : '🖨 Print Slip' }}
                    </button>

                    <!-- Direct USB Print: Logo (2×2.99 in) -->
                    <button
                        :disabled="logoStatus === 'printing'"
                        :class="[
                            'rounded-lg px-4 py-2 text-white font-medium transition disabled:opacity-50',
                            logoStatus === 'success' ? 'bg-green-600' : logoStatus === 'error' ? 'bg-red-600' : 'bg-indigo-600 hover:bg-indigo-700'
                        ]"
                        @click="queuePrint('logo')"
                    >
                        {{ logoStatus === 'printing' ? 'Printing…' : logoStatus === 'success' ? '✓ Printed' : logoStatus === 'error' ? '✗ Failed' : '🖨 Print Logo' }}
                    </button>

                    <!-- Direct USB Print: Instruction Receipt (80mm POS) -->
                    <button
                        :disabled="instructionStatus === 'printing'"
                        :class="[
                            'rounded-lg px-4 py-2 text-white font-medium transition disabled:opacity-50',
                            instructionStatus === 'success' ? 'bg-green-600' : instructionStatus === 'error' ? 'bg-red-600' : 'bg-teal-600 hover:bg-teal-700'
                        ]"
                        @click="queuePrint('instruction')"
                    >
                        {{ instructionStatus === 'printing' ? 'Printing…' : instructionStatus === 'success' ? '✓ Printed' : instructionStatus === 'error' ? '✗ Failed' : '🖨 Print Receipt' }}
                    </button>

                    <!-- Direct USB Print: Combined (Logo page + Receipt page, auto-cut each) -->
                    <button
                        :disabled="combinedStatus === 'printing'"
                        :class="[
                            'rounded-lg px-4 py-2 text-white font-medium transition disabled:opacity-50',
                            combinedStatus === 'success' ? 'bg-green-600' : combinedStatus === 'error' ? 'bg-red-600' : 'bg-orange-600 hover:bg-orange-700'
                        ]"
                        @click="queuePrint('combined')"
                    >
                        {{ combinedStatus === 'printing' ? 'Printing…' : combinedStatus === 'success' ? '✓ Printed' : combinedStatus === 'error' ? '✗ Failed' : '🖨 Print All' }}
                    </button>

                    <span v-if="printMessage" class="text-xs" :class="slipStatus === 'error' || logoStatus === 'error' ? 'text-red-600' : 'text-green-600'">
                        {{ printMessage }}
                    </span>

                    <!-- NEW PRINT BUTTONS -->
                    <button class="rounded-lg border px-3 py-2" @click="openPrint('instruction')">
                        Print Instruction &amp; Payslip
                    </button>
                    <button class="rounded-lg border px-3 py-2" @click="openPrint('logo')">
                        Print Logos
                    </button>
                    <button class="rounded-lg border px-3 py-2" @click="openPrint('packaging-slip')">
                        Print Packaging Slip
                    </button>
                    <a
                        v-if="walink"
                        :href="walink"
                        target="_blank"
                        class="rounded-lg bg-green-600 px-4 py-2 text-white font-medium hover:bg-green-700 transition"
                    >
                        Notify Delivery Man
                    </a>

                    <Link :href="`/invoices/${props.invoice.id}/edit`" class="underline">Edit</Link>
                    <button class="text-red-600 underline" @click="destroyInvoice">Delete</button>
                    <Link href="/invoices" class="underline">Back</Link>
                </div>
            </div>

            <Dialog :open="shipOpen" @update:open="shipOpen = $event">
                <DialogContent>
                    <DialogHeader><DialogTitle>{{ t('fulfillment.chooseCourier') }}</DialogTitle></DialogHeader>
                    <div class="grid gap-3 text-sm">
                        <p v-if="!couriers.length" class="text-muted-foreground">{{ t('fulfillment.noCouriers') }}</p>
                        <label v-for="c in couriers" :key="c.id" class="flex items-center gap-2 rounded border p-2">
                            <input v-model="shipForm.courier_id" type="radio" :value="c.id" /> {{ c.name }}
                        </label>
                        <label class="grid gap-1">{{ t('fulfillment.codAmount') }}
                            <input v-model="shipForm.cod_amount" type="number" min="0" step="0.01" class="rounded border px-2 py-1" />
                        </label>
                        <label class="grid gap-1">{{ t('fulfillment.cost') }}
                            <input v-model="shipForm.cost" type="number" min="0" step="0.01" class="rounded border px-2 py-1" />
                        </label>
                        <template v-if="needsArea">
                            <label class="grid gap-1">{{ t('fulfillment.cityId') }}
                                <select v-if="geo.cities.length" v-model="shipForm.options.recipient_city" class="rounded border px-2 py-1">
                                    <option value="">-</option>
                                    <option v-for="o in geo.cities" :key="o.id" :value="o.id">{{ o.name }}</option>
                                </select>
                                <input v-else v-model="shipForm.options.recipient_city" type="number" class="rounded border px-2 py-1" />
                            </label>
                            <label class="grid gap-1">{{ t('fulfillment.zoneId') }}
                                <select v-if="geo.zones.length" v-model="shipForm.options.recipient_zone" class="rounded border px-2 py-1">
                                    <option value="">-</option>
                                    <option v-for="o in geo.zones" :key="o.id" :value="o.id">{{ o.name }}</option>
                                </select>
                                <input v-else v-model="shipForm.options.recipient_zone" type="number" class="rounded border px-2 py-1" />
                            </label>
                            <label class="grid gap-1">{{ t('fulfillment.areaId') }}
                                <select v-if="geo.areas.length" v-model="shipForm.options.recipient_area" class="rounded border px-2 py-1">
                                    <option value="">-</option>
                                    <option v-for="o in geo.areas" :key="o.id" :value="o.id">{{ o.name }}</option>
                                </select>
                                <input v-else v-model="shipForm.options.recipient_area" type="number" class="rounded border px-2 py-1" />
                            </label>
                        </template>
                    </div>
                    <DialogFooter>
                        <button class="rounded-lg border px-4 py-2" @click="shipOpen = false">{{ t('fulfillment.close') }}</button>
                        <button :disabled="busy || !shipForm.courier_id" class="rounded-lg bg-blue-600 px-4 py-2 text-white disabled:opacity-50" @click="submitShip">{{ t('fulfillment.bookAndShip') }}</button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog v-if="preorder" :open="depositOpen" @update:open="(o: boolean) => (depositOpen = o)">
                <DialogContent>
                    <DialogHeader><DialogTitle>{{ t('preorder.deposit.add') }}</DialogTitle></DialogHeader>
                    <p class="text-sm">{{ t('preorder.deposit.balance', { n: Number(invoice.due_amount).toFixed(2) }) }}</p>
                    <label class="grid gap-1 text-sm">{{ t('preorder.deposit.amount') }}<input v-model="depositForm.amount" type="number" min="0.01" step="0.01" class="bg-background rounded border p-2" /></label>
                    <label class="grid gap-1 text-sm">{{ t('preorder.deposit.method') }}
                        <select v-model="depositForm.method" class="bg-background rounded border p-2"><option v-for="m in ['cash', 'bkash', 'nagad', 'bank']" :key="m" :value="m">{{ t(`sales.${m}`) }}</option></select>
                    </label>
                    <label class="grid gap-1 text-sm">{{ t('preorder.deposit.account') }}
                        <select v-model="depositForm.cash_account_id" class="bg-background rounded border p-2"><option :value="null">{{ t('sales.noAccount') }}</option><option v-for="a in preorder.cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
                    </label>
                    <DialogFooter>
                        <button class="rounded-lg border px-4 py-2" @click="depositOpen = false">{{ t('fulfillment.close') }}</button>
                        <button :disabled="!canDeposit" class="rounded-lg bg-blue-600 px-4 py-2 text-white disabled:opacity-50" @click="submitDeposit">{{ t('fulfillment.confirm') }}</button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog v-if="preorder" :open="preCancelOpen" @update:open="(o: boolean) => (preCancelOpen = o)">
                <DialogContent>
                    <DialogHeader><DialogTitle>{{ t('preorder.cancel.title') }}</DialogTitle></DialogHeader>
                    <p class="text-sm">{{ t('preorder.cancel.held', { n: Number(preorder.held).toFixed(2) }) }}</p>
                    <fieldset class="grid gap-1 text-sm">
                        <label v-for="c in ['refund', 'credit', 'transfer']" :key="c" class="flex items-center gap-2">
                            <input v-model="preChoice" type="radio" :value="c" /> {{ t(`preorder.policy.rules.${c}`) }}
                            <span v-if="c === preorder.default" class="bg-muted rounded-full border px-2 text-xs">{{ t('preorder.cancel.default') }}</span>
                        </label>
                    </fieldset>
                    <select v-if="preChoice === 'refund' && preorder.held > 0" v-model="preAccount" class="bg-background rounded border p-2 text-sm" :aria-label="t('preorder.cancel.account')">
                        <option :value="null">{{ t('preorder.cancel.account') }}</option>
                        <option v-for="a in preorder.cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                    <template v-if="preChoice === 'transfer' && preorder.held > 0">
                        <select v-if="preorder.targets.length" v-model="preTarget" class="bg-background rounded border p-2 text-sm" :aria-label="t('preorder.cancel.target')">
                            <option :value="null">{{ t('preorder.cancel.target') }}</option>
                            <option v-for="x in preorder.targets" :key="x.id" :value="x.id">{{ x.invoice_id }} · ৳{{ x.grand_total }}</option>
                        </select>
                        <p v-else class="text-sm text-red-600">{{ t('preorder.cancel.noTargets') }}</p>
                    </template>
                    <label class="grid gap-1 text-sm">{{ overridden ? t('preorder.cancel.reasonRequired') : t('fulfillment.reason') }}
                        <textarea v-model="preReason" rows="3" class="rounded border px-2 py-1"></textarea>
                    </label>
                    <DialogFooter>
                        <button class="rounded-lg border px-4 py-2" @click="preCancelOpen = false">{{ t('fulfillment.close') }}</button>
                        <button :disabled="!canPreCancel" class="rounded-lg bg-red-600 px-4 py-2 text-white disabled:opacity-50" @click="submitPreCancel">{{ t('fulfillment.confirm') }}</button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog :open="reasonAction !== null" @update:open="(o: boolean) => !o && (reasonAction = null)">
                <DialogContent>
                    <DialogHeader><DialogTitle>{{ reasonAction ? t(`fulfillment.${reasonAction}`) : '' }}</DialogTitle></DialogHeader>
                    <label class="grid gap-1 text-sm">{{ t('fulfillment.reason') }}
                        <textarea v-model="reason" rows="3" class="rounded border px-2 py-1"></textarea>
                    </label>
                    <DialogFooter>
                        <button class="rounded-lg border px-4 py-2" @click="reasonAction = null">{{ t('fulfillment.close') }}</button>
                        <button :disabled="busy || !reason.trim()" class="rounded-lg bg-red-600 px-4 py-2 text-white disabled:opacity-50" @click="submitReason">{{ t('fulfillment.confirm') }}</button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div class="mb-3 flex gap-2 text-sm">
                <button :class="['rounded-lg border px-3 py-1', tab === 'details' && 'bg-muted font-medium']" @click="tab = 'details'">{{ t('fulfillment.details') }}</button>
                <button :class="['rounded-lg border px-3 py-1', tab === 'shipments' && 'bg-muted font-medium']" @click="tab = 'shipments'">{{ t('fulfillment.shipments') }} ({{ shipments.length }})</button>
            </div>

            <div v-show="tab === 'shipments'" class="mb-4 rounded-xl border p-4 text-sm">
                <p v-if="!shipments.length" class="text-muted-foreground">{{ t('fulfillment.noShipments') }}</p>
                <table v-else class="w-full text-left">
                    <thead><tr class="text-muted-foreground">
                        <th class="py-1">{{ t('fulfillment.courier') }}</th><th>{{ t('fulfillment.tracking') }}</th><th>{{ t('fulfillment.statusLabel') }}</th><th>{{ t('fulfillment.codAmount') }}</th><th>{{ t('fulfillment.cost') }}</th><th></th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="s in shipments" :key="s.id" class="border-t">
                            <td class="py-1">{{ s.courier?.name }}</td>
                            <td>{{ s.tracking_code }}</td>
                            <td>{{ formatStatus(s.status) }}</td>
                            <td>{{ s.cod_amount }}</td>
                            <td>{{ s.cost ?? '-' }}</td>
                            <td><button :disabled="busy" class="underline" @click="trackShipment(s.id)">{{ t('fulfillment.refreshTracking') }}</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Your existing details card -->
            <div v-show="tab === 'details'" class="rounded-xl border  p-4 text-sm">
                <div class="grid gap-3 md:grid-cols-2">
                    <div><span class="font-medium">Invoice:</span> {{ invoice.invoice_id }}</div>
                    <div><span class="font-medium">Courier:</span> {{ invoice.courier ?? "-" }}</div>
                    <div><span class="font-medium">SteadFast ID:</span> {{ invoice.stead_fast_id ?? "-" }}</div>
                    <div><span class="font-medium">Pathao Consignment ID:</span> {{ invoice.pathao_consignment_id ?? "-" }}</div>
                    <div><span class="font-medium">Carrybee Consignment ID:</span> {{ invoice.carrybee_consignment_id ?? "-" }}</div>
                    <div><span class="font-medium">Delivery Status:</span> {{ formatStatus(invoice.delivery_status) }}</div>
                    <div><span class="font-medium">Weight:</span> {{ invoice.wgt }}</div>
                    <div><span class="font-medium">COD:</span> {{ invoice.cod }}</div>
                    <div><span class="font-medium">Name:</span> {{ invoice.name }}</div>
                    <div><span class="font-medium">Phone:</span> {{ invoice.phone }}</div>
                    <div v-if="invoice.customer">
                        <span class="font-medium">Customer:</span>
                        <Link :href="route('customers.show', invoice.customer.id)" class="underline">
                            {{ invoice.customer.name }}
                        </Link>
                    </div>
                    <div v-if="invoice.order_note">
                        <span class="font-medium">Order Note:</span>
                        <Link :href="route('order-notes.show', invoice.order_note.id)" class="underline">
                            #{{ invoice.order_note.id }}
                        </Link>
                    </div>
                    <div class="md:col-span-2"><span class="font-medium">Address:</span> {{ invoice.address }}</div>
                    <div class="md:col-span-2">
                        <span class="font-medium">Instruction:</span>
                        <div class="mt-1 whitespace-pre-wrap text-foreground">{{ invoice.instruction ?? "-" }}</div>
                    </div>
                </div>
            </div>

            <div class="mt-4 rounded-xl border p-4 text-sm">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-semibold">Recent Print Jobs</h3>
                    <span class="text-xs text-muted-foreground">Server printer: {{ printJobs[0]?.printer_name ?? "not queued yet" }}</span>
                </div>

                <div v-if="!printJobs.length" class="text-muted-foreground">
                    No print jobs for this invoice yet.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full">
                        <thead class="border-b">
                        <tr>
                            <th class="p-2 text-left">#</th>
                            <th class="p-2 text-left">Type</th>
                            <th class="p-2 text-left">Status</th>
                            <th class="p-2 text-left">Queued</th>
                            <th class="p-2 text-left">Error</th>
                            <th class="p-2 text-left">Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr v-for="job in printJobs" :key="job.id" class="border-b">
                            <td class="p-2">{{ job.id }}</td>
                            <td class="p-2">{{ job.type }}</td>
                            <td class="p-2">
                                <span
                                    class="rounded px-2 py-1 text-xs font-medium"
                                    :class="{
                                        'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-200': job.status === 'queued',
                                        'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200': job.status === 'printing',
                                        'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200': job.status === 'printed',
                                        'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200': job.status === 'failed',
                                    }"
                                >
                                    {{ job.status }}
                                </span>
                            </td>
                            <td class="p-2">{{ job.queued_at ?? "-" }}</td>
                            <td class="max-w-md truncate p-2 text-red-600">{{ job.error ?? "-" }}</td>
                            <td class="p-2">
                                <button
                                    v-if="job.status === 'failed'"
                                    class="underline"
                                    @click="retryPrintJob(job.id)"
                                >
                                    Retry
                                </button>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- PRINT MODAL -->
            <div
                v-if="printOpen"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4"
                @click.self="closePrint"
            >
                <div class="w-full max-w-4xl rounded-xl bg-black text-white shadow-lg">
                    <div class="flex items-center justify-between border-b p-3">
                        <div class="font-semibold">{{ printTitle }}</div>
                        <div class="flex gap-2">
                            <button class="rounded-lg border px-3 py-1" @click="doPrint">Print</button>
                            <button class="rounded-lg border px-3 py-1" @click="closePrint">Close</button>
                        </div>
                    </div>

                    <div class="p-3 bg-white">
                        <iframe
                            id="print-frame"
                            :src="printUrl"
                            class="h-[70vh] w-full rounded-lg border"
                        />
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
