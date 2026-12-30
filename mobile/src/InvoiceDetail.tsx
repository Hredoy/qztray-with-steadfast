import { MaterialCommunityIcons } from '@expo/vector-icons'
import { ProductThumb } from './ProductThumb'
import * as Linking from 'expo-linking'
import React from 'react'
import { Modal, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native'

import { FulfillAction, fulfillmentState, fulfillSteps, isPickup, nextAction, stepIndex } from './fulfillment'
import { InvoiceActions } from './InvoiceActions'
import { AppModal } from './components'
import { PaymentPanel } from './PaymentPanel'
import { ThemeColors, useTheme } from './theme'
import type { Invoice } from './types'

type IconName = React.ComponentProps<typeof MaterialCommunityIcons>['name']

const money = (n: number | undefined) => `৳${(n ?? 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`

function courierLabel(i: Invoice) {
  if (i.courier === 'steadfast' || i.stead_fast_id) return 'Steadfast'
  if (i.courier === 'pathao' || i.pathao_consignment_id) return 'Pathao'
  if (i.courier === 'carrybee' || i.carrybee_consignment_id) return 'Carrybee'
  return 'Not booked'
}

function Section({ icon, title, colors, children }: { icon: IconName; title: string; colors: ThemeColors; children: React.ReactNode }) {
  return (
    <View style={[s.card, { backgroundColor: colors.bgElevated, borderColor: colors.border }]}>
      <View style={s.cardHead}>
        <MaterialCommunityIcons name={icon} size={18} color={colors.brand} />
        <Text style={[s.cardTitle, { color: colors.textStrong }]}>{title}</Text>
      </View>
      {children}
    </View>
  )
}

function Row({ label, value, colors, bold }: { label: string; value: string; colors: ThemeColors; bold?: boolean }) {
  return (
    <View style={s.row}>
      <Text style={[s.rowLabel, { color: colors.textMuted }]}>{label}</Text>
      <Text style={[s.rowValue, { color: colors.textStrong, fontWeight: bold ? '800' : '600' }]}>{value}</Text>
    </View>
  )
}

type Props = {
  invoice: Invoice | null
  token: string
  visible: boolean
  booked: boolean
  onClose: () => void
  onEdit: () => void
  onBookOrTrack: () => void
  onServerPrint: () => void
  onDelete: () => void
  onFulfill: (action: FulfillAction) => void
  onPaid: () => void
}

export function InvoiceDetail({ invoice, token, visible, booked, onClose, onEdit, onBookOrTrack, onServerPrint, onDelete, onFulfill, onPaid }: Props) {
  const [paymentsOpen, setPaymentsOpen] = React.useState(false)
  const { colors } = useTheme()
  const { height } = useWindowDimensions()
  const actionProps = { token, booked, onEdit, onBookOrTrack, onServerPrint, onDelete, onFulfill }
  const fState = invoice ? fulfillmentState(invoice) : 'confirmed'
  const pickup = invoice ? isPickup(invoice) : false
  const steps = fulfillSteps(pickup)
  const step = stepIndex(fState, pickup)
  const next = nextAction(fState, pickup)
  const ended = fState === 'returned' || fState === 'cancelled'

  const total = invoice ? invoice.grand_total || invoice.total : 0
  const paid = invoice?.paid ?? 0
  const due = invoice?.due ?? Math.max(0, total - paid)
  const state = due <= 0.004 && total > 0 ? 'Paid' : paid > 0 ? 'Partial' : 'Unpaid'
  const stateColor = state === 'Paid' ? colors.success : state === 'Partial' ? colors.accent : colors.danger

  return (
    <Modal visible={visible} animationType="slide" presentationStyle="fullScreen" statusBarTranslucent onRequestClose={onClose}>
      <View style={[s.shell, { backgroundColor: colors.bg, height }]}>
        <View style={[s.header, { backgroundColor: colors.bgElevated, borderBottomColor: colors.border }]}>
          <Pressable onPress={onClose} hitSlop={12} style={[s.back, { backgroundColor: colors.bgMuted }]}>
            <MaterialCommunityIcons name="arrow-left" size={22} color={colors.textStrong} />
          </Pressable>
          <View style={{ flex: 1 }}>
            <Text style={[s.hTitle, { color: colors.textStrong }]} numberOfLines={1}>
              {invoice?.invoice_id ?? 'Invoice'}
            </Text>
            {invoice?.created_at ? <Text style={[s.hSub, { color: colors.textMuted }]}>{new Date(invoice.created_at).toLocaleDateString()}</Text> : null}
          </View>
        </View>

        {invoice ? (
          <>
            <ScrollView style={s.scroll} contentContainerStyle={s.content} showsVerticalScrollIndicator={false} nestedScrollEnabled keyboardShouldPersistTaps="handled" overScrollMode="always" scrollEnabled>
              <View style={[s.hero, { backgroundColor: colors.brand }]}>
                <View style={s.heroTop}>
                  <Text style={[s.heroLabel, { color: colors.onBrand }]}>TOTAL AMOUNT</Text>
                  <View style={[s.pill, { backgroundColor: '#ffffff' }]}>
                    <View style={[s.dot, { backgroundColor: stateColor }]} />
                    <Text style={{ color: '#12161f', fontWeight: '800', fontSize: 12 }}>{state}</Text>
                  </View>
                </View>
                <Text style={[s.heroAmount, { color: colors.onBrand }]}>{money(total)}</Text>
                <View style={s.heroStats}>
                  <View style={s.heroStat}>
                    <Text style={[s.heroStatLabel, { color: colors.onBrand }]}>Paid</Text>
                    <Text style={[s.heroStatValue, { color: colors.onBrand }]}>{money(paid)}</Text>
                  </View>
                  <View style={[s.heroDivider, { backgroundColor: colors.onBrand }]} />
                  <View style={s.heroStat}>
                    <Text style={[s.heroStatLabel, { color: colors.onBrand }]}>Due</Text>
                    <Text style={[s.heroStatValue, { color: colors.onBrand }]}>{money(due)}</Text>
                  </View>
                </View>
              </View>

              <Pressable onPress={() => setPaymentsOpen(true)} style={({ pressed }) => [s.next, { backgroundColor: colors.brand, opacity: pressed ? 0.85 : 1 }]}>
                <MaterialCommunityIcons name="cash-multiple" size={20} color={colors.onBrand} />
                <Text style={[s.nextLabel, { color: colors.onBrand }]}>Payments</Text>
              </Pressable>

              <Section icon="progress-check" title="Fulfillment" colors={colors}>
                {ended ? (
                  <Text style={{ color: colors.danger, fontWeight: '800', fontSize: 15 }}>{fState === 'returned' ? 'Returned' : 'Cancelled'}</Text>
                ) : (
                  <View style={s.steps}>
                    {steps.map((st, idx) => {
                      const done = idx <= step
                      return (
                        <View key={st.key} style={s.step}>
                          <View style={s.stepLine}>
                            <View style={[s.stepBar, { backgroundColor: idx === 0 ? 'transparent' : idx <= step ? colors.success : colors.border }]} />
                            <View style={[s.stepDot, { backgroundColor: done ? colors.success : colors.bgMuted, borderColor: done ? colors.success : colors.border }]}>
                              {done ? <MaterialCommunityIcons name="check" size={14} color="#ffffff" /> : null}
                            </View>
                            <View style={[s.stepBar, { backgroundColor: idx === steps.length - 1 ? 'transparent' : idx < step ? colors.success : colors.border }]} />
                          </View>
                          <Text style={[s.stepLabel, { color: done ? colors.textStrong : colors.textMuted }]}>{st.label}</Text>
                        </View>
                      )
                    })}
                  </View>
                )}
                {next ? (
                  <Pressable onPress={() => onFulfill(next.action)} style={({ pressed }) => [s.next, { backgroundColor: colors.success, opacity: pressed ? 0.85 : 1 }]}>
                    <MaterialCommunityIcons name={next.icon as IconName} size={20} color="#ffffff" />
                    <Text style={s.nextLabel}>{next.label}</Text>
                  </Pressable>
                ) : null}
              </Section>

              <Section icon="account-outline" title="Customer" colors={colors}>
                <Text style={[s.name, { color: colors.textStrong }]}>{invoice.name}</Text>
                <Text style={[s.addr, { color: colors.textMuted }]}>{invoice.address}</Text>
                <View style={s.contactRow}>
                  <Pressable onPress={() => Linking.openURL(`tel:${invoice.phone}`)} style={[s.contactBtn, { backgroundColor: colors.bgMuted, borderColor: colors.border }]}>
                    <MaterialCommunityIcons name="phone-outline" size={18} color={colors.brand} />
                    <Text style={[s.contactLabel, { color: colors.text }]}>{invoice.phone}</Text>
                  </Pressable>
                </View>
              </Section>

              <Section icon="shopping-outline" title={`Items${invoice.items?.length ? ` (${invoice.items.length})` : ''}`} colors={colors}>
                {invoice.items?.length ? (
                  invoice.items.map((it, idx) => (
                    <View key={it.id} style={[s.item, idx > 0 && { borderTopWidth: 1, borderTopColor: colors.border }]}>
                      <View style={[s.qty, { backgroundColor: colors.bgMuted }]}>
                        <Text style={{ color: colors.brand, fontWeight: '800' }}>{it.qty}×</Text>
                      </View>
                      <ProductThumb variant={it.product_variant_id} sku={it.sku} />
                      <View style={{ flex: 1 }}>
                        <Text style={[s.itemName, { color: colors.textStrong }]}>{it.name}</Text>
                        <Text style={[s.itemSub, { color: colors.textMuted }]}>
                          {money(it.unit_price)}
                          {it.discount > 0 ? `  •  −${money(it.discount)}` : ''}
                          {it.sku ? `  •  ${it.sku}` : ''}
                        </Text>
                      </View>
                      <Text style={[s.itemTotal, { color: colors.textStrong }]}>{money(it.line_total)}</Text>
                    </View>
                  ))
                ) : (
                  <Text style={{ color: colors.textMuted }}>{invoice.instruction || 'No line items.'}</Text>
                )}
              </Section>

              <Section icon="truck-delivery-outline" title="Delivery" colors={colors}>
                <Row colors={colors} label="Courier" value={courierLabel(invoice)} />
                <Row colors={colors} label="Tracking ID" value={invoice.stead_fast_id || invoice.pathao_consignment_id || invoice.carrybee_consignment_id || '—'} />
                <Row colors={colors} label="Status" value={invoice.delivery_status ?? 'Pending'} bold />
                <Row colors={colors} label="Type" value={pickup ? 'Pickup' : 'Delivery'} />
                <Row colors={colors} label="Weight" value={invoice.wgt ? `${invoice.wgt} kg` : '—'} />
                {invoice.delivery_status_checked_at ? (
                  <Text style={[s.itemSub, { color: colors.textMuted }]}>Checked {new Date(invoice.delivery_status_checked_at).toLocaleString()}</Text>
                ) : null}
              </Section>

              {invoice.notes ? (
                <Section icon="note-text-outline" title="Notes" colors={colors}>
                  <Text style={{ color: colors.text, lineHeight: 20 }}>{invoice.notes}</Text>
                </Section>
              ) : null}

              <InvoiceActions show="hero" invoice={invoice} {...actionProps} />
              <InvoiceActions show="tiles" invoice={invoice} {...actionProps} />
            </ScrollView>
          </>
        ) : null}
      </View>
      {invoice ? (
        <AppModal visible={paymentsOpen} title={`Payments · ${invoice.invoice_id}`} onClose={() => setPaymentsOpen(false)}>
          <PaymentPanel token={token} invoiceId={invoice.id} onChanged={onPaid} />
        </AppModal>
      ) : null}
    </Modal>
  )
}

const s = StyleSheet.create({
  shell: { flex: 1 },
  scroll: { flex: 1, minHeight: 0 },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 16, paddingTop: 52, paddingBottom: 12, borderBottomWidth: 1 },
  back: { width: 40, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  hTitle: { fontSize: 20, fontWeight: '800' },
  hSub: { fontSize: 12, marginTop: 1 },
  content: { padding: 16, gap: 14, paddingBottom: 160 },
  hero: { borderRadius: 26, padding: 20, gap: 10 },
  heroTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  heroLabel: { fontSize: 11, fontWeight: '700', letterSpacing: 1.5, opacity: 0.8 },
  heroAmount: { fontSize: 38, fontWeight: '900' },
  pill: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 12, paddingVertical: 5, borderRadius: 20 },
  dot: { width: 8, height: 8, borderRadius: 4 },
  heroStats: { flexDirection: 'row', alignItems: 'center', marginTop: 4 },
  heroStat: { flex: 1, gap: 2 },
  heroStatLabel: { fontSize: 12, opacity: 0.75 },
  heroStatValue: { fontSize: 16, fontWeight: '800' },
  heroDivider: { width: 1, height: 30, opacity: 0.3, marginHorizontal: 14 },
  card: { borderRadius: 22, borderWidth: 1, padding: 16, gap: 10 },
  cardHead: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  cardTitle: { fontSize: 15, fontWeight: '800' },
  name: { fontSize: 18, fontWeight: '800' },
  addr: { fontSize: 14, lineHeight: 20 },
  contactRow: { flexDirection: 'row', marginTop: 2 },
  contactBtn: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderRadius: 14, paddingHorizontal: 14, paddingVertical: 10 },
  contactLabel: { fontWeight: '700' },
  item: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 10 },
  qty: { minWidth: 40, height: 36, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  itemName: { fontSize: 15, fontWeight: '700' },
  itemSub: { fontSize: 12, marginTop: 2 },
  itemTotal: { fontSize: 15, fontWeight: '800' },
  row: { flexDirection: 'row', justifyContent: 'space-between', gap: 12 },
  rowLabel: { fontSize: 14 },
  rowValue: { fontSize: 14, flexShrink: 1, textAlign: 'right' },
  steps: { flexDirection: 'row' },
  step: { flex: 1, alignItems: 'center', gap: 6 },
  stepLine: { flexDirection: 'row', alignItems: 'center', alignSelf: 'stretch' },
  stepBar: { flex: 1, height: 3 },
  stepDot: { width: 24, height: 24, borderRadius: 12, borderWidth: 2, alignItems: 'center', justifyContent: 'center' },
  stepLabel: { fontSize: 11, fontWeight: '700' },
  next: { minHeight: 50, borderRadius: 16, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, marginTop: 4 },
  nextLabel: { color: '#ffffff', fontWeight: '800', fontSize: 15 },
})
