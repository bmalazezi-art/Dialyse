import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Row {
    id: number;
    name: string;
    role: 'nurse' | 'trainee';
    employment_pct: number;
    actual: number;
    target: number;
    target_auto: number;
    paid: number;
    balance_prev: number;
    balance_prev_auto: number;
    balance_new: number;
    adjustment_note: string | null;
}

interface Props {
    month: string;
    prevMonth: string;
    nextMonth: string;
    rows: Row[];
}

/** "168", "168,5", "-12:30", "−3:20" → hours; null for empty, NaN for invalid. */
function parseHours(text: string): number | null {
    const v = text.trim().replace('−', '-').replace(/\s*h$/i, '');
    if (v === '') return null;
    const hm = /^([+-])?(\d+):([0-5]?\d)$/.exec(v);
    if (hm) return (hm[1] === '-' ? -1 : 1) * (Number(hm[2]) + Number(hm[3]) / 60);
    const n = Number(v.replace(',', '.'));
    return Number.isFinite(n) ? n : NaN;
}

const same = (a: number, b: number) => Math.abs(a - b) < 0.005;

/** "Stundenkonto": SOLL and Saldo alt per person and month, editable; Saldo neu follows by itself. */
export default function HoursIndex({ month, prevMonth, nextMonth, rows }: Props) {
    const { t, locale, formatNumber } = useTranslation();
    const title = t('hours.title');
    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${month}-01T00:00:00`));
    const h = (v: number, sign = false) => `${sign && v > 0 ? '+' : ''}${formatNumber(v, 2)} h`;

    return (
        <AppLayout breadcrumbs={[{ title, href: '/hours' }]}>
            <Head title={`${title} · ${monthLabel}`} />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                    <div className="flex items-center gap-1 sm:ml-4">
                        <Button variant="outline" size="icon" asChild aria-label={t('common.previous')}>
                            <Link href={route('hours.index', { month: prevMonth })} preserveScroll>
                                <ChevronLeft />
                            </Link>
                        </Button>
                        <span className="w-40 text-center font-medium capitalize">{monthLabel}</span>
                        <Button variant="outline" size="icon" asChild aria-label={t('common.next')}>
                            <Link href={route('hours.index', { month: nextMonth })} preserveScroll>
                                <ChevronRight />
                            </Link>
                        </Button>
                    </div>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">{t('hours.intro')}</p>

                <div className="overflow-auto rounded-lg border">
                    <table className="app-zebra w-full min-w-[860px] border-separate border-spacing-0 text-sm">
                        <thead className="bg-muted/60 sticky top-0">
                            <tr className="text-right">
                                <th className="bg-muted sticky left-0 z-10 border-b px-3 py-2 text-left font-medium">{t('hours.col.name')}</th>
                                <th className="border-b px-2 py-2 font-medium">{t('hours.col.actual')}</th>
                                <th className="border-b px-2 py-2 font-medium">{t('hours.col.target')}</th>
                                <th className="border-b px-2 py-2 font-medium">{t('hours.col.balance_prev')}</th>
                                <th className="border-b px-2 py-2 font-medium">{t('hours.col.paid')}</th>
                                <th className="border-b px-3 py-2 font-medium">{t('hours.col.balance_new')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <HoursRow key={r.id} row={r} month={month} h={h} />
                            ))}
                        </tbody>
                    </table>
                </div>
                <p className="text-muted-foreground text-xs">{t('hours.hint')}</p>
            </div>
        </AppLayout>
    );
}

function HoursRow({ row, month, h }: { row: Row; month: string; h: (v: number, sign?: boolean) => string }) {
    const { t } = useTranslation();
    const targetManual = !same(row.target, row.target_auto);
    const prevManual = !same(row.balance_prev, row.balance_prev_auto);

    const save = (field: 'target' | 'balance_prev', value: number | null) => {
        // keep the other field as it is (manual value or calculated = null)
        const target = field === 'target' ? value : targetManual ? row.target : null;
        const prev = field === 'balance_prev' ? value : prevManual ? row.balance_prev : null;
        router.put(
            route('hours.update'),
            {
                employee_id: row.id,
                month,
                target: target !== null && same(target, row.target_auto) && field === 'target' ? null : target,
                balance_prev: prev !== null && same(prev, row.balance_prev_auto) && field === 'balance_prev' ? null : prev,
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <tr className="hover:bg-muted/40">
            <td className="bg-background sticky left-0 border-b px-3 py-1.5 whitespace-nowrap">
                {row.name}
                <span className="text-muted-foreground text-xs"> · {row.role === 'trainee' ? t('employee.trainee') : `${row.employment_pct} %`}</span>
            </td>
            <td className="border-b px-2 py-1.5 text-right tabular-nums">{h(row.actual)}</td>
            <td className="border-b px-2 py-1">
                <HoursInput value={row.target} auto={row.target_auto} manual={targetManual} onSave={(v) => save('target', v)} min={0} label={t('hours.col.target')} h={h} />
            </td>
            <td className="border-b px-2 py-1">
                <HoursInput
                    value={row.balance_prev}
                    auto={row.balance_prev_auto}
                    manual={prevManual}
                    onSave={(v) => save('balance_prev', v)}
                    label={t('hours.col.balance_prev')}
                    h={h}
                    signed
                />
            </td>
            <td className="text-muted-foreground border-b px-2 py-1.5 text-right tabular-nums">{row.paid ? h(row.paid) : '–'}</td>
            <td
                className={cn(
                    'border-b px-3 py-1.5 text-right font-medium tabular-nums',
                    row.balance_new < 0 ? 'text-balance-negative' : row.balance_new > 0 ? 'text-balance-positive' : '',
                )}
            >
                {h(row.balance_new, true)}
            </td>
        </tr>
    );
}

/** Number field: Enter / leaving the field saves; the arrow button goes back to the calculated value. */
function HoursInput({
    value,
    auto,
    manual,
    onSave,
    label,
    h,
    min,
    signed = false,
}: {
    value: number;
    auto: number;
    manual: boolean;
    onSave: (v: number | null) => void;
    label: string;
    h: (v: number, sign?: boolean) => string;
    min?: number;
    signed?: boolean;
}) {
    const { t, formatNumber } = useTranslation();
    const shown = formatNumber(value, 2);
    const [text, setText] = useState(shown);
    useEffect(() => setText(shown), [shown]);

    const parsed = parseHours(text);
    const invalid = Number.isNaN(parsed) || (parsed !== null && min !== undefined && parsed < min);
    const commit = () => {
        if (invalid) return;
        if (parsed === null) {
            if (manual) onSave(null); // empty field = calculated again
            else setText(shown);
            return;
        }
        if (!same(parsed, value)) onSave(parsed);
    };

    return (
        <div className="flex items-center justify-end gap-1">
            {manual && (
                <Tooltip>
                    <TooltipTrigger asChild>
                        <Badge variant="secondary" className="px-1.5 text-[10px] font-medium">
                            {t('hours.manual')}
                        </Badge>
                    </TooltipTrigger>
                    <TooltipContent>{t('hours.auto_was', { value: h(auto, signed) })}</TooltipContent>
                </Tooltip>
            )}
            <Input
                aria-label={label}
                value={text}
                inputMode="decimal"
                onChange={(e) => setText(e.target.value)}
                onBlur={commit}
                onKeyDown={(e) => {
                    if (e.key === 'Enter') e.currentTarget.blur();
                    if (e.key === 'Escape') {
                        setText(shown);
                        e.currentTarget.blur();
                    }
                }}
                className={cn('h-8 w-24 text-right tabular-nums', manual && 'border-amber-400 bg-amber-50 dark:bg-amber-950/40', invalid && 'border-destructive')}
            />
            <Button
                variant="ghost"
                size="icon"
                className={cn('size-7', !manual && 'invisible')}
                onClick={() => onSave(null)}
                aria-label={t('hours.reset')}
                title={t('hours.reset_to', { value: h(auto, signed) })}
            >
                <RotateCcw className="size-3.5" />
            </Button>
        </div>
    );
}
