import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { AlertTriangle, CheckCircle2, ChevronDown } from 'lucide-react';
import { useContext, useState } from 'react';
import { StandInContext } from './stand-in-dialog';

export interface Problem {
    type:
        | 'understaffed'
        | 'no_core'
        | 'rest'
        | 'not_ege'
        | 'ege_only'
        | 'no_pd'
        | 'saturdays'
        | 'week_overload'
        | 'only_trainees'
        | 'too_many_trainees'
        | 'trainees_same_room'
        | 'trainee_alone'
        | 'fixed_day_off'
        | 'no_lead'
        | 'multiple_leads'
        | 'trainee_lead'
        | 'not_slk'
        | 'slk_only';
    date?: string;
    location?: string;
    group?: 'early' | 'late';
    have?: number;
    need?: number;
    employee?: string;
    from?: string;
    to?: string;
    room?: string;
}

/** Human-readable text for one rule problem (used by the check panel and the "Achtung" step before saving). */
export function useDescribeProblem() {
    const { t, locale } = useTranslation();
    const date = (iso?: string) =>
        iso ? new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(`${iso}T00:00:00`)) : '';

    return (p: Problem) =>
        t(`checks.${p.type}`, {
            date: date(p.date),
            location: p.location ? t(`location.${p.location}`) : '',
            group: p.group ? t(`shift_group.${p.group}`) : '',
            have: p.have ?? 0,
            need: p.need ?? 0,
            employee: p.employee ?? '',
            from: p.from ?? '',
            to: p.to ?? '',
            room: p.room ?? '',
        });
}

/** Rule check of the current roster: green when all rules hold, otherwise an expandable list. */
export function ChecksPanel({ problems }: { problems: Problem[] }) {
    const { t } = useTranslation();
    const standIn = useContext(StandInContext);
    const [open, setOpen] = useState(false);
    const describe = useDescribeProblem();

    if (problems.length === 0) {
        return (
            <div className="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-300">
                <CheckCircle2 className="size-4" /> {t('checks.all_ok')}
            </div>
        );
    }

    return (
        <div className="rounded-lg border border-amber-200 bg-amber-50 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">
            <button
                type="button"
                onClick={() => setOpen(!open)}
                className="flex w-full items-center gap-2 px-3 py-2 text-left font-medium"
                aria-expanded={open}
            >
                <AlertTriangle className="size-4" />
                {t('checks.count', { count: problems.length })}
                <ChevronDown className={cn('ml-auto size-4 transition-transform', open && 'rotate-180')} />
            </button>
            {open && (
                <ul className="grid max-h-56 gap-1 overflow-y-auto border-t border-amber-200 px-3 py-2 dark:border-amber-900">
                    {problems.map((p, i) => (
                        <li key={i} className="flex items-center justify-between gap-2">
                            <span>{describe(p)}</span>
                            {standIn && p.type === 'understaffed' && p.date && p.group && p.location && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        standIn({ date: p.date!, group: p.group!, location: p.location!, have: p.have ?? 0, need: p.need ?? 0 })
                                    }
                                    className="shrink-0 rounded border border-amber-300 bg-white/70 px-1.5 py-0.5 text-xs font-medium hover:bg-white dark:border-amber-800 dark:bg-transparent"
                                >
                                    {t('standin.button')}
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
