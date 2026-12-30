import React, { useEffect, useState } from 'react'
import { WithThumb } from '../ProductThumb'
import { Alert, Image, Text, View } from 'react-native'

import { apiRequest } from '../api'
import { AppModal, Button, Card, EmptyState, Input, KeyValue, LoadingCard, Screen, SelectField } from '../components'
import { absolute, errorText } from '../media'
import { useTheme } from '../theme'
import { useToast } from '../Toast'
import type { SelectOption } from '../types'

const STATUSES = [
  ['pending', 'Waiting'],
  ['balance', 'Balance payments'],
  ['approved', 'Approved'],
  ['rejected', 'Rejected'],
] as const

type Row = { id: number; number: string; name: string; phone: string; total: string; payment_method: string; type: string }
type Proof = { id: number; url: string; status: string; method: string; claimed: number; verified: number | null; trx_id: string | null; sender: string | null; duplicates: string[] }
type Detail = {
  order: {
    id: number
    number: string
    type: string
    status: string
    name: string
    phone: string
    address: string
    thana: string
    district: string
    payment_method: string
    total: number
    deposit: number | null
    hold_expired: boolean
    reject_reason: string | null
    items: { name: string; qty: number; line_total: string; product_variant_id?: number | null }[]
    proofs: Proof[]
  }
  invoice: { due: number; booked: boolean } | null
  cashAccounts: { id: number; name: string }[]
}

export function WebOrdersModule({ token }: { token: string }) {
  const { colors } = useTheme()
  const toast = useToast()
  const [status, setStatus] = useState<string>('pending')
  const [rows, setRows] = useState<Row[] | null>(null)
  const [detail, setDetail] = useState<Detail | null>(null)
  const [amount, setAmount] = useState('')
  const [account, setAccount] = useState<SelectOption | null>(null)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)

  const load = async (s = status) => {
    setRows(null)
    try {
      setRows((await apiRequest<{ data: Row[] }>(`/web-orders?status=${s}`, { token })).data)
    } catch (e) {
      setRows([])
      toast.error('Could not load orders', errorText(e))
    }
  }

  useEffect(() => {
    load(status)
  }, [status])

  const open = async (id: number) => {
    try {
      const d = await apiRequest<Detail>(`/web-orders/${id}`, { token })
      const waiting = d.order.proofs.find((p) => p.status === 'pending')
      // Filled with what the customer says they sent; staff correct it to what actually arrived.
      setAmount(waiting ? String(waiting.claimed) : '')
      setAccount(null)
      setReason('')
      setDetail(d)
    } catch (e) {
      toast.error('Could not open order', errorText(e))
    }
  }

  const act = (title: string, path: string, body: Record<string, unknown>) =>
    Alert.alert(title, detail?.order.number, [
      { text: 'Back', style: 'cancel' },
      {
        text: 'Yes',
        onPress: async () => {
          setBusy(true)
          try {
            await apiRequest(`/web-orders/${detail!.order.id}/${path}`, { token, method: 'POST', body })
            toast.success('Done', detail!.order.number)
            setDetail(null)
            load()
          } catch (e) {
            toast.error('Not done', errorText(e))
          } finally {
            setBusy(false)
          }
        },
      },
    ])

  const o = detail?.order
  const balance = o?.status === 'approved' ? o.proofs.find((p) => p.status === 'pending') : undefined
  const decidable = o && (o.status === 'pending' || balance)
  const money = { amount: amount || 0, cash_account_id: account ? Number(account.value) : null }

  return (
    <Screen title="Web orders" subtitle="Check the payment against your own records, then approve or reject.">
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
        {STATUSES.map(([key, label]) => (
          <Button key={key} label={label} variant={key === status ? 'primary' : 'secondary'} onPress={() => setStatus(key)} />
        ))}
      </View>
      {rows === null ? (
        <LoadingCard />
      ) : rows.length ? (
        rows.map((row) => (
          <Card key={row.id}>
            <KeyValue label={`${row.number}${row.type === 'preorder' ? ' (pre-order)' : ''}`} value={`৳${Number(row.total)}`} />
            <KeyValue label={row.name} value={row.phone} />
            <Button label="Open" variant="secondary" onPress={() => open(row.id)} />
          </Card>
        ))
      ) : (
        <EmptyState title="No orders here" subtitle="New online orders show up under Waiting." />
      )}

      <AppModal visible={!!detail} title={o?.number ?? ''} onClose={() => setDetail(null)}>
        {o ? (
          <>
            <Card>
              <KeyValue label={o.name} value={o.phone} />
              <Text style={{ color: colors.text }}>{`${o.address}, ${o.thana}, ${o.district}`}</Text>
              {o.items.map((i, n) => (
                <WithThumb key={n} variant={i.product_variant_id}><KeyValue label={`${i.name} × ${i.qty}`} value={`৳${Number(i.line_total)}`} /></WithThumb>
              ))}
              <KeyValue label="Total" value={`৳${o.total}`} />
              <KeyValue label="Payment" value={o.payment_method} />
              {o.deposit !== null ? <KeyValue label="Deposit asked" value={`৳${o.deposit}`} /> : null}
              {o.hold_expired ? <Text style={{ color: colors.danger }}>The 24-hour hold ran out. Confirm with the customer before approving.</Text> : null}
              {o.reject_reason ? <Text style={{ color: colors.danger }}>{o.reject_reason}</Text> : null}
            </Card>
            {o.proofs.map((p) => (
              <Card key={p.id}>
                <KeyValue label={`${p.method} · ${p.status}`} value={`৳${p.verified ?? p.claimed}`} />
                {p.trx_id ? <KeyValue label="Transaction ID" value={p.trx_id} /> : null}
                {p.sender ? <KeyValue label="Sent from" value={p.sender} /> : null}
                {p.duplicates.length ? <Text style={{ color: colors.danger }}>{`Already used on: ${p.duplicates.join(', ')}. Check it was not counted before.`}</Text> : null}
                <Image source={{ uri: absolute(p.url), headers: { Authorization: `Bearer ${token}` } }} style={{ width: '100%', height: 380 }} resizeMode="contain" />
              </Card>
            ))}
            {decidable ? (
              <Card>
                {detail!.invoice?.booked ? <Text style={{ color: colors.danger }}>A courier is already booked. Recording this does not change what the courier collects.</Text> : null}
                <Input label="Amount received" keyboardType="numeric" value={amount} onChangeText={setAmount} />
                <SelectField label="Money went into" placeholder="Choose an account" value={account} options={detail!.cashAccounts.map((c) => ({ value: String(c.id), label: c.name }))} onSelect={setAccount} />
                <Button label={balance ? 'Record payment' : 'Approve'} disabled={busy} onPress={() => act(balance ? 'Record this payment?' : 'Approve this order?', balance ? `proofs/${balance.id}/approve` : 'approve', money)} />
                <Input label="Reason the customer will see" value={reason} onChangeText={setReason} />
                <Button label="Reject" variant="danger" disabled={busy || !reason.trim()} onPress={() => act(balance ? 'Reject this payment?' : 'Reject this order?', balance ? `proofs/${balance.id}/reject` : 'reject', { reason: reason.trim() })} />
              </Card>
            ) : null}
          </>
        ) : null}
      </AppModal>
    </Screen>
  )
}
