import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeftRight, LoaderCircle, Lock, Star, UserRoundSearch } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { type Problem, useDescribeProblem } from './checks-panel';
import { type RosterCell, type RosterCode, type RosterDay, type RosterEmployee, type RosterLocation } from './types';

const WEEKDAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
const GROUP_ORDER = ['early', 'late', 'off', 'absence', 'training'] as const;

interface Props {
    rosterId: number;
    employee: RosterEmployee;
    day: RosterDay;
    dayIndex: number;
    cell: RosterCell | null;
    codes: RosterCode[];
    locations: RosterLocation[];
    employees: RosterEmployee[];
    onDone: () => void;
}

/** Popover body for one roster cell: code, location, +/- hours, note, swap. */
export function CellEditor({ rosterId, employee, day, dayIndex, cell, codes, locations, employees, onDone }: Props) {
    const { t, formatNumber } = useTranslation();
    // EGE is chosen with its own codes (VEG / SEG); the server derives the location from the code.
    const ege = locations.find((l) => l.code === 'EGE');

    const { data, setData, put, processing, errors, transform } = useForm({
        employee_id: employee.id,
        date: day.date,
        shift_code_id: cell?.code_id ?? (null as number | null),
        location_id: cell?.location === 'EGE' ? (ege?.id ?? null) : (null as number | null), // kept for legacy V1+EGE cells
        extra_hours: cell?.extra_hours ? String(cell.extra_hours) : '',
        extra_reason: cell?.extra_reason ?? '',
        note: cell?.note ?? '',
    });

    transform((d) => ({
        ...d,
        location_id: null,
        extra_hours: d.extra_hours === '' ? 0 : Number(d.extra_hours.replace(',', '.')),
        extra_reason: d.extra_reason || null,
        note: d.note || null,
    }));

    // "Achtung": changes are first simulated on the server; new rule problems are shown before saving.
    const [pending, setPending] = useState<{ warnings: Problem[]; proceed: () => void } | null>(null);
    const [checking, setChecking] = useState(false);
    const guard = async (url: string, payload: Record<string, unknown>, proceed: () => void) => {
        setChecking(true);
        const warnings = await previewChange(url, payload);
        setChecking(false);
        if (warnings.length > 0) setPending({ warnings, proceed });
        else proceed();
    };

    const save = (e?: FormEvent) => {
        e?.preventDefault();
        const payload = {
            ...data,
            location_id: null,
            extra_hours: data.extra_hours === '' ? 0 : Number(data.extra_hours.replace(',', '.')),
            extra_reason: data.extra_reason || null,
            note: data.note || null,
        };
        guard(route('roster.cell.preview', rosterId), payload, () =>
            put(route('roster.cell', rosterId), { preserveScroll: true, preserveState: true, onSuccess: onDone }),
        );
    };

    const clear = () => {
        const payload = { employee_id: employee.id, date: day.date, shift_code_id: null };
        guard(route('roster.cell.preview', rosterId), payload, () =>
            router.put(route('roster.cell', rosterId), payload, { preserveScroll: true, preserveState: true, onSuccess: onDone }),
        );
    };

    // Swap: only with colleagues who have an entry that day.
    const [swapWith, setSwapWith] = useState('');
    const swapCandidates = employees.filter((e) => e.id !== employee.id && e.entries[dayIndex]);
    const codeById = new Map(codes.map((c) => [c.id, c]));
    const swap = () => {
        const payload = { date: day.date, employee_id: employee.id, swap_with_employee_id: Number(swapWith) };
        guard(route('roster.swap.preview', rosterId), payload, () =>
            router.post(route('roster.swap', rosterId), payload, { preserveScroll: true, preserveState: true, onSuccess: onDone }),
        );
    };

    if (pending) {
        return <ImpactWarning warnings={pending.warnings} onBack={() => setPending(null)} onProceed={pending.proceed} busy={processing} />;
    }

    return (
        <form onSubmit={save} className="grid gap-3 text-sm">
            <div>
                <div className="font-semibold">{employee.name}</div>
                <div className="text-muted-foreground text-xs">
                    {t(`weekday.${WEEKDAY_KEYS[day.weekday - 1]}`)} {day.day}. {day.holiday && `· ${day.holiday}`}
                </div>
                {cell?.locked && (
                    <div className="mt-1 flex items-center gap-1 text-xs text-amber-700 dark:text-amber-400">
                        <Lock className="size-3" /> {t('roster.edit.locked')}
                    </div>
                )}
            </div>

            {/* Codes */}
            <div className="grid gap-1.5">
                {GROUP_ORDER.map((group) => {
                    const groupCodes = codes.filter((c) => c.group === group);
                    if (groupCodes.length === 0) return null;
                    return (
                        <div key={group} className="flex items-center gap-1">
                            <span className="text-muted-foreground w-20 shrink-0 text-[11px]">{t(`shift_group.${group}`)}</span>
                            <div className="flex flex-wrap gap-1">
                                {groupCodes.map((c) => (
                                    <button
                                        key={c.id}
                                        type="button"
                                        title={c.label}
                                        aria-pressed={data.shift_code_id === c.id}
                                        onClick={() => setData('shift_code_id', c.id)}
                                        className={cn(
                                            'h-6 min-w-9 rounded px-1 text-[11px] font-semibold text-white transition',
                                            data.shift_code_id === c.id ? 'ring-foreground ring-2 ring-offset-1' : 'opacity-80 hover:opacity-100',
                                        )}
                                        style={{ background: c.color }}
                                    >
                                        {c.code}
                                    </button>
                                ))}
                            </div>
                        </div>
                    );
                })}
                <InputError message={errors.shift_code_id} />
            </div>

            <InputError message={errors.location_id} />

            {/* Extra hours */}
            <div className="grid grid-cols-[90px_1fr] gap-2">
                <div className="grid gap-1">
                    <Label htmlFor="extra_hours" className="text-xs">
                        {t('roster.edit.extra_hours')}
                    </Label>
                    <Input
                        id="extra_hours"
                        inputMode="decimal"
                        placeholder="+1,25"
                        value={data.extra_hours}
                        onChange={(e) => setData('extra_hours', e.target.value)}
                        className="h-8"
                    />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="extra_reason" className="text-xs">
                        {t('roster.edit.reason')}
                    </Label>
                    <Input
                        id="extra_reason"
                        value={data.extra_reason}
                        onChange={(e) => setData('extra_reason', e.target.value)}
                        placeholder={t('roster.edit.reason_placeholder')}
                        className="h-8"
                    />
                </div>
                <InputError message={errors.extra_hours ?? errors.extra_reason} className="col-span-2" />
            </div>

            {/* Note */}
            <div className="grid gap-1">
                <Label htmlFor="note" className="text-xs">
                    {t('roster.edit.note')}
                </Label>
                <textarea
                    id="note"
                    rows={2}
                    value={data.note}
                    onChange={(e) => setData('note', e.target.value)}
                    className="border-input bg-background focus-visible:ring-ring/50 rounded-md border px-2 py-1.5 text-sm outline-none focus-visible:ring-[3px]"
                />
                <InputError message={errors.note ?? errors.date} />
            </div>

            <div className="flex items-center justify-between gap-2">
                {cell ? (
                    <Button type="button" variant="ghost" size="sm" onClick={clear} disabled={processing}>
                        {t('roster.edit.clear')}
                    </Button>
                ) : (
                    <span />
                )}
                <div className="flex gap-2">
                    <Button type="button" variant="outline" size="sm" onClick={onDone}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" size="sm" disabled={processing || checking || data.shift_code_id === null}>
                        {checking && <LoaderCircle className="animate-spin" />}
                        {t('common.save')}
                    </Button>
                </div>
            </div>

            {/* Swap */}
            {cell && swapCandidates.length > 0 && (
                <div className="grid gap-1 border-t pt-3">
                    <Label htmlFor="swap_with" className="flex items-center gap-1 text-xs">
                        <ArrowLeftRight className="size-3" /> {t('roster.edit.swap_with')}
                    </Label>
                    <div className="flex gap-2">
                        <select
                            id="swap_with"
                            value={swapWith}
                            onChange={(e) => setSwapWith(e.target.value)}
                            className="border-input bg-background h-8 min-w-0 flex-1 rounded-md border px-2 text-sm"
                        >
                            <option value="">—</option>
                            {swapCandidates.map((e) => {
                                const other = e.entries[dayIndex]!;
                                const code = codeById.get(other.code_id);
                                return (
                                    <option key={e.id} value={e.id}>
                                        {e.name} ({code?.code}
                                        {other.location === 'EGE' ? ' · EGE' : ''})
                                    </option>
                                );
                            })}
                        </select>
                        <Button type="button" size="sm" variant="secondary" disabled={!swapWith} onClick={swap}>
                            {t('roster.edit.swap')}
                        </Button>
                    </div>
                    {cell.extra_hours !== 0 && (
                        <p className="text-muted-foreground text-[11px]">
                            {t('roster.edit.swap_keeps_hours', { hours: formatNumber(cell.extra_hours, 2) })}
                        </p>
                    )}
                </div>
            )}

            {/* Sick call / replacement */}
            {cell && ['early', 'late'].includes(codes.find((c) => c.id === cell.code_id)?.group ?? '') && (
                <ReplacementPanel rosterId={rosterId} employee={employee} day={day} codes={codes} onDone={onDone} guard={guard} />
            )}
        </form>
    );
}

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

/** "Ersatz finden": the person calls in sick → pick who takes over this exact shift. */
function ReplacementPanel({
    rosterId,
    employee,
    day,
    codes,
    onDone,
    guard,
}: {
    rosterId: number;
    employee: RosterEmployee;
    day: RosterDay;
    codes: RosterCode[];
    onDone: () => void;
    guard: (url: string, payload: Record<string, unknown>, proceed: () => void) => void;
}) {
    const { t, formatNumber } = useTranslation();
    const absenceCodes = codes.filter((c) => c.group === 'absence' || c.group === 'training');
    const [absenceCode, setAbsenceCode] = useState<number>(absenceCodes.find((c) => c.code === 'K')?.id ?? absenceCodes[0]?.id ?? 0);
    const [result, setResult] = useState<{ shift: { needs_core: boolean }; candidates: Candidate[] } | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const load = async () => {
        setLoading(true);
        setError(null);
        try {
            const response = await fetch(route('roster.replacements', { roster: rosterId, employee_id: employee.id, date: day.date }), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error(String(response.status));
            setResult(await response.json());
        } catch {
            setError(t('replace.load_error'));
        } finally {
            setLoading(false);
        }
    };

    const assign = (candidate: Candidate) => {
        const payload = { employee_id: employee.id, replacement_id: candidate.employee_id, date: day.date, absence_code_id: absenceCode };
        guard(route('roster.replace.preview', rosterId), payload, () =>
            router.post(route('roster.replace', rosterId), payload, { preserveScroll: true, preserveState: true, onSuccess: onDone }),
        );
    };

    return (
        <div className="grid gap-2 border-t pt-3">
            {!result ? (
                <Button type="button" variant="outline" size="sm" onClick={load} disabled={loading}>
                    {loading ? <LoaderCircle className="animate-spin" /> : <UserRoundSearch />} {t('replace.find')}
                </Button>
            ) : (
                <>
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-xs font-medium">{t('replace.title')}</span>
                        <select
                            aria-label={t('replace.absence_code')}
                            value={absenceCode}
                            onChange={(e) => setAbsenceCode(Number(e.target.value))}
                            className="border-input bg-background h-7 rounded-md border px-1.5 text-xs"
                        >
                            {absenceCodes.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.code} – {c.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    {result.shift.needs_core && <p className="text-xs text-amber-700 dark:text-amber-400">{t('replace.needs_core')}</p>}
                    <ul className="grid max-h-52 gap-1 overflow-y-auto">
                        {result.candidates.map((c) => (
                            <li key={c.employee_id} className="hover:bg-muted flex items-center gap-2 rounded-md border px-2 py-1.5 text-xs">
                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center gap-1 truncate font-medium">
                                        {c.name}
                                        {c.is_core && <Star className="size-3 shrink-0 fill-amber-400 text-amber-400" />}
                                    </div>
                                    <div className="text-muted-foreground">
                                        {t('replace.balance', { hours: `${c.balance > 0 ? '+' : ''}${formatNumber(c.balance, 2)}` })} ·{' '}
                                        {t('replace.week', { week: c.week, cap: c.week_cap })}
                                        {c.today && ` · ${c.today}`}
                                    </div>
                                    {c.warnings.map((w) => (
                                        <div key={w} className="text-amber-700 dark:text-amber-400">
                                            {t(`replace.warn.${w}`)}
                                        </div>
                                    ))}
                                </div>
                                <Button type="button" size="sm" className="h-7" onClick={() => assign(c)}>
                                    {t('replace.assign')}
                                </Button>
                            </li>
                        ))}
                        {result.candidates.length === 0 && <li className="text-muted-foreground text-xs">{t('replace.none')}</li>}
                    </ul>
                </>
            )}
            {error && <p className="text-xs text-red-600">{error}</p>}
        </div>
    );
}

/** Simulates a change on the server; returns the rule problems it would newly cause (empty on any error – the real save validates). */
async function previewChange(url: string, payload: Record<string, unknown>): Promise<Problem[]> {
    try {
        const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf },
            body: JSON.stringify(payload),
        });
        if (!response.ok) return [];
        return ((await response.json()).warnings as Problem[]) ?? [];
    } catch {
        return [];
    }
}

/** "Achtung" step: what would go wrong after this change; save anyway or go back. */
function ImpactWarning({ warnings, onBack, onProceed, busy }: { warnings: Problem[]; onBack: () => void; onProceed: () => void; busy: boolean }) {
    const { t } = useTranslation();
    const describe = useDescribeProblem();

    return (
        <div className="grid gap-3 text-sm" role="alert">
            <div className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                <div>
                    <div className="font-semibold">{t('impact.title')}</div>
                    <ul className="mt-1 list-disc space-y-0.5 pl-4">
                        {warnings.map((w, i) => (
                            <li key={i}>{describe(w)}</li>
                        ))}
                    </ul>
                    <p className="mt-2 text-xs">{t('impact.hint')}</p>
                </div>
            </div>
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" size="sm" onClick={onBack}>
                    {t('impact.back')}
                </Button>
                <Button type="button" size="sm" variant="destructive" onClick={onProceed} disabled={busy}>
                    {t('impact.proceed')}
                </Button>
            </div>
        </div>
    );
}
