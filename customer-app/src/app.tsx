import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';
import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, I18nManager, ToastAndroid, useColorScheme } from 'react-native';
import { api, ApiError, session } from './api';
import { addToCart, loadCart, setQty, type CartItem } from './cart';
import { translate, type Locale } from './i18n';
import { palette, type Colors } from './theme';
import type { Account, Config, Draft, GuestOrder, Route, Tab } from './types';

export const emptyDraft: Draft = {
  client_key: '', name: '', phone: '', address: '', thana: '', district: '', zone: 'inside', coupon: '',
  payment_method: '', trx_id: '', sender: '', screenshot: null,
};

const tabRoot = (name: Tab): Route => ({ name, key: name });

function useStore() {
  const [ready, setReady] = useState(false);
  const [locale, setLocaleState] = useState<Locale>('en');
  const [mode, setMode] = useState<'light' | 'dark' | null>(null);
  const system = useColorScheme();
  const [config, setConfig] = useState<Config | null>(null);
  const [configFailed, setConfigFailed] = useState(false);
  const [online, setOnline] = useState(true);
  const [token, setToken] = useState<string | null>(null);
  const [account, setAccount] = useState<Account | null>(null);
  const [cart, setCart] = useState<CartItem[]>([]);
  const [draft, setDraftState] = useState<Draft>(emptyDraft);
  const [guestOrders, setGuestOrders] = useState<GuestOrder[]>([]);
  const [tab, setTab] = useState<Tab>('Home');
  const [stacks, setStacks] = useState<Record<Tab, Route[]>>({
    Home: [tabRoot('Home')], Categories: [tabRoot('Categories')], Wishlist: [tabRoot('Wishlist')], Cart: [tabRoot('Cart')], Account: [tabRoot('Account')],
  });
  const [quickId, setQuickId] = useState<number | null>(null);
  const wish = useRef<number | null>(null);
  const counter = useRef(0);
  const cartRef = useRef(cart);
  const draftRef = useRef(draft);

  const dark = (mode ?? system) === 'dark';
  const colors: Colors = useMemo(() => palette(config?.color ?? '#c2246b', dark), [config?.color, dark]);
  const t = useCallback((key: string, values?: Record<string, string | number>) => translate(locale, key, values), [locale]);
  const toast = useCallback((text: string) => ToastAndroid.show(text, ToastAndroid.SHORT), []);

  /** The text to show for a failed call: the server's own words where it sent any worth showing. */
  const message = useCallback((error: unknown) => {
    const e = error instanceof ApiError ? error : null;
    if (!e) return t('app.failed');
    if (e.status === 0) return t('app.offline');
    if (e.status === 429) return t('app.tooMany');
    if (e.status === 404) return t('app.notFound');
    if (e.status === 422 || e.status === 401 || e.status === 503) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('app.failed');
  }, [t]);

  // Navigation: one stack per tab.
  const push = useCallback((name: Route['name'], params?: any) => {
    setQuickId(null);
    setStacks((s) => ({ ...s, [tab]: [...s[tab], { name, params, key: `${name}-${++counter.current}` }] }));
  }, [tab]);
  const pop = useCallback(() => {
    // Leaving the sign-in screen without signing in forgets the heart that was waiting.
    if (stacks[tab].at(-1)?.name === 'SignIn') wish.current = null;
    setStacks((s) => ({ ...s, [tab]: s[tab].length > 1 ? s[tab].slice(0, -1) : s[tab] }));
  }, [tab, stacks]);
  const switchTab = useCallback((next: Tab) => {
    setQuickId(null);
    if (next === tab) setStacks((s) => ({ ...s, [next]: [s[next][0]] }));
    setTab(next);
  }, [tab]);
  const goHome = useCallback(() => {
    setQuickId(null);
    setStacks((s) => ({ ...s, Home: [tabRoot('Home')] }));
    setTab('Home');
  }, []);
  /** After ordering, Back goes home, never to checkout. */
  const showPlacedOrder = useCallback((orderToken: string) => {
    setStacks((s) => ({ ...s, Cart: [tabRoot('Cart')], Home: [tabRoot('Home'), { name: 'Order', params: { token: orderToken }, key: `Order-${++counter.current}` }] }));
    setTab('Home');
  }, []);

  /** Kept on disk before anything is sent, so a retry after a crash reuses the same order key. */
  const setDraft = useCallback(async (patch: Partial<Draft>) => {
    draftRef.current = { ...draftRef.current, ...patch };
    setDraftState(draftRef.current);
    await AsyncStorage.setItem('draft', JSON.stringify(draftRef.current));
  }, []);

  const saveCart = useCallback((next: CartItem[]) => {
    // A changed cart is a new order: retrying the old key would return the old one and drop these items.
    if (draftRef.current.client_key && JSON.stringify(next) !== JSON.stringify(cartRef.current)) setDraft({ client_key: '' });
    cartRef.current = next;
    setCart(next);
    AsyncStorage.setItem('cart', JSON.stringify(next));
  }, []);
  const add = useCallback((variantId: number, name: string, preorder: boolean) => {
    const result = addToCart(cartRef.current, variantId, name, preorder);
    saveCart(result.cart);
    return result.result;
  }, [saveCart]);
  const changeQty = useCallback((variantId: number, qty: number) => saveCart(setQty(cartRef.current, variantId, qty)), [saveCart]);
  const remove = useCallback((variantId: number) => saveCart(cartRef.current.filter((i) => i.variant_id !== variantId)), [saveCart]);

  const rememberGuestOrder = useCallback(async (order: GuestOrder) => {
    const next = [order, ...guestOrders.filter((o) => o.token !== order.token)].slice(0, 20);
    setGuestOrders(next);
    await AsyncStorage.setItem('guestOrders', JSON.stringify(next));
  }, [guestOrders]);
  /** An order that is on an account is no longer "on this phone". `links` are tokens or whole order links. */
  const forgetGuestOrders = useCallback((links: string[]) => {
    setGuestOrders((orders) => {
      const next = orders.filter((o) => !links.some((link) => link.includes(o.token)));
      AsyncStorage.setItem('guestOrders', JSON.stringify(next));
      return next;
    });
  }, []);

  const loadConfig = useCallback(async () => {
    setConfigFailed(false);
    try {
      const next = await api<Config>('config');
      setConfig(next);
      AsyncStorage.setItem('config', JSON.stringify(next));
    } catch {
      setConfigFailed(true);
    }
  }, []);

  const forget = useCallback(async () => {
    session.token = null;
    setToken(null);
    setAccount(null);
    // Their screens and saved delivery details do not stay on the phone.
    setStacks((s) => Object.fromEntries(Object.entries(s).map(([name, stack]) => [name, stack.filter((r) => !['Orders', 'Payments', 'Profile'].includes(r.name))])) as Record<Tab, Route[]>);
    await setDraft(emptyDraft);
    await SecureStore.deleteItemAsync('token');
  }, [setDraft]);

  const loadAccount = useCallback(async () => {
    if (!session.token) return;
    try {
      setAccount(await api<Account>('me'));
    } catch {
      // Offline keeps the sign-in; a refused token is handled by onUnauthorized.
    }
  }, []);

  session.onNetwork = setOnline;
  session.onUnauthorized = () => {
    // Several calls can be refused at once; say it once.
    if (!session.token) return;
    forget();
    Alert.alert(t('account.signIn'), t('app.sessionEnded'));
    push('SignIn');
  };
  session.locale = locale;

  useEffect(() => {
    (async () => {
      const stored = Object.fromEntries(await AsyncStorage.multiGet(['locale', 'theme', 'cart', 'draft', 'guestOrders', 'config']));
      const device = String(I18nManager.getConstants().localeIdentifier ?? Intl.DateTimeFormat().resolvedOptions().locale);
      session.locale = stored.locale ?? (device.startsWith('bn') ? 'bn' : 'en');
      setLocaleState(session.locale as Locale);
      setMode(stored.theme as 'light' | 'dark' | null);
      cartRef.current = loadCart(stored.cart);
      setCart(cartRef.current);
      try {
        draftRef.current = { ...emptyDraft, ...JSON.parse(stored.draft ?? '{}') };
        setDraftState(draftRef.current);
        setGuestOrders(JSON.parse(stored.guestOrders ?? '[]'));
        if (stored.config) setConfig(JSON.parse(stored.config));
      } catch {
        // A damaged entry is simply dropped.
      }
      session.token = await SecureStore.getItemAsync('token').catch(() => null);
      setToken(session.token);
      setReady(true);
      loadConfig();
      loadAccount();
    })();
  }, []);

  // The saved delivery area decides the charge, so it wins over the default each time it is loaded or changed.
  useEffect(() => {
    if (account?.zone) setDraft({ zone: account.zone });
  }, [account?.zone]);

  // Server-made text (names of blocks, messages) follows the language, so ask again.
  const setLocale = useCallback((next: Locale) => {
    session.locale = next;
    setLocaleState(next);
    AsyncStorage.setItem('locale', next);
  }, []);
  const toggleTheme = useCallback(() => {
    const next = dark ? 'light' : 'dark';
    setMode(next);
    AsyncStorage.setItem('theme', next);
  }, [dark]);

  const setWishlist = (ids: number[]) => setAccount((a) => (a ? { ...a, wishlist: ids } : a));

  const toggleWish = useCallback(async (id: number) => {
    if (!token) {
      wish.current = id;
      toast(t('app.signInToSave'));
      push('SignIn');
      return;
    }
    const before = account?.wishlist ?? [];
    setWishlist(before.includes(id) ? before.filter((x) => x !== id) : [...before, id]);
    try {
      await api(`me/favourites/${id}`, { method: 'POST' });
      if (!account) loadAccount();
    } catch (e) {
      setWishlist(before);
      toast(message(e));
    }
  }, [token, account, push, t, toast, message, loadAccount]);

  /** After register or sign in: keep the token, save the waiting heart, offer this phone's guest orders. */
  const signedIn = useCallback(async (result: { token: string; account: Account }, stay: boolean) => {
    session.token = result.token;
    setToken(result.token);
    setAccount(result.account);
    if (stay) await SecureStore.setItemAsync('token', result.token);
    else await SecureStore.deleteItemAsync('token');

    const id = wish.current;
    wish.current = null;
    if (id && !result.account.wishlist.includes(id)) {
      await api(`me/favourites/${id}`, { method: 'POST' }).then(loadAccount).catch(() => {});
    }
    // Pop the sign-in screens and return to where the shopper was.
    setStacks((s) => ({ ...s, [tab]: s[tab].filter((r) => r.name !== 'SignIn' && r.name !== 'Register') }));

    if (guestOrders.length) {
      Alert.alert(t('app.guestOrders'), t('app.claimAsk'), [
        { text: t('app.notNow'), style: 'cancel' },
        {
          text: t('app.claimYes'),
          onPress: async () => {
            const added: string[] = [];
            for (const order of guestOrders) {
              try {
                await api('me/orders/claim', { body: { link: order.token } });
                added.push(order.token);
              } catch (e) {
                // An order under another number is refused; anything else ends the round.
                if (!(e instanceof ApiError && e.status === 422)) break;
              }
            }
            forgetGuestOrders(added);
            toast(t('app.claimed', { n: added.length }));
          },
        },
      ]);
    }
  }, [tab, guestOrders, t, toast, loadAccount, forgetGuestOrders]);

  const signOut = useCallback(async () => {
    try {
      await api('auth/logout', { method: 'POST' });
    } catch (e) {
      // A refused token is already signed out; without a connection the server would keep it.
      if (!(e instanceof ApiError && e.status === 401)) return toast(message(e));
    }
    await forget();
  }, [forget, message, toast]);

  return {
    ready, locale, setLocale, colors, dark, mode, toggleTheme, t, toast, message,
    config, configFailed, loadConfig, online,
    token, account, setAccount, loadAccount, signedIn, signOut, toggleWish, wishWaiting: () => wish.current !== null,
    cart, add, changeQty, remove, saveCart, draft, setDraft, guestOrders, rememberGuestOrder, forgetGuestOrders,
    tab, stacks, push, pop, switchTab, goHome, showPlacedOrder, quickId, setQuickId,
  };
}

const Context = createContext<ReturnType<typeof useStore> | null>(null);
export const useApp = () => useContext(Context)!;

export function AppProvider({ children }: { children: React.ReactNode }) {
  return <Context.Provider value={useStore()}>{children}</Context.Provider>;
}

/** Whether the screen this is used in is the one being looked at. */
export const Focus = createContext(true);
export const useFocused = () => useContext(Focus);

/** GET a path; again when it changes, when the language changes, and when the screen is returned to. */
export function useLoad<T>(path: string | null) {
  const { locale } = useApp();
  const focused = useFocused();
  const [state, setState] = useState<{ data?: T; error?: ApiError; loading: boolean; path: string | null }>({ loading: true, path });
  const latest = useRef(0);

  const reload = useCallback(async () => {
    if (path === null) return;
    const run = ++latest.current;
    setState((s) => ({ ...s, data: s.path === path ? s.data : undefined, path, error: undefined, loading: true }));
    try {
      const data = await api<T>(path);
      if (run === latest.current) setState({ data, loading: false, path });
    } catch (e) {
      // What is already on screen stays; the screen says it may be old.
      if (run === latest.current) setState((s) => ({ ...s, error: e as ApiError, loading: false }));
    }
  }, [path]);

  useEffect(() => {
    if (focused) reload();
  }, [reload, locale, focused]);

  return { ...state, data: state.path === path ? state.data : undefined, reload };
}

/** A paginated list that grows as it is scrolled. `path` may already carry a query. */
export function usePaged<T>(path: string) {
  const { locale } = useApp();
  const focused = useFocused();
  const [state, setState] = useState<{ items?: T[]; page: number; last: number; error?: ApiError; loading: boolean; path: string }>({ page: 0, last: 1, loading: false, path });
  const run = useRef(0);
  const busy = useRef(false);

  const fetchPage = useCallback(async (page: number) => {
    const id = page === 1 ? ++run.current : run.current;
    busy.current = true;
    setState((s) => ({ ...s, items: s.path === path ? s.items : undefined, path, loading: true, error: undefined }));
    try {
      const data = await api<{ data: T[]; current_page: number; last_page: number }>(`${path}${path.includes('?') ? '&' : '?'}page=${page}`);
      if (id !== run.current) return;
      setState((s) => ({ items: page === 1 ? data.data : [...(s.items ?? []), ...data.data], page: data.current_page, last: data.last_page, loading: false, path }));
    } catch (e) {
      if (id === run.current) setState((s) => ({ ...s, error: e as ApiError, loading: false }));
    } finally {
      if (id === run.current) busy.current = false;
    }
  }, [path]);

  // Returning to a screen reloads it only if it is a single page, so a long scroll is not thrown away.
  const loadedFor = useRef('');
  useEffect(() => {
    const key = `${path}|${locale}`;
    if (!focused || (loadedFor.current === key && state.page > 1)) return;
    loadedFor.current = key;
    fetchPage(1);
  }, [fetchPage, locale, focused]);

  const more = () => {
    if (!busy.current && !state.error && state.page < state.last) fetchPage(state.page + 1);
  };
  return { ...state, items: state.path === path ? state.items : undefined, more, reload: () => fetchPage(state.items ? state.page + 1 : 1), refresh: () => fetchPage(1) };
}
