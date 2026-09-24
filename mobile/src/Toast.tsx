import React, { createContext, useCallback, useContext, useRef, useState } from 'react'
import { Animated, StyleSheet, Text, View } from 'react-native'

import { useTheme } from './theme'

type ToastType = 'success' | 'error' | 'info'

type ToastState = {
  id: number
  type: ToastType
  title: string
  message?: string
}

type ToastContextValue = {
  show: (type: ToastType, title: string, message?: string) => void
  success: (title: string, message?: string) => void
  error: (title: string, message?: string) => void
  info: (title: string, message?: string) => void
}

const ToastContext = createContext<ToastContextValue | null>(null)

const DISPLAY_MS = 3200

export function ToastProvider({ children }: { children: React.ReactNode }) {
  const { colors } = useTheme()
  const [toast, setToast] = useState<ToastState | null>(null)
  const opacity = useRef(new Animated.Value(0)).current
  const translateY = useRef(new Animated.Value(-16)).current
  const hideTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const idRef = useRef(0)

  const dismiss = useCallback(() => {
    Animated.parallel([
      Animated.timing(opacity, { toValue: 0, duration: 180, useNativeDriver: true }),
      Animated.timing(translateY, { toValue: -16, duration: 180, useNativeDriver: true }),
    ]).start(() => setToast(null))
  }, [opacity, translateY])

  const show = useCallback(
    (type: ToastType, title: string, message?: string) => {
      if (hideTimer.current) {
        clearTimeout(hideTimer.current)
      }

      idRef.current += 1
      setToast({ id: idRef.current, type, title, message })
      opacity.setValue(0)
      translateY.setValue(-16)

      Animated.parallel([
        Animated.timing(opacity, { toValue: 1, duration: 200, useNativeDriver: true }),
        Animated.timing(translateY, { toValue: 0, duration: 200, useNativeDriver: true }),
      ]).start()

      hideTimer.current = setTimeout(dismiss, DISPLAY_MS)
    },
    [dismiss, opacity, translateY],
  )

  const value: ToastContextValue = {
    show,
    success: (title, message) => show('success', title, message),
    error: (title, message) => show('error', title, message),
    info: (title, message) => show('info', title, message),
  }

  const toneColor = toast?.type === 'error' ? colors.danger : toast?.type === 'info' ? colors.brand : colors.success

  return (
    <ToastContext.Provider value={value}>
      {children}
      {toast ? (
        <Animated.View
          pointerEvents="none"
          style={[
            styles.wrap,
            {
              opacity,
              transform: [{ translateY }],
            },
          ]}
        >
          <View style={[styles.card, { backgroundColor: colors.bgElevated, borderColor: toneColor }]}>
            <View style={[styles.dot, { backgroundColor: toneColor }]} />
            <View style={styles.textWrap}>
              <Text style={[styles.title, { color: colors.textStrong }]}>{toast.title}</Text>
              {toast.message ? <Text style={[styles.message, { color: colors.textMuted }]}>{toast.message}</Text> : null}
            </View>
          </View>
        </Animated.View>
      ) : null}
    </ToastContext.Provider>
  )
}

export function useToast() {
  const context = useContext(ToastContext)

  if (!context) {
    throw new Error('useToast must be used within ToastProvider')
  }

  return context
}

const styles = StyleSheet.create({
  wrap: {
    position: 'absolute',
    top: 0,
    left: 0,
    right: 0,
    paddingTop: 56,
    paddingHorizontal: 16,
    zIndex: 999,
  },
  card: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
    borderRadius: 16,
    borderWidth: 1,
    padding: 14,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 6 },
    shadowOpacity: 0.18,
    shadowRadius: 12,
    elevation: 6,
  },
  dot: {
    width: 8,
    height: 8,
    borderRadius: 4,
    marginTop: 6,
  },
  textWrap: {
    flex: 1,
    gap: 2,
  },
  title: {
    fontSize: 14,
    fontWeight: '700',
  },
  message: {
    fontSize: 13,
    lineHeight: 18,
  },
})
