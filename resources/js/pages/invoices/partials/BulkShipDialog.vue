<script setup lang="ts">
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import CourierArea from './CourierArea.vue';
import { field, usePost } from './usePost';

const props = defineProps<{ ids: number[]; couriers: { id: number; name: string; driver: string }[] }>();
const emit = defineEmits<{ done: [] }>();
const open = defineModel<boolean>('open', { default: false });
const { t } = useI18n();
const { busy, post } = usePost();

const MAX = 25;
const courierId = ref<number | null>(null);
const courier = computed(() => props.couriers.find((c) => c.id === courierId.value));
const needsArea = computed(() => ['pathao', 'carrybee'].includes(courier.value?.driver ?? ''));
const parcels = ref<any[]>([]);
const skipped = ref(0);
const loading = ref(false);
const tooMany = ref(false);
const noArea = () => ({ recipient_city: '', recipient_zone: '', recipient_area: '' });

watch(open, async (isOpen) => {
    if (!isOpen) return;
    courierId.value = null;
    parcels.value = [];
    skipped.value = 0;
    // The list endpoint takes 100 ids; above that only the limit message is shown.
    tooMany.value = props.ids.length > 100;
    if (tooMany.value) return;
    loading.value = true;
    try {
        const { data } = await axios.get(route('invoices.ship.list', { ids: props.ids }));
        const ready = data.filter((r: any) => r.shippable);
        skipped.value = data.length - ready.length;
        parcels.value = ready.map((r: any) => ({ ...r, cod_amount: r.cod, cost: r.delivery_charge || '', options: noArea() }));
    } catch {
        toast.error(t('fulfillment.bulkShip.loadFailed'));
    } finally {
        loading.value = false;
    }
});
watch(courierId, () => parcels.value.forEach((p) => (p.options = noArea())));

const ready = computed(() => !!courier.value && parcels.value.length > 0 && parcels.value.length <= MAX
    && parcels.value.every((p) => p.cod_amount !== '' && (!needsArea.value || (p.options.recipient_city && p.options.recipient_zone))));

function submit() {
    const body = parcels.value.map(({ id, cod_amount, cost, options }) => ({
        id, cod_amount, cost: cost === '' ? null : cost, options: Object.fromEntries(Object.entries(options).filter(([, v]) => v !== '')),
    }));
    post(route('invoices.ship.bulk'), { courier_id: courierId.value, parcels: body }, () => {
        open.value = false;
        emit('done');
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader><DialogTitle>{{ t('fulfillment.bulkShip.title') }}</DialogTitle></DialogHeader>
            <div class="grid gap-3 text-sm">
                <p v-if="!couriers.length" class="text-muted-foreground">{{ t('fulfillment.noCouriers') }}</p>
                <label v-for="c in couriers" :key="c.id" class="has-checked:border-primary has-checked:bg-primary/5 flex min-h-11 items-center gap-2 rounded-md border px-3">
                    <input v-model="courierId" type="radio" :value="c.id" /> {{ c.name }}
                </label>
                <p v-if="loading" class="text-muted-foreground">…</p>
                <p v-if="skipped" class="text-muted-foreground">{{ t('fulfillment.bulkShip.skipped', { n: skipped }) }}</p>
                <p v-if="tooMany || parcels.length > MAX" class="text-destructive" role="alert">{{ t('fulfillment.bulkShip.tooMany', { n: MAX }) }}</p>
                <fieldset v-for="p in parcels" :key="p.id" class="grid gap-2 rounded-md border p-3 sm:grid-cols-2">
                    <legend class="px-1 font-medium">{{ p.invoice_id }} · {{ p.name }}</legend>
                    <p class="text-muted-foreground text-xs sm:col-span-2">{{ p.address }} · {{ t('fulfillment.bulkShip.due') }} ৳{{ p.due }}</p>
                    <label class="grid gap-1">{{ t('fulfillment.codAmount') }}
                        <input v-model="p.cod_amount" type="number" inputmode="decimal" min="0" step="0.01" :class="field" />
                    </label>
                    <label class="grid gap-1">{{ t('fulfillment.cost') }}
                        <input v-model="p.cost" type="number" inputmode="decimal" min="0" step="0.01" :class="field" />
                    </label>
                    <p v-if="Number(p.cod_amount) !== p.due" class="text-destructive text-xs sm:col-span-2" role="alert">{{ t('fulfillment.bulkShip.codDiffers') }}</p>
                    <CourierArea v-if="needsArea" :key="courier!.driver" v-model="p.options" :driver="courier!.driver" />
                </fieldset>
            </div>
            <DialogFooter class="gap-2">
                <Button variant="outline" class="h-11 sm:h-9" @click="open = false">{{ t('fulfillment.close') }}</Button>
                <Button class="h-11 sm:h-9" :disabled="busy || !ready" @click="submit">{{ t('fulfillment.bookAndShip') }} ({{ parcels.length }})</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
