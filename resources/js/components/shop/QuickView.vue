<script setup lang="ts">
import Gallery from '@/components/shop/Gallery.vue';
import StateBadge from '@/components/shop/StateBadge.vue';
import VariantPicker from '@/components/shop/VariantPicker.vue';
import WishButton from '@/components/shop/WishButton.vue';
import { addToCart } from '@/lib/cart';
import { money, quickId, type Detail } from '@/lib/shop';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const page = usePage<any>();
const dialog = ref<HTMLDialogElement | null>(null);
const product = ref<Detail | null>(null);
const selectedId = ref(0);
const note = ref<'added' | 'mixed' | ''>('');
const selected = computed(() => product.value?.variants.find((v) => v.id === selectedId.value));

watch(quickId, async (id) => {
    if (!id) return dialog.value?.close();
    product.value = null;
    note.value = '';
    dialog.value?.showModal();
    const res = await fetch(`/shop/p/${id}/quick`, { headers: { Accept: 'application/json' } }).catch(() => null);
    if (quickId.value !== id) return;
    if (!res?.ok) return (quickId.value = null);
    const data: Detail = await res.json();
    selectedId.value = (data.variants.find((v) => v.state !== 'out') ?? data.variants[0]).id;
    product.value = data;
});

function add() {
    const v = selected.value!;
    note.value = addToCart(v.id, [product.value!.name, v.name].filter(Boolean).join(' '), v.state === 'preorder') ? 'added' : 'mixed';
}
</script>

<template>
    <dialog ref="dialog" class="m-auto max-h-[92dvh] w-[min(56rem,94vw)] overflow-y-auto rounded-3xl border border-border bg-background p-4 text-foreground shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm sm:p-6" :aria-label="t('shop.ui.quickView')" @close="quickId = null" @click.self="quickId = null">
        <div class="mb-3 flex justify-end">
            <button type="button" class="min-h-10 rounded-full border border-border px-4 text-sm" @click="quickId = null">{{ t('shop.ui.close') }} ✕</button>
        </div>
        <p v-if="!product || !selected" class="py-20 text-center text-muted-foreground" role="status">…</p>
        <div v-else class="grid gap-5 md:grid-cols-2">
            <Gallery :name="product.name" :photos="product.gallery" :video="product.video" :variant-id="selectedId" />
            <div class="min-w-0 space-y-3">
                <div class="flex items-start gap-3">
                    <h2 class="min-w-0 flex-1 text-xl font-bold break-words">{{ product.name }}</h2>
                    <WishButton :id="product.id" />
                </div>
                <p class="text-2xl font-extrabold text-primary">{{ money(selected.price) }} <s v-if="selected.compare_at" class="ml-1 text-sm font-normal text-muted-foreground">{{ money(selected.compare_at) }}</s></p>
                <StateBadge :state="selected.state" />
                <VariantPicker v-model="selectedId" :variants="product.variants" :photos="product.gallery" :name="product.name" />
                <p v-if="product.description" class="max-h-40 overflow-y-auto text-sm break-words whitespace-pre-line text-muted-foreground">{{ product.description }}</p>
                <button v-if="page.props.flags.storefront_checkout && selected.state !== 'out'" type="button" class="min-h-11 w-full rounded-full bg-primary px-5 font-semibold text-primary-foreground" @click="add">{{ t(selected.state === 'preorder' ? 'shop.preorderNow' : 'shop.addToCart') }}</button>
                <p v-if="note === 'added'" role="status" class="text-sm">{{ t('shop.ui.added') }} · <Link href="/checkout" class="underline">{{ t('shop.goToCheckout') }}</Link></p>
                <p v-if="note === 'mixed'" role="alert" class="text-sm text-destructive">{{ t('shop.mixedCart') }}</p>
                <Link :href="`/shop/p/${product.id}`" class="inline-flex min-h-11 items-center text-sm font-bold text-primary underline">{{ t('shop.ui.details') }}</Link>
            </div>
        </div>
    </dialog>
</template>
