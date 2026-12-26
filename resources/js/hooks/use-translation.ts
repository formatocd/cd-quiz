import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

export function useTranslation() {
    const { translations, locale, supported_locales } = usePage<SharedData>().props;

    const t = useCallback(
        (key: string, replacements?: Record<string, string | number>): string => {
            let value = translations?.[key] ?? key;

            if (replacements) {
                for (const [placeholder, replacement] of Object.entries(replacements)) {
                    value = value.replaceAll(`:${placeholder}`, String(replacement));
                }
            }

            return value;
        },
        [translations],
    );

    return { t, locale, supportedLocales: supported_locales };
}
