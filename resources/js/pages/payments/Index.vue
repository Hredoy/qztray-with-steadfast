<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { toast } from 'vue-sonner';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import CustomerCombobox from '@/components/app/CustomerCombobox.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatStatus } from '@/lib/utils';
import { field } from '../invoices/partials/usePost';

const props = defineProps<{
    payments: { data: any[]; links: any[] };
    customers: { id: number; name: string; phone?: string | null }[];
    cashAccounts: { id: number; name: string }[];
    selected: { id: number; invoices: any[]; advance: number } | null;
}>();

const { t } = useI18n();
const { money } = useLocale();
const page = usePage<any>();
const canDelete = computed(() => !!page.props.can?.finance_manage);
const methods = ['cash', 'bkash', 'nagad', 'bank'];
const busy = ref(false);
const send = (method: 'post' | 'put' | 'delete', url: string, data: Record<string, any>, done: () => void) => {
    busy.value = true;
    router.visit(url, { method, data, preserveScroll: true, onSuccess: done, onError: (e) => toast.error(Object.values(e)[0]), onFinish: () => (busy.value = false) });
};

const customerId = ref<number | null>(props.selected?.id ?? null);
watch(customerId, (id) => router.get(route('payments.index'), id ? { customer: id } : {}, { preserveState: true, replace: true }));

const form = ref({ amount: '' as number | string, method: 'cash', cash_account_id: props.cashAccounts[0]?.id ?? null, ref: '' });
const totalDue = computed(() => (props.selected?.invoices ?? []).reduce((sum, i) => sum + Number(i.due_amount), 0));
// Same oldest-first rule the server applies, shown before saving.
const allocation = computed(() => {
    let left = Number(form.value.amount) || 0;
    const rows = (props.selected?.invoices ?? []).map((i) => {
        const pay = Math.min(left, Number(i.due_amount));
        left = Math.round((left - pay) * 100) / 100;
        return { ...i, pay };
    });
    return { rows, advance: left };
});
function submit() {
    send('post', route('payments.store'), { ...form.value, customer_id: customerId.value }, () => (form.value = { ...form.value, amount: '', ref: '' }));
}

const useAdvance = () => send('post', route('payments.apply-advance'), { customer_id: customerId.value }, () => {});

const editing = ref<any>(null);
const edit = ref({ amount: '' as number | string, method: 'cash', cash_account_id: null as number | null });
function openEdit(p: any) {
    editing.value = p;
    edit.value = { amount: Number(p.amount), method: p.method ?? 'cash', cash_account_id: p.cash_account_id };
}
const saveEdit = () => send('put', route('payments.update', editing.value.id), edit.value, () => (editing.value = null));
const deleting = ref<any>(null);
const remove = () => send('delete', route('payments.destroy', deleting.value.id), {}, () => (deleting.value = null));
const canEdit = (p: any) => p.type !== 'deposit' && [null, 'cash', 'bkash', 'nagad', 'bank', 'cod'].includes(p.method);
const canRemove = (p: any) => canDelete.value && (canEdit(p) || p.method === 'advance');
</script>

<template>
    <Head :title="t('payments.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('payments.title')" :description="t('payments.description')" />

            <section class="grid gap-3 rounded-xl border p-4 text-sm">
                <div class="max-w-xl"><CustomerCombobox v-model="customerId" :customers="customers" :walk-in-label="t('payments.selectCustomer')" /></div>

                <template v-if="selected">
                    <p class="font-semibold">
                        {{ t('payments.totalDue') }}: <span class="tabular-nums" :class="totalDue > 0 ? 'text-destructive' : ''">{{ money(totalDue) }}</span>
                        <span v-if="selected.advance > 0" class="ml-4">{{ t('payments.advance') }}: <span class="tabular-nums">{{ money(selected.advance) }}</span></span>
                        <Button v-if="selected.advance > 0 && totalDue > 0" type="button" variant="outline" class="ml-3 h-11 sm:h-9" :disabled="busy" @click="useAdvance">{{ t('payments.useAdvance') }}</Button>
                    </p>

                    <form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="submit">
                        <label class="grid gap-1">{{ t('payments.amount') }}<input v-model="form.amount" type="number" inputmode="decimal" min="0.01" step="0.01" required :class="field" /></label>
                        <label class="grid gap-1">{{ t('payments.method') }}<select v-model="form.method" :class="field"><option v-for="m in methods" :key="m" :value="m">{{ t(`sales.${m}`) }}</option></select></label>
                        <label class="grid gap-1">{{ t('payments.account') }}<select v-model="form.cash_account_id" required :class="field"><option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
                        <label class="grid gap-1">{{ t('payments.ref') }}<input v-model="form.ref" maxlength="255" :class="field" /></label>
                        <div class="flex items-end gap-2">
                            <Button v-if="totalDue > 0" type="button" variant="outline" class="h-11" @click="form.amount = Math.round(totalDue * 100) / 100">{{ t('payments.payAll') }}</Button>
                            <Button type="submit" class="h-11" :disabled="busy">{{ t('payments.save') }}</Button>
                        </div>
                    </form>

                    <p v-if="allocation.advance > 0" class="text-muted-foreground">{{ t('payments.willAdvance') }}: {{ money(allocation.advance) }}</p>
                    <div v-if="allocation.rows.length" class="overflow-x-auto">
                        <table class="min-w-full">
                            <thead class="border-b"><tr>
                                <th class="p-2 text-left">{{ t('payments.invoice') }}</th><th class="p-2 text-right">{{ t('payments.total') }}</th><th class="p-2 text-right">{{ t('payments.paid') }}</th><th class="p-2 text-right">{{ t('payments.due') }}</th><th class="p-2 text-right">{{ t('payments.paying') }}</th>
                            </tr></thead>
                            <tbody class="tabular-nums">
                                <tr v-for="i in allocation.rows" :key="i.id" class="border-b">
                                    <td class="p-2"><a :href="route('invoices.show', i.id)" class="underline">{{ i.invoice_id }}</a></td>
                                    <td class="p-2 text-right">{{ money(i.grand_total) }}</td><td class="p-2 text-right">{{ money(i.paid_amount) }}</td><td class="text-destructive p-2 text-right">{{ money(i.due_amount) }}</td><td class="p-2 text-right font-semibold">{{ money(i.pay) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="text-muted-foreground">{{ t('payments.noDues') }}</p>
                </template>
            </section>

            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-sm">
                    <thead class="border-b"><tr>
                        <th class="p-3 text-left">{{ t('payments.date') }}</th><th class="p-3 text-left">{{ t('payments.customer') }}</th><th class="p-3 text-left">{{ t('payments.invoice') }}</th><th class="p-3 text-left">{{ t('payments.method') }}</th><th class="p-3 text-right">{{ t('payments.amount') }}</th><th class="p-3"></th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="p in payments.data" :key="p.id" class="border-b">
                            <td class="p-3">{{ formatDateTime(p.paid_at ?? p.created_at) }}</td>
                            <td class="p-3">{{ p.customer?.name ?? p.invoice?.customer?.name ?? p.invoice?.name ?? '—' }}</td>
                            <td class="p-3"><a v-if="p.invoice" :href="route('invoices.show', p.invoice.id)" class="underline">{{ p.invoice.invoice_id }}</a><span v-else>{{ t('payments.advance') }}</span></td>
                            <td class="p-3">{{ p.method ? formatStatus(p.method) : '—' }}<span v-if="p.cash_account" class="text-muted-foreground"> · {{ p.cash_account.name }}</span></td>
                            <td class="p-3 text-right font-semibold tabular-nums">{{ money(p.amount) }}</td>
                            <td class="p-3 text-right whitespace-nowrap">
                                <Button v-if="canEdit(p)" variant="ghost" class="h-11 sm:h-9" @click="openEdit(p)">{{ t('payments.edit') }}</Button>
                                <Button v-if="canRemove(p)" variant="ghost" class="text-destructive h-11 sm:h-9" @click="deleting = p">{{ t('payments.delete') }}</Button>
                            </td>
                        </tr>
                        <tr v-if="!payments.data.length"><td colspan="6" class="text-muted-foreground p-4 text-center">{{ t('payments.empty') }}</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button v-for="l in payments.links" :key="l.label" variant="outline" :disabled="!l.url" :class="l.active ? 'bg-muted' : ''" @click="router.get(l.url)"><span v-html="l.label" /></Button>
            </div>
        </div>

        <Dialog :open="editing !== null" @update:open="(o: boolean) => !o && (editing = null)">
            <DialogContent>
                <DialogHeader><DialogTitle>{{ t('payments.edit') }}</DialogTitle></DialogHeader>
                <label class="grid gap-1 text-sm">{{ t('payments.amount') }}<input v-model="edit.amount" type="number" inputmode="decimal" min="0.01" step="0.01" :class="field" /></label>
                <label class="grid gap-1 text-sm">{{ t('payments.method') }}<select v-model="edit.method" :class="field"><option v-if="editing?.method === 'cod'" value="cod">COD</option><option v-for="m in methods" :key="m" :value="m">{{ t(`sales.${m}`) }}</option></select></label>
                <label class="grid gap-1 text-sm">{{ t('payments.account') }}<select v-model="edit.cash_account_id" :class="field"><option :value="null">{{ t('sales.noAccount') }}</option><option v-for="a in cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
                <DialogFooter class="gap-2">
                    <Button variant="outline" class="h-11 sm:h-9" @click="editing = null">{{ t('fulfillment.close') }}</Button>
                    <Button class="h-11 sm:h-9" :disabled="busy || !(Number(edit.amount) > 0)" @click="saveEdit">{{ t('fulfillment.confirm') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <ConfirmDialog :open="deleting !== null" :title="t('payments.confirmDelete')" :confirm-label="t('payments.delete')" destructive @update:open="(o: boolean) => !o && (deleting = null)" @confirm="remove" />
    </AppLayout>
</template>
