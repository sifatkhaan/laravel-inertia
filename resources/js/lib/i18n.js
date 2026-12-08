import { router, usePage } from '@inertiajs/react';
import bn from '../../../lang/bn.json';

// The same file Laravel's __() reads, so server and browser texts always match.
const DICTIONARIES = { bn };

/** Replace :name placeholders, the same way Laravel does. */
function fill(text, replace) {
    return Object.entries(replace).reduce((out, [key, value]) => out.split(`:${key}`).join(value), text);
}

export function translate(locale, key, replace = {}) {
    return fill(DICTIONARIES[locale]?.[key] ?? key, replace);
}

/** Number in the page language: 2,50,000 or ২,৫০,০০০ (lakh grouping in both). */
export function formatNumber(locale, value, options = {}) {
    return new Intl.NumberFormat(locale === 'bn' ? 'bn-BD' : 'en-IN', options).format(value);
}

export function formatTaka(locale, amount) {
    if (amount === null || amount === undefined || amount === '') return '—';
    const value = Number(amount);
    return `৳ ${formatNumber(locale, value, { maximumFractionDigits: Number.isInteger(value) ? 0 : 2 })}`;
}

export function formatDate(locale, value) {
    return new Date(value).toLocaleDateString(locale === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
}

/**
 * const { t, locale, n, taka, date } = useT();
 * t('Buy now') · t(':count artworks', { count: n(12) }) · taka(250000) · date(blog.created_at)
 */
export function useT() {
    const locale = usePage().props.locale ?? 'bn';

    // The language can change without a full page load (header button), so keep
    // <html lang> current: screen readers, fonts and the tab title depend on it.
    if (typeof document !== 'undefined' && document.documentElement.lang !== locale) {
        document.documentElement.lang = locale;
    }

    return {
        locale,
        t: (key, replace) => translate(locale, key, replace),
        n: (value, options) => formatNumber(locale, value, options),
        taka: (amount) => formatTaka(locale, amount),
        date: (value) => formatDate(locale, value),
    };
}

export function switchLocale(locale) {
    router.post('/locale', { locale }, { preserveScroll: true });
}
