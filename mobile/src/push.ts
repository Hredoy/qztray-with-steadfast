import * as Notifications from 'expo-notifications'

import appConfig from '../app.json'
import { apiRequest } from './api'

// Without this a notification that arrives while the app is open is not shown.
Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldPlaySound: true,
    shouldSetBadge: false,
  }),
})

/** Tells the server where to send this device's inbox notifications. Silent: the inbox works without it. */
export async function registerPushToken(authToken: string): Promise<void> {
  try {
    const { data } = await Notifications.getExpoPushTokenAsync({ projectId: appConfig.expo.extra.eas.projectId })
    await apiRequest('/push-token', { method: 'POST', token: authToken, body: { token: data } })
  } catch (error) {
    console.warn('Push registration failed', error)
  }
}
