import React, { useEffect, useState } from 'react'
import {
  ActivityIndicator,
  Modal,
  Pressable,
  ScrollView,
  StyleProp,
  StyleSheet,
  Text,
  TextInput,
  View,
  ViewStyle,
} from 'react-native'

import { BarcodeScanner } from './BarcodeScanner'
import { ThemeColors, useTheme } from './theme'
import type { SelectOption } from './types'

function createStyles(colors: ThemeColors) {
  return StyleSheet.create({
    screen: { flex: 1, backgroundColor: colors.bg },
    screenContent: { padding: 20, paddingBottom: 120, gap: 16 },
    screenHeader: { flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 12 },
    title: { fontSize: 28, fontWeight: '800', color: colors.textStrong },
    subtitle: { marginTop: 4, color: colors.textMuted, fontSize: 14 },
    sectionHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
    sectionTitle: { fontSize: 18, fontWeight: '700', color: colors.textStrong },
    card: {
      backgroundColor: colors.bgElevated,
      borderRadius: 24,
      borderWidth: 1,
      borderColor: colors.border,
      padding: 16,
      gap: 12,
      shadowColor: colors.shadow,
      shadowOffset: { width: 0, height: 10 },
      shadowOpacity: 0.16,
      shadowRadius: 18,
      elevation: 3,
    },
    button: {
      borderRadius: 16,
      paddingHorizontal: 16,
      paddingVertical: 12,
      alignItems: 'center',
    },
    buttonPrimary: { backgroundColor: colors.brand },
    buttonSecondary: {
      backgroundColor: colors.bgMuted,
      borderWidth: 1,
      borderColor: colors.border,
    },
    buttonDanger: { backgroundColor: colors.danger },
    buttonDisabled: { opacity: 0.5 },
    buttonLabel: { color: colors.onBrand, fontWeight: '700', fontSize: 14 },
    inputWrap: { gap: 8, width: '100%' },
    inputLabel: { color: colors.textStrong, fontWeight: '700', fontSize: 14 },
    input: {
      width: '100%',
      minHeight: 54,
      backgroundColor: colors.bgElevated,
      borderRadius: 14,
      borderWidth: 1.5,
      borderColor: colors.border,
      paddingHorizontal: 16,
      paddingVertical: 14,
      fontSize: 16,
      color: colors.textStrong,
    },
    inputFocused: { borderColor: colors.brand },
    inputMultiline: { minHeight: 110, paddingTop: 14, textAlignVertical: 'top' },
    inputRow: { flexDirection: 'row', alignItems: 'stretch', gap: 8, width: '100%' },
    scanButton: {
      minHeight: 54,
      paddingHorizontal: 18,
      borderRadius: 14,
      backgroundColor: colors.brand,
      alignItems: 'center',
      justifyContent: 'center',
    },
    selectRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
    selectChevron: { color: colors.textMuted, fontSize: 14 },
    keyValue: { gap: 4 },
    keyLabel: { color: colors.textMuted, fontSize: 12, textTransform: 'uppercase' },
    keyValueText: { color: colors.text, fontSize: 15, fontWeight: '600' },
    loadingCard: { alignItems: 'center', justifyContent: 'center', minHeight: 120 },
    emptyTitle: { color: colors.textStrong, fontWeight: '700', fontSize: 16 },
    emptySubtitle: { color: colors.textMuted, lineHeight: 20 },
    modalShell: { flex: 1, backgroundColor: colors.bg },
    modalHeader: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      padding: 20,
      paddingTop: 64,
      borderBottomWidth: 1,
      borderBottomColor: colors.border,
      backgroundColor: colors.bgElevated,
    },
    modalTitle: { fontSize: 22, fontWeight: '800', color: colors.textStrong },
    modalContent: { padding: 20, gap: 16, paddingBottom: 64 },
    grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
    statCard: { width: '47%' },
    statLabel: { color: colors.textMuted, fontSize: 13 },
    statValue: { color: colors.brandStrong, fontWeight: '800', fontSize: 22 },
    selectInput: { justifyContent: 'center' },
    selectValue: { color: colors.textStrong, fontSize: 15, fontWeight: '600' },
    selectPlaceholder: { color: colors.textMuted, fontSize: 15 },
    selectOverlay: { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'flex-end' },
    selectSheet: {
      backgroundColor: colors.bgElevated,
      borderTopLeftRadius: 24,
      borderTopRightRadius: 24,
      padding: 20,
      gap: 12,
      maxHeight: '80%',
    },
    selectList: { maxHeight: 320 },
    selectOption: {
      paddingVertical: 12,
      paddingHorizontal: 4,
      borderBottomWidth: 1,
      borderBottomColor: colors.border,
    },
    selectOptionLabel: { color: colors.textStrong, fontSize: 15, fontWeight: '600' },
    selectOptionSubtitle: { color: colors.textMuted, fontSize: 13, marginTop: 2 },
  })
}

export function Screen({
  title,
  subtitle,
  children,
  right,
}: {
  title: string
  subtitle?: string
  children: React.ReactNode
  right?: React.ReactNode
}) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <ScrollView style={styles.screen} contentContainerStyle={styles.screenContent}>
      <View style={styles.screenHeader}>
        <View style={{ flex: 1 }}>
          <Text style={styles.title}>{title}</Text>
          {subtitle ? <Text style={styles.subtitle}>{subtitle}</Text> : null}
        </View>
        {right}
      </View>
      {children}
    </ScrollView>
  )
}

export function Card({
  children,
  style,
}: {
  children: React.ReactNode
  style?: StyleProp<ViewStyle>
}) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return <View style={[styles.card, style]}>{children}</View>
}

export function Button({
  label,
  onPress,
  variant = 'primary',
  disabled,
}: {
  label: string
  onPress: () => void
  variant?: 'primary' | 'secondary' | 'danger'
  disabled?: boolean
}) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <Pressable
      onPress={onPress}
      disabled={disabled}
      style={[
        styles.button,
        variant === 'primary' && styles.buttonPrimary,
        variant === 'secondary' && styles.buttonSecondary,
        variant === 'danger' && styles.buttonDanger,
        disabled && styles.buttonDisabled,
      ]}
    >
      <Text
        style={[
          styles.buttonLabel,
          variant === 'secondary' && { color: colors.text },
        ]}
      >
        {label}
      </Text>
    </Pressable>
  )
}

export function Input({
  label,
  value,
  onChangeText,
  multiline,
  keyboardType,
  secureTextEntry,
  placeholder,
  scannable,
}: {
  label: string
  value: string
  onChangeText: (value: string) => void
  multiline?: boolean
  keyboardType?: 'default' | 'numeric' | 'email-address' | 'phone-pad'
  secureTextEntry?: boolean
  placeholder?: string
  /** Shows a Scan button that fills the field from the camera. */
  scannable?: boolean
}) {
  const { colors } = useTheme()
  const styles = createStyles(colors)
  const [scanning, setScanning] = useState(false)
  const [focused, setFocused] = useState(false)

  return (
    <View style={styles.inputWrap}>
      <Text style={styles.inputLabel}>{label}</Text>
      <View style={styles.inputRow}>
      <TextInput
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        placeholderTextColor={colors.textMuted}
        multiline={multiline}
        secureTextEntry={secureTextEntry}
        keyboardType={keyboardType}
        onFocus={() => setFocused(true)}
        onBlur={() => setFocused(false)}
        style={[styles.input, multiline && styles.inputMultiline, focused && styles.inputFocused, scannable && { flex: 1, width: undefined }]}
      />
      {scannable ? (
        <Pressable onPress={() => setScanning(true)} style={styles.scanButton}>
          <Text style={{ color: colors.onBrand, fontWeight: '700' }}>Scan</Text>
        </Pressable>
      ) : null}
      </View>
      {scannable ? (
        <BarcodeScanner visible={scanning} onClose={() => setScanning(false)} onScanned={(code) => { setScanning(false); onChangeText(code) }} />
      ) : null}
    </View>
  )
}

export function SelectField({
  label,
  placeholder = 'Tap to search…',
  value,
  options,
  loading,
  disabled,
  remote,
  onQueryChange,
  onOpen,
  onSelect,
}: {
  label: string
  placeholder?: string
  value?: SelectOption | null
  options: SelectOption[]
  loading?: boolean
  disabled?: boolean
  remote?: boolean
  onQueryChange?: (query: string) => void
  onOpen?: () => void
  onSelect: (option: SelectOption) => void
}) {
  const { colors } = useTheme()
  const styles = createStyles(colors)
  const [visible, setVisible] = useState(false)
  const [query, setQuery] = useState('')

  const open = () => {
    if (disabled) {
      return
    }
    setQuery('')
    setVisible(true)
    onOpen?.()
  }

  useEffect(() => {
    if (!visible || !remote) {
      return
    }

    const timer = setTimeout(() => onQueryChange?.(query), 300)
    return () => clearTimeout(timer)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [query, visible, remote])

  const filtered = remote
    ? options
    : options.filter((option) => option.label.toLowerCase().includes(query.toLowerCase()))

  return (
    <View style={styles.inputWrap}>
      <Text style={styles.inputLabel}>{label}</Text>
      <Pressable style={[styles.input, styles.selectInput, disabled && styles.buttonDisabled]} onPress={open}>
        <View style={styles.selectRow}>
          <Text style={[value ? styles.selectValue : styles.selectPlaceholder, { flex: 1 }]} numberOfLines={1}>
            {value ? value.label : placeholder}
          </Text>
          <Text style={styles.selectChevron}>▼</Text>
        </View>
      </Pressable>

      <Modal visible={visible} animationType="slide" transparent onRequestClose={() => setVisible(false)}>
        <Pressable style={styles.selectOverlay} onPress={() => setVisible(false)}>
          <Pressable style={styles.selectSheet} onPress={() => {}}>
            <Text style={styles.modalTitle}>{label}</Text>
            <TextInput
              value={query}
              onChangeText={setQuery}
              placeholder="Type to search…"
              placeholderTextColor={colors.textMuted}
              style={styles.input}
              autoFocus
            />
            {loading ? (
              <ActivityIndicator color={colors.brand} style={{ marginVertical: 16 }} />
            ) : (
              <ScrollView style={styles.selectList} keyboardShouldPersistTaps="handled">
                {filtered.length ? (
                  filtered.map((option) => (
                    <Pressable
                      key={option.value}
                      style={styles.selectOption}
                      onPress={() => {
                        onSelect(option)
                        setVisible(false)
                      }}
                    >
                      <Text style={styles.selectOptionLabel}>{option.label}</Text>
                      {option.subtitle ? <Text style={styles.selectOptionSubtitle}>{option.subtitle}</Text> : null}
                    </Pressable>
                  ))
                ) : (
                  <Text style={styles.emptySubtitle}>No results found.</Text>
                )}
              </ScrollView>
            )}
            <Button label="Close" variant="secondary" onPress={() => setVisible(false)} />
          </Pressable>
        </Pressable>
      </Modal>
    </View>
  )
}

export function SectionTitle({ title, action }: { title: string; action?: React.ReactNode }) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <View style={styles.sectionHeader}>
      <Text style={styles.sectionTitle}>{title}</Text>
      {action}
    </View>
  )
}

export function KeyValue({ label, value }: { label: string; value: string }) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <View style={styles.keyValue}>
      <Text style={styles.keyLabel}>{label}</Text>
      <Text style={styles.keyValueText}>{value}</Text>
    </View>
  )
}

export function LoadingCard() {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <Card style={styles.loadingCard}>
      <ActivityIndicator color={colors.brand} />
    </Card>
  )
}

export function EmptyState({ title, subtitle }: { title: string; subtitle: string }) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <Card>
      <Text style={styles.emptyTitle}>{title}</Text>
      <Text style={styles.emptySubtitle}>{subtitle}</Text>
    </Card>
  )
}

export function AppModal({
  visible,
  title,
  onClose,
  children,
}: {
  visible: boolean
  title: string
  onClose: () => void
  children: React.ReactNode
}) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <Modal visible={visible} animationType="slide" presentationStyle="fullScreen" onRequestClose={onClose}>
      <View style={styles.modalShell}>
        <View style={styles.modalHeader}>
          <Text style={styles.modalTitle}>{title}</Text>
          <Button label="Close" variant="secondary" onPress={onClose} />
        </View>
        <ScrollView style={{ flex: 1 }} contentContainerStyle={styles.modalContent} keyboardShouldPersistTaps="handled" nestedScrollEnabled>{children}</ScrollView>
      </View>
    </Modal>
  )
}

export function StatGrid({
  stats,
}: {
  stats: Array<{ label: string; value: string; tone?: 'brand' | 'accent' | 'success' }>
}) {
  const { colors } = useTheme()
  const styles = createStyles(colors)

  return (
    <View style={styles.grid}>
      {stats.map((item) => (
        <Card key={item.label} style={styles.statCard}>
          <Text style={styles.statLabel}>{item.label}</Text>
          <Text
            style={[
              styles.statValue,
              item.tone === 'accent' && { color: colors.accent },
              item.tone === 'success' && { color: colors.success },
            ]}
          >
            {item.value}
          </Text>
        </Card>
      ))}
    </View>
  )
}
