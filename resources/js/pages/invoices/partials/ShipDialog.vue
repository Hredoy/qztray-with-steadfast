<script setup lang="ts">
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { field, usePost } from './usePost';

const props = defineProps<{
    invoice: any;
    couriers: { id: number; code: string; name: string; driver: string }[];
}>();
const open = defineModel<boolean>('open', { default: false });
const { t } = useI18n();
const { busy, post } = usePost();

const form = ref({
    courier_id: null as number | null,
    cod_amount: props.invoice.cod ?? 0,
    cost: '' as number | string,
    options: { recipient_city: '', recipient_zone: '', recipient_area: '' } as Record<string, any>,
});
const selected = computed(() => props.couriers.find((c) => c.id === form.value.courier_id));
const needsArea = computed(() => ['pathao', 'carrybee'].includes(selected.value?.driver ?? ''));

type Level = 'cities' | 'zones' | 'areas';
type Opt = { id: number; name: string };
const geo = ref<Record<Level, Opt[]>>({ cities: [], zones: [], areas: [] });
const geoFields = [
    ['cities', 'recipient_city', 'cityId'],
    ['zones', 'recipient_zone', 'zoneId'],
    ['areas', 'recipient_area', 'areaId'],
] as const;

async function loadGeo(level: Level) {
    const o = form.value.options;
    const p = selected.value?.driver === 'pathao';
    const url =
        level === 'cities' ? route(p ? 'pathao.cities' : 'carrybee.cities')
        : level === 'zones' ? route(p ? 'pathao.zones' : 'carrybee.zones', o.recipient_city)
        : p ? route('pathao.areas', o.recipient_zone) : route('carrybee.areas', [o.recipient_city, o.recipient_zone]);
    const [id, name] = !p ? ['id', 'name']
        : level === 'cities' ? ['city_id', 'city_name'] : level === 'zones' ? ['zone_id', 'zone_name'] : ['area_id', 'area_name'];
    try {
        const { data } = await axios.get(url);
        geo.value[level] = (data.data ?? []).map((r: any) => ({ id: r[id], name: r[name] }));
    } catch {
        geo.value[level] = []; // dialog falls back to typing the id
    }
}
watch(selected, () => {
    geo.value = { cities: [], zones: [], areas: [] };
    form.value.options = { recipient_city: '', recipient_zone: '', recipient_area: '' };
    needsArea.value && loadGeo('cities');
});
watch(() => form.value.options.recipient_city, (c) => {
    form.value.options.recipient_zone = '';
    form.value.options.recipient_area = '';
    geo.value.zones = [];
    geo.value.areas = [];
    c && loadGeo('zones');
});
watch(() => form.value.options.recipient_zone, (z) => {
    form.value.options.recipient_area = '';
    geo.value.areas = [];
    z && loadGeo('areas');
});

function submit() {
    if (!form.value.courier_id) return;
    const { options, cost, ...rest } = form.value;
    const opts = Object.fromEntries(Object.entries(options).filter(([, v]) => v !== ''));
    post(route('invoices.ship', props.invoice.id), { ...rest, cost: cost === '' ? null : cost, options: opts }, () => (open.value = false));
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90dvh] overflow-y-auto">
            <DialogHeader><DialogTitle>{{ t('fulfillment.chooseCourier') }}</DialogTitle></DialogHeader>
            <div class="grid gap-3 text-sm">
                <p v-if="!couriers.length" class="text-muted-foreground">{{ t('fulfillment.noCouriers') }}</p>
                <label v-for="c in couriers" :key="c.id" class="has-checked:border-primary has-checked:bg-primary/5 flex min-h-11 items-center gap-2 rounded-md border px-3">
                    <input v-model="form.courier_id" type="radio" :value="c.id" /> {{ c.name }}
                </label>
                <label class="grid gap-1">{{ t('fulfillment.codAmount') }}
                    <input v-model="form.cod_amount" type="number" inputmode="decimal" min="0" step="0.01" :class="field" />
                </label>
                <label class="grid gap-1">{{ t('fulfillment.cost') }}
                    <input v-model="form.cost" type="number" inputmode="decimal" min="0" step="0.01" :class="field" />
                </label>
                <template v-if="needsArea">
                    <label v-for="[level, key, label] in geoFields" :key="level" class="grid gap-1">{{ t(`fulfillment.${label}`) }}
                        <select v-if="geo[level].length" v-model="form.options[key]" :class="field">
                            <option value="">-</option>
                            <option v-for="o in geo[level]" :key="o.id" :value="o.id">{{ o.name }}</option>
                        </select>
                        <input v-else v-model="form.options[key]" type="number" :class="field" />
                    </label>
                </template>
            </div>
            <DialogFooter class="gap-2">
                <Button variant="outline" class="h-11 sm:h-9" @click="open = false">{{ t('fulfillment.close') }}</Button>
                <Button class="h-11 sm:h-9" :disabled="busy || !form.courier_id" @click="submit">{{ t('fulfillment.bookAndShip') }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
