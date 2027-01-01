import React, { useEffect, useState } from 'react';
import { Modal, Pressable, ScrollView, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useApp, useLoad } from '../app';
import type { Detail } from '../types';
import { Button, ErrorText, IconButton, Loaded, T } from '../ui';
import { firstVariant, Gallery, PriceAndVariants, useBuy } from './Purchase';

function Content({ id }: { id: number }) {
  const { t, config, push, colors, switchTab, setQuickId } = useApp();
  const { width } = useWindowDimensions();
  const load = useLoad<Detail>(`products/${id}`);
  const [choice, setChoice] = useState(0);
  const product = load.data;
  const selected = product?.variants.find((v) => v.id === choice) ?? product?.variants.find((v) => v.id === firstVariant(product));
  useEffect(() => setChoice(0), [id]);
  const { put, mixed } = useBuy(product, selected);

  return (
    <Loaded load={load}>
      {(p) => selected ? (
        <View style={{ gap: 12 }}>
          <Gallery product={p} variantId={selected.id} width={Math.min(width - 32, 420)} />
          <PriceAndVariants product={p} selected={selected} onSelect={setChoice} />
          {p.description ? <T color={colors.mutedFg} numberOfLines={6}>{p.description}</T> : null}
          {config?.checkout && selected.state !== 'out' ? <Button title={t(selected.state === 'preorder' ? 'preorderNow' : 'addToCart')} onPress={put} /> : null}
          {mixed ? (
            <>
              <ErrorText>{t('mixedCart')}</ErrorText>
              <Button outline title={t('app.goCart')} onPress={() => { setQuickId(null); switchTab('Cart'); }} />
            </>
          ) : null}
          <Button outline title={t('ui.details')} onPress={() => push('Product', { id: p.id, variant: selected.id })} />
        </View>
      ) : null}
    </Loaded>
  );
}

export default function QuickView() {
  const { quickId, setQuickId, colors, t } = useApp();
  // The modal is edge to edge, so the sheet keeps its own buttons above the navigation bar.
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={quickId !== null} transparent animationType="slide" onRequestClose={() => setQuickId(null)}>
      <Pressable style={{ flex: 1, backgroundColor: '#0009' }} onPress={() => setQuickId(null)} accessibilityLabel={t('ui.close')} />
      <View style={{ maxHeight: '85%', backgroundColor: colors.bg, borderTopLeftRadius: 24, borderTopRightRadius: 24 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', paddingLeft: 16, paddingRight: 4 }}>
          <T v="h3" style={{ flex: 1 }}>{t('ui.quickView')}</T>
          <IconButton icon="close" label={t('ui.close')} onPress={() => setQuickId(null)} />
        </View>
        <ScrollView contentContainerStyle={{ padding: 16, paddingTop: 0, paddingBottom: 16 + insets.bottom }}>{quickId !== null ? <Content id={quickId} /> : null}</ScrollView>
      </View>
    </Modal>
  );
}
