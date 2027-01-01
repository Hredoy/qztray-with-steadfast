import bn from './locales/bn.json';
import en from './locales/en.json';

export type Locale = 'en' | 'bn';
const strings: Record<Locale, any> = { en, bn };

export function translate(locale: Locale, key: string, values: Record<string, string | number> = {}): string {
  const find = (tree: any) => key.split('.').reduce((node, part) => node?.[part], tree);
  const text = find(strings[locale]) ?? find(strings.en) ?? key;
  return String(text).replace(/\{(\w+)\}/g, (whole, name) => String(values[name] ?? whole));
}
