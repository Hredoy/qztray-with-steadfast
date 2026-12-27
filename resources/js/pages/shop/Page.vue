<script setup lang="ts">
import Blocks from '@/components/shop/Blocks.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ title: string; titleBn: string | null; blocks: any[] }>();
const { locale } = useI18n();
const heading = computed(() => (locale.value === 'bn' && props.titleBn ? props.titleBn : props.title));
</script>

<template>
    <Head :title="heading" />
    <ShopLayout>
        <h1 class="mb-4 text-2xl font-bold break-words">{{ heading }}</h1>
        <Blocks :blocks="blocks" />
    </ShopLayout>
</template>
