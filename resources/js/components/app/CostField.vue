<script setup lang="ts">
// last_cost is never typed directly: either keep the existing value or explicitly set a new one.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ lastCost: number | string | null; modelValue: number | string | null }>();
const emit = defineEmits<{ 'update:modelValue': [value: number | string | null] }>();
const { t } = useI18n();
const setNew = computed(() => props.modelValue !== null && props.modelValue !== undefined); // derived so bulk-apply can switch rows to 'set new'
const value = computed({ get: () => props.modelValue, set: (v) => emit('update:modelValue', v) });

function toggle(on: boolean) {
    emit('update:modelValue', on ? '' : null); // null = keep existing
}
</script>

<template>
    <div class="space-y-1 text-sm">
        <div>{{ t('products.costLast') }}: <strong>{{ lastCost ?? '—' }}</strong></div>
        <label class="mr-3 inline-flex items-center gap-1"><input type="radio" :checked="!setNew" @change="toggle(false)" />{{ t('products.costUseExisting') }}</label>
        <label class="inline-flex items-center gap-1"><input type="radio" :checked="setNew" @change="toggle(true)" />{{ t('products.costSetNew') }}</label>
        <input v-if="setNew" v-model="value" type="number" min="0" step="0.01" :aria-label="t('products.costNew')" class="block w-32 rounded border bg-background p-1.5" />
    </div>
</template>
