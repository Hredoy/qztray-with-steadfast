import { MaterialCommunityIcons } from '@expo/vector-icons'
import * as DocumentPicker from 'expo-document-picker'
import * as FileSystem from 'expo-file-system/legacy'
import * as Sharing from 'expo-sharing'
import React, { useCallback, useEffect, useRef, useState } from 'react'
import {
  AppState,
  BackHandler,
  FlatList,
  Image,
  KeyboardAvoidingView,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  TextInput,
  View,
} from 'react-native'

import { apiRequest } from '../api'
import { Button, EmptyState, Input } from '../components'
import { API_BASE_URL } from '../config'
import { ThemeColors, useTheme } from '../theme'
import { useToast } from '../Toast'

type Conversation = {
  id: number
  channel: string
  supports_templates: boolean
  name: string | null
  phone: string | null
  unread_count: number
  last_message_at: string | null
  window_open: boolean
  lead_status: string | null
  lead_note: string | null
  followup_at: string | null
  marketing_opt_in: boolean
  marketing_opt_in_source: string | null
  customer: { id: number; name: string } | null
  preview: string
}
type Message = {
  id: number
  direction: 'in' | 'out'
  type: string
  body: string | null
  status: string
  error: string | null
  has_media: boolean
  media_name: string | null
  sent_at: string | null
}
type Template = { name: string; language: string; body: string }
type Attachment = { uri: string; name: string; type: string }

const POLL_MS = 5000
const LEAD_STATUSES = ['new', 'interested', 'won', 'lost']

// Local date as Y-m-d, compared as text with the server's Y-m-d.
const isDue = (c: Conversation) => !!c.followup_at && c.followup_at <= new Date().toLocaleDateString('en-CA')
const CHANNEL_NAMES: Record<string, string> = { whatsapp: 'WhatsApp', messenger: 'Messenger', instagram: 'Instagram' }
const channelName = (key: string) => CHANNEL_NAMES[key] ?? key
const TICKS: Record<string, string> = { sending: 'Sending…', sent: '✓', delivered: '✓✓', read: '✓✓ Read', failed: 'Failed' }
const EXTENSIONS: Record<string, string> = { image: '.jpg', audio: '.ogg', video: '.mp4' }
const FILE_TYPES = [
  'image/jpeg',
  'image/png',
  'application/pdf',
  'text/plain',
  'application/msword',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'application/vnd.ms-excel',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
]

// Same rule as the server: only non-WhatsApp chats without a number ask for one.
const needsPhone = (c: Conversation | null) => !!c && c.channel !== 'whatsapp' && !c.phone
const title = (c: Conversation) => c.name || c.phone || 'Unknown'
const time = (iso: string | null) => (iso ? new Date(iso).toLocaleString() : '')
const reason = (error: unknown) => (error instanceof Error ? error.message : 'Try again.')

/** Runs `task` now and every few seconds while the app is in front. */
function usePolling(task: () => Promise<void>) {
  const [offline, setOffline] = useState(false)

  useEffect(() => {
    let stopped = false
    let timer: ReturnType<typeof setTimeout>
    const run = async () => {
      if (AppState.currentState === 'active') {
        try {
          await task()
          if (!stopped) setOffline(false)
        } catch {
          if (!stopped) setOffline(true)
        }
      }
      if (!stopped) timer = setTimeout(run, POLL_MS)
    }
    run()

    return () => {
      stopped = true
      clearTimeout(timer)
    }
  }, [task])

  return offline
}

function Chip({ label, active, onPress }: { label: string; active: boolean; onPress: () => void }) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <Pressable onPress={onPress} style={[styles.chip, active && styles.chipActive]} accessibilityRole="button" accessibilityState={{ selected: active }}>
      <Text style={[styles.chipText, active && styles.chipTextActive]}>{label}</Text>
    </Pressable>
  )
}

export function InboxModule({ token, openConversation }: { token: string; openConversation?: { id: number; key: number } }) {
  const [selected, setSelected] = useState<number | null>(openConversation?.id ?? null)

  // A tapped notification opens its chat, also when the inbox is already showing.
  useEffect(() => {
    if (openConversation) setSelected(openConversation.id)
  }, [openConversation?.key])

  useEffect(() => {
    if (selected === null) return
    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      setSelected(null)
      return true
    })

    return () => subscription.remove()
  }, [selected])

  return selected === null
    ? <ChatList token={token} onOpen={setSelected} />
    : <Thread key={selected} token={token} id={selected} onBack={() => setSelected(null)} />
}

function ChatList({ token, onOpen }: { token: string; onOpen: (id: number) => void }) {
  const { colors } = useTheme()
  const styles = createStyles(colors)
  const [first, setFirst] = useState<Conversation[]>([])
  const [more, setMore] = useState<Conversation[]>([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [unread, setUnread] = useState(false)
  const [due, setDue] = useState(false)
  const [lead, setLead] = useState('')
  const [search, setSearch] = useState('')
  const [channel, setChannel] = useState('')
  // Channels seen so far: the filter row stays once one is chosen and the list narrows.
  const [seenChannels, setSeenChannels] = useState<string[]>([])

  const fetchPage = useCallback(
    (number: number) => {
      const query = [`page=${number}`, unread && 'unread=1', due && 'followup=due', lead && `lead_status=${lead}`, search && `search=${encodeURIComponent(search)}`, channel && `channel=${channel}`]
        .filter(Boolean)
        .join('&')

      return apiRequest<{ data: Conversation[]; last_page: number }>(`/inbox/conversations?${query}`, { token })
    },
    [token, unread, due, lead, search, channel],
  )

  useEffect(() => {
    setFirst([])
    setMore([])
    setPage(1)
  }, [fetchPage])

  const offline = usePolling(
    useCallback(async () => {
      const result = await fetchPage(1)
      setFirst(result.data)
      setSeenChannels((current) => {
        const added = result.data.map((c) => c.channel).filter((k, i, all) => !current.includes(k) && all.indexOf(k) === i)
        return added.length ? [...current, ...added] : current
      })
      setLastPage(result.last_page)
    }, [fetchPage]),
  )

  const loadMore = async () => {
    if (page >= lastPage) return
    const next = page + 1
    setPage(next)
    try {
      const result = await fetchPage(next)
      setMore((current) => [...current, ...result.data])
    } catch {
      setPage(next - 1)
    }
  }

  const shown = new Set(first.map((c) => c.id))
  const chats = [...first, ...more.filter((c) => !shown.has(c.id))]

  return (
    <View style={styles.screen}>
      <Text style={styles.heading}>Inbox</Text>
      <Input label="Search" value={search} onChangeText={setSearch} placeholder="Name or number" />
      <ScrollView horizontal style={styles.chips} contentContainerStyle={styles.chipsRow} showsHorizontalScrollIndicator={false}>
        <Chip label="Unread" active={unread} onPress={() => setUnread(!unread)} />
        <Chip label="Due" active={due} onPress={() => setDue(!due)} />
        {LEAD_STATUSES.map((status) => (
          <Chip key={status} label={status} active={lead === status} onPress={() => setLead(lead === status ? '' : status)} />
        ))}
      </ScrollView>
      {seenChannels.length > 1 && (
        <ScrollView horizontal style={styles.chips} contentContainerStyle={styles.chipsRow} showsHorizontalScrollIndicator={false}>
          <Chip label="All channels" active={!channel} onPress={() => setChannel('')} />
          {seenChannels.map((key) => (
            <Chip key={key} label={channelName(key)} active={channel === key} onPress={() => setChannel(channel === key ? '' : key)} />
          ))}
        </ScrollView>
      )}
      {offline && <Text style={styles.error}>Not updating. Check the connection.</Text>}
      <FlatList
        data={chats}
        keyExtractor={(c) => String(c.id)}
        onEndReached={loadMore}
        ListEmptyComponent={<EmptyState title="No chats" subtitle="New customer messages appear here." />}
        renderItem={({ item }) => (
          <Pressable style={styles.row} onPress={() => onOpen(item.id)}>
            <View style={styles.rowTop}>
              <Text style={styles.name} numberOfLines={1}>{title(item)}</Text>
              <Text style={styles.badge}>{channelName(item.channel)}</Text>
              {item.lead_status && <Text style={styles.badge}>{item.lead_status}</Text>}
              {isDue(item) && <Text style={styles.due}>Due</Text>}
              {item.unread_count > 0 && <Text style={styles.unread}>{item.unread_count}</Text>}
            </View>
            <Text style={styles.muted} numberOfLines={1}>{item.preview}</Text>
            <Text style={styles.small}>{time(item.last_message_at)}</Text>
          </Pressable>
        )}
      />
    </View>
  )
}

function Thread({ token, id, onBack }: { token: string; id: number; onBack: () => void }) {
  const { colors } = useTheme()
  const styles = createStyles(colors)
  const toast = useToast()
  const [chat, setChat] = useState<Conversation | null>(null)
  const [messages, setMessages] = useState<Message[]>([])
  const [hasOlder, setHasOlder] = useState(false)
  const [text, setText] = useState('')
  const [file, setFile] = useState<Attachment | null>(null)
  const [templates, setTemplates] = useState<Template[] | null>(null)
  const [busy, setBusy] = useState(false)
  const [showDetails, setShowDetails] = useState(false)
  const [leadStatus, setLeadStatus] = useState('')
  const [leadNote, setLeadNote] = useState('')
  const [followupAt, setFollowupAt] = useState('')
  const [linkName, setLinkName] = useState('')
  const [linkPhone, setLinkPhone] = useState('')
  const loaded = useRef(false)

  const merge = useCallback((incoming: Message[]) => {
    setMessages((current) => {
      const byId = new Map(current.map((m) => [m.id, m]))
      incoming.forEach((m) => byId.set(m.id, m))
      // Newest first, for the inverted list.
      return [...byId.values()].sort((a, b) => (b.sent_at ?? '').localeCompare(a.sent_at ?? '') || b.id - a.id)
    })
  }, [])

  const load = useCallback(
    async (before?: number) => {
      const result = await apiRequest<{ conversation: Conversation; messages: Message[] }>(
        `/inbox/conversations/${id}${before ? `?before=${before}` : ''}`,
        { token },
      )
      setChat(result.conversation)
      if (!loaded.current || before) setHasOlder(result.messages.length === 50)
      // Fill the lead form once, so polling does not overwrite what is being typed.
      if (!loaded.current) {
        setLeadStatus(result.conversation.lead_status ?? '')
        setLeadNote(result.conversation.lead_note ?? '')
        setFollowupAt(result.conversation.followup_at ?? '')
        loaded.current = true
      }
      merge(result.messages)
    },
    [id, token, merge],
  )

  const offline = usePolling(useCallback(() => load(), [load]))

  useEffect(() => {
    if (chat?.window_open !== false || templates || !chat.supports_templates) return
    apiRequest<{ data: Template[] }>('/inbox/templates', { token })
      .then((result) => setTemplates(result.data))
      .catch((error) => toast.error('Templates not loaded', reason(error)))
  }, [chat?.window_open, chat?.supports_templates])

  /** One action at a time; typed text stays when it fails. */
  const act = async (failure: string, run: () => Promise<void>) => {
    if (busy) return
    setBusy(true)
    try {
      await run()
    } catch (error) {
      toast.error(failure, reason(error))
    } finally {
      setBusy(false)
    }
  }

  const post = (path: string, body?: unknown) => apiRequest<{ message: Message }>(path, { method: 'POST', token, body })

  const send = () =>
    act('Not sent', async () => {
      const form = new FormData()
      if (text.trim()) form.append('text', text)
      if (file) form.append('file', file as any)
      merge([(await post(`/inbox/conversations/${id}/messages`, form)).message])
      setText('')
      setFile(null)
    })

  const sendTemplate = (template: Template) =>
    act('Not sent', async () => {
      merge([(await post(`/inbox/conversations/${id}/template`, { name: template.name, language: template.language })).message])
    })

  const retry = (message: Message) =>
    act('Not sent', async () => {
      merge([(await post(`/inbox/messages/${message.id}/retry`)).message])
    })

  const saveLead = () =>
    act('Lead not saved', async () => {
      const result = await apiRequest<{ conversation: Conversation }>(`/inbox/conversations/${id}/lead`, {
        method: 'PUT',
        token,
        body: { lead_status: leadStatus || null, lead_note: leadNote || null, followup_at: followupAt || null },
      })
      setChat(result.conversation)
      toast.success('Lead saved', '')
    })

  const setMarketing = (optIn: boolean) =>
    act('Not saved', async () => {
      const result = await apiRequest<{ conversation: Conversation }>(`/inbox/conversations/${id}/marketing`, {
        method: 'PUT',
        token,
        body: { opt_in: optIn },
      })
      setChat(result.conversation)
    })

  const createCustomer = () =>
    act('Customer not created', async () => {
      // Chats without a number (Messenger, Instagram) need one typed in.
      const body = !needsPhone(chat) ? undefined : { name: linkName || chat?.name || '', phone: linkPhone }
      const result = await apiRequest<{ conversation: Conversation }>(`/inbox/conversations/${id}/customer`, { method: 'POST', token, body })
      setChat(result.conversation)
    })

  const attach = async () => {
    const result = await DocumentPicker.getDocumentAsync({ type: FILE_TYPES, copyToCacheDirectory: true })
    const asset = result.assets?.[0]
    if (asset) setFile({ uri: asset.uri, name: asset.name, type: asset.mimeType ?? 'application/octet-stream' })
  }

  const mediaUrl = (m: Message) => `${API_BASE_URL}/inbox/messages/${m.id}/media`
  const authHeader = { Authorization: `Bearer ${token}` }

  const openFile = (m: Message) =>
    act('Could not open the file', async () => {
      const name = (m.media_name || `file-${m.id}${EXTENSIONS[m.type] ?? ''}`).replace(/[^\w.\- ]/g, '_')
      const result = await FileSystem.downloadAsync(mediaUrl(m), `${FileSystem.cacheDirectory}${m.id}-${name}`, { headers: authHeader })
      if (result.status !== 200) throw new Error('The file is not available.')
      await Sharing.shareAsync(result.uri)
    })

  const renderMessage = ({ item: m }: { item: Message }) => (
    <View style={[styles.bubble, m.direction === 'out' ? styles.bubbleOut : styles.bubbleIn]}>
      {m.has_media && m.type === 'image' && (
        <Pressable onPress={() => openFile(m)}>
          <Image source={{ uri: mediaUrl(m), headers: authHeader }} style={styles.photo} resizeMode="cover" />
        </Pressable>
      )}
      {m.has_media && m.type !== 'image' && (
        <Pressable onPress={() => openFile(m)}>
          <Text style={styles.link}>{m.media_name || `Open ${m.type}`}</Text>
        </Pressable>
      )}
      {!m.has_media && ['image', 'audio', 'video', 'document'].includes(m.type) && (
        <Text style={styles.muted}>{m.media_name || m.type} (not downloaded yet)</Text>
      )}
      {!!m.body && <Text style={styles.body} selectable>{m.body}</Text>}
      <Text style={styles.small}>
        {time(m.sent_at)}
        {m.direction === 'out' ? ` · ${TICKS[m.status] ?? m.status}` : ''}
      </Text>
      {m.status === 'failed' && (
        <Pressable onPress={() => retry(m)}>
          <Text style={styles.error}>{m.error} Tap to retry.</Text>
        </Pressable>
      )}
    </View>
  )

  return (
    <KeyboardAvoidingView style={styles.screen} behavior="padding">
      <View style={styles.header}>
        <Pressable onPress={onBack} accessibilityLabel="Back to chats" hitSlop={12}>
          <MaterialCommunityIcons name="arrow-left" size={24} color={colors.textStrong} />
        </Pressable>
        <View style={{ flex: 1 }}>
          <Text style={styles.name} numberOfLines={1}>{chat ? title(chat) : 'Loading…'}</Text>
          <Text style={styles.small}>{offline ? 'Not updating. Check the connection.' : [chat && channelName(chat.channel), chat?.phone].filter(Boolean).join(' · ')}</Text>
        </View>
        <Chip label="Lead" active={showDetails} onPress={() => setShowDetails(!showDetails)} />
      </View>

      {showDetails && chat ? (
        <ScrollView contentContainerStyle={styles.details} keyboardShouldPersistTaps="handled">
          {chat.customer
            ? <Text style={styles.body}>Customer: {chat.customer.name}</Text>
            : (
              <>
                {needsPhone(chat) && (
                  <>
                    <Input label="Name" value={linkName} onChangeText={setLinkName} placeholder={chat.name ?? ''} />
                    <Input label="Phone" value={linkPhone} onChangeText={setLinkPhone} placeholder="01712345678" keyboardType="phone-pad" />
                  </>
                )}
                <Button label={needsPhone(chat) ? 'Link customer' : 'Create customer'} variant="secondary" disabled={busy} onPress={createCustomer} />
              </>
            )}
          <View style={styles.wrap}>
            <Chip label="Not a lead" active={!leadStatus} onPress={() => setLeadStatus('')} />
            {LEAD_STATUSES.map((status) => (
              <Chip key={status} label={status} active={leadStatus === status} onPress={() => setLeadStatus(status)} />
            ))}
          </View>
          <Input label="Follow-up date (YYYY-MM-DD)" value={followupAt} onChangeText={setFollowupAt} placeholder="2026-12-25" keyboardType="numbers-and-punctuation" />
          <Input label="Note" value={leadNote} onChangeText={setLeadNote} multiline />
          <Button label="Save lead" disabled={busy} onPress={saveLead} />
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
            <View style={{ flex: 1 }}>
              <Text>Customer agreed to receive offers</Text>
              {chat.marketing_opt_in && (
                <Text style={styles.muted}>{chat.marketing_opt_in_source === 'delivery_form' ? 'via delivery form' : 'recorded by staff'}</Text>
              )}
              <Text style={styles.muted}>Recording only. Nothing is sent automatically.</Text>
            </View>
            <Switch value={chat.marketing_opt_in} disabled={busy} onValueChange={setMarketing} />
          </View>
        </ScrollView>
      ) : (
        <>
          <FlatList
            inverted
            data={messages}
            keyExtractor={(m) => String(m.id)}
            renderItem={renderMessage}
            onEndReached={() => {
              if (hasOlder) load(messages[messages.length - 1]?.id).catch(() => {})
            }}
          />

          {chat?.window_open && (
            <View>
              {file && (
                <Pressable onPress={() => setFile(null)}>
                  <Text style={styles.muted}>{file.name} (tap to remove)</Text>
                </Pressable>
              )}
              <View style={styles.composer}>
                <Pressable onPress={attach} accessibilityLabel="Attach a file" hitSlop={8}>
                  <MaterialCommunityIcons name="paperclip" size={24} color={colors.textStrong} />
                </Pressable>
                <TextInput
                  style={styles.input}
                  value={text}
                  onChangeText={setText}
                  multiline
                  maxLength={4096}
                  placeholder="Type a reply"
                  placeholderTextColor={colors.textMuted}
                />
                <Button label="Send" disabled={busy || (!text.trim() && !file)} onPress={send} />
              </View>
            </View>
          )}

          {chat && !chat.window_open && !chat.supports_templates && (
            <Text style={styles.muted}>The reply window has closed. You can answer when the customer writes again.</Text>
          )}

          {chat && !chat.window_open && chat.supports_templates && (
            <ScrollView style={styles.templates}>
              <Text style={styles.muted}>More than 24 hours since the customer wrote, so only an approved template can be sent.</Text>
              {templates?.length === 0 && <Text style={styles.muted}>No approved templates without variables.</Text>}
              {templates?.map((t) => (
                <Pressable key={`${t.name}-${t.language}`} style={styles.row} disabled={busy} onPress={() => sendTemplate(t)}>
                  <Text style={styles.link}>Send “{t.name}” ({t.language})</Text>
                  <Text style={styles.muted}>{t.body}</Text>
                </Pressable>
              ))}
            </ScrollView>
          )}
        </>
      )}
    </KeyboardAvoidingView>
  )
}

function createStyles(colors: ThemeColors) {
  return StyleSheet.create({
    screen: { flex: 1, backgroundColor: colors.bg, paddingHorizontal: 16, paddingTop: 12, gap: 8 },
    heading: { fontSize: 28, fontWeight: '800', color: colors.textStrong },
    header: { flexDirection: 'row', alignItems: 'center', gap: 12 },
    chips: { flexGrow: 0 },
    chipsRow: { gap: 8 },
    wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
    chip: { borderWidth: 1, borderColor: colors.border, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 8 },
    chipActive: { backgroundColor: colors.brand, borderColor: colors.brand },
    chipText: { color: colors.textStrong, textTransform: 'capitalize' },
    chipTextActive: { color: colors.onBrand, fontWeight: '700' },
    row: { paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: colors.border, gap: 2 },
    rowTop: { flexDirection: 'row', alignItems: 'center', gap: 8 },
    name: { flexShrink: 1, fontSize: 16, fontWeight: '700', color: colors.textStrong },
    due: { fontSize: 12, color: colors.danger, fontWeight: '700' },
    badge: { fontSize: 12, color: colors.textMuted, textTransform: 'capitalize' },
    unread: { marginLeft: 'auto', backgroundColor: colors.brand, color: colors.onBrand, borderRadius: 999, paddingHorizontal: 8, fontWeight: '700' },
    body: { color: colors.text, fontSize: 15 },
    muted: { color: colors.textMuted, fontSize: 14 },
    small: { color: colors.textMuted, fontSize: 11 },
    error: { color: colors.danger, fontSize: 12 },
    link: { color: colors.brand, fontWeight: '700' },
    bubble: { maxWidth: '82%', borderRadius: 16, padding: 10, marginVertical: 4, gap: 4 },
    bubbleIn: { alignSelf: 'flex-start', backgroundColor: colors.bgMuted },
    bubbleOut: { alignSelf: 'flex-end', backgroundColor: colors.bgElevated, borderWidth: 1, borderColor: colors.border },
    photo: { width: 220, height: 220, borderRadius: 12 },
    composer: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, paddingVertical: 8 },
    input: { flex: 1, maxHeight: 120, borderWidth: 1, borderColor: colors.border, borderRadius: 16, paddingHorizontal: 12, paddingVertical: 8, color: colors.text },
    templates: { flexGrow: 0, maxHeight: 240 },
    details: { gap: 12, paddingBottom: 24 },
  })
}
