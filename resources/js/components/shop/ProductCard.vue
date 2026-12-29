<script setup lang="ts">
import { fluid } from '@/lib/img';
import StateBadge from '@/components/shop/StateBadge.vue';
import WishButton from '@/components/shop/WishButton.vue';
import { addToCart } from '@/lib/cart';
import { money, quickId, type Card } from '@/lib/shop';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ product: Card }>();
const { t } = useI18n();
const page = usePage<any>();
const added = ref(false);
const canBuy = computed(() => page.props.flags.storefront_checkout && props.product.state !== 'out');

// Something to choose, or a cart holding the other kind of order: the quick view explains it.
function add() {
    const p = props.product;
    if (p.variant_id && addToCart(p.variant_id, p.name, p.state === 'preorder')) {
        added.value = true;
        setTimeout(() => (added.value = false), 2000);
    } else {
        quickId.value = p.id;
    }
}
</script>

<template>
    <article class="reveal group relative flex min-w-0 flex-col overflow-hidden rounded-3xl border border-border bg-card shadow-sm transition duration-300 hover:-translate-y-1.5 hover:shadow-xl hover:shadow-primary/15">
        <div class="relative overflow-hidden bg-muted">
            <Link :href="`/shop/p/${product.id}`" tabindex="-1" aria-hidden="true">
                <img v-if="product.image" v-bind="fluid(product.image, '(min-width:1536px) 12vw, (min-width:1280px) 16vw, (min-width:1024px) 25vw, (min-width:640px) 33vw, 50vw', [256, 384, 512, 640, 768])" alt="" loading="lazy" class="aspect-square w-full object-cover transition duration-700 group-hover:scale-110" />
                <span v-else class="flex aspect-square w-full items-center justify-center p-3 text-center text-sm text-muted-foreground">{{ product.name }}</span>
            </Link>
            <WishButton :id="product.id" class="absolute top-2 right-2" />
            <button type="button" class="absolute inset-x-3 bottom-3 min-h-10 rounded-full bg-card/90 text-xs font-bold text-foreground shadow-lg backdrop-blur transition hover:bg-primary hover:text-primary-foreground md:translate-y-14 md:opacity-0 md:group-focus-within:translate-y-0 md:group-focus-within:opacity-100 md:group-hover:translate-y-0 md:group-hover:opacity-100" @click="quickId = product.id">{{ t('shop.ui.quickView') }}</button>
        </div>
        <div class="flex flex-1 flex-col gap-1.5 p-3">
            <h3 class="line-clamp-2 min-h-10 text-sm leading-5 break-words"><Link :href="`/shop/p/${product.id}`" class="transition hover:text-primary">{{ product.name }}</Link></h3>
            <p class="text-base font-extrabold tracking-tight text-primary">{{ product.from ? t('shop.from', { price: money(product.price) }) : money(product.price) }}</p>
            <StateBadge :state="product.state" />
            <button v-if="canBuy" type="button" class="mt-auto min-h-10 w-full rounded-full bg-primary px-3 text-xs font-bold text-primary-foreground transition hover:brightness-110 active:scale-95" @click="add">
                <span role="status">{{ added ? t('shop.ui.added') : t(!product.variant_id ? 'shop.ui.options' : product.state === 'preorder' ? 'shop.preorderNow' : 'shop.addToCart') }}</span>
            </button>
        </div>
    </article>
</template>
