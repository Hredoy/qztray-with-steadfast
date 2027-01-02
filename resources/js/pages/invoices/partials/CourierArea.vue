<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { cachedGeo, type Opt } from './courierGeo';
import { field } from './usePost';

const props = defineProps<{ driver: string }>();
const options = defineModel<Record<string, any>>({ required: true });
const { t } = useI18n();

type Level = 'cities' | 'zones' | 'areas';
const geo = ref<Record<Level, Opt[]>>({ cities: [], zones: [], areas: [] });
const geoFields = [
    ['cities', 'recipient_city', 'cityId'],
    ['zones', 'recipient_zone', 'zoneId'],
    ['areas', 'recipient_area', 'areaId'],
] as const;

async function loadGeo(level: Level) {
    const o = options.value;
    const p = props.driver === 'pathao';
    const url =
        level === 'cities' ? route(p ? 'pathao.cities' : 'carrybee.cities')
        : level === 'zones' ? route(p ? 'pathao.zones' : 'carrybee.zones', o.recipient_city)
        : p ? route('pathao.areas', o.recipient_zone) : route('carrybee.areas', [o.recipient_city, o.recipient_zone]);
    const [id, name] = !p ? ['id', 'name']
        : level === 'cities' ? ['city_id', 'city_name'] : level === 'zones' ? ['zone_id', 'zone_name'] : ['area_id', 'area_name'];
    // Empty list = the field falls back to typing the id.
    geo.value[level] = await cachedGeo(url, id, name);
}

onMounted(() => loadGeo('cities'));
watch(() => options.value.recipient_city, (c) => {
    options.value.recipient_zone = '';
    options.value.recipient_area = '';
    geo.value.zones = [];
    geo.value.areas = [];
    c && loadGeo('zones');
});
watch(() => options.value.recipient_zone, (z) => {
    options.value.recipient_area = '';
    geo.value.areas = [];
    z && loadGeo('areas');
});
</script>

<template>
    <label v-for="[level, key, label] in geoFields" :key="level" class="grid gap-1">{{ t(`fulfillment.${label}`) }}
        <select v-if="geo[level].length" v-model="options[key]" :class="field">
            <option value="">-</option>
            <option v-for="o in geo[level]" :key="o.id" :value="o.id">{{ o.name }}</option>
        </select>
        <input v-else v-model="options[key]" type="number" :class="field" />
    </label>
</template>
