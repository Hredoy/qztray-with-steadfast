<script setup lang="ts">
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    q: string;
    accounts: { data: { id: number; name: string; phone: string; active: boolean }[]; prev_page_url: string | null; next_page_url: string | null };
}>();
const { t } = useI18n();
const page = usePage<any>();
const search = ref(props.q);
const reset = (id: number, phone: string) => confirm(t('shop.webOrders.resetConfirm', { phone })) && router.post(`/web-orders/accounts/${id}/reset`, {}, { preserveScroll: true });
</script>

<template>
    <Head :title="t('shop.webOrders.accounts')" />
    <AppLayout :breadcrumbs="[{ title: t('shop.webOrders.title'), href: '/web-orders' }, { title: t('shop.webOrders.accounts'), href: '/web-orders/accounts' }]">
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('shop.webOrders.accounts')" :description="t('shop.webOrders.accountsHint')" />
            <p v-if="page.props.flash?.success" role="status" class="rounded-lg border p-3 text-sm select-all">{{ page.props.flash.success }}</p>
            <form role="search" @submit.prevent="router.get('/web-orders/accounts', search ? { q: search } : {})">
                <input v-model="search" type="search" :placeholder="t('shop.webOrders.search')" :aria-label="t('shop.webOrders.search')" class="h-11 w-full rounded-lg border border-input bg-background px-3" />
            </form>
            <ul class="divide-y rounded-lg border text-sm">
                <li v-for="a in accounts.data" :key="a.id" class="flex flex-wrap items-center gap-3 p-3">
                    <span class="mr-auto break-words">{{ a.name }} · {{ a.phone }}</span>
                    <button type="button" class="min-h-11 underline" @click="reset(a.id, a.phone)">{{ t('shop.webOrders.reset') }}</button>
                    <button type="button" class="min-h-11 underline" :class="a.active ? 'text-destructive' : ''" @click="router.post(`/web-orders/accounts/${a.id}/toggle`, {}, { preserveScroll: true })">{{ t(a.active ? 'shop.webOrders.disable' : 'shop.webOrders.enable') }}</button>
                </li>
            </ul>
            <nav class="flex justify-between text-sm">
                <Link v-if="accounts.prev_page_url" :href="accounts.prev_page_url" class="underline">{{ t('shop.account.prev') }}</Link>
                <Link v-if="accounts.next_page_url" :href="accounts.next_page_url" class="ml-auto underline">{{ t('shop.account.next') }}</Link>
            </nav>
        </div>
    </AppLayout>
</template>
