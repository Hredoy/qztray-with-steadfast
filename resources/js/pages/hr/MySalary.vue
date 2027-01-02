<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps<{ month: string; entries: number; packagings: number; current: any | null; payslips: any[] }>();
const { t } = useI18n();
const { money } = useLocale();
</script>

<template>
    <Head :title="t('hr.myTitle')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4">
            <PageHeader :title="t('hr.myTitle')" :description="t('hr.myHint')" />

            <section class="grid gap-2 rounded-xl border p-4 text-sm">
                <h2 class="font-semibold">{{ month }}</h2>
                <template v-if="current">
                    <p class="text-muted-foreground">{{ t('hr.estimate') }}</p>
                    <p class="text-3xl font-semibold tabular-nums">{{ money(current.net) }}</p>
                    <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 tabular-nums">
                        <dt>{{ t('hr.base') }}</dt><dd class="text-right">{{ money(current.base) }}</dd>
                        <dt>{{ t('hr.entries') }}: {{ current.entries }} x {{ money(current.entry_rate) }}</dt><dd class="text-right">{{ money(current.entries * current.entry_rate) }}</dd>
                        <dt>{{ t('hr.packagings') }}: {{ current.packagings }} x {{ money(current.packaging_rate) }}</dt><dd class="text-right">{{ money(current.packagings * current.packaging_rate) }}</dd>
                        <template v-for="a in current.adjustments" :key="a.id">
                            <dt>{{ t(`hr.${a.type}`) }}: {{ a.note }}</dt><dd class="text-right">{{ a.type === 'deduction' ? '-' : '' }}{{ money(a.amount) }}</dd>
                        </template>
                    </dl>
                </template>
                <template v-else>
                    <p>{{ t('hr.notYou') }}</p>
                    <p>{{ t('hr.entries') }}: {{ entries }} · {{ t('hr.packagings') }}: {{ packagings }}</p>
                </template>
            </section>

            <section class="rounded-xl border p-4 text-sm">
                <h2 class="mb-2 font-semibold">{{ t('hr.history') }}</h2>
                <p v-if="!payslips.length" class="text-muted-foreground">{{ t('hr.noHistory') }}</p>
                <ul v-else>
                    <li v-for="p in payslips" :key="p.payslip_id" class="flex flex-wrap items-center justify-between gap-2 border-b py-2 last:border-0">
                        <span>{{ p.month }} · {{ t(`hr.${p.status}`) }}</span>
                        <span class="flex items-center gap-4 tabular-nums">{{ money(p.net) }}<a :href="route('salary.payslip', p.payslip_id)" target="_blank" class="text-primary underline">{{ t('hr.print') }}</a></span>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
