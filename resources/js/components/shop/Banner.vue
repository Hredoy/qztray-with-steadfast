<script setup lang="ts">
import { fluid } from '@/lib/img';
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ slides: any[] }>();
const { t, locale } = useI18n();
const track = ref<HTMLElement | null>(null);
const active = ref(0);
const paused = ref(false);
let held = false as boolean;
let timer = 0;
const external = (link: string) => link.startsWith('https://');
const title = (s: any) => (locale.value === 'bn' && s.title_bn) || s.title || '';

function go(n: number) {
    const el = track.value!;
    el.scrollTo({ left: ((n + props.slides.length) % props.slides.length) * el.clientWidth, behavior: 'smooth' });
}
const scrolled = () => (active.value = Math.round(track.value!.scrollLeft / track.value!.clientWidth));

onMounted(() => {
    // People who ask for less motion move the slides themselves.
    paused.value = matchMedia('(prefers-reduced-motion: reduce)').matches;
    timer = window.setInterval(() => !paused.value && !held && !document.hidden && props.slides.length > 1 && go(active.value + 1), 4500);
});
onBeforeUnmount(() => clearInterval(timer));

const arrow = 'absolute top-1/2 hidden size-11 -translate-y-1/2 items-center justify-center rounded-full border border-white/60 bg-background/90 text-xl shadow-lg backdrop-blur transition hover:bg-primary hover:text-primary-foreground sm:flex';
</script>

<template>
    <div class="relative overflow-hidden rounded-3xl bg-white shadow-xl shadow-primary/10 ring-1 ring-black/[0.06]" @mouseenter="held = true" @mouseleave="held = false" @focusin="held = true" @focusout="held = false" @touchstart.passive="held = true" @touchend.passive="held = false">
        <div ref="track" class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]" @scroll.passive="scrolled">
            <article v-for="(s, n) in slides" :key="n" class="w-full shrink-0 snap-start">
                <component :is="s.link && external(s.link) ? 'a' : Link" :href="s.link || '/'" :rel="s.link && external(s.link) ? 'noopener' : undefined" class="relative block aspect-[2.1/1] overflow-hidden sm:aspect-[3.6/1]">
                    <img v-bind="fluid(s.image, '(max-width:639px) 145vw, 100vw', [640, 960, 1280, 1600, 1920, 2400])" :alt="s.alt || title(s)" :loading="n ? 'lazy' : 'eager'" class="absolute inset-0 size-full object-cover object-[left_center] sm:object-center" />
                    <span v-if="title(s)" class="absolute inset-0 hidden bg-gradient-to-l from-white/95 via-white/75 to-transparent sm:block" />
                    <span v-if="title(s)" class="absolute top-0 right-0 hidden h-full w-1/2 flex-col justify-center px-8 sm:flex lg:px-16">
                        <span class="mb-3 w-fit rounded-full bg-primary/10 px-3 py-1.5 text-[10px] font-extrabold tracking-[.18em] text-primary uppercase">{{ t('shop.ui.picked') }}</span>
                        <span class="max-w-xl text-3xl leading-[1.08] font-extrabold tracking-tight text-[#382020] lg:text-5xl">{{ title(s) }}</span>
                        <span class="mt-3 max-w-sm text-sm leading-6 text-[#755c60] lg:text-base">{{ t('shop.ui.bannerText') }}</span>
                        <span class="mt-5 inline-flex min-h-11 w-fit items-center rounded-full bg-primary px-6 text-sm font-bold text-primary-foreground shadow-md">{{ t('shop.ui.explore') }}</span>
                    </span>
                </component>
                <p v-if="title(s)" class="bg-white px-4 py-3 text-lg leading-tight font-extrabold text-[#382020] sm:hidden">{{ title(s) }}</p>
            </article>
        </div>
        <template v-if="slides.length > 1">
            <button type="button" :class="[arrow, 'left-4']" :aria-label="t('shop.previous')" @click="go(active - 1)">‹</button>
            <button type="button" :class="[arrow, 'right-4']" :aria-label="t('shop.next')" @click="go(active + 1)">›</button>
            <div class="absolute top-3 left-3 flex items-center gap-1.5 rounded-full bg-white/80 px-2 py-1 shadow-sm backdrop-blur">
                <button type="button" class="flex size-7 items-center justify-center text-xs text-[#382020]" :aria-label="t(paused ? 'shop.ui.play' : 'shop.ui.pause')" @click="paused = !paused">{{ paused ? '▶' : '❚❚' }}</button>
                <span v-for="(s, i) in slides" :key="i" class="h-1.5 rounded-full transition-all" :class="i === active ? 'w-5 bg-primary' : 'w-1.5 bg-primary/30'" />
            </div>
        </template>
    </div>
</template>
