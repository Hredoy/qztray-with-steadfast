<script setup lang="ts">
import { formatDateTime, formatStatus } from '@/lib/utils';
import { Head, Link, router, usePage } from "@inertiajs/vue3";
import axios from "axios";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { onBeforeUnmount, onMounted, ref, computed } from "vue";

const props = defineProps<{ invoice: any, walink: string, printJobs: any[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: "/dashboard" },
    { title: "Invoices", href: "/invoices" },
    { title: "View", href: `/invoices/${props.invoice.id}` },
];

const page = usePage();
const flash = computed(() => page.props.flash as { success?: string; error?: string } | undefined);

function destroyInvoice() {
    if (!confirm("Delete this invoice?")) return;
    router.delete(`/invoices/${props.invoice.id}`);
}

const bookingInProgress = ref(false);
function bookSteadfast() {
    if (!confirm("Create Steadfast order for this invoice?")) return;
    bookingInProgress.value = true;
    router.post(
        route("invoices.steadfast", props.invoice.id),
        {},
        { onFinish: () => (bookingInProgress.value = false) }
    );
}

/** Pathao courier booking */
const pathaoPanelOpen = ref(false);
const pathaoBookingInProgress = ref(false);
const pathaoCities = ref<Array<{ city_id: number; city_name: string }>>([]);
const pathaoZones = ref<Array<{ zone_id: number; zone_name: string }>>([]);
const pathaoAreas = ref<Array<{ area_id: number; area_name: string }>>([]);
const pathaoLoading = ref({ cities: false, zones: false, areas: false });
const pathaoForm = ref({
    recipient_city: null as number | null,
    recipient_zone: null as number | null,
    recipient_area: null as number | null,
    item_weight: props.invoice.wgt || "0.5",
    item_description: props.invoice.instruction || "",
});

async function openPathaoPanel() {
    pathaoPanelOpen.value = true;
    if (pathaoCities.value.length) return;
    pathaoLoading.value.cities = true;
    try {
        const { data } = await axios.get(route("pathao.cities"));
        pathaoCities.value = data.data ?? [];
    } finally {
        pathaoLoading.value.cities = false;
    }
}

async function onCityChange() {
    pathaoForm.value.recipient_zone = null;
    pathaoForm.value.recipient_area = null;
    pathaoZones.value = [];
    pathaoAreas.value = [];
    if (!pathaoForm.value.recipient_city) return;

    pathaoLoading.value.zones = true;
    try {
        const { data } = await axios.get(route("pathao.zones", pathaoForm.value.recipient_city));
        pathaoZones.value = data.data ?? [];
    } finally {
        pathaoLoading.value.zones = false;
    }
}

async function onZoneChange() {
    pathaoForm.value.recipient_area = null;
    pathaoAreas.value = [];
    if (!pathaoForm.value.recipient_zone) return;

    pathaoLoading.value.areas = true;
    try {
        const { data } = await axios.get(route("pathao.areas", pathaoForm.value.recipient_zone));
        pathaoAreas.value = data.data ?? [];
    } finally {
        pathaoLoading.value.areas = false;
    }
}

function bookPathao() {
    if (!pathaoForm.value.recipient_city || !pathaoForm.value.recipient_zone) {
        alert("Please select a city and zone.");
        return;
    }
    if (!confirm("Create Pathao order for this invoice?")) return;

    pathaoBookingInProgress.value = true;
    router.post(route("invoices.pathao", props.invoice.id), pathaoForm.value, {
        onFinish: () => (pathaoBookingInProgress.value = false),
        onSuccess: () => (pathaoPanelOpen.value = false),
    });
}

/** Carrybee courier booking */
const carrybeePanelOpen = ref(false);
const carrybeeBookingInProgress = ref(false);
const carrybeeCities = ref<Array<{ id: number; name: string }>>([]);
const carrybeeZones = ref<Array<{ id: number; name: string; city_id: number }>>([]);
const carrybeeAreas = ref<Array<{ id: number; name: string; zone_id: number }>>([]);
const carrybeeLoading = ref({ cities: false, zones: false, areas: false });
const carrybeeForm = ref({
    recipient_city: null as number | null,
    recipient_zone: null as number | null,
    recipient_area: null as number | null,
    item_weight: props.invoice.wgt ? Math.round(Number(props.invoice.wgt) * 1000) : 500,
    item_description: props.invoice.instruction || "",
});

async function openCarrybeePanel() {
    carrybeePanelOpen.value = true;
    if (carrybeeCities.value.length) return;
    carrybeeLoading.value.cities = true;
    try {
        const { data } = await axios.get(route("carrybee.cities"));
        carrybeeCities.value = data.data ?? [];
    } finally {
        carrybeeLoading.value.cities = false;
    }
}

async function onCarrybeeCityChange() {
    carrybeeForm.value.recipient_zone = null;
    carrybeeForm.value.recipient_area = null;
    carrybeeZones.value = [];
    carrybeeAreas.value = [];
    if (!carrybeeForm.value.recipient_city) return;

    carrybeeLoading.value.zones = true;
    try {
        const { data } = await axios.get(route("carrybee.zones", carrybeeForm.value.recipient_city));
        carrybeeZones.value = data.data ?? [];
    } finally {
        carrybeeLoading.value.zones = false;
    }
}

async function onCarrybeeZoneChange() {
    carrybeeForm.value.recipient_area = null;
    carrybeeAreas.value = [];
    if (!carrybeeForm.value.recipient_city || !carrybeeForm.value.recipient_zone) return;

    carrybeeLoading.value.areas = true;
    try {
        const { data } = await axios.get(
            route("carrybee.areas", [carrybeeForm.value.recipient_city, carrybeeForm.value.recipient_zone])
        );
        carrybeeAreas.value = data.data ?? [];
    } finally {
        carrybeeLoading.value.areas = false;
    }
}

function bookCarrybee() {
    if (!carrybeeForm.value.recipient_city || !carrybeeForm.value.recipient_zone) {
        alert("Please select a city and zone.");
        return;
    }
    if (!confirm("Create Carrybee order for this invoice?")) return;

    carrybeeBookingInProgress.value = true;
    router.post(route("invoices.carrybee", props.invoice.id), carrybeeForm.value, {
        onFinish: () => (carrybeeBookingInProgress.value = false),
        onSuccess: () => (carrybeePanelOpen.value = false),
    });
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
            <!-- Flash messages -->
            <div v-if="flash?.success" class="mb-4 rounded-lg bg-green-100 px-4 py-2 text-green-800 text-sm">
                {{ flash.success }}
            </div>
            <div v-if="flash?.error" class="mb-4 rounded-lg bg-red-100 px-4 py-2 text-red-800 text-sm">
                {{ flash.error }}
            </div>

            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Invoice #{{ props.invoice.id }}</h2>

                <div class="flex flex-wrap gap-3">
                    <!-- Courier: none booked yet -->
                    <template v-if="!props.invoice.stead_fast_id && !props.invoice.pathao_consignment_id && !props.invoice.carrybee_consignment_id">
                        <button
                            :disabled="bookingInProgress"
                            class="rounded-lg bg-blue-600 px-4 py-2 text-white font-medium hover:bg-blue-700 transition disabled:opacity-50"
                            @click="bookSteadfast"
                        >
                            {{ bookingInProgress ? "Booking…" : "Book with Steadfast" }}
                        </button>
                        <button
                            class="rounded-lg bg-rose-600 px-4 py-2 text-white font-medium hover:bg-rose-700 transition"
                            @click="openPathaoPanel"
                        >
                            Book with Pathao
                        </button>
                        <button
                            class="rounded-lg bg-amber-600 px-4 py-2 text-white font-medium hover:bg-amber-700 transition"
                            @click="openCarrybeePanel"
                        >
                            Book with Carrybee
                        </button>
                    </template>

                    <!-- Booked -->
                    <template v-else>
                        <span v-if="props.invoice.stead_fast_id" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 dark:bg-muted dark:text-foreground font-medium">
                            Steadfast: {{ props.invoice.stead_fast_id }}
                        </span>
                        <span v-if="props.invoice.pathao_consignment_id" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 dark:bg-muted dark:text-foreground font-medium">
                            Pathao: {{ props.invoice.pathao_consignment_id }}
                        </span>
                        <span v-if="props.invoice.carrybee_consignment_id" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 dark:bg-muted dark:text-foreground font-medium">
                            Carrybee: {{ props.invoice.carrybee_consignment_id }}
                        </span>
                        <span v-if="props.invoice.delivery_status" class="rounded-lg bg-blue-50 px-4 py-2 text-sm font-medium text-blue-800 dark:bg-blue-900/40 dark:text-blue-200">
                            Status: {{ formatStatus(props.invoice.delivery_status) }}
                        </span>
                        <button
                            :disabled="trackingRefreshing"
                            class="rounded-lg border px-3 py-2 text-sm disabled:opacity-50"
                            @click="refreshTracking"
                        >
                            {{ trackingRefreshing ? "Refreshing…" : "Refresh Status" }}
                        </button>
                    </template>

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

            <!-- Pathao booking panel -->
            <div v-if="pathaoPanelOpen" class="mb-4 rounded-xl border p-4">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-semibold">Book with Pathao</h3>
                    <button class="text-sm underline" @click="pathaoPanelOpen = false">Close</button>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">City</label>
                        <select
                            v-model="pathaoForm.recipient_city"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground"
                            :disabled="pathaoLoading.cities"
                            @change="onCityChange"
                        >
                            <option :value="null">{{ pathaoLoading.cities ? "Loading…" : "Select city" }}</option>
                            <option v-for="city in pathaoCities" :key="city.city_id" :value="city.city_id">
                                {{ city.city_name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Zone</label>
                        <select
                            v-model="pathaoForm.recipient_zone"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground"
                            :disabled="!pathaoForm.recipient_city || pathaoLoading.zones"
                            @change="onZoneChange"
                        >
                            <option :value="null">{{ pathaoLoading.zones ? "Loading…" : "Select zone" }}</option>
                            <option v-for="zone in pathaoZones" :key="zone.zone_id" :value="zone.zone_id">
                                {{ zone.zone_name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Area (optional)</label>
                        <select
                            v-model="pathaoForm.recipient_area"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground"
                            :disabled="!pathaoForm.recipient_zone || pathaoLoading.areas"
                        >
                            <option :value="null">{{ pathaoLoading.areas ? "Loading…" : "Select area" }}</option>
                            <option v-for="area in pathaoAreas" :key="area.area_id" :value="area.area_id">
                                {{ area.area_name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Weight (kg)</label>
                        <input
                            v-model="pathaoForm.item_weight"
                            type="number"
                            step="0.1"
                            min="0.1"
                            class="w-full rounded-lg border px-3 py-2 text-sm"
                        />
                    </div>

                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Item description</label>
                        <textarea
                            v-model="pathaoForm.item_description"
                            rows="2"
                            class="w-full rounded-lg border px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div class="mt-3">
                    <button
                        :disabled="pathaoBookingInProgress"
                        class="rounded-lg bg-rose-600 px-4 py-2 text-white font-medium hover:bg-rose-700 transition disabled:opacity-50"
                        @click="bookPathao"
                    >
                        {{ pathaoBookingInProgress ? "Booking…" : "Confirm Pathao Booking" }}
                    </button>
                </div>
            </div>

            <!-- Carrybee booking panel -->
            <div v-if="carrybeePanelOpen" class="mb-4 rounded-xl border p-4">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-semibold">Book with Carrybee</h3>
                    <button class="text-sm underline" @click="carrybeePanelOpen = false">Close</button>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">City</label>
                        <select
                            v-model="carrybeeForm.recipient_city"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground"
                            :disabled="carrybeeLoading.cities"
                            @change="onCarrybeeCityChange"
                        >
                            <option :value="null">{{ carrybeeLoading.cities ? "Loading…" : "Select city" }}</option>
                            <option v-for="city in carrybeeCities" :key="city.id" :value="city.id">
                                {{ city.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Zone</label>
                        <select
                            v-model="carrybeeForm.recipient_zone"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground"
                            :disabled="!carrybeeForm.recipient_city || carrybeeLoading.zones"
                            @change="onCarrybeeZoneChange"
                        >
                            <option :value="null">{{ carrybeeLoading.zones ? "Loading…" : "Select zone" }}</option>
                            <option v-for="zone in carrybeeZones" :key="zone.id" :value="zone.id">
                                {{ zone.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Area (optional)</label>
                        <select
                            v-model="carrybeeForm.recipient_area"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground"
                            :disabled="!carrybeeForm.recipient_zone || carrybeeLoading.areas"
                        >
                            <option :value="null">{{ carrybeeLoading.areas ? "Loading…" : "Select area" }}</option>
                            <option v-for="area in carrybeeAreas" :key="area.id" :value="area.id">
                                {{ area.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Weight (grams)</label>
                        <input
                            v-model="carrybeeForm.item_weight"
                            type="number"
                            step="1"
                            min="1"
                            max="25000"
                            class="w-full rounded-lg border px-3 py-2 text-sm"
                        />
                    </div>

                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Item description</label>
                        <textarea
                            v-model="carrybeeForm.item_description"
                            rows="2"
                            class="w-full rounded-lg border px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div class="mt-3">
                    <button
                        :disabled="carrybeeBookingInProgress"
                        class="rounded-lg bg-amber-600 px-4 py-2 text-white font-medium hover:bg-amber-700 transition disabled:opacity-50"
                        @click="bookCarrybee"
                    >
                        {{ carrybeeBookingInProgress ? "Booking…" : "Confirm Carrybee Booking" }}
                    </button>
                </div>
            </div>

            <!-- Your existing details card -->
            <div class="rounded-xl border  p-4 text-sm">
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
