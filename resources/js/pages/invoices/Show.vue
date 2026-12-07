<script setup lang="ts">
import { formatDateTime, formatStatus } from '@/lib/utils';
import { Head, Link, router } from "@inertiajs/vue3";
import axios from "axios";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu";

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
    if (!confirm(t("fulfillment.show.confirmDelete"))) return;
    router.delete(`/invoices/${props.invoice.id}`);
}

/** Fulfillment actions (Day 50): state machine lives on the server, we only post transitions. */
const { t } = useI18n();
const isPickup = computed(() => Number(props.invoice.delivery_type) === 1);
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
function transition(action: "start" | "deliver" | "pickup") {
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

function openPrint(type: "instruction" | "logo" | "packaging-slip" | "thermal" | "a4") {
    printOpen.value = true;
    const bust = `?v=${Date.now()}`;

    if (type === "instruction") {
        printTitle.value = "Instruction & Payslip";
        printUrl.value = `/invoices/${props.invoice.id}/print/instruction-pdf${bust}`;
    } else if (type === "a4") {
        printTitle.value = "Customer Invoice (A4)";
        printUrl.value = `/invoices/${props.invoice.id}/print/document/a4${bust}`;
    } else if (type === "thermal") {
        printTitle.value = "POS Receipt (80mm)";
        printUrl.value = `/invoices/${props.invoice.id}/print/document/thermal${bust}`;
    } else if (type === "logo") {
        printTitle.value = "Print Logo";
        printUrl.value = `/invoices/${props.invoice.id}/print/logo-pdf${bust}`;
    } else {
        printTitle.value = "Print Packaging Slip";
        printUrl.value = `/invoices/${props.invoice.id}/print/packaging-slip${bust}`;
    }
}

/** Customer invoice: download + share (WhatsApp / Facebook / TikTok) with a friendly summary text. */
type ShareBundle = { text: string; pdf_url: string; download_url: string; whatsapp_url: string };
const shareBusy = ref(false);
const shareNote = ref("");

let shareCache: ShareBundle | null = null;
async function loadShare(): Promise<ShareBundle | null> {
    if (shareCache) return shareCache;
    shareBusy.value = true;
    try {
        shareCache = (await axios.get<ShareBundle>(`/invoices/${props.invoice.id}/share`)).data;
        return shareCache;
    } catch {
        shareNote.value = "Could not prepare the share link. Try again.";
        return null;
    } finally {
        shareBusy.value = false;
    }
}

onMounted(() => { void loadShare(); }); // prefetch so window.open stays inside the click gesture

function flashShare(msg: string) {
    shareNote.value = msg;
    window.setTimeout(() => (shareNote.value = ""), 4000);
}

function openWalink() {
    window.open(props.walink, "_blank", "noopener");
}

function downloadInvoice() {
    window.location.href = `/invoices/${props.invoice.id}/print/document/a4?download=1`;
}

async function copyText(text: string) {
    try { await navigator.clipboard.writeText(text); return true; } catch { return false; }
}

/** File-only sharing: native share sheet with the PDF where supported, otherwise download it + copy the message. */
async function shareInvoice(channel: "whatsapp" | "facebook" | "tiktok" | "copy" | "native") {
    const b = await loadShare();
    if (!b) return;
    if (channel === "copy") {
        flashShare((await copyText(b.text)) ? "Summary copied." : "Copy failed.");
        return;
    }
    const name = `invoice-${props.invoice.invoice_id}.pdf`;
    let file: File | null = null;
    try {
        const blob = (await axios.get(`/invoices/${props.invoice.id}/print/document/a4`, { responseType: "blob" })).data as Blob;
        file = new File([blob], name, { type: "application/pdf" });
    } catch {
        flashShare("Could not load the PDF. Try again.");
        return;
    }
    try {
        if (navigator.canShare?.({ files: [file] })) {
            await navigator.share({ files: [file], text: b.text, title: `Invoice ${props.invoice.invoice_id}` });
            return;
        }
    } catch {
        return; // share sheet dismissed
    }
    // Desktop fallback: save the file, copy the message, open the chat so the file can be attached.
    const url = URL.createObjectURL(file);
    const a = document.createElement("a");
    a.href = url;
    a.download = name;
    a.click();
    URL.revokeObjectURL(url);
    await copyText(b.text);
    const targets = { whatsapp: b.whatsapp_url, facebook: "https://www.facebook.com/messages", tiktok: "https://www.tiktok.com/messages", native: "" } as const;
    if (targets[channel]) window.open(targets[channel], "_blank", "noopener");
    flashShare("PDF downloaded and message copied — attach the PDF in the chat and paste the message.");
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

/** View-model helpers for the redesigned page (presentation only). */
const items = computed<any[]>(() => props.invoice.items ?? []);
const payments = computed<any[]>(() => props.invoice.payments ?? []);
const events = computed<any[]>(() => props.invoice.events ?? []);
const money = (v: unknown) => "৳" + Number(v ?? 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const hasConsignment = computed(() => !!(props.invoice.stead_fast_id || props.invoice.pathao_consignment_id || props.invoice.carrybee_consignment_id));
const paidPct = computed(() => {
    const total = Number(props.invoice.grand_total ?? props.invoice.total ?? 0);
    return total > 0 ? Math.max(0, Math.min(100, Math.round((Number(props.invoice.paid_amount ?? 0) / total) * 100))) : 0;
});
const paymentKey = computed(() => {
    const s = props.invoice.payment_status;
    return s === "paid" || s === "partial" ? s : "unpaid";
});
const paymentLabel = computed(() => t(`fulfillment.show.${paymentKey.value}`));
const paymentTone = computed(() => (({
    paid: "bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200",
    partial: "bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200",
    unpaid: "bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200",
}) as Record<string, string>)[paymentKey.value]);
const fulfillmentTone = computed(() => {
    if (["returned", "cancelled"].includes(props.fulfillment)) return "bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200";
    if (props.fulfillment === "delivered") return "bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200";
    return "bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200";
});
const saleTypeLabel = computed(() => t(`fulfillment.show.${props.invoice.sale_type === "preorder" ? "preorder" : isPickup.value ? "pickup" : "delivery"}`));
const paymentTypeLabel = (type: string) => t(`fulfillment.show.${["refund", "deposit"].includes(type) ? type : "payment"}`);

const steps = computed(() => isPickup.value
    ? [{ key: "confirmed", label: t("fulfillment.show.stepConfirmed") }, { key: "fulfilling", label: t("fulfillment.show.stepFulfilling") }, { key: "delivered", label: t("fulfillment.show.stepPickedUp") }]
    : [{ key: "confirmed", label: t("fulfillment.show.stepConfirmed") }, { key: "fulfilling", label: t("fulfillment.show.stepFulfilling") }, { key: "shipped", label: t("fulfillment.show.stepShipped") }, { key: "delivered", label: t("fulfillment.show.stepDelivered") }]);
const stepIndex = computed(() => {
    const i = steps.value.findIndex((s) => s.key === props.fulfillment);
    return i >= 0 ? i : 0; // pre-order / ready states sit at "confirmed"
});
const done = computed(() => props.fulfillment === "delivered");
const stopped = computed(() => ["returned", "cancelled"].includes(props.fulfillment));

/** ONE primary next-step button, derived from the server-side state. */
const primary = computed<{ label: string; run: () => void } | null>(() => {
    if (["confirmed", "ready"].includes(props.fulfillment)) return { label: t("fulfillment.moveToFulfillment"), run: () => transition("start") };
    if (props.fulfillment === "fulfilling") return isPickup.value ? { label: t("fulfillment.markPickedUp"), run: () => transition("pickup") } : { label: t("fulfillment.ship"), run: () => (shipOpen.value = true) };
    if (props.fulfillment === "shipped") return { label: t("fulfillment.markDelivered"), run: () => transition("deliver") };
    return null;
});
const destructive = computed(() => ["shipped", "delivered", "confirmed", "fulfilling"].includes(props.fulfillment) || !!props.preorder);
</script>

<template>
    <Head :title="`${t('fulfillment.show.title')} ${invoice.invoice_id ?? invoice.id}`" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-7xl space-y-4 p-4">
            <!-- Flash messages are shown as toasts by AppLayout -->

            <!-- HEADER -->
            <header class="rounded-xl border bg-card p-4 text-card-foreground shadow-sm sm:p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0 space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="truncate text-xl font-semibold tracking-tight sm:text-2xl">{{ invoice.invoice_id ?? `#${invoice.id}` }}</h1>
                            <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', fulfillmentTone]">{{ t(`fulfillment.status.${fulfillment}`) }}</span>
                            <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', paymentTone]">{{ paymentLabel }}</span>
                            <span class="inline-flex items-center rounded-full border bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">{{ saleTypeLabel }}</span>
                        </div>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="invoice.customer">
                                <Link :href="route('customers.show', invoice.customer.id)" class="font-medium text-foreground underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{{ invoice.customer.name }}</Link>
                            </template>
                            <template v-else>{{ invoice.name || '-' }}</template>
                            <span aria-hidden="true"> · </span>{{ formatDateTime(invoice.created_at) }}
                        </p>
                        <p class="text-2xl font-bold tabular-nums">{{ money(invoice.grand_total ?? invoice.total) }}</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                        <button v-if="primary" type="button" :disabled="busy" :aria-label="primary.label" class="inline-flex h-10 items-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground shadow-sm hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:opacity-50" @click="primary.run">
                            {{ primary.label }} <span aria-hidden="true">&rarr;</span>
                        </button>

                        <button type="button" :aria-label="t('fulfillment.show.downloadPdf')" class="inline-flex h-10 items-center rounded-lg border bg-background px-3 text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" @click="downloadInvoice">{{ t('fulfillment.show.downloadPdf') }}</button>

                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <button type="button" :disabled="shareBusy" :aria-label="t('fulfillment.show.send')" class="inline-flex h-10 items-center rounded-lg border bg-background px-3 text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50">{{ t('fulfillment.show.send') }} &#9662;</button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem @select="shareInvoice('whatsapp')">{{ t('fulfillment.show.whatsapp') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="shareInvoice('facebook')">{{ t('fulfillment.show.facebook') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="shareInvoice('tiktok')">{{ t('fulfillment.show.tiktok') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="shareInvoice('native')">{{ t('fulfillment.show.sharePdf') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="shareInvoice('copy')">{{ t('fulfillment.show.copySummary') }}</DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>

                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <button type="button" :aria-label="t('fulfillment.show.print')" class="inline-flex h-10 items-center rounded-lg border bg-background px-3 text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{{ t('fulfillment.show.print') }} &#9662;</button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem @select="openPrint('a4')">{{ t('fulfillment.show.printA4') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="openPrint('thermal')">{{ t('fulfillment.show.printThermal') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="openPrint('instruction')">{{ t('fulfillment.show.printInstruction') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="openPrint('packaging-slip')">{{ t('fulfillment.show.printSlip') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="openPrint('logo')">{{ t('fulfillment.show.printLogo') }}</DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem :disabled="slipStatus === 'printing'" @select="queuePrint('packaging-slip')">{{ t('fulfillment.show.usbSlip') }}</DropdownMenuItem>
                                <DropdownMenuItem :disabled="logoStatus === 'printing'" @select="queuePrint('logo')">{{ t('fulfillment.show.usbLogo') }}</DropdownMenuItem>
                                <DropdownMenuItem :disabled="instructionStatus === 'printing'" @select="queuePrint('instruction')">{{ t('fulfillment.show.usbReceipt') }}</DropdownMenuItem>
                                <DropdownMenuItem :disabled="combinedStatus === 'printing'" @select="queuePrint('combined')">{{ t('fulfillment.show.usbAll') }}</DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>

                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <button type="button" :aria-label="t('fulfillment.show.more')" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border bg-background text-base font-bold hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">&#8943;</button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="min-w-52">
                                <DropdownMenuItem @select="router.visit(`/invoices/${props.invoice.id}/edit`)">{{ t('fulfillment.show.edit') }}</DropdownMenuItem>
                                <DropdownMenuItem v-if="['shipped', 'delivered'].includes(fulfillment)" @select="router.visit(route('sale-returns.create', { invoice: invoice.id }))">{{ t('saleReturns.button') }}</DropdownMenuItem>
                                <DropdownMenuItem v-if="!isPickup && hasConsignment" :disabled="trackingRefreshing" @select="refreshTracking">{{ trackingRefreshing ? t('fulfillment.refreshing') : t('fulfillment.refreshStatus') }}</DropdownMenuItem>
                                <DropdownMenuItem v-if="walink && !isPickup" @select="openWalink">{{ t('fulfillment.show.notifyDeliveryMan') }}</DropdownMenuItem>
                                <DropdownMenuItem v-if="preorder && Number(invoice.due_amount) > 0" @select="openDeposit">{{ t('preorder.deposit.add') }}</DropdownMenuItem>
                                <DropdownMenuItem @select="router.visit('/invoices')">{{ t('fulfillment.show.back') }}</DropdownMenuItem>
                                <template v-if="destructive">
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem v-if="['shipped', 'delivered'].includes(fulfillment)" class="text-red-600 focus:text-red-600 dark:text-red-400" @select="reasonAction = 'return'">{{ t('fulfillment.return') }}</DropdownMenuItem>
                                    <DropdownMenuItem v-if="['confirmed', 'fulfilling'].includes(fulfillment)" class="text-red-600 focus:text-red-600 dark:text-red-400" @select="reasonAction = 'cancel'">{{ t('fulfillment.cancel') }}</DropdownMenuItem>
                                    <DropdownMenuItem v-if="preorder" class="text-red-600 focus:text-red-600 dark:text-red-400" @select="openPreCancel">{{ t('fulfillment.cancel') }}</DropdownMenuItem>
                                </template>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem class="text-red-600 focus:text-red-600 dark:text-red-400" @select="destroyInvoice">{{ t('fulfillment.show.delete') }}</DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                <p v-if="printMessage || shareNote" role="status" class="mt-3 text-xs" :class="slipStatus === 'error' || logoStatus === 'error' ? 'text-red-600' : 'text-green-600'">{{ printMessage || shareNote }}</p>

                <!-- STEPPER -->
                <nav class="mt-5 border-t pt-4" :aria-label="t('fulfillment.show.progress')">
                    <p v-if="stopped" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-900/30 dark:text-red-200">{{ t('fulfillment.show.stopped', { status: t(`fulfillment.status.${fulfillment}`) }) }}</p>
                    <ol v-else class="flex items-center">
                        <li v-for="(s, i) in steps" :key="s.key" class="flex items-center" :class="i < steps.length - 1 ? 'flex-1' : ''" :aria-current="i === stepIndex ? 'step' : undefined">
                            <div class="flex flex-col items-center gap-1 text-center">
                                <span :class="['flex h-8 w-8 items-center justify-center rounded-full border-2 text-xs font-bold', i < stepIndex || (i === stepIndex && done) ? 'border-primary bg-primary text-primary-foreground' : i === stepIndex ? 'border-primary bg-background text-primary ring-4 ring-primary/20' : 'border-border bg-muted text-muted-foreground']">
                                    <template v-if="i < stepIndex || (i === stepIndex && done)">&#10003;</template><template v-else>{{ i + 1 }}</template>
                                </span>
                                <span :class="['text-xs sm:text-sm', i <= stepIndex ? 'font-medium text-foreground' : 'text-muted-foreground']">{{ s.label }}</span>
                            </div>
                            <span v-if="i < steps.length - 1" :class="['mx-2 mb-5 h-0.5 flex-1 rounded', i < stepIndex ? 'bg-primary' : 'bg-border']" aria-hidden="true"></span>
                        </li>
                    </ol>
                </nav>
            </header>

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

            <div class="grid gap-4 lg:grid-cols-3">
                <!-- MAIN COLUMN -->
                <div class="space-y-4 lg:col-span-2">
                    <!-- Items -->
                    <section class="overflow-hidden rounded-xl border bg-card text-card-foreground shadow-sm">
                        <h2 class="border-b px-4 py-3 text-sm font-semibold">{{ t('fulfillment.show.items') }} <span class="text-muted-foreground">({{ items.length }})</span></h2>
                        <p v-if="!items.length" class="p-4 text-sm text-muted-foreground">{{ t('fulfillment.show.noItems') }}</p>
                        <div v-else class="overflow-x-auto">
                            <table class="w-full min-w-[640px] text-sm">
                                <thead class="bg-muted/50 text-xs uppercase text-muted-foreground">
                                    <tr>
                                        <th scope="col" class="px-4 py-2 text-left font-medium">{{ t('fulfillment.show.item') }}</th>
                                        <th scope="col" class="px-3 py-2 text-right font-medium">{{ t('fulfillment.show.qty') }}</th>
                                        <th scope="col" class="px-3 py-2 text-right font-medium">{{ t('fulfillment.show.unitPrice') }}</th>
                                        <th scope="col" class="px-3 py-2 text-right font-medium">{{ t('fulfillment.show.discount') }}</th>
                                        <th scope="col" class="px-3 py-2 text-right font-medium">{{ t('fulfillment.show.tax') }}</th>
                                        <th scope="col" class="px-4 py-2 text-right font-medium">{{ t('fulfillment.show.lineTotal') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr v-for="it in items" :key="it.id">
                                        <td class="px-4 py-3"><div class="font-medium">{{ it.name }}</div><div v-if="it.sku" class="text-xs text-muted-foreground">{{ t('fulfillment.show.sku') }}: {{ it.sku }}</div></td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ it.qty }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ money(it.unit_price) }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ Number(it.discount) > 0 ? money(it.discount) : '-' }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ Number(it.tax_amount) > 0 ? money(it.tax_amount) : '-' }}</td>
                                        <td class="px-4 py-3 text-right font-medium tabular-nums">{{ money(it.line_total) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <!-- Shipments (hidden for pickup unless records exist) -->
                    <section v-if="!isPickup || shipments.length" class="rounded-xl border bg-card text-card-foreground shadow-sm">
                        <h2 class="border-b px-4 py-3 text-sm font-semibold">{{ t('fulfillment.shipments') }} <span class="text-muted-foreground">({{ shipments.length }})</span></h2>
                        <div class="p-4 text-sm">
                            <dl v-if="!isPickup && (invoice.courier || hasConsignment)" class="mb-4 grid gap-2 rounded-lg bg-muted/50 p-3 sm:grid-cols-2">
                                <div v-if="invoice.courier"><dt class="text-xs text-muted-foreground">{{ t('fulfillment.courier') }}</dt><dd class="font-medium">{{ invoice.courier }}</dd></div>
                                <div v-if="invoice.stead_fast_id"><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.steadfast') }}</dt><dd class="font-medium">{{ invoice.stead_fast_id }}</dd></div>
                                <div v-if="invoice.pathao_consignment_id"><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.pathao') }}</dt><dd class="font-medium">{{ invoice.pathao_consignment_id }}</dd></div>
                                <div v-if="invoice.carrybee_consignment_id"><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.carrybee') }}</dt><dd class="font-medium">{{ invoice.carrybee_consignment_id }}</dd></div>
                            </dl>
                            <p v-if="!shipments.length" class="text-muted-foreground">{{ t('fulfillment.noShipments') }}</p>
                            <div v-else class="overflow-x-auto">
                                <table class="w-full min-w-[520px] text-left">
                                    <thead><tr class="text-xs text-muted-foreground">
                                        <th scope="col" class="py-1 font-medium">{{ t('fulfillment.courier') }}</th><th scope="col" class="font-medium">{{ t('fulfillment.tracking') }}</th><th scope="col" class="font-medium">{{ t('fulfillment.statusLabel') }}</th><th scope="col" class="font-medium">{{ t('fulfillment.codAmount') }}</th><th scope="col" class="font-medium">{{ t('fulfillment.cost') }}</th><th></th>
                                    </tr></thead>
                                    <tbody>
                                        <tr v-for="s in shipments" :key="s.id" class="border-t">
                                            <td class="py-2">{{ s.courier?.name }}</td>
                                            <td>{{ s.tracking_code }}</td>
                                            <td>{{ formatStatus(s.status) }}</td>
                                            <td>{{ s.cod_amount }}</td>
                                            <td>{{ s.cost ?? '-' }}</td>
                                            <td><button type="button" :disabled="busy" class="rounded text-primary underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" @click="trackShipment(s.id)">{{ t('fulfillment.refreshTracking') }}</button></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- Payments -->
                    <section class="rounded-xl border bg-card text-card-foreground shadow-sm">
                        <h2 class="border-b px-4 py-3 text-sm font-semibold">{{ t('fulfillment.show.payments') }}</h2>
                        <p v-if="!payments.length" class="p-4 text-sm text-muted-foreground">{{ t('fulfillment.show.noPayments') }}</p>
                        <ul v-else class="divide-y">
                            <li v-for="p in payments" :key="p.id" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                <div class="min-w-0">
                                    <div class="font-medium">{{ paymentTypeLabel(p.type) }}<span v-if="p.method" class="font-normal text-muted-foreground"> · {{ formatStatus(p.method) }}</span></div>
                                    <div class="truncate text-xs text-muted-foreground">{{ formatDateTime(p.paid_at ?? p.created_at) }}<span v-if="p.cash_account?.name"> · {{ p.cash_account.name }}</span><span v-if="p.ref"> · {{ p.ref }}</span></div>
                                </div>
                                <div :class="['shrink-0 font-semibold tabular-nums', p.type === 'refund' ? 'text-red-600 dark:text-red-400' : '']">{{ p.type === 'refund' ? '-' : '' }}{{ money(p.amount) }}</div>
                            </li>
                        </ul>
                    </section>

                    <!-- History -->
                    <section v-if="events.length" class="rounded-xl border bg-card text-card-foreground shadow-sm">
                        <h2 class="border-b px-4 py-3 text-sm font-semibold">{{ t('fulfillment.show.history') }}</h2>
                        <ol class="space-y-3 p-4 text-sm">
                            <li v-for="e in events" :key="e.id" class="relative flex gap-3">
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-primary" aria-hidden="true"></span>
                                <div class="min-w-0">
                                    <div class="font-medium">{{ formatStatus(String(e.type).replace('fulfillment.', '')) }}<span v-if="e.from_state || e.to_state" class="font-normal text-muted-foreground"> · {{ formatStatus(e.from_state) }} &rarr; {{ formatStatus(e.to_state) }}</span></div>
                                    <div class="text-xs text-muted-foreground">{{ formatDateTime(e.created_at) }}<span v-if="e.payload?.reason"> · {{ e.payload.reason }}</span></div>
                                </div>
                            </li>
                        </ol>
                    </section>

                    <!-- Print jobs -->
                    <section class="rounded-xl border bg-card text-card-foreground shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3">
                            <h2 class="text-sm font-semibold">{{ t('fulfillment.show.printJobs') }}</h2>
                            <span class="text-xs text-muted-foreground">{{ t('fulfillment.show.serverPrinter') }}: {{ printJobs[0]?.printer_name ?? t('fulfillment.show.notQueued') }}</span>
                        </div>
                        <p v-if="!printJobs.length" class="p-4 text-sm text-muted-foreground">{{ t('fulfillment.show.noPrintJobs') }}</p>
                        <div v-else class="overflow-x-auto p-2 text-sm">
                            <table class="min-w-full">
                                <thead class="border-b text-xs text-muted-foreground">
                                    <tr>
                                        <th scope="col" class="p-2 text-left font-medium">#</th>
                                        <th scope="col" class="p-2 text-left font-medium">Type</th>
                                        <th scope="col" class="p-2 text-left font-medium">Status</th>
                                        <th scope="col" class="p-2 text-left font-medium">Queued</th>
                                        <th scope="col" class="p-2 text-left font-medium">Error</th>
                                        <th scope="col" class="p-2 text-left font-medium"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="job in printJobs" :key="job.id" class="border-b last:border-0">
                                        <td class="p-2">{{ job.id }}</td>
                                        <td class="p-2">{{ job.type }}</td>
                                        <td class="p-2">
                                            <span class="rounded px-2 py-1 text-xs font-medium" :class="{
                                                'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-200': job.status === 'queued',
                                                'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200': job.status === 'printing',
                                                'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200': job.status === 'printed',
                                                'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200': job.status === 'failed',
                                            }">{{ job.status }}</span>
                                        </td>
                                        <td class="p-2">{{ job.queued_at ?? "-" }}</td>
                                        <td class="max-w-md truncate p-2 text-red-600">{{ job.error ?? "-" }}</td>
                                        <td class="p-2"><button v-if="job.status === 'failed'" type="button" class="rounded underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" @click="retryPrintJob(job.id)">{{ t('fulfillment.show.retry') }}</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <!-- SIDE COLUMN -->
                <aside class="space-y-4">
                    <!-- Totals -->
                    <section class="rounded-xl border bg-card p-4 text-card-foreground shadow-sm">
                        <h2 class="mb-3 text-sm font-semibold">{{ t('fulfillment.show.summary') }}</h2>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.subtotal') }}</dt><dd class="tabular-nums">{{ money(invoice.subtotal) }}</dd></div>
                            <div v-if="Number(invoice.discount_total) > 0" class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.discount') }}</dt><dd class="tabular-nums">-{{ money(invoice.discount_total) }}</dd></div>
                            <div v-if="Number(invoice.tax_total) > 0" class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.tax') }}</dt><dd class="tabular-nums">{{ money(invoice.tax_total) }}</dd></div>
                            <div v-if="Number(invoice.delivery_charge) > 0" class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.delivery_charge') }}</dt><dd class="tabular-nums">{{ money(invoice.delivery_charge) }}</dd></div>
                            <div class="flex justify-between border-t pt-2 text-base font-semibold"><dt>{{ t('fulfillment.show.grandTotal') }}</dt><dd class="tabular-nums">{{ money(invoice.grand_total ?? invoice.total) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.paidAmount') }}</dt><dd class="tabular-nums text-green-700 dark:text-green-400">{{ money(invoice.paid_amount) }}</dd></div>
                            <div class="flex justify-between font-medium"><dt>{{ t('fulfillment.show.due') }}</dt><dd :class="['tabular-nums', Number(invoice.due_amount) > 0 ? 'text-red-600 dark:text-red-400' : '']">{{ money(invoice.due_amount) }}</dd></div>
                        </dl>
                        <div class="mt-4">
                            <div class="h-2 w-full overflow-hidden rounded-full bg-muted" role="progressbar" :aria-valuenow="paidPct" aria-valuemin="0" aria-valuemax="100" :aria-label="t('fulfillment.show.paidOf', { paid: money(invoice.paid_amount), total: money(invoice.grand_total ?? invoice.total) })">
                                <div class="h-full rounded-full bg-green-600 transition-all dark:bg-green-500" :style="{ width: paidPct + '%' }"></div>
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ t('fulfillment.show.paidOf', { paid: money(invoice.paid_amount), total: money(invoice.grand_total ?? invoice.total) }) }}</p>
                        </div>
                    </section>

                    <!-- Customer -->
                    <section class="rounded-xl border bg-card p-4 text-card-foreground shadow-sm">
                        <h2 class="mb-3 text-sm font-semibold">{{ t('fulfillment.show.customerCard') }}</h2>
                        <dl class="space-y-3 text-sm">
                            <div><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.name') }}</dt><dd class="font-medium">{{ invoice.name || invoice.customer?.name || '-' }}</dd></div>
                            <div><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.phone') }}</dt><dd class="font-medium"><a v-if="invoice.phone" :href="`tel:${invoice.phone}`" class="underline-offset-2 hover:underline">{{ invoice.phone }}</a><template v-else>-</template></dd></div>
                            <div><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.address') }}</dt><dd class="whitespace-pre-wrap">{{ invoice.address || '-' }}</dd></div>
                            <div v-if="invoice.customer"><Link :href="route('customers.show', invoice.customer.id)" class="text-primary underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{{ t('fulfillment.show.viewCustomer') }}</Link></div>
                            <div v-if="invoice.order_note"><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.orderNote') }}</dt><dd><Link :href="route('order-notes.show', invoice.order_note.id)" class="text-primary underline-offset-2 hover:underline">#{{ invoice.order_note.id }}</Link></dd></div>
                        </dl>
                    </section>

                    <!-- Delivery & notes -->
                    <section class="rounded-xl border bg-card p-4 text-card-foreground shadow-sm">
                        <h2 class="mb-3 text-sm font-semibold">{{ t('fulfillment.show.deliveryCard') }}</h2>
                        <dl class="space-y-3 text-sm">
                            <div><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.deliveryStatus') }}</dt><dd class="font-medium">{{ formatStatus(invoice.delivery_status) }}</dd></div>
                            <div class="grid grid-cols-2 gap-3">
                                <div><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.weight') }}</dt><dd class="font-medium">{{ invoice.wgt ?? '-' }}</dd></div>
                                <div><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.cod') }}</dt><dd class="font-medium">{{ invoice.cod ?? '-' }}</dd></div>
                            </div>
                            <div><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.instruction') }}</dt><dd class="whitespace-pre-wrap">{{ invoice.instruction || '-' }}</dd></div>
                            <div v-if="invoice.notes"><dt class="text-xs text-muted-foreground">{{ t('fulfillment.show.notes') }}</dt><dd class="whitespace-pre-wrap">{{ invoice.notes }}</dd></div>
                        </dl>
                    </section>
                </aside>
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
                            <button class="rounded-lg border px-3 py-1" @click="doPrint">{{ t('fulfillment.show.printModalPrint') }}</button>
                            <button class="rounded-lg border px-3 py-1" @click="closePrint">{{ t('fulfillment.show.printModalClose') }}</button>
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
