<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { field } from '../invoices/partials/usePost';

defineProps<{ month: string; rows: any[] }>();
const { t } = useI18n();
const pick = (e: Event) => router.get(route('hr.report'), { month: (e.target as HTMLInputElement).value }, { preserveState: true });
</script>

<template>
    <Head :title="t('hr.reportTitle')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('hr.reportTitle')" :description="t('hr.reportHint')">
                <template #actions>
                    <label class="text-sm"><span class="sr-only">{{ t('hr.month') }}</span><input type="month" :value="month" :class="field" @change="pick" /></label>
                    <Button variant="outline" as="a" :href="route('hr.report.export', { month })">{{ t('hr.exportSummary') }}</Button>
                    <Button variant="outline" as="a" :href="route('hr.report.export', { month, detail: 1 })">{{ t('hr.exportDetail') }}</Button>
                </template>
            </PageHeader>
            <p v-if="!rows.length" class="rounded-lg border p-6 text-center text-sm">{{ t('hr.noWork') }}</p>
            <details v-for="r in rows" :key="r.user_id" class="rounded-xl border">
                <summary class="focus-visible:ring-ring flex min-h-11 cursor-pointer flex-wrap items-center justify-between gap-2 rounded-xl p-3 text-sm outline-none focus-visible:ring-2">
                    <span><b>{{ r.name }}</b> <span class="text-muted-foreground">{{ r.designation }}<template v-if="!r.on_payroll"> · {{ t('hr.notOnPayroll') }}</template></span></span>
                    <span class="tabular-nums">{{ t('hr.entries') }}: <b>{{ r.entries }}</b> · {{ t('hr.packagings') }}: <b>{{ r.packagings }}</b></span>
                </summary>
                <ul class="max-h-80 overflow-y-auto border-t px-3 text-sm">
                    <li v-for="(i, n) in r.invoices" :key="n" class="flex justify-between gap-2 border-b py-2 last:border-0">
                        <Link :href="route('invoices.show', i.id)" class="text-primary underline">{{ i.number || `#${i.id}` }}</Link>
                        <span>{{ t(`hr.${i.activity}`) }} · {{ i.at }}</span>
                    </li>
                    <li v-if="!r.invoices.length" class="py-2">{{ t('hr.noWork') }}</li>
                </ul>
            </details>
        </div>
    </AppLayout>
</template>
