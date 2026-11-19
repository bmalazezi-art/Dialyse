import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type Values = Record<string, unknown> | unknown[] | null;

interface Log {
    id: number;
    created_at: string;
    user: string | null;
    action: string;
    description: string | null;
    old_values: Values;
    new_values: Values;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

interface Props {
    logs: Paginated<Log>;
    filters: { area: string | null; search: string };
    areas: string[];
}

const ACTION_TONE: Record<string, string> = {
    created: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300',
    updated: 'bg-primary/10 text-primary',
    deleted: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    swapped: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    published: 'bg-primary text-primary-foreground',
};

export default function AuditLogIndex({ logs, filters, areas }: Props) {
    const { t, locale } = useTranslation();
    const [search, setSearch] = useState(filters.search);
    const title = t('nav.audit_log');

    const apply = (next: Partial<Props['filters']>) =>
        router.get(route('audit-log.index'), { ...filters, ...next }, { preserveState: true, preserveScroll: true, replace: true });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        apply({ search });
    };

    const formatTime = (iso: string) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));

    return (
        <AppLayout breadcrumbs={[{ title, href: '/audit-log' }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="mr-auto text-xl font-semibold tracking-tight">{title}</h1>
                    <div className="flex gap-1">
                        {[null, ...areas].map((area) => (
                            <Button
                                key={area ?? 'all'}
                                size="sm"
                                variant={filters.area === area ? 'default' : 'outline'}
                                onClick={() => apply({ area })}
                            >
                                {t(`audit.area.${area ?? 'all'}`)}
                            </Button>
                        ))}
                    </div>
                    <form onSubmit={submit} className="relative">
                        <Search className="text-muted-foreground absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder={t('audit.search')}
                            className="w-56 pl-8"
                            aria-label={t('audit.search')}
                        />
                    </form>
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full min-w-[720px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="w-44 px-3 py-2.5 font-medium">{t('audit.col.time')}</th>
                                <th className="w-40 px-3 py-2.5 font-medium">{t('audit.col.user')}</th>
                                <th className="w-28 px-3 py-2.5 font-medium">{t('audit.col.action')}</th>
                                <th className="px-3 py-2.5 font-medium">{t('audit.col.change')}</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {logs.data.map((log) => {
                                const verb = log.action.split('.')[1] ?? log.action;
                                return (
                                    <tr key={log.id} className="align-top">
                                        <td className="text-muted-foreground px-3 py-2 tabular-nums">{formatTime(log.created_at)}</td>
                                        <td className="px-3 py-2">{log.user ?? t('audit.system')}</td>
                                        <td className="px-3 py-2">
                                            <span className={cn('rounded px-1.5 py-0.5 text-xs font-medium', ACTION_TONE[verb] ?? 'bg-muted')}>
                                                {t(`audit.verb.${verb}`)}
                                            </span>
                                        </td>
                                        <td className="px-3 py-2">
                                            <div>{log.description}</div>
                                            <Diff oldValues={log.old_values} newValues={log.new_values} />
                                        </td>
                                    </tr>
                                );
                            })}
                            {logs.data.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="text-muted-foreground px-3 py-8 text-center">
                                        {t('common.no_results')}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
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

/** Field-level old → new for flat records (people, codes, cells). */
function Diff({ oldValues, newValues }: { oldValues: Values; newValues: Values }) {
    const isRecord = (v: Values): v is Record<string, unknown> => v !== null && typeof v === 'object' && !Array.isArray(v);
    if (!isRecord(oldValues) || !isRecord(newValues)) return null;

    const show = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));
    const keys = Object.keys(newValues).filter((k) => show(oldValues[k]) !== show(newValues[k]));
    if (keys.length === 0 || keys.includes('a')) return null;

    return (
        <div className="text-muted-foreground mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs">
            {keys.map((k) => (
                <span key={k}>
                    {k}: <s>{show(oldValues[k])}</s> → <span className="text-foreground">{show(newValues[k])}</span>
                </span>
            ))}
        </div>
    );
}
