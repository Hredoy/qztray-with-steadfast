import { Ionicons } from '@expo/vector-icons';
import React, { useState } from 'react';
import { Image, ScrollView, TextInput, useWindowDimensions, View } from 'react-native';
import { BASE } from '../api';
import { useApp, useLoad, usePaged } from '../app';
import Blocks, { CategoryTiles } from '../components/Blocks';
import PagedList from '../components/PagedList';
import { ProductCard, ProductGrid } from '../components/ProductCard';
import { sized } from '../img';
import type { Card, Category, Paged } from '../types';
import { Chip, Empty, Header, IconButton, LinkRow, Loaded, Screen, T } from '../ui';

function Search({ initial = '', onSearch }: { initial?: string; onSearch: (q: string) => void }) {
  const { colors, t } = useApp();
  const [q, setQ] = useState(initial);
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: colors.muted, borderColor: colors.line, borderWidth: 1, borderRadius: 24, paddingLeft: 16 }}>
      <TextInput value={q} onChangeText={setQ} onSubmitEditing={() => onSearch(q.trim())} returnKeyType="search" maxLength={100} placeholder={t('search')} placeholderTextColor={colors.mutedFg} accessibilityLabel={t('search')} style={{ flex: 1, minHeight: 48, color: colors.fg }} />
      <IconButton icon="search" label={t('searchButton')} onPress={() => onSearch(q.trim())} />
    </View>
  );
}

function Chips({ categories, on, onPick }: { categories: Category[]; on?: number; onPick: (c?: Category) => void }) {
  const { t } = useApp();
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
      <Chip label={t('all')} on={on === 0} onPress={() => onPick()} />
      {categories.map((c) => <Chip key={c.id} label={c.name} on={on === c.id} onPress={() => onPick(c)} />)}
    </ScrollView>
  );
}

export function TopBar() {
  const { config, locale, setLocale, dark, toggleTheme, t, colors } = useApp();
  return (
    <View style={{ minHeight: 56, flexDirection: 'row', alignItems: 'center', gap: 8, paddingLeft: 12, paddingRight: 4 }}>
      {config?.logo ? <Image source={{ uri: sized(BASE, config.logo, 96) }} style={{ width: 40, height: 40, borderRadius: 20 }} accessibilityLabel={config.name} /> : null}
      <T v="h2" style={{ flex: 1 }} numberOfLines={1} accessibilityRole="header">{config?.name}</T>
      <Chip label={locale === 'en' ? 'বাংলা' : 'EN'} onPress={() => setLocale(locale === 'en' ? 'bn' : 'en')} />
      <IconButton icon={dark ? 'sunny-outline' : 'moon-outline'} label={t('ui.theme')} onPress={toggleTheme} />
    </View>
  );
}

export function PageLinks() {
  const { config, push, locale, t } = useApp();
  if (!config || (!config.pages.length && !config.policies.length)) return null;
  return (
    <View style={{ gap: 8 }}>
      <T v="h3">{t('ui.helpHeading')}</T>
      {config.pages.map((p) => <LinkRow key={p.slug} title={(locale === 'bn' && p.title_bn) || p.title} onPress={() => push('Page', { kind: 'page', slug: p.slug })} />)}
      {config.policies.map((p) => <LinkRow key={p} title={t(`policy.${p}`)} onPress={() => push('Page', { kind: 'policy', slug: p })} />)}
    </View>
  );
}

export function Home() {
  const { t, push, loadConfig } = useApp();
  const load = useLoad<{ blocks: any[]; categories: Category[] }>('home');
  const latest = useLoad<Paged<Card>>(load.data && !load.data.blocks.length ? 'products' : null);
  const refresh = () => { loadConfig(); load.reload(); latest.reload(); };

  return (
    <Screen header={<TopBar />} refresh={refresh}>
      <Search onSearch={(q) => q && push('List', { q })} />
      <Loaded load={load}>
        {({ blocks, categories }) => (
          <>
            <Chips categories={categories} onPick={(c) => push('List', c ? { category: c.id, title: c.name } : {})} />
            {blocks.length ? <Blocks blocks={blocks} /> : (
              <>
                <CategoryTiles categories={categories} rail />
                {latest.data ? (latest.data.data.length ? <ProductGrid products={latest.data.data} /> : <Empty text={t('empty')} />) : null}
              </>
            )}
            <PageLinks />
          </>
        )}
      </Loaded>
    </Screen>
  );
}

export function Categories() {
  const { t, push } = useApp();
  const load = useLoad<{ categories: Category[] }>('home');
  return (
    <Screen title={t('categories')} back={false} refresh={load.reload}>
      <Loaded load={load}>
        {({ categories }) => categories.length ? <CategoryTiles categories={categories} /> : <Empty text={t('app.noCategories')} action={t('ui.allProducts')} onPress={() => push('List', {})} />}
      </Loaded>
    </Screen>
  );
}

export function List({ q: initialQ, category: initialCategory, title }: { q?: string; category?: number; title?: string }) {
  const { t } = useApp();
  const [q, setQ] = useState(initialQ ?? '');
  const [category, setCategory] = useState(initialCategory);
  const home = useLoad<{ categories: Category[] }>('home');
  const list = usePaged<Card>(`products?q=${encodeURIComponent(q)}${category ? `&category=${category}` : ''}`);
  const width = useWindowDimensions().width;
  const columns = width >= 600 ? 3 : 2;
  const name = home.data?.categories.find((c) => c.id === category)?.name;

  return (
    <View style={{ flex: 1 }}>
      <Header title={q ? t('results', { q }) : name ?? (category ? title ?? '' : t('ui.allProducts'))} />
      <PagedList
        list={list}
        columns={columns}
        keyOf={(p) => String(p.id)}
        render={(p) => <ProductCard product={p} width={Math.floor((width - 24 - 12 * (columns - 1)) / columns)} />}
        head={(
          <View style={{ gap: 8 }}>
            <Search initial={q} onSearch={setQ} />
            <Chips categories={home.data?.categories ?? []} on={category ?? 0} onPick={(c) => setCategory(c?.id)} />
          </View>
        )}
        empty={<Empty icon="search-outline" text={t('empty')} action={t('ui.allProducts')} onPress={() => { setQ(''); setCategory(undefined); }} />}
      />
    </View>
  );
}
