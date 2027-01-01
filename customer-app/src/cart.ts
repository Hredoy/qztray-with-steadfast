// Port of resources/js/lib/cart.ts. Prices here are for display only: the server prices every quote and order.
export type CartItem = { variant_id: number; qty: number; name: string; preorder?: boolean };
export type AddResult = 'added' | 'mixed' | 'full';

export const MAX_LINES = 20;
export const MAX_QTY = 10;

export function addToCart(cart: CartItem[], variantId: number, name: string, preorder = false): { cart: CartItem[]; result: AddResult } {
  if (cart.some((i) => i.variant_id === variantId)) {
    return { cart: cart.map((i) => (i.variant_id === variantId ? { ...i, qty: Math.min(MAX_QTY, i.qty + 1) } : i)), result: 'added' };
  }
  // Pre-orders and in-stock items are ordered separately.
  if (cart.some((i) => !!i.preorder !== preorder)) return { cart, result: 'mixed' };
  if (cart.length >= MAX_LINES) return { cart, result: 'full' };
  return { cart: [...cart, { variant_id: variantId, qty: 1, name, preorder }], result: 'added' };
}

export const setQty = (cart: CartItem[], variantId: number, qty: number) =>
  cart.map((i) => (i.variant_id === variantId ? { ...i, qty: Math.max(1, Math.min(MAX_QTY, qty)) } : i));

export function loadCart(raw: string | null): CartItem[] {
  try {
    const saved = JSON.parse(raw ?? '[]');
    return Array.isArray(saved) ? saved.filter((i) => i && i.variant_id && i.qty > 0) : [];
  } catch {
    return [];
  }
}
