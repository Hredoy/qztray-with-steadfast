import AsyncStorage from '@react-native-async-storage/async-storage'
import React, { createContext, useContext, useEffect, useMemo, useState } from 'react'

import { apiRequest } from './api'
import type { User } from './types'

type AuthContextValue = {
  token: string | null
  user: User | null
  initializing: boolean
  signIn: (email: string, password: string) => Promise<void>
  signOut: () => Promise<void>
  refreshUser: () => Promise<void>
}

const AuthContext = createContext<AuthContextValue | null>(null)

const TOKEN_KEY = 'scoopy.mobile.token'

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [token, setToken] = useState<string | null>(null)
  const [user, setUser] = useState<User | null>(null)
  const [initializing, setInitializing] = useState(true)

  useEffect(() => {
    const bootstrap = async () => {
      const storedToken = await AsyncStorage.getItem(TOKEN_KEY)

      if (storedToken) {
        setToken(storedToken)
        try {
          const result = await apiRequest<{ user: User }>('/auth/me', { token: storedToken })
          setUser(result.user)
        } catch {
          await AsyncStorage.removeItem(TOKEN_KEY)
          setToken(null)
        }
      }

      setInitializing(false)
    }

    bootstrap()
  }, [])

  const value = useMemo<AuthContextValue>(
    () => ({
      token,
      user,
      initializing,
      signIn: async (email, password) => {
        const result = await apiRequest<{ token: string; user: User }>('/auth/login', {
          method: 'POST',
          body: { email, password, device_name: 'android-app' },
        })

        await AsyncStorage.setItem(TOKEN_KEY, result.token)
        setToken(result.token)
        setUser(result.user)
      },
      signOut: async () => {
        if (token) {
          try {
            await apiRequest('/auth/logout', { method: 'POST', token })
          } catch {
            // Best-effort token revoke.
          }
        }

        await AsyncStorage.removeItem(TOKEN_KEY)
        setToken(null)
        setUser(null)
      },
      refreshUser: async () => {
        if (!token) {
          return
        }

        const result = await apiRequest<{ user: User }>('/auth/me', { token })
        setUser(result.user)
      },
    }),
    [initializing, token, user],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const context = useContext(AuthContext)

  if (!context) {
    throw new Error('useAuth must be used within AuthProvider')
  }

  return context
}
