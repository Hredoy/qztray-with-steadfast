import { Ionicons } from '@expo/vector-icons';
import React, { useEffect, useRef } from 'react';
import {
  ActivityIndicator, Animated, Image, Linking, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View,
  type ImageStyle, type StyleProp, type TextInputProps, type TextProps, type TextStyle, type ViewStyle,
} from 'react-native';
import { BASE } from './api';
import { useApp } from './app';
import { photo, sized } from './img';
import { parseLink } from './links';

const variants = {
  display: [28, '800'], priceLarge: [24, '800'], h1: [22, '700'], h2: [20, '700'], h3: [18, '800'],
  price: [16, '800'], body: [14, '400'], bold: [14, '700'], caption: [12, '400'], label: [12, '600'], tab: [11, '600'],
} as const;

export function T({ v = 'body', color, style, ...props }: TextProps & { v?: keyof typeof variants; color?: string; style?: StyleProp<TextStyle> }) {
  const { colors, locale } = useApp();
  const [size, weight] = variants[v];
  return <Text {...props} style={[{ color: color ?? colors.fg, fontSize: size, fontWeight: weight, lineHeight: size * (locale === 'bn' ? 1.7 : 1.5) }, style]} />;
}

export const money = (n: number) => `৳${n}`;

export function Button({ title, onPress, outline, danger, disabled, busy, style, icon }: {
  title: string; onPress: () => void; outline?: boolean; danger?: boolean; disabled?: boolean; busy?: boolean; style?: StyleProp<ViewStyle>; icon?: keyof typeof Ionicons.glyphMap;
}) {
  const { colors } = useApp();
  const main = danger ? colors.error : colors.primary;
  const ink = disabled ? colors.mutedFg : outline ? main : colors.onPrimary;
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || busy}
      accessibilityRole="button"
      accessibilityState={{ disabled: !!disabled, busy: !!busy }}
      style={({ pressed }) => [s.button, { backgroundColor: disabled ? colors.muted : outline ? 'transparent' : main, borderColor: disabled ? colors.muted : main, opacity: pressed ? 0.75 : 1 }, style]}>
      {busy ? <ActivityIndicator color={ink} /> : icon ? <Ionicons name={icon} size={18} color={ink} /> : null}
      <T v="bold" color={ink} style={{ textAlign: 'center', flexShrink: 1 }}>{title}</T>
    </Pressable>
  );
}

export function IconButton({ icon, label, onPress, color, badge, style, disabled }: {
  icon: keyof typeof Ionicons.glyphMap; label: string; onPress: () => void; color?: string; badge?: number; style?: StyleProp<ViewStyle>; disabled?: boolean;
}) {
  const { colors } = useApp();
  return (
    <Pressable onPress={onPress} disabled={disabled} accessibilityRole="button" accessibilityLabel={label} style={({ pressed }) => [s.icon, { opacity: pressed || disabled ? 0.5 : 1 }, style]}>
      <Ionicons name={icon} size={22} color={color ?? colors.fg} />
      {badge ? <Badge count={badge} /> : null}
    </Pressable>
  );
}

export function Badge({ count }: { count: number }) {
  const { colors } = useApp();
  return (
    <View style={[s.count, { backgroundColor: colors.primary }]}>
      <Text style={{ color: colors.onPrimary, fontSize: 10, fontWeight: '700' }}>{count}</Text>
    </View>
  );
}

export function Field({ label, error, style, ...props }: TextInputProps & { label: string; error?: string }) {
  const { colors } = useApp();
  const [focused, setFocused] = React.useState(false);
  const [shown, setShown] = React.useState(false);
  const { t } = useApp();
  return (
    <View>
      <T v="label" style={{ marginBottom: 4 }}>{label}</T>
      <View style={{ justifyContent: 'center' }}>
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={colors.mutedFg}
        autoCorrect={false}
        {...props}
        onFocus={() => setFocused(true)}
        onBlur={(e) => { setFocused(false); props.onBlur?.(e); }}
        secureTextEntry={props.secureTextEntry && !shown}
        style={[s.field, { color: colors.fg, backgroundColor: colors.card, borderColor: error ? colors.error : focused ? colors.primary : colors.field, borderWidth: focused ? 2 : 1 }, props.secureTextEntry ? { paddingRight: 76 } : null, style]}
      />
        {props.secureTextEntry ? <LinkText title={t(shown ? 'app.hide' : 'app.show')} onPress={() => setShown(!shown)} style={{ position: 'absolute', right: 12 }} /> : null}
      </View>
      <ErrorText>{error}</ErrorText>
    </View>
  );
}

export function LinkText({ title, onPress, style }: { title: string; onPress: () => void; style?: StyleProp<ViewStyle> }) {
  const { colors } = useApp();
  return (
    <Pressable onPress={onPress} accessibilityRole="button" style={[{ minHeight: 48, minWidth: 48, justifyContent: 'center', alignItems: 'flex-end' }, style]}>
      <T v="bold" color={colors.primary}>{title}</T>
    </Pressable>
  );
}

/** A single list row that leads somewhere or changes a setting. */
export function LinkRow({ title, value = '›', onPress }: { title: string; value?: string; onPress: () => void }) {
  const { colors } = useApp();
  return (
    <Pressable onPress={onPress} accessibilityRole="button" style={({ pressed }) => [s.radio, s.between, { alignItems: 'center', borderColor: colors.line, backgroundColor: colors.card, opacity: pressed ? 0.75 : 1 }]}>
      <T style={{ flex: 1 }}>{title}</T>
      <T color={colors.mutedFg}>{value}</T>
    </Pressable>
  );
}

export function ErrorText({ children }: { children?: string | null }) {
  const { colors } = useApp();
  return children ? <T v="caption" color={colors.error} accessibilityLiveRegion="polite" style={{ marginTop: 4 }}>{children}</T> : null;
}

export function Radio({ label, on, onPress, check, detail }: { label: string; on: boolean; onPress: () => void; check?: boolean; detail?: string }) {
  const { colors } = useApp();
  const name = check ? (on ? 'checkbox' : 'square-outline') : on ? 'radio-button-on' : 'radio-button-off';
  return (
    <Pressable onPress={onPress} accessibilityRole={check ? 'checkbox' : 'radio'} accessibilityState={{ checked: on }} style={[s.radio, { borderColor: on ? colors.primary : colors.line, backgroundColor: on ? colors.muted : colors.card }]}>
      <Ionicons name={name} size={20} color={on ? colors.primary : colors.field} />
      <T style={{ flex: 1 }}>{label}</T>
      {detail ? <T v="label">{detail}</T> : null}
    </Pressable>
  );
}

export function Chip({ label, on, onPress }: { label: string; on?: boolean; onPress: () => void }) {
  const { colors } = useApp();
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityState={{ selected: !!on }} style={[s.chip, { borderColor: on ? colors.primary : colors.line, backgroundColor: on ? colors.muted : colors.card }]}>
      <T v="label" color={on ? colors.primary : colors.fg}>{on ? `✓ ${label}` : label}</T>
    </Pressable>
  );
}

export function Card({ children, style }: { children: React.ReactNode; style?: StyleProp<ViewStyle> }) {
  const { colors } = useApp();
  return <View style={[s.card, { backgroundColor: colors.card, borderColor: colors.line }, style]}>{children}</View>;
}

export function Row({ label, value, strong }: { label: string; value: string; strong?: boolean }) {
  const { colors } = useApp();
  return (
    <View style={s.between}>
      <T v={strong ? 'price' : 'body'} style={{ flexShrink: 1 }}>{label}</T>
      <T v={strong ? 'price' : 'body'} color={strong ? colors.primary : colors.fg}>{value}</T>
    </View>
  );
}

export function StateBadge({ state }: { state: 'in_stock' | 'preorder' | 'out' }) {
  const { colors, t } = useApp();
  const [bg, fg] = { in_stock: [colors.successBg, colors.success], preorder: [colors.warningBg, colors.warning], out: [colors.muted, colors.mutedFg] }[state];
  return <T v="label" color={fg} style={[s.state, { backgroundColor: bg }]}>{t(`state.${state}`)}</T>;
}

/** A server picture at the size it is shown; a name tile when there is none. */
export function Photo({ url, variant, size, name, style }: { url?: string | null; variant?: number | null; size: number; name?: string; style?: StyleProp<ImageStyle> }) {
  const { colors } = useApp();
  const [failed, setFailed] = React.useState(false);
  const uri = url ? sized(BASE, url, size * 2) : variant ? photo(BASE, variant, size * 2) : null;
  useEffect(() => setFailed(false), [uri]);
  if (!uri || failed) {
    return (
      <View style={[{ backgroundColor: colors.muted, alignItems: 'center', justifyContent: 'center', padding: 4, overflow: 'hidden' }, style as ViewStyle]}>
        <T v="caption" color={colors.mutedFg} numberOfLines={2} style={{ textAlign: 'center' }}>{size < 80 ? name?.slice(0, 1) : name}</T>
      </View>
    );
  }
  return <Image source={{ uri }} onError={() => setFailed(true)} style={[{ backgroundColor: colors.muted }, style]} accessibilityIgnoresInvertColors />;
}

export function Skeleton({ height = 120, style }: { height?: number; style?: StyleProp<ViewStyle> }) {
  const { colors } = useApp();
  const opacity = useRef(new Animated.Value(1)).current;
  useEffect(() => {
    const loop = Animated.loop(Animated.sequence([
      Animated.timing(opacity, { toValue: 0.4, duration: 600, useNativeDriver: true }),
      Animated.timing(opacity, { toValue: 1, duration: 600, useNativeDriver: true }),
    ]));
    loop.start();
    return () => loop.stop();
  }, []);
  return <Animated.View accessibilityLabel="…" style={[{ height, borderRadius: 16, backgroundColor: colors.muted, opacity }, style]} />;
}

export const Loading = () => (
  <View style={{ gap: 12 }}>
    <Skeleton height={140} />
    <Skeleton height={90} />
    <Skeleton height={90} />
  </View>
);

export function Empty({ text, action, onPress, icon = 'sparkles-outline' }: { text: string; action?: string; onPress?: () => void; icon?: keyof typeof Ionicons.glyphMap }) {
  const { colors } = useApp();
  return (
    <View style={s.empty}>
      <Ionicons name={icon} size={48} color={colors.primary} />
      <T style={{ textAlign: 'center' }} accessibilityLiveRegion="polite">{text}</T>
      {action && onPress ? <Button title={action} onPress={onPress} /> : null}
    </View>
  );
}

/** Loading, failed or stale, then the content. */
export function Loaded<T_>({ load, children }: { load: { data?: T_; error?: unknown; reload: () => void }; children: (data: T_) => React.ReactNode }) {
  const { t, message, colors } = useApp();
  if (load.data === undefined) {
    return load.error ? <Empty icon="cloud-offline-outline" text={message(load.error)} action={t('app.retry')} onPress={load.reload} /> : <Loading />;
  }
  return (
    <>
      {load.error ? (
        <Pressable onPress={load.reload} accessibilityRole="button" style={[s.banner, { backgroundColor: colors.errorBg }]}>
          <T color={colors.error}>{message(load.error)} {t('app.stale')} {t('app.retry')}</T>
        </Pressable>
      ) : null}
      {children(load.data)}
    </>
  );
}

export function Header({ title, children, back = true }: { title: string; children?: React.ReactNode; back?: boolean }) {
  const { pop, t } = useApp();
  return (
    <View style={s.header}>
      {back ? <IconButton icon="arrow-back" label={t('app.back')} onPress={pop} /> : <View style={{ width: 12 }} />}
      <T v="h2" numberOfLines={1} style={{ flex: 1 }} accessibilityRole="header">{title}</T>
      {children}
    </View>
  );
}

export function Screen({ title, back, header, footer, children, refresh }: {
  title?: string; back?: boolean; header?: React.ReactNode; footer?: React.ReactNode; children: React.ReactNode; refresh?: () => void;
}) {
  const { colors } = useApp();
  return (
    <View style={{ flex: 1 }}>
      {header ?? (title !== undefined ? <Header title={title} back={back} /> : null)}
      <ScrollView
        contentContainerStyle={s.content}
        keyboardShouldPersistTaps="handled"
        refreshControl={refresh ? <RefreshControl refreshing={false} onRefresh={refresh} colors={[colors.primary]} /> : undefined}>
        {children}
      </ScrollView>
      {footer ? <View style={[s.footer, { backgroundColor: colors.card, borderColor: colors.line }]}>{footer}</View> : null}
    </View>
  );
}

/** Follows a link from the owner's content or a pasted one. False when it leads nowhere. */
export function useLink() {
  const { push, switchTab, t, toast } = useApp();
  return (link?: string | null) => {
    const target = link ? parseLink(link, BASE) : null;
    if (!target) {
      toast(t('app.badLink'));
      return false;
    }
    if ('url' in target) Linking.openURL(target.url).catch(() => toast(t('app.badLink')));
    else if (target.screen === 'Home') switchTab('Home');
    else push(target.screen, target);
    return true;
  };
}

const s = StyleSheet.create({
  button: { minHeight: 48, borderRadius: 24, borderWidth: 1.5, paddingHorizontal: 16, paddingVertical: 6, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  icon: { width: 48, height: 48, borderRadius: 24, alignItems: 'center', justifyContent: 'center' },
  count: { position: 'absolute', top: 4, right: 2, minWidth: 18, height: 18, borderRadius: 9, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4 },
  field: { minHeight: 48, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14 },
  radio: { minHeight: 48, borderRadius: 12, borderWidth: 1, paddingHorizontal: 12, paddingVertical: 8, flexDirection: 'row', alignItems: 'center', gap: 12 },
  chip: { minHeight: 48, borderRadius: 24, borderWidth: 1, paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' },
  card: { borderRadius: 16, borderWidth: 1, padding: 12, gap: 8 },
  between: { flexDirection: 'row', justifyContent: 'space-between', gap: 12 },
  state: { alignSelf: 'flex-start', borderRadius: 6, paddingHorizontal: 8, overflow: 'hidden' },
  empty: { alignItems: 'center', gap: 12, padding: 32 },
  banner: { borderRadius: 12, padding: 12, minHeight: 48 },
  header: { minHeight: 56, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 4 },
  content: { padding: 12, gap: 12, paddingBottom: 24 },
  footer: { borderTopWidth: 1, padding: 8, gap: 8, paddingHorizontal: 12 },
});
