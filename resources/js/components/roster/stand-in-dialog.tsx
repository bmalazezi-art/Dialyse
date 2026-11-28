import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { LoaderCircle, Star, UserPlus } from 'lucide-react';
import { createContext, useEffect, useState } from 'react';

/** An understaffed shift: day, early/late, floor (MAIN = Station / OG, EGE = EG). */
export interface OpenShift {
    date: string;
    group: 'early' | 'late';
    location: string;
    have: number;
    need: number;
}

/** Lets the grid's count row and the checks list open the dialog (admin only). */
export const StandInContext = createContext<((shift: OpenShift) => void) | null>(null);

interface Candidate {
    employee_id: number;
    name: string;
    role: 'nurse' | 'trainee';
    is_core: boolean;
    balance: number;
    week: number;
    week_cap: number;
    today: string | null;
    warnings: ('week_full' | 'fa_day')[];
}

/** "Einspringer finden": who is free and may fill the open place – one click puts them in. */
export function StandInDialog({ rosterId, shift, onClose }: { rosterId: number; shift: OpenShift; onClose: () => void }) {
    const { t, locale, formatNumber } = useTranslation();
    const [data, setData] = useState<{ shift: { needs_core: boolean; needs_pd: boolean }; candidates: Candidate[] } | null>(null);
    const [error, setError] = useState(false);
    const [busy, setBusy] = useState<number | null>(null);

    useEffect(() => {
        const controller = new AbortController();
        fetch(route('roster.stand-ins', { roster: rosterId, date: shift.date, group: shift.group, location: shift.location }), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: controller.signal,
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(r.status)))
            .then(setData)
            .catch((e) => e?.name !== 'AbortError' && setError(true));
        return () => controller.abort();
    }, [rosterId, shift.date, shift.group, shift.location]);

    const assign = (employeeId: number) =>
        router.post(
            route('roster.stand-in', rosterId),
            { employee_id: employeeId, date: shift.date, group: shift.group, location: shift.location },
            { preserveScroll: true, onStart: () => setBusy(employeeId), onFinish: () => setBusy(null), onSuccess: onClose },
        );

    const day = new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(`${shift.date}T00:00:00`));

    return (
        <Dialog open onOpenChange={(o) => !o && busy === null && onClose()}>
            <DialogContent className="flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-lg sm:p-0">
                <DialogHeader className="border-b px-5 py-4 text-left">
                    <DialogTitle className="flex items-center gap-2">
                        <UserPlus className="text-primary size-5" /> {t('standin.title')}
                    </DialogTitle>
                    <DialogDescription>
                        <span className="text-foreground font-medium">
                            {t('standin.subtitle', {
                                day,
                                location: t(`standin.location.${shift.location}`),
                                group: t(`shift_group.${shift.group}`),
                                have: shift.have,
                                need: shift.need,
                            })}
                        </span>
                        <span className="mt-1 block">{t('standin.intro')}</span>
                    </DialogDescription>
                </DialogHeader>
                <div className="grid min-h-0 flex-1 content-start gap-2 overflow-y-auto px-5 py-4">
                    {!data && !error && <LoaderCircle className="text-muted-foreground size-5 animate-spin" />}
                    {error && <p className="text-sm text-red-600">{t('replace.load_error')}</p>}
                    {data?.shift.needs_pd && <p className="text-xs text-amber-700 dark:text-amber-400">{t('standin.needs_pd')}</p>}
                    {data?.shift.needs_core && <p className="text-xs text-amber-700 dark:text-amber-400">{t('standin.needs_core')}</p>}
                    {data && data.candidates.length === 0 && <p className="text-muted-foreground text-sm">{t('standin.none')}</p>}
                    {data && data.candidates.length > 0 && (
                        <ul className="grid gap-1.5">
                            {data.candidates.map((c) => (
                                <li key={c.employee_id} className="flex items-center gap-3 rounded-md border px-3 py-2">
                                    <span className="min-w-0 flex-1 text-sm">
                                        <span className="flex items-center gap-1 font-medium">
                                            {c.name}
                                            {c.is_core && <Star className="size-3 fill-amber-400 text-amber-400" />}
                                            {c.role === 'trainee' && <span className="text-muted-foreground text-xs">({t('employee.trainee')})</span>}
                                        </span>
                                        <span className="text-muted-foreground block text-xs">
                                            {t('replace.balance', { hours: `${c.balance > 0 ? '+' : ''}${formatNumber(c.balance, 2)}` })} ·{' '}
                                            {t('replace.week', { week: c.week, cap: c.week_cap })}
                                            {c.today && ` · ${t('standin.today', { code: c.today })}`}
                                        </span>
                                        {c.warnings.map((w) => (
                                            <span key={w} className="block text-xs text-amber-700 dark:text-amber-400">
                                                {t(`replace.warn.${w}`)}
                                            </span>
                                        ))}
                                    </span>
                                    <Button size="sm" onClick={() => assign(c.employee_id)} disabled={busy !== null}>
                                        {busy === c.employee_id && <LoaderCircle className="animate-spin" />}
                                        {t('standin.assign')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
                <footer className="bg-muted/30 flex justify-end border-t px-5 py-3">
                    <Button variant="outline" onClick={onClose} disabled={busy !== null}>
                        {t('common.cancel')}
                    </Button>
                </footer>
            </DialogContent>
        </Dialog>
    );
}
