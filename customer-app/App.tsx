import { Ionicons } from '@expo/vector-icons';
import { StatusBar } from 'expo-status-bar';
import React, { useEffect, useRef, useState } from 'react';
import { BackHandler, Keyboard, KeyboardAvoidingView, Pressable, ScrollView, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { AppProvider, Focus, useApp } from './src/app';
import Effects from './src/components/Effects';
import QuickView from './src/components/QuickView';
import { Account, OpenLink, Orders, Payments, Profile, SignIn, Wishlist } from './src/screens/Account';
import { Categories, Home, List } from './src/screens/Browse';
import { Cart, Checkout } from './src/screens/Cart';
import { Order, Pay } from './src/screens/Order';
import { Delivery, Page } from './src/screens/Pages';
import { Product } from './src/screens/Product';
import type { Route, Tab } from './src/types';
import { Badge, Empty, Loading, T } from './src/ui';

const TABS: [Tab, keyof typeof Ionicons.glyphMap, string][] = [
  ['Home', 'home', 'ui.home'], ['Categories', 'grid', 'categories'], ['Wishlist', 'heart', 'app.wishTab'], ['Cart', 'cart', 'ui.cartTab'], ['Account', 'person', 'ui.account'],
];

const SCREENS: Record<Route['name'], React.ComponentType<any>> = {
  Home, Categories, Wishlist, Cart, Account, List, Product, Checkout, Order, Pay, SignIn, Orders, Payments, Profile, Page, Delivery,
  Register: () => <SignIn register />,
};

function Shop() {
  const app = useApp();
  const { colors, t, tab, stacks, pop, switchTab, cart, account, config, online, ready, token } = app;
  const visited = useRef(new Set<Tab>(['Home']));
  visited.current.add(tab);
  const top = stacks[tab][stacks[tab].length - 1];

  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      if (stacks[tab].length > 1) pop();
      else if (tab !== 'Home') switchTab('Home');
      else return false;
      return true;
    });
    return () => sub.remove();
  }, [tab, stacks, pop, switchTab]);

  if (!ready || !config) {
    return app.configFailed && ready ? <Empty icon="cloud-offline-outline" text={t('app.offline')} action={t('app.retry')} onPress={app.loadConfig} /> : <View style={{ padding: 12 }}><Loading /></View>;
  }

  const tabs = TABS.filter(([name]) => name !== 'Cart' || config.checkout);
  const cartCount = cart.reduce((n, i) => n + i.qty, 0);
  const badges: Partial<Record<Tab, number>> = { Cart: cartCount, Wishlist: token ? account?.wishlist.length : 0 };

  return (
    <View style={{ flex: 1 }}>
      <Effects />
      {!online ? <View accessibilityLiveRegion="polite" style={{ backgroundColor: colors.errorBg, padding: 8 }}><T v="label" color={colors.error} style={{ textAlign: 'center' }}>{t('app.offline')}</T></View> : null}
      <View style={{ flex: 1 }}>
        {/* A delivery link works with the shop switched off, as on the website. */}
        {!config.storefront ? (top.name === 'Delivery' ? <Delivery {...top.params} /> : (
          <ScrollView contentContainerStyle={{ padding: 12 }} keyboardShouldPersistTaps="handled">
            <Empty icon="storefront-outline" text={t('app.closed')} action={t('app.retry')} onPress={app.loadConfig} />
            <OpenLink />
          </ScrollView>
        )) : (
          // Visited screens stay mounted, so going back keeps scroll position and typed input.
          (Object.keys(stacks) as Tab[]).filter((name) => visited.current.has(name)).flatMap((name) => stacks[name].map((route, i) => {
            const shown = name === tab && i === stacks[name].length - 1;
            const Screen = SCREENS[route.name];
            return (
              <View key={`${name}:${route.key}`} style={{ flex: 1, display: shown ? 'flex' : 'none' }}>
                <Focus.Provider value={shown}>
                  <Screen {...route.params} />
                </Focus.Provider>
              </View>
            );
          }))
        )}
      </View>
      <View style={{ flexDirection: 'row', backgroundColor: colors.card, borderTopWidth: 1, borderColor: colors.line }}>
        {tabs.map(([name, icon, label]) => {
          const on = tab === name;
          return (
            <Pressable key={name} onPress={() => switchTab(name)} accessibilityRole="tab" accessibilityLabel={`${t(label)}${badges[name] ? ` ${badges[name]}` : ''}`} accessibilityState={{ selected: on }} style={{ flex: 1, minHeight: 58, alignItems: 'center', justifyContent: 'center' }}>
              <View style={{ width: 52, height: 28, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: on ? colors.muted : 'transparent' }}>
                <Ionicons name={on ? icon : (`${icon}-outline` as any)} size={22} color={on ? colors.primary : colors.mutedFg} />
              </View>
              <T v="tab" numberOfLines={1} color={on ? colors.primary : colors.mutedFg}>{t(label)}</T>
              {badges[name] ? <Badge count={badges[name]!} /> : null}
            </Pressable>
          );
        })}
      </View>
      <QuickView />
    </View>
  );
}

function Frame() {
  const { colors, dark } = useApp();
  // Left enabled after the keyboard closes, Android keeps a status-bar-high gap at the bottom.
  const [keyboard, setKeyboard] = useState(false);
  useEffect(() => {
    const subs = [Keyboard.addListener('keyboardDidShow', () => setKeyboard(true)), Keyboard.addListener('keyboardDidHide', () => setKeyboard(false))];
    return () => subs.forEach((s) => s.remove());
  }, []);
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.bg }} edges={['top', 'left', 'right', 'bottom']}>
      <StatusBar style={dark ? 'light' : 'dark'} />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding" enabled={keyboard}>
        <Shop />
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

export default function App() {
  return (
    <SafeAreaProvider>
      <AppProvider>
        <Frame />
      </AppProvider>
    </SafeAreaProvider>
  );
}
