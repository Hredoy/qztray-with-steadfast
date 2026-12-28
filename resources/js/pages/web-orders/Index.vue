<script setup lang="ts">
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps<{
    status: string;
    statuses: string[];
    orders: {
        data: { id: number; number: string; type: string; name: string; phone: string; total: string; payment_method: string; created_at: string }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
const { t, locale } = useI18n();
const when = (v: string) => new Date(v).toLocaleString(locale.value);
</script>

<template>
    <Head :title="t('shop.webOrders.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-4 p-4">
            <Link href="/web-orders/accounts" class="self-start text-sm underline">{{ t('shop.webOrders.accounts') }}</Link>
            <PageHeader :title="t('shop.webOrders.title')" :description="t('shop.webOrders.description')" />
            <nav class="flex gap-2 text-sm">
                <Link v-for="s in statuses" :key="s" :href="`/web-orders?status=${s}`" class="rounded-lg border px-3 py-2" :class="s === status && 'bg-primary text-primary-foreground'">
                    {{ t(`shop.webOrders.status.${s}`) }}
                </Link>
            </nav>
            <p v-if="!orders.data.length" class="text-muted-foreground text-sm">{{ t('shop.webOrders.empty') }}</p>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="text-muted-foreground text-left text-xs">
                        <tr>
                            <th v-for="h in ['order', 'customer', 'payment', 'total', 'placed']" :key="h" class="p-2">{{ t(`shop.webOrders.${h}`) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="o in orders.data" :key="o.id" class="border-t">
                            <td class="p-2 font-medium"><Link :href="`/web-orders/${o.id}`" class="underline">{{ o.number }}</Link><span v-if="o.type === 'preorder'" class="text-muted-foreground block text-xs">{{ t('shop.state.preorder') }}</span></td>
                            <td class="p-2">{{ o.name }}<br /><span class="text-muted-foreground">{{ o.phone }}</span></td>
                            <td class="p-2">{{ t(`shop.checkout.methods.${o.payment_method}`) }}</td>
                            <td class="p-2">৳{{ Number(o.total) }}</td>
                            <td class="p-2">{{ when(o.created_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex justify-between text-sm">
                <Link v-if="orders.prev_page_url" :href="orders.prev_page_url" class="underline">{{ t('shop.previous') }}</Link>
                <Link v-if="orders.next_page_url" :href="orders.next_page_url" class="ml-auto underline">{{ t('shop.next') }}</Link>
            </div>
        </div>
    </AppLayout>
</template>
