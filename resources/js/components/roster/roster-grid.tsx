import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useIsMobile } from '@/hooks/use-mobile';
import { useTranslation } from '@/lib/i18n';
import { formatHM } from '@/lib/minutes';
import { useShiftColor } from '@/lib/shift-colors';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { Lock, Star } from 'lucide-react';
import { createContext, useContext, useState } from 'react';
import { CellEditor } from './cell-editor';
import { StandInContext } from './stand-in-dialog';
import {
    type CoverageCount,
    type DayCoverage,
    type RosterCell,
    type RosterCode,
    type RosterDay,
    type RosterEmployee,
    type RosterLocation,
    type RosterPageProps,
} from './types';

type OpenCell = { employeeId: number; dayIndex: number } | null;

/** Present only for users who may edit (admin). */
const EditContext = createContext<{
    rosterId: number;
    open: OpenCell;
    setOpen: (cell: OpenCell) => void;
    codes: RosterCode[];
    locations: RosterLocation[];
    employees: RosterEmployee[];
    /** phones: the editor opens as a full dialog instead of a popover next to the cell */
    mobile: boolean;
} | null>(null);

const WEEKDAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

/* Fixed widths so the sticky columns line up (px). */
const NAME_W = 220;
/** narrower name column on phones, so days are visible next to it */
const NAME_W_MOBILE = 128;
const DAY_W = 42;
const METRIC_W = 64;
const METRICS = ['actual', 'target', 'balance_prev', 'paid', 'balance_new', 'vacation_left'] as const;
/** right offset of each metric column; the last one sits at the right edge */
const metricRight = (index: number) => (METRICS.length - 1 - index) * METRIC_W;

function dayTone(day: RosterDay) {
    if (day.holiday) return 'bg-roster-holiday';
    if (day.weekday === 7) return 'bg-roster-sunday';
    if (day.weekday === 6) return 'bg-roster-saturday';
    return '';
}

export function RosterGrid({ days, employees, codes, coverage, roster, canManage, locations, showBalances }: RosterPageProps) {
    // balances (IST/SOLL/Saldo) are personal data – not sent to doctors
    const metrics = showBalances ? METRICS : [];
    const isMobile = useIsMobile() ?? false;
    const nameW = isMobile ? NAME_W_MOBILE : NAME_W;
    const { t } = useTranslation();
    const codeById = new Map(codes.map((c) => [c.id, c]));
    const [open, setOpen] = useState<OpenCell>(null);
    const editable =
        canManage && roster
            ? { rosterId: roster.id, open, setOpen, codes: codes.filter((c) => c.active), locations, employees, mobile: isMobile }
            : null;

    return (
        <EditContext.Provider value={editable}>
            <div data-roster-scroll className="relative max-h-[calc(100vh-220px)] min-h-64 overflow-auto rounded-lg border">
                <table
                    className="app-zebra border-separate border-spacing-0 text-xs"
                    style={{ width: nameW + days.length * DAY_W + metrics.length * METRIC_W, tableLayout: 'fixed' }}
                >
                    <colgroup>
                        <col style={{ width: nameW }} />
                        {days.map((d) => (
                            <col key={d.date} style={{ width: DAY_W }} />
                        ))}
                        {metrics.map((m) => (
                            <col key={m} style={{ width: METRIC_W }} />
                        ))}
                    </colgroup>

                    <thead className="sticky top-0 z-20">
                        <tr>
                            <th className="bg-background sticky left-0 z-30 border-r border-b px-3 py-2 text-left font-medium">
                                {t('roster.col.employee')}
                            </th>
                            {days.map((d) => (
                                <th key={d.date} className={cn('bg-background border-b py-1.5 text-center font-normal', dayTone(d))}>
                                    <HeaderDay day={d} />
                                </th>
                            ))}
                            {metrics.map((m, i) => (
                                <th
                                    key={m}
                                    className={cn(
                                        'bg-muted sticky z-30 border-b px-1 py-2 text-center leading-tight font-medium',
                                        i === 0 && 'border-l',
                                    )}
                                    style={{ right: metricRight(i) }}
                                >
                                    {t(`roster.col.${m}`)}
                                </th>
                            ))}
                        </tr>
                    </thead>

                    <tbody>
                        {employees.map((employee) => (
                            <EmployeeRow key={employee.id} employee={employee} days={days} codeById={codeById} metrics={metrics} />
                        ))}
                    </tbody>

                    {coverage.length > 0 && (
                    <tfoot className="sticky bottom-0 z-20">
                        <tr>
                            <th className="bg-background sticky left-0 z-30 border-t border-r px-3 py-1.5 text-left">
                                <div className="font-semibold">{t('roster.coverage_title')}</div>
                                <div className="text-muted-foreground font-normal">{t('roster.coverage_hint')}</div>
                            </th>
                            {days.map((d, i) => (
                                <td key={d.date} className={cn('bg-background border-t px-0.5 py-1 text-center', dayTone(d))}>
                                    <CoverageCell coverage={coverage[i]} day={d} />
                                </td>
                            ))}
                            {metrics.map((m, i) => (
                                <td
                                    key={m}
                                    className={cn('bg-muted sticky z-30 border-t', i === 0 && 'border-l')}
                                    style={{ right: metricRight(i) }}
                                />
                            ))}
                        </tr>
                    </tfoot>
                    )}
                </table>
            </div>
            {editable && isMobile && open && <MobileCellDialog open={open} days={days} employees={employees} />}
        </EditContext.Provider>
    );
}

function HeaderDay({ day }: { day: RosterDay }) {
    const { t } = useTranslation();
    const edit = useContext(EditContext);
    const content = (
        <div className="relative flex flex-col items-center leading-tight">
            <span className="text-muted-foreground text-[10px]">{t(`weekday.${WEEKDAY_KEYS[day.weekday - 1]}`)}</span>
            <span className={cn('font-semibold', day.holiday && 'bg-roster-holiday-strong rounded px-1 text-white')}>{day.day}</span>
            {day.note && <span className="absolute -top-0.5 right-0.5 size-1.5 rounded-full bg-amber-500" aria-label={t('day_notes.title')} />}
            {day.plasmapheresis && (
                <span
                    className="absolute -top-0.5 left-0.5 rounded bg-[#155E75] px-0.5 text-[8px] leading-3 font-bold text-white"
                    aria-label={t('day_notes.plasmapheresis')}
                >
                    P
                </span>
            )}
        </div>
    );
    const tip = day.holiday || day.note || day.plasmapheresis;

    // admin: click the day to write a note
    if (edit) {
        return <DayNotePopover day={day}>{content}</DayNotePopover>;
    }
    if (!tip) return content;

    return (
        <Tooltip>
            <TooltipTrigger asChild>{content}</TooltipTrigger>
            <TooltipContent className="max-w-56">
                {day.holiday && <div>{day.holiday}</div>}
                {day.plasmapheresis && <div>{t('day_notes.plasmapheresis')}</div>}
                {day.note && <div className="font-medium">{day.note}</div>}
            </TooltipContent>
        </Tooltip>
    );
}

/** Note for one day ("Techniker Saal 2"): click the day header to add, change or remove it. */
function DayNotePopover({ day, children }: { day: RosterDay; children: React.ReactNode }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [text, setText] = useState(day.note ?? '');
    const [busy, setBusy] = useState(false);
    const save = (value: string) =>
        router.put(
            route('day-notes.update'),
            { date: day.date, text: value },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => setOpen(false),
            },
        );

    return (
        <Popover
            open={open}
            onOpenChange={(o) => {
                setOpen(o);
                if (o) setText(day.note ?? '');
            }}
        >
            <Tooltip>
                <TooltipTrigger asChild>
                    <PopoverTrigger asChild>
                        <button type="button" className="hover:bg-muted w-full rounded" aria-label={t('day_notes.edit')}>
                            {children}
                        </button>
                    </PopoverTrigger>
                </TooltipTrigger>
                {(day.holiday || day.note || day.plasmapheresis) && (
                    <TooltipContent className="max-w-56">
                        {day.holiday && <div>{day.holiday}</div>}
                        {day.plasmapheresis && <div>{t('day_notes.plasmapheresis')}</div>}
                        {day.note && <div className="font-medium">{day.note}</div>}
                    </TooltipContent>
                )}
            </Tooltip>
            <PopoverContent className="w-72" align="start">
                <form
                    className="grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        save(text);
                    }}
                >
                    <div className="text-sm font-medium">
                        {t('day_notes.edit')} · {t(`weekday.${WEEKDAY_KEYS[day.weekday - 1]}`)} {day.day}.
                        {day.holiday && <span className="text-muted-foreground font-normal"> · {day.holiday}</span>}
                    </div>
                    <Input
                        autoFocus
                        value={text}
                        maxLength={300}
                        onChange={(e) => setText(e.target.value)}
                        placeholder={t('day_notes.placeholder')}
                    />
                    <label className="flex cursor-pointer items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={day.plasmapheresis}
                            disabled={busy}
                            onChange={(e) =>
                                router.put(
                                    route('day-flags.plasmapheresis'),
                                    { date: day.date, plasmapheresis: e.target.checked },
                                    { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                                )
                            }
                        />
                        {t('day_notes.plasmapheresis')}
                    </label>
                    <div className="flex justify-between gap-2">
                        {day.note ? (
                            <Button type="button" variant="ghost" size="sm" className="text-destructive" disabled={busy} onClick={() => save('')}>
                                {t('day_notes.remove')}
                            </Button>
                        ) : (
                            <span />
                        )}
                        <Button type="submit" size="sm" disabled={busy || text.trim() === (day.note ?? '')}>
                            {t('day_notes.save')}
                        </Button>
                    </div>
                </form>
            </PopoverContent>
        </Popover>
    );
}

function EmployeeRow({
    employee,
    days,
    codeById,
    metrics,
}: {
    employee: RosterEmployee;
    days: RosterDay[];
    codeById: Map<number, RosterCode>;
    metrics: readonly (typeof METRICS)[number][];
}) {
    const { t, formatNumber } = useTranslation();
    const signed = (v: number) => `${v > 0 ? '+' : ''}${formatNumber(v, 2)}`;

    const metricValues: Record<(typeof METRICS)[number], React.ReactNode> =
        metrics.length === 0
            ? ({} as Record<(typeof METRICS)[number], React.ReactNode>)
            : {
                  actual: (
                      <span
                          className="cursor-help underline decoration-dotted underline-offset-2"
                          title={t('balance.actual_formula', { days: employee.actual_days ?? 0, total: formatNumber(employee.actual ?? 0, 2) })}
                      >
                          {formatNumber(employee.actual ?? 0, 2)}
                      </span>
                  ),
                  target: (
                      <span
                          className="cursor-help underline decoration-dotted underline-offset-2"
                          title={t('balance.target_formula', {
                              days: employee.target_days ?? 0,
                              hours: formatNumber(employee.daily_hours ?? 0, 2),
                              total: formatNumber(employee.target ?? 0, 2),
                          })}
                      >
                          {formatNumber(employee.target ?? 0, 2)}
                      </span>
                  ),
                  balance_prev: signed(employee.balance_prev ?? 0),
                  paid: <PaidCell employee={employee} />,
                  balance_new: (
                      <span
                          title={t('balance.new_formula', {
                              prev: signed(employee.balance_prev ?? 0),
                              actual: formatNumber(employee.actual ?? 0, 2),
                              target: formatNumber(employee.target ?? 0, 2),
                              paid: formatNumber(employee.paid ?? 0, 2),
                              total: signed(employee.balance_new ?? 0),
                          })}
                          className={cn(
                              'cursor-help font-semibold',
                              (employee.balance_new ?? 0) > 0 && 'text-balance-positive',
                              (employee.balance_new ?? 0) < 0 && 'text-balance-negative',
                          )}
                      >
                          {signed(employee.balance_new ?? 0)}
                      </span>
                  ),
                  vacation_left: `${formatNumber(employee.vacation_left ?? 0)} ${t('roster.days_short')}`,
              };

    return (
        <tr className="group">
            <th className="bg-background group-hover:bg-muted sticky left-0 z-10 border-r border-b px-3 py-1.5 text-left font-normal">
                <div className="flex items-center gap-1 truncate font-medium">
                    {employee.name}
                    {employee.is_core && <Star className="size-3 shrink-0 fill-amber-400 text-amber-400" aria-label={t('employees.core')} />}
                </div>
                <div className="text-muted-foreground flex items-center gap-1.5 text-[11px]">
                    <span
                        className={cn(
                            'rounded px-1 font-medium',
                            employee.role === 'trainee'
                                ? 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300'
                                : 'bg-primary/10 text-primary',
                        )}
                    >
                        {t(`employee.${employee.role}`)}
                    </span>
                    {employee.employment_pct}%{employee.target != null && ` · ${formatNumber(employee.target, 2)} h`}
                </div>
            </th>
            {days.map((day, i) => (
                <td key={day.date} className={cn('group-hover:bg-muted/60 border-b p-0.5 text-center', dayTone(day))}>
                    <Cell
                        dayIndex={i}
                        cell={employee.entries[i]}
                        code={employee.entries[i] ? codeById.get(employee.entries[i]!.code_id) : undefined}
                        employee={employee}
                        day={day}
                    />
                </td>
            ))}
            {metrics.map((m, i) => (
                <td
                    key={m}
                    className={cn('bg-background group-hover:bg-muted sticky z-10 border-b px-1.5 text-right tabular-nums', i === 0 && 'border-l')}
                    style={{ right: metricRight(i) }}
                >
                    {metricValues[m]}
                </td>
            ))}
        </tr>
    );
}

interface CellProps {
    dayIndex: number;
    cell: RosterCell | null;
    code?: RosterCode;
    employee: RosterEmployee;
    day: RosterDay;
}

function Cell(props: CellProps) {
    const edit = useContext(EditContext);
    if (!edit) return <CellDisplay {...props} />;

    const { employee, dayIndex, day, cell } = props;
    const isOpen = edit.open?.employeeId === employee.id && edit.open.dayIndex === dayIndex;

    if (edit.mobile) {
        return (
            <button
                type="button"
                onClick={() => edit.setOpen({ employeeId: employee.id, dayIndex })}
                className={cn('inline-flex rounded outline-none', isOpen && 'ring-foreground ring-2')}
                aria-label={`${employee.name} ${day.date}`}
            >
                <CellDisplay {...props} />
            </button>
        );
    }

    return (
        <Popover open={isOpen} onOpenChange={(o) => edit.setOpen(o ? { employeeId: employee.id, dayIndex } : null)}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    className={cn(
                        'focus-visible:ring-ring inline-flex rounded outline-none focus-visible:ring-2',
                        isOpen && 'ring-foreground ring-2',
                    )}
                    aria-label={`${employee.name} ${day.date}`}
                >
                    <CellDisplay {...props} />
                </button>
            </PopoverTrigger>
            {isOpen && (
                <PopoverContent
                    className="max-h-(--radix-popover-content-available-height) w-80 overflow-y-auto"
                    side="bottom"
                    align="center"
                    collisionPadding={12}
                >
                    <CellEditor
                        rosterId={edit.rosterId}
                        employee={employee}
                        day={day}
                        dayIndex={dayIndex}
                        cell={cell}
                        codes={edit.codes}
                        locations={edit.locations}
                        employees={edit.employees}
                        onDone={() => edit.setOpen(null)}
                    />
                </PopoverContent>
            )}
        </Popover>
    );
}

function CellDisplay({ cell, code, employee, day }: CellProps) {
    const { t } = useTranslation();
    const shiftColor = useShiftColor();

    if (!cell || !code) return <span className="text-muted-foreground inline-flex h-6 w-9 items-center justify-center">·</span>;

    const hasInfo = cell.changed || cell.note || cell.extra_hours !== 0 || cell.swapped_with;
    const isEge = cell.location === 'EGE';

    const chip = (
        <span
            className={cn(
                'relative inline-flex h-6 w-9 items-center justify-center rounded text-[11px] font-semibold',
                isEge && 'ring-2 ring-sky-400 ring-offset-1 ring-offset-white dark:ring-offset-neutral-900',
            )}
            style={shiftColor(code, day.weekday)}
        >
            {code.code}
            {cell.lead && (
                <span
                    className="lead-badge absolute -top-1.5 -left-1.5 size-3.5 text-[9px]"
                    aria-label={t('roster.tip.lead')}
                >
                    L
                </span>
            )}
            {cell.locked && <Lock className="absolute -bottom-1 -left-1 size-2.5 rounded-full bg-white p-px text-amber-600" />}
            {hasInfo && (
                <span
                    className={cn(
                        'absolute -top-1 -right-1 size-2 rounded-full border border-white',
                        cell.changed ? 'bg-roster-changed' : 'bg-slate-500',
                    )}
                />
            )}
        </span>
    );

    return (
        <Tooltip>
            <TooltipTrigger asChild>{chip}</TooltipTrigger>
            <TooltipContent className="max-w-64 text-left">
                <div className="font-semibold">
                    {employee.name} · {t(`weekday.${WEEKDAY_KEYS[day.weekday - 1]}`)} {day.day}.
                </div>
                <div>
                    {code.code} – {code.label}
                    {isEge && ' · EG'}
                </div>
                {cell.lead && <div className="font-medium">● {cell.lead_manual ? t('roster.tip.lead_manual') : t('roster.tip.lead')}</div>}
                {cell.swapped_with && <div>{t('roster.tip.swapped', { name: cell.swapped_with })}</div>}
                {cell.extra_hours !== 0 && (
                    <div>
                        {t('roster.tip.extra', { hours: formatHM(cell.extra_hours) })}
                        {cell.extra_reason && ` – ${cell.extra_reason}`}
                    </div>
                )}
                {cell.note && <div className="italic">“{cell.note}”</div>}
                {cell.changed && <div className="mt-1 font-medium">{t('roster.tip.changed')}</div>}
            </TooltipContent>
        </Tooltip>
    );
}

function CoverageCell({ coverage, day }: { coverage: DayCoverage; day: RosterDay }) {
    const { t } = useTranslation();
    const standIn = useContext(StandInContext);
    if (!coverage || (coverage.early.need === 0 && coverage.late.need === 0)) {
        return <span className="text-muted-foreground">—</span>;
    }

    const line = (group: 'early' | 'late', c: CoverageCount) => {
        // admin: an understaffed line opens "Einspringer finden" for the floor that is short
        const short = coverage.locations.find((l) => l[group].have < l[group].need);
        const open = standIn && c.have < c.need && short;
        const className = cn(
            'rounded px-0.5 tabular-nums',
            c.have < c.need && 'bg-roster-understaffed/20 font-semibold text-amber-800 dark:text-amber-300',
            open && 'hover:bg-roster-understaffed/40 cursor-pointer underline decoration-dotted',
        );
        const text = `${t(`roster.short.${group}`)} ${c.have}/${c.need}`;
        return open ? (
            <button
                type="button"
                className={cn(className, 'text-left')}
                aria-label={`${t('standin.button')} – ${text}`}
                onClick={() => standIn({ date: day.date, group, location: short.location, have: short[group].have, need: short[group].need })}
            >
                {text}
            </button>
        ) : (
            <div className={className}>{text}</div>
        );
    };

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <div className="flex flex-col gap-0.5 text-[10px] leading-tight">
                    {line('early', coverage.early)}
                    {line('late', coverage.late)}
                </div>
            </TooltipTrigger>
            <TooltipContent className="text-left">
                <div className="mb-1 font-semibold">
                    {t(`weekday.${WEEKDAY_KEYS[day.weekday - 1]}`)} {day.day}.
                </div>
                {coverage.locations.map((l) => (
                    <div key={l.location} className="tabular-nums">
                        {t(`location.${l.location}`)}: {t('shift_group.early')} {l.early.have}/{l.early.need} · {t('shift_group.late')} {l.late.have}/
                        {l.late.need}
                    </div>
                ))}
            </TooltipContent>
        </Tooltip>
    );
}

/** "davon bezahlt": overtime paid out this month – editable by the admin. */
function PaidCell({ employee }: { employee: RosterEmployee }) {
    const edit = useContext(EditContext);
    const { t, formatNumber } = useTranslation();
    const [open, setOpen] = useState(false);
    const [hours, setHours] = useState('');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const paid = employee.paid ?? 0;
    const label = paid > 0 ? formatNumber(paid, 2) : '–';

    if (!edit) return <span title={employee.paid_note ?? undefined}>{label}</span>;

    const openEditor = (o: boolean) => {
        if (o) {
            setHours(paid > 0 ? String(paid).replace('.', ',') : '');
            setNote(employee.paid_note ?? '');
        }
        setOpen(o);
    };

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            route('roster.payout', edit.rosterId),
            { employee_id: employee.id, hours: Number(hours.replace(',', '.')) || 0, note: note || null },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setOpen(false) },
        );
    };

    return (
        <Popover open={open} onOpenChange={openEditor}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    className="hover:bg-muted w-full rounded px-1 text-right tabular-nums underline-offset-2 hover:underline"
                    title={employee.paid_note ?? t('roster.paid.edit')}
                >
                    {label}
                </button>
            </PopoverTrigger>
            <PopoverContent className="w-64" align="end">
                <form onSubmit={save} className="grid gap-2 text-sm">
                    <div className="font-semibold">{employee.name}</div>
                    <p className="text-muted-foreground text-xs">{t('roster.paid.hint', { balance: formatNumber(employee.balance_prev ?? 0, 2) })}</p>
                    <label className="grid gap-1 text-xs">
                        {t('roster.paid.hours')}
                        <Input
                            inputMode="decimal"
                            value={hours}
                            onChange={(e) => setHours(e.target.value)}
                            placeholder="0"
                            autoFocus
                            className="h-8"
                        />
                    </label>
                    <label className="grid gap-1 text-xs">
                        {t('roster.paid.note')}
                        <Input value={note} onChange={(e) => setNote(e.target.value)} className="h-8" />
                    </label>
                    <div className="flex justify-end gap-2">
                        <Button type="button" size="sm" variant="outline" onClick={() => setOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" size="sm" disabled={busy}>
                            {t('common.save')}
                        </Button>
                    </div>
                </form>
            </PopoverContent>
        </Popover>
    );
}

/** Phones: the cell editor as a centred dialog with the full screen height available. */
function MobileCellDialog({
    open,
    days,
    employees,
}: {
    open: { employeeId: number; dayIndex: number };
    days: RosterDay[];
    employees: RosterEmployee[];
}) {
    const edit = useContext(EditContext)!;
    const employee = employees.find((e) => e.id === open.employeeId);
    const day = days[open.dayIndex];
    if (!employee || !day) return null;

    return (
        <Dialog open onOpenChange={(o) => !o && edit.setOpen(null)}>
            <DialogContent className="p-4">
                <DialogTitle className="sr-only">
                    {employee.name} · {day.date}
                </DialogTitle>
                <CellEditor
                    rosterId={edit.rosterId}
                    employee={employee}
                    day={day}
                    dayIndex={open.dayIndex}
                    cell={employee.entries[open.dayIndex]}
                    codes={edit.codes}
                    locations={edit.locations}
                    employees={edit.employees}
                    onDone={() => edit.setOpen(null)}
                />
            </DialogContent>
        </Dialog>
    );
}
