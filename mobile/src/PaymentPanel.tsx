import React, { useCallback, useEffect, useState } from 'react'
import { Alert, StyleSheet, Text, View } from 'react-native'

import { apiRequest } from './api'
import { AppModal, Button, Card, Input, KeyValue, LoadingCard, SectionTitle, SelectField } from './components'
import { useTheme } from './theme'
import { useToast } from './Toast'
import type { SelectOption } from './types'

// Money on the phone: collect dues, take an advance, use it, correct or remove an entry.
// Every rule lives on the server; this only shows what it returns.

type Payment = { id: number; type: string; amount: number; method: string | null; cash_account_id: number | null; date: string | null; invoice_number: string | null; customer: string | null; can_edit: boolean; can_delete: boolean }
type State = { payments: Payment[]; dues: { id: number; invoice_id: string; due: number }[]; advance: number; customer_id: number | null; cash_accounts: { id: number; name: string }[] }

const METHODS: SelectOption[] = [
  { value: 'cash', label: 'Cash' },
  { value: 'bkash', label: 'bKash' },
  { value: 'nagad', label: 'Nagad' },
  { value: 'bank', label: 'Bank transfer' },
]

const money = (v: number) => `${v.toFixed(2)} Tk`

export function PaymentPanel({ token, customerId, invoiceId, onChanged }: { token: string; customerId?: number; invoiceId?: number; onChanged?: () => void }) {
  const toast = useToast()
  const { colors } = useTheme()
  const [state, setState] = useState<State | null>(null)
  const [busy, setBusy] = useState(false)
  const [amount, setAmount] = useState('')
  const [method, setMethod] = useState(METHODS[0])
  const [account, setAccount] = useState<SelectOption | null>(null)
  const [editing, setEditing] = useState<Payment | null>(null)
  const [editAmount, setEditAmount] = useState('')
  const [editMethod, setEditMethod] = useState(METHODS[0])
  const [editAccount, setEditAccount] = useState<SelectOption | null>(null)

  const query = invoiceId ? `?invoice_id=${invoiceId}` : customerId ? `?customer_id=${customerId}` : ''
  const load = useCallback(async () => {
    try {
      const r = await apiRequest<State>(`/payments${query}`, { token })
      setState(r)
      setAccount((old) => old ?? (r.cash_accounts[0] ? { value: String(r.cash_accounts[0].id), label: r.cash_accounts[0].name } : null))
    } catch (e) {
      toast.error('Could not load payments', e instanceof Error ? e.message : 'Try again.')
    }
  }, [token, query])

  useEffect(() => {
    setState(null)
    setAmount('')
    load()
  }, [load])

  const send = async (path: string, verb: 'POST' | 'PUT' | 'DELETE', body?: unknown) => {
    setBusy(true)
    try {
      const r = await apiRequest<{ message: string }>(path, { token, method: verb, body })
      toast.success('Done', r.message)
      await load()
      onChanged?.()
      return true
    } catch (e) {
      toast.error('Not saved', e instanceof Error ? e.message : 'Try again.')
      return false
    } finally {
      setBusy(false)
    }
  }

  if (!state) return <LoadingCard />

  const accounts = state.cash_accounts.map((a) => ({ value: String(a.id), label: a.name }))
  const dueTotal = state.dues.reduce((sum, d) => sum + d.due, 0)
  // A customer can pay ahead (advance); a single invoice only up to its due.
  const canCollect = invoiceId ? dueTotal > 0 : Boolean(customerId)

  const collect = async () => {
    const value = Number(amount)
    if (!(value > 0) || !account) {
      toast.error('Check the payment', 'Enter an amount and choose a cash account.')
      return
    }
    const body = { amount: value, method: method.value, cash_account_id: Number(account.value) }
    const ok = invoiceId
      ? await send(`/invoices/${invoiceId}/payments`, 'POST', body)
      : await send('/payments', 'POST', { ...body, customer_id: customerId })
    if (ok) setAmount('')
  }

  const openEdit = (p: Payment) => {
    setEditing(p)
    setEditAmount(String(p.amount))
    setEditMethod(METHODS.find((m) => m.value === p.method) ?? { value: p.method ?? 'cash', label: p.method === 'cod' ? 'COD' : 'Cash' })
    setEditAccount(accounts.find((a) => a.value === String(p.cash_account_id)) ?? null)
  }

  const saveEdit = async () => {
    if (!editing) return
    const ok = await send(`/payments/${editing.id}`, 'PUT', { amount: Number(editAmount), method: editMethod.value, cash_account_id: editAccount ? Number(editAccount.value) : null })
    if (ok) setEditing(null)
  }

  const remove = (p: Payment) =>
    Alert.alert('Delete payment', `Delete ${money(p.amount)}? The money is reversed.`, [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: () => void send(`/payments/${p.id}`, 'DELETE') },
    ])

  return (
    <>
      {canCollect || state.advance > 0 ? (
        <Card>
          <SectionTitle title={invoiceId ? 'Add payment' : 'Collect payment'} />
          <KeyValue label="Total due" value={money(dueTotal)} />
          {state.advance > 0 ? <KeyValue label="Advance" value={money(state.advance)} /> : null}
          {state.dues.length > 0 && !invoiceId ? state.dues.map((d) => <KeyValue key={d.id} label={d.invoice_id} value={money(d.due)} />) : null}
          {state.advance > 0 && dueTotal > 0 ? (
            <Button label="Use advance" variant="secondary" disabled={busy} onPress={() => void send('/payments/apply-advance', 'POST', { customer_id: state.customer_id, invoice_id: invoiceId })} />
          ) : null}
          {canCollect ? (
            <>
              <Input label="Amount" value={amount} onChangeText={setAmount} keyboardType="numeric" />
              {dueTotal > 0 ? <Button label="Pay all due" variant="secondary" onPress={() => setAmount(dueTotal.toFixed(2))} /> : null}
              <SelectField label="Paid by" value={method} options={METHODS} onSelect={setMethod} />
              <SelectField label="Cash account" value={account} options={accounts} onSelect={setAccount} />
              <Button label={busy ? 'Saving…' : 'Save payment'} disabled={busy} onPress={collect} />
            </>
          ) : null}
        </Card>
      ) : null}

      <Card>
        <SectionTitle title={invoiceId || customerId ? 'Payments' : 'Recent payments'} />
        {state.payments.length === 0 ? <Text style={{ color: colors.textMuted }}>No payments yet.</Text> : null}
        {state.payments.map((p) => (
          <View key={p.id} style={[styles.row, { borderTopColor: colors.border }]}>
            <Text style={{ color: colors.textStrong, fontWeight: '800', fontSize: 16 }}>{money(p.amount)}</Text>
            <Text style={{ color: colors.textMuted }}>
              {[p.customer, p.invoice_number ?? 'Advance', p.method, p.date ? new Date(p.date).toLocaleDateString() : null].filter(Boolean).join(' · ')}
            </Text>
            <View style={styles.actions}>
              {p.can_edit ? <Button label="Edit" variant="secondary" disabled={busy} onPress={() => openEdit(p)} /> : null}
              {p.can_delete ? <Button label="Delete" variant="danger" disabled={busy} onPress={() => remove(p)} /> : null}
            </View>
          </View>
        ))}
      </Card>

      <AppModal visible={!!editing} title="Edit payment" onClose={() => setEditing(null)}>
        <Card>
          <Input label="Amount" value={editAmount} onChangeText={setEditAmount} keyboardType="numeric" />
          <SelectField label="Paid by" value={editMethod} options={METHODS} onSelect={setEditMethod} />
          <SelectField label="Cash account" value={editAccount} options={accounts} onSelect={setEditAccount} />
          <Button label={busy ? 'Saving…' : 'Save'} disabled={busy || !(Number(editAmount) > 0)} onPress={saveEdit} />
        </Card>
      </AppModal>
    </>
  )
}

const styles = StyleSheet.create({
  row: { borderTopWidth: 1, paddingTop: 10, gap: 4 },
  actions: { flexDirection: 'row', gap: 8 },
})
