import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';

const LOCALES = ['en', 'de'] as const;

export function LocaleSwitcher() {
    const { locale, t } = useTranslation();

    return (
        <div role="group" aria-label={t('common.language')} className="bg-muted inline-flex rounded-md p-0.5 text-xs font-medium">
            {LOCALES.map((code) => (
                <button
                    key={code}
                    type="button"
                    aria-pressed={locale === code}
                    onClick={() => locale !== code && router.patch(route('locale.update'), { locale: code }, { preserveScroll: true })}
                    className={cn(
                        'rounded px-2 py-1 uppercase transition-colors',
                        locale === code ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {code}
                </button>
            ))}
        </div>
    );
}
