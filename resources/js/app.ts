import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { ZiggyVue } from "ziggy-js";
import { createApp, h } from 'vue';
import '../css/app.css';
import { initializeTheme } from './composables/useAppearance';
import { i18n, loadLocale } from './i18n';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./pages/**/*.vue'),
        ),
    async setup({ el, App, props, plugin }) {
        await loadLocale(String(props.initialPage.props.locale ?? 'en'));

        // Keep UI language in sync with the shared `locale` prop on navigation.
        // `navigate` does not fire for same-URL preserveState visits (locale switch), so also hook `success`.
        // loadLocale is idempotent: it only touches state when the locale actually changes.
        const sync = (page: { props: Record<string, unknown> }) =>
            void loadLocale(String(page.props.locale ?? 'en'));
        router.on('navigate', (event) => sync(event.detail.page));
        router.on('success', (event) => sync(event.detail.page));

        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(i18n)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();
