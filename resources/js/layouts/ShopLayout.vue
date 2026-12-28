<script setup lang="ts">
import Blocks from '@/components/shop/Blocks.vue';
import { cart } from '@/lib/cart';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

// bar: the page shows a fixed bottom bar on mobile, so leave room under the footer.
const props = defineProps<{ search?: string; bar?: boolean }>();

const { t, locale } = useI18n();
const page = usePage<any>();
const q = ref(props.search ?? '');
const zone = computed<any[]>(() => page.props.shop?.zone ?? []);
const pageTitle = (p: any) => (locale.value === 'bn' && p.title_bn ? p.title_bn : p.title);
const count = computed(() => cart.reduce((sum, i) => sum + i.qty, 0));

const find = () => router.get('/', q.value ? { q: q.value } : {});
const setLocale = (locale: string) => router.post('/shop/locale', { locale }, { preserveScroll: true });
</script>

<template>
    <div :style="page.props.shop ? { '--brand': page.props.shop.color } : undefined" class="shop flex min-h-screen flex-col bg-background text-foreground" :class="bar ? 'pb-[calc(5rem+env(safe-area-inset-bottom))] md:pb-0' : ''">
        <div class="bg-muted text-xs">
            <div class="mx-auto flex max-w-7xl items-center gap-3 px-3 sm:px-4">
                <nav v-if="page.props.shopPolicies?.length" class="hidden flex-wrap gap-4 sm:flex">
                    <Link v-for="p in page.props.shopPolicies" :key="p" :href="`/policy/${p}`" class="inline-flex min-h-11 items-center hover:underline">{{ t(`shop.policy.${p}`) }}</Link>
                </nav>
                <div class="ml-auto flex gap-1">
                    <button
                        v-for="(label, code) in page.props.availableLocales"
                        :key="code"
                        type="button"
                        class="min-h-11 min-w-11 rounded-full px-3"
                        :class="page.props.locale === code ? 'bg-primary text-primary-foreground' : ''"
                        :aria-pressed="page.props.locale === code"
                        @click="setLocale(String(code))"
                    >
                        {{ label }}
                    </button>
                </div>
            </div>
        </div>
        <header class="sticky top-0 z-30 border-b bg-background">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2 sm:px-4">
                <Link href="/" class="inline-flex min-h-11 min-w-0 flex-1 items-center text-xl font-bold sm:max-w-xs sm:flex-none"><img v-if="page.props.shop?.logo" :src="page.props.shop.logo" :alt="page.props.name" class="mr-2 h-10 w-auto max-w-24 shrink-0 object-contain sm:h-12 sm:max-w-40" /><span class="truncate">{{ page.props.name }}</span></Link>
                <form class="order-last flex w-full rounded-lg border-2 border-primary sm:order-none sm:mx-auto sm:w-auto sm:max-w-xl sm:flex-1" role="search" @submit.prevent="find">
                    <input v-model="q" type="search" maxlength="100" :placeholder="t('shop.search')" :aria-label="t('shop.search')" class="h-11 w-full min-w-0 rounded-l-md bg-background px-3" />
                    <button type="submit" class="flex size-11 shrink-0 items-center justify-center rounded-r-md bg-primary text-primary-foreground" :aria-label="t('shop.searchButton')">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
                    </button>
                </form>
                <Link v-if="page.props.shop" :href="page.props.shop.customer ? '/account' : '/account/login'" class="inline-flex min-h-11 shrink-0 items-center rounded-full border px-3 text-sm sm:px-4">
                    {{ t(page.props.shop.customer ? 'shop.account.mine' : 'shop.account.signIn') }}
                </Link>
                <Link v-if="page.props.flags.storefront_checkout" href="/checkout" class="relative flex size-11 shrink-0 items-center justify-center rounded-full border" :aria-label="t('shop.cart', { n: count })">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1" /><circle cx="18" cy="20" r="1" /><path d="M2 3h3l2.7 12.4a1 1 0 0 0 1 .8h9.7a1 1 0 0 0 1-.8L21 7H6" /></svg>
                    <span v-if="count" class="absolute -top-1 -right-1 min-w-5 rounded-full bg-primary px-1 text-center text-xs leading-5 text-primary-foreground" aria-hidden="true">{{ count }}</span>
                </Link>
            </div>
        </header>
        <main class="mx-auto w-full max-w-7xl flex-1 px-3 py-4 sm:px-4">
            <Blocks v-if="zone.some((b) => !b.below)" :blocks="zone.filter((b) => !b.below)" class="mb-4" />
            <slot />
            <Blocks v-if="zone.some((b) => b.below)" :blocks="zone.filter((b) => b.below)" class="mt-6" />
        </main>
        <footer class="border-t p-4 text-center text-sm text-muted-foreground">
            <nav v-if="page.props.shop?.pages.length" class="mb-2 flex flex-wrap justify-center gap-4">
                <Link v-for="p in page.props.shop.pages" :key="p.slug" :href="`/pages/${p.slug}`" class="underline">{{ pageTitle(p) }}</Link>
            </nav>
            <nav v-if="page.props.shopPolicies?.length" class="mb-2 flex flex-wrap justify-center gap-4">
                <Link v-for="p in page.props.shopPolicies" :key="p" :href="`/policy/${p}`" class="underline">{{ t(`shop.policy.${p}`) }}</Link>
            </nav>
            © {{ new Date().getFullYear() }} {{ page.props.name }}
        </footer>
    </div>
</template>
