<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { ChevronDown, Copy, MoreHorizontal, Phone, RefreshCw } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { toast } from 'vue-sonner';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import JourneyTrack from '@/components/app/JourneyTrack.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatStatus } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import PreorderDialogs from './partials/PreorderDialogs.vue';
import ShipDialog from './partials/ShipDialog.vue';
import { field, usePost } from './partials/usePost';

const props = defineProps<{
    invoice: any; walink: string; printJobs: any[];
    fulfillment: string;
    couriers: { id: number; code: string; name: string; driver: string }[];
    shipments: any[];
    cashAccounts: { id: number; name: string }[];
    advance: number;
    preorder?: { held: number; default: string; cashAccounts: { id: number; name: string }[]; targets: { id: number; invoice_id: string; grand_total: number }[] } | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Invoices', href: '/invoices' },
    { title: 'View', href: `/invoices/${props.invoice.id}` },
];

const { t } = useI18n();
const { money } = useLocale();
// The fulfillment state machine lives on the server (Day 50): we only post transitions.
const { busy, post } = usePost();
const { busy: refreshing, post: refresh } = usePost();

const items = computed<any[]>(() => props.invoice.items ?? []);
const payments = computed<any[]>(() => props.invoice.payments ?? []);
const events = computed<any[]>(() => props.invoice.events ?? []);
const trackingLogs = computed<any[]>(() => [...(props.invoice.tracking_logs ?? [])].reverse());
const isPickup = computed(() => Number(props.invoice.delivery_type) === 1);
const consignments = computed(() => ([
    ['steadfast', props.invoice.stead_fast_id],
    ['pathao', props.invoice.pathao_consignment_id],
    ['carrybee', props.invoice.carrybee_consignment_id],
] as const).filter(([, id]) => id));
const due = computed(() => Number(props.invoice.due_amount ?? 0));
const total = computed(() => props.invoice.grand_total ?? props.invoice.total ?? 0);
const customerName = computed(() => props.invoice.name || props.invoice.customer?.name || '-');
const saleTypeLabel = computed(() => t(`fulfillment.show.${props.invoice.sale_type === 'preorder' ? 'preorder' : isPickup.value ? 'pickup' : 'delivery'}`));
const paymentTypeLabel = (type: string) => t(`fulfillment.show.${['refund', 'deposit'].includes(type) ? type : 'payment'}`);
// Courier statuses arrive as "order.paid", "in_transit", "In Transit".
const words = (s: string) => formatStatus(s.replace(/^order\./, ''));
const failedJobs = computed(() => props.printJobs.filter((j) => j.status === 'failed').length);

const shipOpen = ref(false);
const depositOpen = ref(false);
const payOpen = ref(false);
const pay = ref({ amount: '' as number | string, method: 'cash', cash_account_id: null as number | null });
// Open pre-orders use the deposit button instead; legacy, cancelled and returned invoices take no payment.
const canAddPayment = computed(() => due.value > 0 && !props.preorder && props.invoice.stock_state !== 'legacy' && !['cancelled', 'returned'].includes(props.fulfillment));
const editing = ref<any>(null);
const page = usePage<any>();
const deletingPayment = ref<any>(null);
const canRemove = (p: any) => !!page.props.can?.finance_manage && (canEdit(p) || p.method === 'advance') && !['cancelled', 'returned'].includes(props.fulfillment);
function removePayment() {
    router.delete(route('payments.destroy', deletingPayment.value.id), { preserveScroll: true, onSuccess: () => (deletingPayment.value = null), onError: (e) => toast.error(Object.values(e)[0]) });
}
const useAdvance = () => post(route('payments.apply-advance'), { customer_id: props.invoice.customer_id, invoice_id: props.invoice.id });
const payMax = computed(() => due.value + Number(editing.value?.amount ?? 0));
const canPay = computed(() => {
    const amount = Number(pay.value.amount);
    if (busy.value || pay.value.amount === '' || amount > payMax.value + 0.001) return false;
    return editing.value ? amount >= 0 : amount > 0 && !!pay.value.cash_account_id;
});
const canEdit = (p: any) => p.type === 'payment' && [null, 'cash', 'bkash', 'nagad', 'bank', 'cod'].includes(p.method) && props.invoice.stock_state !== 'legacy' && !['cancelled', 'returned'].includes(props.fulfillment);
function openEdit(p: any) {
    editing.value = p;
    pay.value = { amount: Number(p.amount), method: p.method ?? 'cash', cash_account_id: p.cash_account_id ?? null };
    payOpen.value = true;
}
function openPay() {
    editing.value = null;
    pay.value = { amount: due.value, method: 'cash', cash_account_id: props.cashAccounts[0]?.id ?? null };
    payOpen.value = true;
}
function submitPay() {
    if (!canPay.value) return;
    const done = () => (payOpen.value = false);
    if (editing.value) router.put(route('invoices.payments.update', [props.invoice.id, editing.value.id]), pay.value, { preserveScroll: true, onSuccess: done, onError: (e) => toast.error(Object.values(e)[0]) });
    else post(route('invoices.payments.store', props.invoice.id), pay.value, done);
}
const preCancelOpen = ref(false);
const deleteOpen = ref(false);
const reasonAction = ref<'return' | 'cancel' | null>(null);
const reason = ref('');

function transition(action: 'start' | 'unship' | 'deliver' | 'pickup') {
    post(route('invoices.fulfillment', [props.invoice.id, action]));
}
function submitReason() {
    if (!reasonAction.value || !reason.value.trim()) return;
    post(route('invoices.fulfillment', [props.invoice.id, reasonAction.value]), { reason: reason.value }, () => {
        reasonAction.value = null;
        reason.value = '';
    });
}

/** ONE primary next-step button, derived from the server-side state. */
const primary = computed<{ label: string; run: () => void } | null>(() => {
    if (['confirmed', 'ready'].includes(props.fulfillment)) return { label: t('fulfillment.moveToFulfillment'), run: () => transition('start') };
    if (props.fulfillment === 'fulfilling') return isPickup.value ? { label: t('fulfillment.markPickedUp'), run: () => transition('pickup') } : { label: t('fulfillment.ship'), run: () => (shipOpen.value = true) };
    if (props.fulfillment === 'shipped') return { label: t('fulfillment.markDelivered'), run: () => transition('deliver') };
    return null;
});

/** Print: browser preview in a dialog, or queue to the server (USB) printer. */
const previews = {
    a4: ['printA4', 'print/document/a4'],
    thermal: ['printThermal', 'print/document/thermal'],
    instruction: ['printInstruction', 'print/instruction-pdf'],
    'packaging-slip': ['printSlip', 'print/packaging-slip'],
    logo: ['printLogo', 'print/logo-pdf'],
    fulfillment: ['printFulfillment', 'print/document/fulfillment'],
} as const;
const usbJobs = [['packaging-slip', 'usbSlip'], ['logo', 'usbLogo'], ['instruction', 'usbReceipt'], ['combined', 'usbAll'], ['fulfillment', 'usbFulfillment']] as const;
const preview = ref<{ title: string; url: string } | null>(null);
const printFrame = ref<HTMLIFrameElement | null>(null);

function openPrint(type: keyof typeof previews) {
    const [key, path] = previews[type];
    preview.value = { title: t(`fulfillment.show.${key}`), url: `/invoices/${props.invoice.id}/${path}?v=${Date.now()}` };
}
function doPrint() {
    printFrame.value?.contentWindow?.focus();
    printFrame.value?.contentWindow?.print();
}

let printJobsPoll: number | undefined;
onMounted(() => {
    printJobsPoll = window.setInterval(() => router.reload({ only: ['printJobs'] }), 5000);
});
onBeforeUnmount(() => window.clearInterval(printJobsPoll));

/** Customer invoice: download + share (WhatsApp / Facebook / TikTok) with a friendly summary text. */
type ShareBundle = { text: string; pdf_url: string; download_url: string; whatsapp_url: string };
const shares = [['whatsapp', 'whatsapp'], ['facebook', 'facebook'], ['tiktok', 'tiktok'], ['native', 'sharePdf'], ['copy', 'copySummary']] as const;
const shareBusy = ref(false);
let shareCache: ShareBundle | null = null;

async function loadShare(): Promise<ShareBundle | null> {
    if (shareCache) return shareCache;
    shareBusy.value = true;
    try {
        shareCache = (await axios.get<ShareBundle>(`/invoices/${props.invoice.id}/share`)).data;
        return shareCache;
    } catch {
        toast.error(t('fulfillment.show.shareFailed'));
        return null;
    } finally {
        shareBusy.value = false;
    }
}
onMounted(() => void loadShare()); // prefetch so window.open stays inside the click gesture

async function copyText(text: string) {
    try { await navigator.clipboard.writeText(text); return true; } catch { return false; }
}
async function copy(text: string) {
    if (await copyText(text)) toast.success(t('fulfillment.show.copied'));
    else toast.error(t('fulfillment.show.copyFailed'));
}

/** File-only sharing: native share sheet with the PDF where supported, otherwise download it + copy the message. */
async function shareInvoice(channel: (typeof shares)[number][0]) {
    const b = await loadShare();
    if (!b) return;
    if (channel === 'copy') return copy(b.text);
    const name = `invoice-${props.invoice.invoice_id}.pdf`;
    let file: File;
    try {
        const blob = (await axios.get(`/invoices/${props.invoice.id}/print/document/a4`, { responseType: 'blob' })).data as Blob;
        file = new File([blob], name, { type: 'application/pdf' });
    } catch {
        toast.error(t('fulfillment.show.pdfFailed'));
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
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    a.click();
    URL.revokeObjectURL(url);
    await copyText(b.text);
    const targets = { whatsapp: b.whatsapp_url, facebook: 'https://www.facebook.com/messages', tiktok: 'https://www.tiktok.com/messages', native: '' };
    if (targets[channel]) window.open(targets[channel], '_blank', 'noopener');
    toast.info(t('fulfillment.show.attachHint'));
}
function downloadInvoice() {
    window.location.href = `/invoices/${props.invoice.id}/print/document/a4?download=1`;
}
function openWalink() {
    window.open(props.walink, '_blank', 'noopener');
}

const panel = 'bg-card text-card-foreground rounded-xl border shadow-sm';
const card = `${panel} p-4`;
const link = 'text-primary focus-visible:ring-ring inline-flex min-h-11 items-center gap-2 rounded underline-offset-2 outline-none hover:underline focus-visible:ring-2 sm:min-h-8';
const menuItem = 'min-h-11 sm:min-h-8';
const summaryRow = 'focus-visible:ring-ring min-h-11 cursor-pointer rounded px-4 py-3 text-sm font-semibold outline-none focus-visible:ring-2';
</script>

<template>
    <Head :title="`${t('fulfillment.show.title')} ${invoice.invoice_id ?? invoice.id}`" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-7xl space-y-4 p-4">
            <header :class="[card, 'space-y-4 sm:p-5']">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-xl font-semibold tracking-tight break-all sm:text-2xl">{{ invoice.invoice_id ?? `#${invoice.id}` }}</h1>
                            <StatusBadge :status="['paid', 'partial'].includes(invoice.payment_status) ? invoice.payment_status : 'unpaid'" />
                            <span class="bg-muted text-muted-foreground rounded-full border px-2.5 py-0.5 text-xs font-medium">{{ saleTypeLabel }}</span>
                        </div>
                        <p class="font-medium break-words">
                            <Link v-if="invoice.customer" :href="route('customers.show', invoice.customer.id)" class="focus-visible:ring-ring rounded underline-offset-2 outline-none hover:underline focus-visible:ring-2">{{ customerName }}</Link>
                            <template v-else>{{ customerName }}</template>
                        </p>
                        <p class="text-muted-foreground text-sm">{{ formatDateTime(invoice.created_at) }}</p>
                    </div>
                    <div class="sm:text-right">
                        <p class="text-muted-foreground text-sm">{{ due > 0 ? t('fulfillment.show.due') : t('fulfillment.show.total') }}</p>
                        <p :class="['text-3xl font-bold tabular-nums', due > 0 ? 'text-destructive' : '']">{{ money(due > 0 ? due : total) }}</p>
                        <p v-if="due > 0" class="text-muted-foreground text-sm tabular-nums">{{ t('fulfillment.show.total') }} {{ money(total) }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button v-if="primary" class="h-12 w-full text-base sm:h-10 sm:w-auto sm:px-6 sm:text-sm" :disabled="busy" @click="primary.run">{{ primary.label }}</Button>
                    <a v-if="invoice.phone" :href="`tel:${invoice.phone}`" :aria-label="`${t('fulfillment.show.phone')} ${invoice.phone}`" class="bg-background hover:bg-accent focus-visible:ring-ring inline-flex size-11 items-center justify-center rounded-md border outline-none focus-visible:ring-2 sm:hidden"><Phone class="size-4" aria-hidden="true" /></a>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button variant="outline" class="h-11 flex-1 sm:h-10 sm:flex-none" :disabled="shareBusy">{{ t('fulfillment.show.send') }}<ChevronDown aria-hidden="true" /></Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem v-for="[channel, key] in shares" :key="channel" :class="menuItem" @select="shareInvoice(channel)">{{ t(`fulfillment.show.${key}`) }}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button variant="outline" class="h-11 flex-1 sm:h-10 sm:flex-none">{{ t('fulfillment.show.print') }}<ChevronDown aria-hidden="true" /></Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem :class="menuItem" @select="downloadInvoice">{{ t('fulfillment.show.downloadPdf') }}</DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem v-for="([key], type) in previews" :key="type" :class="menuItem" @select="openPrint(type)">{{ t(`fulfillment.show.${key}`) }}</DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem v-for="[type, key] in usbJobs" :key="type" :class="menuItem" :disabled="busy" @select="post(route('invoices.print-jobs.store', invoice.id), { type })">{{ t(`fulfillment.show.${key}`) }}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button variant="outline" class="size-11 sm:size-10" :aria-label="t('fulfillment.show.more')"><MoreHorizontal aria-hidden="true" /></Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="min-w-52">
                            <DropdownMenuItem :class="menuItem" @select="router.visit(`/invoices/${invoice.id}/edit`)">{{ t('fulfillment.show.edit') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="['shipped', 'delivered'].includes(fulfillment)" :class="menuItem" @select="router.visit(route('sale-returns.create', { invoice: invoice.id }))">{{ t('saleReturns.button') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="walink && !isPickup" :class="menuItem" @select="openWalink">{{ t('fulfillment.show.notifyDeliveryMan') }}</DropdownMenuItem>
                            <DropdownMenuItem :class="menuItem" @select="router.visit('/invoices')">{{ t('fulfillment.show.back') }}</DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem v-if="fulfillment === 'shipped' && !consignments.length && !shipments.length" :class="menuItem" @select="transition('unship')">{{ t('fulfillment.unship') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="['shipped', 'delivered'].includes(fulfillment)" variant="destructive" :class="menuItem" @select="reasonAction = 'return'">{{ t('fulfillment.return') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="['confirmed', 'fulfilling'].includes(fulfillment)" variant="destructive" :class="menuItem" @select="reasonAction = 'cancel'">{{ t('fulfillment.cancel') }}</DropdownMenuItem>
                            <DropdownMenuItem v-if="preorder" variant="destructive" :class="menuItem" @select="preCancelOpen = true">{{ t('fulfillment.cancel') }}</DropdownMenuItem>
                            <DropdownMenuItem variant="destructive" :class="menuItem" @select="deleteOpen = true">{{ t('fulfillment.show.delete') }}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <div class="border-t pt-4">
                    <JourneyTrack :state="fulfillment" :pickup="isPickup" :tracking="isPickup ? null : invoice.delivery_status" large />
                    <div v-if="!isPickup && (invoice.delivery_status_checked_at || consignments.length)" class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-muted-foreground text-xs">
                            <template v-if="invoice.delivery_status_checked_at">{{ t('fulfillment.show.checkedAt', { time: formatDateTime(invoice.delivery_status_checked_at) }) }}</template>
                        </p>
                        <Button v-if="consignments.length" variant="ghost" class="h-11 sm:h-8" :disabled="refreshing" @click="refresh(route('invoices.refresh-tracking', invoice.id))">
                            <RefreshCw :class="refreshing ? 'animate-spin' : ''" aria-hidden="true" />{{ refreshing ? t('fulfillment.refreshing') : t('fulfillment.refreshStatus') }}
                        </Button>
                    </div>
                </div>
            </header>

            <div class="grid items-start gap-4 lg:grid-cols-3">
                <div class="min-w-0 space-y-4 lg:col-span-2">
                    <section :class="card">
                        <h2 class="text-sm font-semibold">{{ t('fulfillment.show.items') }} <span class="text-muted-foreground">({{ items.length }})</span></h2>
                        <p v-if="!items.length" class="text-muted-foreground py-3 text-sm">{{ t('fulfillment.show.noItems') }}</p>
                        <ul v-else class="divide-y text-sm">
                            <li v-for="it in items" :key="it.id" class="flex items-start justify-between gap-3 py-3">
                                <ProductThumb :variant="it.product_variant_id" :sku="it.sku" :size="48" />
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium break-words">{{ it.name }}</p>
                                    <p class="text-muted-foreground tabular-nums">
                                        {{ it.qty }} × {{ money(it.unit_price) }}
                                        <span v-if="Number(it.discount) > 0"> · {{ t('fulfillment.show.discount') }} {{ money(it.discount) }}</span>
                                        <span v-if="Number(it.tax_amount) > 0"> · {{ t('fulfillment.show.tax') }} {{ money(it.tax_amount) }}</span>
                                    </p>
                                    <p v-if="it.sku" class="text-muted-foreground text-xs">{{ t('fulfillment.show.sku') }}: {{ it.sku }}</p>
                                </div>
                                <p class="shrink-0 font-medium tabular-nums">{{ money(it.line_total) }}</p>
                            </li>
                        </ul>
                        <dl class="space-y-1 border-t pt-3 text-sm tabular-nums">
                            <div class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.subtotal') }}</dt><dd>{{ money(invoice.subtotal ?? 0) }}</dd></div>
                            <div v-if="Number(invoice.discount_total) > 0" class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.discount') }}</dt><dd>-{{ money(invoice.discount_total) }}</dd></div>
                            <div v-if="Number(invoice.tax_total) > 0" class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.tax') }}</dt><dd>{{ money(invoice.tax_total) }}</dd></div>
                            <div v-if="Number(invoice.delivery_charge) > 0" class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.delivery_charge') }}</dt><dd>{{ money(invoice.delivery_charge) }}</dd></div>
                            <div class="flex justify-between pt-1 text-base font-semibold"><dt>{{ t('fulfillment.show.grandTotal') }}</dt><dd>{{ money(total) }}</dd></div>
                        </dl>
                    </section>

                    <section :class="[card, 'space-y-4 text-sm']">
                        <h2 class="font-semibold">{{ t('fulfillment.show.deliveryCard') }}</h2>
                        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <template v-if="!isPickup">
                                <div v-if="invoice.courier"><dt class="text-muted-foreground text-xs">{{ t('fulfillment.courier') }}</dt><dd class="font-medium">{{ formatStatus(invoice.courier) }}</dd></div>
                                <div v-for="[courier, id] in consignments" :key="courier"><dt class="text-muted-foreground text-xs">{{ t(`fulfillment.show.${courier}`) }}</dt><dd class="font-medium break-all select-all">{{ id }}</dd></div>
                            </template>
                            <div><dt class="text-muted-foreground text-xs">{{ t('fulfillment.show.deliveryStatus') }}</dt><dd class="font-medium">{{ invoice.delivery_status ? words(invoice.delivery_status) : '-' }}</dd></div>
                            <div><dt class="text-muted-foreground text-xs">{{ t('fulfillment.show.weight') }}</dt><dd class="font-medium">{{ invoice.wgt ?? '-' }}</dd></div>
                            <div><dt class="text-muted-foreground text-xs">{{ t('fulfillment.show.cod') }}</dt><dd class="font-medium">{{ invoice.cod ?? '-' }}</dd></div>
                            <div class="col-span-full"><dt class="text-muted-foreground text-xs">{{ t('fulfillment.show.instruction') }}</dt><dd class="break-words whitespace-pre-wrap">{{ invoice.instruction || '-' }}</dd></div>
                            <div v-if="invoice.notes" class="col-span-full"><dt class="text-muted-foreground text-xs">{{ t('fulfillment.show.notes') }}</dt><dd class="break-words whitespace-pre-wrap">{{ invoice.notes }}</dd></div>
                        </dl>

                        <div v-if="!isPickup || shipments.length" class="border-t pt-3">
                            <h3 class="font-semibold">{{ t('fulfillment.shipments') }} <span class="text-muted-foreground">({{ shipments.length }})</span></h3>
                            <p v-if="!shipments.length" class="text-muted-foreground pt-1">{{ t('fulfillment.noShipments') }}</p>
                            <ul v-else class="divide-y">
                                <li v-for="s in shipments" :key="s.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <div class="min-w-0">
                                        <p class="font-medium break-all">{{ s.courier?.name }} · {{ s.tracking_code }}</p>
                                        <p class="text-muted-foreground">{{ formatStatus(s.status) }} · {{ t('fulfillment.codAmount') }} {{ s.cod_amount }} · {{ t('fulfillment.cost') }} {{ s.cost ?? '-' }}</p>
                                    </div>
                                    <Button variant="outline" class="h-11 sm:h-8" :disabled="busy" @click="post(route('shipments.track', s.id))">{{ t('fulfillment.refreshTracking') }}</Button>
                                </li>
                            </ul>
                        </div>

                        <div v-if="trackingLogs.length" class="border-t pt-3">
                            <h3 class="mb-2 font-semibold">{{ t('fulfillment.show.trackingHistory') }}</h3>
                            <ol tabindex="0" :aria-label="t('fulfillment.show.trackingHistory')" class="focus-visible:ring-ring max-h-72 space-y-3 overflow-y-auto rounded outline-none focus-visible:ring-2">
                                <li v-for="(log, i) in trackingLogs" :key="i" :class="['border-l-2 pl-3', i ? '' : 'border-primary']">
                                    <p :class="i ? '' : 'font-semibold'">{{ words(String(log.status ?? '')) }}</p>
                                    <p class="text-muted-foreground text-xs">{{ formatDateTime(log.checked_at) }}<span v-if="log.source"> · {{ formatStatus(log.source) }}</span></p>
                                </li>
                            </ol>
                        </div>
                    </section>

                    <details :class="panel">
                        <summary :class="summaryRow">
                            {{ t('fulfillment.show.printJobs') }} ({{ printJobs.length }})
                            <span v-if="failedJobs" class="text-destructive ml-2">{{ t('fulfillment.show.failedJobs', { n: failedJobs }) }}</span>
                        </summary>
                        <div class="px-4 pb-3 text-sm">
                            <p class="text-muted-foreground text-xs">{{ t('fulfillment.show.serverPrinter') }}: {{ printJobs[0]?.printer_name ?? t('fulfillment.show.notQueued') }}</p>
                            <p v-if="!printJobs.length" class="text-muted-foreground pt-2">{{ t('fulfillment.show.noPrintJobs') }}</p>
                            <ul v-else class="divide-y">
                                <li v-for="job in printJobs" :key="job.id" class="flex items-center justify-between gap-2 py-2">
                                    <div class="min-w-0">
                                        <p>#{{ job.id }} · {{ formatStatus(job.type) }} · <span :class="job.status === 'failed' ? 'text-destructive font-semibold' : 'font-medium'">{{ formatStatus(job.status) }}</span></p>
                                        <p class="text-muted-foreground text-xs">{{ job.queued_at ? formatDateTime(job.queued_at) : '-' }}</p>
                                        <p v-if="job.error" class="text-destructive text-xs break-words">{{ job.error }}</p>
                                    </div>
                                    <Button v-if="job.status === 'failed'" variant="outline" class="h-11 sm:h-8" :disabled="busy" @click="post(route('print-jobs.retry', job.id))">{{ t('fulfillment.show.retry') }}</Button>
                                </li>
                            </ul>
                        </div>
                    </details>
                </div>

                <aside class="min-w-0 space-y-4">
                    <section :class="[card, 'text-sm']">
                        <h2 class="mb-2 font-semibold">{{ t('fulfillment.show.customerCard') }}</h2>
                        <p class="font-medium break-words">{{ customerName }}</p>
                        <a v-if="invoice.phone" :href="`tel:${invoice.phone}`" :class="link"><Phone class="size-4" aria-hidden="true" />{{ invoice.phone }}</a>
                        <div class="flex items-start justify-between gap-2">
                            <p class="min-w-0 py-2 break-words whitespace-pre-wrap">{{ invoice.address || '-' }}</p>
                            <Button v-if="invoice.address" variant="ghost" class="size-11 sm:size-9" :aria-label="t('fulfillment.show.copyAddress')" :title="t('fulfillment.show.copyAddress')" @click="copy(invoice.address)"><Copy aria-hidden="true" /></Button>
                        </div>
                        <div class="flex flex-wrap gap-x-4">
                            <Link v-if="invoice.customer" :href="route('customers.show', invoice.customer.id)" :class="link">{{ t('fulfillment.show.viewCustomer') }}</Link>
                            <Link v-if="invoice.order_note" :href="route('order-notes.show', invoice.order_note.id)" :class="link">{{ t('fulfillment.show.orderNote') }} #{{ invoice.order_note.id }}</Link>
                        </div>
                    </section>

                    <section :class="[card, 'text-sm']">
                        <h2 class="mb-2 font-semibold">{{ t('fulfillment.show.payments') }}</h2>
                        <dl class="space-y-1 tabular-nums">
                            <div class="flex justify-between"><dt class="text-muted-foreground">{{ t('fulfillment.show.paidAmount') }}</dt><dd>{{ money(invoice.paid_amount ?? 0) }}</dd></div>
                            <div class="flex justify-between font-semibold"><dt>{{ t('fulfillment.show.due') }}</dt><dd :class="due > 0 ? 'text-destructive' : ''">{{ money(due) }}</dd></div>
                        </dl>
                        <p v-if="!payments.length" class="text-muted-foreground mt-2 border-t pt-2">{{ t('fulfillment.show.noPayments') }}</p>
                        <ul v-else class="mt-2 divide-y border-t">
                            <li v-for="p in payments" :key="p.id" class="flex items-center justify-between gap-3 py-2">
                                <div class="min-w-0">
                                    <p class="font-medium">{{ paymentTypeLabel(p.type) }}<span v-if="p.method" class="text-muted-foreground font-normal"> · {{ formatStatus(p.method) }}</span></p>
                                    <p class="text-muted-foreground text-xs break-words">{{ formatDateTime(p.paid_at ?? p.created_at) }}<span v-if="p.cash_account?.name"> · {{ p.cash_account.name }}</span><span v-if="p.ref"> · {{ p.ref }}</span></p>
                                </div>
                                <p :class="['shrink-0 font-semibold tabular-nums', p.type === 'refund' ? 'text-destructive' : '']">{{ p.type === 'refund' ? '-' : '' }}{{ money(p.amount) }}</p>
                                <Button v-if="canEdit(p)" variant="ghost" class="h-11 shrink-0 sm:h-9" @click="openEdit(p)">{{ t('fulfillment.show.editPayment') }}</Button>
                                <Button v-if="canRemove(p)" variant="ghost" class="text-destructive h-11 shrink-0 sm:h-9" @click="deletingPayment = p">{{ t('payments.delete') }}</Button>
                            </li>
                        </ul>
                        <Button v-if="preorder && due > 0" variant="outline" class="mt-2 h-11 w-full sm:h-9" @click="depositOpen = true">{{ t('preorder.deposit.add') }}</Button>
                        <Button v-if="canAddPayment" variant="outline" class="mt-2 h-11 w-full sm:h-9" @click="openPay">{{ t('fulfillment.show.addPayment') }}</Button>
                        <Button v-if="canAddPayment && advance > 0" variant="outline" class="mt-2 h-11 w-full sm:h-9" :disabled="busy" @click="useAdvance">{{ t('payments.useAdvance') }} ({{ money(advance) }})</Button>
                    </section>

                    <details v-if="events.length" :class="panel">
                        <summary :class="summaryRow">{{ t('fulfillment.show.history') }} ({{ events.length }})</summary>
                        <ol class="space-y-3 px-4 pb-3 text-sm">
                            <li v-for="e in events" :key="e.id">
                                <p class="font-medium">{{ formatStatus(String(e.type).replace('fulfillment.', '')) }}<span v-if="e.from_state || e.to_state" class="text-muted-foreground font-normal"> · {{ formatStatus(e.from_state) }} &rarr; {{ formatStatus(e.to_state) }}</span></p>
                                <p class="text-muted-foreground text-xs">{{ formatDateTime(e.created_at) }}<span v-if="e.payload?.reason"> · {{ e.payload.reason }}</span></p>
                            </li>
                        </ol>
                    </details>
                </aside>
            </div>
        </div>

        <ShipDialog v-model:open="shipOpen" :invoice="invoice" :couriers="couriers" />
        <PreorderDialogs v-if="preorder" v-model:deposit="depositOpen" v-model:cancel="preCancelOpen" :invoice="invoice" :preorder="preorder" />
        <ConfirmDialog v-model:open="deleteOpen" :title="t('fulfillment.show.confirmDelete')" :confirm-label="t('fulfillment.show.delete')" destructive @confirm="router.delete(`/invoices/${invoice.id}`)" />

        <ConfirmDialog :open="deletingPayment !== null" :title="t('payments.confirmDelete')" :confirm-label="t('payments.delete')" destructive @update:open="(o: boolean) => !o && (deletingPayment = null)" @confirm="removePayment" />

        <Dialog v-model:open="payOpen">
            <DialogContent class="max-h-[90dvh] overflow-y-auto">
                <DialogHeader><DialogTitle>{{ t(editing ? 'fulfillment.show.editPayment' : 'fulfillment.show.addPayment') }}</DialogTitle></DialogHeader>
                <p class="text-sm">{{ t('fulfillment.show.due') }}: {{ money(due) }}</p>
                <label class="grid gap-1 text-sm">{{ t('preorder.deposit.amount') }}<input v-model="pay.amount" type="number" inputmode="decimal" min="0" step="0.01" :class="field" /></label>
                <label class="grid gap-1 text-sm">{{ t('preorder.deposit.method') }}
                    <select v-model="pay.method" :class="field"><option v-if="editing?.method === 'cod'" value="cod">COD</option><option v-for="m in ['cash', 'bkash', 'nagad', 'bank']" :key="m" :value="m">{{ t(`sales.${m}`) }}</option></select>
                </label>
                <label class="grid gap-1 text-sm">{{ t('preorder.deposit.account') }}
                    <select v-model="pay.cash_account_id" :class="field"><option v-if="editing" :value="null">{{ t('sales.noAccount') }}</option><option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
                </label>
                <DialogFooter class="gap-2">
                    <Button variant="outline" class="h-11 sm:h-9" @click="payOpen = false">{{ t('fulfillment.close') }}</Button>
                    <Button class="h-11 sm:h-9" :disabled="!canPay" @click="submitPay">{{ t('fulfillment.confirm') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="reasonAction !== null" @update:open="(o: boolean) => !o && (reasonAction = null)">
            <DialogContent>
                <DialogHeader><DialogTitle>{{ reasonAction ? t(`fulfillment.${reasonAction}`) : '' }}</DialogTitle></DialogHeader>
                <label class="grid gap-1 text-sm">{{ t('fulfillment.reason') }}
                    <textarea v-model="reason" rows="3" :class="[field, 'py-2']"></textarea>
                </label>
                <DialogFooter class="gap-2">
                    <Button variant="outline" class="h-11 sm:h-9" @click="reasonAction = null">{{ t('fulfillment.close') }}</Button>
                    <Button variant="destructive" class="h-11 sm:h-9" :disabled="busy || !reason.trim()" @click="submitReason">{{ t('fulfillment.confirm') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="preview !== null" @update:open="(o: boolean) => !o && (preview = null)">
            <DialogContent class="sm:max-w-4xl">
                <DialogHeader><DialogTitle class="pr-8">{{ preview?.title }}</DialogTitle></DialogHeader>
                <iframe ref="printFrame" :src="preview?.url" :title="preview?.title" class="h-[65dvh] w-full rounded-lg border bg-white" />
                <DialogFooter class="gap-2">
                    <Button variant="outline" class="h-11 sm:h-9" @click="preview = null">{{ t('fulfillment.show.printModalClose') }}</Button>
                    <Button class="h-11 sm:h-9" @click="doPrint">{{ t('fulfillment.show.printModalPrint') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
