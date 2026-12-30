<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import FileDrop from '@/components/app/FileDrop.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import ProductSelect, { type LookupVariant } from '@/components/ProductSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';

interface Variant { id: number; name: string | null; variant_name: string | null; sku: string | null; system_qty: number }
interface Preview { counts: Record<string, number>; errors: string[] }

const props = defineProps<{ variants: Variant[]; preview: Preview | null }>();
const { t } = useI18n();
const counted = reactive<Record<number, number | ''>>({});
const hideSystem = ref(false);
const confirm = ref(false);
const busy = ref(false);
const lastScan = ref('');
const errors = computed(() => usePage().props.errors ?? {});

const done = computed(() => Object.entries(counted).filter(([, c]) => c !== '' && c !== undefined));
const diff = (v: Variant) => (counted[v.id] === '' || counted[v.id] === undefined ? null : Number(counted[v.id]) - v.system_qty);
const changed = computed(() => props.variants.filter((v) => (diff(v) ?? 0) !== 0).length);
const previewRows = computed(() => (props.preview ? props.variants.filter((v) => v.id in props.preview!.counts) : []));

// Each scan adds 1 to that variant's count (first scan starts at 1).
function onScan(v: LookupVariant) {
    counted[v.variant_id] = Number(counted[v.variant_id] || 0) + 1;
    lastScan.value = `${v.name}${v.variant_name ? ` - ${v.variant_name}` : ''}`;
}
const upload = ([file]: File[]) => {
    if (file) router.post(route('inventory.stock-count.preview'), { file }, { forceFormData: true, preserveScroll: true });
};
const load = () => Object.entries(props.preview?.counts ?? {}).forEach(([id, c]) => (counted[Number(id)] = c));
const apply = () =>
    router.post(route('inventory.stock-count.apply'), { counts: Object.fromEntries(done.value) } as never, {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => ((busy.value = false), (confirm.value = false)),
        onSuccess: () => Object.keys(counted).forEach((k) => delete counted[Number(k)]),
    });
</script>

<template>
    <Head :title="t('inventory.count.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('inventory.count.title')" :description="t('inventory.count.description')">
                <template #actions>
                    <label class="flex items-center gap-1 text-sm">
                        <input v-model="hideSystem" type="checkbox" /> {{ t('inventory.count.hideSystem') }}
                    </label>
                    <Button as="a" variant="outline" :href="route('inventory.stock-count.template', { hide_system: hideSystem ? 1 : 0 })">{{ t('inventory.count.template') }}</Button>
                    <FileDrop instant compact accept=".xlsx" :max-mb="5" :label="t('inventory.count.upload')" @change="upload" />
                </template>
            </PageHeader>

            <section>
                <ProductSelect mode="any" continuous-scan @select="onScan" />
                <p v-if="lastScan" class="text-muted-foreground mt-1 text-sm" aria-live="polite">{{ t('inventory.count.scanned', { name: lastScan }) }}</p>
            </section>

            <section v-if="preview" class="rounded-lg border p-3" aria-live="polite">
                <div v-if="preview.errors.length" role="alert">
                    <p class="text-destructive font-medium">{{ t('inventory.count.errorsTitle') }}</p>
                    <ul class="mt-1 list-disc ps-5 text-sm"><li v-for="e in preview.errors" :key="e">{{ e }}</li></ul>
                </div>
                <template v-else>
                    <p class="text-sm font-medium">{{ t('inventory.count.previewOk', { n: previewRows.length }) }}</p>
                    <ul class="mt-1 text-sm">
                        <li v-for="v in previewRows" :key="v.id"><ProductThumb :variant="v.id" :size="32" class="mr-2" />
                            {{ v.name }} {{ v.variant_name }}: {{ v.system_qty }} → {{ preview.counts[v.id] }}
                            ({{ preview.counts[v.id] - v.system_qty > 0 ? '+' : '' }}{{ preview.counts[v.id] - v.system_qty }})
                        </li>
                    </ul>
                    <Button class="mt-2" size="sm" variant="outline" @click="load">{{ t('inventory.count.load') }}</Button>
                </template>
            </section>

            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('inventory.count.product') }}</TableHead>
                        <TableHead>{{ t('inventory.count.sku') }}</TableHead>
                        <TableHead class="text-end">{{ t('inventory.count.system') }}</TableHead>
                        <TableHead class="w-32">{{ t('inventory.count.counted') }}</TableHead>
                        <TableHead class="text-end">{{ t('inventory.count.diff') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="v in variants" :key="v.id">
                        <TableCell><ProductThumb :variant="v.id" class="mr-2" />{{ v.name }} <span class="text-muted-foreground">{{ v.variant_name }}</span></TableCell>
                        <TableCell>{{ v.sku }}</TableCell>
                        <TableCell class="text-end">{{ v.system_qty }}</TableCell>
                        <TableCell>
                            <Input v-model.number="counted[v.id]" type="number" min="0" step="1" inputmode="numeric" :aria-label="t('inventory.count.countedFor', { name: v.name ?? '' })" />
                        </TableCell>
                        <TableCell class="text-end" :class="(diff(v) ?? 0) < 0 ? 'text-destructive' : ''">
                            {{ diff(v) === null ? '' : (diff(v)! > 0 ? '+' : '') + diff(v) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <p v-if="errors.counts" class="text-destructive text-sm" role="alert">{{ errors.counts }}</p>
            <div class="flex items-center gap-3">
                <Button :disabled="busy || done.length === 0" @click="confirm = true">{{ t('inventory.count.apply') }}</Button>
                <span class="text-muted-foreground text-sm">{{ t('inventory.count.summary', { counted: done.length, changed }) }}</span>
            </div>

            <ConfirmDialog
                v-model:open="confirm"
                :title="t('inventory.count.confirmTitle')"
                :description="t('inventory.count.confirmBody', { counted: done.length, changed })"
                :confirm-label="t('inventory.count.apply')"
                :loading="busy"
                @confirm="apply"
            />
        </div>
    </AppLayout>
</template>
