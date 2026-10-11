<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';

interface SeriesPoint {
    period: string;
    label: string;
    total: number;
    orders: number;
    purchases: number;
}

interface SeriesResponse {
    granularity: 'monthly' | 'daily';
    start: string;
    end: string;
    series: SeriesPoint[];
    totalSales: number;
    totalOrders: number;
    totalPurchases: number;
    totalProfit: number;
}

const props = defineProps<{
    initial: SeriesResponse;
}>();

const granularity = ref<'monthly' | 'daily'>(props.initial.granularity);
const startDate = ref(props.initial.start);
const endDate = ref(props.initial.end);
const series = ref<SeriesPoint[]>(props.initial.series);
const totalSales = ref(props.initial.totalSales);
const totalOrders = ref(props.initial.totalOrders);
const totalPurchases = ref(props.initial.totalPurchases);
const totalProfit = ref(props.initial.totalProfit);
const loading = ref(false);
const errorMessage = ref<string | null>(null);

const defaultStart = props.initial.start;
const defaultEnd = props.initial.end;
const defaultGranularity = props.initial.granularity;

let fetchToken = 0;
let debounceTimer: number | undefined;

function money(value: number) {
    return '৳' + Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 0 });
}

function compactMoney(value: number) {
    if (value >= 1_000_000) return '৳' + (value / 1_000_000).toFixed(1).replace(/\.0$/, '') + 'M';
    if (value >= 1_000) return '৳' + (value / 1_000).toFixed(1).replace(/\.0$/, '') + 'k';
    return '৳' + Math.round(value);
}

async function fetchSeries() {
    const token = ++fetchToken;
    loading.value = true;
    errorMessage.value = null;

    const params = new URLSearchParams({
        start: startDate.value,
        end: endDate.value,
        granularity: granularity.value,
    });

    try {
        const res = await fetch(route('dashboard.sales-series') + '?' + params.toString(), {
            headers: { Accept: 'application/json' },
        });

        if (!res.ok) throw new Error('Request failed');

        const data: SeriesResponse = await res.json();

        if (token !== fetchToken) return; // a newer request has already landed

        series.value = data.series;
        totalSales.value = data.totalSales;
        totalOrders.value = data.totalOrders;
        totalPurchases.value = data.totalPurchases;
        totalProfit.value = data.totalProfit;
    } catch (e) {
        if (token === fetchToken) errorMessage.value = 'Could not load sales data.';
    } finally {
        if (token === fetchToken) loading.value = false;
    }
}

function scheduleFetch() {
    if (debounceTimer) window.clearTimeout(debounceTimer);
    debounceTimer = window.setTimeout(fetchSeries, 300);
}

watch([startDate, endDate, granularity], () => {
    if (!startDate.value || !endDate.value) return;
    scheduleFetch();
});

onBeforeUnmount(() => {
    if (debounceTimer) window.clearTimeout(debounceTimer);
});

function resetRange() {
    granularity.value = defaultGranularity;
    startDate.value = defaultStart;
    endDate.value = defaultEnd;
}

// ---- Chart geometry ----
const VBW = 1000;
const VBH = 300;
const MARGIN = { top: 16, right: 12, bottom: 30, left: 54 };
const chartWidth = VBW - MARGIN.left - MARGIN.right;
const chartHeight = VBH - MARGIN.top - MARGIN.bottom;

const maxValue = computed(() => {
    const max = Math.max(0, ...series.value.map((p) => Math.max(p.total, p.purchases)));
    return max <= 0 ? 1 : max;
});

const gridLines = computed(() => {
    const steps = 4;
    return Array.from({ length: steps + 1 }, (_, i) => (maxValue.value / steps) * i);
});

const barSlotWidth = computed(() => (series.value.length ? chartWidth / series.value.length : chartWidth));

// Sales and purchases render as a paired group per period — narrower than a single
// bar would be, with a hairline surface gap between the two so they read as
// distinct marks rather than one wide block.
const GROUP_GAP = 2;

const bars = computed(() =>
    series.value.map((point, index) => {
        const groupWidth = Math.max(4, barSlotWidth.value * (series.value.length > 60 ? 0.9 : 0.62));
        const barWidth = Math.max(1, (groupWidth - GROUP_GAP) / 2);
        const groupX = MARGIN.left + index * barSlotWidth.value + (barSlotWidth.value - groupWidth) / 2;

        const salesH = (point.total / maxValue.value) * chartHeight;
        const purchasesH = (point.purchases / maxValue.value) * chartHeight;

        return {
            ...point,
            salesX: groupX,
            salesY: MARGIN.top + (chartHeight - salesH),
            salesHeight: Math.max(salesH, point.total > 0 ? 1 : 0),
            purchasesX: groupX + barWidth + GROUP_GAP,
            purchasesY: MARGIN.top + (chartHeight - purchasesH),
            purchasesHeight: Math.max(purchasesH, point.purchases > 0 ? 1 : 0),
            width: barWidth,
        };
    }),
);

const labelStep = computed(() => Math.max(1, Math.ceil(series.value.length / 8)));

const hoverIndex = ref<number | null>(null);
const tooltipStyle = ref<{ left: string; top: string } | null>(null);

function onChartMouseMove(event: MouseEvent) {
    if (!series.value.length) return;

    const svg = event.currentTarget as SVGSVGElement;
    const rect = svg.getBoundingClientRect();

    // The SVG keeps its aspect ratio (default "xMidYMid meet"), so unless the
    // container happens to match the viewBox ratio exactly, the rendered chart
    // is letterboxed inside `rect` — mapping the cursor with raw rect.width
    // drifts further off the real bar the further it is from center. Account
    // for the actual scale/offset before converting back to viewBox units.
    const scale = Math.min(rect.width / VBW, rect.height / VBH);
    const offsetX = (rect.width - VBW * scale) / 2;
    const offsetY = (rect.height - VBH * scale) / 2;

    const relX = (event.clientX - rect.left - offsetX) / scale;

    if (relX < MARGIN.left || relX > VBW - MARGIN.right) {
        hoverIndex.value = null;
        tooltipStyle.value = null;
        return;
    }

    let index = Math.floor((relX - MARGIN.left) / barSlotWidth.value);
    index = Math.min(Math.max(index, 0), series.value.length - 1);
    hoverIndex.value = index;

    // Anchor the tooltip to the hovered bar's real on-screen position (same
    // scale/offset correction) instead of the raw cursor, so it stays put
    // and always matches the highlighted bar.
    const barCenterX = MARGIN.left + index * barSlotWidth.value + barSlotWidth.value / 2;
    const bar = bars.value[index];
    const barTopY = bar ? Math.min(bar.salesY, bar.purchasesY) : MARGIN.top;

    tooltipStyle.value = {
        left: `${((offsetX + barCenterX * scale) / rect.width) * 100}%`,
        top: `${((offsetY + barTopY * scale) / rect.height) * 100}%`,
    };
}

function onChartMouseLeave() {
    hoverIndex.value = null;
    tooltipStyle.value = null;
}

const hoveredPoint = computed(() => (hoverIndex.value !== null ? series.value[hoverIndex.value] : null));
const isProfit = computed(() => totalProfit.value >= 0);
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-6">
                <div>
                    <div class="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: 'var(--series-sales)' }" />
                        Total sales
                    </div>
                    <div class="text-2xl font-bold">{{ money(totalSales) }}</div>
                    <div class="text-xs text-muted-foreground">{{ totalOrders.toLocaleString() }} invoice(s)</div>
                </div>

                <div>
                    <div class="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: 'var(--series-purchases)' }" />
                        Total purchases
                    </div>
                    <div class="text-2xl font-bold">{{ money(totalPurchases) }}</div>
                    <div class="text-xs text-muted-foreground">confirmed imports</div>
                </div>

                <div>
                    <div class="text-sm text-muted-foreground">{{ isProfit ? 'Net profit' : 'Net loss' }}</div>
                    <div class="text-2xl font-bold" :class="isProfit ? 'text-green-600' : 'text-destructive'">
                        {{ money(Math.abs(totalProfit)) }}
                    </div>
                    <div class="text-xs text-muted-foreground">sales &minus; purchases, in range</div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1 rounded-lg border p-1">
                    <button
                        type="button"
                        class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                        :class="granularity === 'monthly' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
                        @click="granularity = 'monthly'"
                    >
                        Monthly
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                        :class="granularity === 'daily' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'"
                        @click="granularity = 'daily'"
                    >
                        Daily
                    </button>
                </div>

                <input v-model="startDate" type="date" class="rounded-lg border bg-background px-2 py-1.5 text-xs" :max="endDate" />
                <span class="text-xs text-muted-foreground">to</span>
                <input v-model="endDate" type="date" class="rounded-lg border bg-background px-2 py-1.5 text-xs" :min="startDate" />

                <button type="button" class="rounded-lg border px-2.5 py-1.5 text-xs hover:bg-muted" @click="resetRange">
                    Reset
                </button>
            </div>
        </div>

        <div class="relative">
            <div v-if="loading" class="absolute right-2 top-2 text-xs text-muted-foreground">Loading…</div>
            <div v-if="errorMessage" class="absolute right-2 top-2 text-xs text-red-600">{{ errorMessage }}</div>

            <svg
                :viewBox="`0 0 ${VBW} ${VBH}`"
                class="h-64 w-full touch-none select-none sm:h-72"
                @mousemove="onChartMouseMove"
                @mouseleave="onChartMouseLeave"
            >
                <!-- gridlines + y-axis labels -->
                <g v-for="(value, i) in gridLines" :key="i">
                    <line
                        :x1="MARGIN.left"
                        :x2="VBW - MARGIN.right"
                        :y1="MARGIN.top + (chartHeight - (value / maxValue) * chartHeight)"
                        :y2="MARGIN.top + (chartHeight - (value / maxValue) * chartHeight)"
                        class="stroke-border"
                        stroke-width="1"
                    />
                    <text
                        :x="MARGIN.left - 8"
                        :y="MARGIN.top + (chartHeight - (value / maxValue) * chartHeight)"
                        text-anchor="end"
                        dominant-baseline="middle"
                        class="fill-muted-foreground"
                        font-size="11"
                    >
                        {{ compactMoney(value) }}
                    </text>
                </g>

                <!-- bars: sales vs purchases, paired per period -->
                <template v-for="(bar, i) in bars" :key="bar.period">
                    <rect
                        :x="bar.salesX"
                        :y="bar.salesY"
                        :width="bar.width"
                        :height="bar.salesHeight"
                        rx="2"
                        :style="{ fill: 'var(--series-sales)' }"
                        class="transition-opacity"
                        :class="hoverIndex !== null && hoverIndex !== i ? 'opacity-40' : 'opacity-100'"
                    />
                    <rect
                        :x="bar.purchasesX"
                        :y="bar.purchasesY"
                        :width="bar.width"
                        :height="bar.purchasesHeight"
                        rx="2"
                        :style="{ fill: 'var(--series-purchases)' }"
                        class="transition-opacity"
                        :class="hoverIndex !== null && hoverIndex !== i ? 'opacity-40' : 'opacity-100'"
                    />
                </template>

                <!-- hover cursor line -->
                <line
                    v-if="hoverIndex !== null"
                    :x1="MARGIN.left + hoverIndex * barSlotWidth + barSlotWidth / 2"
                    :x2="MARGIN.left + hoverIndex * barSlotWidth + barSlotWidth / 2"
                    :y1="MARGIN.top"
                    :y2="MARGIN.top + chartHeight"
                    class="stroke-muted-foreground"
                    stroke-width="1"
                    stroke-dasharray="3 3"
                />

                <!-- x-axis labels -->
                <text
                    v-for="(point, i) in series"
                    v-show="i % labelStep === 0 || i === series.length - 1"
                    :key="point.period"
                    :x="MARGIN.left + i * barSlotWidth + barSlotWidth / 2"
                    :y="VBH - 10"
                    text-anchor="middle"
                    class="fill-muted-foreground"
                    font-size="11"
                >
                    {{ point.label }}
                </text>
            </svg>

            <div
                v-if="hoveredPoint"
                class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-full rounded-lg border bg-popover px-3 py-2 text-xs shadow-md"
                :style="{ left: tooltipStyle?.left, top: `calc(${tooltipStyle?.top} - 10px)` }"
            >
                <div class="mb-1 font-semibold">{{ hoveredPoint.label }}</div>
                <div class="flex items-center gap-1.5">
                    <span class="h-2 w-2 rounded-sm" :style="{ backgroundColor: 'var(--series-sales)' }" />
                    <span class="text-muted-foreground">Sales</span>
                    <span class="ml-auto font-medium">{{ money(hoveredPoint.total) }}</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="h-2 w-2 rounded-sm" :style="{ backgroundColor: 'var(--series-purchases)' }" />
                    <span class="text-muted-foreground">Purchases</span>
                    <span class="ml-auto font-medium">{{ money(hoveredPoint.purchases) }}</span>
                </div>
                <div class="mt-1 text-muted-foreground">{{ hoveredPoint.orders }} invoice(s)</div>
            </div>

            <div
                v-if="!loading && !series.some((p) => p.total > 0 || p.purchases > 0)"
                class="mt-2 text-center text-sm text-muted-foreground"
            >
                No sales or purchases in this range.
            </div>
        </div>

        <!-- legend: identity is never color-alone -->
        <div class="flex items-center gap-4 text-xs text-muted-foreground">
            <div class="flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: 'var(--series-sales)' }" />
                Sales
            </div>
            <div class="flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: 'var(--series-purchases)' }" />
                Purchases
            </div>
        </div>
    </div>
</template>
