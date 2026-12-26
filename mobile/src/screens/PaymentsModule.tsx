import React, { useState } from 'react'

import { apiRequest } from '../api'
import { Button, Card, Screen, SelectField } from '../components'
import { PaymentPanel } from '../PaymentPanel'
import { useToast } from '../Toast'
import type { Customer, SelectOption } from '../types'

export function PaymentsModule({ token }: { token: string }) {
  const toast = useToast()
  const [customer, setCustomer] = useState<SelectOption | null>(null)
  const [options, setOptions] = useState<SelectOption[]>([])
  const [loading, setLoading] = useState(false)

  const search = async (q: string) => {
    setLoading(true)
    try {
      const r = await apiRequest<{ data: Customer[] }>(`/customers?q=${encodeURIComponent(q)}`, { token })
      setOptions(r.data.map((c) => ({ value: String(c.id), label: c.name, subtitle: c.phone })))
    } catch (e) {
      toast.error('Could not load customers', e instanceof Error ? e.message : 'Try again.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <Screen title="Payments" subtitle="Collect dues, take an advance, or correct an entry.">
      <Card>
        <SelectField label="Customer" placeholder="Search by name or phone…" value={customer} options={options} loading={loading} remote onOpen={() => search('')} onQueryChange={search} onSelect={setCustomer} />
        {customer ? <Button label="Show all payments" variant="secondary" onPress={() => setCustomer(null)} /> : null}
      </Card>
      <PaymentPanel token={token} customerId={customer ? Number(customer.value) : undefined} />
    </Screen>
  )
}
