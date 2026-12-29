<script setup lang="ts">
import { fluid } from '@/lib/img';
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

defineProps<{ categories: { id: number; name: string; image?: string | null }[]; title?: string; current?: number | null }>();
const { t } = useI18n();
const track = ref<HTMLElement | null>(null);
const move = (step: number) => track.value!.scrollBy({ left: step * track.value!.clientWidth * 0.8, behavior: 'smooth' });
const arrow = 'hidden size-10 items-center justify-center rounded-full border border-border text-xl transition hover:bg-primary hover:text-primary-foreground sm:flex';
</script>

<template>
    <nav :aria-label="t('shop.categories')">
        <div class="mb-4 flex items-center justify-between gap-3">
            <h2 class="text-xl font-bold tracking-tight sm:text-2xl">{{ title || t('shop.categories') }}</h2>
            <div class="flex gap-2">
                <button type="button" :class="arrow" :aria-label="t('shop.previous')" @click="move(-1)">‹</button>
                <button type="button" :class="arrow" :aria-label="t('shop.next')" @click="move(1)">›</button>
            </div>
        </div>
        <ul ref="track" class="flex snap-x gap-3 overflow-x-auto px-1 py-2 [scrollbar-width:none] sm:gap-4">
            <li v-for="c in categories" :key="c.id" class="reveal w-28 shrink-0 snap-start sm:w-44">
                <Link :href="`/?category=${c.id}`" class="group block text-center" :aria-current="current === c.id ? 'page' : undefined">
                    <span class="block aspect-square overflow-hidden rounded-[2rem] border-2 border-transparent bg-muted shadow-sm transition duration-300 group-hover:-translate-y-1 group-hover:rotate-2 group-hover:border-primary group-hover:shadow-lg group-aria-[current=page]:border-primary">
                        <img v-if="c.image" v-bind="fluid(c.image, '(min-width:640px) 176px, 112px', [128, 192, 256, 384])" alt="" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-110" />
                        <span v-else class="flex size-full items-center justify-center text-4xl font-black text-primary/60" aria-hidden="true">{{ Array.from(c.name)[0] }}</span>
                    </span>
                    <span class="mt-2 line-clamp-2 block text-xs font-bold break-words sm:text-sm">{{ c.name }}</span>
                </Link>
            </li>
        </ul>
    </nav>
</template>
