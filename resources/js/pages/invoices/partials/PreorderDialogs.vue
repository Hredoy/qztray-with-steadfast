<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { field, usePost } from './usePost';

// Pre-order deposit and cancel (Day 63): staff choose what happens to the deposit; anything but the policy default needs a reason.
type Choice = 'refund' | 'credit' | 'transfer';
const props = defineProps<{
    invoice: any;
    preorder: { held: number; default: string; cashAccounts: { id: number; name: string }[]; targets: { id: number; invoice_id: string; grand_total: number }[] };
}>();
const depositOpen = defineModel<boolean>('deposit', { default: false });
const cancelOpen = defineModel<boolean>('cancel', { default: false });
const { t } = useI18n();
const { busy, post } = usePost();

const deposit = ref({ amount: '' as number | string, method: 'cash', cash_account_id: null as number | null });
const canDeposit = computed(() => Number(deposit.value.amount) > 0 && Number(deposit.value.amount) <= Number(props.invoice.due_amount) + 0.001 && !busy.value);
watch(depositOpen, (o) => {
    if (o) deposit.value = { amount: props.invoice.due_amount > 0 ? Number(props.invoice.due_amount) : '', method: 'cash', cash_account_id: props.preorder.cashAccounts[0]?.id ?? null };
});
function submitDeposit() {
    if (!canDeposit.value) return;
    post(route('invoices.preorder-deposit', props.invoice.id), deposit.value, () => (depositOpen.value = false));
}

const choice = ref<Choice>('refund');
const reason = ref('');
const account = ref<number | null>(null);
const target = ref<number | null>(null);
const overridden = computed(() => choice.value !== props.preorder.default);
const canCancel = computed(() => {
    if (busy.value) return false;
    if (overridden.value && !reason.value.trim()) return false;
    if (props.preorder.held <= 0) return true;
    return choice.value === 'refund' ? !!account.value : choice.value === 'transfer' ? !!target.value : true;
});
watch(cancelOpen, (o) => {
    if (!o) return;
    choice.value = (props.preorder.default as Choice) ?? 'refund';
    account.value = props.preorder.cashAccounts[0]?.id ?? null;
    target.value = props.preorder.targets[0]?.id ?? null;
    reason.value = '';
});
function submitCancel() {
    if (!canCancel.value) return;
    post(route('invoices.preorder-cancel', props.invoice.id), {
        choice: choice.value,
        reason: reason.value,
        cash_account_id: choice.value === 'refund' ? account.value : null,
        target_invoice_id: choice.value === 'transfer' ? target.value : null,
    }, () => (cancelOpen.value = false));
}
</script>

<template>
    <Dialog v-model:open="depositOpen">
        <DialogContent class="max-h-[90dvh] overflow-y-auto">
            <DialogHeader><DialogTitle>{{ t('preorder.deposit.add') }}</DialogTitle></DialogHeader>
            <p class="text-sm">{{ t('preorder.deposit.balance', { n: Number(invoice.due_amount).toFixed(2) }) }}</p>
            <label class="grid gap-1 text-sm">{{ t('preorder.deposit.amount') }}<input v-model="deposit.amount" type="number" inputmode="decimal" min="0.01" step="0.01" :class="field" /></label>
            <label class="grid gap-1 text-sm">{{ t('preorder.deposit.method') }}
                <select v-model="deposit.method" :class="field"><option v-for="m in ['cash', 'bkash', 'nagad', 'bank']" :key="m" :value="m">{{ t(`sales.${m}`) }}</option></select>
            </label>
            <label class="grid gap-1 text-sm">{{ t('preorder.deposit.account') }}
                <select v-model="deposit.cash_account_id" :class="field"><option :value="null">{{ t('sales.noAccount') }}</option><option v-for="a in preorder.cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
            </label>
            <DialogFooter class="gap-2">
                <Button variant="outline" class="h-11 sm:h-9" @click="depositOpen = false">{{ t('fulfillment.close') }}</Button>
                <Button class="h-11 sm:h-9" :disabled="!canDeposit" @click="submitDeposit">{{ t('fulfillment.confirm') }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="cancelOpen">
        <DialogContent class="max-h-[90dvh] overflow-y-auto">
            <DialogHeader><DialogTitle>{{ t('preorder.cancel.title') }}</DialogTitle></DialogHeader>
            <p class="text-sm">{{ t('preorder.cancel.held', { n: Number(preorder.held).toFixed(2) }) }}</p>
            <fieldset class="grid text-sm">
                <label v-for="c in ['refund', 'credit', 'transfer']" :key="c" class="flex min-h-11 items-center gap-2">
                    <input v-model="choice" type="radio" :value="c" /> {{ t(`preorder.policy.rules.${c}`) }}
                    <span v-if="c === preorder.default" class="bg-muted rounded-full border px-2 text-xs">{{ t('preorder.cancel.default') }}</span>
                </label>
            </fieldset>
            <select v-if="choice === 'refund' && preorder.held > 0" v-model="account" :class="field" :aria-label="t('preorder.cancel.account')">
                <option :value="null">{{ t('preorder.cancel.account') }}</option>
                <option v-for="a in preorder.cashAccounts" :key="a.id" :value="a.id">{{ a.name }}</option>
            </select>
            <template v-if="choice === 'transfer' && preorder.held > 0">
                <select v-if="preorder.targets.length" v-model="target" :class="field" :aria-label="t('preorder.cancel.target')">
                    <option :value="null">{{ t('preorder.cancel.target') }}</option>
                    <option v-for="x in preorder.targets" :key="x.id" :value="x.id">{{ x.invoice_id }} · ৳{{ x.grand_total }}</option>
                </select>
                <p v-else class="text-destructive text-sm">{{ t('preorder.cancel.noTargets') }}</p>
            </template>
            <label class="grid gap-1 text-sm">{{ overridden ? t('preorder.cancel.reasonRequired') : t('fulfillment.reason') }}
                <textarea v-model="reason" rows="3" :class="[field, 'py-2']"></textarea>
            </label>
            <DialogFooter class="gap-2">
                <Button variant="outline" class="h-11 sm:h-9" @click="cancelOpen = false">{{ t('fulfillment.close') }}</Button>
                <Button variant="destructive" class="h-11 sm:h-9" :disabled="!canCancel" @click="submitCancel">{{ t('fulfillment.confirm') }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
