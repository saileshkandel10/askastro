import { createI18n } from 'vue-i18n';

// Messages are injected from Laravel translations (Inertia shared props).
export const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    messages: {},
});

export function syncLocale(locale, translations) {
    if (translations) {
        i18n.global.setLocaleMessage(locale, translations);
    }
    i18n.global.locale.value = locale;
    document.documentElement.lang = locale;
}
