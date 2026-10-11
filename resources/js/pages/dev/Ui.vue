<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { ColumnDef } from '@tanstack/vue-table';
import { computed, h, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { toast } from 'vue-sonner';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DataTable from '@/components/app/DataTable.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import FilterBar, { type FilterChip } from '@/components/app/FilterBar.vue';
import FormSection from '@/components/app/FormSection.vue';
import MoneyText from '@/components/app/MoneyText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatCard from '@/components/app/StatCard.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { FormControl, FormDescription, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Progress } from '@/components/ui/progress';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';

interface Row { id: number; customer: string; total: number; status: string }

const { t } = useI18n();
const rows: Row[] = [
    { id: 1, customer: 'Rahim Traders', total: 125000.5, status: 'paid' },
    { id: 2, customer: 'রহিম স্টোর', total: 8400, status: 'partial' },
    { id: 3, customer: 'Karim & Sons', total: -1250, status: 'overdue' },
    { id: 4, customer: 'Nasrin Fashion', total: 0, status: 'draft' },
];
const statuses = ['paid', 'unpaid', 'partial', 'pending', 'completed', 'cancelled', 'draft', 'overdue', 'active', 'inactive'];
const columns = computed<ColumnDef<Row>[]>(() => [
    { accessorKey: 'customer', header: t('ui.gallery.customer'), enableSorting: true },
    { accessorKey: 'total', header: t('ui.gallery.total'), enableSorting: true, cell: ({ row }) => h(MoneyText, { amount: row.original.total }) },
    { accessorKey: 'status', header: t('ui.gallery.status'), cell: ({ row }) => h(StatusBadge, { status: row.original.status }) },
]);
const chips = computed<FilterChip[]>(() => [
    { key: 'status', label: t('ui.gallery.status'), options: ['paid', 'pending'].map((s) => ({ value: s, label: t(`ui.status.${s}`) })) },
]);
const confirmOpen = ref(false);
const notify = ref(true);
const channel = ref('sms');
const picked = ref<string>();
const progress = ref(64);
</script>

<template>
    <Head :title="t('ui.gallery.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-10 p-4">
            <PageHeader :title="t('ui.gallery.title')" :description="t('ui.gallery.description')">
                <template #actions><Button class="h-11 sm:h-9">{{ t('ui.gallery.primaryAction') }}</Button></template>
            </PageHeader>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.filterBar') }}</h2>
                <FilterBar :chips="chips" date-range />
            </section>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.dataTable') }}</h2>
                <DataTable :columns="columns" :rows="rows" sort="customer" dir="asc" :page="1" :per-page="4" :total="12">
                    <template #mobile-card="{ row }">
                        <div class="flex items-center justify-between gap-2">
                            <span class="min-w-0 truncate font-medium">{{ (row as Row).customer }}</span>
                            <StatusBadge :status="(row as Row).status" />
                        </div>
                        <MoneyText :amount="(row as Row).total" class="mt-1 block text-sm" />
                    </template>
                </DataTable>
                <DataTable :columns="columns" :rows="[]" />
                <DataTable :columns="columns" :rows="rows" loading />
            </section>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.statCards') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <StatCard :label="t('ui.gallery.revenue')" value="৳ 4,52,000" :delta="12.4" />
                    <StatCard :label="t('ui.gallery.orders')" value="1,284" :delta="-3.1" />
                    <StatCard :label="t('ui.gallery.progress')" value="64%"><template #sparkline><Progress :model-value="progress" /></template></StatCard>
                </div>
            </section>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.money') }}</h2>
                <div class="flex flex-wrap gap-4 text-lg">
                    <MoneyText :amount="1234567.89" /><MoneyText :amount="-980.5" /><MoneyText :amount="0" /><MoneyText :amount="null" /><MoneyText amount="abc" />
                </div>
            </section>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.badges') }}</h2>
                <div class="flex flex-wrap gap-2"><StatusBadge v-for="s in statuses" :key="s" :status="s" /></div>
            </section>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.confirm') }}</h2>
                <div><Button variant="destructive" class="h-11 sm:h-9" @click="confirmOpen = true">{{ t('ui.gallery.openConfirm') }}</Button></div>
                <ConfirmDialog v-model:open="confirmOpen" destructive :title="t('ui.gallery.confirmTitle')" :description="t('ui.gallery.confirmBody')" @confirm="confirmOpen = false" />
            </section>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.empty') }}</h2>
                <EmptyState :title="t('ui.gallery.emptyTitle')" class="rounded-lg border" />
            </section>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.formSection') }}</h2>
                <FormSection :title="t('ui.gallery.formTitle')" :description="t('ui.gallery.formHint')">
                    <FormItem :error="t('ui.gallery.nameError')">
                        <FormLabel>{{ t('ui.gallery.name') }}</FormLabel>
                        <FormControl v-slot="a"><Input v-bind="a" class="h-11 sm:h-9" /></FormControl>
                        <FormMessage />
                    </FormItem>
                    <FormItem>
                        <FormLabel>{{ t('ui.gallery.notes') }}</FormLabel>
                        <FormControl v-slot="a"><Textarea v-bind="a" /></FormControl>
                        <FormDescription>{{ t('ui.gallery.formHint') }}</FormDescription>
                    </FormItem>
                </FormSection>
            </section>

            <section class="grid gap-4">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.primitives') }}</h2>
                <Tabs default-value="a">
                    <TabsList>
                        <TabsTrigger value="a" class="min-h-11 sm:min-h-0">{{ t('ui.gallery.tabA') }}</TabsTrigger>
                        <TabsTrigger value="b" class="min-h-11 sm:min-h-0">{{ t('ui.gallery.tabB') }}</TabsTrigger>
                    </TabsList>
                    <TabsContent value="a" class="pt-3 text-sm">{{ t('ui.gallery.description') }}</TabsContent>
                    <TabsContent value="b" class="pt-3 text-sm">{{ t('ui.gallery.formHint') }}</TabsContent>
                </Tabs>
                <label class="flex min-h-11 items-center gap-3 text-sm"><Switch v-model="notify" />{{ t('ui.gallery.notify') }}</label>
                <RadioGroup v-model="channel" :aria-label="t('ui.gallery.channel')" class="flex gap-6">
                    <label v-for="c in ['sms', 'email']" :key="c" class="flex min-h-11 items-center gap-2 text-sm">
                        <RadioGroupItem :value="c" />{{ t(`ui.gallery.${c}`) }}
                    </label>
                </RadioGroup>
                <Select v-model="picked">
                    <SelectTrigger class="w-full sm:w-64"><SelectValue :placeholder="t('ui.gallery.pick')" /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="retail">{{ t('ui.gallery.optionA') }}</SelectItem>
                        <SelectItem value="wholesale">{{ t('ui.gallery.optionB') }}</SelectItem>
                    </SelectContent>
                </Select>
                <Popover>
                    <PopoverTrigger as-child><Button variant="outline" class="h-11 w-fit sm:h-9">{{ t('ui.gallery.date') }}</Button></PopoverTrigger>
                    <PopoverContent class="w-auto p-0"><Calendar /></PopoverContent>
                </Popover>
                <Command class="max-w-sm rounded-lg border">
                    <CommandInput :placeholder="t('ui.filter.search')" />
                    <CommandList>
                        <CommandEmpty>{{ t('ui.table.empty') }}</CommandEmpty>
                        <CommandGroup :heading="t('ui.gallery.channel')">
                            <CommandItem value="retail" :label="t('ui.gallery.optionA')">{{ t('ui.gallery.optionA') }}</CommandItem>
                            <CommandItem value="wholesale" :label="t('ui.gallery.optionB')">{{ t('ui.gallery.optionB') }}</CommandItem>
                        </CommandGroup>
                    </CommandList>
                </Command>
            </section>

            <section class="grid gap-3">
                <h2 class="text-sm font-semibold">{{ t('ui.gallery.toasts') }}</h2>
                <div class="flex flex-wrap gap-2">
                    <Button class="h-11 sm:h-9" @click="toast.success(t('ui.gallery.toastOkMsg'))">{{ t('ui.gallery.toastOk') }}</Button>
                    <Button variant="outline" class="h-11 sm:h-9" @click="toast.error(t('ui.gallery.toastErrMsg'))">{{ t('ui.gallery.toastErr') }}</Button>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
