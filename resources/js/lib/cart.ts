import { reactive, watch } from 'vue';

// The cart lives in the browser. Prices here are for display only: the server prices every quote and order.
export interface CartItem {
    variant_id: number;
    qty: number;
    name: string;
    preorder?: boolean;
}

const KEY = 'shop.cart';

function load(): CartItem[] {
    try {
        const saved = JSON.parse(localStorage.getItem(KEY) ?? '[]');
        return Array.isArray(saved) ? saved.filter((i) => i && i.variant_id && i.qty > 0) : [];
    } catch {
        return [];
    }
}

export const cart = reactive<CartItem[]>(typeof window === 'undefined' ? [] : load());

watch(cart, () => localStorage.setItem(KEY, JSON.stringify(cart)), { deep: true });

/** False when the cart already holds the other kind: pre-orders and in-stock items are ordered separately. */
export function addToCart(variantId: number, name: string, preorder = false): boolean {
    const found = cart.find((i) => i.variant_id === variantId);
    if (found) found.qty = Math.min(10, found.qty + 1);
    else if (cart.some((i) => !!i.preorder !== preorder)) return false;
    else if (cart.length < 20) cart.push({ variant_id: variantId, qty: 1, name, preorder });
    return true;
}

export const removeFromCart = (index: number) => cart.splice(index, 1);

export const clearCart = () => cart.splice(0);
