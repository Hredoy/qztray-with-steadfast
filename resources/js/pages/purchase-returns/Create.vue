<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Item { id: number; name: string; unit_cost: number; returnable: number; in_stock: number }
const props = defineProps<{
    purchases: { id: number; label: string }[];
    purchase: { id: number; label: string; items: Item[] } | null;
}>();
const { t } = useI18n();
const form = useForm({
    purchase_import_id: props.purchase?.id ?? ('' as number | ''),
    returned_at: new Date().toISOString().slice(0, 10),
    notes: '',
    items: Object.fromEntries((props.purchase?.items ?? []).map((i) => [i.id, 0])) as Record<number, number>,
});
const pick = (e: Event) => router.get(route('purchase-returns.create'), { purchase: (e.target as HTMLSelectElement).value });
const err = (k: string) => (form.errors as Record<string, string>)[k];
const inp = 'bg-background h-9 rounded-md border px-2 text-sm';
</script>

<template>
    <Head :title="t('purchaseReturns.new')" />
    <AppLayout>
        <form class="flex flex-1 flex-col gap-4 p-4" @submit.prevent="form.post(route('purchase-returns.store'))">
            <PageHeader :title="t('purchaseReturns.new')" />
            <label class="grid max-w-md gap-1 text-sm">{{ t('purchaseReturns.purchase') }}
                <select :value="purchase?.id ?? ''" :class="inp" @change="pick">
                    <option value="" disabled>{{ t('purchaseReturns.selectPurchase') }}</option>
                    <option v-for="p in purchases" :key="p.id" :value="p.id">{{ p.label }}</option>
                </select>
            </label>
            <template v-if="purchase">
                <p v-if="err('purchase')" class="text-destructive text-sm">{{ err('purchase') }}</p>
                <p v-if="err('items')" class="text-destructive text-sm">{{ err('items') }}</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left">
                            <th class="p-2">{{ t('purchaseReturns.product') }}</th><th class="p-2">{{ t('purchaseReturns.unitCost') }}</th>
                            <th class="p-2">{{ t('purchaseReturns.returnable') }}</th><th class="p-2">{{ t('purchaseReturns.inStock') }}</th><th class="p-2">{{ t('purchaseReturns.qty') }}</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="i in purchase.items" :key="i.id" class="border-t">
                                <td class="p-2"><ProductThumb :variant="i.product_variant_id" class="mr-2" />{{ i.name }}</td><td class="p-2">{{ i.unit_cost }}</td><td class="p-2">{{ i.returnable }}</td><td class="p-2">{{ i.in_stock }}</td>
                                <td class="p-2">
                                    <input v-model.number="form.items[i.id]" type="number" min="0" :max="i.returnable" :class="[inp, 'w-24']" />
                                    <div v-if="err(`items.${i.id}`)" class="text-destructive text-xs">{{ err(`items.${i.id}`) }}</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="grid gap-1 text-sm">{{ t('purchaseReturns.date') }}<input v-model="form.returned_at" type="date" :class="inp" required /></label>
                    <label class="grid gap-1 text-sm sm:col-span-2">{{ t('purchaseReturns.notes') }}<input v-model="form.notes" :class="inp" /></label>
                </div>
                <div><Button type="submit" :disabled="form.processing">{{ t('purchaseReturns.save') }}</Button></div>
            </template>
        </form>
    </AppLayout>
</template>
