import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronLeft, ChevronRight, Clock } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Row {
    id: number;
    name: string;
    role: 'nurse' | 'trainee';
    employment_pct: number;
    shifts: number;
    early: number;
    late: number;
    ege: number;
    slk: number;
    saturdays: number;
    sundays_holidays: number;
    holidays_12m: number;
    leads: number;
    partner: string | null;
    together: number;
    office: number;
    sick: number;
    vacation: number;
    extra_hours: number;
    actual: number;
    target: number;
    balance_new: number;
}

interface Props {
    month: string;
    prevMonth: string;
    nextMonth: string;
    rows: Row[];
    sick: {
        year: number;
        total: number;
        months: { month: string; days: number; people: number }[];
        people: { id: number; name: string; days: number }[];
    };
}

const COLUMNS = [
    'shifts',
    'early',
    'late',
    'ege',
    'slk',
    'saturdays',
    'sundays_holidays',
    'holidays_12m',
    'leads',
    'together',
    'office',
    'sick',
    'vacation',
    'extra_hours',
    'actual',
    'target',
    'balance_new',
] as const;
type Column = (typeof COLUMNS)[number] | 'name';
/** hours columns: 1 decimal; the rest are counts */
const HOURS: readonly Column[] = ['extra_hours', 'actual', 'target', 'balance_new'];
const NOT_SUMMED: readonly Column[] = ['target'];

/** "Statistik": per person for one month, plus the sick-leave overview of the year. */
export default function StatisticsIndex({ month, prevMonth, nextMonth, rows, sick }: Props) {
    const { t, locale, formatNumber } = useTranslation();
    const title = t('stats.title');
    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${month}-01T00:00:00`));
    const [sort, setSort] = useState<{ col: Column; dir: 1 | -1 }>({ col: 'name', dir: 1 });

    const sorted = useMemo(() => {
        if (sort.col === 'name') return sort.dir === 1 ? rows : [...rows].reverse(); // server order = roster order
        const col = sort.col;
        return [...rows].sort((a, b) => (a[col] - b[col]) * sort.dir);
    }, [rows, sort]);
    const toggle = (col: Column) => setSort((s) => (s.col === col ? { col, dir: s.dir === 1 ? -1 : 1 } : { col, dir: col === 'name' ? 1 : -1 }));
    const fmt = (col: Column, v: number) => (HOURS.includes(col) ? formatNumber(v, 1) : v === 0 ? '–' : String(v));
    const sum = (col: (typeof COLUMNS)[number]) => rows.reduce((acc, r) => acc + r[col], 0);

    return (
        <AppLayout breadcrumbs={[{ title, href: '/statistics' }]}>
            <Head title={`${title} · ${monthLabel}`} />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                    <div className="flex items-center gap-1 sm:ml-4">
                        <Button variant="outline" size="icon" asChild aria-label={t('common.previous')}>
                            <Link href={route('statistics.index', { month: prevMonth })} preserveScroll>
                                <ChevronLeft />
                            </Link>
                        </Button>
                        <span className="w-40 text-center font-medium capitalize">{monthLabel}</span>
                        <Button variant="outline" size="icon" asChild aria-label={t('common.next')}>
                            <Link href={route('statistics.index', { month: nextMonth })} preserveScroll>
                                <ChevronRight />
                            </Link>
                        </Button>
                    </div>
                    <Button variant="outline" size="sm" asChild className="sm:ml-auto">
                        <Link href={route('hours.index', { month })}>
                            <Clock /> {t('stats.edit_hours')}
                        </Link>
                    </Button>
                </div>
                <p className="text-muted-foreground text-sm">{t('stats.intro')}</p>

                {/* per person */}
                <div className="overflow-auto rounded-lg border">
                    <table className="app-zebra w-full min-w-[1100px] border-separate border-spacing-0 text-sm">
                        <thead className="bg-muted/60 sticky top-0">
                            <tr>
                                {(['name', ...COLUMNS] as Column[]).map((col) => (
                                    <th
                                        key={col}
                                        className={cn(
                                            'border-b px-2 py-2 font-medium whitespace-nowrap',
                                            col === 'name' ? 'bg-muted sticky left-0 z-10 text-left' : 'text-right',
                                        )}
                                    >
                                        <button
                                            type="button"
                                            onClick={() => toggle(col)}
                                            className="hover:text-foreground inline-flex items-center gap-0.5"
                                        >
                                            {t(`stats.col.${col}`)}
                                            {sort.col === col && (sort.dir === 1 ? <ArrowUp className="size-3" /> : <ArrowDown className="size-3" />)}
                                        </button>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {sorted.map((r) => (
                                <tr key={r.id} className="hover:bg-muted/40">
                                    <td className="bg-background sticky left-0 border-b px-2 py-1.5 whitespace-nowrap">
                                        {r.name}
                                        <span className="text-muted-foreground text-xs">
                                            {' '}
                                            · {r.role === 'trainee' ? t('employee.trainee') : `${r.employment_pct} %`}
                                        </span>
                                    </td>
                                    {COLUMNS.map((col) => (
                                        <td
                                            key={col}
                                            className={cn(
                                                'border-b px-2 py-1.5 text-right tabular-nums',
                                                col === 'balance_new' &&
                                                    (r[col] < 0 ? 'text-balance-negative' : r[col] > 0 ? 'text-balance-positive' : ''),
                                                col === 'sick' && r.sick > 0 && 'font-medium',
                                            )}
                                        >
                                            {col === 'balance_new' && r[col] > 0 ? '+' : ''}
                                            {col === 'together' && r.partner ? (
                                                <span title={r.partner}>
                                                    {r.together}/{r.shifts}
                                                </span>
                                            ) : (
                                                fmt(col, r[col])
                                            )}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="bg-muted/40 font-medium">
                                <td className="bg-muted sticky left-0 px-2 py-1.5">{t('stats.total')}</td>
                                {COLUMNS.map((col) => (
                                    <td key={col} className="px-2 py-1.5 text-right tabular-nums">
                                        {NOT_SUMMED.includes(col) ? '' : fmt(col, sum(col))}
                                    </td>
                                ))}
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p className="text-muted-foreground text-xs">
                    {t('stats.holidays_hint')} {t('stats.together_hint')}
                </p>

                {/* sick leave of the year */}
                <section className="grid gap-4 rounded-lg border p-4 lg:grid-cols-[1fr_18rem]">
                    <div className="min-w-0">
                        <h2 className="font-semibold">{t('stats.sick.title', { year: sick.year })}</h2>
                        <p className="text-muted-foreground text-xs">
                            {t('stats.sick.subtitle')} {t('stats.sick.total', { days: sick.total })}
                        </p>
                        <SickChart months={sick.months} />
                    </div>
                    <div>
                        <h3 className="text-sm font-medium">{t('stats.sick.people', { year: sick.year })}</h3>
                        {sick.people.length === 0 ? (
                            <p className="text-muted-foreground mt-2 text-sm">{t('stats.sick.none')}</p>
                        ) : (
                            <ol className="mt-2 grid gap-1 text-sm">
                                {sick.people.map((p) => (
                                    <li key={p.id} className="flex justify-between gap-2 border-b py-1 last:border-0">
                                        <span className="truncate">{p.name}</span>
                                        <span className="text-muted-foreground tabular-nums">{t('stats.sick.days', { days: p.days })}</span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}

/** Sick days per month: one series, thin bars on a baseline, a tooltip per bar, values under the axis. */
function SickChart({ months }: { months: { month: string; days: number; people: number }[] }) {
    const { t, locale } = useTranslation();
    const max = Math.max(1, ...months.map((m) => m.days));
    const label = (ym: string) => new Intl.DateTimeFormat(locale, { month: 'short' }).format(new Date(`${ym}-01T00:00:00`));
    const H = 140;

    return (
        <div className="mt-3">
            <div className="relative flex items-end gap-0.5 border-b border-neutral-300 dark:border-neutral-700" style={{ height: H }}>
                {/* recessive gridline at the top value */}
                <div className="pointer-events-none absolute inset-x-0 top-0 border-t border-dashed border-neutral-200 dark:border-neutral-800" />
                <span className="text-muted-foreground absolute -top-2 right-0 bg-transparent text-[10px] tabular-nums">{max}</span>
                {months.map((m) => (
                    <Tooltip key={m.month}>
                        <TooltipTrigger asChild>
                            <div className="group flex h-full flex-1 cursor-default items-end justify-center px-[1px]">
                                <div
                                    className="w-full max-w-7 rounded-t-[4px] bg-[#2a78d6] transition-opacity group-hover:opacity-80 dark:bg-[#3987e5]"
                                    style={{ height: m.days === 0 ? 0 : Math.max(2, (m.days / max) * (H - 8)) }}
                                />
                            </div>
                        </TooltipTrigger>
                        <TooltipContent>
                            <div className="font-medium capitalize">{label(m.month)}</div>
                            {t('stats.sick.tip', { days: m.days, people: m.people })}
                        </TooltipContent>
                    </Tooltip>
                ))}
            </div>
            <div className="mt-1 flex gap-0.5">
                {months.map((m) => (
                    <div key={m.month} className="flex-1 text-center text-[11px] leading-tight">
                        <div className="text-muted-foreground capitalize">{label(m.month)}</div>
                        <div className="tabular-nums">{m.days || '–'}</div>
                    </div>
                ))}
            </div>
        </div>
    );
}
