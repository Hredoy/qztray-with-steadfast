import { CameraView, useCameraPermissions } from 'expo-camera'
import React, { useRef } from 'react'
import { Modal, Pressable, Text, View } from 'react-native'

import { Button } from './components'

// Full-screen camera that reads one barcode / QR code, then closes. Same job as the web scanner.
export function BarcodeScanner({ visible, onScanned, onClose }: { visible: boolean; onScanned: (code: string) => void; onClose: () => void }) {
  const [permission, requestPermission] = useCameraPermissions()
  const done = useRef(false)

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose} onShow={() => { done.current = false }}>
      <View style={{ flex: 1, backgroundColor: '#000' }}>
        {permission?.granted ? (
          <CameraView
            style={{ flex: 1 }}
            facing="back"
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
        <Pressable onPress={onClose} style={{ position: 'absolute', top: 44, right: 16, backgroundColor: 'rgba(0,0,0,0.6)', paddingHorizontal: 16, paddingVertical: 10, borderRadius: 20 }}>
          <Text style={{ color: '#fff', fontWeight: '600' }}>Close</Text>
        </Pressable>
        <Text style={{ position: 'absolute', bottom: 48, width: '100%', textAlign: 'center', color: '#fff' }}>Point the camera at the barcode</Text>
      </View>
    </Modal>
  )
}
