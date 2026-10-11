import React, { useEffect, useMemo, useRef, useState } from 'react'
import { StyleSheet, Text, View } from 'react-native'

import { apiRequest } from '../api'
import { AppModal, Button, Card, Input, KeyValue, SectionTitle, SelectField } from '../components'
import { lineGross, money, num, ProductLines, SaleLine } from '../ProductLines'
import { ThemeColors, useTheme } from '../theme'
import { useToast } from '../Toast'
import type { Customer, Invoice, SelectOption } from '../types'

// A line-based sale from the phone. It goes through the same server code as the web sale form, so stock, promotions, tax,
// payments and ledgers all behave the same; the totals shown here come from the server's preview, not from guesses.

type Preview = {
  totals: { subtotal: string; discount_total: string; tax_total: string; delivery_charge: string; grand_total: string }
  applied: Array<{ promotion_id: number; name: string; amount: number }>
  coupons: Array<{ code: string; valid: boolean; reason: string | null }>
  free_delivery: boolean
}

const DELIVERY: SelectOption[] = [
  { value: '2', label: 'Delivery (courier)' },
  { value: '1', label: 'Pickup / walk-in' },
]
const METHODS: SelectOption[] = [
  { value: 'cash', label: 'Cash' },
  { value: 'bkash', label: 'bKash' },
  { value: 'nagad', label: 'Nagad' },
  { value: 'bank', label: 'Bank transfer' },
]

export function NewSaleModal({ token, visible, onClose, onCreated }: { token: string; visible: boolean; onClose: () => void; onCreated: (invoice: Invoice) => void }) {
  const toast = useToast()
  const { colors } = useTheme()
  const styles = createStyles(colors)

  const [customer, setCustomer] = useState<Customer | null>(null)
  const [customerOptions, setCustomerOptions] = useState<SelectOption[]>([])
  const [customerMap, setCustomerMap] = useState<Record<string, Customer>>({})
  const [customerLoading, setCustomerLoading] = useState(false)
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [address, setAddress] = useState('')
  const [delivery, setDelivery] = useState<SelectOption>(DELIVERY[0])
  const [lines, setLines] = useState<SaleLine[]>([])
  const [deliveryCharge, setDeliveryCharge] = useState('')
  const [orderDiscount, setOrderDiscount] = useState('')
  const [coupon, setCoupon] = useState('')
  const [payAmount, setPayAmount] = useState('')
  const [payMethod, setPayMethod] = useState<SelectOption>(METHODS[0])
  const [notes, setNotes] = useState('')
  const [preview, setPreview] = useState<Preview | null>(null)
  const [previewError, setPreviewError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const seq = useRef(0)

  const reset = () => {
    setCustomer(null); setName(''); setPhone(''); setAddress(''); setDelivery(DELIVERY[0]); setLines([]); setDeliveryCharge(''); setOrderDiscount('')
    setCoupon(''); setPayAmount(''); setPayMethod(METHODS[0]); setNotes(''); setPreview(null); setPreviewError(null)
  }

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

  const items = useMemo(() => lines.map((l) => ({
    product_variant_id: l.product_variant_id, qty: l.qty, unit_price: l.price !== l.base_price ? l.price : null,
    discount: num(l.discount) > 0 ? num(l.discount) : null, discount_type: 'fixed',
  })), [lines])

  const common = () => ({
    items, customer_id: customer?.id ?? null, delivery_charge: num(deliveryCharge) || null,
    order_discount: num(orderDiscount) || null, order_discount_type: 'fixed', coupons: coupon.trim() ? [coupon.trim().toUpperCase()] : [],
  })

  // Totals come from the server (promotions, coupons, tax); a short pause avoids a request per keystroke.
  useEffect(() => {
    if (!visible || !lines.length) { setPreview(null); setPreviewError(null); return }
    const mine = ++seq.current
    const t = setTimeout(async () => {
      try {
        const r = await apiRequest<Preview>('/sales/preview', { token, method: 'POST', body: common() })
        if (mine === seq.current) { setPreview(r); setPreviewError(null) }
      } catch (e) {
        if (mine === seq.current) { setPreview(null); setPreviewError(e instanceof Error ? e.message : 'Could not price the sale.') }
      }
    }, 350)
    return () => clearTimeout(t)
  }, [visible, JSON.stringify(items), customer?.id, deliveryCharge, orderDiscount, coupon])

  const grand = preview ? Number(preview.totals.grand_total) : lines.reduce((a, l) => a + lineGross(l), 0)
  const paid = num(payAmount)
  const due = Math.max(0, grand - paid)
  const couponState = preview?.coupons.find((c) => c.code === coupon.trim().toUpperCase())

  const submit = async () => {
    if (!lines.length) { toast.error('Add a product', 'Search above to add products.'); return }
    if (!name.trim() || !phone.trim() || !address.trim()) { toast.error('Customer details', 'Name, phone and address are needed.'); return }
    if (paid > grand + 0.005) { toast.error('Payment too high', 'The payment is more than the total.'); return }
    setSaving(true)
    try {
      const r = await apiRequest<{ data: Invoice }>('/invoices', {
        token, method: 'POST',
        body: { ...common(), name: name.trim(), phone: phone.trim(), address: address.trim(), delivery_type: Number(delivery.value), notes: notes.trim() || null, payments: paid > 0 ? [{ amount: paid, method: payMethod.value }] : [] },
      })
      toast.success('Sale created', `${r.data.invoice_id} • ${money(r.data.grand_total ?? r.data.total)}`)
      onCreated(r.data)
      reset()
      onClose()
    } catch (e) {
      toast.error('Could not create the sale', e instanceof Error ? e.message : 'Check the details and try again.')
    } finally {
      setSaving(false)
    }
  }

  return (
    <AppModal visible={visible} title="New sale" onClose={() => { onClose() }}>
      <Card>
        <SectionTitle title="Customer" />
        <SelectField label="Find a customer" placeholder="Search by name or phone…" value={customer ? { value: String(customer.id), label: customer.name, subtitle: customer.phone } : null}
          options={customerOptions} loading={customerLoading} remote onQueryChange={searchCustomers} onOpen={() => searchCustomers('')} onSelect={pick} />
        <Input label="Name" value={name} onChangeText={setName} />
        <Input label="Phone" value={phone} onChangeText={setPhone} keyboardType="phone-pad" />
        <Input label="Address" value={address} onChangeText={setAddress} />
        <SelectField label="Delivery" value={delivery} options={DELIVERY} onSelect={setDelivery} />
      </Card>

      <Card>
        <SectionTitle title="Products" />
        <ProductLines token={token} lines={lines} onChange={setLines} />
      </Card>

      <Card>
        <SectionTitle title="Totals" />
        <Input label="Delivery charge (Tk)" value={deliveryCharge} onChangeText={setDeliveryCharge} keyboardType="numeric" />
        <Input label="Order discount (Tk)" value={orderDiscount} onChangeText={setOrderDiscount} keyboardType="numeric" />
        <Input label="Coupon code (optional)" value={coupon} onChangeText={setCoupon} />
        {couponState && !couponState.valid ? <Text style={styles.warn}>Coupon: {(couponState.reason ?? 'not valid').replace(/_/g, ' ')}</Text> : null}
        {previewError ? <Text style={styles.warn}>{previewError}</Text> : null}
        {preview ? (
          <>
            <KeyValue label="Subtotal" value={money(Number(preview.totals.subtotal))} />
            <KeyValue label="Discounts" value={`-${money(Number(preview.totals.discount_total))}`} />
            <KeyValue label="Tax" value={money(Number(preview.totals.tax_total))} />
            <KeyValue label="Delivery" value={preview.free_delivery ? 'Free' : money(Number(preview.totals.delivery_charge))} />
            {preview.applied.map((a) => <Text key={a.promotion_id} style={styles.good}>{a.name}: -{money(a.amount)}</Text>)}
          </>
        ) : null}
        <View style={styles.grand}><Text style={styles.grandLabel}>Total</Text><Text style={styles.grandValue}>{money(grand)}</Text></View>
      </Card>

      <Card>
        <SectionTitle title="Payment" />
        <Input label="Amount received now (Tk)" value={payAmount} onChangeText={setPayAmount} keyboardType="numeric" />
        <SelectField label="Paid by" value={payMethod} options={METHODS} onSelect={setPayMethod} />
        <Button label="Paid in full" variant="secondary" onPress={() => setPayAmount(grand.toFixed(2))} />
        <KeyValue label={delivery.value === '2' ? 'Balance (cash on delivery)' : 'Balance due'} value={money(due)} />
        <Input label="Notes (optional)" value={notes} onChangeText={setNotes} multiline />
        <Button label={saving ? 'Creating…' : 'Create sale'} onPress={submit} disabled={saving || !lines.length} />
      </Card>
    </AppModal>
  )
}

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
    warn: { color: colors.danger, fontSize: 13, fontWeight: '600' },
    good: { color: colors.success, fontSize: 13 },
    grand: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', paddingTop: 8, borderTopWidth: 1, borderTopColor: colors.border },
    grandLabel: { color: colors.textStrong, fontSize: 16, fontWeight: '700' },
    grandValue: { color: colors.textStrong, fontSize: 22, fontWeight: '800' },
  })
