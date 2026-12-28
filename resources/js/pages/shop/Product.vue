<script setup lang="ts">
import Gallery from '@/components/shop/Gallery.vue';
import StateBadge from '@/components/shop/StateBadge.vue';
import VariantPicker from '@/components/shop/VariantPicker.vue';
import WishButton from '@/components/shop/WishButton.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { addToCart, cart } from '@/lib/cart';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

type State = 'in_stock' | 'preorder' | 'out';

const props = defineProps<{
    product: {
        id: number;
        name: string;
        description: string | null;
        arrival_note: string | null;
        images: string[];
        gallery: { url: string; variant_id: number | null }[];
        video: string | null;
        variants: { id: number; name: string | null; price: number; compare_at: number | null; state: State }[];
    };
}>();

const { t } = useI18n();
const page = usePage<any>();
const added = ref(false);
const mixed = ref(false);
const copied = ref(false);

async function share() {
    // The phone's share sheet has Messenger and WhatsApp; elsewhere the link is copied.
    if (navigator.share) return navigator.share({ title: props.product.name, url: location.href }).catch(() => {});
    await navigator.clipboard.writeText(location.href);
    copied.value = true;
}

function add() {
    const v = selected.value;
    added.value = addToCart(v.id, [props.product.name, v.name].filter(Boolean).join(' '), v.state === 'preorder');
    mixed.value = !added.value;
    return added.value;
}

// Buying again must not raise the quantity of an item already in the cart.
function buy() {
    if (cart.some((i) => i.variant_id === selectedId.value) || add()) router.visit('/checkout');
}
const selectedId = ref((props.product.variants.find((v) => v.state !== 'out') ?? props.product.variants[0]).id);
watch(selectedId, () => (added.value = mixed.value = false));
const selected = computed(() => props.product.variants.find((v) => v.id === selectedId.value)!);
const buyable = computed(() => page.props.flags.storefront_checkout && selected.value.state !== 'out');
</script>

<template>
    <Head :title="product.name" />
    <ShopLayout :bar="buyable">
        <Link href="/" class="inline-flex min-h-11 items-center text-sm text-muted-foreground">← {{ t('shop.back') }}</Link>
        <div class="mt-1 grid gap-6 md:grid-cols-2 lg:grid-cols-[5fr_4fr_3fr] lg:items-start">
            <Gallery class="lg:sticky lg:top-32" :name="product.name" :photos="product.gallery" :video="product.video" :variant-id="selectedId" />

            <div class="min-w-0 space-y-4">
                <div class="flex items-start gap-3">
                    <h1 class="min-w-0 flex-1 text-2xl font-extrabold break-words">{{ product.name }}</h1>
                    <WishButton :id="product.id" />
                </div>
                <p class="text-3xl font-extrabold text-primary">
                    ৳{{ selected.price }}
                    <s v-if="selected.compare_at" class="ml-2 text-base font-normal text-muted-foreground">৳{{ selected.compare_at }}</s>
                </p>
                <StateBadge :state="selected.state" />
                <p v-if="selected.state === 'preorder' && product.arrival_note" class="text-sm">{{ t('shop.arrival', { note: product.arrival_note }) }}</p>
                <VariantPicker v-model="selectedId" :variants="product.variants" :photos="product.gallery" :name="product.name" />
                <section v-if="product.description" class="reveal rounded-3xl border border-border bg-card p-4">
                    <h2 class="mb-2 font-bold">{{ t('shop.ui.description') }}</h2>
                    <p class="text-sm leading-6 break-words whitespace-pre-line">{{ product.description }}</p>
                </section>
            </div>

            <aside class="space-y-3 rounded-2xl border p-4 md:col-span-2 lg:sticky lg:top-24 lg:col-span-1">
                <p v-if="product.variants.length > 1" class="font-medium break-words">{{ selected.name ?? product.name }}</p>
                <p class="text-2xl font-bold text-primary">৳{{ selected.price }}</p>
                <StateBadge :state="selected.state" />
                <template v-if="buyable">
                    <button type="button" class="min-h-11 w-full rounded-full bg-primary px-5 font-semibold text-primary-foreground" @click="buy">{{ t('shop.buyNow') }}</button>
                    <button type="button" class="min-h-11 w-full rounded-full border border-primary px-5 font-semibold text-primary" @click="add">{{ t(selected.state === 'preorder' ? 'shop.preorderNow' : 'shop.addToCart') }}</button>
                </template>
                <p v-if="mixed" class="text-sm text-destructive" :class="buyable ? 'hidden md:block' : ''" role="alert">{{ t('shop.mixedCart') }} <Link href="/checkout" class="underline">{{ t('shop.goToCheckout') }}</Link></p>
                <p v-if="added" role="status"><Link href="/checkout" class="inline-flex min-h-11 items-center underline">{{ t('shop.goToCheckout') }}</Link></p>
                <button type="button" class="min-h-11 w-full rounded-full border px-5 text-sm" @click="share">{{ t(copied ? 'shop.linkCopied' : 'shop.share') }}</button>
            </aside>
        </div>

        <div v-if="buyable" class="fixed inset-x-0 bottom-[calc(3.5rem+env(safe-area-inset-bottom))] z-30 border-t border-border bg-card px-3 py-2 md:hidden">
            <p v-if="mixed" class="mb-2 text-sm text-destructive" role="alert">{{ t('shop.mixedCart') }} <Link href="/checkout" class="underline">{{ t('shop.goToCheckout') }}</Link></p>
            <div class="flex items-center gap-3">
                <p class="text-xl font-bold text-primary">৳{{ selected.price }}</p>
                <button type="button" class="min-h-11 flex-1 rounded-full bg-primary px-3 text-sm font-semibold text-primary-foreground" @click="buy">{{ t('shop.buyNow') }}</button>
                <button type="button" class="min-h-11 flex-1 rounded-full border border-primary px-3 text-sm font-semibold text-primary" @click="add">{{ added ? t('shop.ui.added') : t(selected.state === 'preorder' ? 'shop.preorderNow' : 'shop.addToCart') }}</button>
            </div>
        </div>
    </ShopLayout>
</template>
