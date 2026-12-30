<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; qty: number; status: string; deposit_at: string | null; customer: string | null; invoice: string | null; invoice_id: number }
interface Group { variant_id: number; name: string; sku: string | null; draft: boolean; demanded: number; quoted: number; ordered: number; to_buy: number; rows: Row[] }
const props = defineProps<{ groups: Group[]; suppliers: { id: number; name: string }[] }>();
const { t } = useI18n();

const open = ref<number[]>([]);
const selected = ref<number[]>([]);
const supplierId = ref<number | null>(null);
const busy = ref(false);

const toggleOpen = (id: number) => { open.value = open.value.includes(id) ? open.value.filter((x) => x !== id) : [...open.value, id]; };
const openRows = (g: Group) => g.rows.filter((r) => r.status === 'open');
const allIds = (g: Group) => g.rows.map((r) => r.id);
const allSelected = (g: Group) => g.rows.length > 0 && g.rows.every((r) => selected.value.includes(r.id));
function toggleGroup(g: Group, on: boolean) {
    const ids = allIds(g);
    selected.value = on ? [...new Set([...selected.value, ...ids])] : selected.value.filter((id) => !ids.includes(id));
}
const toggleRow = (id: number, on: boolean) => { selected.value = on ? [...new Set([...selected.value, id])] : selected.value.filter((x) => x !== id); };
const openIds = computed(() => new Set(props.groups.flatMap((g) => openRows(g).map((r) => r.id))));
const canRequest = computed(() => selected.value.length > 0 && selected.value.every((id) => openIds.value.has(id)) && supplierId.value !== null && !busy.value);
function supplierFailed() {
    if (!selected.value.length || busy.value || !confirm(t('demandPool.confirmFailed', { n: selected.value.length }))) return;
    busy.value = true;
    router.post(route('demand-pool.supplier-failed'), { demand_ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []), onFinish: () => (busy.value = false) });
}

function request() {
    if (!canRequest.value) return;
    busy.value = true;
    router.post(route('demand-pool.request-quotation'), { supplier_id: supplierId.value, demand_ids: selected.value }, { onFinish: () => (busy.value = false) });
}
</script>

<template>
    <Head :title="t('demandPool.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('demandPool.title')" :description="t('demandPool.description')" />

            <div class="flex flex-wrap items-center gap-2 rounded-lg border p-3">
                <span class="text-sm">{{ t('demandPool.selected', { n: selected.length }) }}</span>
                <select v-model="supplierId" class="bg-background h-11 rounded-md border px-2 text-sm sm:h-9" :aria-label="t('demandPool.supplier')">
                    <option :value="null">{{ t('demandPool.chooseSupplier') }}</option>
                    <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
                <Button :disabled="!canRequest" class="h-11 sm:h-9" @click="request">{{ t('demandPool.request') }}</Button>
                <Button variant="destructive" :disabled="!selected.length || busy" class="h-11 sm:h-9" @click="supplierFailed">{{ t('demandPool.supplierFailed') }}</Button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left">
                        <th class="p-2"></th><th class="p-2">{{ t('demandPool.variant') }}</th>
                        <th class="p-2 text-right">{{ t('demandPool.demanded') }}</th><th class="p-2 text-right">{{ t('demandPool.quoted') }}</th>
                        <th class="p-2 text-right">{{ t('demandPool.ordered') }}</th><th class="p-2 text-right">{{ t('demandPool.toBuy') }}</th>
                    </tr></thead>
                    <tbody>
                        <template v-for="g in groups" :key="g.variant_id">
                            <tr class="border-t">
                                <td class="p-2"><input type="checkbox" class="size-5" :checked="allSelected(g)" :aria-label="g.name" @change="toggleGroup(g, ($event.target as HTMLInputElement).checked)" /></td>
                                <td class="p-2"><ProductThumb :variant="g.variant_id" :sku="g.sku" class="mr-2" />
                                    <button type="button" class="text-left font-medium underline-offset-2 hover:underline" @click="toggleOpen(g.variant_id)">{{ g.name }}</button>
                                    <span v-if="g.draft" class="bg-muted ml-2 rounded-full border px-2 py-0.5 text-xs">{{ t('demandPool.newProduct') }}</span>
                                    <p v-if="g.sku" class="text-muted-foreground text-xs">{{ g.sku }}</p>
                                </td>
                                <td class="p-2 text-right">{{ g.demanded }}</td><td class="p-2 text-right">{{ g.quoted }}</td>
                                <td class="p-2 text-right">{{ g.ordered }}</td><td class="p-2 text-right font-semibold">{{ g.to_buy }}</td>
                            </tr>
                            <tr v-for="r in open.includes(g.variant_id) ? g.rows : []" :key="r.id" class="bg-muted/30 border-t text-xs">
                                <td class="p-2"><input type="checkbox" class="size-5" :checked="selected.includes(r.id)" @change="toggleRow(r.id, ($event.target as HTMLInputElement).checked)" /></td>
                                <td class="p-2">{{ r.customer ?? '—' }} · {{ r.invoice ?? '#' + r.invoice_id }}</td>
                                <td class="p-2 text-right" colspan="2">{{ r.deposit_at ?? t('demandPool.noDeposit') }}</td>
                                <td class="p-2 text-right">{{ t(`demandPool.status.${r.status}`) }}</td><td class="p-2 text-right">{{ r.qty }}</td>
                            </tr>
                        </template>
                        <tr v-if="!groups.length"><td colspan="6" class="text-muted-foreground p-4 text-center">{{ t('demandPool.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
