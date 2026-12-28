<script setup lang="ts">
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ register: boolean }>();
const { t } = useI18n();
const form = useForm({ name: '', phone: '', password: '', password_confirmation: '', remember: true, website: '' });
const submit = () => form.post(props.register ? '/account/register' : '/account/login', { onFinish: () => form.reset('password', 'password_confirmation') });
const title = computed(() => t(props.register ? 'shop.account.register' : 'shop.account.signIn'));
const field = 'mt-1 min-h-11 w-full rounded-lg border border-input bg-background px-3 py-2';
</script>

<template>
    <Head :title="title" />
    <ShopLayout>
        <form class="mx-auto max-w-sm space-y-4 rounded-2xl border p-4" @submit.prevent="submit">
            <h1 class="text-2xl font-semibold">{{ title }}</h1>
            <label v-if="register" class="block text-sm">{{ t('shop.account.name') }}<input v-model="form.name" required maxlength="120" autocomplete="name" :class="field" /></label>
            <p v-if="form.errors.name" role="alert" class="text-sm text-destructive">{{ form.errors.name }}</p>
            <label class="block text-sm">{{ t('shop.account.phone') }}<input v-model="form.phone" type="tel" required maxlength="20" autocomplete="tel" :class="field" /></label>
            <p v-if="form.errors.phone" role="alert" class="text-sm text-destructive">{{ form.errors.phone }}</p>
            <label class="block text-sm">{{ t('shop.account.password') }}<input v-model="form.password" type="password" required :autocomplete="register ? 'new-password' : 'current-password'" :class="field" /></label>
            <p v-if="form.errors.password" role="alert" class="text-sm text-destructive">{{ form.errors.password }}</p>
            <label v-if="register" class="block text-sm">{{ t('shop.account.confirm') }}<input v-model="form.password_confirmation" type="password" required autocomplete="new-password" :class="field" /></label>
            <label v-else class="flex min-h-11 items-center gap-2 text-sm"><input v-model="form.remember" type="checkbox" class="accent-primary" /> {{ t('shop.account.remember') }}</label>
            <input v-model="form.website" type="text" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute -left-[9999px]" />
            <button type="submit" class="min-h-12 w-full rounded-full bg-primary px-5 font-semibold text-primary-foreground disabled:opacity-50" :disabled="form.processing">{{ title }}</button>
            <p v-if="!register" class="text-sm text-muted-foreground">{{ t('shop.account.forgot') }}</p>
            <Link :href="register ? '/account/login' : '/account/register'" class="inline-flex min-h-11 items-center text-sm underline">{{ t(register ? 'shop.account.haveAccount' : 'shop.account.noAccount') }}</Link>
        </form>
    </ShopLayout>
</template>
