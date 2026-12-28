import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

export type StockState = 'in_stock' | 'preorder' | 'out';
export interface Card { id: number; name: string; image: string | null; price: number; from: boolean; state: StockState; variant_id: number | null }
export interface Variant { id: number; name: string | null; price: number; compare_at: number | null; state: StockState }
export interface Detail extends Card {
    description: string | null;
    arrival_note: string | null;
    images: string[];
    gallery: { url: string; variant_id: number | null }[];
    video: string | null;
    variants: Variant[];
}

export const money = (value: number) => new Intl.NumberFormat('en-BD', { style: 'currency', currency: 'BDT', maximumFractionDigits: 0 }).format(value);

/** The product open in the quick view window. */
export const quickId = ref<number | null>(null);

export const toggleWish = (id: number) => router.post(`/account/favourites/${id}`, {}, { preserveScroll: true, preserveState: true });
