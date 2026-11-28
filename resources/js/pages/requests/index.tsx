import { InitialsAvatar } from '@/components/initials-avatar';
import InputError from '@/components/input-error';
import { RequestDialog, type RequestFormOptions } from '@/components/requests/request-dialog';
import { type RequestStatus, type RequestType, StatusBadge, useDateRange } from '@/components/requests/request-meta';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    ArrowRight,
    CalendarHeart,
    CalendarOff,
    Check,
    CheckCircle2,
    Inbox,
    MessageSquarePlus,
    Palmtree,
    PartyPopper,
    Plus,
    X,
    XCircle,
} from 'lucide-react';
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

type Cell = { code: string; color: string; text?: string } | null;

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
    current?: { date: string; mine: Cell; partner: Cell; after: Cell }[];
}

type Props =
    | { mode: 'admin'; status: 'open' | 'decided'; counts: { open: number; approved: number; rejected: number }; requests: StaffRequestRow[] }
    | ({ mode: 'staff'; requests: StaffRequestRow[] } & RequestFormOptions);

/** Icon and colour per request type – used everywhere a request is shown. */
const TYPE_STYLE: Record<RequestType, { icon: React.ElementType; tone: string }> = {
    wish_work: { icon: CalendarHeart, tone: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300' },
    wish_off: { icon: CalendarOff, tone: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' },
    vacation: { icon: Palmtree, tone: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' },
    swap: { icon: ArrowLeftRight, tone: 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300' },
};
const TYPES: RequestType[] = ['wish_work', 'wish_off', 'vacation', 'swap'];

export default function RequestsIndex(props: Props) {
    const { t } = useTranslation();
    const title = props.mode === 'admin' ? t('nav.requests') : t('nav.my_requests');

    return (
        <AppLayout breadcrumbs={[{ title, href: '/requests' }]}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-5 p-4 md:p-6">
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
            <div className="flex items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    <p className="text-muted-foreground text-sm">{t('request.staff_subtitle')}</p>
                </div>
                <Button onClick={() => setOpen(true)}>
                    <Plus /> {t('request.new')}
                </Button>
            </div>
            <div className="grid gap-3">
                {requests.map((r) => (
                    <RequestCard key={r.id} request={r} showEmployee={false}>
                        {r.status === 'open' && (
                            <div className="flex justify-end border-t pt-3">
                                <Button variant="ghost" size="sm" onClick={() => withdraw(r)} className="text-muted-foreground hover:text-red-700">
                                    <X /> {t('request.withdraw')}
                                </Button>
                            </div>
                        )}
                    </RequestCard>
                ))}
                {requests.length === 0 && (
                    <EmptyState icon={Inbox} title={t('request.none')} text={t('request.none_hint')}>
                        <Button variant="outline" onClick={() => setOpen(true)}>
                            <Plus /> {t('request.new')}
                        </Button>
                    </EmptyState>
                )}
            </div>
            <RequestDialog open={open} onClose={() => setOpen(false)} shiftOptions={shiftOptions} colleagues={colleagues} />
        </>
    );
}

/* ---------- Admin ---------- */

function AdminInbox({ status, counts, requests, title }: Extract<Props, { mode: 'admin' }> & { title: string }) {
    const { t } = useTranslation();
    const [type, setType] = useState<RequestType | 'all'>('all');
    const visible = type === 'all' ? requests : requests.filter((r) => r.type === type);

    return (
        <>
            <div>
                <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                <p className="text-muted-foreground text-sm">{t('request.admin_subtitle')}</p>
            </div>

            {/* Stats + tabs */}
            <div className="grid grid-cols-3 gap-3">
                <StatLink
                    href={route('requests.index')}
                    active={status === 'open'}
                    icon={Inbox}
                    label={t('request.tab.open')}
                    value={counts.open}
                    tone="text-amber-600"
                />
                <StatLink
                    href={route('requests.index', { status: 'decided' })}
                    active={status === 'decided'}
                    icon={CheckCircle2}
                    label={t('request.stat.approved')}
                    value={counts.approved}
                    tone="text-green-600"
                />
                <StatLink
                    href={route('requests.index', { status: 'decided' })}
                    active={false}
                    icon={XCircle}
                    label={t('request.stat.rejected')}
                    value={counts.rejected}
                    tone="text-red-600"
                />
            </div>

            {/* Type filter */}
            {requests.length > 0 && (
                <div className="flex flex-wrap gap-1.5">
                    {(['all', ...TYPES] as const).map((key) => {
                        const n = key === 'all' ? requests.length : requests.filter((r) => r.type === key).length;
                        if (key !== 'all' && n === 0) return null;
                        return (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setType(key)}
                                className={cn(
                                    'rounded-full border px-3 py-1 text-sm transition-colors',
                                    type === key ? 'bg-foreground text-background border-foreground' : 'hover:bg-muted',
                                )}
                            >
                                {key === 'all' ? t('request.filter.all') : t(`request.type.${key}`)} <span className="opacity-60">{n}</span>
                            </button>
                        );
                    })}
                </div>
            )}

            <div className="grid gap-3">
                {visible.map((r) => (
                    <RequestCard key={r.id} request={r} showEmployee>
                        {r.status === 'open' && <DecisionForm request={r} />}
                    </RequestCard>
                ))}
                {visible.length === 0 &&
                    (status === 'open' ? (
                        <EmptyState icon={PartyPopper} title={t('request.inbox_empty')} text={t('request.inbox_empty_hint')} />
                    ) : (
                        <EmptyState icon={Inbox} title={t('request.none')} />
                    ))}
            </div>
        </>
    );
}

function StatLink({
    href,
    active,
    icon: Icon,
    label,
    value,
    tone,
}: {
    href: string;
    active: boolean;
    icon: React.ElementType;
    label: string;
    value: number;
    tone: string;
}) {
    return (
        <Link
            href={href}
            preserveScroll
            className={cn('rounded-xl border p-3 transition-colors sm:p-4', active ? 'border-primary ring-primary/20 ring-2' : 'hover:bg-muted/40')}
        >
            <div className="text-muted-foreground flex items-center gap-1.5 text-xs font-medium">
                <Icon className={cn('size-4', tone)} /> <span className="truncate">{label}</span>
            </div>
            <div className="mt-1 text-2xl font-semibold tabular-nums">{value}</div>
        </Link>
    );
}

function DecisionForm({ request }: { request: StaffRequestRow }) {
    const { t } = useTranslation();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [comment, setComment] = useState('');
    const [showComment, setShowComment] = useState(false);
    const [busy, setBusy] = useState(false);

    const decide = (action: 'approve' | 'reject') =>
        router.post(
            route(`requests.${action}`, request.id),
            { comment: comment || null },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <div className="grid gap-2 border-t pt-3">
            {showComment ? (
                <textarea
                    rows={2}
                    autoFocus
                    value={comment}
                    onChange={(e) => setComment(e.target.value)}
                    placeholder={t('request.comment_placeholder')}
                    aria-label={t('request.comment')}
                    className="border-input bg-background focus-visible:ring-ring/50 rounded-md border px-3 py-2 text-sm outline-none focus-visible:ring-[3px]"
                />
            ) : null}
            <InputError message={errors.swap} />
            <div className="flex flex-wrap items-center gap-2">
                {!showComment && (
                    <Button variant="ghost" size="sm" onClick={() => setShowComment(true)} className="text-muted-foreground">
                        <MessageSquarePlus /> {t('request.add_comment')}
                    </Button>
                )}
                <div className="ml-auto flex gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => decide('reject')}
                        disabled={busy}
                        className="hover:border-red-300 hover:text-red-700"
                    >
                        <X /> {t('request.reject')}
                    </Button>
                    <Button size="sm" onClick={() => decide('approve')} disabled={busy}>
                        <Check /> {t('request.approve')}
                    </Button>
                </div>
            </div>
        </div>
    );
}

/* ---------- Shared ---------- */

function DateTile({ iso }: { iso: string }) {
    const { locale } = useTranslation();
    const d = new Date(`${iso}T00:00:00`);
    return (
        <div className="flex w-14 shrink-0 flex-col overflow-hidden rounded-lg border text-center">
            <span className="bg-primary text-primary-foreground py-0.5 text-[10px] font-semibold uppercase">
                {new Intl.DateTimeFormat(locale, { month: 'short' }).format(d)}
            </span>
            <span className="pt-1 text-xl leading-none font-semibold tabular-nums">{d.getDate()}</span>
            <span className="text-muted-foreground pb-1 text-[10px]">{new Intl.DateTimeFormat(locale, { weekday: 'short' }).format(d)}</span>
        </div>
    );
}

function Chip({ cell }: { cell: Cell }) {
    if (!cell)
        return (
            <span className="text-muted-foreground inline-flex h-5 min-w-8 items-center justify-center rounded border border-dashed px-1 text-[10px]">
                —
            </span>
        );
    return (
        <span
            className="inline-flex h-5 min-w-8 items-center justify-center rounded px-1 text-[10px] font-semibold"
            style={{ background: cell.color, color: cell.text ?? '#FFFFFF' }}
        >
            {cell.code}
        </span>
    );
}

/** What the roster would look like after approval (only for open requests). */
function Changes({ request }: { request: StaffRequestRow }) {
    const { t, locale } = useTranslation();
    const days = request.current ?? [];
    if (days.length === 0) return null;

    const short = (iso: string) =>
        new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(`${iso}T00:00:00`));
    return (
        <div className="bg-muted/40 rounded-lg p-2.5">
            <div className="text-muted-foreground mb-1.5 text-[11px] font-semibold tracking-wide uppercase">{t('request.changes')}</div>
            <ul className="grid gap-1 sm:grid-cols-2">
                {days.map((d) => (
                    <li key={d.date} className="flex items-center gap-2 text-xs">
                        <span className="text-muted-foreground w-20 tabular-nums">{short(d.date)}</span>
                        <Chip cell={d.mine} />
                        <ArrowRight className="text-muted-foreground size-3" />
                        <Chip cell={d.after} />
                        {request.type === 'swap' && request.swap_with && (
                            <span className="text-muted-foreground truncate">
                                ({request.swap_with.split(' ')[0]}: <Chip cell={d.partner} /> → <Chip cell={d.mine} />)
                            </span>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}

function useTimeAgo() {
    const { locale } = useTranslation();
    const rtf = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    return (iso: string) => {
        const minutes = Math.round((new Date(iso).getTime() - Date.now()) / 60000);
        if (Math.abs(minutes) < 60) return rtf.format(minutes, 'minute');
        const hours = Math.round(minutes / 60);
        if (Math.abs(hours) < 24) return rtf.format(hours, 'hour');
        return rtf.format(Math.round(hours / 24), 'day');
    };
}

function RequestCard({ request: r, showEmployee, children }: { request: StaffRequestRow; showEmployee: boolean; children?: React.ReactNode }) {
    const { t, locale } = useTranslation();
    const range = useDateRange();
    const ago = useTimeAgo();
    const style = TYPE_STYLE[r.type];
    const Icon = style.icon;
    const shortDate = (iso: string) => new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit' }).format(new Date(`${iso}T00:00:00`));

    return (
        <article className={cn('grid gap-3 rounded-xl border p-4', r.status !== 'open' && 'bg-muted/20')}>
            <div className="flex items-start gap-3">
                <DateTile iso={r.start_date} />
                <div className="min-w-0 flex-1 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium', style.tone)}>
                            <Icon className="size-3.5" /> {t(`request.type.${r.type}`)}
                        </span>
                        <StatusBadge status={r.status} />
                        <span className="text-muted-foreground ml-auto text-xs">{t('request.submitted', { ago: ago(r.created_at) })}</span>
                    </div>
                    {showEmployee && (
                        <div className="flex items-center gap-2 pt-0.5">
                            <InitialsAvatar name={r.employee.name} />
                            <span className="font-semibold">{r.employee.name}</span>
                            {r.swap_with && (
                                <>
                                    <ArrowLeftRight className="text-muted-foreground size-4" />
                                    <InitialsAvatar name={r.swap_with} />
                                    <span className="font-semibold">{r.swap_with}</span>
                                </>
                            )}
                        </div>
                    )}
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
                        {!showEmployee && r.swap_with && (
                            <span className="text-muted-foreground"> · {t('request.swap_with_name', { name: r.swap_with })}</span>
                        )}
                    </div>
                </div>
            </div>

            {r.message && (
                <p className="bg-muted/50 text-muted-foreground relative rounded-lg px-3 py-2 text-sm italic before:absolute before:-top-1.5 before:left-6 before:size-3 before:rotate-45 before:bg-inherit">
                    „{r.message}“
                </p>
            )}

            {r.status === 'open' && <Changes request={r} />}

            {(r.warnings?.length ?? 0) > 0 && (
                <div className="grid gap-1 rounded-lg border border-amber-300 bg-amber-50 p-2.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    {r.warnings!.map((w, i) => (
                        <div key={i} className="flex items-center gap-1.5 font-medium">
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
                </div>
            )}

            {r.status !== 'open' && (
                <p className="text-muted-foreground flex flex-wrap items-center gap-1.5 text-xs">
                    {r.status === 'approved' ? <CheckCircle2 className="size-3.5 text-green-600" /> : <XCircle className="size-3.5 text-red-600" />}
                    {t('request.decided_by', { name: r.decided_by ?? '—' })}
                    {r.decided_at && <span>· {ago(r.decided_at)}</span>}
                    {r.admin_comment && <span className="text-foreground">· „{r.admin_comment}“</span>}
                </p>
            )}

            {children}
        </article>
    );
}

function EmptyState({ icon: Icon, title, text, children }: { icon: React.ElementType; title: string; text?: string; children?: React.ReactNode }) {
    return (
        <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed p-10 text-center">
            <span className="bg-primary/10 text-primary flex size-12 items-center justify-center rounded-full">
                <Icon className="size-6" />
            </span>
            <p className="font-medium">{title}</p>
            {text && <p className="text-muted-foreground max-w-sm text-sm">{text}</p>}
            {children}
        </div>
    );
}
