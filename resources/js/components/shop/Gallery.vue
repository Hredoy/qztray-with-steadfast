<script setup lang="ts">
import { fixed, fluid } from '@/lib/img';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ name: string; photos: { url: string; variant_id: number | null }[]; video: string | null; variantId: number | null }>();
const { t } = useI18n();
const track = ref<HTMLElement | null>(null);
const current = ref(0);
const slides = computed(() => [...(props.video ? [{ video: true, url: props.video }] : []), ...props.photos.map((p) => ({ video: false, url: p.url }))]);

function go(n: number) {
    const el = track.value;
    if (!el) return;
    const i = (n + slides.value.length) % slides.value.length;
    el.scrollTo({ left: i * el.clientWidth, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    current.value = i;
}
function scrolled() {
    const el = track.value!;
    current.value = Math.round(el.scrollLeft / el.clientWidth);
    el.querySelector('video') && current.value !== 0 && el.querySelector('video')!.pause();
}

// Choosing a variant brings its own picture forward, when it has one.
watch(() => props.variantId, (id) => {
    const i = props.photos.findIndex((p) => p.variant_id === id);
    if (i >= 0) go(i + (props.video ? 1 : 0));
});

const arrow = 'absolute top-1/2 flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-card/85 text-xl shadow-lg backdrop-blur transition hover:bg-primary hover:text-primary-foreground';
</script>

<template>
    <div class="min-w-0">
        <div v-if="!slides.length" class="flex aspect-square w-full items-center justify-center rounded-3xl bg-muted p-4 text-center text-muted-foreground">{{ name }}</div>
        <template v-else>
            <div class="relative overflow-hidden rounded-3xl border border-border bg-muted">
                <div ref="track" class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]" @scroll.passive="scrolled">
                    <div v-for="(s, i) in slides" :key="s.url" class="aspect-square w-full shrink-0 snap-center">
                        <video v-if="s.video" :src="s.url" controls playsinline preload="metadata" class="size-full bg-black object-contain" :aria-label="t('shop.ui.video')"></video>
                        <img v-else v-bind="fluid(s.url, '(min-width:1024px) 42vw, (min-width:768px) 50vw, 100vw', [384, 640, 768, 960, 1280, 1600])" :alt="name" :loading="i > 1 ? 'lazy' : 'eager'" class="size-full object-contain" />
                    </div>
                </div>
                <template v-if="slides.length > 1">
                    <button type="button" :class="[arrow, 'left-2']" :aria-label="t('shop.previous')" @click="go(current - 1)">‹</button>
                    <button type="button" :class="[arrow, 'right-2']" :aria-label="t('shop.next')" @click="go(current + 1)">›</button>
                    <span class="pointer-events-none absolute top-2 left-2 rounded-full bg-black/55 px-2.5 py-1 text-xs font-bold text-white">{{ current + 1 }} / {{ slides.length }}</span>
                </template>
            </div>
            <div v-if="slides.length > 1" class="mt-2 flex gap-2 overflow-x-auto p-1">
                <button v-for="(s, i) in slides" :key="s.url" type="button" class="relative size-16 shrink-0 overflow-hidden rounded-xl border border-border bg-muted sm:size-20" :class="i === current ? 'ring-2 ring-primary' : ''" :aria-pressed="i === current" :aria-label="s.video ? t('shop.ui.video') : t('shop.photo', { n: i + 1 })" @click="go(i)">
                    <span v-if="s.video" class="flex size-full items-center justify-center bg-black/80 text-lg text-white" aria-hidden="true">▶</span>
                    <img v-else v-bind="fixed(s.url, 80)" alt="" loading="lazy" class="size-full object-cover" />
                </button>
            </div>
        </template>
    </div>
</template>
