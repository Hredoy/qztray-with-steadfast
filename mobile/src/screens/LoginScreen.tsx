import React, { useState } from 'react'
import { StyleSheet, Text, View } from 'react-native'

import { useAuth } from '../AuthContext'
import { Button, Card, Input } from '../components'
import { ThemeColors, useTheme } from '../theme'
import { useToast } from '../Toast'

export function LoginScreen() {
  const { signIn } = useAuth()
  const { colors } = useTheme()
  const toast = useToast()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [loading, setLoading] = useState(false)
  const styles = createStyles(colors)

  const submit = async () => {
    try {
      setLoading(true)
      await signIn(email, password)
    } catch (error) {
      toast.error('Login failed', error instanceof Error ? error.message : 'Please try again.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <View style={styles.shell}>
      <View style={styles.hero}>
        <Text style={styles.kicker}>Scoopy Sheet X Happy Pixel</Text>
        <Text style={styles.title}>Operations, stock, invoices, and delivery from one Android app.</Text>
      </View>

      <Card style={styles.card}>
        <Input label="Email" value={email} onChangeText={setEmail} keyboardType="email-address" />
        <Input label="Password" value={password} onChangeText={setPassword} secureTextEntry />
        <Button label={loading ? 'Signing in...' : 'Sign in'} onPress={submit} disabled={loading} />
      </Card>
    </View>
  )
}

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
    shell: {
      flex: 1,
      backgroundColor: colors.bg,
      padding: 24,
      justifyContent: 'center',
      gap: 24,
    },
    hero: {
      gap: 12,
    },
    kicker: {
      color: colors.brand,
      fontSize: 14,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 1.4,
    },
    title: {
      color: colors.textStrong,
      fontSize: 34,
      lineHeight: 42,
      fontWeight: '900',
    },
    card: {
      gap: 18,
    },
  })
