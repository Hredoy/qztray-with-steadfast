<script setup lang="ts">
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    campaigns: { id: number; title_en: string; body_en: string; audience: string; audience_value: string | null; status: string; sent: number; failed: number; opened: number; scheduled_at: string }[];
    groups: { id: number; name: string }[];
    segments: string[];
    limits: { per_week: number; quiet_from: number; quiet_to: number };
    configured: boolean;
}>();
const { t } = useI18n();
const page = usePage<any>();
const form = useForm({ title_en: '', title_bn: '', body_en: '', body_bn: '', image: null as File | null, link: '/', audience: 'everyone', audience_value: '', scheduled_at: '', test: false });
const limits = useForm({ ...props.limits });
const linkType = ref<'home' | 'product' | 'category' | 'page'>('home');
const linkValue = ref('');
const link = computed(() => ({ home: '/', product: `/shop/p/${linkValue.value}`, category: `/?category=${linkValue.value}`, page: `/pages/${linkValue.value}` })[linkType.value]);
const errors = computed(() => Object.values({ ...form.errors, ...limits.errors } as Record<string, string>));

function submit(test: boolean) {
    form.transform((data) => ({ ...data, link: link.value, test: test ? 1 : 0, audience_value: ['group', 'segment'].includes(data.audience) ? data.audience_value : '' })).post('/campaigns', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            if (test) return;
            form.reset();
            linkType.value = 'home';
            linkValue.value = '';
        },
    });
}
const field = 'mt-1 min-h-11 w-full rounded-lg border border-input bg-background px-3 py-2';
const button = 'min-h-11 rounded-lg bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-50';
</script>

<template>
    <Head :title="t('notify.campaigns.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
            <PageHeader :title="t('notify.campaigns.title')" :description="t('notify.campaigns.description')" />
            <p v-if="!configured" role="status" class="rounded-lg border border-destructive p-3 text-sm">{{ t('notify.campaigns.off') }}</p>
            <p v-if="page.props.flash?.success" role="status" class="rounded-lg bg-primary/10 p-3 text-sm">{{ page.props.flash.success }}</p>
            <p v-for="message in errors" :key="message" role="alert" class="text-sm text-destructive">{{ message }}</p>

            <form class="grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2" @submit.prevent="submit(false)">
                <label>{{ t('notify.campaigns.titleEn') }}<input v-model="form.title_en" required maxlength="80" :class="field" /></label>
                <label>{{ t('notify.campaigns.titleBn') }}<input v-model="form.title_bn" maxlength="80" :class="field" /></label>
                <label>{{ t('notify.campaigns.bodyEn') }}<textarea v-model="form.body_en" required maxlength="200" rows="3" :class="field" /></label>
                <label>{{ t('notify.campaigns.bodyBn') }}<textarea v-model="form.body_bn" maxlength="200" rows="3" :class="field" /></label>
                <label>{{ t('notify.campaigns.opens') }}
                    <select v-model="linkType" :class="field"><option v-for="k in ['home', 'product', 'category', 'page']" :key="k" :value="k">{{ t(`notify.campaigns.link.${k}`) }}</option></select>
                </label>
                <label v-if="linkType !== 'home'">{{ t(linkType === 'page' ? 'notify.campaigns.slug' : 'notify.campaigns.number') }}<input v-model="linkValue" required :class="field" /></label>
                <label>{{ t('notify.campaigns.audience') }}
                    <select v-model="form.audience" :class="field" @change="form.audience_value = ''"><option v-for="k in ['everyone', 'accounts', 'group', 'segment']" :key="k" :value="k">{{ t(`notify.campaigns.audiences.${k}`) }}</option></select>
                </label>
                <label v-if="form.audience === 'group'">{{ t('notify.campaigns.audiences.group') }}
                    <select v-model="form.audience_value" required :class="field"><option v-for="g in groups" :key="g.id" :value="String(g.id)">{{ g.name }}</option></select>
                </label>
                <label v-if="form.audience === 'segment'">{{ t('notify.campaigns.audiences.segment') }}
                    <select v-model="form.audience_value" required :class="field"><option v-for="s in segments" :key="s" :value="s">{{ s.replace('_', ' ') }}</option></select>
                </label>
                <label>{{ t('notify.campaigns.picture') }}<input type="file" accept="image/jpeg,image/png,image/webp" :class="field" @change="form.image = ($event.target as HTMLInputElement).files?.[0] ?? null" /></label>
                <label>{{ t('notify.campaigns.when') }}<input v-model="form.scheduled_at" type="datetime-local" :class="field" /></label>
                <div class="flex flex-wrap gap-2 sm:col-span-2">
                    <button type="submit" :class="button" :disabled="form.processing">{{ form.scheduled_at ? t('notify.campaigns.schedule') : t('notify.campaigns.send') }}</button>
                    <button type="button" class="min-h-11 rounded-lg border px-5" :disabled="form.processing || !form.title_en || !form.body_en" @click="submit(true)">{{ t('notify.campaigns.test') }}</button>
                </div>
            </form>

            <form class="flex flex-wrap items-end gap-3 rounded-xl border p-4 text-sm" @submit.prevent="limits.put('/campaigns/limits', { preserveScroll: true })">
                <label>{{ t('notify.campaigns.perWeek') }}<input v-model="limits.per_week" type="number" min="1" max="14" required :class="field" /></label>
                <label>{{ t('notify.campaigns.quietFrom') }}<input v-model="limits.quiet_from" type="number" min="0" max="23" required :class="field" /></label>
                <label>{{ t('notify.campaigns.quietTo') }}<input v-model="limits.quiet_to" type="number" min="0" max="23" required :class="field" /></label>
                <button type="submit" :class="button" :disabled="limits.processing">{{ t('notify.campaigns.saveLimits') }}</button>
            </form>

            <div v-if="campaigns.length" class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th v-for="h in ['title', 'when', 'status', 'sent', 'failed', 'opened']" :key="h" class="p-2">{{ t(`notify.campaigns.col.${h}`) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in campaigns" :key="c.id" class="border-t">
                            <td class="p-2"><span class="font-medium">{{ c.title_en }}</span><span class="block text-muted-foreground">{{ c.body_en }}</span>
                                <button v-if="c.status === 'scheduled'" type="button" class="min-h-11 text-destructive underline" @click="router.post(`/campaigns/${c.id}/cancel`, {}, { preserveScroll: true })">{{ t('notify.campaigns.cancel') }}</button>
                            </td>
                            <td class="whitespace-nowrap p-2">{{ c.scheduled_at }}</td>
                            <td class="p-2">{{ t(`notify.campaigns.statuses.${c.status}`) }}</td>
                            <td class="p-2">{{ c.sent }}</td>
                            <td class="p-2">{{ c.failed }}</td>
                            <td class="p-2">{{ c.opened }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
