<script setup lang="ts">
import { Monitor, Moon, Sun } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';

const { t } = useI18n();
const { appearance, resolvedAppearance, updateAppearance } = useAppearance();

const items = [
    { v: 'light', icon: Sun, k: 'common.theme.light' },
    { v: 'dark', icon: Moon, k: 'common.theme.dark' },
    { v: 'system', icon: Monitor, k: 'common.theme.system' },
] as const;
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                :aria-label="t('common.theme.label')"
            >
                <Moon v-if="resolvedAppearance === 'dark'" class="size-4" />
                <Sun v-else class="size-4" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <DropdownMenuItem
                v-for="i in items"
                :key="i.v"
                @click="updateAppearance(i.v)"
            >
                <component :is="i.icon" class="mr-2 size-4" />{{ t(i.k) }}
                <span
                    v-if="appearance === i.v"
                    class="ml-auto text-primary"
                    aria-hidden="true"
                    >✓</span
                >
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
