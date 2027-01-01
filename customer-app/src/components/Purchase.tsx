import { useVideoPlayer, VideoView } from 'expo-video';
import React, { useEffect, useRef, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { BASE } from '../api';
import { useApp, useFocused } from '../app';
import { pathOf } from '../img';
import type { Detail, Variant } from '../types';
import { Chip, money, Photo, StateBadge, T } from '../ui';
import { Heart } from './ProductCard';

function Video({ url, width }: { url: string; width: number }) {
  const player = useVideoPlayer(BASE + pathOf(url));
  const focused = useFocused();
  useEffect(() => {
    if (!focused) player.pause();
  }, [focused]);
  return <VideoView player={player} surfaceType="textureView" style={{ width, height: width, borderRadius: 16 }} contentFit="contain" />;
}

/** Pictures and video, swiped; choosing a variant brings its picture forward. */
export function Gallery({ product, variantId, width }: { product: Detail; variantId: number; width: number }) {
  const { t, colors } = useApp();
  const scroll = useRef<ScrollView>(null);
  const [at, setAt] = useState(0);
  const count = product.gallery.length + (product.video ? 1 : 0);

  useEffect(() => {
    const i = product.gallery.findIndex((g) => g.variant_id === variantId);
    if (i >= 0) scroll.current?.scrollTo({ x: i * width });
  }, [variantId, width]);

  if (!count) return <Photo name={product.name} size={width} style={{ width, height: width, borderRadius: 16 }} />;
  return (
    <View>
      <ScrollView ref={scroll} horizontal pagingEnabled showsHorizontalScrollIndicator={false} onScroll={(e) => setAt(Math.round(e.nativeEvent.contentOffset.x / width))} scrollEventThrottle={100}>
        {product.gallery.map((g, i) => (
          <View key={g.url} accessible accessibilityLabel={`${product.name}, ${t('photo', { n: i + 1 })}`}>
            <Photo url={g.url} size={width} name={product.name} style={{ width, height: width, borderRadius: 16 }} />
          </View>
        ))}
        {product.video ? <Video url={product.video} width={width} /> : null}
      </ScrollView>
      {count > 1 ? <T v="caption" color={colors.mutedFg} style={{ textAlign: 'center' }}>{at + 1} / {count}</T> : null}
    </View>
  );
}

export const firstVariant = (p: Detail) => (p.variants.find((v) => v.state !== 'out') ?? p.variants[0]).id;

export function PriceAndVariants({ product, selected, onSelect }: { product: Detail; selected: Variant; onSelect: (id: number) => void }) {
  const { colors, t } = useApp();
  return (
    <View style={{ gap: 8 }}>
      <View style={{ flexDirection: 'row', alignItems: 'flex-start' }}>
        <T v="h1" style={{ flex: 1 }}>{product.name}</T>
        <Heart id={product.id} />
      </View>
      <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: 8 }}>
        <T v="priceLarge" color={colors.primary}>{money(selected.price)}</T>
        {selected.compare_at ? <T color={colors.mutedFg} style={{ textDecorationLine: 'line-through' }}>{money(selected.compare_at)}</T> : null}
      </View>
      <StateBadge state={selected.state} />
      {selected.state === 'preorder' && product.arrival_note ? <T>{t('arrival', { note: product.arrival_note })}</T> : null}
      {product.variants.length > 1 ? (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
          {product.variants.map((v) => (
            <Chip key={v.id} label={`${v.name ?? product.name}${v.state === 'out' ? ` (${t('state.out')})` : ''}`} on={v.id === selected.id} onPress={() => onSelect(v.id)} />
          ))}
        </View>
      ) : null}
    </View>
  );
}

/** Add to cart for the chosen variant; `buy` also opens the cart without raising an existing quantity. */
export function useBuy(product: Detail | undefined, selected: Variant | undefined) {
  const { add, cart, switchTab, toast, t, setQuickId } = useApp();
  const [mixed, setMixed] = useState(false);
  useEffect(() => setMixed(false), [selected?.id]);

  const put = () => {
    if (!product || !selected) return false;
    const result = add(selected.id, [product.name, selected.name].filter(Boolean).join(' '), selected.state === 'preorder');
    setMixed(result === 'mixed');
    if (result === 'full') toast(t('app.cartFull'));
    if (result === 'added') toast(t('ui.added'));
    return result === 'added';
  };
  const buy = () => {
    if (cart.some((i) => i.variant_id === selected?.id) || put()) {
      setQuickId(null);
      switchTab('Cart');
    }
  };
  return { put, buy, mixed };
}
