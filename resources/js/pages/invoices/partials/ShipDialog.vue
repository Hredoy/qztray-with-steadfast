<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import CourierArea from './CourierArea.vue';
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
    // Starts at what the customer was charged for delivery; staff can change it.
    cost: (Number(props.invoice.delivery_charge) || '') as number | string,
    options: { recipient_city: '', recipient_zone: '', recipient_area: '' } as Record<string, any>,
});
const selected = computed(() => props.couriers.find((c) => c.id === form.value.courier_id));
const needsArea = computed(() => ['pathao', 'carrybee'].includes(selected.value?.driver ?? ''));

watch(selected, () => (form.value.options = { recipient_city: '', recipient_zone: '', recipient_area: '' }));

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
                <CourierArea v-if="needsArea" :key="selected!.driver" v-model="form.options" :driver="selected!.driver" />
            </div>
            <DialogFooter class="gap-2">
                <Button variant="outline" class="h-11 sm:h-9" @click="open = false">{{ t('fulfillment.close') }}</Button>
                <Button class="h-11 sm:h-9" :disabled="busy || !form.courier_id" @click="submit">{{ t('fulfillment.bookAndShip') }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
