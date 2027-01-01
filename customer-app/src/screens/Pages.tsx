import React, { useState } from 'react';
import { api, ApiError } from '../api';
import { useApp, useLoad } from '../app';
import Blocks from '../components/Blocks';
import { Button, Empty, ErrorText, Field, Loaded, Radio, Screen, T } from '../ui';

/** A written policy, or a page the owner built in the shop editor. */
export function Page({ kind, slug }: { kind: 'page' | 'policy'; slug: string }) {
  const { t, locale } = useApp();
  const load = useLoad<{ title?: string; title_bn?: string | null; text?: string; blocks?: any[] }>(`${kind === 'page' ? 'pages' : 'policies'}/${slug}`);
  const title = kind === 'policy' ? t(`policy.${slug}`) : (locale === 'bn' && load.data?.title_bn) || load.data?.title || '';

  return (
    <Screen title={title} refresh={load.reload}>
      {load.error?.status === 404 ? <Empty text={t('app.notFound')} /> : (
        <Loaded load={load}>
          {(page) => page.text !== undefined ? <T selectable>{page.text}</T> : page.blocks?.length ? <Blocks blocks={page.blocks} /> : <Empty text={t('app.nothingWritten')} />}
        </Loaded>
      )}
    </Screen>
  );
}

const FIELDS = [['name', 'checkout.name', 120], ['phone', 'checkout.phone', 40], ['address', 'checkout.address', 500], ['thana', 'checkout.thana', 100], ['district', 'checkout.district', 100]] as const;

/** The form behind a delivery link sent in chat. No account, and nothing about the customer comes back. */
export function Delivery({ token }: { token: string }) {
  const { t, online, message } = useApp();
  const load = useLoad<null>(`delivery/${token}`);
  const [form, setForm] = useState({ name: '', phone: '', address: '', thana: '', district: '' });
  const [consent, setConsent] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [failure, setFailure] = useState('');
  const [state, setState] = useState<'form' | 'sending' | 'done' | 'gone'>('form');

  const send = async () => {
    setState('sending');
    setErrors({});
    setFailure('');
    try {
      await api(`delivery/${token}`, { body: { ...form, marketing_opt_in: consent } });
      setState('done');
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});
      if (error.status !== 422) setFailure(message(error));
      setState(error.status === 404 ? 'gone' : 'form');
    }
  };

  // Once sent the link is used up, so the later "not found" is not news.
  if (state === 'done') return <Screen title={t('app.deliveryTitle')}><Empty icon="checkmark-circle-outline" text={t('app.thanks')} /></Screen>;
  if (state === 'gone' || load.error?.status === 404) return <Screen title={t('app.deliveryTitle')}><Empty icon="link-outline" text={t('app.linkGone')} /></Screen>;

  return (
    <Screen title={t('app.deliveryTitle')}>
      <Loaded load={load}>
        {() => (
          <>
            {FIELDS.map(([key, label, max]) => (
              <Field key={key} label={t(label)} value={form[key]} maxLength={max} keyboardType={key === 'phone' ? 'phone-pad' : 'default'} onChangeText={(v) => setForm({ ...form, [key]: v })} error={errors[key]?.[0]} />
            ))}
            <Radio check label={t('app.consent')} on={consent} onPress={() => setConsent(!consent)} />
            <ErrorText>{failure}</ErrorText>
            <Button title={t('app.send')} busy={state === 'sending'} disabled={!online} onPress={send} />
          </>
        )}
      </Loaded>
    </Screen>
  );
}
