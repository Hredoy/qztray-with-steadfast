<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout.vue';

interface Tier { name: string; min_spent: number | string; multiplier: number | string }
const props = defineProps<{ settings: { enabled: boolean; earn_per_100: number; redeem_value: number; min_redeem_points: number; max_redeem_percent: number; earn_history: boolean; tiers: Tier[] } }>();
const { t } = useI18n();
const form = useForm({ ...props.settings, tiers: props.settings.tiers.map((x) => ({ ...x })) });

const addTier = () => form.tiers.push({ name: '', min_spent: '', multiplier: 1 });
const backfill = () => router.post(route('settings.loyalty.backfill'), {}, { preserveScroll: true });
</script>

<template>
    <Head :title="t('loyalty.settings.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('loyalty.settings.title')" :description="t('loyalty.settings.description')" />
            <form class="flex flex-col gap-4" @submit.prevent="form.put(route('settings.loyalty.update'), { preserveScroll: true })">
                <FormSection :title="t('loyalty.settings.program')">
                    <label class="flex items-center gap-3 text-sm"><Switch v-model="form.enabled" />{{ form.enabled ? t('loyalty.settings.on') : t('loyalty.settings.off') }}</label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="grid gap-1 text-sm">{{ t('loyalty.settings.earn') }}<Input v-model="form.earn_per_100" type="number" min="0" step="0.01" /></label>
                        <label class="grid gap-1 text-sm">{{ t('loyalty.settings.redeemValue') }}<Input v-model="form.redeem_value" type="number" min="0" step="0.01" /></label>
                        <label class="grid gap-1 text-sm">{{ t('loyalty.settings.minRedeem') }}<Input v-model="form.min_redeem_points" type="number" min="0" /></label>
                        <label class="grid gap-1 text-sm">{{ t('loyalty.settings.maxPercent') }}<Input v-model="form.max_redeem_percent" type="number" min="0" max="100" step="0.01" /></label>
                    </div>
                    <p class="text-muted-foreground text-xs">{{ t('loyalty.settings.hint') }}</p>
                    <label class="flex items-center gap-3 text-sm"><Switch v-model="form.earn_history" />{{ t('loyalty.settings.history') }}</label>
                    <div v-if="settings.enabled"><Button type="button" variant="outline" size="sm" @click="backfill">{{ t('loyalty.settings.runHistory') }}</Button></div>
                </FormSection>

                <FormSection :title="t('loyalty.settings.tiers')">
                    <p class="text-muted-foreground text-xs">{{ t('loyalty.settings.tiersHint') }}</p>
                    <div v-for="(tier, i) in form.tiers" :key="i" class="grid grid-cols-[1fr_1fr_6rem_auto] items-end gap-2">
                        <label class="grid gap-1 text-sm">{{ t('loyalty.settings.tierName') }}<Input v-model="tier.name" /></label>
                        <label class="grid gap-1 text-sm">{{ t('loyalty.settings.tierSpent') }}<Input v-model="tier.min_spent" type="number" min="0" step="0.01" /></label>
                        <label class="grid gap-1 text-sm">×<Input v-model="tier.multiplier" type="number" min="1" max="10" step="0.1" /></label>
                        <Button type="button" variant="outline" size="sm" :aria-label="t('loyalty.settings.removeTier')" @click="form.tiers.splice(i, 1)">✕</Button>
                    </div>
                    <div><Button type="button" variant="outline" size="sm" @click="addTier">{{ t('loyalty.settings.addTier') }}</Button></div>
                </FormSection>

                <p v-for="(e, k) in form.errors" :key="k" class="text-destructive text-sm">{{ e }}</p>
                <div><Button type="submit" :disabled="form.processing" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button></div>
            </form>
        </div>
    </AppLayout>
</template>
