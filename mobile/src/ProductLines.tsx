import React, { useState } from 'react'
import { WithThumb, ProductThumb } from './ProductThumb'
import { Pressable, StyleSheet, Text, View } from 'react-native'

import { apiRequest } from './api'
import { EmptyState, Input } from './components'
import { ThemeColors, useTheme } from './theme'

// Search-and-add product lines, shared by New Sale and Quotations. Prices, tax, promotions and stock rules are the server's:
// this only collects variant, quantity, an optional price override and an optional line discount.

export type Lookup = { variant_id: number; name: string; variant_name?: string | null; sku?: string | null; price: number; available: number }
export type SaleLine = { key: string; product_variant_id: number; name: string; sku?: string | null; qty: number; base_price: number; price: number; discount: string; available: number }

export const money = (v: number | undefined | null) => `${(v ?? 0).toFixed(2)} Tk`
export const num = (v: string) => (v.trim() === '' || Number.isNaN(Number(v)) ? 0 : Number(v))
export const lineGross = (l: SaleLine) => Math.max(0, l.price * l.qty - num(l.discount))

export function ProductLines({ token, lines, onChange }: { token: string; lines: SaleLine[]; onChange: (lines: SaleLine[]) => void }) {
  const { colors } = useTheme()
  const styles = createStyles(colors)
  const [search, setSearch] = useState('')
  const [results, setResults] = useState<Lookup[]>([])

  const find = async (q: string) => {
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

  const add = (v: Lookup) => {
    const existing = lines.find((l) => l.product_variant_id === v.variant_id)
    onChange(existing
      ? lines.map((l) => (l === existing ? { ...l, qty: l.qty + 1 } : l))
      : [...lines, { key: `v${v.variant_id}`, product_variant_id: v.variant_id, name: [v.name, v.variant_name].filter(Boolean).join(' '), sku: v.sku, qty: 1, base_price: v.price, price: v.price, discount: '', available: v.available }])
    setSearch('')
    setResults([])
  }

  const patch = (key: string, p: Partial<SaleLine>) => onChange(lines.map((l) => (l.key === key ? { ...l, ...p } : l)))
  const bump = (key: string, d: number) => onChange(lines.flatMap((l) => (l.key !== key ? [l] : l.qty + d < 1 ? [] : [{ ...l, qty: l.qty + d }])))

  return (
    <View>
      <Input label="Search a product" value={search} onChangeText={find} placeholder="Name, SKU or barcode" scannable />
      {results.map((v) => (
        <Pressable key={v.variant_id} style={styles.result} onPress={() => add(v)} accessibilityRole="button">
          <WithThumb variant={v.variant_id}>
            <Text style={styles.title}>{[v.name, v.variant_name].filter(Boolean).join(' ')}</Text>
            <Text style={styles.muted}>{v.sku} • {money(v.price)} • {v.available} in stock</Text>
          </WithThumb>
        </Pressable>
      ))}

      {lines.length ? lines.map((l) => (
        <View key={l.key} style={styles.line}>
          <View style={styles.lineTop}>
            <ProductThumb variant={l.product_variant_id} sku={l.sku} />
            <View style={{ flex: 1 }}>
              <Text style={styles.title}>{l.name}</Text>
              <Text style={[styles.muted, l.qty > l.available && styles.warn]}>{l.sku} • {l.available} in stock{l.qty > l.available ? ' — more than in stock' : ''}</Text>
            </View>
            <View style={styles.stepper}>
              <Pressable style={styles.stepButton} onPress={() => bump(l.key, -1)} accessibilityLabel="One less"><Text style={styles.stepText}>−</Text></Pressable>
              <Text style={styles.qty}>{l.qty}</Text>
              <Pressable style={styles.stepButton} onPress={() => bump(l.key, 1)} accessibilityLabel="One more"><Text style={styles.stepText}>+</Text></Pressable>
            </View>
          </View>
          <View style={styles.lineFields}>
            <View style={{ flex: 1 }}><Input label="Price" value={String(l.price)} onChangeText={(t) => patch(l.key, { price: num(t) })} keyboardType="numeric" /></View>
            <View style={{ flex: 1 }}><Input label="Discount (Tk)" value={l.discount} onChangeText={(t) => patch(l.key, { discount: t })} keyboardType="numeric" /></View>
          </View>
          <Text style={styles.lineTotal}>{money(lineGross(l))}</Text>
        </View>
      )) : <EmptyState title="Nothing added" subtitle="Search above to add products." />}
    </View>
  )
}

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
    result: { paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: colors.border },
    title: { color: colors.textStrong, fontSize: 15, fontWeight: '600' },
    muted: { color: colors.textMuted, fontSize: 13 },
    warn: { color: colors.danger, fontWeight: '600' },
    line: { paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: colors.border },
    lineTop: { flexDirection: 'row', alignItems: 'center', gap: 8 },
    lineFields: { flexDirection: 'row', gap: 8 },
    lineTotal: { color: colors.textStrong, fontSize: 15, fontWeight: '700', textAlign: 'right' },
    stepper: { flexDirection: 'row', alignItems: 'center', gap: 4 },
    stepButton: { width: 44, height: 44, borderRadius: 10, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
    stepText: { color: colors.textStrong, fontSize: 20, fontWeight: '700' },
    qty: { minWidth: 28, textAlign: 'center', color: colors.textStrong, fontSize: 16, fontWeight: '700' },
  })
