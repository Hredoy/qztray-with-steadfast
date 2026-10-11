import { createI18n } from 'vue-i18n';
import en from './locales/en';

export type AppLocale = 'en' | 'bn';

type Messages = typeof en;

const normalize = (l: string): AppLocale => (l === 'bn' ? 'bn' : 'en');

// Loaded message bundles are immutable and safe to share across requests.
const bundles = new Map<AppLocale, Messages>([['en', en]]);

async function loadBundle(locale: AppLocale): Promise<Messages> {
    let bundle = bundles.get(locale);

    if (!bundle) {
        bundle = (await import(`./locales/${locale}/index.ts`))
            .default as Messages;
        bundles.set(locale, bundle);
    }

    return bundle;
}

// Fresh instance per call. Missing keys fall back to English (never the raw key).
export async function createAppI18n(l: string) {
    const locale = normalize(l);
    const messages: Record<string, Messages> = { en };

    if (locale !== 'en') {
        messages[locale] = await loadBundle(locale);
    }

    return createI18n({
        legacy: false,
        locale: locale as 'en',
        fallbackLocale: 'en',
        missingWarn: false,
        fallbackWarn: false,
        messages,
    });
}

// Client-side singleton (the browser has a single user/locale).
export const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    missingWarn: false,
    fallbackWarn: false,
    messages: { en },
});

export async function loadLocale(l: string): Promise<void> {
    const locale = normalize(l);
    const bundle = await loadBundle(locale);

    // Re-check after the await: a newer call may have won; skip no-op writes.
    if (i18n.global.locale.value !== locale) {
        i18n.global.setLocaleMessage(locale, bundle);
        i18n.global.locale.value = locale as 'en';
    }

    if (typeof document !== 'undefined') {
        document.documentElement.lang = locale;
    }
}
