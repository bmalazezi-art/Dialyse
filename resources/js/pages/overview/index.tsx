import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Building2, ChevronLeft, ChevronRight, Eye, Moon, Star, Sun, UserX } from 'lucide-react';

const WEEKDAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

interface Person {
    name: string;
    short: string;
    code: string;
    color: string;
    location: string | null;
    core: boolean;
    trainee: boolean;
    room: number | null;
}

interface Shift {
    group: 'early' | 'late';
    starts_at: string | null;
    ends_at: string | null;
    need: number;
    need_ege: number;
    people: Person[];
}

interface Day {
    date: string;
    weekday: number;
    holiday: string | null;
    need_early: number;
    need_late: number;
    early: Person[];
    late: Person[];
}

interface Props {
    date: string;
    prevDate: string;
    nextDate: string;
    holiday: string | null;
    planned: boolean;
    shifts: Shift[];
    absent: { name: string; code: string; label: string; color: string }[];
    week: Day[];
}

const GROUP_STYLE = {
    early: { icon: Sun, accent: 'bg-sky-500', soft: 'bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-300' },
    late: { icon: Moon, accent: 'bg-orange-500', soft: 'bg-orange-50 text-orange-700 dark:bg-orange-950 dark:text-orange-300' },
} as const;

export default function Overview({ date, prevDate, nextDate, holiday, planned, shifts, absent, week }: Props) {
    const { t, locale } = useTranslation();
    const { auth } = usePage<SharedData>().props;
    const todayIso = new Date().toISOString().slice(0, 10);
    const isToday = date === todayIso;
    const longDate = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(
        new Date(`${date}T00:00:00`),
    );
    const title = t('nav.today');

    const early = shifts.find((s) => s.group === 'early')!;
    const late = shifts.find((s) => s.group === 'late')!;
    const egeHave = [...early.people, ...late.people].filter((p) => p.location === 'EGE').length;

    return (
        <AppLayout breadcrumbs={[{ title, href: '/today' }]}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <div className="text-primary text-xs font-semibold tracking-wide uppercase">{t('overview.eyebrow')}</div>
                        <h1 className="text-2xl font-semibold tracking-tight">{isToday ? t('overview.today') : longDate}</h1>
                        <p className="text-muted-foreground text-sm">
                            {isToday && longDate}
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
                    <div className="text-muted-foreground rounded-xl border border-dashed p-10 text-center text-sm">
                        {early.need + late.need === 0 ? t('overview.closed_day') : t('overview.not_planned')}
                    </div>
                ) : (
                    <>
                        {/* Status tiles */}
                        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <StatTile label={t('overview.shift.early')} have={early.people.length} need={early.need} icon={Sun} />
                            <StatTile label={t('overview.shift.late')} have={late.people.length} need={late.need} icon={Moon} />
                            <StatTile label="EGE" have={egeHave} need={early.need_ege + late.need_ege} icon={Building2} />
                            <div className="rounded-xl border p-4">
                                <div className="text-muted-foreground flex items-center gap-2 text-xs font-medium">
                                    <UserX className="size-4" /> {t('overview.absent_label')}
                                </div>
                                <div className="mt-2 text-2xl font-semibold tabular-nums">{absent.length}</div>
                                <div className="text-muted-foreground mt-1 truncate text-xs">
                                    {absent.length === 0 ? t('overview.nobody_absent') : absent.map((a) => a.name.split(' ')[0]).join(', ')}
                                </div>
                            </div>
                        </div>

                        {/* Today's teams */}
                        <div className="grid gap-4 2xl:grid-cols-2">
                            {[early, late].map((shift) => (
                                <ShiftCard key={shift.group} shift={shift} isToday={isToday} />
                            ))}
                        </div>

                        {absent.length > 0 && (
                            <section className="rounded-xl border p-4">
                                <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                    <UserX className="size-4" /> {t('overview.absent', { count: absent.length })}
                                </h2>
                                <div className="flex flex-wrap gap-2">
                                    {absent.map((a) => (
                                        <span key={a.name} className="bg-muted/60 flex items-center gap-2 rounded-full py-1 pr-3 pl-1 text-sm">
                                            <Avatar name={a.name} />
                                            {a.name}
                                            <span
                                                className="rounded px-1.5 py-0.5 text-[10px] font-semibold text-white"
                                                style={{ background: a.color }}
                                            >
                                                {a.code}
                                            </span>
                                            <span className="text-muted-foreground text-xs">{a.label}</span>
                                        </span>
                                    ))}
                                </div>
                            </section>
                        )}
                    </>
                )}

                {/* Week */}
                <section>
                    <div className="mb-3 flex items-baseline justify-between">
                        <h2 className="font-semibold">{t('overview.next_days')}</h2>
                        <span className="text-muted-foreground text-xs">{t('overview.week_hint')}</span>
                    </div>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
                        {week.map((d) => (
                            <DayCard key={d.date} day={d} active={d.date === date} />
                        ))}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}

/* ---------- pieces ---------- */

function StatTile({ label, have, need, icon: Icon }: { label: string; have: number; need: number; icon: React.ElementType }) {
    const { t } = useTranslation();
    const ok = have >= need;
    const pct = need > 0 ? Math.min(100, (have / need) * 100) : 100;

    return (
        <div className="rounded-xl border p-4">
            <div className="text-muted-foreground flex items-center justify-between text-xs font-medium">
                <span className="flex items-center gap-2">
                    <Icon className="size-4" /> {label}
                </span>
                {need > 0 && (
                    <span
                        className={cn(
                            'rounded-full px-2 py-0.5 text-[10px] font-semibold',
                            ok
                                ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300'
                                : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
                        )}
                    >
                        {ok ? t('overview.staffed') : t('overview.understaffed')}
                    </span>
                )}
            </div>
            <div className="mt-2 text-2xl font-semibold tabular-nums">
                {have}
                {need > 0 && <span className="text-muted-foreground text-base font-normal"> / {need}</span>}
            </div>
            {need > 0 && (
                <div className="bg-muted mt-2 h-1.5 overflow-hidden rounded-full">
                    <div className={cn('h-full rounded-full', ok ? 'bg-green-500' : 'bg-amber-500')} style={{ width: `${pct}%` }} />
                </div>
            )}
        </div>
    );
}

function isRunning(shift: Shift) {
    if (!shift.starts_at || !shift.ends_at) return false;
    const now = new Date();
    const minutes = now.getHours() * 60 + now.getMinutes();
    const toMin = (hm: string) => Number(hm.slice(0, 2)) * 60 + Number(hm.slice(3, 5));
    return minutes >= toMin(shift.starts_at) && minutes < toMin(shift.ends_at);
}

function ShiftCard({ shift, isToday }: { shift: Shift; isToday: boolean }) {
    const { t } = useTranslation();
    const style = GROUP_STYLE[shift.group];
    const Icon = style.icon;
    const running = isToday && isRunning(shift);

    // Station rooms (1, 2, 3 …), then EGE
    const station = shift.people.filter((p) => p.location !== 'EGE');
    const ege = shift.people.filter((p) => p.location === 'EGE');
    const rooms = [...new Set(station.map((p) => p.room ?? 0))].sort();

    return (
        <section className="overflow-hidden rounded-xl border">
            <div className={cn('h-1', style.accent)} />
            <header className="flex items-center justify-between gap-2 px-4 pt-4 pb-3">
                <div className="flex items-center gap-2.5">
                    <span className={cn('flex size-9 items-center justify-center rounded-lg', style.soft)}>
                        <Icon className="size-5" />
                    </span>
                    <div>
                        <div className="font-semibold">{t(`overview.shift.${shift.group}`)}</div>
                        <div className="text-muted-foreground text-xs tabular-nums">
                            {shift.starts_at && `${shift.starts_at} – ${shift.ends_at}`} · {t('overview.people', { count: shift.people.length })}
                        </div>
                    </div>
                </div>
                {running && (
                    <span className="flex items-center gap-1.5 rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-800 dark:bg-green-950 dark:text-green-300">
                        <span className="size-1.5 animate-pulse rounded-full bg-green-500" /> {t('overview.running')}
                    </span>
                )}
            </header>

            <div className="grid gap-3 px-4 pb-4">
                {shift.people.length === 0 && <p className="text-muted-foreground text-sm">—</p>}

                {station.length > 0 && (
                    <div className="grid gap-2 sm:grid-cols-3">
                        {rooms.map((room) => (
                            <div key={room} className="bg-muted/40 rounded-lg p-2.5">
                                <div className="text-muted-foreground mb-1.5 text-[11px] font-semibold tracking-wide uppercase">
                                    {room > 0 ? t('overview.room', { room }) : t('overview.station')}
                                </div>
                                <ul className="grid gap-1.5">
                                    {station
                                        .filter((p) => (p.room ?? 0) === room)
                                        .map((p) => (
                                            <PersonRow key={p.name} person={p} />
                                        ))}
                                </ul>
                            </div>
                        ))}
                    </div>
                )}

                {ege.length > 0 && (
                    <div className="rounded-lg border border-sky-200 bg-sky-50/60 p-2.5 dark:border-sky-900 dark:bg-sky-950/40">
                        <div className="mb-1.5 flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-sky-700 uppercase dark:text-sky-300">
                            <Building2 className="size-3.5" /> {t('overview.ege')}
                        </div>
                        <ul className="grid gap-1.5 sm:grid-cols-2">
                            {ege.map((p) => (
                                <PersonRow key={p.name} person={p} />
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </section>
    );
}

function PersonRow({ person }: { person: Person }) {
    const { t } = useTranslation();
    return (
        <li className="flex min-w-0 items-center gap-2 text-sm">
            <Avatar name={person.name} trainee={person.trainee} />
            <span className="truncate">{person.name}</span>
            {person.core && <Star className="size-3 shrink-0 fill-amber-400 text-amber-400" aria-label={t('employees.core')} />}
            {person.trainee && (
                <span className="shrink-0 rounded bg-teal-100 px-1 text-[10px] font-medium text-teal-800 dark:bg-teal-950 dark:text-teal-300">
                    {t('employee.trainee')}
                </span>
            )}
        </li>
    );
}

/** Initials in a soft colour derived from the name (stable per person). */
function Avatar({ name, trainee = false, size = 'md' }: { name: string; trainee?: boolean; size?: 'sm' | 'md' }) {
    const initials = name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase())
        .join('');
    let hash = 0;
    for (const ch of name) hash = (hash * 31 + ch.charCodeAt(0)) % 360;

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center justify-center rounded-full font-semibold text-slate-800',
                size === 'md' ? 'size-7 text-[11px]' : 'ring-background size-6 text-[9px] ring-2',
                trainee && size === 'md' && 'ring-2 ring-teal-400',
            )}
            style={{ background: `hsl(${hash} 70% 88%)` }}
            title={name}
        >
            {initials}
        </span>
    );
}

function DayCard({ day, active }: { day: Day; active: boolean }) {
    const { t, locale } = useTranslation();
    const closed = day.need_early + day.need_late === 0 && day.early.length + day.late.length === 0;
    const label = new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit' }).format(new Date(`${day.date}T00:00:00`));

    return (
        <Link
            href={route('overview', { date: day.date })}
            preserveScroll
            className={cn(
                'hover:border-primary/50 flex flex-col gap-2.5 rounded-xl border p-3 transition-colors',
                active && 'border-primary ring-primary/20 ring-2',
                closed && 'bg-muted/50',
                day.weekday === 6 && !closed && 'bg-roster-saturday',
            )}
        >
            <div className="flex items-baseline justify-between">
                <span className="font-semibold">{t(`weekday.${WEEKDAY_KEYS[day.weekday - 1]}`)}</span>
                <span className="text-muted-foreground text-xs tabular-nums">{label}</span>
            </div>
            {day.holiday && <span className="text-roster-changed -mt-1.5 truncate text-[11px]">{day.holiday}</span>}

            {closed ? (
                <span className="text-muted-foreground text-xs">{t('overview.closed')}</span>
            ) : (
                <>
                    <DayShift label={t('roster.short.early')} people={day.early} need={day.need_early} accent="bg-sky-500" />
                    <DayShift label={t('roster.short.late')} people={day.late} need={day.need_late} accent="bg-orange-500" />
                </>
            )}
        </Link>
    );
}

function DayShift({ label, people, need, accent }: { label: string; people: Person[]; need: number; accent: string }) {
    const ok = people.length >= need;
    const shown = people.slice(0, 3);

    return (
        <div className="grid gap-1.5">
            <div className="flex items-center justify-between text-[11px]">
                <span className="text-muted-foreground font-medium">{label}</span>
                <span className={cn('font-semibold tabular-nums', !ok && 'text-amber-700 dark:text-amber-400')}>
                    {people.length}
                    {need > 0 && `/${need}`}
                </span>
            </div>
            {need > 0 && (
                <div className="bg-muted h-1 overflow-hidden rounded-full">
                    <div
                        className={cn('h-full rounded-full', ok ? accent : 'bg-amber-500')}
                        style={{ width: `${Math.min(100, (people.length / need) * 100)}%` }}
                    />
                </div>
            )}
            {people.length > 0 && (
                <div className="flex items-center -space-x-1.5" title={people.map((p) => p.name).join(', ')}>
                    {shown.map((p) => (
                        <Avatar key={p.name} name={p.name} size="sm" />
                    ))}
                    {people.length > shown.length && (
                        <span className="bg-muted ring-background text-muted-foreground inline-flex size-6 items-center justify-center rounded-full text-[9px] font-semibold ring-2">
                            +{people.length - shown.length}
                        </span>
                    )}
                </div>
            )}
        </div>
    );
}
