<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{ limits: { default_max_percent: number; roles: Record<string, number> }; roles: { name: string; label: string | null }[] }>();
const { t } = useI18n();
const form = useForm({
    default_max_percent: props.limits.default_max_percent,
    roles: Object.fromEntries(props.roles.map((r) => [r.name, props.limits.roles[r.name] ?? ''])) as Record<string, number | string>,
});
</script>

<template>
    <Head :title="t('promotions.limits.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('promotions.limits.title')" :description="t('promotions.limits.description')" />
            <form @submit.prevent="form.put(route('settings.discount-limits.update'), { preserveScroll: true })">
                <FormSection :title="t('promotions.limits.default')">
                    <label class="grid gap-1 text-sm">{{ t('promotions.limits.defaultLabel') }}
                        <Input v-model="form.default_max_percent" type="number" min="0" max="100" step="0.01" />
                    </label>
                    <p v-if="form.errors.default_max_percent" class="text-destructive text-sm">{{ form.errors.default_max_percent }}</p>
                    <p class="text-muted-foreground text-xs">{{ t('promotions.limits.hint') }}</p>
                    <div v-if="roles.length" class="grid gap-2">
                        <h3 class="text-sm font-semibold">{{ t('promotions.limits.perRole') }}</h3>
                        <label v-for="r in roles" :key="r.name" class="grid grid-cols-[1fr_8rem] items-center gap-2 text-sm">
                            {{ r.label ?? r.name }}
                            <Input v-model="form.roles[r.name]" type="number" min="0" max="100" step="0.01" :placeholder="String(form.default_max_percent)" />
                        </label>
                    </div>
                    <div><Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button></div>
                </FormSection>
            </form>
        </div>
    </AppLayout>
</template>
