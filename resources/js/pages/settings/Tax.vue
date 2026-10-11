<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{ tax: { rate: number; inclusive: boolean } }>();
const { t } = useI18n();
const form = useForm({ rate: props.tax.rate, inclusive: props.tax.inclusive });
</script>

<template>
    <Head :title="t('catalog.taxSettings.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('catalog.taxSettings.title')" :description="t('catalog.taxSettings.description')" />
            <form @submit.prevent="form.put(route('settings.tax.update'), { preserveScroll: true })">
                <FormSection :title="t('catalog.taxSettings.defaultRate')">
                    <div>
                        <Input v-model="form.rate" type="number" step="0.01" min="0" max="100" :aria-label="t('catalog.taxSettings.defaultRate')" />
                        <p v-if="form.errors.rate" class="text-destructive mt-1 text-sm">{{ form.errors.rate }}</p>
                    </div>
                    <label class="flex items-center gap-3 text-sm">
                        <Switch v-model="form.inclusive" />
                        {{ form.inclusive ? t('catalog.taxSettings.inclusive') : t('catalog.taxSettings.exclusive') }}
                    </label>
                    <div><Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button></div>
                </FormSection>
            </form>
        </div>
    </AppLayout>
</template>
