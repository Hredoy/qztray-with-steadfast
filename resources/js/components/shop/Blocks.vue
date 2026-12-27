<script setup lang="ts">
import ProductCard from '@/components/shop/ProductCard.vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

// The sections the owner arranged in the shop editor.
defineProps<{ blocks: any[] }>();

const { t, locale } = useI18n();
const text = (b: any, key: string): string => (locale.value === 'bn' && b[`${key}_bn`]) || b[key] || '';
const external = (link: string) => link.startsWith('https://');
const arrow = 'absolute bottom-2 hidden sm:flex size-11 items-center justify-center rounded-full border bg-background/90 text-2xl';
function slide(event: MouseEvent, step: number) {
    const track = (event.currentTarget as HTMLElement).parentElement!.firstElementChild!;
    track.scrollBy({ left: step * track.clientWidth, behavior: 'smooth' });
}
const grid = 'grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6';
</script>

<template>
    <div class="flex flex-col gap-6">
        <template v-for="(b, i) in blocks" :key="i">
            <!-- Swiped, or moved with the arrows; nothing moves on its own. -->
            <div v-if="b.type === 'banner' && b.slides?.length" class="relative">
                <div class="flex snap-x snap-mandatory gap-3 overflow-x-auto rounded-2xl [scrollbar-width:none]">
                    <component :is="s.link ? 'a' : 'div'" v-for="(s, n) in b.slides" :key="n" :href="s.link || undefined" class="w-full shrink-0 snap-start" :rel="s.link && external(s.link) ? 'noopener' : undefined">
                        <img :src="s.image" :alt="s.alt || ''" :loading="n ? 'lazy' : 'eager'" class="aspect-[16/5] w-full rounded-2xl bg-muted object-cover" />
                    </component>
                </div>
                <template v-if="b.slides.length > 1">
                    <button type="button" :class="[arrow, 'right-15']" :aria-label="t('shop.previous')" @click="slide($event, -1)">‹</button>
                    <button type="button" :class="[arrow, 'right-2']" :aria-label="t('shop.next')" @click="slide($event, 1)">›</button>
                </template>
            </div>

            <nav v-else-if="b.type === 'categories' && b.categories?.length" class="rounded-2xl border p-4" :aria-label="t('shop.categories')">
                <h2 v-if="text(b, 'title')" class="mb-3 text-lg font-semibold">{{ text(b, 'title') }}</h2>
                <ul class="flex gap-3 overflow-x-auto p-1">
                    <li v-for="c in b.categories" :key="c.id" class="shrink-0">
                        <Link :href="`/?category=${c.id}`" class="flex w-20 flex-col items-center gap-2 rounded-lg text-center text-xs">
                            <span class="mt-1 flex size-14 items-center justify-center rounded-full bg-primary/10 text-xl font-semibold" aria-hidden="true">{{ Array.from(c.name as string)[0] }}</span>
                            <span class="line-clamp-2 break-words">{{ c.name }}</span>
                        </Link>
                    </li>
                </ul>
            </nav>

            <section v-else-if="b.type === 'products' && b.products?.length">
                <h2 v-if="text(b, 'title')" class="mb-3 text-xl font-semibold break-words">{{ text(b, 'title') }}</h2>
                <div :class="grid"><ProductCard v-for="p in b.products" :key="p.id" :product="p" /></div>
            </section>

            <template v-else-if="b.type === 'category_rows'">
                <section v-for="r in b.rows.filter((row: any) => row.products.length)" :key="r.id">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h2 class="text-xl font-semibold break-words">{{ r.name }}</h2>
                        <Link :href="`/?category=${r.id}`" class="inline-flex min-h-11 shrink-0 items-center text-sm font-semibold text-primary">{{ t('shop.seeAll') }}</Link>
                    </div>
                    <div :class="grid"><ProductCard v-for="p in r.products" :key="p.id" :product="p" /></div>
                </section>
            </template>

            <section v-else-if="b.type === 'text'" class="rounded-2xl bg-primary/10 px-4 py-6 sm:px-8">
                <h2 v-if="text(b, 'title')" class="text-xl font-bold break-words">{{ text(b, 'title') }}</h2>
                <p v-if="text(b, 'body')" class="mt-2 break-words whitespace-pre-line">{{ text(b, 'body') }}</p>
                <a v-if="b.link && text(b, 'button')" :href="b.link" class="mt-4 inline-flex min-h-11 items-center rounded-full bg-primary px-6 font-semibold text-primary-foreground" :rel="external(b.link) ? 'noopener' : undefined">{{ text(b, 'button') }}</a>
            </section>

            <component :is="b.link ? 'a' : 'div'" v-else-if="b.type === 'image' && b.image" :href="b.link || undefined" :rel="b.link && external(b.link) ? 'noopener' : undefined">
                <img :src="b.image" :alt="b.alt || ''" loading="lazy" class="w-full rounded-2xl" />
            </component>
        </template>
    </div>
</template>
