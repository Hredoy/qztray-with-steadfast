<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps<{
    policy: { refund_rule: string; deposit_min_percent: number; non_refundable_after_quotation: boolean; allow_cod: boolean };
    refundRules: string[];
}>();
const { t } = useI18n();
const form = useForm({ ...props.policy });
</script>

<template>
    <Head :title="t('preorder.policy.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('preorder.policy.title')" :description="t('preorder.policy.description')" />
            <form @submit.prevent="form.put(route('settings.preorder.update'), { preserveScroll: true })">
                <FormSection :title="t('preorder.policy.refundRule')">
                    <fieldset class="flex flex-col gap-2">
                        <label v-for="rule in refundRules" :key="rule" class="flex items-center gap-2 text-sm">
                            <input v-model="form.refund_rule" type="radio" :value="rule" />
                            {{ t(`preorder.policy.rules.${rule}`) }}
                        </label>
                        <p v-if="form.errors.refund_rule" class="text-destructive text-sm">{{ form.errors.refund_rule }}</p>
                    </fieldset>
                    <div>
                        <label class="mb-1 block text-sm">{{ t('preorder.policy.depositMin') }}</label>
                        <Input v-model="form.deposit_min_percent" type="number" step="0.01" min="0" max="100" :aria-label="t('preorder.policy.depositMin')" />
                        <p v-if="form.errors.deposit_min_percent" class="text-destructive mt-1 text-sm">{{ form.errors.deposit_min_percent }}</p>
                    </div>
                    <label class="flex items-center gap-3 text-sm">
                        <Switch v-model="form.allow_cod" />
                        {{ t('preorder.policy.allowCod') }}
                    </label>
                    <label class="flex items-center gap-3 text-sm">
                        <Switch v-model="form.non_refundable_after_quotation" />
                        {{ t('preorder.policy.nonRefundable') }}
                    </label>
                    <div><Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button></div>
                </FormSection>
            </form>
        </div>
    </AppLayout>
</template>
