<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import AppLayout from "@/layouts/AppLayout.vue";
import type { BreadcrumbItem } from "@/types";
import { ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useLocale } from "@/composables/useLocale";

const { t } = useI18n();

const props = defineProps<{
    customers: {
        data: any[];
        links: any[];
        total: number;
    };
    filters: { q: string; due: boolean };
    totalDue: number;
    duplicateGroups?: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: route("dashboard") },
    { title: "Customers", href: route("customers.index") },
];

const q = ref(props.filters.q ?? "");

const dueOnly = ref(props.filters.due);
const { money } = useLocale();

watch([q, dueOnly], () => {
    router.get(route("customers.index"), { q: q.value, due: dueOnly.value ? 1 : undefined }, { preserveState: true, replace: true });
});

function destroyCustomer(id: number) {
    if (!confirm("Delete this customer?")) return;
    router.delete(route("customers.destroy", id));
}
</script>

<template>
    <Head title="Customers" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex flex-wrap gap-3 text-sm"><Link :href="route('customers.segments')" class="underline">{{ t("customers.segmentsPage.link") }}</Link></div>
            <Link v-if="duplicateGroups" :href="route('customers.duplicates')" class="rounded-lg border border-amber-500 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-900/30 dark:text-amber-100">
                {{ t("customers.duplicates.banner", { n: duplicateGroups }) }}
            </Link>
            <div class="flex items-center justify-between gap-3">
                <input v-model="q" placeholder="Search: name / phone" class="w-full max-w-xl rounded-lg border p-2" />
                <label class="flex min-h-11 items-center gap-2 text-sm whitespace-nowrap"><input v-model="dueOnly" type="checkbox" /> {{ t("customers.dueOnly") }}</label>
                <Link :href="route('customers.create')" class="rounded-lg bg-black px-4 py-2 text-white">+ New</Link>
            </div>

            <p class="text-sm font-semibold">{{ t("customers.totalDue") }}: <span class="tabular-nums" :class="totalDue > 0 ? 'text-destructive' : ''">{{ money(totalDue) }}</span></p>

            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-sm">
                    <thead class="border-b">
                        <tr>
                            <th class="p-3 text-left">#</th>
                            <th class="p-3 text-left">Name</th>
                            <th class="p-3 text-left">Phone</th>
                            <th class="p-3 text-left">{{ t("customers.group") }}</th>
                            <th class="p-3 text-left">Addresses</th>
                            <th class="p-3 text-right">{{ t("customers.due") }}</th>
                            <th class="p-3 text-left">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in customers.data" :key="row.id" class="border-b">
                            <td class="p-3">{{ row.id }}</td>
                            <td class="p-3">{{ row.name }}</td>
                            <td class="p-3">{{ row.phone }}</td>
                            <td class="p-3">{{ row.group?.name ?? "—" }}</td>
                            <td class="p-3">
                                <div v-for="address in row.addresses" :key="address.id">{{ address.address }}</div>
                            </td>
                            <td class="p-3 text-right tabular-nums" :class="Number(row.due) > 0 ? 'text-destructive font-semibold' : ''">{{ money(row.due ?? 0) }}</td>
                            <td class="flex gap-2 p-3">
                                <Link :href="route('customers.show', row.id)" class="underline">View</Link>
                                <Link :href="route('customers.edit', row.id)" class="underline">Edit</Link>
                                <button class="text-red-600 underline" @click="destroyCustomer(row.id)">Delete</button>
                            </td>
                        </tr>
                        <tr v-if="!customers.data.length">
                            <td colspan="7" class="p-4 text-center text-gray-500">No customers found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="link in customers.links"
                    :key="link.url + link.label"
                    :href="link.url || ''"
                    class="rounded border px-3 py-1"
                    :class="{ 'bg-black text-white': link.active, 'pointer-events-none opacity-50': !link.url }"
                    v-html="link.label"
                />
            </div>
        </div>
    </AppLayout>
</template>
