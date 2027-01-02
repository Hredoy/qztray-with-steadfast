<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { toast } from 'vue-sonner';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { field } from '../invoices/partials/usePost';

const props = defineProps<{ month: string; rows: any[]; canFinalise: boolean }>();
const { t } = useI18n();
const { money } = useLocale();

const busy = ref(false);
const send = (method: 'post' | 'delete', url: string, data: Record<string, any> = {}, done: () => void = () => {}) => {
    busy.value = true;
    router.visit(url, { method, data, preserveScroll: true, onSuccess: done, onError: (e) => toast.error(Object.values(e)[0]), onFinish: () => (busy.value = false) });
};
const pick = (e: Event) => router.get(route('hr.payroll'), { month: (e.target as HTMLInputElement).value }, { preserveState: true });

const generating = ref(false);
const generate = () => send('post', route('hr.payroll.generate'), { month: props.month }, () => (generating.value = false));

const adjusting = ref<number | null>(null);
const adj = ref({ type: 'bonus', amount: '', note: '' });
const adjRow = () => props.rows.find((r) => r.user_id === adjusting.value);
function openAdjust(row: any) {
    adj.value = { type: 'bonus', amount: '', note: '' };
    adjusting.value = row.user_id;
}
const addAdjustment = () => send('post', route('hr.adjustments.store'), { ...adj.value, user_id: adjusting.value, month: props.month }, () => (adj.value = { type: adj.value.type, amount: '', note: '' }));

const paying = ref<any>(null);
const today = new Date().toLocaleDateString('en-CA');
const pay = ref({ paid_at: today, paid_method: 'cash' });
const markPaid = () => send('post', route('hr.payslips.pay', paying.value.payslip_id), pay.value, () => (paying.value = null));

const reopening = ref<any>(null);
const reopen = () => send('delete', route('hr.payslips.reopen', reopening.value.payslip_id), {}, () => (reopening.value = null));
</script>

<template>
    <Head :title="t('hr.payrollTitle')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('hr.payrollTitle')" :description="t('hr.payrollHint')">
                <template #actions>
                    <label class="text-sm"><span class="sr-only">{{ t('hr.month') }}</span><input type="month" :value="month" :class="field" @change="pick" /></label>
                    <Button class="h-11 md:h-9" :disabled="busy || !canFinalise || !rows.some((r) => r.status === 'draft')" @click="generating = true">{{ t('hr.generate') }}</Button>
                </template>
            </PageHeader>
            <p v-if="!canFinalise" class="text-muted-foreground text-sm">{{ t('hr.monthRunning') }}</p>
            <p v-if="!rows.length" class="rounded-lg border p-6 text-center text-sm">{{ t('hr.noPayroll') }}</p>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full min-w-[60rem] text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-3">{{ t('hr.employee') }}</th>
                            <th v-for="k in ['base', 'entries', 'packagings', 'bonus', 'deduction', 'net']" :key="k" class="p-3 text-right">{{ t(`hr.${k}`) }}</th>
                            <th class="p-3">{{ t('hr.status') }}</th>
                            <th class="p-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.payslip_id ?? `u${r.user_id}`" class="border-t align-top">
                            <td class="p-3"><div class="font-medium">{{ r.employee_name }}</div><div class="text-muted-foreground text-xs">{{ r.designation }}</div></td>
                            <td class="p-3 text-right tabular-nums">{{ money(r.base) }}</td>
                            <td class="p-3 text-right tabular-nums">{{ r.entries }} x {{ money(r.entry_rate) }}</td>
                            <td class="p-3 text-right tabular-nums">{{ r.packagings }} x {{ money(r.packaging_rate) }}</td>
                            <td class="p-3 text-right tabular-nums">{{ money(r.bonus) }}</td>
                            <td class="p-3 text-right tabular-nums">{{ money(r.deduction) }}</td>
                            <td class="p-3 text-right font-semibold tabular-nums">{{ money(r.net) }}</td>
                            <td class="p-3">{{ t(`hr.${r.status}`) }}<div v-if="r.paid_at" class="text-muted-foreground text-xs">{{ r.paid_at }} · {{ t(`hr.${r.paid_method}`) }}</div></td>
                            <td class="p-3">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <Button v-if="r.status === 'draft'" variant="outline" size="sm" @click="openAdjust(r)">{{ t('hr.adjust') }}</Button>
                                    <template v-else>
                                        <Button variant="outline" size="sm" as="a" :href="route('salary.payslip', r.payslip_id)" target="_blank">{{ t('hr.print') }}</Button>
                                        <template v-if="r.status === 'finalised'">
                                            <Button size="sm" @click="paying = r">{{ t('hr.markPaid') }}</Button>
                                            <Button variant="ghost" size="sm" @click="reopening = r">{{ t('hr.reopen') }}</Button>
                                        </template>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <Dialog :open="adjusting !== null" @update:open="adjusting = null">
            <DialogContent>
                <DialogHeader><DialogTitle>{{ t('hr.adjust') }}: {{ adjRow()?.employee_name }}</DialogTitle></DialogHeader>
                <ul class="text-sm">
                    <li v-for="a in adjRow()?.adjustments ?? []" :key="a.id" class="flex items-center justify-between gap-2 border-b py-1">
                        <span>{{ t(`hr.${a.type}`) }}: {{ a.note }}</span>
                        <span class="flex items-center gap-2 tabular-nums">{{ money(a.amount) }}<Button variant="ghost" size="sm" :disabled="busy" @click="send('delete', route('hr.adjustments.destroy', a.id))">{{ t('hr.remove') }}</Button></span>
                    </li>
                </ul>
                <form class="grid gap-3" @submit.prevent="addAdjustment">
                    <label class="text-sm">{{ t('hr.type') }}<select v-model="adj.type" :class="field"><option value="bonus">{{ t('hr.bonus') }}</option><option value="deduction">{{ t('hr.deduction') }}</option></select></label>
                    <label class="text-sm">{{ t('hr.amount') }}<input v-model="adj.amount" type="number" step="0.01" min="0.01" required :class="field" /></label>
                    <label class="text-sm">{{ t('hr.note') }}<input v-model="adj.note" maxlength="255" required :class="field" /></label>
                    <DialogFooter><Button type="submit" class="h-11 sm:h-9" :disabled="busy">{{ t('hr.save') }}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!paying" @update:open="paying = null">
            <DialogContent>
                <DialogHeader><DialogTitle>{{ t('hr.markPaid') }}: {{ paying?.employee_name }} ({{ money(paying?.net ?? 0) }})</DialogTitle></DialogHeader>
                <form class="grid gap-3" @submit.prevent="markPaid">
                    <label class="text-sm">{{ t('hr.paidAt') }}<input v-model="pay.paid_at" type="date" :max="today" required :class="field" /></label>
                    <label class="text-sm">{{ t('hr.method') }}<select v-model="pay.paid_method" :class="field"><option v-for="m in ['cash', 'bkash', 'nagad', 'bank']" :key="m" :value="m">{{ t(`hr.${m}`) }}</option></select></label>
                    <DialogFooter><Button type="submit" class="h-11 sm:h-9" :disabled="busy">{{ t('hr.markPaid') }}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog v-model:open="generating" :title="t('hr.generate')" :description="t('hr.generateConfirm', { month })" :loading="busy" @confirm="generate" />
        <ConfirmDialog :open="!!reopening" :title="t('hr.reopen')" :description="t('hr.reopenConfirm')" :loading="busy" @update:open="reopening = null" @confirm="reopen" />
    </AppLayout>
</template>
