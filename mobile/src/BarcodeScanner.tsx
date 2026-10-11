import { CameraView, useCameraPermissions } from 'expo-camera'
import React, { useRef, useState } from 'react'
import { Modal, Pressable, Text, View } from 'react-native'

import { Button } from './components'

const btn = { backgroundColor: 'rgba(0,0,0,0.6)', paddingHorizontal: 14, paddingVertical: 10, borderRadius: 20, minWidth: 44, alignItems: 'center' as const }
const btnText = { color: '#fff', fontWeight: '700' as const }

// Full-screen camera that reads one barcode / QR code, then closes. Same job as the web scanner.
export function BarcodeScanner({ visible, onScanned, onClose }: { visible: boolean; onScanned: (code: string) => void; onClose: () => void }) {
  const [permission, requestPermission] = useCameraPermissions()
  const done = useRef(false)
  const [zoom, setZoom] = useState(0) // 0..1, expo-camera's normalised zoom
  const [focusTick, setFocusTick] = useState(0) // tap the preview to re-run autofocus
  const step = (d: number) => setZoom((z) => Math.min(1, Math.max(0, Math.round((z + d) * 100) / 100)))

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose} onShow={() => { done.current = false; setZoom(0) }}>
      <View style={{ flex: 1, backgroundColor: '#000' }}>
        {permission?.granted ? (
          <CameraView
            key={focusTick}
            style={{ flex: 1 }}
            facing="back"
            autofocus="on"
            zoom={zoom}
            barcodeScannerSettings={{ barcodeTypes: ['ean13', 'ean8', 'upc_a', 'upc_e', 'code128', 'code39', 'code93', 'itf14', 'qr'] }}
            onBarcodeScanned={({ data }) => {
              if (done.current || !data) return
              done.current = true
              onScanned(data)
            }}
          />
        ) : (
          <View style={{ flex: 1, justifyContent: 'center', padding: 24, gap: 12 }}>
            <Text style={{ color: '#fff', fontSize: 16, textAlign: 'center' }}>Camera access is needed to scan barcodes.</Text>
            <Button label="Allow camera" onPress={requestPermission} />
          </View>
        )}
        <Pressable onPress={() => setFocusTick((t) => t + 1)} style={{ position: 'absolute', top: 100, bottom: 160, left: 0, right: 0 }} />
        <View style={{ position: 'absolute', bottom: 90, width: '100%', flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 10 }}>
          <Pressable onPress={() => step(-0.1)} style={btn}><Text style={btnText}>−</Text></Pressable>
          {[0, 0.25, 0.5].map((z, i) => (
            <Pressable key={z} onPress={() => setZoom(z)} style={[btn, Math.abs(zoom - z) < 0.05 && { backgroundColor: '#fff' }]}>
              <Text style={[btnText, Math.abs(zoom - z) < 0.05 && { color: '#000' }]}>{['1x', '2x', '4x'][i]}</Text>
            </Pressable>
          ))}
          <Pressable onPress={() => step(0.1)} style={btn}><Text style={btnText}>+</Text></Pressable>
          <Pressable onPress={() => setFocusTick((t) => t + 1)} style={btn}><Text style={btnText}>Focus</Text></Pressable>
        </View>
        <Pressable onPress={onClose} style={{ position: 'absolute', top: 44, right: 16, backgroundColor: 'rgba(0,0,0,0.6)', paddingHorizontal: 16, paddingVertical: 10, borderRadius: 20 }}>
          <Text style={{ color: '#fff', fontWeight: '600' }}>Close</Text>
        </Pressable>
        <Text style={{ position: 'absolute', bottom: 48, width: '100%', textAlign: 'center', color: '#fff' }}>Point at the barcode · tap the screen to refocus</Text>
      </View>
    </Modal>
  )
}
