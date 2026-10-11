<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

interface Preview { errors: string[]; token: string | null; create: number; update: number; sample: Record<string, string | number>[] }

defineProps<{ preview: Preview | null }>();
const { t } = useI18n();
const busy = ref(false);
const pageErrors = computed(() => usePage().props.errors ?? {});

const upload = (e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (file) router.post(route('products.import.preview'), { file }, { forceFormData: true, preserveScroll: true });
};
const apply = (token: string) =>
    router.post(route('products.import.apply'), { token }, { onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
</script>

<template>
    <Head :title="t('products.import.title')" />
    <AppLayout>
        <div class="flex flex-1 flex-col gap-4 p-4">
            <PageHeader :title="t('products.import.title')" :description="t('products.import.description')">
                <template #actions>
                    <Button as="a" variant="outline" :href="route('products.export')">{{ t('products.import.export') }}</Button>
                    <label class="text-sm"><span class="sr-only">{{ t('products.import.upload') }}</span>
                        <Input type="file" accept=".xlsx" :aria-label="t('products.import.upload')" @change="upload" />
                    </label>
                </template>
            </PageHeader>
            <p class="text-muted-foreground text-sm">{{ t('products.import.columns') }}</p>

            <section v-if="preview" class="rounded-lg border p-3" aria-live="polite">
                <div v-if="preview.errors.length" role="alert">
                    <p class="text-destructive font-medium">{{ t('products.import.errorsTitle') }}</p>
                    <ul class="mt-1 list-disc ps-5 text-sm"><li v-for="e in preview.errors.slice(0, 100)" :key="e">{{ e }}</li></ul>
                    <p v-if="preview.errors.length > 100" class="text-sm">+{{ preview.errors.length - 100 }}</p>
                </div>
                <template v-else>
                    <p class="text-sm font-medium">{{ t('products.import.ok', { create: preview.create, update: preview.update }) }}</p>
                    <ul class="mt-1 text-sm"><li v-for="r in preview.sample" :key="r.sku">{{ r.sku }} - {{ r.name }} ({{ r.sale_price }})</li></ul>
                    <Button class="mt-2" :disabled="busy" @click="apply(preview.token!)">{{ t('products.import.apply') }}</Button>
                </template>
            </section>
            <p v-if="pageErrors.token" class="text-destructive text-sm" role="alert">{{ pageErrors.token }}</p>
        </div>
    </AppLayout>
</template>
