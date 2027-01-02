import { MaterialCommunityIcons } from '@expo/vector-icons'
import * as Clipboard from 'expo-clipboard'
import * as FileSystem from 'expo-file-system/legacy'
import * as Linking from 'expo-linking'
import * as Sharing from 'expo-sharing'
import React, { useState } from 'react'
import { ActivityIndicator, Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native'

import { apiRequest } from './api'
import { canCancel, canReturn, canUnship, FulfillAction, fulfillmentState, isPickup, nextAction } from './fulfillment'
import { ThemeColors, useTheme } from './theme'
import { useToast } from './Toast'
import type { Invoice } from './types'

type IconName = React.ComponentProps<typeof MaterialCommunityIcons>['name']

type ShareBundle = {
  text: string
  pdf_url: string
  download_url: string
  whatsapp_url: string
  facebook_url: string
}

type Props = {
  invoice: Invoice
  token: string
  booked: boolean
  onView?: () => void
  onEdit: () => void
  onBookOrTrack: () => void
  onServerPrint: () => void
  onDelete: () => void
  onFulfill?: (action: FulfillAction) => void
  /** hero = Download/Send buttons + share sheet, tiles = icon grid only, menu = compact "more" button for list cards */
  show?: 'all' | 'hero' | 'tiles' | 'menu'
}

/** Pretty icon tile used for secondary invoice actions. */
function Tile({ icon, label, onPress, tint, colors }: { icon: IconName; label: string; onPress: () => void; tint?: string; colors: ThemeColors }) {
  const color = tint ?? colors.brand
  return (
    <Pressable
      onPress={onPress}
      style={({ pressed }) => [
        styles.tile,
        { backgroundColor: colors.bgMuted, borderColor: colors.border, opacity: pressed ? 0.7 : 1, transform: [{ scale: pressed ? 0.97 : 1 }] },
      ]}
    >
      <View style={[styles.tileIcon, { backgroundColor: `${color}22` }]}>
        <MaterialCommunityIcons name={icon} size={20} color={color} />
      </View>
      <Text style={[styles.tileLabel, { color: colors.text }]} numberOfLines={1}>
        {label}
      </Text>
    </Pressable>
  )
}

export function InvoiceActions({ invoice, token, booked, onView, onEdit, onBookOrTrack, onServerPrint, onDelete, onFulfill, show = 'all' }: Props) {
  const { colors } = useTheme()
  const toast = useToast()
  const [sheet, setSheet] = useState(false)
  const [menu, setMenu] = useState(false)
  const [busy, setBusy] = useState(false)
  const [bundle, setBundle] = useState<ShareBundle | null>(null)

  const open = (url: string) => Linking.openURL(url).catch(() => toast.error('Could not open', 'No app available for this action.'))
  const download = () => open(`${invoice.print_urls.a4_pdf}&download=1`)

  const printSlip = async () => {
    try {
      await apiRequest(`/invoices/${invoice.id}/print-jobs?type=fulfillment`, { token, method: 'POST' })
      toast.success('Print queued', 'Sent to the shop printer.')
    } catch (error) {
      toast.error('Print failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const loadBundle = async () => {
    if (bundle) return bundle
    setBusy(true)
    try {
      const result = await apiRequest<{ data: ShareBundle }>(`/invoices/${invoice.id}/share`, { token })
      setBundle(result.data)
      return result.data
    } catch (error) {
      toast.error('Share failed', error instanceof Error ? error.message : 'Try again.')
      return null
    } finally {
      setBusy(false)
    }
  }

  const openSheet = async () => {
    setSheet(true)
    await loadBundle()
  }

  /** Downloads the invoice PDF and opens the system share sheet with the file itself (no link). */
  const shareFile = async (b: ShareBundle) => {
    setBusy(true)
    try {
      await Clipboard.setStringAsync(b.text)
      const target = `${FileSystem.cacheDirectory}invoice-${invoice.invoice_id}.pdf`
      const { uri } = await FileSystem.downloadAsync(b.download_url, target)
      if (!(await Sharing.isAvailableAsync())) {
        toast.error('Sharing unavailable', 'This device cannot share files.')
        return
      }
      toast.success('Message copied', 'Paste it as the caption when sending.')
      await Sharing.shareAsync(uri, { mimeType: 'application/pdf', dialogTitle: `Invoice ${invoice.invoice_id}`, UTI: 'com.adobe.pdf' })
    } catch (error) {
      toast.error('Share failed', error instanceof Error ? error.message : 'Try again.')
    } finally {
      setBusy(false)
    }
  }

  const channels: { key: string; label: string; hint: string; icon: IconName; color: string; run: (b: ShareBundle) => void }[] = [
    { key: 'wa', label: 'WhatsApp', hint: 'Send the PDF file in a chat', icon: 'whatsapp', color: '#25D366', run: shareFile },
    { key: 'fb', label: 'Facebook', hint: 'Send the PDF via Messenger', icon: 'facebook', color: '#1877F2', run: shareFile },
    { key: 'tt', label: 'TikTok', hint: 'Send the PDF in a TikTok chat', icon: 'music-note', color: '#111111', run: shareFile },
    { key: 'more', label: 'More apps', hint: 'Email, Telegram, Drive and others', icon: 'share-variant', color: colors.brand, run: shareFile },
  ]

  const state = fulfillmentState(invoice)
  const pickup = isPickup(invoice)
  const next = nextAction(state, pickup)
  const fulfillRows: { icon: IconName; label: string; tint?: string; run: () => void }[] = onFulfill
    ? [
        ...(next ? [{ icon: next.icon as IconName, label: next.label, tint: '#1f9d63', run: () => onFulfill(next.action) }] : []),
        ...(canUnship(invoice) ? [{ icon: 'undo-variant' as IconName, label: 'Undo shipping', run: () => onFulfill('unship') }] : []),
        ...(canReturn(state) ? [{ icon: 'keyboard-return' as IconName, label: 'Mark as returned', tint: '#e8590c', run: () => onFulfill('return') }] : []),
        ...(canCancel(state) ? [{ icon: 'close-circle-outline' as IconName, label: 'Cancel order', tint: colors.danger, run: () => onFulfill('cancel') }] : []),
      ]
    : []
  const menuRows: { icon: IconName; label: string; tint?: string; run: () => void }[] = [
    ...fulfillRows.slice(0, next ? 1 : 0),
    ...(onView ? [{ icon: 'eye-outline' as IconName, label: 'View details', run: onView }] : []),
    { icon: 'pencil-outline', label: 'Edit invoice', run: onEdit },
    ...(booked || !pickup ? [{ icon: (booked ? 'map-marker-path' : 'truck-fast-outline') as IconName, label: booked ? 'Track parcel' : 'Book courier', tint: '#f08c00', run: onBookOrTrack }] : []),
    { icon: 'file-pdf-box', label: 'Download PDF', run: download },
    { icon: 'send', label: 'Send to customer', tint: '#25D366', run: openSheet },
    { icon: 'package-variant-closed', label: 'Packaging slip', tint: '#7048e8', run: () => open(invoice.print_urls.packaging_slip) },
    { icon: 'receipt-text-outline', label: 'Receipt', tint: '#0ca678', run: () => open(invoice.print_urls.instruction_pdf) },
    { icon: 'file-multiple-outline', label: 'Combined receipt', tint: '#e8590c', run: () => open(invoice.print_urls.combined_receipt) },
    { icon: 'image-outline', label: 'Logo invoice', tint: '#d6336c', run: () => open(invoice.print_urls.logo_pdf) },
    { icon: 'printer-outline', label: 'Print', tint: '#495057', run: onServerPrint },
    { icon: 'checkbox-marked-outline', label: 'Fulfillment slip', tint: '#1971c2', run: () => open(invoice.print_urls.fulfillment_slip) },
    { icon: 'printer-pos-outline', label: 'Print fulfillment slip (shop printer)', tint: '#1971c2', run: printSlip },
    ...fulfillRows.slice(next ? 1 : 0),
    { icon: 'trash-can-outline', label: 'Delete', tint: colors.danger, run: onDelete },
  ]
  const pick = (run: () => void) => {
    setMenu(false)
    setTimeout(run, 250)
  }

  return (
    <View style={{ gap: 10 }}>
      {show === 'menu' ? (
        <>
          <Pressable onPress={() => setMenu(true)} hitSlop={8} style={({ pressed }) => [styles.moreBtn, { backgroundColor: colors.bgMuted, borderColor: colors.border, opacity: pressed ? 0.7 : 1 }]}>
            <MaterialCommunityIcons name="dots-horizontal" size={22} color={colors.textStrong} />
          </Pressable>
          <Modal visible={menu} transparent animationType="fade" onRequestClose={() => setMenu(false)}>
            <Pressable style={styles.overlay} onPress={() => setMenu(false)}>
              <Pressable style={[styles.sheet, { backgroundColor: colors.bgElevated }]} onPress={() => undefined}>
                <View style={[styles.grabber, { backgroundColor: colors.border }]} />
                <Text style={[styles.sheetTitle, { color: colors.textStrong }]}>{invoice.invoice_id}</Text>
                <ScrollView style={{ maxHeight: 520 }} showsVerticalScrollIndicator={false}>
                {menuRows.map((r) => (
                  <Pressable key={r.label} onPress={() => pick(r.run)} style={({ pressed }) => [styles.menuRow, { opacity: pressed ? 0.6 : 1 }]}>
                    <View style={[styles.tileIcon, { backgroundColor: `${r.tint ?? colors.brand}22` }]}>
                      <MaterialCommunityIcons name={r.icon} size={20} color={r.tint ?? colors.brand} />
                    </View>
                    <Text style={[styles.menuLabel, { color: r.tint === colors.danger ? colors.danger : colors.textStrong }]}>{r.label}</Text>
                  </Pressable>
                ))}
                </ScrollView>
              </Pressable>
            </Pressable>
          </Modal>
        </>
      ) : null}

      {show !== 'tiles' && show !== 'menu' ? (
      <View style={styles.heroRow}>
        <Pressable onPress={download} style={({ pressed }) => [styles.hero, { backgroundColor: colors.brand, opacity: pressed ? 0.85 : 1 }]}>
          <MaterialCommunityIcons name="file-pdf-box" size={20} color={colors.onBrand} />
          <Text style={[styles.heroLabel, { color: colors.onBrand }]}>Download PDF</Text>
        </Pressable>
        <Pressable onPress={openSheet} style={({ pressed }) => [styles.hero, { backgroundColor: '#25D366', opacity: pressed ? 0.85 : 1 }]}>
          <MaterialCommunityIcons name="send" size={18} color="#ffffff" />
          <Text style={[styles.heroLabel, { color: '#ffffff' }]}>Send to customer</Text>
        </Pressable>
      </View>
      ) : null}

      {show !== 'hero' && show !== 'menu' ? (
      <View style={styles.grid}>
        {onView ? <Tile colors={colors} icon="eye-outline" label="View" onPress={onView} /> : null}
        <Tile colors={colors} icon="pencil-outline" label="Edit" onPress={onEdit} />
        {booked || !pickup ? <Tile colors={colors} icon={booked ? 'map-marker-path' : 'truck-fast-outline'} label={booked ? 'Track' : 'Book'} onPress={onBookOrTrack} tint="#f08c00" /> : null}
        {onFulfill && canUnship(invoice) ? <Tile colors={colors} icon="undo-variant" label="Undo ship" onPress={() => onFulfill('unship')} /> : null}
        <Tile colors={colors} icon="package-variant-closed" label="Slip" onPress={() => open(invoice.print_urls.packaging_slip)} tint="#7048e8" />
        <Tile colors={colors} icon="receipt-text-outline" label="Receipt" onPress={() => open(invoice.print_urls.instruction_pdf)} tint="#0ca678" />
        <Tile colors={colors} icon="file-multiple-outline" label="Combined" onPress={() => open(invoice.print_urls.combined_receipt)} tint="#e8590c" />
        <Tile colors={colors} icon="image-outline" label="Logo" onPress={() => open(invoice.print_urls.logo_pdf)} tint="#d6336c" />
        <Tile colors={colors} icon="printer-outline" label="Print" onPress={onServerPrint} tint="#495057" />
        <Tile colors={colors} icon="checkbox-marked-outline" label="Pick list" onPress={() => open(invoice.print_urls.fulfillment_slip)} tint="#1971c2" />
        <Tile colors={colors} icon="printer-pos-outline" label="Print list" onPress={printSlip} tint="#1971c2" />
        <Tile colors={colors} icon="trash-can-outline" label="Delete" onPress={onDelete} tint={colors.danger} />
      </View>
      ) : null}

      {show !== 'tiles' ? (
      <Modal visible={sheet} transparent animationType="slide" onRequestClose={() => setSheet(false)}>
        <Pressable style={styles.overlay} onPress={() => setSheet(false)}>
          <Pressable style={[styles.sheet, { backgroundColor: colors.bgElevated }]} onPress={() => undefined}>
            <View style={[styles.grabber, { backgroundColor: colors.border }]} />
            <Text style={[styles.sheetTitle, { color: colors.textStrong }]}>Send invoice {invoice.invoice_id}</Text>
            <Text style={[styles.sheetSub, { color: colors.textMuted }]}>
              Shares the invoice as a PDF file. The summary message is copied for you — paste it as the caption.
            </Text>
            {busy || !bundle ? (
              <ActivityIndicator color={colors.brand} style={{ marginVertical: 24 }} />
            ) : (
              <>
                {channels.map((c) => (
                  <Pressable
                    key={c.key}
                    onPress={() => c.run(bundle)}
                    style={({ pressed }) => [styles.channel, { borderColor: colors.border, backgroundColor: colors.bgMuted, opacity: pressed ? 0.7 : 1 }]}
                  >
                    <View style={[styles.channelIcon, { backgroundColor: c.color }]}>
                      <MaterialCommunityIcons name={c.icon} size={22} color="#ffffff" />
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={[styles.channelLabel, { color: colors.textStrong }]}>{c.label}</Text>
                      <Text style={[styles.channelHint, { color: colors.textMuted }]}>{c.hint}</Text>
                    </View>
                    <MaterialCommunityIcons name="chevron-right" size={22} color={colors.textMuted} />
                  </Pressable>
                ))}
                <View style={[styles.preview, { backgroundColor: colors.bgMuted, borderColor: colors.border }]}>
                  <Text style={[styles.previewText, { color: colors.text }]} numberOfLines={8}>
                    {bundle.text}
                  </Text>
                </View>
              </>
            )}
            <Pressable onPress={() => setSheet(false)} style={styles.closeBtn}>
              <Text style={{ color: colors.textMuted, fontWeight: '700' }}>Close</Text>
            </Pressable>
          </Pressable>
        </Pressable>
      </Modal>
      ) : null}
    </View>
  )
}

const styles = StyleSheet.create({
  moreBtn: { width: 42, height: 42, borderRadius: 14, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  menuRow: { flexDirection: 'row', alignItems: 'center', gap: 14, paddingVertical: 8 },
  menuLabel: { fontSize: 16, fontWeight: '700' },
  heroRow: { flexDirection: 'row', gap: 10 },
  hero: { flex: 1, minHeight: 50, borderRadius: 16, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingHorizontal: 10 },
  heroLabel: { fontWeight: '800', fontSize: 14 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tile: { width: '31.5%', borderRadius: 16, borderWidth: 1, paddingVertical: 10, alignItems: 'center', gap: 6 },
  tileIcon: { width: 36, height: 36, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  tileLabel: { fontSize: 12, fontWeight: '700' },
  overlay: { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet: { borderTopLeftRadius: 28, borderTopRightRadius: 28, padding: 20, paddingBottom: 32, gap: 10 },
  grabber: { alignSelf: 'center', width: 44, height: 5, borderRadius: 3, marginBottom: 6 },
  sheetTitle: { fontSize: 20, fontWeight: '800' },
  sheetSub: { fontSize: 13, lineHeight: 18, marginBottom: 4 },
  channel: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderRadius: 18, padding: 12 },
  channelIcon: { width: 42, height: 42, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  channelLabel: { fontSize: 16, fontWeight: '800' },
  channelHint: { fontSize: 12, marginTop: 2 },
  preview: { borderWidth: 1, borderRadius: 14, padding: 12, marginTop: 4 },
  previewText: { fontSize: 12, lineHeight: 17 },
  closeBtn: { alignItems: 'center', paddingVertical: 10 },
})
