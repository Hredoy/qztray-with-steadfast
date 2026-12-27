<script setup lang="ts">
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    settings: { bkash: string; nagad: string; bank: string; delivery_inside: number; delivery_outside: number; cod_enabled: boolean };
    policies: { terms: string; refund: string; delivery: string };
}>();
const { t } = useI18n();
const form = useForm({ ...props.settings, policies: { ...props.policies } });
const errors = form.errors as Record<string, string>;
</script>

<template>
    <Head :title="t('shop.settings.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('shop.settings.title')" :description="t('shop.settings.description')" />
            <form @submit.prevent="form.put('/settings/storefront', { preserveScroll: true })">
                <FormSection :title="t('shop.settings.payment')">
                    <label v-for="key in ['bkash', 'nagad'] as const" :key="key" class="block text-sm">
                        {{ t(`shop.checkout.methods.${key}`) }}
                        <Input v-model="form[key]" maxlength="200" />
                    </label>
                    <label class="block text-sm">
                        {{ t('shop.checkout.methods.bank') }}
                        <textarea v-model="form.bank" rows="3" maxlength="500" class="w-full rounded-lg border bg-background p-2"></textarea>
                    </label>
                    <label v-for="key in ['delivery_inside', 'delivery_outside'] as const" :key="key" class="block text-sm">
                        {{ t(`shop.settings.${key}`) }}
                        <Input v-model="form[key]" type="number" min="0" step="1" />
                    </label>
                    <label class="flex items-center gap-3 text-sm"><Switch v-model="form.cod_enabled" /> {{ t('shop.checkout.methods.cod') }}</label>
                    <label v-for="p in ['terms', 'refund', 'delivery'] as const" :key="p" class="block text-sm">
                        {{ t(`shop.policy.${p}`) }}
                        <textarea v-model="form.policies[p]" rows="6" maxlength="5000" class="w-full rounded-lg border bg-background p-2"></textarea>
                    </label>
                    <p class="text-muted-foreground text-sm">{{ t('shop.settings.policyHint') }}</p>
                    <p v-for="(message, key) in errors" :key="key" class="text-destructive text-sm">{{ message }}</p>
                    <div><Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button></div>
                </FormSection>
            </form>
        </div>
    </AppLayout>
</template>
