<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import ProductSelect, { type LookupVariant } from '@/components/ProductSelect.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

interface Line {
    variant_id: number | null; name: string; draft_product_name: string; draft_options_text: string;
    qty: number; quoted_price: string | number | null; moq: number | null; lead_time_days: number | null; demand_id: number | null; is_free_stock: boolean;
}
const props = defineProps<{
    quotation: { id: number; supplier_id: number; valid_until: string | null; notes: string | null; items: any[] } | null;
    suppliers: { id: number; name: string }[];
}>();
const { t } = useI18n();

const optsToText = (o: Record<string, string> | null) => Object.entries(o ?? {}).map(([k, v]) => `${k}: ${v}`).join(', ');
const textToOpts = (s: string) => Object.fromEntries(s.split(',').map((p) => p.split(':').map((x) => x.trim())).filter((p) => p[0] && p[1]));
const blank = (): Line => ({ variant_id: null, name: '', draft_product_name: '', draft_options_text: '', qty: 1, quoted_price: null, moq: null, lead_time_days: null, demand_id: null, is_free_stock: false });

const form = useForm({
    supplier_id: props.quotation?.supplier_id ?? ('' as number | ''),
    valid_until: props.quotation?.valid_until ?? '',
    notes: props.quotation?.notes ?? '',
    lines: (props.quotation?.items ?? []).map((i): Line => ({ ...i, draft_product_name: i.draft_product_name ?? '', draft_options_text: optsToText(i.draft_options) })) as Line[],
});

function addVariant(v: LookupVariant) {
    const existing = form.lines.find((l) => l.variant_id === v.variant_id);
    if (existing) existing.qty++;
    else form.lines.push({ ...blank(), variant_id: v.variant_id, name: [v.name, v.variant_name].filter(Boolean).join(' ') });
}

function submit() {
    form.transform((d) => ({
        supplier_id: d.supplier_id, valid_until: d.valid_until || null, notes: d.notes || null,
        items: d.lines.map((l) => ({
            variant_id: l.variant_id, draft_product_name: l.variant_id ? null : l.draft_product_name,
            draft_options: l.variant_id ? null : textToOpts(l.draft_options_text),
            qty: l.qty, quoted_price: l.quoted_price === '' ? null : l.quoted_price, moq: l.moq, lead_time_days: l.lead_time_days,
            demand_id: l.demand_id, is_free_stock: l.is_free_stock,
        })),
    }));
    if (props.quotation) form.put(route('purchase-quotations.update', props.quotation.id));
    else form.post(route('purchase-quotations.store'));
}
const inp = 'bg-background h-9 rounded-md border px-2 text-sm';
const err = (k: string) => (form.errors as Record<string, string>)[k];
</script>

<template>
    <Head :title="quotation ? t('purchasing.edit') : t('purchasing.new')" />
    <AppLayout>
        <form class="flex flex-1 flex-col gap-4 p-4" @submit.prevent="submit">
            <PageHeader :title="quotation ? t('purchasing.edit') : t('purchasing.new')" />
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="grid gap-1 text-sm">{{ t('purchasing.supplier') }}
                    <select v-model="form.supplier_id" :class="inp" required>
                        <option value="" disabled>{{ t('purchasing.selectSupplier') }}</option>
                        <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                    <span v-if="form.errors.supplier_id" class="text-destructive text-xs">{{ form.errors.supplier_id }}</span>
                </label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.validUntil') }}<input v-model="form.valid_until" type="date" :class="inp" /></label>
                <label class="grid gap-1 text-sm">{{ t('purchasing.notes') }}<input v-model="form.notes" type="text" :class="inp" /></label>
            </div>

            <div class="grid gap-2">
                <h2 class="text-sm font-semibold">{{ t('purchasing.items') }}</h2>
                <ProductSelect mode="purchase" continuous-scan @select="addVariant" />
                <Button type="button" variant="outline" size="sm" class="w-fit" @click="form.lines.push(blank())">{{ t('purchasing.addNewProduct') }}</Button>
                <p v-if="form.errors.items" class="text-destructive text-xs">{{ form.errors.items }}</p>
            </div>

            <div v-for="(l, n) in form.lines" :key="n" class="grid gap-2 rounded-lg border p-3 sm:grid-cols-6">
                <div class="sm:col-span-2">
                    <div v-if="l.variant_id" class="flex items-center gap-2 text-sm font-medium"><ProductThumb :variant="l.variant_id" />{{ l.name }}</div>
                    <template v-else>
                        <input v-model="l.draft_product_name" type="text" :class="[inp, 'w-full']" :placeholder="t('purchasing.draftName')" :aria-label="t('purchasing.draftName')" />
                        <input v-model="l.draft_options_text" type="text" :class="[inp, 'mt-1 w-full']" :placeholder="t('purchasing.draftOptions')" :aria-label="t('purchasing.draftOptions')" />
                    </template>
                    <span v-if="err(`items.${n}.variant_id`)" class="text-destructive text-xs">{{ err(`items.${n}.variant_id`) }}</span>
                </div>
                <input v-model.number="l.qty" type="number" min="1" :class="inp" :aria-label="t('purchasing.qty')" :placeholder="t('purchasing.qty')" />
                <input v-model.number="l.moq" type="number" min="0" :class="inp" :aria-label="t('purchasing.moq')" :placeholder="t('purchasing.moq')" />
                <input v-model.number="l.lead_time_days" type="number" min="0" :class="inp" :aria-label="t('purchasing.leadTime')" :placeholder="t('purchasing.leadTime')" />
                <input v-model="l.quoted_price" type="number" min="0" step="0.01" :class="inp" :aria-label="t('purchasing.quotedPrice')" :placeholder="t('purchasing.quotedPrice')" />
                <label class="flex items-center gap-2 text-sm"><input v-model="l.is_free_stock" type="checkbox" />{{ t('purchasing.freeStock') }}</label>
                <Button type="button" variant="ghost" size="sm" @click="form.lines.splice(n, 1)">{{ t('purchasing.remove') }}</Button>
            </div>

            <div><Button type="submit" :disabled="form.processing">{{ t('purchasing.save') }}</Button></div>
        </form>
    </AppLayout>
</template>
