import { InitialsAvatar } from '@/components/initials-avatar';
import { RequestDialog, type RequestFormOptions } from '@/components/requests/request-dialog';
import { type RequestStatus, type RequestType, StatusBadge, useDateRange } from '@/components/requests/request-meta';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { formatHM } from '@/lib/minutes';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Building2,
    CalendarClock,
    CalendarHeart,
    CalendarOff,
    ChevronLeft,
    ChevronRight,
    Clock,
    Lock,
    Moon,
    Palmtree,
    Plus,
    Star,
    Sun,
    TrendingDown,
    TrendingUp,
    Users,
} from 'lucide-react';
import { useState } from 'react';

const WEEKDAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

interface Entry {
    code: string;
    label: string;
    color: string;
    /** text colour on the chip (dark on yellow) */
    text?: string;
    group: string;
    starts_at: string | null;
    ends_at: string | null;
    location: string | null;
    room: number | null;
    extra_hours: number;
    note: string | null;
    locked: boolean;
}

interface Coworker {
    name: string;
    code: string;
    location: string | null;
    room: number | null;
    core: boolean;
    trainee: boolean;
}

interface Day {
    date: string;
    day: number;
    weekday: number;
    holiday: string | null;
    entry: Entry | null;
    coworkers: Coworker[];
}

interface NextShift {
    date: string;
    code: string;
    label: string;
    color: string;
    text?: string;
    group: 'early' | 'late';
    starts_at: string | null;
    ends_at: string | null;
    location: string | null;
    room: number | null;
    coworkers: { name: string; core: boolean }[];
}

interface Props extends RequestFormOptions {
    month: string;
    prevMonth: string;
    nextMonth: string;
    firstWeekday: number;
    published: boolean;
    days: Day[];
    summary: {
        actual: number;
        target: number;
        target_days: number;
        daily_hours: number;
        actual_days: number;
        balance_prev: number;
        paid: number;
        balance_new: number;
        vacation_left: number;
    } | null;
    firstName: string;
    vacationTotal: number;
    next: NextShift | null;
    requests: { id: number; type: RequestType; status: RequestStatus; start_date: string; end_date: string }[];
}

const REQUEST_ICON: Record<RequestType, React.ElementType> = {
    wish_work: CalendarHeart,
    wish_off: CalendarOff,
    vacation: Palmtree,
    swap: ArrowLeftRight,
};

export default function MySchedule(props: Props) {
    const { t, locale, formatNumber } = useTranslation();
    const { month, prevMonth, nextMonth, firstWeekday, published, days, summary, firstName, vacationTotal, next, requests } = props;
    const range = useDateRange();

    const todayIso = new Date().toISOString().slice(0, 10);
    const [selected, setSelected] = useState<string>(() => days.find((d) => d.date === todayIso)?.date ?? days[0]?.date ?? '');
    const [requestOpen, setRequestOpen] = useState(false);

    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${month}-01T00:00:00`));
    const selectedDay = days.find((d) => d.date === selected);
    const title = t('nav.my_schedule');

    const counts = {
        early: days.filter((d) => d.entry?.group === 'early').length,
        late: days.filter((d) => d.entry?.group === 'late').length,
    };
    const hour = new Date().getHours();
    const greeting = hour < 11 ? t('schedule.morning') : hour < 18 ? t('schedule.day') : t('schedule.evening');

    return (
        <AppLayout breadcrumbs={[{ title, href: '/my-schedule' }]}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-5 p-4 md:p-6">
                {/* Greeting */}
                <div className="flex items-end justify-between gap-3">
                    <div>
                        <p className="text-muted-foreground text-sm">{t('schedule.greeting', { greeting, name: firstName })}</p>
                        <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    </div>
                    <Button onClick={() => setRequestOpen(true)} className="shrink-0">
                        <Plus /> <span className="hidden sm:inline">{t('request.new')}</span>
                        <span className="sm:hidden">{t('schedule.request_short')}</span>
                    </Button>
                </div>

                {/* Next shift */}
                {next && <NextShiftCard next={next} />}

                {/* Month navigation */}
                <div className="flex items-center justify-between rounded-xl border p-1">
                    <Button variant="ghost" size="icon" asChild aria-label={t('common.previous')}>
                        <Link href={route('schedule.mine', { month: prevMonth })} preserveScroll>
                            <ChevronLeft />
                        </Link>
                    </Button>
                    <span className="font-semibold capitalize">{monthLabel}</span>
                    <Button variant="ghost" size="icon" asChild aria-label={t('common.next')}>
                        <Link href={route('schedule.mine', { month: nextMonth })} preserveScroll>
                            <ChevronRight />
                        </Link>
                    </Button>
                </div>

                {!published ? (
                    <div className="text-muted-foreground flex flex-col items-center gap-2 rounded-xl border border-dashed p-10 text-center text-sm">
                        <CalendarClock className="size-6" />
                        {t('schedule.not_published', { month: monthLabel })}
                    </div>
                ) : (
                    <>
                        {/* Status tiles */}
                        {summary && (
                            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                                <Tile icon={Clock} label={t('schedule.hours')}>
                                    <Value>
                                        {formatNumber(summary.actual)}
                                        <Sub> / {formatNumber(summary.target)} h</Sub>
                                    </Value>
                                    <Bar pct={(summary.actual / (summary.target || 1)) * 100} className="bg-primary" />
                                    <p className="text-muted-foreground mt-1.5 text-xs">
                                        {t('balance.actual_formula', { days: summary.actual_days, total: formatNumber(summary.actual, 2) })}
                                    </p>
                                    <p className="text-muted-foreground text-xs">
                                        {t('balance.target_formula', {
                                            days: summary.target_days,
                                            hours: formatNumber(summary.daily_hours, 2),
                                            total: formatNumber(summary.target, 2),
                                        })}
                                    </p>
                                </Tile>
                                <Tile icon={summary.balance_new < 0 ? TrendingDown : TrendingUp} label={t('schedule.balance')}>
                                    <Value
                                        className={cn(
                                            summary.balance_new > 0 && 'text-balance-positive',
                                            summary.balance_new < 0 && 'text-balance-negative',
                                        )}
                                    >
                                        {summary.balance_new > 0 ? '+' : ''}
                                        {formatNumber(summary.balance_new, 2)} h
                                    </Value>
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        {t('balance.diff_formula', {
                                            actual: formatNumber(summary.actual, 2),
                                            target: formatNumber(summary.target, 2),
                                            diff: `${summary.actual - summary.target > 0 ? '+' : ''}${formatNumber(summary.actual - summary.target, 2)}`,
                                        })}
                                    </p>
                                    {(summary.balance_prev !== 0 || summary.paid !== 0) && (
                                        <p className="text-muted-foreground text-xs">
                                            {t('balance.carry_formula', {
                                                prev: `${summary.balance_prev > 0 ? '+' : ''}${formatNumber(summary.balance_prev, 2)}`,
                                                paid: formatNumber(summary.paid, 2),
                                            })}
                                        </p>
                                    )}
                                </Tile>
                                <Tile icon={Palmtree} label={t('schedule.vacation_left')}>
                                    <Value>
                                        {formatNumber(summary.vacation_left)}
                                        <Sub>
                                            {' '}
                                            / {formatNumber(vacationTotal)} {t('schedule.days')}
                                        </Sub>
                                    </Value>
                                    <Bar pct={(summary.vacation_left / (vacationTotal || 1)) * 100} className="bg-emerald-500" />
                                </Tile>
                                <Tile icon={Sun} label={t('schedule.shifts')}>
                                    <Value>{counts.early + counts.late}</Value>
                                    <p className="text-muted-foreground mt-1 flex gap-2 text-xs">
                                        <span className="flex items-center gap-1">
                                            <Sun className="size-3 text-sky-500" /> {counts.early}
                                        </span>
                                        <span className="flex items-center gap-1">
                                            <Moon className="size-3 text-orange-500" /> {counts.late}
                                        </span>
                                    </p>
                                </Tile>
                            </div>
                        )}

                        {/* Calendar */}
                        <div className="rounded-xl border p-2 sm:p-4">
                            <div className="text-muted-foreground mb-2 grid grid-cols-7 text-center text-xs font-medium">
                                {WEEKDAY_KEYS.map((k, i) => (
                                    <span key={k} className={cn(i >= 5 && 'text-muted-foreground/70')}>
                                        {t(`weekday.${k}`)}
                                    </span>
                                ))}
                            </div>
                            <div className="grid grid-cols-7 gap-1 sm:gap-1.5">
                                {Array.from({ length: firstWeekday - 1 }, (_, i) => (
                                    <span key={`blank-${i}`} />
                                ))}
                                {days.map((d) => (
                                    <CalendarDay
                                        key={d.date}
                                        day={d}
                                        selected={selected === d.date}
                                        today={d.date === todayIso}
                                        onSelect={() => setSelected(d.date)}
                                    />
                                ))}
                            </div>
                        </div>

                        {selectedDay && <DayDetail day={selectedDay} />}
                    </>
                )}

                {/* My requests */}
                <section className="rounded-xl border">
                    <div className="flex items-center justify-between border-b px-4 py-3">
                        <h2 className="font-semibold">{t('nav.my_requests')}</h2>
                        <Link href={route('requests.index')} className="text-primary text-sm hover:underline">
                            {t('schedule.all_requests')}
                        </Link>
                    </div>
                    <ul className="divide-y">
                        {requests.map((r) => {
                            const Icon = REQUEST_ICON[r.type];
                            return (
                                <li key={r.id} className="flex items-center gap-3 px-4 py-3 text-sm">
                                    <span className="bg-primary/10 text-primary flex size-9 shrink-0 items-center justify-center rounded-lg">
                                        <Icon className="size-4" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <div className="font-medium">{t(`request.type.${r.type}`)}</div>
                                        <div className="text-muted-foreground truncate text-xs">{range(r.start_date, r.end_date)}</div>
                                    </div>
                                    <StatusBadge status={r.status} />
                                </li>
                            );
                        })}
                        {requests.length === 0 && (
                            <li className="text-muted-foreground flex flex-col items-center gap-2 px-4 py-8 text-center text-sm">
                                {t('request.none')}
                                <Button variant="outline" size="sm" onClick={() => setRequestOpen(true)}>
                                    <Plus /> {t('request.new')}
                                </Button>
                            </li>
                        )}
                    </ul>
                </section>
            </div>

            <RequestDialog
                open={requestOpen}
                onClose={() => setRequestOpen(false)}
                shiftOptions={props.shiftOptions}
                colleagues={props.colleagues}
                defaultDate={selected}
            />
        </AppLayout>
    );
}

/* ---------- pieces ---------- */

function Tile({ icon: Icon, label, children }: { icon: React.ElementType; label: string; children: React.ReactNode }) {
    return (
        <div className="min-w-0 rounded-xl border p-3 sm:p-4">
            <div className="text-muted-foreground flex items-center gap-1.5 text-xs font-medium">
                <Icon className="size-3.5" /> <span className="truncate">{label}</span>
            </div>
            <div className="mt-1.5">{children}</div>
        </div>
    );
}

function Value({ children, className }: { children: React.ReactNode; className?: string }) {
    return <div className={cn('text-xl font-semibold whitespace-nowrap tabular-nums sm:text-2xl', className)}>{children}</div>;
}

function Sub({ children }: { children: React.ReactNode }) {
    return <span className="text-muted-foreground text-sm font-normal">{children}</span>;
}

function Bar({ pct, className }: { pct: number; className: string }) {
    return (
        <div className="bg-muted mt-2 h-1.5 overflow-hidden rounded-full">
            <div className={cn('h-full rounded-full', className)} style={{ width: `${Math.max(0, Math.min(100, pct))}%` }} />
        </div>
    );
}

/** "In 3 days", "tomorrow", "today" */
function useRelativeDay() {
    const { locale } = useTranslation();
    const rtf = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    return (iso: string) => {
        const today = new Date(new Date().toISOString().slice(0, 10) + 'T00:00:00');
        const diff = Math.round((new Date(`${iso}T00:00:00`).getTime() - today.getTime()) / 86400000);
        return rtf.format(diff, 'day');
    };
}

function NextShiftCard({ next }: { next: NextShift }) {
    const { t, locale } = useTranslation();
    const relative = useRelativeDay();
    const Icon = next.group === 'early' ? Sun : Moon;
    const dateLabel = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${next.date}T00:00:00`));
    const where = next.location === 'EGE' ? t('overview.ege') : next.room ? t('overview.room', { room: next.room }) : t('overview.station');

    return (
        <section className="relative overflow-hidden rounded-xl bg-gradient-to-br from-[#1E5AA8] to-[#143f78] p-5 text-white">
            <div className="pointer-events-none absolute -top-16 -right-16 size-56 rounded-full bg-white/5" />
            <div className="relative flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div className="text-xs font-medium tracking-wide text-white/70 uppercase">{t('schedule.next_shift')}</div>
                    <div className="mt-1 text-2xl font-semibold first-letter:uppercase">{relative(next.date)}</div>
                    <div className="text-sm text-white/80">{dateLabel}</div>
                </div>
                <span className="rounded-lg px-3 py-1.5 text-lg font-bold text-white ring-2 ring-white/30" style={{ background: next.color }}>
                    {next.code}
                </span>
            </div>
            <div className="relative mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                <span className="flex items-center gap-1.5">
                    <Icon className="size-4 text-white/70" /> {next.label}
                </span>
                {next.starts_at && (
                    <span className="flex items-center gap-1.5 tabular-nums">
                        <Clock className="size-4 text-white/70" /> {next.starts_at} – {next.ends_at}
                    </span>
                )}
                <span className="flex items-center gap-1.5">
                    <Building2 className="size-4 text-white/70" /> {where}
                </span>
            </div>
            {next.coworkers.length > 0 && (
                <div className="relative mt-4 flex items-center gap-2">
                    <div className="flex -space-x-1.5">
                        {next.coworkers.slice(0, 5).map((c) => (
                            <span key={c.name} className="rounded-full ring-2 ring-[#1a4f94]">
                                <InitialsAvatar name={c.name} size="md" />
                            </span>
                        ))}
                    </div>
                    <span className="text-xs text-white/80">{t('schedule.with_colleagues', { count: next.coworkers.length })}</span>
                </div>
            )}
        </section>
    );
}

function CalendarDay({ day, selected, today, onSelect }: { day: Day; selected: boolean; today: boolean; onSelect: () => void }) {
    const e = day.entry;
    const working = e && (e.group === 'early' || e.group === 'late');

    return (
        <button
            type="button"
            onClick={onSelect}
            aria-pressed={selected}
            className={cn(
                'relative flex min-h-14 flex-col items-center justify-between gap-1 rounded-lg border p-1 pb-1.5 text-xs transition-all sm:min-h-16',
                day.holiday && 'bg-roster-holiday border-transparent',
                day.weekday === 7 && !day.holiday && 'bg-roster-sunday border-transparent',
                day.weekday === 6 && !day.holiday && 'bg-roster-saturday border-transparent',
                day.weekday < 6 && !day.holiday && 'border-transparent',
                selected ? 'border-primary ring-primary/25 bg-background shadow-sm ring-2' : 'hover:border-border',
            )}
        >
            <span
                className={cn(
                    'flex size-6 items-center justify-center rounded-full tabular-nums',
                    today && 'bg-primary text-primary-foreground font-semibold',
                    !today && working && 'font-semibold',
                    !today && !working && 'text-muted-foreground',
                )}
            >
                {day.day}
            </span>
            {e && (
                <span
                    className={cn(
                        'w-full max-w-11 truncate rounded px-1 py-0.5 text-center text-[10px] font-semibold sm:text-[11px]',
                        e.location === 'EGE' && 'ring-2 ring-sky-300',
                        !working && 'opacity-80',
                    )}
                    style={{ background: e.color, color: e.text ?? '#FFFFFF' }}
                >
                    {e.code}
                </span>
            )}
            {e?.locked && <Lock className="absolute top-1 right-1 size-2.5 text-amber-600" />}
        </button>
    );
}

function DayDetail({ day }: { day: Day }) {
    const { t, locale } = useTranslation();
    const label = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${day.date}T00:00:00`));
    const e = day.entry;
    const working = e && (e.group === 'early' || e.group === 'late');
    const where = e?.location === 'EGE' ? t('overview.ege') : e?.room ? t('overview.room', { room: e.room }) : null;

    // colleagues grouped: same room / EGE first, then the rest
    const sameSpot = day.coworkers.filter((c) => (e?.location === 'EGE' ? c.location === 'EGE' : c.location !== 'EGE' && c.room === e?.room));
    const others = day.coworkers.filter((c) => !sameSpot.includes(c));

    return (
        <section className="overflow-hidden rounded-xl border">
            {e && <div className="h-1" style={{ background: e.color }} />}
            <div className="grid gap-4 p-4">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <div className="text-muted-foreground text-xs">{t('schedule.selected_day')}</div>
                        <div className="text-lg font-semibold">{label}</div>
                        {day.holiday && <div className="text-roster-changed text-xs">{day.holiday}</div>}
                    </div>
                    {e && (
                        <span className="rounded-lg px-2.5 py-1 font-semibold text-white" style={{ background: e.color }}>
                            {e.code}
                        </span>
                    )}
                </div>

                {e ? (
                    <div className="flex flex-wrap gap-x-5 gap-y-1.5 text-sm">
                        <span>{e.label}</span>
                        {e.starts_at && (
                            <span className="text-muted-foreground flex items-center gap-1.5 tabular-nums">
                                <Clock className="size-4" /> {e.starts_at} – {e.ends_at}
                            </span>
                        )}
                        {working && where && (
                            <span className="text-muted-foreground flex items-center gap-1.5">
                                <Building2 className="size-4" /> {where}
                            </span>
                        )}
                        {e.extra_hours !== 0 && (
                            <span className="text-muted-foreground">
                                {t('roster.tip.extra', { hours: formatHM(e.extra_hours) })}
                            </span>
                        )}
                        {e.note && <span className="text-muted-foreground w-full italic">“{e.note}”</span>}
                        {e.locked && (
                            <span className="flex w-full items-center gap-1 text-xs text-amber-700 dark:text-amber-400">
                                <Lock className="size-3" /> {t('roster.edit.locked')}
                            </span>
                        )}
                    </div>
                ) : (
                    <p className="text-muted-foreground text-sm">{t('schedule.no_shift')}</p>
                )}

                {day.coworkers.length > 0 && (
                    <div className="grid gap-3">
                        <div className="text-muted-foreground flex items-center gap-1.5 text-xs font-medium">
                            <Users className="size-3.5" /> {t('schedule.coworkers')}
                        </div>
                        {sameSpot.length > 0 && where && <CoworkerGroup title={t('schedule.same_spot', { where })} people={sameSpot} highlight />}
                        {others.length > 0 && <CoworkerGroup title={sameSpot.length > 0 && where ? t('schedule.elsewhere') : null} people={others} />}
                    </div>
                )}
            </div>
        </section>
    );
}

function CoworkerGroup({ title, people, highlight = false }: { title: string | null; people: Coworker[]; highlight?: boolean }) {
    const { t } = useTranslation();
    return (
        <div className={cn('rounded-lg p-2.5', highlight ? 'bg-primary/5 ring-primary/15 ring-1' : 'bg-muted/40')}>
            {title && <div className="text-muted-foreground mb-2 text-[11px] font-semibold tracking-wide uppercase">{title}</div>}
            <ul className="grid gap-2 sm:grid-cols-2">
                {people.map((c) => (
                    <li key={c.name} className="flex min-w-0 items-center gap-2 text-sm">
                        <InitialsAvatar name={c.name} trainee={c.trainee} />
                        <span className="truncate">{c.name}</span>
                        {c.core && <Star className="size-3 shrink-0 fill-amber-400 text-amber-400" />}
                        <span className="text-muted-foreground ml-auto shrink-0 text-xs">
                            {c.location === 'EGE' ? 'EGE' : c.code}
                            {c.trainee && ` · ${t('employee.trainee')}`}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
