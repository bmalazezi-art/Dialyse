import { FormField, NativeSelect } from '@/components/form-field';
import InputError from '@/components/input-error';
import { ShiftChip } from '@/components/shift-chip';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Briefcase,
    Building2,
    ChevronLeft,
    ChevronRight,
    Coffee,
    EyeOff,
    GraduationCap,
    Minus,
    Moon,
    PartyPopper,
    Plus,
    Sun,
    Tags,
    Trash2,
    UserX,
    Users,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';

type ShiftGroup = 'early' | 'late' | 'off' | 'absence' | 'training' | 'office';
const GROUPS: ShiftGroup[] = ['early', 'late', 'office', 'off', 'absence', 'training'];

interface ShiftCode {
    id: number;
    code: string;
    label: string;
    color: string;
    group: ShiftGroup;
    starts_at: string | null;
    ends_at: string | null;
    hours: number;
    counts_as_work: boolean;
    is_vacation: boolean;
    confidential: boolean;
    location: string | null;
    active: boolean;
    in_use: boolean;
}

interface LocationRules {
    id: number;
    code: string;
    name: string;
    rules: { early: number[]; late: number[] };
}

interface Holiday {
    id: number;
    date: string;
    name: string;
}

interface Props {
    codes: ShiftCode[];
    locations: LocationRules[];
    year: number;
    holidays: Holiday[];
}

type Tab = 'codes' | 'staffing' | 'holidays';

export default function ShiftCodesIndex(props: Props) {
    const { t } = useTranslation();
    const [tab, setTab] = useState<Tab>(() => (new URLSearchParams(window.location.search).get('tab') as Tab) || 'codes');
    const title = t('nav.shift_codes');

    const selectTab = (next: Tab) => {
        setTab(next);
        const url = new URL(window.location.href);
        url.searchParams.set('tab', next);
        window.history.replaceState(window.history.state, '', url);
    };

    const tabs: { key: Tab; icon: React.ElementType; count: number }[] = [
        { key: 'codes', icon: Tags, count: props.codes.filter((c) => c.active).length },
        { key: 'staffing', icon: Users, count: props.locations.length },
        { key: 'holidays', icon: PartyPopper, count: props.holidays.length },
    ];

    return (
        <AppLayout breadcrumbs={[{ title, href: '/shift-codes' }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    <p className="text-muted-foreground text-sm">{t('codes.subtitle')}</p>
                </div>

                <div role="tablist" className="bg-muted inline-flex w-fit flex-wrap gap-1 rounded-xl p-1">
                    {tabs.map(({ key, icon: Icon, count }) => (
                        <button
                            key={key}
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => selectTab(key)}
                            className={cn(
                                'flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition-colors',
                                tab === key ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon className="size-4" /> {t(`codes.tab.${key}`)}
                            <span className="bg-muted-foreground/15 rounded-full px-1.5 text-[11px] tabular-nums">{count}</span>
                        </button>
                    ))}
                </div>

                {tab === 'codes' && <CodesTab codes={props.codes} />}
                {tab === 'staffing' && <StaffingTab locations={props.locations} />}
                {tab === 'holidays' && <HolidaysTab year={props.year} holidays={props.holidays} />}
            </div>
        </AppLayout>
    );
}

/* ---------- Codes ---------- */

const GROUP_ICON: Record<ShiftGroup, React.ElementType> = {
    early: Sun,
    late: Moon,
    off: Coffee,
    absence: UserX,
    training: GraduationCap,
    office: Briefcase,
};

function CodesTab({ codes }: { codes: ShiftCode[] }) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<ShiftCode | 'new' | null>(null);
    const { errors } = usePage().props as { errors: Record<string, string> };

    const remove = (code: ShiftCode) => {
        if (confirm(t('codes.confirm_delete', { code: code.code }))) {
            router.delete(route('shift-codes.destroy', code.id), { preserveScroll: true });
        }
    };

    return (
        <section className="grid gap-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-muted-foreground text-sm">{t('codes.intro')}</p>
                <Button onClick={() => setEditing('new')}>
                    <Plus /> {t('codes.add')}
                </Button>
            </div>
            <InputError message={errors.code} />

            {GROUPS.map((group) => {
                const inGroup = codes.filter((c) => c.group === group);
                if (inGroup.length === 0) return null;
                const Icon = GROUP_ICON[group];
                return (
                    <div key={group} className="grid gap-2.5">
                        <h2 className="text-muted-foreground flex items-center gap-2 text-xs font-semibold tracking-wide uppercase">
                            <Icon className="size-4" /> {t(`shift_group.${group}`)}
                            <span className="bg-muted rounded-full px-1.5 text-[11px] normal-case">{inGroup.length}</span>
                        </h2>
                        <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
                            {inGroup.map((code) => (
                                <CodeCard key={code.id} code={code} onEdit={() => setEditing(code)} onDelete={() => remove(code)} />
                            ))}
                        </div>
                    </div>
                );
            })}

            {editing !== null && (
                <CodeDialog key={editing === 'new' ? 'new' : editing.id} code={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />
            )}
        </section>
    );
}

function CodeCard({ code, onEdit, onDelete }: { code: ShiftCode; onEdit: () => void; onDelete: () => void }) {
    const { t, formatNumber } = useTranslation();

    return (
        <div
            role="button"
            tabIndex={0}
            onClick={onEdit}
            onKeyDown={(e) => e.key === 'Enter' && onEdit()}
            className={cn('group hover:border-primary/40 relative flex gap-3 rounded-xl border p-3 transition-colors', !code.active && 'opacity-55')}
        >
            <span
                className={cn(
                    'flex size-12 shrink-0 items-center justify-center rounded-lg text-sm font-bold text-white',
                    code.location === 'EGE' && 'ring-2 ring-sky-300 ring-offset-2',
                )}
                style={{ background: code.color }}
            >
                {code.code}
            </span>
            <div className="min-w-0 flex-1">
                <div className="truncate font-medium">{code.label}</div>
                <div className="text-muted-foreground text-xs tabular-nums">
                    {code.starts_at ? `${code.starts_at} – ${code.ends_at}` : t('codes.no_times')}
                    {code.hours > 0 && ` · ${formatNumber(code.hours, 2)} h`}
                </div>
                <div className="mt-1.5 flex flex-wrap gap-1">
                    {code.location === 'EGE' && <Tag tone="bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300">EG</Tag>}
                    {!code.counts_as_work && <Tag tone="bg-muted text-muted-foreground">{t('codes.tag.no_hours')}</Tag>}
                    {code.is_vacation && (
                        <Tag tone="bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">{t('codes.tag.vacation')}</Tag>
                    )}
                    {code.confidential && (
                        <Tag tone="bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300">
                            <EyeOff className="size-3" /> {t('codes.tag.confidential')}
                        </Tag>
                    )}
                    {!code.active && <Tag tone="bg-muted text-muted-foreground">{t('common.inactive')}</Tag>}
                </div>
            </div>
            {!code.in_use && (
                <Button
                    variant="ghost"
                    size="icon"
                    className="absolute top-1.5 right-1.5 opacity-0 transition-opacity group-hover:opacity-100 focus-visible:opacity-100"
                    onClick={(e) => {
                        e.stopPropagation();
                        onDelete();
                    }}
                    title={t('common.delete')}
                    aria-label={t('common.delete')}
                >
                    <Trash2 />
                </Button>
            )}
        </div>
    );
}

function Tag({ tone, children }: { tone: string; children: React.ReactNode }) {
    return <span className={cn('inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[10px] font-medium', tone)}>{children}</span>;
}

type CodeForm = {
    code: string;
    label: string;
    color: string;
    group: ShiftGroup;
    starts_at: string;
    ends_at: string;
    hours: number | string;
    counts_as_work: boolean;
    is_vacation: boolean;
    confidential: boolean;
    active: boolean;
};

function CodeDialog({ code, onClose }: { code: ShiftCode | null; onClose: () => void }) {
    const { t } = useTranslation();
    const { data, setData, post, put, processing, errors, transform } = useForm<CodeForm>({
        code: code?.code ?? '',
        label: code?.label ?? '',
        color: code?.color ?? '#1E5AA8',
        group: code?.group ?? 'early',
        starts_at: code?.starts_at ?? '',
        ends_at: code?.ends_at ?? '',
        hours: code?.hours ?? 8,
        counts_as_work: code?.counts_as_work ?? true,
        is_vacation: code?.is_vacation ?? false,
        confidential: code?.confidential ?? false,
        active: code?.active ?? true,
    });

    transform((d) => ({ ...d, starts_at: d.starts_at || null, ends_at: d.ends_at || null }));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (code) put(route('shift-codes.update', code.id), options);
        else post(route('shift-codes.store'), options);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{code ? t('codes.edit', { code: code.code }) : t('codes.add')}</DialogTitle>
                </DialogHeader>
                <form id="code-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    <FormField id="code" label={t('codes.col.code')} error={errors.code}>
                        <Input id="code" value={data.code} maxLength={5} onChange={(e) => setData('code', e.target.value.toUpperCase())} required />
                    </FormField>
                    <FormField id="label" label={t('codes.col.label')} error={errors.label}>
                        <Input id="label" value={data.label} onChange={(e) => setData('label', e.target.value)} required />
                    </FormField>
                    <FormField id="group" label={t('codes.col.group')} error={errors.group}>
                        <NativeSelect id="group" value={data.group} onChange={(e) => setData('group', e.target.value as ShiftGroup)}>
                            {GROUPS.map((g) => (
                                <option key={g} value={g}>
                                    {t(`shift_group.${g}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <FormField id="color" label={t('codes.col.color')} error={errors.color}>
                        <div className="flex items-center gap-2">
                            <input
                                id="color"
                                type="color"
                                value={data.color}
                                onChange={(e) => setData('color', e.target.value.toUpperCase())}
                                className="h-9 w-12 cursor-pointer rounded border"
                            />
                            <ShiftChip code={data.code || '??'} color={data.color} />
                        </div>
                    </FormField>
                    <FormField id="starts_at" label={t('codes.field.starts_at')} error={errors.starts_at}>
                        <Input id="starts_at" type="time" value={data.starts_at} onChange={(e) => setData('starts_at', e.target.value)} />
                    </FormField>
                    <FormField id="ends_at" label={t('codes.field.ends_at')} error={errors.ends_at}>
                        <Input id="ends_at" type="time" value={data.ends_at} onChange={(e) => setData('ends_at', e.target.value)} />
                    </FormField>
                    <FormField id="hours" label={t('codes.col.hours')} error={errors.hours} hint={t('codes.hours_hint')}>
                        <Input
                            id="hours"
                            type="number"
                            min={0}
                            max={24}
                            step={0.25}
                            value={data.hours}
                            onChange={(e) => setData('hours', e.target.value)}
                        />
                    </FormField>
                    <div className="grid content-end gap-2">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={data.counts_as_work} onCheckedChange={(v) => setData('counts_as_work', v === true)} />
                            {t('codes.col.counts')}
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={data.is_vacation} onCheckedChange={(v) => setData('is_vacation', v === true)} />
                            {t('codes.field.is_vacation')}
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={data.confidential} onCheckedChange={(v) => setData('confidential', v === true)} />
                            {t('codes.field.confidential')}
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={data.active} onCheckedChange={(v) => setData('active', v === true)} />
                            {t('employees.field.active')}
                        </label>
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="outline" type="button" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" form="code-form" disabled={processing}>
                        {t('common.save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ---------- Minimum staffing ---------- */

const WEEKDAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

function StaffingTab({ locations }: { locations: LocationRules[] }) {
    const { t } = useTranslation();
    const totals = (group: 'early' | 'late') => WEEKDAY_KEYS.map((_, i) => locations.reduce((sum, loc) => sum + loc.rules[group][i], 0));
    const weekTotal = totals('early').reduce((a, b) => a + b, 0) + totals('late').reduce((a, b) => a + b, 0);

    return (
        <section className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-muted-foreground text-sm">{t('staffing.intro')}</p>
                <span className="bg-primary/10 text-primary rounded-full px-3 py-1 text-sm font-medium">
                    {t('staffing.week_total', { count: weekTotal })}
                </span>
            </div>
            {locations.map((location) => (
                <StaffingCard key={location.id} location={location} />
            ))}
            <div className="bg-muted/40 rounded-xl border p-4">
                <h2 className="mb-3 font-semibold">{t('staffing.total')}</h2>
                <div className="overflow-x-auto">
                    <div className="grid min-w-[560px] grid-cols-[110px_repeat(7,minmax(0,1fr))] gap-2 text-center text-sm">
                        <span />
                        {WEEKDAY_KEYS.map((d, i) => (
                            <span key={d} className={cn('text-xs font-medium', i >= 5 && 'text-muted-foreground')}>
                                {t(`weekday.${d}`)}
                            </span>
                        ))}
                        {(['early', 'late'] as const).map((group) => (
                            <TotalsRow key={group} group={group} values={totals(group)} />
                        ))}
                    </div>
                </div>
            </div>
        </section>
    );
}

function TotalsRow({ group, values }: { group: 'early' | 'late'; values: number[] }) {
    const { t } = useTranslation();
    const Icon = group === 'early' ? Sun : Moon;
    return (
        <>
            <span className="flex items-center gap-1.5 text-left font-medium">
                <Icon className={cn('size-4', group === 'early' ? 'text-sky-500' : 'text-orange-500')} /> {t(`shift_group.${group}`)}
            </span>
            {values.map((v, i) => (
                <span key={i} className={cn('rounded-md py-1 font-semibold tabular-nums', v === 0 ? 'text-muted-foreground' : 'bg-background')}>
                    {v === 0 ? '–' : v}
                </span>
            ))}
        </>
    );
}

function StaffingCard({ location }: { location: LocationRules }) {
    const { t } = useTranslation();
    const { data, setData, put, processing, isDirty, errors, setDefaults, reset } = useForm({ rules: location.rules });

    const change = (group: 'early' | 'late', index: number, value: number) => {
        const next = [...data.rules[group]];
        next[index] = Math.max(0, Math.min(20, Number.isNaN(value) ? 0 : value));
        setData('rules', { ...data.rules, [group]: next });
    };

    const save = () => put(route('staffing-rules.update', location.id), { preserveScroll: true, onSuccess: () => setDefaults() });
    const isEge = location.code === 'EGE';

    return (
        <div className={cn('overflow-hidden rounded-xl border', isDirty && 'border-primary/50')}>
            <div className={cn('h-1', isEge ? 'bg-sky-400' : 'bg-primary')} />
            <div className="p-4">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <Building2 className={cn('size-4', isEge ? 'text-sky-500' : 'text-primary')} /> {location.name}
                    </h2>
                    <div className="flex items-center gap-2">
                        {isDirty && <span className="text-xs text-amber-700 dark:text-amber-400">{t('staffing.unsaved')}</span>}
                        {isDirty && (
                            <Button size="sm" variant="ghost" onClick={() => reset()}>
                                {t('common.cancel')}
                            </Button>
                        )}
                        <Button size="sm" onClick={save} disabled={!isDirty || processing}>
                            {t('common.save')}
                        </Button>
                    </div>
                </div>
                <div className="overflow-x-auto">
                    <div className="grid min-w-[620px] grid-cols-[110px_repeat(7,minmax(0,1fr))] items-center gap-2">
                        <span />
                        {WEEKDAY_KEYS.map((d, i) => (
                            <span key={d} className={cn('text-center text-xs font-medium', i >= 5 && 'text-muted-foreground')}>
                                {t(`weekday.${d}`)}
                            </span>
                        ))}
                        {(['early', 'late'] as const).map((group) => (
                            <StaffingRow key={group} group={group} values={data.rules[group]} onChange={(i, v) => change(group, i, v)} />
                        ))}
                    </div>
                </div>
                <InputError message={Object.values(errors)[0]} className="mt-2" />
            </div>
        </div>
    );
}

function StaffingRow({ group, values, onChange }: { group: 'early' | 'late'; values: number[]; onChange: (index: number, value: number) => void }) {
    const { t } = useTranslation();
    const Icon = group === 'early' ? Sun : Moon;

    return (
        <>
            <span className="flex items-center gap-1.5 text-sm font-medium">
                <Icon className={cn('size-4', group === 'early' ? 'text-sky-500' : 'text-orange-500')} /> {t(`shift_group.${group}`)}
            </span>
            {values.map((value, i) => (
                <div
                    key={i}
                    className={cn(
                        'flex items-center justify-between rounded-lg border',
                        value === 0
                            ? 'bg-muted/50 border-dashed'
                            : group === 'early'
                              ? 'border-sky-200 bg-sky-50/60 dark:border-sky-900 dark:bg-sky-950/30'
                              : 'border-orange-200 bg-orange-50/60 dark:border-orange-900 dark:bg-orange-950/30',
                    )}
                >
                    <button
                        type="button"
                        className="text-muted-foreground hover:text-foreground p-1.5"
                        onClick={() => onChange(i, value - 1)}
                        aria-label="−"
                    >
                        <Minus className="size-3" />
                    </button>
                    <input
                        className="w-6 bg-transparent text-center text-sm font-semibold tabular-nums outline-none"
                        inputMode="numeric"
                        value={value}
                        onChange={(e) => onChange(i, parseInt(e.target.value, 10))}
                        aria-label={`${t(`shift_group.${group}`)} ${t(`weekday.${WEEKDAY_KEYS[i]}`)}`}
                    />
                    <button
                        type="button"
                        className="text-muted-foreground hover:text-foreground p-1.5"
                        onClick={() => onChange(i, value + 1)}
                        aria-label="+"
                    >
                        <Plus className="size-3" />
                    </button>
                </div>
            ))}
        </>
    );
}

/* ---------- Holidays ---------- */

function HolidaysTab({ year, holidays }: { year: number; holidays: Holiday[] }) {
    const { t, locale } = useTranslation();
    const { data, setData, post, processing, errors, reset } = useForm({ date: '', name: '' });
    const todayIso = new Date().toISOString().slice(0, 10);
    const nextUpcoming = holidays.find((h) => h.date >= todayIso)?.id;

    const goToYear = (y: number) =>
        router.get(route('shift-codes.index'), { year: y, tab: 'holidays' }, { preserveScroll: true, preserveState: true });

    const add = (e: FormEvent) => {
        e.preventDefault();
        post(route('holidays.store'), { preserveScroll: true, onSuccess: () => reset() });
    };

    const remove = (holiday: Holiday) => {
        if (confirm(t('holidays.confirm_delete', { name: holiday.name }))) {
            router.delete(route('holidays.destroy', holiday.id), { preserveScroll: true });
        }
    };

    const d = (iso: string) => new Date(`${iso}T00:00:00`);

    return (
        <section className="grid max-w-3xl gap-4">
            <div className="flex flex-wrap items-center gap-3">
                <div className="flex items-center gap-1 rounded-xl border p-1">
                    <Button variant="ghost" size="icon" onClick={() => goToYear(year - 1)} aria-label={t('common.previous')}>
                        <ChevronLeft />
                    </Button>
                    <span className="w-14 text-center font-semibold tabular-nums">{year}</span>
                    <Button variant="ghost" size="icon" onClick={() => goToYear(year + 1)} aria-label={t('common.next')}>
                        <ChevronRight />
                    </Button>
                </div>
                <p className="text-muted-foreground text-sm">{t('holidays.intro')}</p>
            </div>

            <div className="flex flex-wrap items-center gap-3 rounded-lg border border-violet-200 bg-violet-50 px-3 py-2 dark:border-violet-900 dark:bg-violet-950/40">
                <Button size="sm" onClick={() => router.post(route('holidays.national'), { year }, { preserveScroll: true, preserveState: true })}>
                    <PartyPopper /> {t('holidays.add_national', { year })}
                </Button>
                <span className="text-muted-foreground min-w-0 flex-1 text-xs">{t('holidays.national_hint')}</span>
            </div>

            <ul className="grid gap-2 sm:grid-cols-2">
                {holidays.map((h) => {
                    const past = h.date < todayIso;
                    return (
                        <li
                            key={h.id}
                            className={cn(
                                'group flex items-center gap-3 rounded-xl border p-2.5',
                                past && 'opacity-55',
                                h.id === nextUpcoming && 'border-primary ring-primary/15 ring-2',
                            )}
                        >
                            <div className="flex w-12 shrink-0 flex-col overflow-hidden rounded-lg border text-center">
                                <span className="bg-roster-changed py-0.5 text-[10px] font-semibold text-white uppercase">
                                    {new Intl.DateTimeFormat(locale, { month: 'short' }).format(d(h.date))}
                                </span>
                                <span className="py-0.5 text-lg leading-tight font-semibold tabular-nums">{d(h.date).getDate()}</span>
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="truncate font-medium">{h.name}</div>
                                <div className="text-muted-foreground text-xs">
                                    {new Intl.DateTimeFormat(locale, { weekday: 'long' }).format(d(h.date))}
                                    {h.id === nextUpcoming && <span className="text-primary font-medium"> · {t('holidays.next')}</span>}
                                </div>
                            </div>
                            <Button
                                variant="ghost"
                                size="icon"
                                onClick={() => remove(h)}
                                aria-label={t('common.delete')}
                                className="opacity-0 transition-opacity group-hover:opacity-100 focus-visible:opacity-100"
                            >
                                <Trash2 />
                            </Button>
                        </li>
                    );
                })}
                {holidays.length === 0 && (
                    <li className="text-muted-foreground col-span-full rounded-xl border border-dashed py-8 text-center text-sm">
                        {t('common.no_results')}
                    </li>
                )}
            </ul>

            <form onSubmit={add} className="bg-muted/40 flex flex-wrap items-start gap-2 rounded-xl border p-3">
                <div>
                    <Input type="date" value={data.date} onChange={(e) => setData('date', e.target.value)} required aria-label={t('holidays.date')} />
                    <InputError message={errors.date} />
                </div>
                <div className="min-w-48 flex-1">
                    <Input
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder={t('holidays.name')}
                        required
                        aria-label={t('holidays.name')}
                    />
                    <InputError message={errors.name} />
                </div>
                <Button type="submit" disabled={processing}>
                    <Plus /> {t('holidays.add')}
                </Button>
            </form>
        </section>
    );
}
