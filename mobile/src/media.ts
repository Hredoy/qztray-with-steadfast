import * as DocumentPicker from 'expo-document-picker'

import { API_BASE_URL } from './config'

export const ORIGIN = API_BASE_URL.replace(/\/api\/mobile\/?$/, '')

/** The server may answer with a path or a full address. */
export const absolute = (url: string) => (url.startsWith('http') ? url : `${ORIGIN}${url}`)

/** The server's copy of a picture at roughly the size it is shown, so the phone downloads no more than that. */
export const thumb = (url: string, width: 256 | 384 | 960) => absolute(url).replace('/storage/', `/img/${width}/`)

/** Picks files and puts them in an upload body under `field`. Null when the person backs out. */
export async function pickUpload(field: string, type: string | string[], multiple = false): Promise<FormData | null> {
  const result = await DocumentPicker.getDocumentAsync({ type, multiple, copyToCacheDirectory: true })
  if (result.canceled) return null

  const form = new FormData()
  result.assets.forEach((a) => form.append(multiple ? `${field}[]` : field, { uri: a.uri, name: a.name, type: a.mimeType ?? 'application/octet-stream' } as unknown as Blob))

  return form
}

export const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']

export const errorText = (e: unknown) => (e instanceof Error ? e.message : 'Try again.')
