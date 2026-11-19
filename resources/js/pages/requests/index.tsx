import InputError from '@/components/input-error';
import { RequestDialog, type RequestFormOptions } from '@/components/requests/request-dialog';
import { type RequestStatus, type RequestType, StatusBadge, useDateRange } from '@/components/requests/request-meta';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Check, Inbox, Plus, X } from 'lucide-react';
import { useState } from 'react';

interface Warning {
    type: 'understaffed' | 'vacation_exceeded' | 'swap_missing';
    date?: string;
    group?: 'early' | 'late';
    have?: number;
    need?: number;
    requested?: number;
    left?: number;
}

interface StaffRequestRow {
    id: number;
    employee: { id: number; name: string };
    type: RequestType;
    start_date: string;
    end_date: string;
    vacation_days: number | null;
    shift_code: { code: string; label: string; color: string } | null;
    swap_with: string | null;
    message: string | null;
    status: RequestStatus;
    admin_comment: string | null;
    decided_by: string | null;
    decided_at: string | null;
    created_at: string;
    warnings?: Warning[];
}

type Props =
    | { mode: 'admin'; status: 'open' | 'decided'; counts: { open: number }; requests: StaffRequestRow[] }
    | ({ mode: 'staff'; requests: StaffRequestRow[] } & RequestFormOptions);

export default function RequestsIndex(props: Props) {
    const { t } = useTranslation();
    const title = props.mode === 'admin' ? t('nav.requests') : t('nav.my_requests');

    return (
        <AppLayout breadcrumbs={[{ title, href: '/requests' }]}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4 md:p-6">
                {props.mode === 'admin' ? <AdminInbox {...props} title={title} /> : <StaffRequests {...props} title={title} />}
            </div>
        </AppLayout>
    );
}

/* ---------- Staff ---------- */

function StaffRequests({ requests, shiftOptions, colleagues, title }: Extract<Props, { mode: 'staff' }> & { title: string }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);

    const withdraw = (r: StaffRequestRow) => {
        if (confirm(t('request.confirm_withdraw'))) router.delete(route('requests.destroy', r.id), { preserveScroll: true });
    };

    return (
        <>
            <div className="flex items-center justify-between gap-3">
                <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                <Button onClick={() => setOpen(true)}>
                    <Plus /> {t('request.new')}
                </Button>
            </div>
            <div className="grid gap-3">
                {requests.map((r) => (
                    <RequestCard key={r.id} request={r} showEmployee={false}>
                        {r.status === 'open' && (
                            <Button variant="ghost" size="sm" onClick={() => withdraw(r)}>
                                {t('request.withdraw')}
                            </Button>
                        )}
                    </RequestCard>
                ))}
                {requests.length === 0 && <EmptyState text={t('request.none')} />}
            </div>
            <RequestDialog open={open} onClose={() => setOpen(false)} shiftOptions={shiftOptions} colleagues={colleagues} />
        </>
    );
}

/* ---------- Admin ---------- */

function AdminInbox({ status, counts, requests, title }: Extract<Props, { mode: 'admin' }> & { title: string }) {
    const { t } = useTranslation();

    return (
        <>
            <div className="flex flex-wrap items-center gap-3">
                <h1 className="mr-auto text-xl font-semibold tracking-tight">{title}</h1>
                <div className="flex gap-1">
                    <Button size="sm" variant={status === 'open' ? 'default' : 'outline'} asChild>
                        <Link href={route('requests.index')} preserveScroll>
                            {t('request.tab.open')} ({counts.open})
                        </Link>
                    </Button>
                    <Button size="sm" variant={status === 'decided' ? 'default' : 'outline'} asChild>
                        <Link href={route('requests.index', { status: 'decided' })} preserveScroll>
                            {t('request.tab.decided')}
                        </Link>
                    </Button>
                </div>
            </div>
            <div className="grid gap-3">
                {requests.map((r) => (
                    <RequestCard key={r.id} request={r} showEmployee>
                        {r.status === 'open' && <DecisionForm request={r} />}
                    </RequestCard>
                ))}
                {requests.length === 0 && <EmptyState text={status === 'open' ? t('request.inbox_empty') : t('request.none')} />}
            </div>
        </>
    );
}

function DecisionForm({ request }: { request: StaffRequestRow }) {
    const { t } = useTranslation();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [comment, setComment] = useState('');
    const [busy, setBusy] = useState(false);

    const decide = (action: 'approve' | 'reject') =>
        router.post(
            route(`requests.${action}`, request.id),
            { comment: comment || null },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <div className="grid w-full gap-2 sm:w-72">
            <textarea
                rows={2}
                value={comment}
                onChange={(e) => setComment(e.target.value)}
                placeholder={t('request.comment_placeholder')}
                aria-label={t('request.comment')}
                className="border-input bg-background rounded-md border px-2 py-1.5 text-sm"
            />
            <InputError message={errors.swap} />
            <div className="flex justify-end gap-2">
                <Button size="sm" variant="outline" onClick={() => decide('reject')} disabled={busy}>
                    <X /> {t('request.reject')}
                </Button>
                <Button size="sm" onClick={() => decide('approve')} disabled={busy}>
                    <Check /> {t('request.approve')}
                </Button>
            </div>
        </div>
    );
}

/* ---------- Shared ---------- */

function RequestCard({ request: r, showEmployee, children }: { request: StaffRequestRow; showEmployee: boolean; children?: React.ReactNode }) {
    const { t, locale } = useTranslation();
    const range = useDateRange();
    const shortDate = (iso: string) => new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit' }).format(new Date(`${iso}T00:00:00`));

    return (
        <div className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-start">
            <div className="min-w-0 flex-1 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    {showEmployee && <span className="font-semibold">{r.employee.name}</span>}
                    <span className={cn('text-sm', showEmployee ? 'text-muted-foreground' : 'font-semibold')}>{t(`request.type.${r.type}`)}</span>
                    <StatusBadge status={r.status} />
                </div>
                <div className="text-sm">
                    {range(r.start_date, r.end_date)}
                    {r.vacation_days !== null && (
                        <span className="text-muted-foreground"> · {t('request.vacation_days', { count: r.vacation_days })}</span>
                    )}
                    {r.shift_code && (
                        <span className="ml-2 rounded px-1.5 py-0.5 text-xs font-semibold text-white" style={{ background: r.shift_code.color }}>
                            {r.shift_code.code}
                        </span>
                    )}
                    {r.swap_with && <span className="text-muted-foreground"> · {t('request.swap_with_name', { name: r.swap_with })}</span>}
                </div>
                {r.message && <p className="text-muted-foreground text-sm italic">“{r.message}”</p>}

                {r.warnings?.map((w, i) => (
                    <div key={i} className="flex items-center gap-1.5 text-xs font-medium text-amber-700 dark:text-amber-400">
                        <AlertTriangle className="size-3.5 shrink-0" />
                        {w.type === 'understaffed' &&
                            t('request.warn.understaffed', {
                                group: t(`shift_group.${w.group}`),
                                date: shortDate(w.date!),
                                have: w.have!,
                                need: w.need!,
                            })}
                        {w.type === 'vacation_exceeded' && t('request.warn.vacation', { requested: w.requested!, left: w.left! })}
                        {w.type === 'swap_missing' && t('request.warn.swap_missing')}
                    </div>
                ))}

                {r.status !== 'open' && (
                    <p className="text-muted-foreground text-xs">
                        {t('request.decided_by', { name: r.decided_by ?? '—' })}
                        {r.admin_comment && <> · “{r.admin_comment}”</>}
                    </p>
                )}
            </div>
            {children}
        </div>
    );
}

function EmptyState({ text }: { text: string }) {
    return (
        <div className="text-muted-foreground flex flex-col items-center gap-2 rounded-lg border border-dashed p-10 text-sm">
            <Inbox className="size-6" />
            {text}
        </div>
    );
}
