import React, { useState } from 'react';
import { Share, useWindowDimensions, View } from 'react-native';
import { BASE } from '../api';
import { useApp, useLoad } from '../app';
import Blocks from '../components/Blocks';
import { firstVariant, Gallery, PriceAndVariants, useBuy } from '../components/Purchase';
import type { Detail } from '../types';
import { Button, Card, Empty, ErrorText, IconButton, Header, Loaded, money, Screen, T } from '../ui';

/** The owner's sections above or below a screen whose own parts are fixed. */
export function Sections({ zone, below }: { zone: 'product' | 'checkout' | 'order'; below?: boolean }) {
  const load = useLoad<{ blocks: any[] }>(`sections/${zone}`);
  const blocks = (load.data?.blocks ?? []).filter((b) => !!b.below === !!below);
  return blocks.length ? <Blocks blocks={blocks} /> : null;
}

export function Product({ id, variant }: { id: number; variant?: number }) {
  const { t, config, colors, switchTab, goHome } = useApp();
  const width = useWindowDimensions().width - 24;
  const load = useLoad<Detail>(`products/${id}`);
  const [choice, setChoice] = useState(variant ?? 0);
  const product = load.data;
  const selected = product?.variants.find((v) => v.id === choice) ?? product?.variants.find((v) => v.id === firstVariant(product));
  const { put, buy, mixed } = useBuy(product, selected);

  if (load.error?.status === 404) {
    return (
      <Screen title="">
        <Empty text={t('app.notFound')} action={t('app.goShop')} onPress={goHome} />
      </Screen>
    );
  }
  const buyable = config?.checkout && selected && selected.state !== 'out';

  return (
    <Screen
      header={(
        <Header title={product?.name ?? ''}>
          <IconButton icon="share-social-outline" label={t('share')} onPress={() => Share.share({ message: `${product?.name ?? ''}\n${BASE}/shop/p/${id}` })} />
        </Header>
      )}
      refresh={load.reload}
      footer={buyable ? (
        <>
          {mixed ? (
            <>
              <ErrorText>{t('mixedCart')}</ErrorText>
              <Button outline title={t('app.goCart')} onPress={() => switchTab('Cart')} />
            </>
          ) : null}
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <T v="price" color={colors.primary}>{money(selected.price)}</T>
            <Button title={t('buyNow')} onPress={buy} style={{ flex: 1 }} />
            <Button outline title={t(selected.state === 'preorder' ? 'preorderNow' : 'addToCart')} onPress={put} style={{ flex: 1 }} />
          </View>
        </>
      ) : undefined}>
      <Loaded load={load}>
        {(p) => selected ? (
          <>
            <Sections zone="product" />
            <Gallery product={p} variantId={selected.id} width={width} />
            <PriceAndVariants product={p} selected={selected} onSelect={setChoice} />
            {p.description ? (
              <Card>
                <T v="h3">{t('ui.description')}</T>
                <T selectable>{p.description}</T>
              </Card>
            ) : null}
            <Sections zone="product" below />
          </>
        ) : null}
      </Loaded>
    </Screen>
  );
}
