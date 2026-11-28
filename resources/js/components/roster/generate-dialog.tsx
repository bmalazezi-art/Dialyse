import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { CalendarCheck, CalendarOff, Check, CheckCircle2, ChevronDown, Loader2, Palmtree, Plus, Sparkles, X } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';
import { type HourPlan, HourPlansSection, PeoplePicker, type PickerPerson } from './hour-plans';
import { TextWishes } from './text-wishes';

type Mode = 'replace' | 'fill_empty';
const RULES = [
    'fixed',
    'coverage',
    'ege',
    'pd',
    'core',
    'lead',
    'trainees',
    'free_weekdays',
    'office_weekdays',
    'work_with',
    'slk',
    'rest',
    'weeks',
    'saturdays',
    'fair',
] as const;

export interface OpenWish {
    id: number;
    type: 'wish_off' | 'wish_work' | 'vacation';
    employee: string;
    start_date: string;
    end_date: string;
    code: string | null;
    option: 'early' | 'late' | 'ege_early' | 'ege_late' | null;
    message: string | null;
}

const WISH_ICON = { wish_off: CalendarOff, wish_work: CalendarCheck, vacation: Palmtree };

export function GenerateDialog({
    rosterId,
    open,
    onClose,
    monthLabel,
    wishes,
    month,
    employees,
    hourPlans,
    hourPreselect = [],
    minRestHours = 0,
}: {
    rosterId: number;
    open: boolean;
    onClose: () => void;
    monthLabel: string;
    wishes: OpenWish[];
    month: string;
    employees: PickerPerson[];
    hourPlans: HourPlan[];
    /** people pre-ticked in "Stunden abbauen" (opened from the hours warning) */
    hourPreselect?: number[];
    /** 0 = the rest rule is off and not listed */
    minRestHours?: number;
}) {
    const { t, locale } = useTranslation();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [mode, setMode] = useState<Mode>('replace');
    const [busy, setBusy] = useState(false);
    const [rulesOpen, setRulesOpen] = useState(false);
    // every open wish is pre-selected: the secretary unticks the ones she does not want
    const [approve, setApprove] = useState<Set<number>>(() => new Set(wishes.map((w) => w.id)));

    const fmt = (iso: string) =>
        new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(`${iso}T00:00:00`));
    const toggle = (id: number) =>
        setApprove((s) => {
            const next = new Set(s);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });
    // wishes added while the dialog is open are ticked automatically
    const seen = useRef(new Set(wishes.map((w) => w.id)));
    useEffect(() => {
        const fresh = wishes.filter((w) => !seen.current.has(w.id));
        fresh.forEach((w) => seen.current.add(w.id));
        if (fresh.length > 0) setApprove((s) => new Set([...s, ...fresh.map((w) => w.id)]));
    }, [wishes]);
    const remove = (id: number) => router.delete(route('roster.wishes.destroy', [rosterId, id]), { preserveScroll: true, preserveState: true });

    // only count wishes that still exist (a removed wish may still be in the set)
    const approveCount = wishes.filter((w) => approve.has(w.id)).length;
    const allOn = wishes.length > 0 && approveCount === wishes.length;

    const generate = () =>
        router.post(
            route('roster.generate', rosterId),
            { mode, approve: [...approve] },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: onClose,
            },
        );

    return (
        <Dialog open={open} onOpenChange={(o) => !o && !busy && onClose()}>
            <DialogContent className="flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-xl sm:p-0">
                <DialogHeader className="border-b px-5 py-4 text-left sm:px-6 sm:text-left">
                    <DialogTitle>{t('generate.title', { month: monthLabel })}</DialogTitle>
                    <DialogDescription>{t('generate.intro')}</DialogDescription>
                </DialogHeader>

                <div className="grid min-h-0 flex-1 content-start gap-5 overflow-y-auto px-5 py-4 sm:px-6">
                    {/* 1. Wishes */}
                    <section className="grid gap-2">
                        <div className="flex items-center justify-between gap-3">
                            <h3 className="text-sm font-semibold">
                                1. {t('generate.wishes.title')} <span className="text-muted-foreground font-normal">({wishes.length})</span>
                            </h3>
                            {wishes.length > 0 && (
                                <button
                                    type="button"
                                    className="text-primary text-xs font-medium hover:underline"
                                    onClick={() => setApprove(allOn ? new Set() : new Set(wishes.map((w) => w.id)))}
                                >
                                    {allOn ? t('generate.wishes.none') : t('generate.wishes.all')}
                                </button>
                            )}
                        </div>
                        <AddWish rosterId={rosterId} month={month} employees={employees} />
                        <TextWishes rosterId={rosterId} />
                        {wishes.length === 0 ? (
                            <p className="text-muted-foreground bg-muted/40 rounded-lg border border-dashed p-3 text-sm">
                                {t('generate.wishes.empty')}
                            </p>
                        ) : (
                            <>
                                <p className="text-muted-foreground text-xs">{t('generate.wishes.hint')}</p>
                                <ul className="divide-y rounded-lg border">
                                    {wishes.map((w) => {
                                        const Icon = WISH_ICON[w.type];
                                        const on = approve.has(w.id);
                                        return (
                                            <li key={w.id} className="flex items-center">
                                                <button
                                                    type="button"
                                                    role="checkbox"
                                                    aria-checked={on}
                                                    onClick={() => toggle(w.id)}
                                                    className={cn(
                                                        'flex w-full items-center gap-3 px-3 py-2 text-left text-sm transition-colors',
                                                        !on && 'opacity-60',
                                                    )}
                                                >
                                                    <span
                                                        className={cn(
                                                            'flex size-5 shrink-0 items-center justify-center rounded border',
                                                            on ? 'bg-primary border-primary text-primary-foreground' : 'bg-background',
                                                        )}
                                                    >
                                                        {on && <Check className="size-3.5" />}
                                                    </span>
                                                    <Icon className="text-muted-foreground size-4 shrink-0" />
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate font-medium">{w.employee}</span>
                                                        <span className="text-muted-foreground block truncate text-xs">
                                                            {t(`request.type.${w.type}`)}
                                                            {w.option ? ` · ${t(`generate.wishes.option.${w.option}`)}` : w.code && ` · ${w.code}`}
                                                            {w.message && ` · „${w.message}“`}
                                                        </span>
                                                    </span>
                                                    <span className="text-muted-foreground shrink-0 text-xs tabular-nums">
                                                        {fmt(w.start_date)}
                                                        {w.end_date !== w.start_date && ` – ${fmt(w.end_date)}`}
                                                    </span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => remove(w.id)}
                                                    className="text-muted-foreground hover:text-destructive mr-2 shrink-0 rounded p-1"
                                                    aria-label={t('generate.wishes.remove')}
                                                    title={t('generate.wishes.remove')}
                                                >
                                                    <X className="size-4" />
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </>
                        )}
                    </section>

                    {/* 2. Reduce hours */}
                    <section className="grid gap-2">
                        <h3 className="text-sm font-semibold">
                            2. {t('hour_plans.title')} <span className="text-muted-foreground font-normal">({hourPlans.length})</span>
                        </h3>
                        <p className="text-muted-foreground text-xs">{t('hour_plans.hint')}</p>
                        <HourPlansSection rosterId={rosterId} plans={hourPlans} people={employees} preselect={hourPreselect} />
                    </section>

                    {/* 3. Mode */}
                    <section className="grid gap-2">
                        <h3 className="text-sm font-semibold">3. {t('generate.mode_title')}</h3>
                        <div className="grid gap-2 sm:grid-cols-2" role="radiogroup">
                            {(['replace', 'fill_empty'] as const).map((m) => (
                                <button
                                    key={m}
                                    type="button"
                                    role="radio"
                                    aria-checked={mode === m}
                                    onClick={() => setMode(m)}
                                    className={cn(
                                        'rounded-lg border px-3 py-2 text-left text-sm',
                                        mode === m ? 'border-primary bg-primary/5 ring-primary/20 ring-2' : 'hover:bg-muted',
                                    )}
                                >
                                    <span className="font-medium">{t(`generate.mode.${m}`)}</span>
                                    <span className="text-muted-foreground block text-xs">{t(`generate.mode_hint.${m}`)}</span>
                                </button>
                            ))}
                        </div>
                    </section>

                    {/* Rules (collapsed) */}
                    <section>
                        <button
                            type="button"
                            onClick={() => setRulesOpen((v) => !v)}
                            aria-expanded={rulesOpen}
                            className="text-muted-foreground hover:text-foreground flex items-center gap-1 text-xs font-medium"
                        >
                            <ChevronDown className={cn('size-3.5 transition-transform', rulesOpen && 'rotate-180')} />
                            {t('generate.rules_title')}
                        </button>
                        {rulesOpen && (
                            <ul className="mt-2 grid gap-1.5 text-sm">
                                {RULES.filter((rule) => rule !== 'rest' || minRestHours > 0).map((rule) => (
                                    <li key={rule} className="flex gap-2">
                                        <CheckCircle2 className="text-primary mt-0.5 size-4 shrink-0" />
                                        {t(`generate.rule.${rule}`, { hours: minRestHours })}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                    <InputError message={errors.generate ?? errors.mode} />
                </div>

                <footer className="bg-muted/30 flex items-center justify-between gap-3 border-t px-5 py-3 sm:px-6">
                    <span className="text-muted-foreground text-xs">
                        {approveCount > 0 && t('generate.wishes.will_approve', { count: approveCount })}
                    </span>
                    <div className="flex shrink-0 gap-2">
                        <Button variant="outline" onClick={onClose} disabled={busy}>
                            {t('common.cancel')}
                        </Button>
                        <Button onClick={generate} disabled={busy}>
                            {busy ? <Loader2 className="animate-spin" /> : <Sparkles />} {t('generate.run')}
                        </Button>
                    </div>
                </footer>
            </DialogContent>
        </Dialog>
    );
}

const OPTIONS = ['early', 'late', 'ege_early', 'ege_late', 'slk', 'off', 'vacation', 'school', 'training', 'office'] as const;
/** options that cover a date range ("from – until") instead of a single day */
const RANGE_OPTIONS: readonly string[] = ['off', 'vacation'];

/**
 * Wishes and vacation from the paper list at the counter, entered by the admin
 * ("Bajram: early on the 20th", "Anna + Lukas: vacation 7–18"). Several people can be ticked at once.
 */
function AddWish({ rosterId, month, employees }: { rosterId: number; month: string; employees: PickerPerson[] }) {
    const { t } = useTranslation();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [option, setOption] = useState<(typeof OPTIONS)[number]>('early');
    const [start, setStart] = useState('');
    const [end, setEnd] = useState('');
    const [message, setMessage] = useState('');

    const first = `${month}-01`;
    const [y, m] = month.split('-').map(Number);
    const last = `${month}-${String(new Date(y, m, 0).getDate()).padStart(2, '0')}`;
    const isRange = RANGE_OPTIONS.includes(option);
    // a range may run into the next month (e.g. vacation 27.12.–07.01.), at most 31 days
    const rangeMax = (() => {
        if (!start) return undefined;
        const d = new Date(`${start}T00:00:00`);
        d.setDate(d.getDate() + 30);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    })();

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            route('roster.wishes.store', rosterId),
            { employee_ids: [...selected], option, start_date: start, end_date: isRange ? end || start : null, message },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                // keep the people: often several wishes of the same people follow
                onSuccess: () => {
                    setStart('');
                    setEnd('');
                    setMessage('');
                },
            },
        );
    };

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="text-primary hover:bg-primary/5 flex items-center justify-center gap-1.5 rounded-lg border border-dashed px-3 py-2 text-sm font-medium"
            >
                <Plus className="size-4" /> {t('generate.wishes.add')}
            </button>
        );
    }

    const error = errors.employee_ids ?? errors['employee_ids.0'] ?? errors.option ?? errors.start_date ?? errors.end_date;

    return (
        <form onSubmit={submit} className="bg-muted/30 grid gap-3 rounded-lg border p-3">
            <div className="flex items-center justify-between">
                <span className="text-sm font-medium">{t('generate.wishes.add')}</span>
                <span className="text-muted-foreground text-xs">{t('generate.wishes.add_hint')}</span>
            </div>

            {/* people (several can be ticked) */}
            <PeoplePicker people={employees} selected={selected} onChange={setSelected} />

            <div className="flex flex-wrap gap-1.5" role="radiogroup" aria-label={t('generate.wishes.what')}>
                {OPTIONS.map((o) => (
                    <button
                        key={o}
                        type="button"
                        role="radio"
                        aria-checked={option === o}
                        onClick={() => setOption(o)}
                        className={cn(
                            'flex items-center gap-1 rounded-md border px-2.5 py-1 text-xs font-medium',
                            option === o ? 'border-primary bg-primary text-primary-foreground' : 'bg-background hover:bg-muted',
                        )}
                    >
                        {o === 'vacation' && <Palmtree className="size-3.5" />}
                        {t(`generate.wishes.option.${o}`)}
                    </button>
                ))}
            </div>
            <div className="grid grid-cols-2 gap-2">
                <Input
                    type="date"
                    value={start}
                    min={first}
                    max={last}
                    onChange={(e) => setStart(e.target.value)}
                    required
                    aria-label={t('generate.wishes.from')}
                />
                {isRange ? (
                    <Input
                        type="date"
                        value={end}
                        min={start || first}
                        max={rangeMax}
                        onChange={(e) => setEnd(e.target.value)}
                        aria-label={t('generate.wishes.to')}
                        placeholder={t('generate.wishes.to')}
                    />
                ) : (
                    <Input value={message} onChange={(e) => setMessage(e.target.value)} placeholder={t('generate.wishes.note')} maxLength={200} />
                )}
            </div>
            {option === 'vacation' && <p className="text-muted-foreground text-xs">{t('generate.wishes.vacation_hint')}</p>}
            {error && <p className="text-sm text-red-600">{error}</p>}
            <div className="flex justify-end gap-2">
                <Button type="button" variant="ghost" size="sm" onClick={() => setOpen(false)}>
                    {t('common.cancel')}
                </Button>
                <Button type="submit" size="sm" disabled={busy || selected.size === 0 || !start}>
                    {busy ? <Loader2 className="animate-spin" /> : <Plus />}{' '}
                    {selected.size > 1 ? t('generate.wishes.save_many', { count: selected.size }) : t('generate.wishes.save')}
                </Button>
            </div>
        </form>
    );
}
