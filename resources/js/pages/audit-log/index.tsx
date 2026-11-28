import { NativeSelect } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Download, Search } from 'lucide-react';
import { type FormEvent, Fragment, useState } from 'react';

type Values = Record<string, unknown> | unknown[] | null;

interface Log {
    id: number;
    created_at: string;
    user: string | null;
    employee: string | null;
    subject_date: string | null;
    action: string;
    old_code: string | null;
    new_code: string | null;
    old_hours: number | null;
    new_hours: number | null;
    description: string | null;
    reason: string | null;
    reason_params: Record<string, string | number>;
    old_values: Values;
    new_values: Values;
}

interface Filters {
    area: string;
    month: string | null;
    employee: number | null;
    search: string;
}

interface Props {
    logs: { data: Log[]; links: { url: string | null; label: string; active: boolean }[]; total: number };
    filters: Filters;
    areas: string[];
    months: string[];
    employees: { id: number; name: string }[];
    codeColors: Record<string, string>;
}

export default function AuditLogIndex({ logs, filters, areas, months, employees, codeColors }: Props) {
    const { t, locale, formatNumber } = useTranslation();
    const [search, setSearch] = useState(filters.search);
    const title = t('nav.audit_log');

    const apply = (next: Partial<Filters>) => {
        const merged = { ...filters, ...next };
        const query = Object.fromEntries(Object.entries(merged).filter(([, v]) => v !== null && v !== ''));
        router.get(route('audit-log.index'), query, { preserveState: true, preserveScroll: true, replace: true });
    };

    const submitSearch = (e: FormEvent) => {
        e.preventDefault();
        apply({ search });
    };

    const exportUrl = route('audit-log.export', Object.fromEntries(Object.entries({ ...filters, search }).filter(([, v]) => v !== null && v !== '')));

    const monthLabel = (ym: string) => new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${ym}-01T00:00:00`));
    const clock = (iso: string) => new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit' }).format(new Date(iso));
    const dayHeader = (iso: string) => {
        const d = new Date(iso);
        const today = new Date();
        const yesterday = new Date(today.getTime() - 86400000);
        if (d.toDateString() === today.toDateString()) return t('audit.today');
        if (d.toDateString() === yesterday.toDateString()) return t('audit.yesterday');
        return new Intl.DateTimeFormat(locale, { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' }).format(d);
    };
    const day = (log: Log) => {
        if (!log.subject_date) return '—';
        const d = new Date(`${log.subject_date}T00:00:00`);
        // month-level entries (generate, publish, payout)
        if (log.action.startsWith('Roster.') || log.action.startsWith('OvertimePayout.') || log.action.startsWith('BalanceAdjustment.')) {
            return new Intl.DateTimeFormat(locale, { month: 'short', year: 'numeric' }).format(d);
        }
        const start = new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit' }).format(d);
        const to = log.reason_params?.to as string | undefined;
        if (to && to !== log.subject_date) {
            return `${start}–${new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit' }).format(new Date(`${to}T00:00:00`))}`;
        }
        return start;
    };
    const reason = (log: Log) => {
        if (!log.reason) return null;
        const params: Record<string, string | number> = { ...log.reason_params };
        if (typeof params.type === 'string') params.type = t(`request.type.${params.type}`);
        if (typeof params.hours === 'number') params.hours = `${params.hours > 0 ? '+' : ''}${formatNumber(params.hours, 2)}`;
        let text = t(`audit.reason.${log.reason}`, params);
        if (params.comment) text += ` – „${params.comment}“`;
        if (params.note && (log.reason === 'payout' || log.reason === 'hours_adjusted')) text += ` – ${params.note}`;
        return text;
    };

    return (
        <AppLayout breadcrumbs={[{ title, href: '/audit-log' }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <div className="text-primary text-xs font-semibold tracking-wide uppercase">{t('audit.eyebrow')}</div>
                    <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                    <p className="text-muted-foreground text-sm">{t('audit.subtitle')}</p>
                </div>

                <div className="rounded-lg border">
                    {/* Filters */}
                    <div className="flex flex-wrap items-center gap-2 border-b p-3">
                        <NativeSelect
                            aria-label={t('audit.filter.month')}
                            value={filters.month ?? ''}
                            onChange={(e) => apply({ month: e.target.value || null })}
                            className="w-44"
                        >
                            <option value="">{t('audit.filter.all_months')}</option>
                            {months.map((m) => (
                                <option key={m} value={m}>
                                    {monthLabel(m)}
                                </option>
                            ))}
                        </NativeSelect>
                        <NativeSelect
                            aria-label={t('audit.filter.person')}
                            value={filters.employee ?? ''}
                            onChange={(e) => apply({ employee: e.target.value ? Number(e.target.value) : null })}
                            className="w-48"
                        >
                            <option value="">{t('audit.filter.all_people')}</option>
                            {employees.map((e) => (
                                <option key={e.id} value={e.id}>
                                    {e.name}
                                </option>
                            ))}
                        </NativeSelect>
                        <div className="flex flex-wrap gap-1">
                            {[...areas, 'all'].map((area) => (
                                <Button key={area} size="sm" variant={filters.area === area ? 'default' : 'outline'} onClick={() => apply({ area })}>
                                    {t(`audit.area.${area}`)}
                                </Button>
                            ))}
                        </div>
                        <form onSubmit={submitSearch} className="relative">
                            <Search className="text-muted-foreground absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder={t('audit.search')}
                                className="w-44 pl-8"
                                aria-label={t('audit.search')}
                            />
                        </form>
                        <Button variant="outline" className="ml-auto" asChild>
                            <a href={exportUrl} download>
                                <Download /> {t('audit.export')}
                            </a>
                        </Button>
                    </div>

                    <div className="hidden overflow-x-auto md:block">
                        <table className="w-full min-w-[900px] text-sm">
                            <thead className="text-muted-foreground text-left text-[11px] tracking-wide uppercase">
                                <tr className="border-b">
                                    <th className="w-36 px-4 py-2.5 font-medium">{t('audit.col.time')}</th>
                                    <th className="w-40 px-4 py-2.5 font-medium">{t('audit.col.user')}</th>
                                    <th className="w-44 px-4 py-2.5 font-medium">{t('audit.col.employee')}</th>
                                    <th className="w-28 px-4 py-2.5 font-medium">{t('audit.col.day')}</th>
                                    <th className="w-44 px-4 py-2.5 font-medium">{t('audit.col.change')}</th>
                                    <th className="px-4 py-2.5 font-medium">{t('audit.col.reason')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {logs.data.map((log, i) => {
                                    const header = dayHeader(log.created_at);
                                    const showHeader = i === 0 || dayHeader(logs.data[i - 1].created_at) !== header;
                                    return (
                                        <Fragment key={log.id}>
                                            {showHeader && (
                                                <tr className="bg-muted/40">
                                                    <td
                                                        colSpan={6}
                                                        className="text-muted-foreground px-4 py-1.5 text-[11px] font-semibold tracking-wide uppercase"
                                                    >
                                                        {header}
                                                    </td>
                                                </tr>
                                            )}
                                            <tr className="hover:bg-muted/30 align-middle">
                                                <td className="text-muted-foreground px-4 py-3 whitespace-nowrap tabular-nums">
                                                    {clock(log.created_at)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className="flex items-center gap-2">
                                                        <Initials name={log.user ?? t('audit.system')} />
                                                        {log.user ?? t('audit.system')}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 font-semibold">{log.employee ?? '—'}</td>
                                                <td className="px-4 py-3 whitespace-nowrap tabular-nums">{day(log)}</td>
                                                <td className="px-4 py-3">
                                                    <Change log={log} codeColors={codeColors} />
                                                </td>
                                                <td className="text-muted-foreground px-4 py-3">{reason(log) ?? '—'}</td>
                                            </tr>
                                        </Fragment>
                                    );
                                })}
                                {logs.data.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="text-muted-foreground px-4 py-10 text-center">
                                            {t('common.no_results')}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* phones: one card per entry, grouped by day */}
                    <ul className="divide-y md:hidden">
                        {logs.data.map((log, i) => {
                            const header = dayHeader(log.created_at);
                            const showHeader = i === 0 || dayHeader(logs.data[i - 1].created_at) !== header;
                            return (
                                <Fragment key={log.id}>
                                    {showHeader && (
                                        <li className="bg-muted/40 text-muted-foreground px-4 py-1.5 text-[11px] font-semibold tracking-wide uppercase">
                                            {header}
                                        </li>
                                    )}
                                    <li className="grid gap-1.5 px-4 py-3 text-sm">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-semibold">{log.employee ?? log.user ?? t('audit.system')}</span>
                                            <span className="text-muted-foreground text-xs tabular-nums">
                                                {day(log)} · {clock(log.created_at)}
                                            </span>
                                        </div>
                                        <Change log={log} codeColors={codeColors} />
                                        {reason(log) && <p className="text-muted-foreground text-xs">{reason(log)}</p>}
                                        <p className="text-muted-foreground text-[11px]">{t('audit.by', { name: log.user ?? t('audit.system') })}</p>
                                    </li>
                                </Fragment>
                            );
                        })}
                        {logs.data.length === 0 && <li className="text-muted-foreground px-4 py-10 text-center text-sm">{t('common.no_results')}</li>}
                    </ul>
                </div>

                {logs.links.length > 3 && (
                    <nav className="flex flex-wrap gap-1">
                        {logs.links.map((link, i) =>
                            link.url ? (
                                <Button key={i} size="sm" variant={link.active ? 'default' : 'outline'} asChild>
                                    <Link href={link.url} preserveScroll dangerouslySetInnerHTML={{ __html: link.label }} />
                                </Button>
                            ) : (
                                <Button key={i} size="sm" variant="outline" disabled dangerouslySetInnerHTML={{ __html: link.label }} />
                            ),
                        )}
                    </nav>
                )}
            </div>
        </AppLayout>
    );
}

function Initials({ name }: { name: string }) {
    const initials = name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase())
        .join('');
    return (
        <span className="bg-primary/10 text-primary inline-flex size-7 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold italic">
            {initials}
        </span>
    );
}

function CodeChip({ code, color }: { code: string | null; color?: string }) {
    if (!code) return <span className="text-muted-foreground px-1">—</span>;
    return (
        <span
            className="inline-flex min-w-9 justify-center rounded-md border px-1.5 py-0.5 text-xs font-semibold"
            style={{ color, borderColor: `${color}55`, background: `${color}18` }}
        >
            {code}
        </span>
    );
}

function Change({ log, codeColors }: { log: Log; codeColors: Record<string, string> }) {
    const { t, formatNumber } = useTranslation();

    if (log.old_code !== null || log.new_code !== null) {
        return (
            <span className="flex items-center gap-1.5">
                <CodeChip code={log.old_code} color={log.old_code ? codeColors[log.old_code] : undefined} />
                <ArrowRight className="text-muted-foreground size-3.5" />
                <CodeChip code={log.new_code} color={log.new_code ? codeColors[log.new_code] : undefined} />
            </span>
        );
    }
    if (log.old_hours !== null || log.new_hours !== null) {
        return (
            <span className="tabular-nums">
                {formatNumber(log.old_hours ?? 0, 2)} h → <b>{formatNumber(log.new_hours ?? 0, 2)} h</b>
            </span>
        );
    }

    // settings / people: verb + changed fields
    const verb = log.action.split('.')[1] ?? log.action;
    return (
        <div className="text-xs">
            <span className={cn('rounded px-1.5 py-0.5 font-medium', 'bg-muted')}>{t(`audit.verb.${verb}`)}</span>
            {/* month-level roster actions: the verb says it all; settings/people: show what changed */}
            {log.description && !log.action.startsWith('Roster.') && !log.action.startsWith('StaffRequest.') && (
                <span className="ml-1.5">{log.description}</span>
            )}
            <Diff oldValues={log.old_values} newValues={log.new_values} />
        </div>
    );
}

/** Field-level old → new for settings / people records. */
function Diff({ oldValues, newValues }: { oldValues: Values; newValues: Values }) {
    const isRecord = (v: Values): v is Record<string, unknown> => v !== null && typeof v === 'object' && !Array.isArray(v);
    if (!isRecord(oldValues) || !isRecord(newValues)) return null;
    const show = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));
    const keys = Object.keys(newValues).filter((k) => show(oldValues[k]) !== show(newValues[k]));

    return (
        <div className="text-muted-foreground mt-1 flex flex-wrap gap-x-3 gap-y-0.5">
            {keys.map((k) => (
                <span key={k}>
                    {k}: <s>{show(oldValues[k])}</s> → <span className="text-foreground">{show(newValues[k])}</span>
                </span>
            ))}
        </div>
    );
}
