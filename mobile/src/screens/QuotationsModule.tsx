import * as Linking from 'expo-linking'
import { WithThumb } from '../ProductThumb'
import React, { useCallback, useEffect, useState } from 'react'
import { Pressable, StyleSheet, Text, View } from 'react-native'

import { apiRequest } from '../api'
import { AppModal, Button, Card, EmptyState, Input, KeyValue, LoadingCard, Screen, SectionTitle, SelectField } from '../components'
import { lineGross, money, num, ProductLines, SaleLine } from '../ProductLines'
import { ThemeColors, useTheme } from '../theme'
import { useToast } from '../Toast'
import type { Customer, Invoice, SelectOption } from '../types'

// Sale quotations: the successor of Order Notes. Write the offer, send it to the customer, convert it to a sale when accepted.

type Quote = { id: number; number: string; status: string; name: string; phone: string; grand_total: number; valid_until: string | null; items_count: number; converted_invoice_id: number | null }
type QuoteDetail = Quote & { address: string; notes: string | null; subtotal: number; discount_total: number; tax_total: number; delivery_charge: number; items: Array<{ name: string; sku: string | null; qty: number; unit_price: number; discount: number; line_total: number }> }

const STATUSES = ['draft', 'sent', 'accepted', 'rejected', 'expired', 'converted']
const LABEL: Record<string, string> = { draft: 'Draft', sent: 'Sent', accepted: 'Accepted', rejected: 'Rejected', expired: 'Expired', converted: 'Converted' }
const ACTION: Record<string, string> = { sent: 'Mark as sent', accepted: 'Customer accepted', rejected: 'Customer declined', expired: 'Mark expired' }

export function QuotationsModule({ token, onOpenInvoice }: { token: string; onOpenInvoice?: (invoice: Invoice) => void }) {
  const toast = useToast()
  const { colors } = useTheme()
  const styles = createStyles(colors)

  const [loading, setLoading] = useState(true)
  const [items, setItems] = useState<Quote[]>([])
  const [status, setStatus] = useState<string>('')
  const [query, setQuery] = useState('')
  const [detail, setDetail] = useState<{ q: QuoteDetail; transitions: string[]; can_convert: boolean; share_text: string; whatsapp_url: string | null } | null>(null)
  const [busy, setBusy] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const r = await apiRequest<{ data: Quote[] }>(`/sale-quotations?q=${encodeURIComponent(query)}${status ? `&status=${status}` : ''}`, { token })
      setItems(r.data)
    } catch (e) {
      toast.error('Could not load quotations', e instanceof Error ? e.message : 'Try again.')
    } finally {
      setLoading(false)
    }
  }, [token, query, status])

  useEffect(() => { load() }, [status])

  const open = async (id: number) => {
    try {
      const r = await apiRequest<{ data: QuoteDetail; transitions: string[]; can_convert: boolean; share_text: string; whatsapp_url: string | null }>(`/sale-quotations/${id}`, { token })
      setDetail({ q: r.data, transitions: r.transitions, can_convert: r.can_convert, share_text: r.share_text, whatsapp_url: r.whatsapp_url })
    } catch (e) {
      toast.error('Could not open it', e instanceof Error ? e.message : 'Try again.')
    }
  }

  const move = async (to: string) => {
    if (!detail) return
    setBusy(true)
    try {
      await apiRequest(`/sale-quotations/${detail.q.id}/status`, { token, method: 'POST', body: { status: to } })
      await open(detail.q.id)
      load()
    } catch (e) {
      toast.error('Could not change the status', e instanceof Error ? e.message : 'Try again.')
    } finally {
      setBusy(false)
    }
  }

  const convert = async () => {
    if (!detail) return
    setBusy(true)
    try {
      const r = await apiRequest<{ data: Invoice }>(`/sale-quotations/${detail.q.id}/convert`, { token, method: 'POST' })
      toast.success('Converted to a sale', `${r.data.invoice_id} • ${money(r.data.grand_total ?? r.data.total)}`)
      setDetail(null)
      load()
      onOpenInvoice?.(r.data)
    } catch (e) {
      toast.error('Could not convert', e instanceof Error ? e.message : 'Check the lines and stock, then try again.')
    } finally {
      setBusy(false)
    }
  }

  const share = () => {
    if (!detail) return
    const url = detail.whatsapp_url ?? `https://wa.me/?text=${encodeURIComponent(detail.share_text)}`
    Linking.openURL(url).catch(() => toast.error('Could not open WhatsApp', 'Copy the quotation text instead.'))
  }

  // ---- new quotation ----
  const [createOpen, setCreateOpen] = useState(false)
  const [customer, setCustomer] = useState<Customer | null>(null)
  const [customerOptions, setCustomerOptions] = useState<SelectOption[]>([])
  const [customerMap, setCustomerMap] = useState<Record<string, Customer>>({})
  const [customerLoading, setCustomerLoading] = useState(false)
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [address, setAddress] = useState('')
  const [lines, setLines] = useState<SaleLine[]>([])
  const [delivery, setDelivery] = useState('')
  const [notes, setNotes] = useState('')
  const [saving, setSaving] = useState(false)
  const total = lines.reduce((a, l) => a + lineGross(l), 0) + num(delivery)

  const reset = () => { setCustomer(null); setName(''); setPhone(''); setAddress(''); setLines([]); setDelivery(''); setNotes('') }
  const searchCustomers = async (q: string) => {
    setCustomerLoading(true)
    try {
      const r = await apiRequest<{ data: Customer[] }>(`/customers?q=${encodeURIComponent(q)}`, { token })
      setCustomerOptions(r.data.map((c) => ({ value: String(c.id), label: c.name, subtitle: c.phone })))
      setCustomerMap(Object.fromEntries(r.data.map((c) => [String(c.id), c])))
    } finally {
      setCustomerLoading(false)
    }
  }
  const pick = (o: SelectOption) => {
    const c = customerMap[o.value]
    setCustomer(c ?? null)
    if (c) { setName(c.name); setPhone(c.phone); setAddress(c.addresses[0]?.address ?? address) }
  }

  const create = async () => {
    if (!lines.length) { toast.error('Add a product', 'A quotation needs at least one line.'); return }
    if (!name.trim() || !phone.trim() || !address.trim()) { toast.error('Customer details', 'Name, phone and address are needed.'); return }
    setSaving(true)
    try {
      const r = await apiRequest<{ data: Quote }>('/sale-quotations', {
        token, method: 'POST',
        body: {
          customer_id: customer?.id ?? null, name: name.trim(), phone: phone.trim(), address: address.trim(), notes: notes.trim() || null, delivery_charge: num(delivery) || null,
          items: lines.map((l) => ({ product_variant_id: l.product_variant_id, name: l.name, sku: l.sku, qty: l.qty, unit_price: l.price, discount: num(l.discount) || null, discount_type: 'fixed' })),
        },
      })
      toast.success('Quotation created', `${r.data.number} • ${money(r.data.grand_total)}`)
      setCreateOpen(false)
      reset()
      load()
    } catch (e) {
      toast.error('Could not create it', e instanceof Error ? e.message : 'Check the details and try again.')
    } finally {
      setSaving(false)
    }
  }

  return (
    <Screen title="Quotations" subtitle="Offers you send to customers. Convert one to a sale when it is accepted." right={<Button label="New" onPress={() => { reset(); setCreateOpen(true) }} />}>
      <Card>
        <Input label="Search" value={query} onChangeText={setQuery} placeholder="Number, name or phone" />
        <Button label="Search" variant="secondary" onPress={load} />
        <View style={styles.chips}>
          {['', 'all', ...STATUSES].map((s) => (
            <Pressable key={s || 'all'} onPress={() => setStatus(s)} style={[styles.chip, status === s && styles.chipOn]} accessibilityRole="button" accessibilityState={{ selected: status === s }}>
              <Text style={[styles.chipText, status === s && styles.chipTextOn]}>{s === '' ? 'Open' : s === 'all' ? 'All' : LABEL[s]}</Text>
            </Pressable>
          ))}
        </View>
      </Card>

      {loading ? <LoadingCard /> : items.length ? items.map((q) => (
        <Card key={q.id}>
          <View style={styles.rowBetween}>
            <Text style={styles.title}>{q.number}</Text>
            <View style={styles.badge}><Text style={styles.badgeText}>{LABEL[q.status] ?? q.status}</Text></View>
          </View>
          <Text style={styles.muted}>{q.name} • {q.phone}</Text>
          <KeyValue label="Total" value={money(q.grand_total)} />
          <KeyValue label="Lines" value={String(q.items_count)} />
          <Button label="Open" variant="secondary" onPress={() => open(q.id)} />
        </Card>
      )) : <EmptyState title="No quotations" subtitle="Tap New to write one." />}

      <AppModal visible={detail !== null} title={detail?.q.number ?? 'Quotation'} onClose={() => setDetail(null)}>
        {detail ? (
          <>
            <Card>
              <SectionTitle title="Quotation" />
              <KeyValue label="Status" value={LABEL[detail.q.status] ?? detail.q.status} />
              <KeyValue label="Customer" value={`${detail.q.name} • ${detail.q.phone}`} />
              <KeyValue label="Address" value={detail.q.address} />
              {detail.q.items.map((i, n) => <WithThumb key={n} sku={i.sku}><KeyValue label={`${i.qty} × ${i.name}`} value={money(i.line_total)} /></WithThumb>)}
              <KeyValue label="Delivery" value={money(detail.q.delivery_charge)} />
              <KeyValue label="Total" value={money(detail.q.grand_total)} />
              {detail.q.notes ? <Text style={styles.muted}>{detail.q.notes}</Text> : null}
            </Card>
            <Card>
              <SectionTitle title="Actions" />
              <Button label="Send on WhatsApp" onPress={share} />
              {detail.transitions.map((t) => <Button key={t} label={ACTION[t] ?? t} variant="secondary" disabled={busy} onPress={() => move(t)} />)}
              {detail.can_convert ? <Button label={busy ? 'Working…' : 'Convert to sale'} disabled={busy} onPress={convert} /> : null}
              {detail.q.converted_invoice_id ? <Text style={styles.muted}>Already converted to a sale.</Text> : null}
            </Card>
          </>
        ) : null}
      </AppModal>

      <AppModal visible={createOpen} title="New quotation" onClose={() => setCreateOpen(false)}>
        <Card>
          <SectionTitle title="Customer" />
          <SelectField label="Find a customer" placeholder="Search by name or phone…" value={customer ? { value: String(customer.id), label: customer.name, subtitle: customer.phone } : null}
            options={customerOptions} loading={customerLoading} remote onQueryChange={searchCustomers} onOpen={() => searchCustomers('')} onSelect={pick} />
          <Input label="Name" value={name} onChangeText={setName} />
          <Input label="Phone" value={phone} onChangeText={setPhone} keyboardType="phone-pad" />
          <Input label="Address" value={address} onChangeText={setAddress} />
        </Card>
        <Card>
          <SectionTitle title="Products" />
          <ProductLines token={token} lines={lines} onChange={setLines} />
        </Card>
        <Card>
          <Input label="Delivery charge (Tk)" value={delivery} onChangeText={setDelivery} keyboardType="numeric" />
          <Input label="Notes (optional)" value={notes} onChangeText={setNotes} multiline />
          <KeyValue label="Total (before tax and promotions)" value={money(total)} />
          <Button label={saving ? 'Saving…' : 'Create quotation'} onPress={create} disabled={saving || !lines.length} />
        </Card>
      </AppModal>
    </Screen>
  )
}

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
    rowBetween: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
    title: { color: colors.textStrong, fontSize: 16, fontWeight: '700' },
    muted: { color: colors.textMuted, fontSize: 13 },
    chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 4 },
    chip: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 999, borderWidth: 1, borderColor: colors.border },
    chipOn: { backgroundColor: colors.brand, borderColor: colors.brand },
    chipText: { color: colors.text, fontSize: 13, fontWeight: '600' },
    chipTextOn: { color: colors.onBrand },
    badge: { paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.bgElevated },
    badgeText: { color: colors.text, fontSize: 12, fontWeight: '600' },
  })
