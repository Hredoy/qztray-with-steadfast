import * as ImagePicker from 'expo-image-picker';
import React, { useEffect, useState } from 'react';
import { Image, View } from 'react-native';
import { useApp } from '../app';
import type { Picked } from '../types';
import { Button, ErrorText, Field, Radio, T } from '../ui';

export function filePart(asset: ImagePicker.ImagePickerAsset, name: string): Picked {
  const type = asset.mimeType ?? 'image/jpeg';
  return { uri: asset.uri, type, name: `${name}.${type.split('/')[1] ?? 'jpg'}` };
}

/** Size and type are checked here only for a clear message; the server's rules are the authority. */
export function usePicker(name: string, maxMb: number, onPicked: (file: Picked) => void, square = false) {
  const { t } = useApp();
  const [error, setError] = useState('');
  const take = (result: ImagePicker.ImagePickerResult | null) => {
    const asset = result && !result.canceled ? result.assets[0] : null;
    if (!asset) return;
    if (asset.mimeType && !['image/jpeg', 'image/png', 'image/webp'].includes(asset.mimeType)) return setError(t('app.photoType'));
    if ((asset.fileSize ?? 0) > maxMb * 1024 * 1024) return setError(t('app.photoTooBig', { mb: maxMb }));
    setError('');
    onPicked(filePart(asset, name));
  };
  const pick = async () => {
    try {
      take(await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: square ? 0.6 : 0.8, allowsEditing: square, aspect: square ? [1, 1] : undefined }));
    } catch {
      setError(t('app.failed'));
    }
  };
  // Android may drop the app while the picker is open; the choice is waiting when it comes back.
  useEffect(() => {
    ImagePicker.getPendingResultAsync().then((r) => take(r && 'assets' in r ? r : null)).catch(() => {});
  }, []);
  return { pick, error };
}

export type PaymentValues = { payment_method: string; trx_id: string; sender: string; screenshot: Picked | null };

/** The account to send money to, the screenshot, and the optional transaction details. */
export default function PaymentFields({ value, onChange, amount, errors }: {
  value: PaymentValues; onChange: (patch: Partial<PaymentValues>) => void; amount: string; errors: Record<string, string[]>;
}) {
  const { t, config, colors } = useApp();
  const picker = usePicker('payment', 5, (screenshot) => onChange({ screenshot }));
  const number = config?.payment[value.payment_method as 'bkash' | 'nagad' | 'bank'];

  return (
    <View style={{ gap: 12, backgroundColor: colors.muted, borderRadius: 16, padding: 12 }}>
      <T>{t('checkout.sendTo', { amount })}</T>
      <T v="h3" selectable>{number}</T>
      {value.screenshot ? <Image source={{ uri: value.screenshot.uri }} onError={() => onChange({ screenshot: null })} style={{ height: 180, borderRadius: 12 }} resizeMode="contain" accessibilityLabel={t('checkout.screenshot')} /> : null}
      <Button outline icon="image-outline" title={`${t('checkout.screenshot')} · ${t(value.screenshot ? 'app.changePhoto' : 'app.choosePhoto')}`} onPress={picker.pick} />
      <ErrorText>{picker.error || errors.screenshot?.[0]}</ErrorText>
      <Field label={t('checkout.trx')} value={value.trx_id} maxLength={40} onChangeText={(trx_id) => onChange({ trx_id })} error={errors.trx_id?.[0]} />
      <Field label={t('checkout.sender')} value={value.sender} maxLength={20} keyboardType="phone-pad" onChangeText={(sender) => onChange({ sender })} error={errors.sender?.[0]} />
    </View>
  );
}

export function MethodList({ methods, value, onChange }: { methods: string[]; value: string; onChange: (m: string) => void }) {
  const { t } = useApp();
  return (
    <View style={{ gap: 8 }} accessibilityRole="radiogroup">
      {methods.map((m) => <Radio key={m} label={t(`checkout.methods.${m}`)} on={m === value} onPress={() => onChange(m)} />)}
    </View>
  );
}
