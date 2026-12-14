export const inputClass =
    'min-h-11 w-full rounded-control border border-navy-200 bg-white px-3.5 py-2.5 text-navy-900 placeholder:text-navy-300 focus:border-gold-500 focus:outline-none focus:ring-2 focus:ring-gold-500/40 disabled:bg-ivory-100 disabled:text-navy-400';

export function formatDateTime(iso, locale) {
    if (!iso) return '';
    return new Intl.DateTimeFormat(locale || 'en', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

export function formatDate(iso, locale) {
    if (!iso) return '';
    return new Intl.DateTimeFormat(locale || 'en', { dateStyle: 'medium' }).format(new Date(iso));
}
