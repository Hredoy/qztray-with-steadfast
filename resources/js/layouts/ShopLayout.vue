<script setup lang="ts">
import { cart } from '@/lib/cart';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ search?: string }>();

const { t } = useI18n();
const page = usePage<any>();
const q = ref(props.search ?? '');

const find = () => router.get('/', q.value ? { q: q.value } : {});
const setLocale = (locale: string) => router.post('/shop/locale', { locale }, { preserveScroll: true });
</script>

<template>
    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <header class="border-b">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-3 p-4">
                <Link href="/" class="text-lg font-semibold">{{ page.props.name }}</Link>
                <div class="ml-auto flex gap-1 text-sm">
                    <Link v-if="page.props.flags.storefront_checkout" href="/checkout" class="mr-2 rounded border px-3 py-1">
                        {{ t('shop.cart', { n: cart.reduce((sum, i) => sum + i.qty, 0) }) }}
                    </Link>
                    <button
                        v-for="(label, code) in page.props.availableLocales"
                        :key="code"
                        type="button"
                        class="rounded px-2 py-1"
                        :class="page.props.locale === code ? 'bg-foreground text-background' : 'border'"
                        :aria-pressed="page.props.locale === code"
                        @click="setLocale(String(code))"
                    >
                        {{ label }}
                    </button>
                </div>
                <form class="flex w-full gap-2 sm:order-none sm:ml-4 sm:w-80" role="search" @submit.prevent="find">
                    <input v-model="q" type="search" maxlength="100" :placeholder="t('shop.search')" :aria-label="t('shop.search')" class="w-full rounded-lg border bg-background p-2" />
                    <button type="submit" class="rounded-lg border px-3">{{ t('shop.searchButton') }}</button>
                </form>
            </div>
        </header>
        <main class="mx-auto w-full max-w-6xl flex-1 p-4">
            <slot />
        </main>
        <footer class="border-t p-4 text-center text-sm text-muted-foreground">
            <nav v-if="page.props.shopPolicies?.length" class="mb-2 flex flex-wrap justify-center gap-4">
                <Link v-for="p in page.props.shopPolicies" :key="p" :href="`/policy/${p}`" class="underline">{{ t(`shop.policy.${p}`) }}</Link>
            </nav>
            © {{ new Date().getFullYear() }} {{ page.props.name }}
        </footer>
    </div>
</template>
