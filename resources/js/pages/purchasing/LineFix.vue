<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

type Row = Record<string, string | number | null>;
const props = defineProps<{ rows: Row[]; links: string }>();
const { t } = useI18n();
const links = ref(props.links);
const cols = ['purchase_id', 'item_id', 'action', 'name', 'amount', 'cost_type', 'variant_id', 'before_unit_cost', 'after_unit_cost', 'before_last_cost', 'after_last_cost'];
const preview = () => router.get(route('purchase-line-fix.index'), links.value ? { links: links.value } : {}, { preserveState: true });
const apply = () => confirm(t('lineFix.confirm')) && router.post(route('purchase-line-fix.apply'), { links: links.value });
</script>

<template>
    <Head :title="t('lineFix.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('lineFix.title')" :description="t('lineFix.description')" />
            <label class="text-sm">{{ t('lineFix.links') }}
                <input v-model="links" class="w-full rounded-lg border p-2" placeholder="12:34, 15:40" />
            </label>
            <div class="flex gap-2">
                <Button variant="outline" @click="preview">{{ t('lineFix.preview') }}</Button>
                <Button :disabled="!rows.length" @click="apply">{{ t('lineFix.apply') }}</Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th v-for="c in cols" :key="c" class="p-2">{{ t(`lineFix.col.${c}`) }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(r, n) in rows" :key="n" class="border-t"><td v-for="c in cols" :key="c" class="p-2">{{ r[c] ?? '' }}</td></tr>
                        <tr v-if="!rows.length"><td :colspan="cols.length" class="text-muted-foreground p-4 text-center">{{ t('lineFix.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
