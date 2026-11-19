import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

type Replacements = Record<string, string | number>;

/**
 * Translate a key from lang/{locale}.json (shared by HandleInertiaRequests).
 * Placeholders use Laravel style: t('roster.coverage', { early: '4/4', late: '3/4' }).
 * Missing keys fall back to the key itself so they are easy to spot.
 */
export function translate(translations: Record<string, string>, key: string, replacements: Replacements = {}): string {
    let text = translations[key] ?? key;
    for (const [name, value] of Object.entries(replacements)) {
        text = text.replaceAll(`:${name}`, String(value));
    }
    return text;
}

export function useTranslation() {
    const { translations, locale } = usePage<SharedData>().props;

    return {
        locale,
        t: (key: string, replacements?: Replacements) => translate(translations, key, replacements),
        /** Number formatting in the active locale, e.g. 134.4 → "134,4" in German. */
        formatNumber: (value: number, digits = 1) =>
            new Intl.NumberFormat(locale, { minimumFractionDigits: 0, maximumFractionDigits: digits }).format(value),
    };
}
