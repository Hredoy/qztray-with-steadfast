import React, { useEffect, useState } from 'react'
import { Image, Switch, Text, View } from 'react-native'

import { apiRequest } from '../api'
import { AppModal, Button, Card, Input, LoadingCard, Screen, SelectField } from '../components'
import { thumb, absolute, errorText, IMAGE_TYPES, pickUpload } from '../media'
import { useTheme } from '../theme'
import { useToast } from '../Toast'

type Slide = { image: string; link?: string | null; alt?: string | null }
type Block = {
  type: string
  hidden?: boolean
  below?: boolean
  title?: string | null
  title_bn?: string | null
  body?: string | null
  body_bn?: string | null
  button?: string | null
  button_bn?: string | null
  link?: string | null
  alt?: string | null
  image?: string | null
  category?: number | null
  limit?: number | null
  slides?: Slide[]
}
type Page = { slug: string; title: string; title_bn?: string | null; blocks: Block[] }
type Site = { color: string; logo: string | null; home: Block[]; product: Block[]; checkout: Block[]; order: Block[]; pages: Page[] }

const TYPES: Record<string, string> = { banner: 'Banner slides', categories: 'Category list', category_rows: 'Products by category', products: 'Product row', text: 'Text', image: 'Picture' }
const ZONES = [
  ['home', 'Home page'],
  ['product', 'Product page'],
  ['checkout', 'Checkout page'],
  ['order', 'Order page'],
] as const

export function ShopModule({ token }: { token: string }) {
  const { colors } = useTheme()
  const toast = useToast()
  const [site, setSite] = useState<Site | null>(null)
  const [categories, setCategories] = useState<{ id: number; name: string }[]>([])
  const [where, setWhere] = useState('home')
  const [editing, setEditing] = useState<number | null>(null)
  const [newPage, setNewPage] = useState('')
  const [dirty, setDirty] = useState(false)
  const [busy, setBusy] = useState(false)

  const load = () =>
    apiRequest<{ site: Site; categories: { id: number; name: string }[] }>('/shop-editor', { token })
      .then((r) => {
        setSite(r.site)
        setCategories(r.categories)
        setDirty(false)
      })
      .catch((e) => toast.error('Could not load the shop', errorText(e)))

  useEffect(() => {
    load()
  }, [])

  const change = (next: Site) => {
    setSite(next)
    setDirty(true)
  }

  if (!site) {
    return (
      <Screen title="Shop" subtitle="Arrange what visitors see.">
        <LoadingCard />
      </Screen>
    )
  }

  const zone = ZONES.find(([key]) => key === where)
  const pageIndex = site.pages.findIndex((p) => `page:${p.slug}` === where)
  const blocks: Block[] = zone ? site[zone[0]] : (site.pages[pageIndex]?.blocks ?? [])
  const setBlocks = (next: Block[]) => change(zone ? { ...site, [zone[0]]: next } : { ...site, pages: site.pages.map((p, i) => (i === pageIndex ? { ...p, blocks: next } : p)) })
  const patch = (i: number, p: Partial<Block>) => setBlocks(blocks.map((b, j) => (j === i ? { ...b, ...p } : b)))
  const move = (i: number, by: number) => {
    const next = [...blocks]
    ;[next[i], next[i + by]] = [next[i + by], next[i]]
    setBlocks(next)
  }

  const upload = async (done: (url: string) => void) => {
    const form = await pickUpload('image', IMAGE_TYPES)
    if (!form) return
    setBusy(true)
    try {
      done((await apiRequest<{ url: string }>('/shop-editor/image', { token, method: 'POST', body: form })).url)
    } catch (e) {
      toast.error('Upload failed', errorText(e))
    } finally {
      setBusy(false)
    }
  }

  const save = async () => {
    setBusy(true)
    try {
      await apiRequest('/shop-editor', { token, method: 'PUT', body: site })
      toast.success('Saved', 'The shop is updated.')
      setDirty(false)
    } catch (e) {
      toast.error('Not saved', errorText(e))
    } finally {
      setBusy(false)
    }
  }

  const addPage = () => {
    const title = newPage.trim()
    const slug = title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || `page-${site.pages.length + 1}`
    if (!title || site.pages.some((p) => p.slug === slug)) return
    change({ ...site, pages: [...site.pages, { slug, title, blocks: [] }] })
    setWhere(`page:${slug}`)
    setNewPage('')
  }

  const block = editing === null ? undefined : blocks[editing]
  const field = (label: string, key: keyof Block, multiline = false) => (
    <Input label={label} multiline={multiline} value={String(block?.[key] ?? '')} onChangeText={(v) => patch(editing!, { [key]: v || null } as Partial<Block>)} />
  )
  const picture = (url: string) => <Image source={{ uri: thumb(url, 960) }} style={{ width: '100%', height: 120, borderRadius: 8 }} resizeMode="contain" />
  const category = categories.find((c) => c.id === block?.category)

  return (
    <Screen title="Shop" subtitle="Arrange what visitors see, then save." right={<Button label={dirty ? 'Save' : 'Saved'} disabled={!dirty || busy} onPress={save} />}>
      <Card>
        <SelectField
          label="Page"
          value={{ value: where, label: zone ? zone[1] : (site.pages[pageIndex]?.title ?? '') }}
          options={[...ZONES.map(([value, label]) => ({ value, label })), ...site.pages.map((p) => ({ value: `page:${p.slug}`, label: p.title }))]}
          onSelect={(o) => {
            setWhere(o.value)
            setEditing(null)
          }}
        />
        <Input label="Shop colour (for example #c2246b)" value={site.color} onChangeText={(v) => change({ ...site, color: v.trim() })} />
        {site.logo ? picture(site.logo) : null}
        <Button label="Change logo" variant="secondary" disabled={busy} onPress={() => upload((url) => change({ ...site, logo: url }))} />
      </Card>

      {blocks.map((b, i) => (
        <Card key={i}>
          <Text style={{ color: colors.textStrong, fontWeight: '700' }}>{`${i + 1}. ${TYPES[b.type] ?? b.type}${b.hidden ? ' (hidden)' : ''}`}</Text>
          {b.title ? <Text style={{ color: colors.textMuted }}>{b.title}</Text> : null}
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
            <Button label="Up" variant="secondary" disabled={i === 0} onPress={() => move(i, -1)} />
            <Button label="Down" variant="secondary" disabled={i === blocks.length - 1} onPress={() => move(i, 1)} />
            <Button label="Edit" variant="secondary" onPress={() => setEditing(i)} />
            <Button label="Remove" variant="danger" onPress={() => setBlocks(blocks.filter((_, j) => j !== i))} />
          </View>
        </Card>
      ))}

      <Card>
        <SelectField label="Add a section" placeholder="Choose a section" options={Object.entries(TYPES).map(([value, label]) => ({ value, label }))} onSelect={(o) => setBlocks([...blocks, { type: o.value, ...(o.value === 'banner' ? { slides: [] } : {}) }])} />
        <Input label="New page title" value={newPage} onChangeText={setNewPage} />
        <Button label="Add page" variant="secondary" onPress={addPage} />
        {pageIndex >= 0 ? (
          <Button
            label="Delete this page"
            variant="danger"
            onPress={() => {
              change({ ...site, pages: site.pages.filter((_, i) => i !== pageIndex) })
              setWhere('home')
            }}
          />
        ) : null}
        {dirty ? <Button label="Undo unsaved changes" variant="secondary" onPress={load} /> : null}
      </Card>

      <AppModal visible={!!block} title={block ? (TYPES[block.type] ?? block.type) : ''} onClose={() => setEditing(null)}>
        {block ? (
          <>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', minHeight: 44 }}>
              <Text style={{ color: colors.text }}>Show this section</Text>
              <Switch accessibilityLabel="Show this section" value={!block.hidden} onValueChange={(v) => patch(editing!, { hidden: !v })} />
            </View>
            {zone && zone[0] !== 'home' ? (
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', minHeight: 44 }}>
                <Text style={{ color: colors.text }}>Place below the page content</Text>
                <Switch accessibilityLabel="Place below the page content" value={!!block.below} onValueChange={(v) => patch(editing!, { below: v })} />
              </View>
            ) : null}
            {field('Title', 'title')}
            {field('Title (Bangla)', 'title_bn')}
            {block.type === 'text' ? (
              <>
                {field('Text', 'body', true)}
                {field('Text (Bangla)', 'body_bn', true)}
                {field('Button label', 'button')}
                {field('Button label (Bangla)', 'button_bn')}
                {field('Button link', 'link')}
              </>
            ) : null}
            {block.type === 'image' ? (
              <>
                {block.image ? picture(block.image) : null}
                <Button label="Choose picture" disabled={busy} onPress={() => upload((url) => patch(editing!, { image: url }))} />
                {field('Link', 'link')}
                {field('Picture description', 'alt')}
              </>
            ) : null}
            {block.type === 'banner' ? (
              <>
                {(block.slides ?? []).map((s, n) => (
                  <Card key={n}>
                    {picture(s.image)}
                    <Input label="Link" value={s.link ?? ''} onChangeText={(v) => patch(editing!, { slides: block.slides!.map((x, j) => (j === n ? { ...x, link: v || null } : x)) })} />
                    <Button label="Remove slide" variant="danger" onPress={() => patch(editing!, { slides: block.slides!.filter((_, j) => j !== n) })} />
                  </Card>
                ))}
                <Button label="Add slide" disabled={busy || (block.slides?.length ?? 0) >= 8} onPress={() => upload((url) => patch(editing!, { slides: [...(block.slides ?? []), { image: url }] }))} />
              </>
            ) : null}
            {block.type === 'products' ? (
              <SelectField
                label="Category"
                value={{ value: String(category?.id ?? ''), label: category?.name ?? 'All products' }}
                options={[{ value: '', label: 'All products' }, ...categories.map((c) => ({ value: String(c.id), label: c.name }))]}
                onSelect={(o) => patch(editing!, { category: o.value ? Number(o.value) : null })}
              />
            ) : null}
            {block.type === 'products' || block.type === 'category_rows' ? (
              <Input label="How many products (1 to 24)" keyboardType="numeric" value={String(block.limit ?? '')} onChangeText={(v) => patch(editing!, { limit: Number(v) || null })} />
            ) : null}
            <Button label="Done" onPress={() => setEditing(null)} />
          </>
        ) : null}
      </AppModal>
    </Screen>
  )
}
