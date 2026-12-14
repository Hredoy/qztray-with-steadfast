import type { Invoice } from './types'

export type FulfillAction = 'start' | 'ship' | 'unship' | 'deliver' | 'pickup' | 'return' | 'cancel'

export const FULFILL_STEPS = [
  { key: 'confirmed', label: 'Confirmed' },
  { key: 'fulfilling', label: 'Processing' },
  { key: 'shipped', label: 'Shipped' },
  { key: 'delivered', label: 'Delivered' },
] as const

/** Server-normalised state, with a safe fallback for older API responses. */
export function fulfillmentState(i: Invoice): string {
  return (i.fulfillment || i.fulfillment_status || 'confirmed').toLowerCase()
}

export const isPickup = (i: Invoice) => Number(i.delivery_type) === 1

export const isBooked = (i: Invoice) => Boolean(i.stead_fast_id || i.pathao_consignment_id || i.carrybee_consignment_id)

/** Pickup sales skip the courier, so there is no Shipped step. */
export function fulfillSteps(pickup: boolean): { key: string; label: string }[] {
  if (!pickup) return [...FULFILL_STEPS]
  return FULFILL_STEPS.filter((s) => s.key !== 'shipped').map((s) => (s.key === 'delivered' ? { key: s.key, label: 'Picked up' } : s))
}

export function stepIndex(state: string, pickup = false) {
  if (state === 'returned' || state === 'cancelled') return -1
  const idx = fulfillSteps(pickup).findIndex((s) => s.key === state)
  return idx < 0 ? 0 : idx
}

/** The one forward action that makes sense next, shown as the primary button. */
export function nextAction(state: string, pickup = false): { action: FulfillAction; label: string; icon: string } | null {
  if (state === 'fulfilling' && pickup) return { action: 'pickup', label: 'Mark as picked up', icon: 'shopping-outline' }
  if (state === 'fulfilling') return { action: 'ship', label: 'Mark as shipped', icon: 'truck-fast-outline' }
  if (state === 'shipped') return { action: 'deliver', label: 'Mark as delivered', icon: 'check-circle-outline' }
  if (state === 'delivered' || state === 'returned' || state === 'cancelled') return null
  return { action: 'start', label: 'Start processing', icon: 'package-variant' }
}

export function canUnship(i: Invoice) {
  return fulfillmentState(i) === 'shipped' && !isBooked(i)
}

export function canReturn(state: string) {
  return state === 'shipped' || state === 'delivered'
}

export function canCancel(state: string) {
  return state === 'confirmed' || state === 'fulfilling' || state === 'ready'
}
