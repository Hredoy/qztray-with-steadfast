<script setup lang="ts">
import StateBadge from '@/components/shop/StateBadge.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { addToCart } from '@/lib/cart';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

type State = 'in_stock' | 'preorder' | 'out';

const props = defineProps<{
    product: {
        name: string;
        description: string | null;
        arrival_note: string | null;
        images: string[];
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
}
const image = ref(props.product.images[0] ?? null);
const selectedId = ref((props.product.variants.find((v) => v.state !== 'out') ?? props.product.variants[0]).id);
const selected = computed(() => props.product.variants.find((v) => v.id === selectedId.value)!);
</script>

<template>
    <Head :title="product.name" />
    <ShopLayout>
        <Link href="/" class="text-sm text-muted-foreground">← {{ t('shop.back') }}</Link>
        <div class="mt-3 grid gap-6 md:grid-cols-2">
            <div>
                <img v-if="image" :src="image" :alt="product.name" class="aspect-square w-full rounded-lg border object-cover" />
                <div v-else class="flex aspect-square w-full items-center justify-center rounded-lg bg-muted p-4 text-center text-muted-foreground">{{ product.name }}</div>
                <div v-if="product.images.length > 1" class="mt-2 flex gap-2 overflow-x-auto">
                    <button v-for="(src, i) in product.images" :key="src" type="button" class="shrink-0 rounded border" :class="src === image ? 'ring-2 ring-foreground' : ''" :aria-pressed="src === image" :aria-label="t('shop.photo', { n: i + 1 })" @click="image = src">
                        <img :src="src" alt="" class="h-16 w-16 rounded object-cover" />
                    </button>
                </div>
            </div>

            <div class="space-y-4">
                <h1 class="text-2xl font-semibold">{{ product.name }}</h1>
                <p class="text-xl font-semibold">
                    ৳{{ selected.price }}
                    <s v-if="selected.compare_at" class="ml-2 text-base font-normal text-muted-foreground">৳{{ selected.compare_at }}</s>
                </p>
                <StateBadge :state="selected.state" />
                <p v-if="selected.state === 'preorder' && product.arrival_note" class="text-sm">{{ t('shop.arrival', { note: product.arrival_note }) }}</p>
                <div v-if="product.variants.length > 1" class="flex flex-wrap gap-2">
                    <button
                        v-for="v in product.variants"
                        :key="v.id"
                        type="button"
                        class="rounded-lg border px-3 py-2 text-left text-sm"
                        :class="v.id === selectedId ? 'border-foreground ring-2 ring-foreground' : ''"
                        :aria-pressed="v.id === selectedId"
                        @click="selectedId = v.id"
                    >
                        <span class="block">{{ v.name ?? product.name }}</span>
                        <span class="block text-xs text-muted-foreground">৳{{ v.price }} · {{ t(`shop.state.${v.state}`) }}</span>
                    </button>
                </div>
                <p v-if="mixed" class="text-sm text-red-600" role="alert">{{ t('shop.mixedCart') }} <Link href="/checkout" class="underline">{{ t('shop.goToCheckout') }}</Link></p>
                <div v-if="page.props.flags.storefront_checkout && selected.state !== 'out'" class="flex items-center gap-3">
                    <button type="button" class="rounded-lg bg-foreground px-5 py-3 font-semibold text-background" @click="add">{{ t(selected.state === 'preorder' ? 'shop.preorderNow' : 'shop.addToCart') }}</button>
                    <Link v-if="added" href="/checkout" class="underline" role="status">{{ t('shop.goToCheckout') }}</Link>
                </div>
                <button type="button" class="rounded-lg border px-3 py-2 text-sm" @click="share">{{ t(copied ? 'shop.linkCopied' : 'shop.share') }}</button>
                <p v-if="product.description" class="whitespace-pre-line text-sm">{{ product.description }}</p>
            </div>
        </div>
    </ShopLayout>
</template>
