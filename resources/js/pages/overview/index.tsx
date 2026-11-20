import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Eye, Star, UserX } from 'lucide-react';

const WEEKDAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

interface Person {
    name: string;
    short: string;
    code: string;
    color: string;
    location: string | null;
    core: boolean;
}

interface Props {
    date: string;
    prevDate: string;
    nextDate: string;
    holiday: string | null;
    planned: boolean;
    shifts: { group: 'early' | 'late'; starts_at: string | null; ends_at: string | null; people: Person[] }[];
    absent: { name: string; code: string; label: string; color: string }[];
    week: { date: string; weekday: number; holiday: string | null; early: Person[]; late: Person[] }[];
}

export default function Overview({ date, prevDate, nextDate, holiday, planned, shifts, absent, week }: Props) {
    const { t, locale } = useTranslation();
    const { auth } = usePage<SharedData>().props;
    const longDate = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(
        new Date(`${date}T00:00:00`),
    );
    const shortDate = (iso: string) => new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit' }).format(new Date(`${iso}T00:00:00`));
    const isToday = date === new Date().toISOString().slice(0, 10);
    const title = t('nav.today');

    return (
        <AppLayout breadcrumbs={[{ title, href: '/today' }]}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <div className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{t('overview.eyebrow')}</div>
                        <h1 className="text-xl font-semibold tracking-tight">{isToday ? t('overview.today') : longDate}</h1>
                        <p className="text-muted-foreground text-sm">
                            {longDate}
                            {holiday && <span className="text-roster-changed"> · {holiday}</span>}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {auth.user.role === 'doctor' && (
                            <span className="bg-muted text-muted-foreground flex items-center gap-1 rounded-full px-2.5 py-1 text-xs">
                                <Eye className="size-3.5" /> {t('roster.read_only')}
                            </span>
                        )}
                        <Button variant="outline" size="icon" asChild aria-label={t('common.previous')}>
                            <Link href={route('overview', { date: prevDate })} preserveScroll>
                                <ChevronLeft />
                            </Link>
                        </Button>
                        {!isToday && (
                            <Button variant="outline" asChild>
                                <Link href={route('overview')}>{t('overview.today')}</Link>
                            </Button>
                        )}
                        <Button variant="outline" size="icon" asChild aria-label={t('common.next')}>
                            <Link href={route('overview', { date: nextDate })} preserveScroll>
                                <ChevronRight />
                            </Link>
                        </Button>
                    </div>
                </div>

                {!planned ? (
                    <div className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">{t('overview.not_planned')}</div>
                ) : (
                    <div className="grid gap-3 md:grid-cols-2">
                        {shifts.map((s) => (
                            <section key={s.group} className="rounded-lg border p-4">
                                <header className="mb-3 flex items-center justify-between gap-2">
                                    <span className="font-semibold">{t(`overview.shift.${s.group}`)}</span>
                                    <span className="text-muted-foreground text-xs">
                                        {s.starts_at && `${s.starts_at}–${s.ends_at} · `}
                                        {t('overview.people', { count: s.people.length })}
                                    </span>
                                </header>
                                <ul className="grid gap-1.5">
                                    {s.people.map((p) => (
                                        <li key={p.name} className="flex items-center gap-2 text-sm">
                                            <span
                                                className={cn(
                                                    'w-9 rounded py-0.5 text-center text-[11px] font-semibold text-white',
                                                    p.location === 'EGE' && 'ring-2 ring-sky-400 ring-offset-1',
                                                )}
                                                style={{ background: p.color }}
                                            >
                                                {p.code}
                                            </span>
                                            {p.name}
                                            {p.core && <Star className="size-3 fill-amber-400 text-amber-400" />}
                                            {p.location === 'EGE' && <span className="text-muted-foreground text-xs">EGE</span>}
                                        </li>
                                    ))}
                                    {s.people.length === 0 && <li className="text-muted-foreground text-sm">—</li>}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}

                {absent.length > 0 && (
                    <section className="rounded-lg border p-4">
                        <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                            <UserX className="size-4" /> {t('overview.absent', { count: absent.length })}
                        </h2>
                        <div className="flex flex-wrap gap-2">
                            {absent.map((a) => (
                                <span key={a.name} className="bg-muted flex items-center gap-1.5 rounded-full py-1 pr-2.5 pl-1 text-xs">
                                    <span className="rounded-full px-1.5 py-0.5 text-[10px] font-semibold text-white" style={{ background: a.color }}>
                                        {a.code}
                                    </span>
                                    {a.name} · {a.label}
                                </span>
                            ))}
                        </div>
                    </section>
                )}

                <section className="rounded-lg border">
                    <div className="flex items-center justify-between border-b px-4 py-3">
                        <h2 className="font-semibold">{t('overview.next_days')}</h2>
                        <span className="text-muted-foreground text-xs">
                            {shortDate(week[0].date)} – {shortDate(week[week.length - 1].date)}
                        </span>
                    </div>
                    {/* phones: one block per day */}
                    <ul className="divide-y sm:hidden">
                        {week.map((d) => (
                            <li
                                key={d.date}
                                className={cn(
                                    'grid gap-1 px-4 py-3 text-sm',
                                    (d.weekday === 7 || d.holiday) && 'bg-roster-sunday',
                                    d.weekday === 6 && 'bg-roster-saturday',
                                )}
                            >
                                <div className="font-semibold">
                                    {t(`weekday.${WEEKDAY_KEYS[d.weekday - 1]}`)}{' '}
                                    <span className="text-muted-foreground font-normal">{shortDate(d.date)}</span>
                                </div>
                                {d.early.length + d.late.length === 0 ? (
                                    <span className="text-muted-foreground">—</span>
                                ) : (
                                    <>
                                        <div>
                                            <span className="text-muted-foreground text-xs">{t('overview.shift.early')}: </span>
                                            {names(d.early)}
                                        </div>
                                        <div>
                                            <span className="text-muted-foreground text-xs">{t('overview.shift.late')}: </span>
                                            {names(d.late)}
                                        </div>
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                    <div className="hidden overflow-x-auto sm:block">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs">
                                <tr>
                                    <th className="w-24 px-4 py-2 font-medium">{t('overview.day')}</th>
                                    <th className="px-4 py-2 font-medium">{t('overview.shift.early')}</th>
                                    <th className="px-4 py-2 font-medium">{t('overview.shift.late')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {week.map((d) => (
                                    <tr
                                        key={d.date}
                                        className={cn((d.weekday === 7 || d.holiday) && 'bg-roster-sunday', d.weekday === 6 && 'bg-roster-saturday')}
                                    >
                                        <th className="px-4 py-2 text-left font-normal">
                                            <div className="font-semibold">{t(`weekday.${WEEKDAY_KEYS[d.weekday - 1]}`)}</div>
                                            <div className="text-muted-foreground text-xs">{shortDate(d.date)}</div>
                                        </th>
                                        <td className="px-4 py-2">{names(d.early)}</td>
                                        <td className="px-4 py-2">{names(d.late)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}

function names(people: Person[]) {
    if (people.length === 0) return <span className="text-muted-foreground">—</span>;
    return people.map((p, i) => (
        <span key={p.name}>
            {i > 0 && ' · '}
            {p.short}
            {p.location === 'EGE' && <sup className="text-sky-600"> EGE</sup>}
        </span>
    ));
}
