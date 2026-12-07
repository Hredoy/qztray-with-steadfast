import { useEffect } from 'react'
import { Platform } from 'react-native'
import { Camera } from 'expo-camera'
import * as Notifications from 'expo-notifications'

// Asks for any runtime permission the app uses that has not been granted yet.
// Permissions the user already denied permanently (canAskAgain = false) are skipped,
// since the OS would not show a prompt anyway.
export async function requestMissingPermissions() {
  try {
    const camera = await Camera.getCameraPermissionsAsync()
    if (!camera.granted && camera.canAskAgain) {
      await Camera.requestCameraPermissionsAsync()
    }
  } catch {}

  try {
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('default', {
        name: 'General',
        importance: Notifications.AndroidImportance.DEFAULT,
      })
    }
    const notifications = await Notifications.getPermissionsAsync()
    if (!notifications.granted && notifications.canAskAgain) {
      await Notifications.requestPermissionsAsync()
    }
  } catch {}
}

export function usePermissionsOnLaunch() {
  useEffect(() => {
    requestMissingPermissions()
  }, [])
}
