<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import axios from 'axios';
import { ScanBarcode } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BarcodeScanner from '@/components/BarcodeScanner.vue';
import { useBarcodeWedge } from '@/composables/useBarcodeWedge';

export interface LookupVariant {
    variant_id: number;
    product_id: number;
    name: string;
    variant_name: string | null;
    sku: string | null;
    barcode: string | null;
    price: number;
    last_cost: number;
    available: number;
    in_stock: boolean;
    image: string | null;
}

// mode: sale = show price + block out-of-stock (unless allowPreorder); purchase = show last cost
const props = withDefaults(
    defineProps<{ mode?: 'sale' | 'purchase' | 'any'; continuousScan?: boolean; allowPreorder?: boolean; countable?: boolean }>(),
    { mode: 'any' },
);
const emit = defineEmits<{ select: [v: LookupVariant]; notFound: [code: string] }>();

const { t } = useI18n();
const query = ref('');
const results = ref<LookupVariant[]>([]);
const show = ref(false);
const message = ref('');
const scannerOpen = ref(false);
const input = ref<HTMLInputElement | null>(null);
let timer: ReturnType<typeof setTimeout> | null = null;

const blocked = (v: LookupVariant) => props.mode === 'sale' && !v.in_stock && !props.allowPreorder;

function pick(v: LookupVariant) {
    if (blocked(v)) return;
    emit('select', v);
    query.value = '';
    results.value = [];
    show.value = false;
    message.value = '';
    input.value?.focus();
}

async function fetchLookup(params: Record<string, string>): Promise<LookupVariant[]> {
    const { data } = await axios.get(route('products.lookup'), { params: props.countable ? { ...params, countable: 1 } : params });
    return data;
}

watch(query, (q) => {
    if (timer) clearTimeout(timer);
    message.value = '';
    if (!q.trim()) {
        results.value = [];
        show.value = false;
        return;
    }
    timer = setTimeout(async () => {
        results.value = await fetchLookup({ q: q.trim() });
        show.value = results.value.length > 0;
    }, 250);
});

async function onCode(code: string) {
    if (timer) clearTimeout(timer);
    query.value = '';
    const [hit] = await fetchLookup({ code });
    if (!hit) {
        message.value = props.mode === 'sale' ? t('common.productSelect.notFound') : t('common.productSelect.noCode', { code });
        emit('notFound', code);
    } else if (blocked(hit)) {
        message.value = t('common.productSelect.outOfStock');
    } else {
        pick(hit);
    }
}

const hideSoon = () => setTimeout(() => (show.value = false), 180);
const { onKeydown } = useBarcodeWedge(onCode);
</script>

<template>
    <div class="relative">
        <div class="flex gap-2">
            <input
                ref="input"
                v-model="query"
                type="text"
                autocomplete="off"
                :placeholder="t('common.productSelect.placeholder')"
                class="w-full rounded-lg border p-2 text-sm"
                @keydown="onKeydown"
                @blur="hideSoon"
                @focus="show = results.length > 0"
            />
            <button
                type="button"
                :aria-label="t('common.barcode.scan')"
                class="flex items-center rounded-lg border px-3 hover:bg-gray-100 dark:hover:bg-gray-800"
                @click="scannerOpen = true"
            >
                <ScanBarcode class="size-5" />
            </button>
        </div>
        <p v-if="message" class="mt-1 text-xs text-red-600">{{ message }}</p>

        <div
            v-if="show"
            class="absolute left-0 right-0 top-full z-30 mt-1 max-h-64 overflow-y-auto rounded-lg border bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900"
        >
            <button
                v-for="v in results"
                :key="v.variant_id"
                type="button"
                :disabled="blocked(v)"
                class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left text-sm hover:bg-gray-50 disabled:opacity-50 dark:hover:bg-gray-800"
                @mousedown.prevent="pick(v)"
            >
                <ProductThumb :variant="v.variant_id" />
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">{{ v.name }}</p>
                    <p v-if="v.variant_name" class="truncate text-xs text-gray-500">{{ v.variant_name }}</p>
                    <p v-if="v.sku" class="text-xs text-gray-400">{{ t('common.productSelect.sku') }}: {{ v.sku }}</p>
                </div>
                <div class="shrink-0 text-right">
                    <p v-if="mode !== 'any'" class="font-semibold">
                        ৳{{ Number(mode === 'purchase' ? v.last_cost : v.price).toLocaleString() }}
                    </p>
                    <p class="text-xs" :class="v.in_stock ? 'text-green-600' : 'text-red-500'">
                        {{ blocked(v) ? t('common.productSelect.outOfStock') : t('common.productSelect.stock', { n: v.available }) }}
                    </p>
                </div>
            </button>
        </div>

        <BarcodeScanner
            :is-open="scannerOpen"
            :continuous="continuousScan"
            @scanned="(c: string) => { if (!continuousScan) scannerOpen = false; onCode(c); }"
            @close="scannerOpen = false"
        />
    </div>
</template>
