<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { toast } from 'vue-sonner';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { field } from '../invoices/partials/usePost';

const props = defineProps<{ employees: any[]; designations: { id: number; name: string; template: Record<string, number> | null }[]; canAssignDesignation: boolean }>();
const { t } = useI18n();
const keys = ['base', 'entry_rate', 'packaging_rate'] as const;
const labels = { base: 'base', entry_rate: 'entryRate', packaging_rate: 'packagingRate' };

const people = reactive<Record<number, any>>({});
const templates = reactive<Record<number, any>>({});
watch(
    () => [props.employees, props.designations],
    () => {
        for (const e of props.employees) people[e.id] = { on_payroll: e.on_payroll, ...Object.fromEntries(keys.map((k) => [k, e.override?.[k] ?? ''])) };
        for (const d of props.designations) templates[d.id] = Object.fromEntries(keys.map((k) => [k, d.template?.[k] ?? '']));
    },
    { immediate: true },
);
const save = (url: string, data: Record<string, any>) =>
    router.put(url, data, { preserveScroll: true, onError: (e) => toast.error(Object.values(e)[0]) });
const saveEmployee = (id: number) => save(route('hr.employees.update', id), { ...people[id], ...Object.fromEntries(keys.map((k) => [k, people[id][k] === '' ? null : people[id][k]])) });
</script>

<template>
    <Head :title="t('hr.employeesTitle')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-6 p-4">
            <PageHeader :title="t('hr.employeesTitle')" :description="t('hr.employeesHint')">
                <template v-if="canAssignDesignation" #actions>
                    <Link :href="route('settings.access.index')" class="text-primary text-sm underline">{{ t('hr.assignDesignation') }}</Link>
                </template>
            </PageHeader>

            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full min-w-[48rem] text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr><th class="p-3">{{ t('hr.employee') }}</th><th class="p-3">{{ t('hr.onPayroll') }}</th><th v-for="k in keys" :key="k" class="p-3">{{ t(`hr.${labels[k]}`) }}</th><th class="p-3"></th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="e in employees" :key="e.id" class="border-t">
                            <td class="p-3"><div class="font-medium">{{ e.name }}</div><div class="text-muted-foreground text-xs">{{ e.designation ?? '-' }}</div></td>
                            <td class="p-3"><input v-model="people[e.id].on_payroll" type="checkbox" class="size-5" :aria-label="`${t('hr.onPayroll')}: ${e.name}`" /></td>
                            <td v-for="k in keys" :key="k" class="p-3"><input v-model="people[e.id][k]" type="number" step="0.01" min="0" :placeholder="String(e.override?.[k] == null ? e[k] : '')" :aria-label="`${e.name}: ${t(`hr.${labels[k]}`)}`" :class="field" /></td>
                            <td class="p-3 text-right"><Button size="sm" variant="outline" @click="saveEmployee(e.id)">{{ t('hr.save') }}</Button></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h2 class="text-base font-semibold">{{ t('hr.templates') }}</h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr><th class="p-3">{{ t('hr.designation') }}</th><th v-for="k in keys" :key="k" class="p-3">{{ t(`hr.${labels[k]}`) }}</th><th class="p-3"></th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in designations" :key="d.id" class="border-t">
                            <td class="p-3 font-medium">{{ d.name }}<div v-if="!d.template" class="text-muted-foreground text-xs font-normal">{{ t('hr.noTemplate') }}</div></td>
                            <td v-for="k in keys" :key="k" class="p-3"><input v-model="templates[d.id][k]" type="number" step="0.01" min="0" :aria-label="`${d.name}: ${t(`hr.${labels[k]}`)}`" :class="field" /></td>
                            <td class="p-3 text-right"><Button size="sm" variant="outline" @click="save(route('hr.templates.update', d.id), templates[d.id])">{{ t('hr.save') }}</Button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
