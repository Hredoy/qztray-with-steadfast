import { MaterialCommunityIcons } from '@expo/vector-icons'
import React from 'react'
import { Pressable, StyleSheet, Text, View } from 'react-native'

import { FulfillAction, FULFILL_STEPS, fulfillmentState } from './fulfillment'
import { InvoiceActions } from './InvoiceActions'
import { useTheme } from './theme'
import type { Invoice } from './types'

type Props = {
  invoice: Invoice
  token: string
  booked: boolean
  courier: string
  onView: () => void
  onEdit: () => void
  onBookOrTrack: () => void
  onServerPrint: () => void
  onDelete: () => void
  onFulfill: (action: FulfillAction) => void
}

const money = (n: number | undefined) => `৳${(n ?? 0).toLocaleString('en-US', { maximumFractionDigits: 2 })}`

/** Compact list row: tap to open details, secondary actions live in the "more" menu. */
export function InvoiceCard({ invoice, token, booked, courier, onView, onEdit, onBookOrTrack, onServerPrint, onDelete, onFulfill }: Props) {
  const { colors } = useTheme()
  const total = invoice.grand_total || invoice.total
  const paid = invoice.paid ?? 0
  const due = invoice.due ?? Math.max(0, total - paid)
  const state = due <= 0.004 && total > 0 ? 'Paid' : paid > 0 ? 'Partial' : 'Unpaid'
  const stateColor = state === 'Paid' ? colors.success : state === 'Partial' ? colors.accent : colors.danger
  const fState = fulfillmentState(invoice)
  const stage = FULFILL_STEPS.find((x) => x.key === fState)?.label ?? fState.charAt(0).toUpperCase() + fState.slice(1).replace('_', ' ')
  const stageColor = fState === 'delivered' ? colors.success : fState === 'returned' || fState === 'cancelled' ? colors.danger : colors.brand

  return (
    <Pressable
      onPress={onView}
      style={({ pressed }) => [s.card, { backgroundColor: colors.bgElevated, borderColor: colors.border, opacity: pressed ? 0.85 : 1 }]}
    >
      <View style={s.top}>
        <View style={{ flex: 1 }}>
          <Text style={[s.id, { color: colors.textStrong }]} numberOfLines={1}>
            {invoice.invoice_id}
          </Text>
          {invoice.created_at ? <Text style={[s.sub, { color: colors.textMuted }]}>{new Date(invoice.created_at).toLocaleDateString()}</Text> : null}
        </View>
        <View style={[s.pill, { backgroundColor: `${stateColor}22` }]}>
          <View style={[s.dot, { backgroundColor: stateColor }]} />
          <Text style={{ color: stateColor, fontWeight: '800', fontSize: 12 }}>{state}</Text>
        </View>
      </View>

      <View style={s.mid}>
        <View style={{ flex: 1 }}>
          <Text style={[s.name, { color: colors.textStrong }]} numberOfLines={1}>
            {invoice.name}
          </Text>
          <Text style={[s.sub, { color: colors.textMuted }]} numberOfLines={1}>
            {invoice.phone}
          </Text>
        </View>
        <Text style={[s.amount, { color: colors.textStrong }]}>{money(total)}</Text>
      </View>

      {invoice.delivery_status ? (
        <Text style={[s.sub, { color: colors.textMuted }]} numberOfLines={1}>
          Tracking: {invoice.delivery_status.replace(/^order\./, '').replace(/[._-]+/g, ' ')}
        </Text>
      ) : null}

      <View style={[s.bottom, { borderTopColor: colors.border }]}>
        <View style={s.meta}>
          <View style={[s.stage, { backgroundColor: `${stageColor}22` }]}>
            <Text style={{ color: stageColor, fontWeight: '800', fontSize: 11 }}>{stage}</Text>
          </View>
          <MaterialCommunityIcons name="truck-delivery-outline" size={16} color={colors.textMuted} />
          <Text style={[s.sub, { color: colors.textMuted, flex: 1 }]} numberOfLines={1}>
            {courier}
          </Text>
        </View>
        <InvoiceActions
          show="menu"
          invoice={invoice}
          token={token}
          booked={booked}
          onView={onView}
          onEdit={onEdit}
          onBookOrTrack={onBookOrTrack}
          onServerPrint={onServerPrint}
          onDelete={onDelete}
          onFulfill={onFulfill}
        />
      </View>
    </Pressable>
  )
}

const s = StyleSheet.create({
  card: { borderRadius: 20, borderWidth: 1, padding: 14, gap: 12 },
  top: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  id: { fontSize: 15, fontWeight: '800' },
  sub: { fontSize: 12, marginTop: 1 },
  pill: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 10, paddingVertical: 4, borderRadius: 20 },
  dot: { width: 7, height: 7, borderRadius: 4 },
  mid: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  name: { fontSize: 17, fontWeight: '800' },
  amount: { fontSize: 20, fontWeight: '900' },
  bottom: { flexDirection: 'row', alignItems: 'center', gap: 10, borderTopWidth: 1, paddingTop: 10 },
  stage: { paddingHorizontal: 8, paddingVertical: 3, borderRadius: 10 },
  meta: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 6 },
})
