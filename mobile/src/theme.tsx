import AsyncStorage from '@react-native-async-storage/async-storage'
import React, { createContext, useContext, useEffect, useMemo, useState } from 'react'
import { ColorSchemeName, useColorScheme } from 'react-native'

export type ThemeMode = 'system' | 'light' | 'dark'
export type ResolvedTheme = 'light' | 'dark'

const STORAGE_KEY = 'vamiro.mobile.theme-mode'

const lightColors = {
  bg: '#fffafc',
  bgElevated: '#ffffff',
  bgMuted: '#fdeef5',
  text: '#3b1712',
  textStrong: '#2a0f0b',
  textMuted: '#7d5a57',
  border: '#f5dbe7',
  brand: '#c2246b',
  brandStrong: '#8f1a4f',
  accent: '#ff94c8',
  success: '#1f9d63',
  danger: '#d9485f',
  onBrand: '#ffffff',
  shadow: '#3b1712',
} as const

const darkColors = {
  bg: '#1a100f',
  bgElevated: '#241615',
  bgMuted: '#32201f',
  text: '#f6e3e9',
  textStrong: '#fff5f8',
  textMuted: '#caaaaa',
  border: '#46302f',
  brand: '#ff94c8',
  brandStrong: '#ffc2df',
  accent: '#fac09a',
  success: '#48c78e',
  danger: '#ff7188',
  onBrand: '#3b1712',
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
