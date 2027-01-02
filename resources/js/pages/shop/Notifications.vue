<script setup lang="ts">
import NotificationList, { type Item, type Switch } from '@/components/NotificationList.vue';
import PushButton from '@/components/PushButton.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps<{ unread: number; items: Item[]; channels: Switch[] }>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('notify.title')" />
    <ShopLayout>
        <div class="mx-auto max-w-2xl space-y-4">
            <Link href="/account" class="inline-flex min-h-11 items-center text-sm underline">{{ t('shop.account.mine') }}</Link>
            <h1 class="text-2xl font-semibold">{{ t('notify.title') }}</h1>
            <PushButton url="/push/device" />
            <button v-if="unread" type="button" class="min-h-11 text-sm underline" @click="router.post('/account/notifications/read', {}, { preserveScroll: true })">{{ t('notify.markRead') }}</button>
            <NotificationList :items="items" :channels="channels" settings-url="/push/settings" method="post" />
        </div>
    </ShopLayout>
</template>
