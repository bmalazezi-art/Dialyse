import { NativeSelect } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/lib/i18n';
import { useShiftColor } from '@/lib/shift-colors';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { Check, LoaderCircle, Star, Thermometer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { type RosterCode, type RosterDay, type RosterEmployee } from './types';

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

/**
 * "Krankmeldung": pick the person and the day → their shift is set to K (or another absence code),
 * and – if they had a shift – the app suggests who can take over. Schichtleitung moves automatically.
 */
export function SickCallDialog({
    open,
    onClose,
    rosterId,
    days,
    employees,
    codes,
}: {
    open: boolean;
    onClose: () => void;
    rosterId: number;
    days: RosterDay[];
    employees: RosterEmployee[];
    codes: RosterCode[];
}) {
    const { t, formatNumber, locale } = useTranslation();
    const shiftColor = useShiftColor();
    const today = new Date();
    const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const defaultDate = days.find((d) => d.date === iso(today))?.date ?? days[0]?.date ?? '';

    const [employeeId, setEmployeeId] = useState('');
    const [date, setDate] = useState(defaultDate);
    const absenceCodes = codes.filter((c) => c.group === 'absence' || c.group === 'training');
    const [absenceId, setAbsenceId] = useState<number>(absenceCodes.find((c) => c.code === 'K')?.id ?? absenceCodes[0]?.id ?? 0);
    const [candidates, setCandidates] = useState<Candidate[] | null>(null);
    const [needsCore, setNeedsCore] = useState(false);
    const [pick, setPick] = useState<number | null>(null);
    const [loading, setLoading] = useState(false);
    const [busy, setBusy] = useState(false);

    const dayIndex = days.findIndex((d) => d.date === date);
    const employee = employees.find((e) => e.id === Number(employeeId));
    const cell = employee && dayIndex >= 0 ? employee.entries[dayIndex] : null;
    const code = cell ? codes.find((c) => c.id === cell.code_id) : undefined;
    const isShift = code?.group === 'early' || code?.group === 'late';

    // load who could take over this shift
    useEffect(() => {
        setCandidates(null);
        setPick(null);
        if (!open || !employee || !isShift) return;
        const controller = new AbortController();
        setLoading(true);
        fetch(route('roster.replacements', { roster: rosterId, employee_id: employee.id, date }), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: controller.signal,
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(r.status)))
            .then((data) => {
                setCandidates(data.candidates as Candidate[]);
                setNeedsCore(Boolean(data.shift?.needs_core));
            })
            .catch(() => setCandidates([]))
            .finally(() => setLoading(false));
        return () => controller.abort();
    }, [open, employee?.id, date, isShift, rosterId]); // eslint-disable-line react-hooks/exhaustive-deps

    const reset = () => {
        setEmployeeId('');
        setDate(defaultDate);
        setCandidates(null);
        setPick(null);
    };
    const close = () => {
        reset();
        onClose();
    };

    const submit = () => {
        if (!employee) return;
        const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: close };
        if (pick) {
            router.post(
                route('roster.replace', rosterId),
                { employee_id: employee.id, replacement_id: pick, date, absence_code_id: absenceId },
                options,
            );
        } else {
            router.put(route('roster.cell', rosterId), { employee_id: employee.id, date, shift_code_id: absenceId }, options);
        }
    };

    const dayLabel = (d: string) =>
        new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(`${d}T00:00:00`));

    return (
        <Dialog open={open} onOpenChange={(o) => !o && !busy && close()}>
            <DialogContent className="flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-lg sm:p-0">
                <DialogHeader className="border-b px-5 py-4 text-left">
                    <DialogTitle className="flex items-center gap-2">
                        <Thermometer className="size-5 text-red-500" /> {t('sick.title')}
                    </DialogTitle>
                    <DialogDescription>{t('sick.intro')}</DialogDescription>
                </DialogHeader>

                <div className="grid min-h-0 flex-1 content-start gap-4 overflow-y-auto px-5 py-4">
                    <div className="grid gap-2 sm:grid-cols-[1fr_10rem]">
                        <label className="grid gap-1 text-xs">
                            <span className="text-muted-foreground">{t('sick.person')}</span>
                            <NativeSelect value={employeeId} onChange={(e) => setEmployeeId(e.target.value)}>
                                <option value="">{t('sick.person')} …</option>
                                {employees.map((e) => (
                                    <option key={e.id} value={e.id}>
                                        {e.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                        <label className="grid gap-1 text-xs">
                            <span className="text-muted-foreground">{t('sick.day')}</span>
                            <Input
                                type="date"
                                value={date}
                                min={days[0]?.date}
                                max={days[days.length - 1]?.date}
                                onChange={(e) => setDate(e.target.value)}
                            />
                        </label>
                    </div>

                    {employee && dayIndex >= 0 && (
                        <div className="bg-muted/40 rounded-md border px-3 py-2 text-sm">
                            {t('sick.current', { name: employee.name, day: dayLabel(date) })}{' '}
                            {code ? (
                                <span className="inline-flex items-center gap-1 font-medium">
                                    <span className="rounded px-1.5 text-xs" style={shiftColor(code, days[dayIndex].weekday)}>
                                        {code.code}
                                    </span>
                                    {code.label}
                                    {cell?.lead && ` · ● ${t('roster.tip.lead')}`}
                                </span>
                            ) : (
                                <span className="text-muted-foreground">–</span>
                            )}
                        </div>
                    )}

                    {employee && (
                        <label className="grid gap-1 text-xs">
                            <span className="text-muted-foreground">{t('replace.absence_code')}</span>
                            <NativeSelect value={absenceId} onChange={(e) => setAbsenceId(Number(e.target.value))}>
                                {absenceCodes.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.code} – {c.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                    )}

                    {employee && isShift && (
                        <div className="grid gap-2">
                            <div className="text-sm font-medium">{t('replace.title')}</div>
                            {needsCore && <p className="text-xs text-amber-700 dark:text-amber-400">{t('replace.needs_core')}</p>}
                            {loading && <LoaderCircle className="text-muted-foreground size-5 animate-spin" />}
                            {candidates && (
                                <ul className="grid max-h-64 gap-1 overflow-y-auto">
                                    <li>
                                        <Option on={pick === null} onClick={() => setPick(null)}>
                                            <span className="font-medium">{t('sick.no_replacement')}</span>
                                            <span className="text-muted-foreground block text-xs">{t('sick.no_replacement_hint')}</span>
                                        </Option>
                                    </li>
                                    {candidates.map((c) => (
                                        <li key={c.employee_id}>
                                            <Option on={pick === c.employee_id} onClick={() => setPick(c.employee_id)}>
                                                <span className="flex items-center gap-1 font-medium">
                                                    {c.name}
                                                    {c.is_core && <Star className="size-3 fill-amber-400 text-amber-400" />}
                                                    {c.role === 'trainee' && (
                                                        <span className="text-muted-foreground text-xs">({t('employee.trainee')})</span>
                                                    )}
                                                </span>
                                                <span className="text-muted-foreground block text-xs">
                                                    {t('replace.balance', { hours: `${c.balance > 0 ? '+' : ''}${formatNumber(c.balance, 2)}` })} ·{' '}
                                                    {t('replace.week', { week: c.week, cap: c.week_cap })}
                                                </span>
                                                {c.warnings.map((w) => (
                                                    <span key={w} className="block text-xs text-amber-700 dark:text-amber-400">
                                                        {t(`replace.warn.${w}`)}
                                                    </span>
                                                ))}
                                            </Option>
                                        </li>
                                    ))}
                                    {candidates.length === 0 && <li className="text-muted-foreground text-xs">{t('replace.none')}</li>}
                                </ul>
                            )}
                        </div>
                    )}
                </div>

                <footer className="bg-muted/30 flex justify-end gap-2 border-t px-5 py-3">
                    <Button variant="outline" onClick={close} disabled={busy}>
                        {t('common.cancel')}
                    </Button>
                    <Button onClick={submit} disabled={busy || !employee || dayIndex < 0 || !absenceId}>
                        {busy && <LoaderCircle className="animate-spin" />}
                        {pick ? t('sick.save_with', { name: candidates?.find((c) => c.employee_id === pick)?.name ?? '' }) : t('sick.save')}
                    </Button>
                </footer>
            </DialogContent>
        </Dialog>
    );
}

function Option({ on, onClick, children }: { on: boolean; onClick: () => void; children: React.ReactNode }) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={on}
            onClick={onClick}
            className={cn(
                'flex w-full items-start gap-2 rounded-md border px-3 py-2 text-left text-sm',
                on ? 'border-primary bg-primary/5' : 'hover:bg-muted',
            )}
        >
            <span
                className={cn(
                    'mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full border',
                    on ? 'bg-primary border-primary text-primary-foreground' : 'bg-background',
                )}
            >
                {on && <Check className="size-3" />}
            </span>
            <span className="min-w-0 flex-1">{children}</span>
        </button>
    );
}
