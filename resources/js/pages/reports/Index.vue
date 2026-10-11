<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BarChart3 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps<{ groups: Record<string, { key: string; title: string }[]> }>();
const { t, te } = useI18n();
const title = (k: string, fallback: string) => (te(`reports.titles.${k.replace('.', '_')}`) ? t(`reports.titles.${k.replace('.', '_')}`) : fallback);
const hint = (k: string) => (te(`reports.hints.${k.replace('.', '_')}`) ? t(`reports.hints.${k.replace('.', '_')}`) : '');
const group = (g: string) => (te(`reports.groups.${g}`) ? t(`reports.groups.${g}`) : g);
</script>

<template>
    <Head :title="t('reports.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4">
            <PageHeader :title="t('reports.title')" :description="t('reports.description')" />
            <EmptyState v-if="!Object.keys(groups).length" :title="t('reports.noAccess')" />
            <section v-for="(items, g) in groups" :key="g" :aria-labelledby="`grp-${g}`">
                <h2 :id="`grp-${g}`" class="text-muted-foreground mb-2 text-sm font-semibold tracking-wide uppercase">{{ group(String(g)) }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <Link v-for="r in items" :key="r.key" :href="route('reports.show', r.key)" class="focus-visible:ring-ring block rounded-xl focus-visible:ring-2 focus-visible:outline-none">
                        <Card class="hover:bg-muted/40 h-full transition-colors">
                            <CardHeader><CardTitle class="flex items-center gap-2 text-base"><BarChart3 class="text-muted-foreground size-4" aria-hidden="true" />{{ title(r.key, r.title) }}</CardTitle></CardHeader>
                            <CardContent v-if="hint(r.key)" class="text-muted-foreground -mt-2 text-sm">{{ hint(r.key) }}</CardContent>
                        </Card>
                    </Link>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
