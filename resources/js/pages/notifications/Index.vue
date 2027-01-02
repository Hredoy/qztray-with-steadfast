<script setup lang="ts">
import PageHeader from '@/components/app/PageHeader.vue';
import NotificationList, { type Item, type Switch } from '@/components/NotificationList.vue';
import PushButton from '@/components/PushButton.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps<{ unread: number; items: Item[]; channels: Switch[] }>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('notify.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4">
            <PageHeader :title="t('notify.title')" :description="t('notify.staffDescription')" />
            <PushButton url="/notifications/device" />
            <button v-if="unread" type="button" class="min-h-11 self-start text-sm underline" @click="router.post('/notifications/read', {}, { preserveScroll: true })">{{ t('notify.markRead') }}</button>
            <NotificationList :items="items" :channels="channels" settings-url="/notifications/settings" method="put" />
        </div>
    </AppLayout>
</template>
