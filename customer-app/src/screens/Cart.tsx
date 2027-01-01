import * as Crypto from 'expo-crypto';
import React, { useEffect, useRef, useState } from 'react';
import { View } from 'react-native';
import { api, ApiError } from '../api';
import { emptyDraft, useApp, useFocused } from '../app';
import PaymentFields, { MethodList } from '../components/PaymentFields';
import { MAX_QTY } from '../cart';
import type { Draft, Order, Quote } from '../types';
import { Button, Card, Empty, ErrorText, Field, IconButton, money, Photo, Radio, Row, Screen, Skeleton, T } from '../ui';
import { Sections } from './Product';

/** The server's price for the cart. Asked again on every change; late answers are dropped. */
function useQuote() {
  const { cart, draft, locale, config } = useApp();
  const focused = useFocused();
  const [state, setState] = useState<{ quote?: Quote; errors: Record<string, string[]>; failed?: ApiError; loading: boolean }>({ errors: {}, loading: false });
  const latest = useRef(0);
  const items = cart.map((i) => ({ variant_id: i.variant_id, qty: i.qty }));

  const refresh = async () => {
    const run = ++latest.current;
    if (!items.length) return setState({ errors: {}, loading: false });
    setState((s) => ({ ...s, loading: true }));
    try {
      const quote = await api<Quote>('quote', { body: { items, zone: draft.zone, coupon: draft.coupon || null } });
      if (run === latest.current) setState({ quote, errors: {}, loading: false });
    } catch (e) {
      const error = e as ApiError;
      if (run === latest.current) setState({ errors: error.errors, failed: error.status === 422 ? undefined : error, loading: false });
    }
  };
  useEffect(() => {
    if (focused) refresh();
  }, [JSON.stringify(items), draft.zone, draft.coupon, locale, focused, config?.checkout]);

  return { ...state, refresh };
}

function Summary({ quote }: { quote: Quote }) {
  const { t } = useApp();
  return (
    <Card>
      <Row label={t('checkout.subtotal')} value={money(quote.subtotal)} />
      {quote.discount_total ? <Row label={t('checkout.discount')} value={`−${money(quote.discount_total)}`} /> : null}
      {quote.tax_total ? <Row label={t('checkout.tax')} value={money(quote.tax_total)} /> : null}
      <Row label={t('checkout.delivery')} value={money(quote.delivery_charge)} />
      <Row strong label={t('checkout.total')} value={money(quote.total)} />
      {quote.type === 'preorder' && quote.deposit !== null ? (
        <>
          <Row strong label={t('checkout.payNow')} value={money(quote.deposit)} />
          <Row label={t('checkout.balance')} value={money(Math.round((quote.total - quote.deposit) * 100) / 100)} />
        </>
      ) : null}
    </Card>
  );
}

export function Cart() {
  const { t, cart, changeQty, remove, draft, setDraft, goHome, push, colors, config, message } = useApp();
  const { quote, errors, failed, loading, refresh } = useQuote();
  const [coupon, setCoupon] = useState(draft.coupon);
  // A refused coupon is taken off the quote, so the totals stay; what was typed and why stays on screen.
  const [refused, setRefused] = useState('');
  useEffect(() => {
    if (!errors.coupon) return;
    setRefused(errors.coupon[0]);
    setDraft({ coupon: '' });
  }, [errors.coupon?.[0]]);
  useEffect(() => {
    if (!refused) setCoupon(draft.coupon);
  }, [draft.coupon]);
  const apply = () => {
    setRefused('');
    setDraft({ coupon: coupon.trim() });
  };

  if (!cart.length) {
    return (
      <Screen title={t('ui.cartTab')} back={false}>
        <Empty icon="cart-outline" text={t('checkout.empty')} action={t('app.goShop')} onPress={goHome} />
      </Screen>
    );
  }

  return (
    <Screen
      title={t('ui.cartTab')}
      back={false}
      refresh={refresh}
      footer={<Button title={t('goToCheckout')} disabled={!quote || loading} busy={loading} onPress={() => push('Checkout')} />}>
      <Sections zone="checkout" />
      {cart.map((item, i) => (
        <Card key={item.variant_id}>
          <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center' }}>
            <Photo variant={item.variant_id} name={item.name} size={64} style={{ width: 64, height: 64, borderRadius: 12 }} />
            <T style={{ flex: 1 }}>{quote?.lines[i]?.name ?? item.name}</T>
            <IconButton icon="trash-outline" label={`${t('checkout.remove')}: ${item.name}`} onPress={() => remove(item.variant_id)} />
          </View>
          <View style={{ flexDirection: 'row', alignItems: 'center' }}>
            <IconButton icon="remove-circle-outline" label={t('app.less')} disabled={item.qty <= 1} onPress={() => changeQty(item.variant_id, item.qty - 1)} />
            <T v="h3" accessibilityLabel={`${t('checkout.qty')} ${item.qty}`} style={{ minWidth: 28, textAlign: 'center' }}>{item.qty}</T>
            <IconButton icon="add-circle-outline" label={t('app.more')} disabled={item.qty >= MAX_QTY} onPress={() => changeQty(item.variant_id, item.qty + 1)} />
            <View style={{ flex: 1 }} />
            {quote?.lines[i] ? <T v="price" color={colors.primary}>{money(quote.lines[i].line_total)}</T> : null}
          </View>
          <ErrorText>{errors[`items.${i}.qty`]?.[0]}</ErrorText>
        </Card>
      ))}
      <View style={{ gap: 8 }}>
        <Field label={t('checkout.coupon')} value={coupon} maxLength={40} autoCapitalize="characters" onChangeText={(v) => { setRefused(''); setCoupon(v); }} onSubmitEditing={apply} error={errors.coupon?.[0] ?? refused} />
        <Button outline title={t('app.apply')} onPress={apply} />
      </View>
      <View style={{ gap: 8 }} accessibilityRole="radiogroup">
        <T v="h3">{t('checkout.zone')}</T>
        {(['inside', 'outside'] as const).map((zone) => (
          <Radio key={zone} label={t(`checkout.${zone}`)} detail={config ? money(config.payment[`delivery_${zone}`] ?? 0) : undefined} on={draft.zone === zone} onPress={() => setDraft({ zone })} />
        ))}
      </View>
      {quote ? <Summary quote={quote} /> : loading ? <Skeleton /> : null}
      {failed ? (
        <>
          <ErrorText>{message(failed)}</ErrorText>
          <Button outline title={t('app.retry')} onPress={refresh} />
        </>
      ) : null}
    </Screen>
  );
}

const FIELDS = [['name', 120], ['phone', 20], ['address', 150], ['thana', 50], ['district', 50]] as const;

export function Checkout() {
  const app = useApp();
  const { t, cart, draft, setDraft, config, account, token, saveCart, rememberGuestOrder, showPlacedOrder, online, message, switchTab } = app;
  const { quote, errors: quoteErrors, loading, refresh } = useQuote();
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [failure, setFailure] = useState('');
  const [sending, setSending] = useState(false);
  const inFlight = useRef(false);

  /** What was said about a field goes once it is changed. */
  const edit = (patch: Partial<Draft>) => {
    setFailure('');
    setErrors((e) => Object.fromEntries(Object.entries(e).filter(([key]) => !(key in patch))));
    setDraft(patch);
  };

  // A signed-in shopper's saved address fills the fields still empty.
  useEffect(() => {
    if (!account) return;
    const patch: Record<string, string> = {};
    for (const [key] of FIELDS) if (!draft[key] && account[key]) patch[key] = account[key] as string;
    if (Object.keys(patch).length) setDraft(patch);
  }, [account]);

  const methods = (config?.methods ?? []).filter((m) => !(quote?.type === 'preorder' && m === 'cod'));
  const method = methods.includes(draft.payment_method) ? draft.payment_method : methods[0] ?? '';
  const amount = quote ? money(quote.deposit ?? quote.total) : '';

  const place = async () => {
    // A double tap arrives before the button is drawn disabled.
    if (inFlight.current) return;
    inFlight.current = true;
    setSending(true);
    setErrors({});
    setFailure('');
    const key = draft.client_key || Crypto.randomUUID();
    try {
      // Saved before sending: every retry, even after a crash, is the same order to the server.
      await setDraft({ client_key: key, payment_method: method });
      const body = new FormData();
      body.append('client_key', key);
      cart.forEach((item, i) => {
        body.append(`items[${i}][variant_id]`, String(item.variant_id));
        body.append(`items[${i}][qty]`, String(item.qty));
      });
      for (const [field] of FIELDS) body.append(field, draft[field]);
      body.append('zone', draft.zone);
      body.append('coupon', draft.coupon);
      body.append('payment_method', method);
      if (method !== 'cod') {
        body.append('trx_id', draft.trx_id);
        body.append('sender', draft.sender);
        if (draft.screenshot) body.append('screenshot', draft.screenshot as any);
      }
      const result = await api<{ token: string; order: Order }>('orders', { body });
      if (!token) await rememberGuestOrder({ token: result.token, number: result.order.number, placedAt: new Date().toISOString() });
      saveCart([]);
      await setDraft({ ...emptyDraft, name: draft.name, phone: draft.phone, address: draft.address, thana: draft.thana, district: draft.district, zone: account?.zone ?? draft.zone });
      showPlacedOrder(result.token);
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});
      setFailure(message(error));
      if (error.status === 422) refresh();
    } finally {
      inFlight.current = false;
      setSending(false);
    }
  };

  const field = ([key, max]: (typeof FIELDS)[number]) => (
    <Field key={key} label={t(`checkout.${key}`)} value={draft[key]} maxLength={max} keyboardType={key === 'phone' ? 'phone-pad' : 'default'} autoCapitalize={key === 'phone' ? 'none' : 'words'} onChangeText={(v) => edit({ [key]: v })} error={errors[key]?.[0]} />
  );

  const itemError = Object.keys({ ...quoteErrors, ...errors }).find((k) => k.startsWith('items'));

  return (
    <Screen
      title={t('checkout.title')}
      footer={(
        <>
          <ErrorText>{failure}</ErrorText>
          <Button title={t('checkout.place')} busy={sending} disabled={!quote || loading || !methods.length || !online} onPress={place} />
        </>
      )}>
      {itemError || quoteErrors.coupon || errors.coupon ? (
        <Card>
          <ErrorText>{(errors[itemError ?? ''] ?? quoteErrors[itemError ?? ''] ?? errors.coupon ?? quoteErrors.coupon)?.[0]}</ErrorText>
          <Button outline title={t('app.goCart')} onPress={() => switchTab('Cart')} />
        </Card>
      ) : null}
      {quote ? <Summary quote={quote} /> : loading ? <Skeleton /> : null}
      <T v="h3">{t('checkout.delivery')}</T>
      {FIELDS.slice(0, 3).map(field)}
      <View style={{ flexDirection: 'row', gap: 12 }}>
        {FIELDS.slice(3).map((f) => <View key={f[0]} style={{ flex: 1 }}>{field(f)}</View>)}
      </View>
      <View style={{ gap: 8 }} accessibilityRole="radiogroup">
        <T v="label">{t('checkout.zone')}</T>
        {(['inside', 'outside'] as const).map((zone) => <Radio key={zone} label={t(`checkout.${zone}`)} on={draft.zone === zone} onPress={() => edit({ zone })} />)}
      </View>
      <T v="h3">{t('checkout.payment')}</T>
      {methods.length ? <MethodList methods={methods} value={method} onChange={(payment_method) => edit({ payment_method })} /> : <T>{t('checkout.noMethods')}</T>}
      <ErrorText>{errors.payment_method?.[0]}</ErrorText>
      {method && method !== 'cod' ? (
        <>
          <PaymentFields value={{ ...draft, payment_method: method }} onChange={edit} amount={amount} errors={errors} />
          <T v="caption">{t('checkout.payLater')}</T>
        </>
      ) : null}
      <Sections zone="checkout" below />
    </Screen>
  );
}
