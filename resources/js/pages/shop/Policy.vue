<script setup lang="ts">
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps<{ page: string; text: string }>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t(`shop.policy.${page}`)" />
    <ShopLayout>
        <article class="mx-auto max-w-2xl space-y-4">
            <h1 class="text-2xl font-semibold">{{ t(`shop.policy.${page}`) }}</h1>
            <p class="whitespace-pre-line">{{ text }}</p>
        </article>
    </ShopLayout>
</template>
