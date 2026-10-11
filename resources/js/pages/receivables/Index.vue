<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; name: string; phone: string | null; limit: number; due: number; current: number; d30: number; d60: number; d90: number; last_reminded?: string | null }
const props = defineProps<{ rows: Row[]; totals: Record<string, number>; filters: { q: string }; template: string }>();
const { t } = useI18n();
const q = ref(props.filters.q);
const money = (v: number) => Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const search = () => router.get(route('receivables.index'), q.value ? { q: q.value } : {}, { preserveState: true });
const cols = ['current', 'd30', 'd60', 'd90'] as const;

// Day 72: WhatsApp reminder. The server records it and hands back the wa.me link; staff send it from their own WhatsApp.
const busy = ref<number | null>(null);
async function remind(r: Row) {
    busy.value = r.id;
    try {
        const { data } = await axios.post(route('receivables.remind', r.id));
        r.last_reminded = new Date().toISOString();
        window.open(data.link, '_blank', 'noopener');
    } finally {
        busy.value = null;
    }
}
const template = ref(props.template);
const editing = ref(false);
const saveTemplate = () => router.post(route('receivables.template'), { template: template.value }, { preserveScroll: true, onSuccess: () => (editing.value = false) });
</script>

<template>
    <Head :title="t('receivables.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('receivables.title')" :description="t('receivables.description')" />
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="text-sm underline" @click="editing = !editing">{{ t('receivables.reminder.edit') }}</button>
                <Link :href="route('customers.segments', { owing: 1 })" class="text-sm underline">{{ t('receivables.reminder.segments') }}</Link>
            </div>
            <form v-if="editing" class="grid max-w-xl gap-2 rounded-xl border p-3 text-sm" @submit.prevent="saveTemplate">
                <label class="grid gap-1">{{ t('receivables.reminder.template') }}<textarea v-model="template" rows="3" maxlength="1000" class="rounded-lg border p-2" /></label>
                <p class="text-muted-foreground text-xs">{{ t('receivables.reminder.placeholders') }}</p>
                <div class="flex gap-2"><button type="submit" class="bg-primary text-primary-foreground rounded-md px-3 py-1.5">{{ t('common.actions.save') }}</button><button type="button" class="rounded-md border px-3 py-1.5" @click="editing = false">{{ t('fulfillment.close') }}</button></div>
            </form>
            <input v-model="q" type="search" class="w-full max-w-sm rounded-lg border p-2 text-sm" :placeholder="t('receivables.search')" @keyup.enter="search" />
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left">
                            <th class="p-2">{{ t('receivables.customer') }}</th>
                            <th class="p-2 text-right">{{ t('receivables.limit') }}</th>
                            <th v-for="c in cols" :key="c" class="p-2 text-right">{{ t(`receivables.${c}`) }}</th>
                            <th class="p-2 text-right">{{ t('receivables.due') }}</th>
                            <th class="p-2" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.id" class="border-t">
                            <td class="p-2"><Link :href="route('customers.show', r.id)" class="underline">{{ r.name }}</Link><div class="text-muted-foreground text-xs">{{ r.phone }}</div></td>
                            <td class="p-2 text-right">{{ r.limit ? money(r.limit) : '—' }}</td>
                            <td v-for="c in cols" :key="c" class="p-2 text-right">{{ r[c] ? money(r[c]) : '' }}</td>
                            <td class="p-2 text-right font-medium">{{ money(r.due) }}</td>
                            <td class="space-x-3 p-2 whitespace-nowrap">
                                <Link :href="route('receivables.statement', r.id)" class="underline">{{ t('receivables.statement') }}</Link>
                                <button type="button" class="underline disabled:opacity-50" :disabled="busy === r.id" @click="remind(r)">{{ t('receivables.reminder.send') }}</button>
                                <span v-if="r.last_reminded" class="text-muted-foreground text-xs">{{ t('receivables.reminder.last', { when: new Date(r.last_reminded).toLocaleDateString() }) }}</span>
                            </td>
                        </tr>
                        <tr v-if="!rows.length"><td colspan="8" class="text-muted-foreground p-4 text-center">{{ t('receivables.empty') }}</td></tr>
                        <tr v-else class="border-t font-semibold">
                            <td class="p-2" colspan="2">{{ t('receivables.total') }}</td>
                            <td v-for="c in cols" :key="c" class="p-2 text-right">{{ money(totals[c]) }}</td>
                            <td class="p-2 text-right">{{ money(totals.due) }}</td><td />
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
