<script setup lang="ts">
import { fluid } from '@/lib/img';
import Banner from '@/components/shop/Banner.vue';
import CategoryRail from '@/components/shop/CategoryRail.vue';
import ProductCard from '@/components/shop/ProductCard.vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps<{ blocks: any[] }>();
const { t, locale } = useI18n();
const text = (b: any, key: string): string => (locale.value === 'bn' && b[`${key}_bn`]) || b[key] || '';
const external = (link: string) => link.startsWith('https://');
const grid = 'grid grid-cols-2 gap-x-4 gap-y-7 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-8';
</script>

<template>
    <div class="flex flex-col gap-8 sm:gap-10">
        <template v-for="(b, i) in blocks" :key="i">
            <Banner v-if="b.type === 'banner' && b.slides?.length" :slides="b.slides" />

            <CategoryRail v-else-if="b.type === 'categories' && b.categories?.length" :categories="b.categories" :title="text(b, 'title')" />

            <section v-else-if="b.type === 'products' && b.products?.length">
                <div class="mb-4 flex items-end justify-between gap-3"><h2 v-if="text(b, 'title')" class="text-xl font-bold tracking-tight break-words sm:text-2xl">{{ text(b, 'title') }}</h2><Link href="/?page=1" class="shrink-0 text-sm font-bold text-primary">{{ t('shop.seeAll') }} <span aria-hidden="true">&gt;</span></Link></div>
                <div :class="grid"><ProductCard v-for="p in b.products" :key="p.id" :product="p" /></div>
            </section>

            <template v-else-if="b.type === 'category_rows'">
                <section v-for="r in b.rows.filter((row: any) => row.products.length)" :key="r.id">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-xl font-bold tracking-tight break-words sm:text-2xl">{{ r.name }}</h2>
                        <Link :href="`/?category=${r.id}`" class="inline-flex min-h-11 shrink-0 items-center gap-1 text-sm font-bold text-primary">{{ t('shop.seeAll') }} <span aria-hidden="true">&gt;</span></Link>
                    </div>
                    <div :class="grid"><ProductCard v-for="p in r.products" :key="p.id" :product="p" /></div>
                </section>
            </template>

            <section v-else-if="b.type === 'text'" class="rounded-3xl border border-primary/15 bg-gradient-to-br from-primary/[0.13] via-primary/[0.07] to-background px-5 py-7 sm:px-9 sm:py-9">
                <h2 v-if="text(b, 'title')" class="text-xl font-extrabold tracking-tight break-words sm:text-2xl">{{ text(b, 'title') }}</h2>
                <p v-if="text(b, 'body')" class="mt-2 max-w-2xl break-words whitespace-pre-line text-sm leading-6 text-muted-foreground sm:text-base">{{ text(b, 'body') }}</p>
                <a v-if="b.link && text(b, 'button')" :href="b.link" class="mt-4 inline-flex min-h-11 items-center rounded-full bg-primary px-6 font-semibold text-primary-foreground transition hover:brightness-95" :rel="external(b.link) ? 'noopener' : undefined">{{ text(b, 'button') }}</a>
            </section>

            <component :is="b.link ? 'a' : 'div'" v-else-if="b.type === 'image' && b.image" :href="b.link || undefined" :rel="b.link && external(b.link) ? 'noopener' : undefined">
                <img v-bind="fluid(b.image, '100vw', [640, 960, 1280, 1600, 1920, 2400])" :alt="b.alt || ''" loading="lazy" class="w-full rounded-3xl" />
            </component>
        </template>
    </div>
</template>
