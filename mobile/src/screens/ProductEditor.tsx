import React, { useEffect, useState } from 'react'
import { Image, Linking, Switch, Text, View } from 'react-native'

import { apiRequest } from '../api'
import { AppModal, Button, Card, Input, LoadingCard, SelectField } from '../components'
import { thumb, absolute, errorText, IMAGE_TYPES, pickUpload } from '../media'
import { useTheme } from '../theme'
import { useToast } from '../Toast'

type Photo = { id: number; url: string; bg_status: string | null; has_original: boolean }
type Detail = {
  id: number
  name: string
  description: string | null
  category_id: number | null
  status: string
  show_online: boolean
  online_preorder: boolean
  arrival_note: string | null
  variants: { id: number; label: string; sale_price: number; stock: number }[]
  categories: { id: number; name: string }[]
  can_edit_prices: boolean
  photos: Photo[]
  video: string | null
}
type Media = { photos: Photo[]; video: string | null }

export function ProductEditor({ token, productId, onClose }: { token: string; productId: number | null; onClose: (changed: boolean) => void }) {
  const { colors } = useTheme()
  const toast = useToast()
  const [p, setP] = useState<Detail | null>(null)
  const [prices, setPrices] = useState<Record<number, string>>({})
  const [busy, setBusy] = useState('')
  const [changed, setChanged] = useState(false)
  const base = `/products/${productId}`

  const fill = (d: Detail) => {
    setP(d)
    setPrices(Object.fromEntries(d.variants.map((v) => [v.id, String(v.sale_price)])))
  }

  useEffect(() => {
    setP(null)
    setChanged(false)
    if (!productId) return
    apiRequest<{ data: Detail }>(`/products/${productId}`, { token })
      .then((r) => fill(r.data))
      .catch((e) => {
        toast.error('Could not open product', errorText(e))
        onClose(false)
      })
  }, [productId])

  // While a background is being removed, look again every few seconds. Only the pictures are replaced, so typing is kept.
  const cleaning = p?.photos.some((i) => i.bg_status === 'pending')
  useEffect(() => {
    if (!cleaning) return
    const timer = setInterval(() => {
      apiRequest<{ data: Media }>(`${base}/media`, { token })
        .then((r) => setP((o) => (o ? { ...o, ...r.data } : o)))
        .catch(() => {})
    }, 5000)
    return () => clearInterval(timer)
  }, [cleaning, productId])

  const media = async (label: string, path: string, method: 'POST' | 'DELETE' = 'POST', body?: FormData | null) => {
    if (body === null) return
    setBusy(label)
    try {
      const r = await apiRequest<{ data: Media }>(`${base}/${path}`, { token, method, body })
      setP((o) => (o ? { ...o, ...r.data } : o))
      setChanged(true)
    } catch (e) {
      toast.error('Not saved', errorText(e))
    } finally {
      setBusy('')
    }
  }

  const save = async () => {
    if (!p) return
    setBusy('Saving…')
    try {
      await apiRequest(base, {
        token,
        method: 'PUT',
        body: {
          name: p.name,
          description: p.description,
          category_id: p.category_id,
          status: p.status,
          show_online: p.show_online,
          online_preorder: p.online_preorder,
          arrival_note: p.arrival_note,
          variants: p.variants.map((v) => ({ id: v.id, sale_price: prices[v.id] || 0 })),
        },
      })
      toast.success('Saved', p.name)
      onClose(true)
    } catch (e) {
      toast.error('Not saved', errorText(e))
    } finally {
      setBusy('')
    }
  }

  const set = <K extends keyof Detail>(key: K, value: Detail[K]) => setP((o) => (o ? { ...o, [key]: value } : o))
  const toggle = (label: string, key: 'show_online' | 'online_preorder') => (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', minHeight: 44 }}>
      <Text style={{ color: colors.text }}>{label}</Text>
      <Switch accessibilityLabel={label} value={p![key]} onValueChange={(v) => set(key, v)} />
    </View>
  )
  const category = p?.categories.find((c) => c.id === p.category_id)

  return (
    <AppModal visible={productId !== null} title="Edit product" onClose={() => onClose(changed)}>
      {!p ? (
        <LoadingCard />
      ) : (
        <>
          <Card>
            <Text style={{ color: colors.textStrong, fontWeight: '700' }}>Photos and video</Text>
            <Text style={{ color: colors.textMuted, fontSize: 12 }}>The background is removed automatically. Up to 8 photos and one MP4 video (50 MB).</Text>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
              {p.photos.map((photo) => (
                <View key={photo.id} style={{ width: 130, gap: 6 }}>
                  <Image source={{ uri: thumb(photo.url, 384) }} style={{ width: 130, height: 130, borderRadius: 10, backgroundColor: '#fff' }} resizeMode="contain" />
                  {photo.bg_status === 'pending' ? <Text style={{ color: colors.textMuted, fontSize: 12 }}>Removing background…</Text> : null}
                  {photo.bg_status === 'failed' ? <Text style={{ color: colors.danger, fontSize: 12 }}>Background not removed</Text> : null}
                  {photo.has_original ? <Button label="Use original" variant="secondary" onPress={() => media('Restoring…', `images/${photo.id}/original`)} /> : null}
                  {photo.bg_status !== 'pending' && photo.bg_status !== 'done' ? <Button label="Remove background" variant="secondary" onPress={() => media('Sending…', `images/${photo.id}/clean`)} /> : null}
                  <Button label="Delete" variant="danger" onPress={() => media('Deleting…', `images/${photo.id}`, 'DELETE')} />
                </View>
              ))}
            </View>
            <Button label="Add photos" disabled={!!busy} onPress={async () => media('Uploading photos…', 'images', 'POST', await pickUpload('images', IMAGE_TYPES, true))} />
            {p.video ? (
              <>
                <Button label="Play video" variant="secondary" onPress={() => Linking.openURL(absolute(p.video!))} />
                <Button label="Delete video" variant="danger" onPress={() => media('Deleting…', 'video', 'DELETE')} />
              </>
            ) : null}
            <Button label={p.video ? 'Replace video' : 'Add video'} variant="secondary" disabled={!!busy} onPress={async () => media('Uploading video…', 'video', 'POST', await pickUpload('video', 'video/mp4'))} />
            {busy ? <Text style={{ color: colors.text }}>{busy}</Text> : null}
          </Card>

          <Card>
            <Input label="Name" value={p.name} onChangeText={(v) => set('name', v)} />
            <Input label="Description" multiline value={p.description ?? ''} onChangeText={(v) => set('description', v)} />
            <SelectField
              label="Category"
              placeholder="No category"
              value={category ? { value: String(category.id), label: category.name } : null}
              options={p.categories.map((c) => ({ value: String(c.id), label: c.name }))}
              onSelect={(o) => set('category_id', Number(o.value))}
            />
            {p.variants.map((v) =>
              p.can_edit_prices ? (
                <Input key={v.id} label={`Price — ${v.label} (stock ${v.stock})`} keyboardType="numeric" value={prices[v.id] ?? ''} onChangeText={(t) => setPrices((o) => ({ ...o, [v.id]: t }))} />
              ) : (
                <Text key={v.id} style={{ color: colors.text }}>{`${v.label}: ${v.sale_price} (stock ${v.stock})`}</Text>
              ),
            )}
            {toggle('Show in online shop', 'show_online')}
            {toggle('Allow online pre-order', 'online_preorder')}
            <Input label="Arrival note" value={p.arrival_note ?? ''} onChangeText={(v) => set('arrival_note', v)} />
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', minHeight: 44 }}>
              <Text style={{ color: colors.text }}>Active</Text>
              <Switch accessibilityLabel="Active" value={p.status !== 'inactive'} onValueChange={(v) => set('status', v ? 'active' : 'inactive')} />
            </View>
          </Card>
          <Button label="Save product" disabled={!!busy} onPress={save} />
        </>
      )}
    </AppModal>
  )
}
