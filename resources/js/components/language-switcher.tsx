import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { type LocaleCode } from '@/types';
import { router } from '@inertiajs/react';
import { Globe } from 'lucide-react';

interface LanguageSwitcherProps {
    className?: string;
}

export function LanguageSwitcher({ className }: LanguageSwitcherProps) {
    const { locale, supportedLocales, t } = useTranslation();

    const handleChange = (nextLocale: string) => {
        if (nextLocale === locale) return;

        router.post(
            '/locale',
            { locale: nextLocale as LocaleCode },
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    };

    return (
        <Select value={locale} onValueChange={handleChange}>
            <SelectTrigger className={className ?? 'h-9 w-[140px] gap-2'} aria-label={t('common.language')}>
                <Globe className="h-4 w-4 shrink-0 opacity-70" />
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {Object.entries(supportedLocales ?? {}).map(([code, label]) => (
                    <SelectItem key={code} value={code}>
                        {label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
