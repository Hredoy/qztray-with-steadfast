import React, { useEffect, useState } from 'react'
import { Text } from 'react-native'

import { apiRequest } from '../api'
import { Card, EmptyState, KeyValue, LoadingCard, Screen, SectionTitle } from '../components'
import { errorText } from '../media'
import { useTheme } from '../theme'
import { useToast } from '../Toast'

type Row = {
  month: string
  payslip_id: number | null
  status: 'draft' | 'finalised' | 'paid'
  base: number
  entry_rate: number
  packaging_rate: number
  entries: number
  packagings: number
  bonus: number
  deduction: number
  net: number
}
type Salary = { month: string; entries: number; packagings: number; current: Row | null; payslips: Row[] }

const tk = (value: number) => `${value.toFixed(2)} Tk`

export function MySalaryModule({ token }: { token: string }) {
  const { colors } = useTheme()
  const toast = useToast()
  const [salary, setSalary] = useState<Salary | null>(null)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    apiRequest<{ data: Salary }>('/my-salary', { token })
      .then((result) => setSalary(result.data))
      .catch((e) => {
        setFailed(true)
        toast.error('Could not load your salary', errorText(e))
      })
  }, [token])

  const row = salary?.current

  return (
    <Screen title="My salary" subtitle="This month is an estimate until payroll is finalised.">
      {!salary && !failed && <LoadingCard />}
      {failed && <EmptyState title="Could not load" subtitle="Check your connection and open this screen again." />}
      {salary && (
        <Card>
          <SectionTitle title={salary.month} />
          {row ? (
            <>
              <KeyValue label="Estimated pay" value={tk(row.net)} />
              <KeyValue label="Monthly base" value={tk(row.base)} />
              <KeyValue label={`Order entries (${row.entries} x ${tk(row.entry_rate)})`} value={tk(row.entries * row.entry_rate)} />
              <KeyValue label={`Packagings (${row.packagings} x ${tk(row.packaging_rate)})`} value={tk(row.packagings * row.packaging_rate)} />
              <KeyValue label="Bonus" value={tk(row.bonus)} />
              <KeyValue label="Deduction" value={tk(row.deduction)} />
            </>
          ) : (
            <>
              <Text style={{ color: colors.textStrong }}>You are not on payroll yet. Ask an administrator.</Text>
              <KeyValue label="Order entries" value={String(salary.entries)} />
              <KeyValue label="Packagings" value={String(salary.packagings)} />
            </>
          )}
        </Card>
      )}
      {salary && <SectionTitle title="Past payslips" />}
      {salary?.payslips.length === 0 && <EmptyState title="No payslips yet" subtitle="They appear once a month is finalised." />}
      {salary?.payslips.map((p) => (
        <Card key={p.payslip_id}>
          <KeyValue label={`${p.month} (${p.status === 'paid' ? 'paid' : 'not yet paid'})`} value={tk(p.net)} />
        </Card>
      ))}
    </Screen>
  )
}
