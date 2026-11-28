import { PeoplePicker } from '@/components/roster/hour-plans';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useIsMobile } from '@/hooks/use-mobile';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, LoaderCircle, Palmtree, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, Fragment, useMemo, useState } from 'react';

interface Person {
    id: number;
    name: string;
    role: 'nurse' | 'trainee';
    entitlement: number;
    /** vacation days in the roster (U) */
    taken: string[];
    /** open vacation requests, not yet approved */
    pending: string[];
    open_requests: { id: number; start: string; end: string }[];
}

/** what the add dialog opens with (clicked day / person) */
type Draft = { people: number[]; start: string; end: string } | null;

interface Props {
    year: number;
    holidays: Record<string, string>;
    warnAt: number;
    employees: Person[];
}

const DAY_W = 7;
const NAME_W = 190;
/** phones: narrower name column and the totals column scrolls along, so the days stay visible */
const NAME_W_MOBILE = 104;
const STAT_W = 92;

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

/** "Urlaubsplan": who is on vacation when, for the whole year – overlaps are easy to spot. */
const WARN_KEY = 'vacation.warnAt';
const WARN_OPTIONS = [0, 2, 3, 4, 5, 6];

export default function VacationIndex({ year, holidays, warnAt: warnDefault, employees }: Props) {
    const { t, locale, formatNumber } = useTranslation();
    const title = t('vacation.title');
    // "warn from N people at the same time": an option (off by default), remembered in this browser
    const [warnAt, setWarnAt] = useState<number>(() => {
        try {
            const saved = window.localStorage.getItem(WARN_KEY);
            return saved !== null ? Number(saved) : warnDefault;
        } catch {
            return warnDefault;
        }
    });
    const changeWarn = (value: number) => {
        setWarnAt(value);
        try {
            window.localStorage.setItem(WARN_KEY, String(value));
        } catch {
            /* private mode: not remembered */
        }
    };
    const isMobile = useIsMobile() ?? false;
    const nameW = isMobile ? NAME_W_MOBILE : NAME_W;
    const stickyRight = isMobile ? '' : 'sticky right-0';

    const months = useMemo(
        () =>
            Array.from({ length: 12 }, (_, m) => {
                const days = new Date(year, m + 1, 0).getDate();
                return {
                    label: new Intl.DateTimeFormat(locale, { month: 'short' }).format(new Date(year, m, 1)),
                    days: Array.from({ length: days }, (_, d) => {
                        const date = new Date(year, m, d + 1);
                        return { iso: iso(date), day: d + 1, weekday: date.getDay() };
                    }),
                };
            }),
        [year, locale],
    );
    const allDays = months.flatMap((m) => m.days);

    const sets = useMemo(() => employees.map((e) => ({ taken: new Set(e.taken), pending: new Set(e.pending) })), [employees]);
    const perDay = useMemo(() => {
        const count: Record<string, { taken: number; pending: number }> = {};
        sets.forEach((s) => {
            s.taken.forEach((d) => ((count[d] ??= { taken: 0, pending: 0 }).taken += 1));
            s.pending.forEach((d) => ((count[d] ??= { taken: 0, pending: 0 }).pending += 1));
        });
        return count;
    }, [sets]);

    const heat = (n: number) =>
        n === 0
            ? ''
            : warnAt > 0 && n >= warnAt
              ? 'bg-red-500 text-white'
              : warnAt > 0 && n === warnAt - 1
                ? 'bg-orange-400 text-white'
                : n === 1
                  ? 'bg-emerald-200 text-emerald-950'
                  : 'bg-emerald-400 text-emerald-950';
    const fmtDay = (d: string) =>
        new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(`${d}T00:00:00`));
    const weekendTone = (weekday: number, date: string) =>
        holidays[date] ? 'bg-roster-holiday' : weekday === 0 ? 'bg-roster-sunday' : weekday === 6 ? 'bg-roster-saturday' : '';
    const busiest = warnAt > 0 ? Object.entries(perDay).filter(([, c]) => c.taken + c.pending >= warnAt).length : 0;
    const [draft, setDraft] = useState<Draft>(null);
    const [openRequest, setOpenRequest] = useState<{ person: Person; id: number; start: string; end: string } | null>(null);
    // a vacation already in the roster (green): delete it
    const [takenBlock, setTakenBlock] = useState<{ person: Person; date: string; start: string; end: string } | null>(null);
    const [deleting, setDeleting] = useState(false);
    const block = (person: Person, date: string) => {
        const set = new Set(person.taken);
        const step = (d: string, n: number) => {
            const x = new Date(`${d}T00:00:00`);
            x.setDate(x.getDate() + n);
            return iso(x);
        };
        let [start, end] = [date, date];
        // consecutive vacation days, bridging weekends / holidays in between
        for (let d = step(start, -1), gap = 0; gap < 4; d = step(d, -1)) {
            if (set.has(d)) {
                start = d;
                gap = 0;
            } else gap++;
        }
        for (let d = step(end, 1), gap = 0; gap < 4; d = step(d, 1)) {
            if (set.has(d)) {
                end = d;
                gap = 0;
            } else gap++;
        }
        return { start, end };
    };
    const clickDay = (person: Person, date: string, taken: boolean, pending: boolean) => {
        if (pending) {
            const r = person.open_requests.find((x) => x.start <= date && x.end >= date);
            if (r) setOpenRequest({ person, ...r });
            return;
        }
        if (taken) {
            setTakenBlock({ person, date, ...block(person, date) });
            return;
        }
        setDraft({ people: [person.id], start: date, end: date });
    };

    return (
        <AppLayout breadcrumbs={[{ title, href: '/vacation' }]}>
            <Head title={`${title} ${year}`} />
            <div className="flex min-w-0 flex-1 flex-col gap-3 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                    <div className="flex items-center gap-1 sm:ml-4">
                        <Button variant="outline" size="icon" asChild aria-label={t('common.previous')}>
                            <Link href={route('vacation.index', { year: year - 1 })}>
                                <ChevronLeft />
                            </Link>
                        </Button>
                        <span className="w-16 text-center font-medium tabular-nums">{year}</span>
                        <Button variant="outline" size="icon" asChild aria-label={t('common.next')}>
                            <Link href={route('vacation.index', { year: year + 1 })}>
                                <ChevronRight />
                            </Link>
                        </Button>
                    </div>
                    <Button onClick={() => setDraft({ people: [], start: '', end: '' })}>
                        <Plus /> {t('vacation.add')}
                    </Button>
                    <div className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-xs sm:ml-auto">
                        <span className="flex items-center gap-1.5">
                            <span className="inline-block h-3 w-3 rounded-sm bg-emerald-600" /> {t('vacation.legend.taken')}
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className="inline-block h-3 w-3 rounded-sm bg-[repeating-linear-gradient(45deg,#059669_0_2px,transparent_2px_4px)] ring-1 ring-emerald-600" />{' '}
                            {t('vacation.legend.pending')}
                        </span>
                        <label className="flex items-center gap-1.5">
                            <span className="inline-block h-3 w-3 rounded-sm bg-red-500" />
                            {t('vacation.warn_label')}
                            <select
                                value={warnAt}
                                onChange={(e) => changeWarn(Number(e.target.value))}
                                className="bg-background text-foreground rounded border px-1 py-0.5 text-xs"
                            >
                                {WARN_OPTIONS.map((n) => (
                                    <option key={n} value={n}>
                                        {n === 0 ? t('vacation.warn_off') : t('vacation.warn_from', { count: n })}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                </div>

                <p className="text-muted-foreground text-sm">
                    {warnAt > 0 &&
                        (busiest > 0
                            ? t('vacation.summary_warn', { days: busiest, count: warnAt })
                            : t('vacation.summary_ok', { count: warnAt }))}{' '}
                    {t('vacation.click_hint')}
                </p>

                <div className="relative max-h-[calc(100vh-200px)] min-h-64 overflow-auto rounded-lg border">
                    <table
                        className="app-zebra border-separate border-spacing-0 text-xs"
                        style={{ width: nameW + allDays.length * DAY_W + STAT_W, tableLayout: 'fixed' }}
                    >
                        <colgroup>
                            <col style={{ width: nameW }} />
                            {allDays.map((d) => (
                                <col key={d.iso} style={{ width: DAY_W }} />
                            ))}
                            <col style={{ width: STAT_W }} />
                        </colgroup>
                        <thead className="sticky top-0 z-20">
                            <tr>
                                <th rowSpan={2} className="bg-background sticky left-0 z-30 border-r border-b px-3 text-left font-medium">
                                    {t('roster.col.employee')}
                                </th>
                                {months.map((m) => (
                                    <th
                                        key={m.label}
                                        colSpan={m.days.length}
                                        className="bg-background border-b border-l px-1 py-1 text-left font-medium capitalize"
                                    >
                                        {m.label}
                                    </th>
                                ))}
                                <th rowSpan={2} className={cn('bg-muted z-30 border-b border-l px-2 text-right font-medium', stickyRight)}>
                                    {t('vacation.col.days')}
                                </th>
                            </tr>
                            <tr>
                                {months.map((m) =>
                                    m.days.map((d) => {
                                        const c = perDay[d.iso];
                                        const n = (c?.taken ?? 0) + (c?.pending ?? 0);
                                        return (
                                            <th key={d.iso} className={cn('bg-background h-5 border-b p-0 font-normal', d.day === 1 && 'border-l')}>
                                                {n > 0 ? (
                                                    <Tooltip>
                                                        <TooltipTrigger asChild>
                                                            <div
                                                                className={cn(
                                                                    'flex h-5 items-center justify-center text-[8px] font-semibold',
                                                                    heat(n),
                                                                )}
                                                            >
                                                                {n}
                                                            </div>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            {fmtDay(d.iso)}: {t('vacation.day_count', { count: c?.taken ?? 0 })}
                                                            {(c?.pending ?? 0) > 0 && ` + ${t('vacation.day_pending', { count: c?.pending ?? 0 })}`}
                                                        </TooltipContent>
                                                    </Tooltip>
                                                ) : (
                                                    <div className={cn('h-5', weekendTone(d.weekday, d.iso))} />
                                                )}
                                            </th>
                                        );
                                    }),
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {employees.map((e, row) => {
                                const s = sets[row];
                                const left = e.entitlement - e.taken.length;
                                return (
                                    <tr key={e.id} className="hover:bg-muted/40">
                                        <td className="bg-background sticky left-0 z-10 truncate border-r border-b px-2 py-1 sm:px-3">
                                            {e.name}
                                            {e.role === 'trainee' && <span className="text-muted-foreground"> · {t('employee.trainee')}</span>}
                                        </td>
                                        {months.map((m) => (
                                            <Fragment key={m.label}>
                                                {m.days.map((d) => {
                                                    const taken = s.taken.has(d.iso);
                                                    const pending = s.pending.has(d.iso);
                                                    return (
                                                        <td
                                                            key={d.iso}
                                                            title={
                                                                taken || pending
                                                                    ? `${e.name} · ${fmtDay(d.iso)}${pending ? ` (${t('vacation.legend.pending')})` : ''}`
                                                                    : undefined
                                                            }
                                                            onClick={() => clickDay(e, d.iso, taken, pending)}
                                                            className={cn(
                                                                'h-6 border-b p-0',
                                                                d.day === 1 && 'border-l',
                                                                !taken && !pending && weekendTone(d.weekday, d.iso),
                                                                'cursor-pointer',
                                                                !taken && 'hover:bg-emerald-200 dark:hover:bg-emerald-900',
                                                            )}
                                                        >
                                                            {taken && <div className="h-full bg-emerald-600" />}
                                                            {pending && (
                                                                <div className="h-full bg-[repeating-linear-gradient(45deg,#059669_0_2px,transparent_2px_4px)]" />
                                                            )}
                                                        </td>
                                                    );
                                                })}
                                            </Fragment>
                                        ))}
                                        <td className={cn('bg-muted z-10 border-b border-l px-2 text-right tabular-nums', stickyRight)}>
                                            <span className="font-medium">{e.taken.length}</span>
                                            {e.pending.length > 0 && (
                                                <span className="text-emerald-700 dark:text-emerald-400"> +{e.pending.length}</span>
                                            )}
                                            <span className="text-muted-foreground"> / {formatNumber(e.entitlement, 0)}</span>
                                            <div className={cn('text-[10px]', left < 0 ? 'font-medium text-red-600' : 'text-muted-foreground')}>
                                                {t('vacation.left', { days: formatNumber(left, 1) })}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>
            {draft && (
                <AddVacationDialog
                    key={`${draft.people.join(',')}-${draft.start}`}
                    draft={draft}
                    employees={employees}
                    holidays={holidays}
                    onClose={() => setDraft(null)}
                />
            )}

            <Dialog open={takenBlock !== null} onOpenChange={(o) => !o && !deleting && setTakenBlock(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('vacation.delete_title')}</DialogTitle>
                        <DialogDescription className="whitespace-pre-line">
                            {takenBlock &&
                                t('vacation.delete_text', {
                                    name: takenBlock.person.name,
                                    from: fmtDay(takenBlock.start),
                                    to: fmtDay(takenBlock.end),
                                })}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex justify-end gap-2">
                        <Button variant="outline" onClick={() => setTakenBlock(null)} disabled={deleting}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={deleting}
                            onClick={() =>
                                takenBlock &&
                                router.delete(route('vacation.destroy-taken'), {
                                    data: { employee_id: takenBlock.person.id, date: takenBlock.date },
                                    preserveScroll: true,
                                    onStart: () => setDeleting(true),
                                    onFinish: () => setDeleting(false),
                                    onSuccess: () => setTakenBlock(null),
                                })
                            }
                        >
                            {deleting ? <LoaderCircle className="animate-spin" /> : <Trash2 />} {t('vacation.delete')}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>

            <Dialog open={openRequest !== null} onOpenChange={(o) => !o && setOpenRequest(null)}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>{openRequest?.person.name}</DialogTitle>
                        <DialogDescription>
                            {t('vacation.legend.pending')}: {openRequest && `${fmtDay(openRequest.start)} – ${fmtDay(openRequest.end)}`}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex justify-end gap-2">
                        <Button variant="outline" onClick={() => setOpenRequest(null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() =>
                                openRequest &&
                                router.delete(route('vacation.destroy', openRequest.id), {
                                    preserveScroll: true,
                                    onSuccess: () => setOpenRequest(null),
                                })
                            }
                        >
                            <Trash2 /> {t('vacation.remove_open')}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

/** "Urlaub eintragen": people + period; written into the roster at once (or kept open for generating). */
function AddVacationDialog({
    draft,
    employees,
    holidays,
    onClose,
}: {
    draft: NonNullable<Draft>;
    employees: Person[];
    holidays: Record<string, string>;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [selected, setSelected] = useState<Set<number>>(() => new Set(draft.people));
    const [start, setStart] = useState(draft.start);
    const [end, setEnd] = useState(draft.end);
    const [approve, setApprove] = useState(true);
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);

    // working days in the period (Mon–Fri, no holidays) = vacation days used
    const workDays = (() => {
        if (!start || !end || end < start) return 0;
        let n = 0;
        for (let d = new Date(`${start}T00:00:00`); iso(d) <= end; d.setDate(d.getDate() + 1)) {
            const wd = d.getDay();
            if (wd !== 0 && wd !== 6 && !holidays[iso(d)]) n++;
        }
        return n;
    })();

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            route('vacation.store'),
            { employee_ids: [...selected], start_date: start, end_date: end || start, approve, note },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose },
        );
    };
    const error = errors.employee_ids ?? errors['employee_ids.0'] ?? errors.start_date ?? errors.end_date;

    return (
        <Dialog open onOpenChange={(o) => !o && !busy && onClose()}>
            <DialogContent className="flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-lg sm:p-0">
                <DialogHeader className="border-b px-5 py-4 text-left">
                    <DialogTitle className="flex items-center gap-2">
                        <Palmtree className="size-5 text-emerald-600" /> {t('vacation.add')}
                    </DialogTitle>
                    <DialogDescription>{t('vacation.add_intro')}</DialogDescription>
                </DialogHeader>
                <form id="vacation-form" onSubmit={submit} className="grid min-h-0 flex-1 content-start gap-3 overflow-y-auto px-5 py-4">
                    <PeoplePicker people={employees} selected={selected} onChange={setSelected} />
                    <div className="grid grid-cols-2 gap-2">
                        <label className="grid gap-1 text-xs">
                            <span className="text-muted-foreground">{t('vacation.from')}</span>
                            <Input
                                type="date"
                                value={start}
                                onChange={(e) => {
                                    setStart(e.target.value);
                                    if (!end || end < e.target.value) setEnd(e.target.value);
                                }}
                                required
                            />
                        </label>
                        <label className="grid gap-1 text-xs">
                            <span className="text-muted-foreground">{t('vacation.to')}</span>
                            <Input type="date" value={end} min={start} onChange={(e) => setEnd(e.target.value)} required />
                        </label>
                    </div>
                    {workDays > 0 && <p className="text-muted-foreground text-xs">{t('vacation.preview', { days: workDays })}</p>}
                    <Input value={note} onChange={(e) => setNote(e.target.value)} placeholder={t('generate.wishes.note')} maxLength={200} />
                    <label className="flex cursor-pointer items-start gap-2 text-sm">
                        <input type="checkbox" className="mt-0.5 size-4" checked={approve} onChange={(e) => setApprove(e.target.checked)} />
                        <span>
                            {t('vacation.approve')}
                            <span className="text-muted-foreground block text-xs">{t('vacation.approve_hint')}</span>
                        </span>
                    </label>
                    {error && <p className="text-sm text-red-600">{error}</p>}
                </form>
                <footer className="bg-muted/30 flex justify-end gap-2 border-t px-5 py-3">
                    <Button variant="outline" onClick={onClose} disabled={busy}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" form="vacation-form" disabled={busy || selected.size === 0 || !start || !end}>
                        {busy ? <LoaderCircle className="animate-spin" /> : <Plus />}{' '}
                        {selected.size > 1 ? t('generate.wishes.save_many', { count: selected.size }) : t('generate.wishes.save')}
                    </Button>
                </footer>
            </DialogContent>
        </Dialog>
    );
}
