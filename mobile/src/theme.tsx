import AsyncStorage from '@react-native-async-storage/async-storage'
import React, { createContext, useContext, useEffect, useMemo, useState } from 'react'
import { ColorSchemeName, useColorScheme } from 'react-native'

export type ThemeMode = 'system' | 'light' | 'dark'
export type ResolvedTheme = 'light' | 'dark'

const STORAGE_KEY = 'vamiro.mobile.theme-mode'

const lightColors = {
  bg: '#f7f9fc',
  bgElevated: '#ffffff',
  bgMuted: '#eef2f7',
  text: '#20242d',
  textStrong: '#12161f',
  textMuted: '#6c7485',
  border: '#d8dfeb',
  brand: '#1c7ed6',
  brandStrong: '#0b4f8a',
  accent: '#ffb703',
  success: '#1f9d63',
  danger: '#d9485f',
  onBrand: '#ffffff',
  shadow: '#0d1b2a',
} as const

const darkColors = {
  bg: '#0e141b',
  bgElevated: '#151d27',
  bgMuted: '#1d2733',
  text: '#dde5f1',
  textStrong: '#f8fbff',
  textMuted: '#98a7ba',
  border: '#2b3948',
  brand: '#4ea1f3',
  brandStrong: '#9fd0ff',
  accent: '#ffc857',
  success: '#48c78e',
  danger: '#ff7188',
  onBrand: '#07121d',
  shadow: '#000000',
} as const

export type ThemeColors = Record<keyof typeof lightColors, string>

type ThemeContextValue = {
  mode: ThemeMode
  resolvedTheme: ResolvedTheme
  colors: ThemeColors
  setMode: (mode: ThemeMode) => Promise<void>
}

const ThemeContext = createContext<ThemeContextValue | null>(null)

function resolveTheme(mode: ThemeMode, systemScheme: ColorSchemeName): ResolvedTheme {
  if (mode === 'system') {
    return systemScheme === 'dark' ? 'dark' : 'light'
  }

  return mode
}

export function ThemeProvider({ children }: { children: React.ReactNode }) {
  const systemScheme = useColorScheme()
  const [mode, setModeState] = useState<ThemeMode>('system')
  const [loaded, setLoaded] = useState(false)

  useEffect(() => {
    const load = async () => {
      const stored = await AsyncStorage.getItem(STORAGE_KEY)
      if (stored === 'light' || stored === 'dark' || stored === 'system') {
        setModeState(stored)
      }
      setLoaded(true)
    }

    load()
  }, [])

  const setMode = async (nextMode: ThemeMode) => {
    setModeState(nextMode)
    await AsyncStorage.setItem(STORAGE_KEY, nextMode)
  }

  const value = useMemo<ThemeContextValue>(() => {
    const resolvedTheme = resolveTheme(mode, systemScheme)

    return {
      mode,
      resolvedTheme,
      colors: resolvedTheme === 'dark' ? darkColors : lightColors,
      setMode,
    }
  }, [mode, systemScheme])

  if (!loaded) {
    return null
  }

  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>
}

export function useTheme() {
  const context = useContext(ThemeContext)

  if (!context) {
    throw new Error('useTheme must be used within ThemeProvider')
  }

  return context
}
