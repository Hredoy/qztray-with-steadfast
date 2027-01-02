<script setup lang="ts">
import { type PushConfig, pushSupported, registerBrowser } from '@/lib/push';
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

// Staff post to /notifications/device; shoppers to /push/device, with the order link they are looking at.
// `switches` shows the channels here, the one place a guest can turn offers on. `silent` only keeps the token fresh.
const props = defineProps<{ url: string; orderToken?: string; switches?: boolean; silent?: boolean }>();
const { t, locale } = useI18n();
const page = usePage<{ push?: PushConfig }>();
const state = ref<'hidden' | 'ask' | 'on' | 'blocked' | 'failed'>('hidden');
const channels = ref<{ key: string; label: string; on: boolean }[]>([]);
let token = '';

async function register(ask: boolean) {
    const body = { platform: 'web', locale: locale.value === 'bn' ? 'bn' : 'en', order_tokens: props.orderToken ? [props.orderToken] : [] };
    try {
        const result = await registerBrowser(page.props.push!, props.url, body, ask);
        if (result) {
            ({ token, channels: channels.value } = result);
            state.value = 'on';
        } else if (ask && Notification.permission === 'denied') {
            state.value = 'blocked';
        }
        return !!result;
    } catch {
        state.value = 'failed';
    }
}

async function toggle(key: string, on: boolean) {
    try {
        channels.value = (await axios.post('/push/settings', { token, channels: { [key]: on } })).data.channels;
    } catch {
        state.value = 'failed';
    }
}

onMounted(async () => {
    if (!page.props.push || !pushSupported()) return;
    state.value = 'ask';
    // Already allowed: keep the server's copy fresh without a prompt. From a layout, once per visit to the site.
    if (props.silent && sessionStorage.getItem('push.fresh')) return;
    if ((await register(false)) && props.silent) sessionStorage.setItem('push.fresh', '1');
});
</script>

<template>
    <div v-if="!silent && state !== 'hidden'" class="text-sm">
        <template v-if="state === 'on'">
            <p role="status">{{ t('notify.on') }}</p>
            <fieldset v-if="switches && channels.length" class="mt-2">
                <legend class="font-semibold">{{ t('notify.switches') }}</legend>
                <label v-for="c in channels" :key="c.key" class="flex min-h-11 cursor-pointer items-center justify-between gap-3">
                    <span>{{ c.label }}</span>
                    <input type="checkbox" class="size-5 accent-primary" :checked="c.on" @change="toggle(c.key, ($event.target as HTMLInputElement).checked)" />
                </label>
            </fieldset>
        </template>
        <template v-else>
            <button type="button" class="min-h-11 rounded-full border border-primary px-4 font-semibold text-primary" @click="register(true)">{{ t('notify.turnOn') }}</button>
            <p v-if="state === 'blocked'" role="alert" class="mt-1 text-destructive">{{ t('notify.blocked') }}</p>
            <p v-if="state === 'failed'" role="alert" class="mt-1 text-destructive">{{ t('notify.failed') }}</p>
        </template>
    </div>
</template>
