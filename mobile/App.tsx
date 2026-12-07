import React from 'react'
import { StatusBar } from 'expo-status-bar'

import { AuthProvider, useAuth } from './src/AuthContext'
import { HomeScreen } from './src/screens/HomeScreen'
import { LoginScreen } from './src/screens/LoginScreen'
import { usePermissionsOnLaunch } from './src/permissions'
import { ThemeProvider, useTheme } from './src/theme'
import { ToastProvider } from './src/Toast'

function Root() {
  const { initializing, token } = useAuth()
  const { resolvedTheme } = useTheme()

  usePermissionsOnLaunch()

  if (initializing) {
    return null
  }

  return (
    <>
      <StatusBar style={resolvedTheme === 'dark' ? 'light' : 'dark'} />
      {token ? <HomeScreen /> : <LoginScreen />}
    </>
  )
}

export default function App() {
  return (
    <ThemeProvider>
      <ToastProvider>
        <AuthProvider>
          <Root />
        </AuthProvider>
      </ToastProvider>
    </ThemeProvider>
  )
}
