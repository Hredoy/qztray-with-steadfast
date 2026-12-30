import React, { useCallback, useEffect, useMemo, useState } from 'react'
import { WithThumb, ProductThumb } from '../ProductThumb'
import { Pressable, StyleSheet, Text, View } from 'react-native'

import { apiRequest } from '../api'
import { AppModal, Button, Card, EmptyState, Input, KeyValue, LoadingCard, Screen, SectionTitle, SelectField, StatGrid } from '../components'
import { ThemeColors, useTheme } from '../theme'
import { useToast } from '../Toast'
import type { Customer, Invoice, SelectOption } from '../types'

// Pre-orders on the phone: see what is waiting (and for what), take a deposit, and write a new pre-order.
// The rules (stock, deposits, minimum deposit, allocation) all live on the server; this screen only talks to it.

type Summary = { deposits_held: number; open_preorders: number; awaiting_purchase: number; awaiting_arrival: number; ready_to_ship: number; oldest_days: number | null }
type Lookup = { variant_id: number; name: string; variant_name?: string | null; sku?: string | null; price: number; available: number }
type CartLine = { key: string; product_variant_id?: number; new_product?: { name: string; price: number; expected_cost: number | null }; name: string; price: number; qty: number }

const STATUS: Record<string, string> = {
  pre_ordered: 'Pre-ordered',
  in_procurement: 'In procurement',
  partially_arrived: 'Partly arrived',
  ready: 'Ready to ship',
  fulfilling: 'Fulfilling',
  shipped: 'Shipped',
  delivered: 'Delivered',
  cancelled: 'Cancelled',
}

const METHODS: SelectOption[] = [
  { value: 'cash', label: 'Cash' },
  { value: 'bkash', label: 'bKash' },
  { value: 'nagad', label: 'Nagad' },
  { value: 'bank', label: 'Bank transfer' },
]

const money = (v: number | undefined | null) => `${(v ?? 0).toFixed(2)} Tk`
const num = (v: string) => (v.trim() === '' || Number.isNaN(Number(v)) ? 0 : Number(v))

export function PreordersModule({ token }: { token: string }) {
  const toast = useToast()
  const { colors } = useTheme()
  const styles = createStyles(colors)

  const [loading, setLoading] = useState(true)
  const [enabled, setEnabled] = useState(true)
  const [minPercent, setMinPercent] = useState(0)
  const [summary, setSummary] = useState<Summary | null>(null)
  const [items, setItems] = useState<Invoice[]>([])

  const [detail, setDetail] = useState<Invoice | null>(null)
  const [detailLines, setDetailLines] = useState<Array<{ id: number; name: string; qty: number; line_total: number; product_variant_id?: number | null; sku?: string | null }>>([])
  const [depositAmount, setDepositAmount] = useState('')
  const [depositMethod, setDepositMethod] = useState<SelectOption>(METHODS[0])
  const [saving, setSaving] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    try {
      const r = await apiRequest<{ enabled: boolean; deposit_min_percent: number; summary: Summary; data: Invoice[] }>('/preorders', { token })
      setEnabled(r.enabled)
      setMinPercent(r.deposit_min_percent)
      setSummary(r.summary)
      setItems(r.data)
    } catch (e) {
      toast.error('Could not load pre-orders', e instanceof Error ? e.message : 'Try again.')
    } finally {
      setLoading(false)
    }
  }, [token])

  useEffect(() => {
    load()
  }, [load])

  const openDetail = async (invoice: Invoice) => {
    setDetail(invoice)
    setDetailLines([])
    setDepositAmount('')
    try {
      const r = await apiRequest<{ data: Invoice & { items?: Array<{ id: number; name: string; qty: number; line_total: number; product_variant_id?: number | null; sku?: string | null }> } }>(`/invoices/${invoice.id}`, { token })
      setDetailLines(r.data.items ?? [])
    } catch {
      // the summary above is still useful without the lines
    }
  }

  const addDeposit = async () => {
    if (!detail) return
    const amount = num(depositAmount)
    if (amount <= 0) {
      toast.error('Enter an amount', 'The deposit must be above zero.')
      return
    }
    setSaving(true)
    try {
      const r = await apiRequest<{ data: Invoice }>(`/preorders/${detail.id}/deposit`, { token, method: 'POST', body: { amount, method: depositMethod.value } })
      toast.success('Deposit recorded', `${money(amount)} added to ${detail.invoice_id}.`)
      setDetail(r.data)
      setDepositAmount('')
      load()
    } catch (e) {
      toast.error('Could not record the deposit', e instanceof Error ? e.message : 'Try again.')
    } finally {
      setSaving(false)
    }
  }

  // ---- new pre-order ------------------------------------------------------------------------------------------------
  const [createOpen, setCreateOpen] = useState(false)
  const [customer, setCustomer] = useState<Customer | null>(null)
  const [customerOptions, setCustomerOptions] = useState<SelectOption[]>([])
  const [customerMap, setCustomerMap] = useState<Record<string, Customer>>({})
  const [customerLoading, setCustomerLoading] = useState(false)
  const [search, setSearch] = useState('')
  const [results, setResults] = useState<Lookup[]>([])
  const [cart, setCart] = useState<CartLine[]>([])
  const [newName, setNewName] = useState('')
  const [newPrice, setNewPrice] = useState('')
  const [newCost, setNewCost] = useState('')
  const [deposit, setDeposit] = useState('')
  const [method, setMethod] = useState<SelectOption>(METHODS[0])

  const total = useMemo(() => cart.reduce((a, l) => a + l.price * l.qty, 0), [cart])
  const minDeposit = Math.round(((total * minPercent) / 100) * 100) / 100

  const resetCreate = () => {
    setCustomer(null)
    setSearch('')
    setResults([])
    setCart([])
    setNewName('')
    setNewPrice('')
    setNewCost('')
    setDeposit('')
    setMethod(METHODS[0])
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

  const findProducts = async (q: string) => {
    setSearch(q)
    if (q.trim().length < 2) {
      setResults([])
      return
    }
    try {
      setResults(await apiRequest<Lookup[]>(`/products/lookup?q=${encodeURIComponent(q.trim())}`, { token }))
    } catch {
      setResults([])
    }
  }

  const addVariant = (v: Lookup) => {
    setCart((old) => {
      const existing = old.find((l) => l.product_variant_id === v.variant_id)
      if (existing) return old.map((l) => (l === existing ? { ...l, qty: l.qty + 1 } : l))
      return [...old, { key: `v${v.variant_id}`, product_variant_id: v.variant_id, name: [v.name, v.variant_name].filter(Boolean).join(' '), price: v.price, qty: 1 }]
    })
    setSearch('')
    setResults([])
  }

  const addNewProduct = () => {
    const price = num(newPrice)
    if (!newName.trim() || price <= 0) {
      toast.error('New product', 'Give it a name and a price.')
      return
    }
    setCart((old) => [...old, {
      key: `n${Date.now()}`, name: newName.trim(), price, qty: 1,
      new_product: { name: newName.trim(), price, expected_cost: newCost.trim() === '' ? null : num(newCost) },
    }])
    setNewName('')
    setNewPrice('')
    setNewCost('')
  }

  const bump = (key: string, d: number) => setCart((old) => old.flatMap((l) => (l.key !== key ? [l] : l.qty + d < 1 ? [] : [{ ...l, qty: l.qty + d }])))

  const create = async () => {
    if (!customer) {
      toast.error('Pick a customer', 'A pre-order needs a customer to contact.')
      return
    }
    if (!cart.length) {
      toast.error('Add a product', 'Search for a product or add a new one.')
      return
    }
    const paid = num(deposit)
    if (paid + 0.005 < minDeposit) {
      toast.error('Deposit too low', `At least ${money(minDeposit)} (${minPercent}%) is needed.`)
      return
    }
    setSaving(true)
    try {
      const r = await apiRequest<{ data: Invoice }>('/invoices', {
        token, method: 'POST',
        body: {
          customer_id: customer.id, name: customer.name, phone: customer.phone, address: customer.addresses[0]?.address ?? 'N/A', delivery_type: 2, sale_type: 'preorder',
          items: cart.map((l) => (l.new_product
            ? { qty: l.qty, new_product: { name: l.new_product.name, price: l.new_product.price, expected_cost: l.new_product.expected_cost } }
            : { product_variant_id: l.product_variant_id, qty: l.qty })),
          payments: paid > 0 ? [{ amount: paid, method: method.value }] : [],
        },
      })
      toast.success('Pre-order created', `${r.data.invoice_id} for ${customer.name}.`)
      setCreateOpen(false)
      resetCreate()
      load()
    } catch (e) {
      toast.error('Could not create the pre-order', e instanceof Error ? e.message : 'Check the details and try again.')
    } finally {
      setSaving(false)
    }
  }

  const labelOf = (i: Invoice) => STATUS[i.fulfillment_status ?? ''] ?? i.fulfillment_status ?? '—'

  return (
    <Screen
      title="Pre-orders"
      subtitle="Deposits taken, goods on the way, and what is ready to hand over."
      right={enabled ? <Button label="New" onPress={() => { resetCreate(); setCreateOpen(true) }} /> : undefined}
    >
      {loading ? (
        <LoadingCard />
      ) : (
        <>
          {!enabled ? (
            <Card>
              <Text style={styles.notice}>Pre-orders are switched off. Ask an admin to enable them in the web app (Settings → Pre-order policy and the FEATURE_PREORDER_ENABLED flag).</Text>
            </Card>
          ) : null}

          {summary ? (
            <StatGrid
              stats={[
                { label: 'Deposits held', value: money(summary.deposits_held), tone: 'success' },
                { label: 'Open pre-orders', value: String(summary.open_preorders), tone: 'brand' },
                { label: 'Ready to ship', value: String(summary.ready_to_ship), tone: 'accent' },
                { label: 'Waiting to buy', value: String(summary.awaiting_purchase), tone: 'brand' },
              ]}
            />
          ) : null}

          {items.length ? (
            items.map((invoice) => (
              <Card key={invoice.id}>
                <View style={styles.rowBetween}>
                  <Text style={styles.title}>{invoice.invoice_id}</Text>
                  <View style={[styles.chip, invoice.fulfillment_status === 'ready' && styles.chipReady]}>
                    <Text style={[styles.chipText, invoice.fulfillment_status === 'ready' && styles.chipTextReady]}>{labelOf(invoice)}</Text>
                  </View>
                </View>
                <Text style={styles.muted}>{invoice.name} • {invoice.phone}</Text>
                <KeyValue label="Total" value={money(invoice.grand_total ?? invoice.total)} />
                <KeyValue label="Deposit paid" value={money(invoice.paid)} />
                <KeyValue label="Balance" value={money(invoice.due)} />
                <View style={styles.actions}>
                  <Button label="Details" variant="secondary" onPress={() => openDetail(invoice)} />
                  {(invoice.due ?? 0) > 0 ? <Button label="Add deposit" onPress={() => openDetail(invoice)} /> : null}
                </View>
              </Card>
            ))
          ) : (
            <EmptyState title="No open pre-orders" subtitle={enabled ? 'Tap New to take a pre-order with a deposit.' : 'Nothing to show.'} />
          )}
        </>
      )}

      <AppModal visible={detail !== null} title={detail?.invoice_id ?? 'Pre-order'} onClose={() => setDetail(null)}>
        {detail ? (
          <>
            <Card>
              <SectionTitle title="Order" />
              <KeyValue label="Customer" value={`${detail.name} • ${detail.phone}`} />
              <KeyValue label="Status" value={labelOf(detail)} />
              <KeyValue label="Total" value={money(detail.grand_total ?? detail.total)} />
              <KeyValue label="Deposit paid" value={money(detail.paid)} />
              <KeyValue label="Balance" value={money(detail.due)} />
              {detailLines.map((l) => (
                <WithThumb key={l.id} variant={l.product_variant_id} sku={l.sku}><KeyValue label={`${l.qty} × ${l.name}`} value={money(l.line_total)} /></WithThumb>
              ))}
            </Card>
            {(detail.due ?? 0) > 0 ? (
              <Card>
                <SectionTitle title="Add a deposit" />
                <Input label="Amount (Tk)" value={depositAmount} onChangeText={setDepositAmount} keyboardType="numeric" />
                <SelectField label="Paid by" value={method} options={METHODS} onSelect={setDepositMethod} />
                <Button label={saving ? 'Saving…' : 'Record deposit'} onPress={addDeposit} disabled={saving} />
              </Card>
            ) : null}
          </>
        ) : null}
      </AppModal>

      <AppModal visible={createOpen} title="New pre-order" onClose={() => { setCreateOpen(false); resetCreate() }}>
        <Card>
          <SectionTitle title="Customer" />
          <SelectField
            label="Customer"
            placeholder="Search by name or phone…"
            value={customer ? { value: String(customer.id), label: customer.name, subtitle: customer.phone } : null}
            options={customerOptions}
            loading={customerLoading}
            remote
            onQueryChange={searchCustomers}
            onOpen={() => searchCustomers('')}
            onSelect={(o) => setCustomer(customerMap[o.value] ?? null)}
          />
        </Card>

        <Card>
          <SectionTitle title="Products" />
          <Input label="Search a product" value={search} onChangeText={findProducts} placeholder="Name or SKU" />
          {results.map((v) => (
            <Pressable key={v.variant_id} style={styles.result} onPress={() => addVariant(v)}>
              <WithThumb variant={v.variant_id}>
                <Text style={styles.resultTitle}>{[v.name, v.variant_name].filter(Boolean).join(' ')}</Text>
                <Text style={styles.muted}>{v.sku} • {money(v.price)} • {v.available} in stock</Text>
              </WithThumb>
            </Pressable>
          ))}
          <Text style={[styles.muted, { marginTop: 8 }]}>Not in the catalogue yet? Add it as a new product:</Text>
          <Input label="New product name" value={newName} onChangeText={setNewName} />
          <Input label="Price (Tk)" value={newPrice} onChangeText={setNewPrice} keyboardType="numeric" />
          <Input label="Expected cost (Tk, optional)" value={newCost} onChangeText={setNewCost} keyboardType="numeric" />
          <Button label="Add new product" variant="secondary" onPress={addNewProduct} />
        </Card>

        <Card>
          <SectionTitle title="Cart" />
          {cart.length ? cart.map((l) => (
            <View key={l.key} style={styles.cartLine}>
              <ProductThumb variant={l.product_variant_id} />
              <View style={{ flex: 1 }}>
                <Text style={styles.resultTitle}>{l.name}{l.new_product ? '  (new)' : ''}</Text>
                <Text style={styles.muted}>{money(l.price)} each</Text>
              </View>
              <View style={styles.stepper}>
                <Pressable style={styles.stepButton} onPress={() => bump(l.key, -1)} accessibilityLabel="One less"><Text style={styles.stepText}>−</Text></Pressable>
                <Text style={styles.qty}>{l.qty}</Text>
                <Pressable style={styles.stepButton} onPress={() => bump(l.key, 1)} accessibilityLabel="One more"><Text style={styles.stepText}>+</Text></Pressable>
              </View>
            </View>
          )) : <EmptyState title="Nothing added" subtitle="Search above to add products." />}
          <KeyValue label="Total" value={money(total)} />
        </Card>

        <Card>
          <SectionTitle title="Deposit" />
          {minPercent > 0 ? <Text style={styles.muted}>Minimum {minPercent}% ({money(minDeposit)}) is required.</Text> : null}
          <Input label="Deposit (Tk)" value={deposit} onChangeText={setDeposit} keyboardType="numeric" />
          <SelectField label="Paid by" value={method} options={METHODS} onSelect={setMethod} />
          <KeyValue label="Balance after deposit" value={money(Math.max(0, total - num(deposit)))} />
          <Button label={saving ? 'Saving…' : 'Create pre-order'} onPress={create} disabled={saving} />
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
    notice: { color: colors.text, fontSize: 14, lineHeight: 20 },
    actions: { flexDirection: 'row', gap: 8, marginTop: 8, flexWrap: 'wrap' },
    chip: { paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.bgElevated },
    chipReady: { backgroundColor: colors.success, borderColor: colors.success },
    chipText: { color: colors.text, fontSize: 12, fontWeight: '600' },
    chipTextReady: { color: colors.onBrand },
    result: { paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: colors.border },
    resultTitle: { color: colors.textStrong, fontSize: 15, fontWeight: '600' },
    cartLine: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: colors.border },
    stepper: { flexDirection: 'row', alignItems: 'center', gap: 4 },
    stepButton: { width: 44, height: 44, borderRadius: 10, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
    stepText: { color: colors.textStrong, fontSize: 20, fontWeight: '700' },
    qty: { minWidth: 28, textAlign: 'center', color: colors.textStrong, fontSize: 16, fontWeight: '700' },
  })
