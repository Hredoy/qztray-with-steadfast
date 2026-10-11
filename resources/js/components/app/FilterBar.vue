<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ScanBarcode, Search, X } from 'lucide-vue-next';
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BarcodeScanner from '@/components/BarcodeScanner.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type FilterValues = Record<string, string | undefined>;
export interface FilterChip { key: string; label: string; options: { value: string; label: string }[] }

const props = defineProps<{ filters?: FilterValues; chips?: FilterChip[]; dateRange?: boolean; scan?: boolean }>();
const emit = defineEmits<{ 'update:filters': [FilterValues] }>();
const { t } = useI18n();
const state = reactive<FilterValues>({ ...props.filters });
const scanning = ref(false);
function onScan(code: string) {
    state.search = code;
    scanning.value = false;
    apply();
}
const composing = ref(false); // don't fire mid-IME (Bangla) composition

function apply() {
    const next = Object.fromEntries(Object.entries(state).filter(([, v]) => v)) as FilterValues;
    emit('update:filters', next);
    const keep = Object.fromEntries(new URLSearchParams(location.search));
    for (const k of ['page', 'search', 'from', 'to', ...(props.chips ?? []).map((c) => c.key)]) delete keep[k];
    router.get(location.pathname, { ...keep, ...next }, { preserveState: true, preserveScroll: true, replace: true });
}
let timer: ReturnType<typeof setTimeout> | undefined;
const applySoon = () => { clearTimeout(timer); timer = setTimeout(() => { timer = undefined; if (!composing.value) apply(); }, 300); };
onBeforeUnmount(() => clearTimeout(timer));
const norm = (f?: FilterValues) => JSON.stringify(Object.entries(f ?? {}).filter(([, v]) => v).sort(([a], [b]) => a.localeCompare(b)));
// Resync only when idle (no pending debounce, no IME composition) and the values truly differ; never calls apply().
watch(() => props.filters, (f) => {
    if (timer !== undefined || composing.value || norm(f) === norm(state)) return;
    Object.keys(state).forEach((k) => delete state[k]);
    Object.assign(state, f);
});
const toggle = (key: string, value: string) => { state[key] = state[key] === value ? undefined : value; apply(); };
const clear = () => { Object.keys(state).forEach((k) => delete state[k]); apply(); };
const ring = 'focus-visible:ring-primary/70';
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative min-w-0 flex-1 basis-56">
                <Search class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden="true" />
                <Input v-model="state.search" type="search" :placeholder="t('ui.filter.search')" :aria-label="t('ui.filter.search')" :class="['h-11 pl-9 sm:h-9', ring]"
                    @compositionstart="composing = true" @compositionend="composing = false; applySoon()" @input="applySoon" />
                <button v-if="scan" type="button" class="text-muted-foreground hover:text-foreground absolute inset-y-0 right-0 flex w-10 items-center justify-center" :aria-label="t('common.barcode.scan')" @click="scanning = true"><ScanBarcode class="size-5" /></button>
                <BarcodeScanner v-if="scan" :is-open="scanning" @scanned="onScan" @close="scanning = false" />
            </div>
            <template v-if="dateRange">
                <Input v-model="state.from" type="date" :aria-label="t('ui.filter.from')" :class="['h-11 w-40 sm:h-9', ring]" @change="apply" />
                <Input v-model="state.to" type="date" :aria-label="t('ui.filter.to')" :class="['h-11 w-40 sm:h-9', ring]" @change="apply" />
            </template>
            <Button variant="ghost" class="h-11 sm:h-9" :class="ring" @click="clear"><X />{{ t('ui.filter.clear') }}</Button>
        </div>
        <div v-if="chips?.length" class="flex flex-wrap gap-2">
            <template v-for="chip in chips" :key="chip.key">
                <button v-for="o in chip.options" :key="o.value" type="button" :aria-pressed="state[chip.key] === o.value"
                    class="focus-visible:ring-primary/70 inline-flex min-h-11 items-center rounded-full border px-3 text-sm leading-relaxed outline-none focus-visible:ring-[3px] sm:min-h-8"
                    :class="state[chip.key] === o.value ? 'border-primary bg-primary/10 text-foreground font-medium' : 'hover:bg-accent'"
                    @click="toggle(chip.key, o.value)">{{ o.label }}</button>
            </template>
        </div>
    </div>
</template>
