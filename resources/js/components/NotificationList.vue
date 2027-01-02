<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

export interface Item { id: string; title: string; body: string; url: string | null; read: boolean; created_at: string }
export interface Switch { key: string; label: string; on: boolean }

const props = defineProps<{ items: Item[]; channels: Switch[]; settingsUrl: string; method: 'post' | 'put' }>();
const { t, locale } = useI18n();
const switches = ref(props.channels);
const failed = ref(false);

async function toggle(channel: Switch, on: boolean) {
    failed.value = false;
    try {
        switches.value = (await axios[props.method](props.settingsUrl, { channels: { [channel.key]: on } })).data.channels;
    } catch {
        failed.value = true;
    }
}
</script>

<template>
    <fieldset class="rounded-2xl border p-4 text-sm">
        <legend class="px-1 font-semibold">{{ t('notify.switches') }}</legend>
        <label v-for="c in switches" :key="c.key" class="flex min-h-11 cursor-pointer items-center justify-between gap-3">
            <span>{{ c.label }}</span>
            <input type="checkbox" class="size-5 accent-primary" :checked="c.on" @change="toggle(c, ($event.target as HTMLInputElement).checked)" />
        </label>
        <p v-if="failed" role="alert" class="text-destructive">{{ t('notify.failed') }}</p>
    </fieldset>
    <p v-if="!items.length" class="text-sm text-muted-foreground">{{ t('notify.empty') }}</p>
    <ul v-else class="divide-y rounded-2xl border text-sm">
        <li v-for="n in items" :key="n.id" class="p-3" :class="{ 'bg-primary/5': !n.read }">
            <component :is="n.url ? Link : 'div'" :href="n.url ?? undefined" class="block">
                <p :class="{ 'font-semibold': !n.read }">{{ n.title }}</p>
                <p class="break-words">{{ n.body }}</p>
                <p class="text-xs text-muted-foreground">{{ new Date(n.created_at).toLocaleString(locale) }}</p>
            </component>
        </li>
    </ul>
</template>
