import { createI18n } from 'vue-i18n';
import en from './locales/en';

export type AppLocale = 'en' | 'bn';

// Missing keys fall back to English (never the raw key).
export const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    missingWarn: false,
    fallbackWarn: false,
    messages: { en },
});

const loaded = new Set<string>(['en']);

export async function loadLocale(l: string): Promise<void> {
    const locale: AppLocale = l === 'bn' ? 'bn' : 'en';

    if (!loaded.has(locale)) {
        const m = await import(`./locales/${locale}/index.ts`);
        i18n.global.setLocaleMessage(locale, m.default);
        loaded.add(locale);
    }

    i18n.global.locale.value = locale as 'en';

    if (typeof document !== 'undefined') {
        document.documentElement.lang = locale;
    }
}
