import { RequestDialog, type RequestFormOptions } from '@/components/requests/request-dialog';
import { type RequestStatus, type RequestType, StatusBadge, useDateRange } from '@/components/requests/request-meta';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { CalendarClock, ChevronLeft, ChevronRight, Lock, Plus, Users } from 'lucide-react';
import { useState } from 'react';

const WEEKDAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

interface Entry {
    code: string;
    label: string;
    color: string;
    group: string;
    starts_at: string | null;
    ends_at: string | null;
    location: string | null;
    extra_hours: number;
    note: string | null;
    locked: boolean;
}

interface Day {
    date: string;
    day: number;
    weekday: number;
    holiday: string | null;
    entry: Entry | null;
    coworkers: { name: string; code: string; location: string | null }[];
}

interface Props extends RequestFormOptions {
    month: string;
    prevMonth: string;
    nextMonth: string;
    firstWeekday: number;
    published: boolean;
    days: Day[];
    summary: { actual: number; target: number; balance_new: number; vacation_left: number } | null;
    firstName: string;
    requests: { id: number; type: RequestType; status: RequestStatus; start_date: string; end_date: string }[];
}

export default function MySchedule(props: Props) {
    const { t, locale, formatNumber } = useTranslation();
    const { month, prevMonth, nextMonth, firstWeekday, published, days, summary, firstName, requests } = props;
    const range = useDateRange();

    const todayIso = new Date().toISOString().slice(0, 10);
    const [selected, setSelected] = useState<string>(() => days.find((d) => d.date === todayIso)?.date ?? days[0]?.date ?? '');
    const [requestOpen, setRequestOpen] = useState(false);

    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${month}-01T00:00:00`));
    const selectedDay = days.find((d) => d.date === selected);
    const title = t('nav.my_schedule');

    return (
        <AppLayout breadcrumbs={[{ title, href: '/my-schedule' }]}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4 md:p-6">
                <div className="flex items-end justify-between gap-3">
                    <div>
                        <p className="text-muted-foreground text-sm">{t('schedule.hello', { name: firstName })}</p>
                        <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                    </div>
                    <Button onClick={() => setRequestOpen(true)}>
                        <Plus /> {t('request.new')}
                    </Button>
                </div>

                <div className="flex items-center justify-between rounded-lg border p-1">
                    <Button variant="ghost" size="icon" asChild aria-label={t('common.previous')}>
                        <Link href={route('schedule.mine', { month: prevMonth })} preserveScroll>
                            <ChevronLeft />
                        </Link>
                    </Button>
                    <span className="font-medium capitalize">{monthLabel}</span>
                    <Button variant="ghost" size="icon" asChild aria-label={t('common.next')}>
                        <Link href={route('schedule.mine', { month: nextMonth })} preserveScroll>
                            <ChevronRight />
                        </Link>
                    </Button>
                </div>

                {!published ? (
                    <div className="text-muted-foreground flex flex-col items-center gap-2 rounded-lg border border-dashed p-10 text-center text-sm">
                        <CalendarClock className="size-6" />
                        {t('schedule.not_published', { month: monthLabel })}
                    </div>
                ) : (
                    <>
                        {summary && (
                            <div className="grid grid-cols-3 gap-2 sm:gap-3">
                                <SummaryCard label={t('schedule.hours')}>
                                    {formatNumber(summary.actual)}
                                    <span className="text-muted-foreground text-sm font-normal"> / {formatNumber(summary.target)} h</span>
                                    <div className="bg-muted mt-2 h-1.5 overflow-hidden rounded-full">
                                        <div
                                            className="bg-primary h-full"
                                            style={{ width: `${Math.min(100, (summary.actual / (summary.target || 1)) * 100)}%` }}
                                        />
                                    </div>
                                </SummaryCard>
                                <SummaryCard label={t('schedule.balance')}>
                                    <span
                                        className={cn(
                                            summary.balance_new > 0 && 'text-balance-positive',
                                            summary.balance_new < 0 && 'text-balance-negative',
                                        )}
                                    >
                                        {summary.balance_new > 0 ? '+' : ''}
                                        {formatNumber(summary.balance_new, 2)} h
                                    </span>
                                    <div className="text-muted-foreground text-xs font-normal">{t('schedule.end_of_month')}</div>
                                </SummaryCard>
                                <SummaryCard label={t('schedule.vacation_left')}>
                                    {formatNumber(summary.vacation_left)}{' '}
                                    <span className="text-muted-foreground text-sm font-normal">{t('schedule.days')}</span>
                                </SummaryCard>
                            </div>
                        )}

                        {/* Calendar */}
                        <div className="rounded-lg border p-2 sm:p-3">
                            <div className="text-muted-foreground mb-1 grid grid-cols-7 text-center text-xs font-medium">
                                {WEEKDAY_KEYS.map((k) => (
                                    <span key={k}>{t(`weekday.${k}`)}</span>
                                ))}
                            </div>
                            <div className="grid grid-cols-7 gap-1">
                                {Array.from({ length: firstWeekday - 1 }, (_, i) => (
                                    <span key={`blank-${i}`} />
                                ))}
                                {days.map((d) => (
                                    <button
                                        key={d.date}
                                        type="button"
                                        onClick={() => setSelected(d.date)}
                                        aria-pressed={selected === d.date}
                                        className={cn(
                                            'flex min-h-14 flex-col items-center gap-1 rounded-md border border-transparent p-1 text-xs transition-colors',
                                            (d.weekday === 7 || d.holiday) && 'bg-roster-sunday',
                                            d.weekday === 6 && !d.holiday && 'bg-roster-saturday',
                                            selected === d.date ? 'border-primary ring-primary/30 ring-2' : 'hover:border-border',
                                            d.date === todayIso && 'font-bold',
                                        )}
                                    >
                                        <span>{d.day}</span>
                                        {d.entry && (
                                            <span
                                                className={cn(
                                                    'relative rounded px-1.5 py-0.5 text-[11px] font-semibold text-white',
                                                    d.entry.location === 'EGE' && 'ring-2 ring-sky-400 ring-offset-1',
                                                )}
                                                style={{ background: d.entry.color }}
                                            >
                                                {d.entry.code}
                                            </span>
                                        )}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {/* Selected day */}
                        {selectedDay && <DayDetail day={selectedDay} />}
                    </>
                )}

                {/* My requests */}
                <section className="rounded-lg border">
                    <div className="flex items-center justify-between border-b px-4 py-3">
                        <h2 className="font-semibold">{t('nav.my_requests')}</h2>
                        <Link href={route('requests.index')} className="text-primary text-sm hover:underline">
                            {t('schedule.all_requests')}
                        </Link>
                    </div>
                    <ul className="divide-y">
                        {requests.map((r) => (
                            <li key={r.id} className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                                <div>
                                    <div className="font-medium">{t(`request.type.${r.type}`)}</div>
                                    <div className="text-muted-foreground text-xs">{range(r.start_date, r.end_date)}</div>
                                </div>
                                <StatusBadge status={r.status} />
                            </li>
                        ))}
                        {requests.length === 0 && <li className="text-muted-foreground px-4 py-6 text-center text-sm">{t('request.none')}</li>}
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

function SummaryCard({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div className="min-w-0 rounded-lg border p-2.5 sm:p-3">
            <div className="text-muted-foreground truncate text-xs">{label}</div>
            <div className="mt-1 text-base font-semibold whitespace-nowrap tabular-nums sm:text-lg">{children}</div>
        </div>
    );
}

function DayDetail({ day }: { day: Day }) {
    const { t, locale, formatNumber } = useTranslation();
    const label = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${day.date}T00:00:00`));
    const e = day.entry;

    return (
        <section className="grid gap-3 rounded-lg border p-4">
            <div className="flex items-center justify-between gap-3">
                <div>
                    <div className="text-muted-foreground text-xs">{t('schedule.selected_day')}</div>
                    <div className="font-semibold">{label}</div>
                    {day.holiday && <div className="text-roster-changed text-xs">{day.holiday}</div>}
                </div>
                {e && (
                    <span className="rounded px-2 py-1 text-sm font-semibold text-white" style={{ background: e.color }}>
                        {e.code}
                    </span>
                )}
            </div>

            {e ? (
                <div className="text-sm">
                    {e.label}
                    {e.starts_at && ` · ${e.starts_at}–${e.ends_at}`}
                    {e.location === 'EGE' && ` · ${t('schedule.in_ege')}`}
                    {e.extra_hours !== 0 && (
                        <div className="text-muted-foreground text-xs">
                            {t('roster.tip.extra', { hours: `${e.extra_hours > 0 ? '+' : ''}${formatNumber(e.extra_hours, 2)}` })}
                        </div>
                    )}
                    {e.note && <div className="text-muted-foreground text-xs italic">“{e.note}”</div>}
                    {e.locked && (
                        <div className="mt-1 flex items-center gap-1 text-xs text-amber-700 dark:text-amber-400">
                            <Lock className="size-3" /> {t('roster.edit.locked')}
                        </div>
                    )}
                </div>
            ) : (
                <p className="text-muted-foreground text-sm">{t('schedule.no_shift')}</p>
            )}

            {day.coworkers.length > 0 && (
                <div>
                    <div className="text-muted-foreground mb-1.5 flex items-center gap-1 text-xs">
                        <Users className="size-3" /> {t('schedule.coworkers')}
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                        {day.coworkers.map((c) => (
                            <span key={c.name} className="bg-muted rounded-full px-2.5 py-1 text-xs">
                                {c.name}{' '}
                                <span className="text-muted-foreground">
                                    · {c.code}
                                    {c.location === 'EGE' ? ' · EGE' : ''}
                                </span>
                            </span>
                        ))}
                    </div>
                </div>
            )}
        </section>
    );
}
