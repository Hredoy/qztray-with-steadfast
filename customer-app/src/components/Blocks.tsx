import React, { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Image, Pressable, ScrollView, useWindowDimensions, View } from 'react-native';
import { BASE } from '../api';
import { useApp, useFocused } from '../app';
import { sized } from '../img';
import type { Category } from '../types';
import { Button, IconButton, LinkText, Photo, T, useLink } from '../ui';
import { ProductGrid } from './ProductCard';

export function useReduceMotion() {
  const [reduce, setReduce] = useState(false);
  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled().then(setReduce);
    const sub = AccessibilityInfo.addEventListener('reduceMotionChanged', setReduce);
    return () => sub.remove();
  }, []);
  return reduce;
}

function Banner({ slides }: { slides: any[] }) {
  const { locale, colors, t } = useApp();
  const follow = useLink();
  const width = useWindowDimensions().width - 24;
  const scroll = useRef<ScrollView>(null);
  const focused = useFocused();
  const reduce = useReduceMotion();
  const [at, setAt] = useState(0);
  const [paused, setPaused] = useState(false);

  useEffect(() => {
    if (reduce || paused || !focused || slides.length < 2) return;
    const timer = setTimeout(() => scroll.current?.scrollTo({ x: ((at + 1) % slides.length) * width }), 4500);
    return () => clearTimeout(timer);
  }, [at, reduce, paused, focused, width]);

  return (
    <View>
      <ScrollView ref={scroll} horizontal pagingEnabled showsHorizontalScrollIndicator={false} scrollEventThrottle={50} onScroll={(e) => setAt(Math.round(e.nativeEvent.contentOffset.x / width))}>
        {slides.map((slide, i) => {
          const title = (locale === 'bn' && slide.title_bn) || slide.title || '';
          return (
            <Pressable key={i} style={{ width }} onPress={() => follow(slide.link || '/')} accessibilityRole="imagebutton" accessibilityLabel={slide.alt || title}>
              <Image source={{ uri: sized(BASE, slide.image, width * 2) }} style={{ width, height: width / 2.1, borderRadius: 20, backgroundColor: colors.muted }} />
              {title ? <T v="h3" style={{ paddingHorizontal: 4, paddingTop: 4 }}>{title}</T> : null}
            </Pressable>
          );
        })}
      </ScrollView>
      {slides.length > 1 ? (
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 }}>
          {slides.map((_, i) => <View key={i} style={{ width: i === at ? 18 : 6, height: 6, borderRadius: 3, backgroundColor: i === at ? colors.primary : colors.line }} />)}
          {!reduce ? <IconButton icon={paused ? 'play' : 'pause'} label={t(paused ? 'ui.play' : 'ui.pause')} onPress={() => setPaused(!paused)} /> : null}
        </View>
      ) : null}
    </View>
  );
}

export function CategoryTiles({ categories, rail }: { categories: Category[]; rail?: boolean }) {
  const { push } = useApp();
  const screen = useWindowDimensions().width;
  const columns = screen >= 600 ? 4 : 3;
  const size = rail ? 76 : Math.floor((screen - 24 - 12 * (columns - 1)) / columns);
  const tiles = categories.map((c) => (
    <Pressable key={c.id} onPress={() => push('List', { category: c.id, title: c.name })} accessibilityRole="button" accessibilityLabel={c.name} style={{ width: size, alignItems: 'center', gap: 4 }}>
      <Photo url={c.image} name={c.name} size={size} style={{ width: size, height: size, borderRadius: 24 }} />
      <T v="label" numberOfLines={2} style={{ textAlign: 'center' }}>{c.name}</T>
    </Pressable>
  ));
  return rail
    ? <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 12 }}>{tiles}</ScrollView>
    : <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>{tiles}</View>;
}

function Section({ title, more }: { title: string; more: () => void }) {
  const { t } = useApp();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
      <T v="h3" style={{ flex: 1 }} accessibilityRole="header">{title}</T>
      <LinkText title={t('seeAll')} onPress={more} />
    </View>
  );
}

/** The owner's editor sections. Types added after this build was made are skipped. */
export default function Blocks({ blocks }: { blocks: any[] }) {
  const { locale, colors, push, t } = useApp();
  const follow = useLink();
  const width = useWindowDimensions().width - 24;
  const text = (b: any, key: string): string => (locale === 'bn' && b[`${key}_bn`]) || b[key] || '';

  return (
    <>
      {blocks.map((b, i) => {
        if (b.type === 'banner' && b.slides?.length) return <Banner key={i} slides={b.slides} />;
        if (b.type === 'categories' && b.categories?.length) {
          return (
            <View key={i} style={{ gap: 8 }}>
              {text(b, 'title') ? <T v="h3">{text(b, 'title')}</T> : null}
              <CategoryTiles categories={b.categories} rail />
            </View>
          );
        }
        if (b.type === 'products' && b.products?.length) {
          return (
            <View key={i} style={{ gap: 8 }}>
              <Section title={text(b, 'title')} more={() => push('List', { category: b.category ?? undefined, title: text(b, 'title') })} />
              <ProductGrid products={b.products} />
            </View>
          );
        }
        if (b.type === 'category_rows') {
          return (b.rows ?? []).filter((r: any) => r.products.length).map((r: any) => (
            <View key={`${i}-${r.id}`} style={{ gap: 8 }}>
              <Section title={r.name} more={() => push('List', { category: r.id, title: r.name })} />
              <ProductGrid products={r.products} />
            </View>
          ));
        }
        if (b.type === 'text') {
          return (
            <View key={i} style={{ backgroundColor: colors.muted, borderRadius: 20, padding: 20, gap: 8 }}>
              {text(b, 'title') ? <T v="h3">{text(b, 'title')}</T> : null}
              {text(b, 'body') ? <T>{text(b, 'body')}</T> : null}
              {b.link && text(b, 'button') ? <Button title={text(b, 'button')} onPress={() => follow(b.link)} style={{ alignSelf: 'flex-start' }} /> : null}
            </View>
          );
        }
        if (b.type === 'image' && b.image) {
          return <FullImage key={i} url={b.image} width={width} alt={b.alt || t('ui.details')} onPress={b.link ? () => follow(b.link) : undefined} />;
        }
        return null;
      })}
    </>
  );
}

function FullImage({ url, width, alt, onPress }: { url: string; width: number; alt: string; onPress?: () => void }) {
  const uri = sized(BASE, url, width * 2);
  const [ratio, setRatio] = useState(2);
  useEffect(() => Image.getSize(uri, (w, h) => setRatio(w / h), () => {}), [uri]);
  return (
    <Pressable onPress={onPress} disabled={!onPress} accessible accessibilityRole={onPress ? 'imagebutton' : 'image'} accessibilityLabel={alt}>
      <Image source={{ uri }} style={{ width, height: width / ratio, borderRadius: 20 }} />
    </Pressable>
  );
}
