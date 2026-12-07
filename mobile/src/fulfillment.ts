import type { Invoice } from './types'

export type FulfillAction = 'start' | 'ship' | 'deliver' | 'return' | 'cancel'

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

export function stepIndex(state: string) {
  if (state === 'returned' || state === 'cancelled') return -1
  const idx = FULFILL_STEPS.findIndex((s) => s.key === state)
  return idx < 0 ? 0 : idx
}

/** The one forward action that makes sense next, shown as the primary button. */
export function nextAction(state: string): { action: FulfillAction; label: string; icon: string } | null {
  if (state === 'fulfilling') return { action: 'ship', label: 'Mark as shipped', icon: 'truck-fast-outline' }
  if (state === 'shipped') return { action: 'deliver', label: 'Mark as delivered', icon: 'check-circle-outline' }
  if (state === 'delivered' || state === 'returned' || state === 'cancelled') return null
  return { action: 'start', label: 'Start processing', icon: 'package-variant' }
}

export function canReturn(state: string) {
  return state === 'shipped' || state === 'delivered'
}

export function canCancel(state: string) {
  return state === 'confirmed' || state === 'fulfilling' || state === 'ready'
}
