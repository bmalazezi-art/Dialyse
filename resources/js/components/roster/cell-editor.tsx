import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeftRight, Lock } from 'lucide-react';
import { type FormEvent, useState } from 'react';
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
    const main = locations.find((l) => l.code === 'MAIN');
    const ege = locations.find((l) => l.code === 'EGE');

    const { data, setData, put, processing, errors, transform } = useForm({
        employee_id: employee.id,
        date: day.date,
        shift_code_id: cell?.code_id ?? (null as number | null),
        location_id: cell?.location === 'EGE' ? (ege?.id ?? null) : (null as number | null),
        extra_hours: cell?.extra_hours ? String(cell.extra_hours) : '',
        extra_reason: cell?.extra_reason ?? '',
        note: cell?.note ?? '',
    });

    const selected = codes.find((c) => c.id === data.shift_code_id);
    const canHaveLocation = selected?.group === 'early' || selected?.group === 'late';

    transform((d) => ({
        ...d,
        location_id: canHaveLocation ? d.location_id : null,
        extra_hours: d.extra_hours === '' ? 0 : Number(d.extra_hours.replace(',', '.')),
        extra_reason: d.extra_reason || null,
        note: d.note || null,
    }));

    const save = (e?: FormEvent) => {
        e?.preventDefault();
        put(route('roster.cell', rosterId), { preserveScroll: true, preserveState: true, onSuccess: onDone });
    };

    const clear = () => {
        router.put(
            route('roster.cell', rosterId),
            { employee_id: employee.id, date: day.date, shift_code_id: null },
            { preserveScroll: true, preserveState: true, onSuccess: onDone },
        );
    };

    // Swap: only with colleagues who have an entry that day.
    const [swapWith, setSwapWith] = useState('');
    const swapCandidates = employees.filter((e) => e.id !== employee.id && e.entries[dayIndex]);
    const codeById = new Map(codes.map((c) => [c.id, c]));
    const swap = () => {
        router.post(
            route('roster.swap', rosterId),
            { date: day.date, employee_id: employee.id, swap_with_employee_id: Number(swapWith) },
            { preserveScroll: true, preserveState: true, onSuccess: onDone },
        );
    };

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

            {/* Location */}
            {canHaveLocation && ege && main && (
                <div className="grid gap-1">
                    <Label className="text-xs">{t('roster.edit.location')}</Label>
                    <div className="bg-muted inline-flex w-fit rounded-md p-0.5 text-xs">
                        {[main, ege].map((l) => {
                            const active = (data.location_id ?? main.id) === l.id;
                            return (
                                <button
                                    key={l.id}
                                    type="button"
                                    onClick={() => setData('location_id', l.code === 'MAIN' ? null : l.id)}
                                    className={cn('rounded px-2 py-1', active ? 'bg-background shadow-sm' : 'text-muted-foreground')}
                                >
                                    {l.name}
                                </button>
                            );
                        })}
                    </div>
                    <InputError message={errors.location_id} />
                </div>
            )}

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
                    <Button type="submit" size="sm" disabled={processing || data.shift_code_id === null}>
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
        </form>
    );
}
