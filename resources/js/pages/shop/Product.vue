<script setup lang="ts">
import StateBadge from '@/components/shop/StateBadge.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { addToCart, cart } from '@/lib/cart';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

type State = 'in_stock' | 'preorder' | 'out';

const props = defineProps<{
    favourite: boolean;
    product: {
        id: number;
        name: string;
        description: string | null;
        arrival_note: string | null;
        images: string[];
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
const image = ref(props.product.images[0] ?? null);
const selectedId = ref((props.product.variants.find((v) => v.state !== 'out') ?? props.product.variants[0]).id);
const selected = computed(() => props.product.variants.find((v) => v.id === selectedId.value)!);
const buyable = computed(() => page.props.flags.storefront_checkout && selected.value.state !== 'out');
</script>

<template>
    <Head :title="product.name" />
    <ShopLayout :bar="buyable">
        <Link href="/" class="inline-flex min-h-11 items-center text-sm text-muted-foreground">← {{ t('shop.back') }}</Link>
        <div class="mt-1 grid gap-6 md:grid-cols-2 lg:grid-cols-[5fr_4fr_3fr] lg:items-start">
            <div class="min-w-0">
                <img v-if="image" :src="image" :alt="product.name" class="aspect-square w-full rounded-2xl bg-muted object-cover" />
                <div v-else class="flex aspect-square w-full items-center justify-center rounded-2xl bg-muted p-4 text-center text-muted-foreground">{{ product.name }}</div>
                <div v-if="product.images.length > 1" class="mt-2 flex gap-2 overflow-x-auto p-1">
                    <button v-for="(src, i) in product.images" :key="src" type="button" class="shrink-0 rounded-lg" :class="src === image ? 'ring-2 ring-primary' : ''" :aria-pressed="src === image" :aria-label="t('shop.photo', { n: i + 1 })" @click="image = src">
                        <img :src="src" alt="" class="size-16 rounded-lg object-cover" />
                    </button>
                </div>
                <video v-if="product.video" :src="product.video" controls playsinline preload="metadata" class="mt-2 w-full rounded-2xl bg-muted"></video>
            </div>

            <div class="min-w-0 space-y-4">
                <h1 class="text-2xl font-semibold break-words">{{ product.name }}</h1>
                <p class="text-3xl font-bold text-primary">
                    ৳{{ selected.price }}
                    <s v-if="selected.compare_at" class="ml-2 text-base font-normal text-muted-foreground">৳{{ selected.compare_at }}</s>
                </p>
                <StateBadge :state="selected.state" />
                <p v-if="selected.state === 'preorder' && product.arrival_note" class="text-sm">{{ t('shop.arrival', { note: product.arrival_note }) }}</p>
                <div v-if="product.variants.length > 1" class="space-y-2">
                    <button
                        v-for="v in product.variants"
                        :key="v.id"
                        type="button"
                        class="flex min-h-11 w-full items-center gap-3 rounded-lg border px-3 py-2 text-left text-sm"
                        :class="v.id === selectedId ? 'border-primary bg-primary/10 ring-1 ring-primary' : ''"
                        :aria-pressed="v.id === selectedId"
                        @click="selectedId = v.id"
                    >
                        <span class="min-w-0 flex-1 break-words">{{ v.name ?? product.name }}</span>
                        <span class="font-semibold text-primary">৳{{ v.price }}</span>
                        <span class="text-xs text-muted-foreground">{{ t(`shop.state.${v.state}`) }}</span>
                    </button>
                </div>
                <p v-if="product.description" class="text-sm break-words whitespace-pre-line">{{ product.description }}</p>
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
                <button type="button" class="min-h-11 w-full rounded-full border px-5 text-sm" :aria-pressed="favourite" @click="router.post(`/account/favourites/${product.id}`, {}, { preserveScroll: true })">
                    <span aria-hidden="true">{{ favourite ? '♥' : '♡' }}</span> {{ t(favourite ? 'shop.account.saved' : 'shop.account.save') }}
                </button>
                <button type="button" class="min-h-11 w-full rounded-full border px-5 text-sm" @click="share">{{ t(copied ? 'shop.linkCopied' : 'shop.share') }}</button>
            </aside>
        </div>

        <div v-if="buyable" class="fixed inset-x-0 bottom-0 z-30 border-t bg-background px-3 pt-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))] md:hidden">
            <p v-if="mixed" class="mb-2 text-sm text-destructive" role="alert">{{ t('shop.mixedCart') }} <Link href="/checkout" class="underline">{{ t('shop.goToCheckout') }}</Link></p>
            <div class="flex items-center gap-3">
                <p class="text-xl font-bold text-primary">৳{{ selected.price }}</p>
                <button type="button" class="min-h-11 flex-1 rounded-full bg-primary px-5 font-semibold text-primary-foreground" @click="buy">{{ t('shop.buyNow') }}</button>
            </div>
        </div>
    </ShopLayout>
</template>
