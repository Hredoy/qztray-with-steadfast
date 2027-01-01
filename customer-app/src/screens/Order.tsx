import React, { useState } from 'react';
// shortcut: core Clipboard is deprecated but present in RN 0.81; use expo-clipboard when upgrading.
import { Clipboard, Share, View } from 'react-native';
import { api, ApiError, BASE } from '../api';
import { useApp, useLoad } from '../app';
import PaymentFields, { MethodList, type PaymentValues } from '../components/PaymentFields';
import { progress } from '../progress';
import type { Order as OrderData } from '../types';
import { Button, Card, Empty, ErrorText, Loaded, money, Photo, Row, Screen, T } from '../ui';
import { Sections } from './Product';

function Stepper({ order }: { order: OrderData }) {
  const { t, colors } = useApp();
  const { steps, done } = progress(order);
  return (
    <View style={{ flexDirection: 'row', gap: 4 }} accessible accessibilityLabel={t(`order.progress.${steps[done]}`)}>
      {steps.map((step, i) => (
        <View key={step} style={{ flex: 1, gap: 4 }}>
          <View style={{ height: 6, borderRadius: 3, backgroundColor: i <= done ? colors.primary : colors.line }} />
          <T v={i <= done ? 'tab' : 'caption'} color={i <= done ? colors.fg : colors.mutedFg} style={{ textAlign: 'center' }}>{t(`order.progress.${step}`)}</T>
        </View>
      ))}
    </View>
  );
}

export function Order({ token }: { token: string }) {
  const { t, colors, push, online, goHome, toast } = useApp();
  const load = useLoad<OrderData>(`orders/${token}`);

  if (load.error?.status === 404) {
    return (
      <Screen title="">
        <Empty icon="receipt-outline" text={t('app.orderNotFound')} action={t('app.goShop')} onPress={goHome} />
      </Screen>
    );
  }

  return (
    <Screen title={load.data ? t('order.title', { number: load.data.number }) : ''} refresh={load.reload}>
      <Loaded load={load}>
        {(order) => {
          const failed = ['rejected', 'cancelled'].includes(order.status) || ['returned', 'cancelled'].includes(order.stage ?? '') || order.expired;
          const status = order.expired ? t('order.expired')
            : order.pay_by ? t('order.payWithin', { time: new Date(order.pay_by).toLocaleString() })
              : order.stage ? t(`order.stage.${order.stage}`) : t(`order.status.${order.status}`);
          return (
            <>
              <Sections zone="order" />
              <View accessibilityLiveRegion="polite" style={{ backgroundColor: failed ? colors.errorBg : colors.muted, borderRadius: 16, padding: 16 }}>
                <T v="bold" color={failed ? colors.error : colors.fg}>{status}</T>
              </View>
              {failed ? null : <Stepper order={order} />}
              <ErrorText>{order.reject_reason}</ErrorText>
              {order.arrival ? <T>{t('arrival', { note: order.arrival })}</T> : null}
              {order.parcels.length ? (
                <Card>
                  {order.parcels.map((p) => (
                    <View key={p.courier + p.code} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 8 }}>
                      <T>{p.courier}</T>
                      <T selectable>{p.code}</T>
                    </View>
                  ))}
                </Card>
              ) : null}
              <Card>
                {order.items.map((item, i) => (
                  <View key={i} style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}>
                    <Photo variant={item.product_variant_id} name={item.name} size={48} style={{ width: 48, height: 48, borderRadius: 12 }} />
                    <T style={{ flex: 1 }}>{item.name} × {item.qty}</T>
                    <T>{money(item.line_total)}</T>
                  </View>
                ))}
                <Row label={t('checkout.delivery')} value={money(order.delivery_charge)} />
                <Row strong label={t('checkout.total')} value={money(order.total)} />
                {order.status !== 'rejected' && (order.stage || order.type === 'preorder') ? (
                  <>
                    <Row label={t(order.stage ? 'order.paid' : 'order.deposit')} value={money(order.paid)} />
                    <Row strong label={t('order.due')} value={money(order.due)} />
                  </>
                ) : null}
                <T v="label">{t(`checkout.methods.${order.payment_method}`)}</T>
              </Card>
              {order.proof_pending ? <Card><T accessibilityLiveRegion="polite">{t('order.proofPending')}</T></Card> : null}
              {order.balance_reject_reason ? <ErrorText>{t('order.proofRejected', { reason: order.balance_reject_reason })}</ErrorText> : null}
              {order.can_pay && order.methods.length ? (
                <Button title={t(order.status === 'pending' ? 'order.payFirst' : 'order.payBalance')} disabled={!online || !!load.error} onPress={() => push('Pay', { token })} />
              ) : null}
              <Button outline icon="copy-outline" title={t('app.copyLink')} onPress={() => { Clipboard.setString(`${BASE}/o/${token}`); toast(t('linkCopied')); }} />
              <Button outline icon="share-social-outline" title={t('app.shareLink')} onPress={() => Share.share({ message: `${BASE}/o/${token}` })} />
              <T v="caption" color={colors.mutedFg}>{t('app.keepLink')}</T>
              <Sections zone="order" below />
            </>
          );
        }}
      </Loaded>
    </Screen>
  );
}

export function Pay({ token }: { token: string }) {
  const { t, pop, online, message } = useApp();
  const load = useLoad<OrderData>(`orders/${token}`);
  const [values, setValues] = useState<PaymentValues>({ payment_method: '', trx_id: '', sender: '', screenshot: null });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [failure, setFailure] = useState('');
  const [sending, setSending] = useState(false);
  const order = load.data;
  const method = order?.methods.includes(values.payment_method) ? values.payment_method : order?.methods[0] ?? '';

  const send = async () => {
    setSending(true);
    setErrors({});
    setFailure('');
    try {
      const body = new FormData();
      body.append('payment_method', method);
      body.append('trx_id', values.trx_id);
      body.append('sender', values.sender);
      body.append('screenshot', values.screenshot as any);
      await api(`orders/${token}/payments`, { body });
      pop();
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});
      setFailure(message(error));
      // "Cannot be sent now": the order has moved on, so look again.
      if (error.status === 422) load.reload();
    } finally {
      setSending(false);
    }
  };

  const payable = !!order?.can_pay && !!method;

  return (
    <Screen
      title={t('app.sendPayment')}
      footer={(
        <>
          <ErrorText>{failure}</ErrorText>
          <Button title={t('order.send')} busy={sending} disabled={!payable || !values.screenshot || !online} onPress={send} />
        </>
      )}>
      <Loaded load={load}>
        {(o) => payable ? (
          <>
            <T v="display">{money(o.pay_now)}</T>
            <MethodList methods={o.methods} value={method} onChange={(payment_method) => setValues({ ...values, payment_method })} />
            <PaymentFields value={{ ...values, payment_method: method }} onChange={(patch) => setValues((v) => ({ ...v, ...patch }))} amount={money(o.pay_now)} errors={errors} />
          </>
        ) : <Empty text={t(o.methods.length ? 'order.proofPending' : 'app.cannotPay')} />}
      </Loaded>
    </Screen>
  );
}
