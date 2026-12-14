import './echo';
// Self-hosted fonts (@fontsource) — no third-party font CDN at runtime.
import '@fontsource/playfair-display/500.css';
import '@fontsource/playfair-display/600.css';
import '@fontsource/playfair-display/700.css';
import '@fontsource/inter/400.css';
import '@fontsource/inter/500.css';
import '@fontsource/inter/600.css';
import '@fontsource/inter/700.css';
import '@fontsource/noto-sans-devanagari/400.css';
import '@fontsource/noto-sans-devanagari/500.css';
import '@fontsource/noto-sans-devanagari/600.css';
import '@fontsource/noto-sans-devanagari/700.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { i18n, syncLocale } from './i18n';

let appName = import.meta.env.VITE_APP_NAME || 'ASK ASTRO';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });
        const page = pages[`./Pages/${name}.vue`];

        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return page;
    },
    setup({ el, App, props, plugin }) {
        const initial = props.initialPage.props;
        if (initial.platformSettings?.name) appName = initial.platformSettings.name;
        const locale = initial.locale || 'en';

        // Translations come from Laravel lang/{locale}/*.php via Inertia
        // shared props — the single source of truth, nothing hardcoded here.
        syncLocale(locale, initial.translations || {});

        const app = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(i18n);

        app.mount(el);

        if (import.meta.env.PROD && 'serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').catch(() => {
                    // PWA is progressive enhancement; the app works without it.
                });
            });
        }
    },
    progress: {
        color: '#c49a52',
    },
});
