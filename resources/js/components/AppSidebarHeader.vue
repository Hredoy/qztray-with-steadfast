<script setup lang="ts">
import { Search } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import LanguageSwitch from '@/components/LanguageSwitch.vue';
import ThemeSwitch from '@/components/ThemeSwitch.vue';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useCommandPalette } from '@/composables/useCommandPalette';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const { t } = useI18n();
const { show } = useCommandPalette();
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <div class="ml-auto flex items-center gap-1">
            <Button
                variant="outline"
                size="sm"
                class="min-h-11 min-w-11 gap-2 text-muted-foreground md:min-h-8 md:min-w-0"
                :aria-label="t('common.search.label')"
                @click="show"
            >
                <Search class="size-4" aria-hidden="true" />
                <span class="hidden sm:inline">{{ t('common.search.label') }}</span>
                <kbd class="hidden rounded border px-1.5 text-[10px] sm:inline">{{
                    t('common.search.shortcut')
                }}</kbd>
            </Button>
            <LanguageSwitch />
            <ThemeSwitch />
        </div>
    </header>
</template>
