<script setup lang="ts">
defineProps<{
    form: any;
    categories: string[];
    cashAccounts: { id: number; name: string; type: string }[];
    funders: { id: number; name: string }[];
    lockCashAccount?: boolean;
}>();
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm font-medium">Category</label>
            <select v-model="form.category" class="w-full rounded-lg border bg-background p-2 text-foreground">
                <option value="" disabled>Select category</option>
                <option v-for="c in categories" :key="c" :value="c">{{ c.replace('_', ' ') }}</option>
            </select>
            <div v-if="form.errors.category" class="mt-1 text-sm text-red-600">{{ form.errors.category }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Amount</label>
            <input v-model="form.amount" type="number" min="0" step="0.01" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.amount" class="mt-1 text-sm text-red-600">{{ form.errors.amount }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Date</label>
            <input v-model="form.date" type="date" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.date" class="mt-1 text-sm text-red-600">{{ form.errors.date }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Paid From (Cash Account)</label>
            <select v-model="form.cash_account_id" :disabled="lockCashAccount" class="w-full rounded-lg border bg-background p-2 text-foreground disabled:opacity-60">
                <option :value="null">— Not tracked in cash ledger —</option>
                <option v-for="acc in cashAccounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
            </select>
            <div v-if="form.errors.cash_account_id" class="mt-1 text-sm text-red-600">{{ form.errors.cash_account_id }}</div>
        </div>

        <div>
            <label for="funder_id" class="mb-1 block text-sm font-medium">Investor (optional)</label>
            <select id="funder_id" v-model="form.funder_id" class="w-full rounded-lg border bg-background p-2 text-foreground">
                <option :value="null">— None —</option>
                <option v-for="f in funders" :key="f.id" :value="f.id">{{ f.name }}</option>
            </select>
            <div v-if="form.errors.funder_id" class="mt-1 text-sm text-red-600">{{ form.errors.funder_id }}</div>
        </div>

        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium">Description</label>
            <textarea v-model="form.description" rows="3" class="w-full rounded-lg border p-2"></textarea>
            <div v-if="form.errors.description" class="mt-1 text-sm text-red-600">{{ form.errors.description }}</div>
        </div>

        <div class="flex items-center gap-2">
            <input id="is_recurring" v-model="form.is_recurring" type="checkbox" class="h-4 w-4" />
            <label for="is_recurring" class="text-sm font-medium">Recurring expense</label>
        </div>

        <div v-if="form.is_recurring">
            <label class="mb-1 block text-sm font-medium">Recurrence Interval</label>
            <select v-model="form.recurrence_interval" class="w-full rounded-lg border bg-background p-2 text-foreground">
                <option value="weekly">Weekly</option>
                <option value="monthly">Monthly</option>
                <option value="yearly">Yearly</option>
            </select>
            <div v-if="form.errors.recurrence_interval" class="mt-1 text-sm text-red-600">{{ form.errors.recurrence_interval }}</div>
        </div>
    </div>
</template>
