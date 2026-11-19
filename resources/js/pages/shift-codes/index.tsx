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
import { ChevronLeft, ChevronRight, Minus, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type ShiftGroup = 'early' | 'late' | 'off' | 'absence' | 'training';
const GROUPS: ShiftGroup[] = ['early', 'late', 'off', 'absence', 'training'];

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

    return (
        <AppLayout breadcrumbs={[{ title, href: '/shift-codes' }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                <div role="tablist" className="flex gap-1 border-b">
                    {(['codes', 'staffing', 'holidays'] as const).map((key) => (
                        <button
                            key={key}
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => selectTab(key)}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors',
                                tab === key ? 'border-primary text-primary' : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {t(`codes.tab.${key}`)}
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

function CodesTab({ codes }: { codes: ShiftCode[] }) {
    const { t, formatNumber } = useTranslation();
    const [editing, setEditing] = useState<ShiftCode | 'new' | null>(null);
    const { errors } = usePage().props as { errors: Record<string, string> };

    const remove = (code: ShiftCode) => {
        if (confirm(t('codes.confirm_delete', { code: code.code }))) {
            router.delete(route('shift-codes.destroy', code.id), { preserveScroll: true });
        }
    };

    return (
        <section className="grid gap-3">
            <div className="flex items-center justify-between gap-3">
                <p className="text-muted-foreground text-sm">{t('codes.intro')}</p>
                <Button onClick={() => setEditing('new')}>
                    <Plus /> {t('codes.add')}
                </Button>
            </div>
            <InputError message={errors.code} />
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full min-w-[760px] text-sm">
                    <thead className="bg-muted/50 text-muted-foreground text-left text-xs">
                        <tr>
                            <th className="px-3 py-2.5 font-medium">{t('codes.col.code')}</th>
                            <th className="px-3 py-2.5 font-medium">{t('codes.col.label')}</th>
                            <th className="px-3 py-2.5 font-medium">{t('codes.col.time')}</th>
                            <th className="px-3 py-2.5 text-right font-medium">{t('codes.col.hours')}</th>
                            <th className="px-3 py-2.5 font-medium">{t('codes.col.group')}</th>
                            <th className="px-3 py-2.5 font-medium">{t('codes.col.counts')}</th>
                            <th className="px-3 py-2.5" />
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {codes.map((code) => (
                            <tr key={code.id} className={cn('hover:bg-muted/30', !code.active && 'opacity-50')}>
                                <td className="px-3 py-2">
                                    <ShiftChip code={code.code} color={code.color} />
                                </td>
                                <td className="px-3 py-2 font-medium">
                                    {code.label}
                                    {!code.active && <span className="text-muted-foreground ml-2 text-xs font-normal">({t('common.inactive')})</span>}
                                </td>
                                <td className="px-3 py-2 tabular-nums">{code.starts_at ? `${code.starts_at}–${code.ends_at}` : '—'}</td>
                                <td className="px-3 py-2 text-right tabular-nums">{code.hours > 0 ? `${formatNumber(code.hours, 2)} h` : '—'}</td>
                                <td className="px-3 py-2">
                                    <span className="bg-muted rounded px-1.5 py-0.5 text-xs">{t(`shift_group.${code.group}`)}</span>
                                </td>
                                <td className="px-3 py-2">{code.counts_as_work ? t('common.yes') : t('common.no')}</td>
                                <td className="px-3 py-2 text-right whitespace-nowrap">
                                    <Button variant="ghost" size="sm" onClick={() => setEditing(code)} aria-label={t('common.edit')}>
                                        <Pencil />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => remove(code)}
                                        disabled={code.in_use}
                                        title={code.in_use ? t('errors.code_in_use') : undefined}
                                        aria-label={t('common.delete')}
                                    >
                                        <Trash2 />
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {editing !== null && (
                <CodeDialog key={editing === 'new' ? 'new' : editing.id} code={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />
            )}
        </section>
    );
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

    // Totals over all locations per group and weekday.
    const totals = (group: 'early' | 'late') => WEEKDAY_KEYS.map((_, i) => locations.reduce((sum, loc) => sum + loc.rules[group][i], 0));

    return (
        <section className="grid gap-4">
            <p className="text-muted-foreground text-sm">{t('staffing.intro')}</p>
            {locations.map((location) => (
                <StaffingCard key={location.id} location={location} />
            ))}
            <div className="rounded-lg border p-4">
                <h2 className="mb-3 font-semibold">{t('staffing.total')}</h2>
                <div className="grid grid-cols-[110px_repeat(7,minmax(0,1fr))] gap-2 text-center text-sm">
                    <span />
                    {WEEKDAY_KEYS.map((d) => (
                        <span key={d} className="text-muted-foreground text-xs font-medium">
                            {t(`weekday.${d}`)}
                        </span>
                    ))}
                    {(['early', 'late'] as const).map((group) => (
                        <TotalsRow key={group} label={t(`shift_group.${group}`)} values={totals(group)} />
                    ))}
                </div>
            </div>
        </section>
    );
}

function TotalsRow({ label, values }: { label: string; values: number[] }) {
    return (
        <>
            <span className="text-left font-medium">{label}</span>
            {values.map((v, i) => (
                <span key={i} className="tabular-nums">
                    {v}
                </span>
            ))}
        </>
    );
}

function StaffingCard({ location }: { location: LocationRules }) {
    const { t } = useTranslation();
    const { data, setData, put, processing, isDirty, errors, setDefaults } = useForm({ rules: location.rules });

    const change = (group: 'early' | 'late', index: number, value: number) => {
        const next = [...data.rules[group]];
        next[index] = Math.max(0, Math.min(20, Number.isNaN(value) ? 0 : value));
        setData('rules', { ...data.rules, [group]: next });
    };

    const save = () => put(route('staffing-rules.update', location.id), { preserveScroll: true, onSuccess: () => setDefaults() });

    return (
        <div className="rounded-lg border p-4">
            <div className="mb-3 flex items-center justify-between gap-3">
                <h2 className="font-semibold">{location.name}</h2>
                <Button size="sm" onClick={save} disabled={!isDirty || processing}>
                    {t('common.save')}
                </Button>
            </div>
            <div className="overflow-x-auto">
                <div className="grid min-w-[640px] grid-cols-[110px_repeat(7,minmax(0,1fr))] items-center gap-2">
                    <span />
                    {WEEKDAY_KEYS.map((d, i) => (
                        <span key={d} className={cn('text-center text-xs font-medium', i >= 5 ? 'text-muted-foreground' : '')}>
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
    );
}

function StaffingRow({ group, values, onChange }: { group: 'early' | 'late'; values: number[]; onChange: (index: number, value: number) => void }) {
    const { t } = useTranslation();

    return (
        <>
            <span className="text-sm font-medium">{t(`shift_group.${group}`)}</span>
            {values.map((value, i) => (
                <div key={i} className={cn('flex items-center justify-center rounded-md border', value === 0 && 'bg-muted/50')}>
                    <button
                        type="button"
                        className="text-muted-foreground hover:text-foreground p-1.5"
                        onClick={() => onChange(i, value - 1)}
                        aria-label="−"
                    >
                        <Minus className="size-3" />
                    </button>
                    <input
                        className="w-6 bg-transparent text-center text-sm tabular-nums outline-none"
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

    const formatDate = (iso: string) =>
        new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: 'long', year: 'numeric' }).format(new Date(`${iso}T00:00:00`));

    return (
        <section className="grid max-w-2xl gap-4">
            <div className="flex items-center gap-2">
                <Button variant="outline" size="icon" onClick={() => goToYear(year - 1)} aria-label={t('common.previous')}>
                    <ChevronLeft />
                </Button>
                <span className="w-16 text-center font-semibold tabular-nums">{year}</span>
                <Button variant="outline" size="icon" onClick={() => goToYear(year + 1)} aria-label={t('common.next')}>
                    <ChevronRight />
                </Button>
                <p className="text-muted-foreground ml-2 text-sm">{t('holidays.intro')}</p>
            </div>

            <div className="divide-y rounded-lg border">
                {holidays.map((h) => (
                    <div key={h.id} className="flex items-center gap-3 px-3 py-2 text-sm">
                        <span className="w-56 tabular-nums">{formatDate(h.date)}</span>
                        <span className="flex-1 font-medium">{h.name}</span>
                        <Button variant="ghost" size="sm" onClick={() => remove(h)} aria-label={t('common.delete')}>
                            <Trash2 />
                        </Button>
                    </div>
                ))}
                {holidays.length === 0 && <p className="text-muted-foreground px-3 py-6 text-center text-sm">{t('common.no_results')}</p>}
            </div>

            <form onSubmit={add} className="flex flex-wrap items-start gap-2">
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
