import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { Check, Clock, Loader2, Plus, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';

export interface PickerPerson {
    id: number;
    name: string;
    /** balance at the start of the month ("Saldo alt"), shown to spot people with too many hours */
    balance?: number | null;
}

export interface HourPlan {
    id: number;
    employee: string;
    mode: 'reduce' | 'limit';
    hours: number;
    months: number;
    month_number: number;
    start: string;
    end: string;
    note: string | null;
}

/** Searchable checkbox list: several people can be ticked at once. */
export function PeoplePicker({
    people,
    selected,
    onChange,
    showBalance = false,
}: {
    people: PickerPerson[];
    selected: Set<number>;
    onChange: (next: Set<number>) => void;
    showBalance?: boolean;
}) {
    const { t, formatNumber } = useTranslation();
    const [search, setSearch] = useState('');
    const query = search.trim().toLowerCase();
    const visible = query ? people.filter((e) => e.name.toLowerCase().includes(query)) : people;
    const toggle = (id: number) => {
        const next = new Set(selected);
        if (next.has(id)) next.delete(id);
        else next.add(id);
        onChange(next);
    };

    return (
        <div className="bg-background grid gap-1.5 rounded-md border p-2">
            <div className="flex items-center gap-2">
                <Input
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder={t('generate.wishes.search')}
                    aria-label={t('generate.wishes.search')}
                    className="h-8"
                />
                <span className="text-muted-foreground shrink-0 text-xs tabular-nums">{t('generate.wishes.selected', { count: selected.size })}</span>
                {selected.size > 0 && (
                    <button type="button" onClick={() => onChange(new Set())} className="text-primary shrink-0 text-xs font-medium hover:underline">
                        {t('generate.wishes.clear')}
                    </button>
                )}
            </div>
            <ul className="grid max-h-40 gap-0.5 overflow-y-auto sm:grid-cols-2" role="group" aria-label={t('generate.wishes.person')}>
                {visible.map((p) => {
                    const on = selected.has(p.id);
                    return (
                        <li key={p.id}>
                            <button
                                type="button"
                                role="checkbox"
                                aria-checked={on}
                                onClick={() => toggle(p.id)}
                                className={cn(
                                    'hover:bg-muted flex w-full items-center gap-2 rounded px-1.5 py-1 text-left text-sm',
                                    on && 'bg-primary/5',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex size-4 shrink-0 items-center justify-center rounded border',
                                        on ? 'bg-primary border-primary text-primary-foreground' : 'bg-background',
                                    )}
                                >
                                    {on && <Check className="size-3" />}
                                </span>
                                <span className="min-w-0 flex-1 truncate">{p.name}</span>
                                {showBalance && p.balance != null && (
                                    <span
                                        className={cn(
                                            'shrink-0 text-xs tabular-nums',
                                            p.balance > 0 ? 'font-medium text-amber-700 dark:text-amber-400' : 'text-muted-foreground',
                                        )}
                                        title={t('hour_plans.balance_title')}
                                    >
                                        {p.balance > 0 ? '+' : ''}
                                        {formatNumber(p.balance, 0)} h
                                    </span>
                                )}
                            </button>
                        </li>
                    );
                })}
                {visible.length === 0 && <li className="text-muted-foreground px-1.5 py-1 text-sm">–</li>}
            </ul>
        </div>
    );
}

const MODES = ['total', 'per_month', 'limit'] as const;
type Mode = (typeof MODES)[number];

/** "Stunden abbauen": people with too many hours get fewer shifts for one or more months. */
export function HourPlansSection({
    rosterId,
    plans,
    people,
    preselect = [],
}: {
    rosterId: number;
    plans: HourPlan[];
    people: PickerPerson[];
    preselect?: number[];
}) {
    const { t, formatNumber, locale } = useTranslation();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [open, setOpen] = useState(preselect.length > 0);
    const [busy, setBusy] = useState(false);
    const [selected, setSelected] = useState<Set<number>>(() => new Set(preselect));
    const [mode, setMode] = useState<Mode>('total');
    const [hours, setHours] = useState('');
    const [months, setMonths] = useState('3');
    const [note, setNote] = useState('');

    const monthName = (ym: string) => new Intl.DateTimeFormat(locale, { month: 'short', year: 'numeric' }).format(new Date(`${ym}-01T00:00:00`));
    const h = Number(hours.replace(',', '.'));
    const m = Math.max(1, Number(months) || 1);
    const preview =
        hours && h >= 0
            ? mode === 'total'
                ? t('hour_plans.preview.total', { per_month: formatNumber(h / m, 1), months: m })
                : mode === 'per_month'
                  ? t('hour_plans.preview.per_month', { hours: formatNumber(h, 1), months: m, total: formatNumber(h * m, 0) })
                  : t('hour_plans.preview.limit', { hours: formatNumber(h, 1), months: m })
            : null;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            route('roster.hour-plans.store', rosterId),
            { employee_ids: [...selected], mode, hours: h, months: m, note },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setSelected(new Set());
                    setHours('');
                    setNote('');
                    setOpen(false);
                },
            },
        );
    };
    const remove = (id: number) => router.delete(route('hour-plans.destroy', id), { preserveScroll: true, preserveState: true });
    const error = errors.employee_ids ?? errors['employee_ids.0'] ?? errors.hours ?? errors.months ?? errors.mode;

    return (
        <div className="grid gap-2">
            {plans.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {plans.map((p) => (
                        <li key={p.id} className="flex items-center gap-3 px-3 py-2 text-sm">
                            <Clock className="text-muted-foreground size-4 shrink-0" />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-medium">{p.employee}</span>
                                <span className="text-muted-foreground block truncate text-xs">
                                    {p.mode === 'limit'
                                        ? t('hour_plans.item.limit', { hours: formatNumber(p.hours, 1) })
                                        : t('hour_plans.item.reduce', { hours: formatNumber(p.hours, 1) })}
                                    {p.note && ` · „${p.note}“`}
                                </span>
                            </span>
                            <span className="text-muted-foreground shrink-0 text-right text-xs tabular-nums">
                                {t('hour_plans.item.month_of', { n: p.month_number, months: p.months })}
                                {p.months > 1 && <span className="block">{`${monthName(p.start)} – ${monthName(p.end)}`}</span>}
                            </span>
                            <button
                                type="button"
                                onClick={() => remove(p.id)}
                                className="text-muted-foreground hover:text-destructive shrink-0 rounded p-1"
                                aria-label={t('hour_plans.remove')}
                                title={t('hour_plans.remove')}
                            >
                                <X className="size-4" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {!open ? (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="text-primary hover:bg-primary/5 flex items-center justify-center gap-1.5 rounded-lg border border-dashed px-3 py-2 text-sm font-medium"
                >
                    <Plus className="size-4" /> {t('hour_plans.add')}
                </button>
            ) : (
                <form onSubmit={submit} className="bg-muted/30 grid gap-3 rounded-lg border p-3">
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-sm font-medium">{t('hour_plans.add')}</span>
                        <span className="text-muted-foreground text-right text-xs">{t('hour_plans.add_hint')}</span>
                    </div>
                    <PeoplePicker people={people} selected={selected} onChange={setSelected} showBalance />

                    <div className="flex flex-wrap gap-1.5" role="radiogroup" aria-label={t('hour_plans.mode_label')}>
                        {MODES.map((o) => (
                            <button
                                key={o}
                                type="button"
                                role="radio"
                                aria-checked={mode === o}
                                onClick={() => setMode(o)}
                                className={cn(
                                    'rounded-md border px-2.5 py-1 text-xs font-medium',
                                    mode === o ? 'border-primary bg-primary text-primary-foreground' : 'bg-background hover:bg-muted',
                                )}
                            >
                                {t(`hour_plans.mode.${o}`)}
                            </button>
                        ))}
                    </div>

                    <div className="grid grid-cols-2 gap-2">
                        <label className="grid gap-1 text-xs">
                            <span className="text-muted-foreground">{t(`hour_plans.hours_label.${mode}`)}</span>
                            <Input inputMode="decimal" value={hours} onChange={(e) => setHours(e.target.value)} placeholder="40" required />
                        </label>
                        <label className="grid gap-1 text-xs">
                            <span className="text-muted-foreground">{t('hour_plans.months_label')}</span>
                            <Input type="number" min={1} max={12} value={months} onChange={(e) => setMonths(e.target.value)} required />
                        </label>
                    </div>
                    <Input value={note} onChange={(e) => setNote(e.target.value)} placeholder={t('generate.wishes.note')} maxLength={200} />
                    {preview && <p className="text-muted-foreground text-xs">{preview}</p>}
                    {error && <p className="text-sm text-red-600">{error}</p>}
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="ghost" size="sm" onClick={() => setOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" size="sm" disabled={busy || selected.size === 0 || !hours || Number.isNaN(h)}>
                            {busy ? <Loader2 className="animate-spin" /> : <Plus />}{' '}
                            {selected.size > 1 ? t('generate.wishes.save_many', { count: selected.size }) : t('generate.wishes.save')}
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}
