import React, { useEffect, useState } from 'react';
import { Alert, Image, View } from 'react-native';
import { api, ApiError, BASE } from '../api';
import { sized } from '../img';
import { useApp, useLoad, usePaged } from '../app';
import PagedList from '../components/PagedList';
import { usePicker } from '../components/PaymentFields';
import { ProductGrid } from '../components/ProductCard';
import type { Account as AccountData, Card as ProductCardData, Picked } from '../types';
import { Button, Card, Empty, ErrorText, Field, Header, LinkRow, Loaded, money, Photo, Radio, Row, Screen, T, useLink } from '../ui';
import { PageLinks } from './Browse';

/** A form that shows the server's field errors and cannot be sent twice at once. */
function useSubmit() {
  const { message } = useApp();
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [failure, setFailure] = useState('');
  const [sending, setSending] = useState(false);
  const submit = async (work: () => Promise<void>) => {
    if (sending) return;
    setSending(true);
    setErrors({});
    setFailure('');
    try {
      await work();
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});
      // Field errors show under their fields; anything else below the form.
      if (!Object.keys(error.errors ?? {}).length) setFailure(message(error));
    } finally {
      setSending(false);
    }
  };
  return { errors, failure, sending, submit };
}

export function SignIn({ register, asTab }: { register?: boolean; asTab?: boolean }) {
  const { t, push, signedIn, online, config, wishWaiting } = useApp();
  const [form, setForm] = useState({ name: '', phone: '', password: '', password_confirmation: '' });
  const [stay, setStay] = useState(true);
  const { errors, failure, sending, submit } = useSubmit();
  const set = (key: keyof typeof form) => (value: string) => setForm((f) => ({ ...f, [key]: value }));

  const send = () => submit(async () => {
    const result = await api<{ token: string; account: AccountData }>(register ? 'auth/register' : 'auth/login', { body: register ? form : { phone: form.phone, password: form.password } });
    await signedIn(result, stay);
  });

  return (
    <Screen title={t(register ? 'account.register' : 'account.signIn')} back={!asTab}>
      {register ? null : (
        <View style={{ alignItems: 'center', gap: 8 }}>
          {config?.logo ? <Image source={{ uri: sized(BASE, config.logo, 224) }} style={{ width: 112, height: 112, borderRadius: 56 }} accessibilityLabel={config.name} /> : null}
          <T v="h2">{t('app.welcome')}</T>
        </View>
      )}
      {wishWaiting() ? <T v="caption" style={{ textAlign: 'center' }}>{t('app.signInToSave')}</T> : null}
      {register ? <Field label={t('account.name')} value={form.name} onChangeText={set('name')} maxLength={120} error={errors.name?.[0]} /> : null}
      <Field label={t('account.phone')} value={form.phone} onChangeText={set('phone')} maxLength={20} keyboardType="phone-pad" autoComplete="tel" error={errors.phone?.[0]} />
      <Field label={t('account.password')} value={form.password} onChangeText={set('password')} secureTextEntry autoCapitalize="none" autoComplete="password" error={errors.password?.[0]} />
      {register ? (
        <>
          <T v="caption">{t('app.passwordHint')}</T>
          <Field label={t('account.confirm')} value={form.password_confirmation} onChangeText={set('password_confirmation')} secureTextEntry autoCapitalize="none" />
        </>
      ) : null}
      <Radio check label={t('account.remember')} on={stay} onPress={() => setStay(!stay)} />
      <ErrorText>{failure}</ErrorText>
      <Button title={t(register ? 'account.register' : 'account.signIn')} busy={sending} disabled={!online} onPress={send} />
      {register ? null : (
        <>
          <Button outline title={t('account.noAccount')} onPress={() => push('Register')} />
          <T v="caption">{t('account.forgot')}</T>
        </>
      )}
    </Screen>
  );
}

export function OpenLink() {
  const { t } = useApp();
  const follow = useLink();
  const [link, setLink] = useState('');
  return (
    <Card>
      <Field label={t('app.openLinkHint')} value={link} onChangeText={setLink} autoCapitalize="none" />
      <Button outline title={t('app.openLink')} disabled={!link.trim()} onPress={() => follow(link) && setLink('')} />
    </Card>
  );
}

export function Account() {
  const { t, token, account, loadAccount, push, signOut, locale, setLocale, mode, toggleTheme, guestOrders } = useApp();
  useEffect(() => {
    if (token) loadAccount();
  }, [token]);

  return (
    <Screen title={t('ui.account')} back={false} refresh={token ? loadAccount : undefined}>
      {token ? (
        <Card>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
            <Photo url={account?.avatar} name={account?.name ?? ''} size={64} style={{ width: 64, height: 64, borderRadius: 32 }} />
            <View style={{ flex: 1 }}>
              <T v="h3">{account?.name ?? '…'}</T>
              <T>{account?.phone}</T>
            </View>
          </View>
          <LinkRow title={t('account.orders')} onPress={() => push('Orders')} />
          <LinkRow title={t('account.payments')} onPress={() => push('Payments')} />
          <LinkRow title={t('account.profile')} onPress={() => push('Profile')} />
        </Card>
      ) : (
        <Card>
          <Button title={t('account.signIn')} onPress={() => push('SignIn')} />
          <Button outline title={t('account.register')} onPress={() => push('Register')} />
        </Card>
      )}
      {guestOrders.length ? (
        <Card>
          <T v="h3">{t('app.guestOrders')}</T>
          {guestOrders.map((o) => <Button key={o.token} outline title={`${o.number} · ${new Date(o.placedAt).toLocaleDateString()}`} onPress={() => push('Order', { token: o.token })} />)}
        </Card>
      ) : null}
      <OpenLink />
      <LinkRow title={t('app.language')} value={locale === 'en' ? 'English' : 'বাংলা'} onPress={() => setLocale(locale === 'en' ? 'bn' : 'en')} />
      <LinkRow title={t('app.theme')} value={t(`app.${mode ?? 'system'}`)} onPress={toggleTheme} />
      <PageLinks />
      {token ? <Button outline title={t('account.logout')} onPress={signOut} /> : null}
    </Screen>
  );
}

type OrderRow = {
  id: number; number: string; date: string; total: number; status: string; stage: string | null; expired: boolean;
  items: string; variants: number[]; token: string; can_cancel: boolean;
};

export function Orders() {
  const { t, push, online, message, toast, forgetGuestOrders } = useApp();
  const list = usePaged<OrderRow>('me/orders');
  const [link, setLink] = useState('');
  const { errors, failure, sending, submit } = useSubmit();

  const claim = () => submit(async () => {
    await api('me/orders/claim', { body: { link } });
    forgetGuestOrders([link]);
    setLink('');
    toast(t('app.saved'));
    list.refresh();
  });
  const cancel = (order: OrderRow) => Alert.alert(t('account.cancel'), t('account.cancelConfirm', { number: order.number }), [
    { text: t('app.keep'), style: 'cancel' },
    {
      text: t('account.cancel'),
      style: 'destructive',
      onPress: () => api(`me/orders/${order.id}/cancel`, { method: 'POST' }).catch((e) => toast(message(e))).finally(list.refresh),
    },
  ]);

  return (
    <View style={{ flex: 1 }}>
      <Header title={t('account.orders')} />
      <PagedList
        list={list}
        keyOf={(o) => String(o.id)}
        empty={<Empty icon="receipt-outline" text={t('account.noOrders')} />}
        head={(
          <Card>
            <T v="h3">{t('account.claimTitle')}</T>
            <T v="caption">{t('account.claimHelp')}</T>
            <Field label={t('account.claimLink')} value={link} onChangeText={setLink} autoCapitalize="none" error={errors.link?.[0]} />
            <ErrorText>{failure}</ErrorText>
            <Button outline title={t('account.claim')} busy={sending} disabled={!link.trim() || !online} onPress={claim} />
          </Card>
        )}
        render={(o) => (
          <Card>
            <Row strong label={o.number} value={money(o.total)} />
            <T v="caption">{o.date}</T>
            <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}>
              {o.variants.slice(0, 3).map((v) => <Photo key={v} variant={v} size={48} style={{ width: 48, height: 48, borderRadius: 12 }} />)}
              <T style={{ flex: 1 }}>{o.items}</T>
            </View>
            <T v="label">{o.expired ? t('order.expired') : o.stage ? t(`order.stage.${o.stage}`) : t(`order.status.${o.status}`)}</T>
            <Button title={t('account.view')} onPress={() => push('Order', { token: o.token })} />
            {o.can_cancel ? <Button outline danger title={t('account.cancel')} disabled={!online} onPress={() => cancel(o)} /> : null}
          </Card>
        )}
      />
    </View>
  );
}

export function Payments() {
  const { t } = useApp();
  const list = usePaged<{ id: number; number: string; date: string; method: string; amount: number; status: string; trx_id: string | null }>('me/payments');
  return (
    <View style={{ flex: 1 }}>
      <Header title={t('account.payments')} />
      <PagedList
        list={list}
        keyOf={(p) => String(p.id)}
        empty={<Empty icon="card-outline" text={t('account.noPayments')} />}
        render={(p) => (
          <Card>
            <Row strong label={p.number} value={money(p.amount)} />
            <T v="caption">{p.date} · {t(`checkout.methods.${p.method}`)}{p.trx_id ? ` · ${p.trx_id}` : ''}</T>
            <T v="label">{t(`account.sent.${p.status}`)}</T>
          </Card>
        )}
      />
    </View>
  );
}

export function Wishlist() {
  const { token } = useApp();
  return token ? <Saved /> : <SignIn asTab />;
}

function Saved() {
  const { t, account, goHome } = useApp();
  const load = useLoad<{ products: ProductCardData[] }>('me/favourites');
  // Hearts tapped here or elsewhere show at once, before the next fetch.
  const products = (load.data?.products ?? []).filter((p) => !account || account.wishlist.includes(p.id));

  return (
    <Screen title={t('ui.wishlist')} back={false} refresh={load.reload}>
      <Loaded load={load}>
        {() => products.length ? <ProductGrid products={products} /> : <Empty icon="heart-outline" text={t('account.noFavourites')} action={t('app.goShop')} onPress={goHome} />}
      </Loaded>
    </Screen>
  );
}

export function Profile() {
  const { t, setAccount, online } = useApp();
  const load = useLoad<AccountData>('me');
  const [form, setForm] = useState<{ name: string; address: string; thana: string; district: string; zone: string } | null>(null);
  const [avatar, setAvatar] = useState<Picked | null>(null);
  const profile = useSubmit();
  const password = useSubmit();
  const [secret, setSecret] = useState({ current_password: '', password: '', password_confirmation: '' });
  const picker = usePicker('avatar', 2, setAvatar, true);
  const { toast } = useApp();

  useEffect(() => {
    const a = load.data;
    if (a && !form) setForm({ name: a.name, address: a.address ?? '', thana: a.thana ?? '', district: a.district ?? '', zone: a.zone ?? 'inside' });
  }, [load.data]);

  const save = () => profile.submit(async () => {
    const body = new FormData();
    for (const [key, value] of Object.entries(form!)) body.append(key, value);
    if (avatar) body.append('avatar', avatar as any);
    setAccount(await api<AccountData>('me', { body }));
    setAvatar(null);
    toast(t('app.saved'));
    load.reload();
  });
  const change = () => password.submit(async () => {
    await api('me/password', { method: 'PUT', body: secret });
    setSecret({ current_password: '', password: '', password_confirmation: '' });
    toast(t('app.passwordChanged'));
  });

  return (
    <Screen title={t('account.profile')}>
      <Loaded load={load}>
        {(a) => form ? (
          <>
            <View style={{ alignItems: 'center', gap: 8 }}>
              <LocalOrRemote local={avatar?.uri} url={a.avatar} name={a.name} />
              <Button outline title={`${t('account.photo')} · ${t('app.changePhoto')}`} onPress={picker.pick} />
              <ErrorText>{picker.error || profile.errors.avatar?.[0]}</ErrorText>
            </View>
            <Field label={t('account.name')} value={form.name} maxLength={120} onChangeText={(name) => setForm({ ...form, name })} error={profile.errors.name?.[0]} />
            <T v="h3">{t('account.delivery')}</T>
            <Field label={t('checkout.address')} value={form.address} maxLength={150} onChangeText={(address) => setForm({ ...form, address })} error={profile.errors.address?.[0]} />
            <View style={{ flexDirection: 'row', gap: 12 }}>
              {(['thana', 'district'] as const).map((key) => (
                <View key={key} style={{ flex: 1 }}>
                  <Field label={t(`checkout.${key}`)} value={form[key]} maxLength={50} onChangeText={(v) => setForm({ ...form, [key]: v })} error={profile.errors[key]?.[0]} />
                </View>
              ))}
            </View>
            {['inside', 'outside'].map((zone) => <Radio key={zone} label={t(`checkout.${zone}`)} on={form.zone === zone} onPress={() => setForm({ ...form, zone })} />)}
            <ErrorText>{profile.failure}</ErrorText>
            <Button title={t('account.save')} busy={profile.sending} disabled={!online} onPress={save} />

            <T v="h3">{t('account.changePassword')}</T>
            {([['current_password', 'account.currentPassword'], ['password', 'account.newPassword'], ['password_confirmation', 'account.confirm']] as const).map(([key, label]) => (
              <Field key={key} label={t(label)} value={secret[key]} secureTextEntry autoCapitalize="none" onChangeText={(v) => setSecret({ ...secret, [key]: v })} error={password.errors[key]?.[0]} />
            ))}
            <ErrorText>{password.failure}</ErrorText>
            <Button outline title={t('account.changePassword')} busy={password.sending} disabled={!online} onPress={change} />
          </>
        ) : null}
      </Loaded>
    </Screen>
  );
}

function LocalOrRemote({ local, url, name }: { local?: string; url: string | null; name: string }) {
  const style = { width: 96, height: 96, borderRadius: 48 };
  return local ? <Image source={{ uri: local }} style={style} /> : <Photo url={url} name={name.slice(0, 1)} size={96} style={style} />;
}
