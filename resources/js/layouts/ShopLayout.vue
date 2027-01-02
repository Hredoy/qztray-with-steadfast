<script setup lang="ts">
import { fixed, fluid } from '@/lib/img';
import Blocks from '@/components/shop/Blocks.vue';
import PushButton from '@/components/PushButton.vue';
import QuickView from '@/components/shop/QuickView.vue';
import { updateTheme, useAppearance } from '@/composables/useAppearance';
import { cart } from '@/lib/cart';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ search?: string; bar?: boolean }>();
const { t, locale } = useI18n();
const page = usePage<any>();
const q = ref(props.search ?? '');
const zone = computed<any[]>(() => page.props.shop?.zone ?? []);
const categories = computed<any[]>(() => page.props.shop?.categories ?? []);
const pageTitle = (p: any) => (locale.value === 'bn' && p.title_bn ? p.title_bn : p.title);
const count = computed(() => cart.reduce((sum, i) => sum + i.qty, 0));
const find = () => router.get('/', q.value ? { q: q.value } : {});
// three.js is large, so it arrives after the page is usable.
const Effects = defineAsyncComponent(() => import('@/components/shop/Effects.vue'));
const { updateAppearance } = useAppearance();
const dark = ref(false);
onMounted(() => (dark.value = document.documentElement.classList.contains('dark')));
function toggleTheme() {
    dark.value = !dark.value;
    updateAppearance(dark.value ? 'dark' : 'light');
    updateTheme(dark.value ? 'dark' : 'light');
}
const wishCount = computed(() => page.props.shop?.wishlist?.length ?? 0);
const menu = ref<HTMLDialogElement | null>(null);
const path = computed(() => page.url.split('?')[0]);
const tab = (on: boolean) => ['relative flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 text-[11px] font-semibold', on ? 'text-primary' : 'text-muted-foreground'];
const icons = {
    home: 'M4 11 12 4l8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1Z',
    grid: 'M4 4h6v6H4ZM14 4h6v6h-6ZM4 14h6v6H4ZM14 14h6v6h-6Z',
    heart: 'M12 20s-8-4.8-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 9c0 6.2-8 11-8 11Z',
    cart: 'M3 4h2l2.2 10.1a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 8H6M10 20h.01M18 20h.01',
    user: 'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM5 21a7 7 0 0 1 14 0',
};
const setLocale = (code: string) => router.post('/shop/locale', { locale: code }, { preserveScroll: true });
</script>

<template>
    <div :style="page.props.shop ? { '--brand': page.props.shop.color } : undefined" class="shop flex min-h-screen flex-col overflow-x-clip bg-background text-foreground md:pb-0" :class="bar ? 'pb-[calc(8.5rem+env(safe-area-inset-bottom))]' : 'pb-[calc(3.5rem+env(safe-area-inset-bottom))]'">
        <Effects v-if="page.props.shop" />
        <div class="border-b border-primary/10 bg-primary/[0.07] text-xs">
            <div class="flex min-h-9 w-full items-center gap-3 px-4 lg:px-8">
                <span class="hidden font-medium text-foreground/75 sm:block">{{ t('shop.ui.tagline') }}</span>
                <nav v-if="page.props.shopPolicies?.length" class="ml-auto hidden gap-5 sm:flex">
                    <Link v-for="p in page.props.shopPolicies" :key="p" :href="`/policy/${p}`" class="inline-flex min-h-9 items-center text-muted-foreground transition hover:text-primary">{{ t(`shop.policy.${p}`) }}</Link>
                </nav>
                <div class="ml-auto flex gap-1 sm:ml-3">
                    <button v-for="(label, code) in page.props.availableLocales" :key="code" type="button" class="min-h-8 rounded-full px-3 transition" :class="page.props.locale === code ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-primary/10'" :aria-pressed="page.props.locale === code" @click="setLocale(String(code))">{{ label }}</button>
                </div>
            </div>
        </div>

        <header class="sticky top-0 z-30 border-b border-border/80 bg-background/95 shadow-[0_3px_18px_rgba(54,24,30,.045)] backdrop-blur-xl">
            <div class="flex w-full flex-wrap items-center gap-x-5 gap-y-2 px-4 py-3 lg:px-8">
                <Link href="/" class="flex min-h-11 min-w-0 items-center gap-2.5 sm:flex-none" :aria-label="`${page.props.name} home`">
                    <img v-if="page.props.shop?.logo" v-bind="fixed(page.props.shop.logo, 48)" :alt="page.props.name" class="size-11 shrink-0 rounded-full object-contain sm:size-12" />
                    <span class="max-w-32 truncate text-lg font-extrabold tracking-tight text-foreground sm:max-w-44 sm:text-xl">{{ page.props.name }}</span>
                </Link>

                <form class="order-last flex h-11 w-full overflow-hidden rounded-full border border-border bg-muted/50 transition focus-within:border-primary focus-within:bg-background focus-within:ring-4 focus-within:ring-primary/10 sm:order-none sm:mx-auto sm:max-w-2xl sm:flex-1" role="search" @submit.prevent="find">
                    <input v-model="q" type="search" maxlength="100" :placeholder="t('shop.search')" :aria-label="t('shop.search')" class="h-full min-w-0 flex-1 bg-transparent px-4 text-sm outline-none placeholder:text-muted-foreground" />
                    <button type="submit" class="m-1 flex size-9 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground transition hover:brightness-95" :aria-label="t('shop.searchButton')">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
                    </button>
                </form>

                <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
                    <button type="button" class="flex size-11 items-center justify-center rounded-full border border-border transition hover:border-primary hover:text-primary" :aria-pressed="dark" :aria-label="t('shop.ui.theme')" @click="toggleTheme">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                            <path v-if="dark" d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8ZM12 2v2M12 20v2M4 12H2M22 12h-2M5 5l1.5 1.5M17.5 17.5 19 19M19 5l-1.5 1.5M6.5 17.5 5 19" />
                            <path v-else d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5Z" />
                        </svg>
                    </button>
                    <Link v-if="page.props.shop?.customer" href="/account/favourites" class="relative hidden size-11 items-center justify-center rounded-full border border-border transition hover:border-primary hover:text-primary md:flex" :aria-label="`${t('shop.ui.wishlist')} (${wishCount})`">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path :d="icons.heart" /></svg>
                        <span v-if="wishCount" class="absolute -top-1 -right-1 min-w-5 rounded-full bg-primary px-1 text-center text-[11px] leading-5 font-bold text-primary-foreground" aria-hidden="true">{{ wishCount }}</span>
                    </Link>
                    <Link v-if="page.props.shop" :href="page.props.shop.customer ? '/account' : '/account/login'" class="hidden min-h-11 items-center gap-2 md:inline-flex rounded-full px-3 text-sm font-semibold transition hover:bg-primary/10 hover:text-primary sm:px-4">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4" /><path d="M5 21a7 7 0 0 1 14 0" /></svg>
                        <span class="hidden sm:inline">{{ t(page.props.shop.customer ? 'shop.account.mine' : 'shop.account.signIn') }}</span>
                    </Link>
                    <Link v-if="page.props.flags.storefront_checkout" href="/checkout" class="relative hidden size-11 items-center justify-center rounded-full border border-border transition hover:border-primary hover:bg-primary/5 md:flex" :aria-label="t('shop.cart', { n: count })">
                        <svg class="size-[19px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.2 10.1a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 8H6" /><circle cx="10" cy="20" r="1" /><circle cx="18" cy="20" r="1" /></svg>
                        <span v-if="count" class="absolute -right-1 -top-1 min-w-5 rounded-full bg-primary px-1 text-center text-[11px] font-bold leading-5 text-primary-foreground" aria-hidden="true">{{ count }}</span>
                    </Link>
                </div>
            </div>

            <nav v-if="categories.length" class="border-t border-border/70" :aria-label="t('shop.categories')">
                <div class="flex w-full gap-1 overflow-x-auto px-3 [scrollbar-width:none] sm:px-4 lg:px-8">
                    <Link v-for="c in categories" :key="c.id" :href="`/?category=${c.id}`" class="inline-flex min-h-10 shrink-0 items-center rounded-full px-3 text-xs font-semibold text-muted-foreground transition hover:bg-primary/10 hover:text-primary sm:px-4 sm:text-sm">{{ c.name }}</Link>
                </div>
            </nav>
        </header>

        <main class="w-full min-w-0 flex-1 px-3 py-4 sm:px-4 sm:py-7 lg:px-8">
            <Blocks v-if="zone.some((b) => !b.below)" :blocks="zone.filter((b) => !b.below)" class="mb-6" />
            <slot />
            <PushButton url="/push/device" silent />
            <Blocks v-if="zone.some((b) => b.below)" :blocks="zone.filter((b) => b.below)" class="mt-8" />
        </main>

        <footer class="reveal relative mt-10 overflow-hidden rounded-t-[2.5rem] bg-[#2a1018] text-white/70">
            <div class="h-1.5 bg-gradient-to-r from-primary via-pink-300 to-primary" />
            <div class="grid w-full gap-8 px-5 py-10 sm:grid-cols-2 lg:grid-cols-[1.6fr_1fr_1fr] lg:px-8 lg:py-14">
                <div class="max-w-md">
                    <Link href="/" class="inline-flex items-center gap-3">
                        <img v-if="page.props.shop?.logo" v-bind="fixed(page.props.shop.logo, 56)" :alt="page.props.name" class="size-14 rounded-full bg-white object-contain p-0.5" />
                        <span class="text-2xl font-extrabold tracking-tight text-white">{{ page.props.name }}</span>
                    </Link>
                    <p class="mt-3 text-sm leading-6">{{ t('shop.ui.footerText') }}</p>
                    <p class="mt-5 inline-block rounded-full border border-white/20 px-4 py-2 text-xs font-medium">{{ t('shop.ui.footerTrust') }}</p>
                </div>
                <div>
                    <h2 class="text-sm font-bold tracking-widest text-white uppercase">{{ t('shop.ui.shopHeading') }}</h2>
                    <nav class="mt-3 flex flex-col items-start text-sm">
                        <Link href="/" class="inline-flex min-h-9 items-center transition hover:translate-x-1 hover:text-white">{{ t('shop.ui.allProducts') }}</Link>
                        <Link v-for="c in categories.slice(0, 6)" :key="c.id" :href="`/?category=${c.id}`" class="inline-flex min-h-9 items-center transition hover:translate-x-1 hover:text-white">{{ c.name }}</Link>
                    </nav>
                </div>
                <div>
                    <h2 class="text-sm font-bold tracking-widest text-white uppercase">{{ t('shop.ui.helpHeading') }}</h2>
                    <nav class="mt-3 flex flex-col items-start text-sm">
                        <Link v-for="p in page.props.shopPolicies ?? []" :key="p" :href="`/policy/${p}`" class="inline-flex min-h-9 items-center transition hover:translate-x-1 hover:text-white">{{ t(`shop.policy.${p}`) }}</Link>
                        <Link v-for="p in page.props.shop?.pages ?? []" :key="p.slug" :href="`/pages/${p.slug}`" class="inline-flex min-h-9 items-center transition hover:translate-x-1 hover:text-white">{{ pageTitle(p) }}</Link>
                        <Link v-if="page.props.shop" :href="page.props.shop.customer ? '/account' : '/account/login'" class="inline-flex min-h-9 items-center transition hover:translate-x-1 hover:text-white">{{ t(page.props.shop.customer ? 'shop.account.mine' : 'shop.account.signIn') }}</Link>
                    </nav>
                    <a v-if="page.props.shop?.appUrl" :href="page.props.shop.appUrl" download="KawaiiCart.apk" class="mt-4 inline-flex min-h-11 items-center rounded-full bg-white px-5 text-sm font-bold text-[#2a1018] transition hover:bg-pink-100">{{ t('shop.ui.getApp') }}</a>
                </div>
            </div>
            <div class="border-t border-white/10 px-4 py-4 text-center text-xs">© {{ new Date().getFullYear() }} {{ page.props.name }}. {{ t('shop.ui.rights') }}</div>
        </footer>

        <nav v-if="page.props.shop" class="fixed inset-x-0 bottom-0 z-40 flex border-t border-border bg-card/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-4px_20px_rgba(0,0,0,.08)] backdrop-blur-xl md:hidden">
            <Link href="/" :class="tab(path === '/')">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path :d="icons.home" /></svg>{{ t('shop.ui.home') }}
            </Link>
            <button type="button" :class="tab(false)" @click="menu?.showModal()">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path :d="icons.grid" /></svg>{{ t('shop.categories') }}
            </button>
            <Link href="/account/favourites" :class="tab(path === '/account/favourites')">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path :d="icons.heart" /></svg>{{ t('shop.ui.wishlist') }}
                <span v-if="wishCount" class="absolute top-1 right-[22%] min-w-4 rounded-full bg-primary px-1 text-center text-[10px] leading-4 text-primary-foreground">{{ wishCount }}</span>
            </Link>
            <Link v-if="page.props.flags.storefront_checkout" href="/checkout" :class="tab(path === '/checkout')">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="icons.cart" /></svg>{{ t('shop.ui.cartTab') }}
                <span v-if="count" class="absolute top-1 right-[22%] min-w-4 rounded-full bg-primary px-1 text-center text-[10px] leading-4 text-primary-foreground">{{ count }}</span>
            </Link>
            <Link :href="page.props.shop.customer ? '/account' : '/account/login'" :class="tab(path.startsWith('/account') && path !== '/account/favourites')">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path :d="icons.user" /></svg>{{ t('shop.ui.account') }}
            </Link>
        </nav>

        <dialog ref="menu" class="mx-auto mt-auto mb-0 max-h-[70dvh] w-full max-w-lg rounded-t-3xl bg-card p-5 pb-8 text-foreground backdrop:bg-black/50" :aria-label="t('shop.categories')" @click.self="menu?.close()">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-lg font-bold">{{ t('shop.categories') }}</h2>
                <button type="button" class="min-h-11 px-3" @click="menu?.close()">{{ t('shop.ui.close') }} ✕</button>
            </div>
            <ul class="grid grid-cols-3 gap-3">
                <li v-for="c in categories" :key="c.id">
                    <Link :href="`/?category=${c.id}`" class="block text-center text-xs font-semibold" @click="menu?.close()">
                        <img v-if="c.image" v-bind="fluid(c.image, '33vw', [128, 192, 256, 384])" alt="" class="mb-1 aspect-square w-full rounded-2xl object-cover" />
                        <span v-else class="mb-1 flex aspect-square w-full items-center justify-center rounded-2xl bg-muted text-2xl font-black text-primary/60" aria-hidden="true">{{ Array.from(c.name as string)[0] }}</span>
                        <span class="line-clamp-2 break-words">{{ c.name }}</span>
                    </Link>
                </li>
            </ul>
        </dialog>

        <QuickView v-if="page.props.shop" />
    </div>
</template>
