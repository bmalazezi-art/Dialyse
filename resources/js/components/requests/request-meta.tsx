import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type RequestType = 'wish_work' | 'wish_off' | 'vacation' | 'swap';
export type RequestStatus = 'open' | 'approved' | 'rejected';

const STATUS_TONE: Record<RequestStatus, string> = {
    open: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    approved: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300',
    rejected: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
};

export function StatusBadge({ status }: { status: RequestStatus }) {
    const { t } = useTranslation();
    return <span className={cn('rounded-full px-2 py-0.5 text-xs font-medium', STATUS_TONE[status])}>{t(`request.status.${status}`)}</span>;
}

/** "24 Nov 2026" or "27–30 Nov 2026" in the active locale. */
export function useDateRange() {
    const { locale } = useTranslation();
    const full = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric' });
    const dayOnly = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short' });
    const parse = (iso: string) => new Date(`${iso}T00:00:00`);

    return (start: string, end: string) =>
        start === end ? full.format(parse(start)) : `${dayOnly.format(parse(start))} – ${full.format(parse(end))}`;
}
