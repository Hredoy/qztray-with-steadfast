import { useState, type ReactNode } from 'react'
import { Image, View } from 'react-native'

import { useAuth } from './AuthContext'
import { ORIGIN } from './media'

type Of = { variant?: number | null; product?: number | null; sku?: string | null; size?: number }

/** The picture of whatever a line is about. Shows an empty square when there is none. */
export function ProductThumb({ variant, product, sku, size = 48 }: Of) {
  const { token } = useAuth()
  const query = variant ? `variant=${variant}` : product ? `product=${product}` : sku ? `sku=${encodeURIComponent(sku)}` : null
  const [missing, setMissing] = useState<string | null>(null)
  const box = { width: size, height: size, borderRadius: 8, backgroundColor: '#f1f1f1' }
  if (!query || missing === query) return <View style={box} />

  return (
    <Image
      source={{ uri: `${ORIGIN}/photo/${size > 64 ? 256 : 128}?${query}`, headers: { Authorization: `Bearer ${token}` } }}
      style={box}
      resizeMode="contain"
      onError={() => setMissing(query)}
    />
  )
}

export function WithThumb({ children, ...of }: Of & { children: ReactNode }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
      <ProductThumb {...of} />
      <View style={{ flex: 1 }}>{children}</View>
    </View>
  )
}
