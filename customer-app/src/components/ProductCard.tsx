import React from 'react';
import { Pressable, StyleSheet, useWindowDimensions, View } from 'react-native';
import { useApp } from '../app';
import type { Card } from '../types';
import { Button, IconButton, money, Photo, StateBadge, T } from '../ui';

export function Heart({ id, style }: { id: number; style?: object }) {
  const { account, toggleWish, online, colors, t } = useApp();
  const on = !!account?.wishlist.includes(id);
  return <IconButton icon={on ? 'heart' : 'heart-outline'} color={colors.primary} label={t(on ? 'ui.removeWish' : 'ui.addWish')} disabled={!online} onPress={() => toggleWish(id)} style={style} />;
}

export function ProductCard({ product: p, width }: { product: Card; width: number }) {
  const { colors, t, push, config, add, setQuickId, toast } = useApp();
  const open = () => push('Product', { id: p.id });

  // Something to choose, or a cart holding the other kind of order: the quick view explains it.
  const buy = () => {
    const result = p.variant_id ? add(p.variant_id, p.name, p.state === 'preorder') : 'mixed';
    if (result === 'added') toast(t('ui.added'));
    else if (result === 'full') toast(t('app.cartFull'));
    else setQuickId(p.id);
  };

  return (
    <View style={[s.card, { width, backgroundColor: colors.card, borderColor: colors.line }]}>
      <View>
        <Pressable onPress={open} accessibilityRole="imagebutton" accessibilityLabel={p.name}>
          <Photo url={p.image} name={p.name} size={width} style={{ width: width - 2, height: width - 2 }} />
        </Pressable>
        <Heart id={p.id} style={[s.corner, { right: 4, backgroundColor: colors.card }]} />
        <IconButton icon="eye-outline" label={`${t('ui.quickView')}: ${p.name}`} onPress={() => setQuickId(p.id)} style={[s.corner, { left: 4, backgroundColor: colors.card }]} />
      </View>
      <Pressable onPress={open} style={s.body}>
        <T numberOfLines={2}>{p.name}</T>
        <T v="price" color={colors.primary}>{p.from ? t('from', { price: money(p.price) }) : money(p.price)}</T>
        <StateBadge state={p.state} />
      </Pressable>
      {config?.checkout && p.state !== 'out' ? (
        <Button title={t(!p.variant_id ? 'ui.options' : p.state === 'preorder' ? 'preorderNow' : 'addToCart')} onPress={buy} style={{ margin: 8 }} />
      ) : null}
    </View>
  );
}

/** Two columns, three from 600 dp. */
export function ProductGrid({ products }: { products: Card[] }) {
  const { width } = useWindowDimensions();
  const columns = width >= 600 ? 3 : 2;
  const cell = Math.floor((width - 24 - 12 * (columns - 1)) / columns);
  return (
    <View style={s.grid}>
      {products.map((p) => <ProductCard key={p.id} product={p} width={cell} />)}
    </View>
  );
}

const s = StyleSheet.create({
  card: { borderWidth: 1, borderRadius: 16, overflow: 'hidden' },
  corner: { position: 'absolute', top: 4 },
  body: { padding: 8, gap: 4, flexGrow: 1 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
});
