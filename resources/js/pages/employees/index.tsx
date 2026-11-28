import { FormField, NativeSelect } from '@/components/form-field';
import { InitialsAvatar } from '@/components/initials-avatar';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Briefcase,
    Building2,
    CalendarDays,
    CalendarOff,
    UserCheck,
    Droplets,
    Eye,
    EyeOff,
    FileText,
    Gauge,
    GraduationCap,
    HeartHandshake,
    Hospital,
    KeyRound,
    Mail,
    MailCheck,
    MapPin,
    MoreHorizontal,
    Pencil,
    Plus,
    Power,
    Search,
    Send,
    ShieldCheck,
    Star,
    Stethoscope,
    UserPlus,
    Users,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useMemo, useState } from 'react';

type AccessRole = 'admin' | 'doctor' | 'staff';
type EmployeeRole = 'nurse' | 'trainee';

interface Member {
    id: number;
    first_name: string;
    last_name: string;
    email: string;
    access_role: AccessRole;
    account_status: 'active' | 'invited' | 'password';
    invited_at: string | null;
    in_roster: boolean;
    employee_id: number | null;
    role: EmployeeRole | null;
    employment_pct: number | null;
    vacation_days_per_year: number | null;
    opening_balance: number | null;
    is_core: boolean;
    can_lead: boolean;
    can_work_ege: boolean;
    ege_only: boolean;
    can_do_pd: boolean;
    can_work_slk: boolean;
    slk_only: boolean;
    /** fixed days off every week, ISO weekdays (1 = Monday) */
    free_weekdays: number[];
    /** fixed office days every week (B), ISO weekdays */
    office_weekdays: number[];
    /** "Arbeitet zusammen mit" (employee id), e.g. a couple */
    work_with_id: number | null;
    active: boolean;
}

interface Props {
    members: Member[];
    fullTimeWeeklyHours: number;
}

type MemberForm = {
    first_name: string;
    last_name: string;
    email: string;
    access_role: AccessRole;
    password: string;
    send_invite: boolean;
    in_roster: boolean;
    role: EmployeeRole;
    employment_pct: number | string;
    vacation_days_per_year: number | string;
    opening_balance: number | string;
    is_core: boolean;
    can_lead: boolean;
    can_work_ege: boolean;
    ege_only: boolean;
    can_do_pd: boolean;
    can_work_slk: boolean;
    slk_only: boolean;
    free_weekdays: number[];
    office_weekdays: number[];
    work_with_id: string;
    active: boolean;
};

const emptyForm: MemberForm = {
    first_name: '',
    last_name: '',
    email: '',
    access_role: 'staff',
    password: '',
    send_invite: true,
    in_roster: true,
    role: 'nurse',
    employment_pct: 100,
    vacation_days_per_year: 30,
    opening_balance: 0,
    is_core: false,
    can_lead: false,
    can_work_ege: false,
    ege_only: false,
    can_do_pd: false,
    can_work_slk: false,
    slk_only: false,
    free_weekdays: [],
    office_weekdays: [],
    work_with_id: '',
    active: true,
};

const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

const accessTone: Record<AccessRole, string> = {
    admin: 'bg-primary/10 text-primary',
    doctor: 'bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300',
    staff: 'bg-muted text-muted-foreground',
};

type Filter = 'all' | 'core' | 'nurse' | 'trainee' | 'part_time' | 'ege' | 'accounts' | 'inactive';

const FILTERS: { key: Filter; test: (m: Member) => boolean }[] = [
    { key: 'all', test: (m) => m.in_roster && m.active },
    { key: 'core', test: (m) => m.in_roster && m.active && m.is_core },
    { key: 'nurse', test: (m) => m.in_roster && m.active && m.role === 'nurse' },
    { key: 'trainee', test: (m) => m.in_roster && m.active && m.role === 'trainee' },
    { key: 'part_time', test: (m) => m.in_roster && m.active && (m.employment_pct ?? 100) < 100 },
    { key: 'ege', test: (m) => m.in_roster && m.active && m.can_work_ege },
    { key: 'accounts', test: (m) => !m.in_roster },
    { key: 'inactive', test: (m) => m.in_roster && !m.active },
];

export default function EmployeesIndex({ members, fullTimeWeeklyHours }: Props) {
    const { t, formatNumber } = useTranslation();
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState<Filter>('all');
    const [editing, setEditing] = useState<Member | 'new' | null>(null);

    const team = members.filter((m) => m.in_roster && m.active);
    const partnerName = (m: Member) => {
        const p = m.work_with_id ? members.find((x) => x.employee_id === m.work_with_id) : null;
        return p ? `${p.first_name} ${p.last_name}` : null;
    };
    const fte = team.reduce((sum, m) => sum + (m.employment_pct ?? 0) / 100, 0);
    const invited = members.filter((m) => m.account_status === 'invited').length;
    const staffLogin = useStaffLogin();

    const visible = useMemo(() => {
        const q = query.trim().toLowerCase();
        const test = FILTERS.find((f) => f.key === filter)!.test;
        return members.filter((m) => test(m) && (q === '' || `${m.first_name} ${m.last_name} ${m.email}`.toLowerCase().includes(q)));
    }, [members, query, filter]);

    const invite = (m: Member) => {
        if (confirm(t('employees.confirm_invite', { email: m.email }))) router.post(route('employees.invite', m.id), {}, { preserveScroll: true });
    };

    const title = t('nav.employees');

    return (
        <AppLayout breadcrumbs={[{ title, href: '/employees' }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                        <p className="text-muted-foreground text-sm">{t('employees.subtitle')}</p>
                    </div>
                    <Button onClick={() => setEditing('new')}>
                        <Plus /> {t('employees.add')}
                    </Button>
                </div>

                {/* Team at a glance */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-6">
                    <Stat icon={Users} label={t('employees.stat.team')} value={team.length} />
                    <Stat
                        icon={Gauge}
                        label={t('employees.stat.fte')}
                        value={formatNumber(fte, 1)}
                        hint={t('employees.stat.fte_hint', { hours: formatNumber(fte * fullTimeWeeklyHours, 0) })}
                    />
                    <Stat icon={Star} label={t('employees.stat.core')} value={team.filter((m) => m.is_core).length} />
                    <Stat icon={GraduationCap} label={t('employees.stat.trainees')} value={team.filter((m) => m.role === 'trainee').length} />
                    <Stat icon={Building2} label={t('employees.stat.ege')} value={team.filter((m) => m.can_work_ege).length} />
                    {staffLogin ? (
                        <Stat icon={MailCheck} label={t('employees.stat.invited')} value={invited} highlight={invited > 0} />
                    ) : (
                        <Stat icon={Droplets} label={t('employees.stat.pd')} value={team.filter((m) => m.can_do_pd).length} />
                    )}
                </div>

                {/* Filters + search */}
                <div className="flex flex-wrap items-center gap-2">
                    <div className="flex flex-wrap gap-1.5">
                        {FILTERS.map(({ key, test }) => {
                            const n = members.filter(test).length;
                            if (n === 0 && key !== 'all') return null;
                            return (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => setFilter(key)}
                                    className={cn(
                                        'rounded-full border px-3 py-1 text-sm transition-colors',
                                        filter === key ? 'bg-foreground text-background border-foreground' : 'hover:bg-muted',
                                    )}
                                >
                                    {t(`employees.filter.${key}`)} <span className="opacity-60">{n}</span>
                                </button>
                            );
                        })}
                    </div>
                    <label className="relative ml-auto w-full sm:w-64">
                        <Search className="text-muted-foreground absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                        <Input
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder={t('employees.search')}
                            className="pl-8"
                            aria-label={t('employees.search')}
                        />
                    </label>
                </div>

                {/* Desktop table */}
                <div className="hidden overflow-x-auto rounded-xl border md:block">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground border-b text-left text-[11px] tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-2.5 font-medium">{t('employees.col.name')}</th>
                                <th className="px-4 py-2.5 font-medium">{t('employees.col.employment')}</th>
                                <th className="hidden px-4 py-2.5 text-right font-medium xl:table-cell">{t('employees.col.vacation')}</th>
                                <th className="hidden px-4 py-2.5 text-right font-medium xl:table-cell">{t('employees.col.opening_balance')}</th>
                                <th className="px-4 py-2.5 font-medium">{t('employees.col.planning')}</th>
                                <th className="w-12 px-2 py-2.5" />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {visible.map((m) => (
                                <tr
                                    key={m.id}
                                    onClick={() => setEditing(m)}
                                    className={cn('hover:bg-muted/40 cursor-pointer', !m.active && 'opacity-50')}
                                >
                                    <td className="px-4 py-3">
                                        <PersonCell member={m} />
                                    </td>
                                    <td className="px-4 py-3">
                                        {m.employment_pct !== null ? (
                                            <Employment pct={m.employment_pct} hours={(fullTimeWeeklyHours * m.employment_pct) / 100} />
                                        ) : (
                                            <span className="text-muted-foreground">—</span>
                                        )}
                                    </td>
                                    <td className="hidden px-4 py-3 text-right tabular-nums xl:table-cell">
                                        {m.vacation_days_per_year !== null
                                            ? t('employees.days', { count: formatNumber(m.vacation_days_per_year) })
                                            : '—'}
                                    </td>
                                    <td className="hidden px-4 py-3 text-right tabular-nums xl:table-cell">
                                        <Balance value={m.opening_balance} />
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badges member={m} partner={partnerName(m)} />
                                    </td>
                                    <td className="px-2 py-3 text-right" onClick={(e) => e.stopPropagation()}>
                                        <RowMenu member={m} onEdit={() => setEditing(m)} onInvite={() => invite(m)} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {visible.length === 0 && <p className="text-muted-foreground px-4 py-10 text-center text-sm">{t('common.no_results')}</p>}
                </div>

                {/* Phone cards */}
                <ul className="grid gap-2 md:hidden">
                    {visible.map((m) => (
                        <li key={m.id} className={cn('rounded-xl border p-3', !m.active && 'opacity-50')}>
                            <div className="flex items-start gap-2">
                                <button type="button" className="min-w-0 flex-1 text-left" onClick={() => setEditing(m)}>
                                    <PersonCell member={m} />
                                </button>
                                <RowMenu member={m} onEdit={() => setEditing(m)} onInvite={() => invite(m)} />
                            </div>
                            {m.in_roster && (
                                <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
                                    {m.employment_pct !== null && (
                                        <Employment pct={m.employment_pct} hours={(fullTimeWeeklyHours * m.employment_pct) / 100} />
                                    )}
                                    <Badges member={m} partner={partnerName(m)} />
                                </div>
                            )}
                        </li>
                    ))}
                    {visible.length === 0 && <li className="text-muted-foreground py-10 text-center text-sm">{t('common.no_results')}</li>}
                </ul>
            </div>

            {editing !== null && (
                <MemberDialog
                    key={editing === 'new' ? 'new' : editing.id}
                    member={editing === 'new' ? null : editing}
                    colleagues={team}
                    fullTimeWeeklyHours={fullTimeWeeklyHours}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function Stat({
    icon: Icon,
    label,
    value,
    hint,
    highlight = false,
}: {
    icon: React.ElementType;
    label: string;
    value: React.ReactNode;
    hint?: string;
    highlight?: boolean;
}) {
    return (
        <div
            className={cn('min-w-0 rounded-xl border p-3', highlight && 'border-amber-300 bg-amber-50/60 dark:border-amber-800 dark:bg-amber-950/40')}
        >
            <div className="text-muted-foreground flex items-center gap-1.5 text-xs font-medium">
                <Icon className="size-3.5 shrink-0" /> <span className="truncate">{label}</span>
            </div>
            <div className="mt-1 text-xl font-semibold tabular-nums">{value}</div>
            {hint && <div className="text-muted-foreground truncate text-[11px]">{hint}</div>}
        </div>
    );
}

function PersonCell({ member: m }: { member: Member }) {
    const { t } = useTranslation();
    const login = useStaffLogin() || m.access_role === 'admin';
    const name = `${m.first_name} ${m.last_name}`;
    return (
        <div className="flex min-w-0 items-center gap-3">
            <InitialsAvatar name={name} trainee={m.role === 'trainee'} size="lg" />
            <div className="min-w-0">
                <div className="flex items-center gap-1.5 font-medium">
                    <span className="truncate">{name}</span>
                    {m.is_core && <Star className="size-3.5 shrink-0 fill-amber-400 text-amber-400" aria-label={t('employees.core')} />}
                </div>
                <div className="text-muted-foreground flex min-w-0 items-center gap-1.5 text-xs">
                    <span className="truncate">{login ? m.email : t('employees.no_login')}</span>
                    {m.account_status === 'invited' && (
                        <span className="shrink-0 rounded bg-amber-100 px-1.5 text-[10px] font-medium text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                            {t('employees.status.invited')}
                        </span>
                    )}
                </div>
            </div>
        </div>
    );
}

function Employment({ pct, hours }: { pct: number; hours: number }) {
    const { t, formatNumber } = useTranslation();
    return (
        <div className="flex items-center gap-2.5">
            <span className="relative inline-flex size-8 shrink-0 items-center justify-center">
                <svg viewBox="0 0 36 36" className="absolute inset-0 -rotate-90">
                    <circle cx="18" cy="18" r="15" fill="none" className="stroke-muted" strokeWidth="4" />
                    <circle
                        cx="18"
                        cy="18"
                        r="15"
                        fill="none"
                        className="stroke-primary"
                        strokeWidth="4"
                        strokeLinecap="round"
                        strokeDasharray={`${(pct / 100) * 94.2} 94.2`}
                    />
                </svg>
                <span className="text-[9px] font-semibold tabular-nums">{pct}</span>
            </span>
            <span className="leading-tight">
                <span className="block font-medium whitespace-nowrap tabular-nums">{pct} %</span>
                <span className="text-muted-foreground block text-xs whitespace-nowrap tabular-nums">
                    {t('employees.per_week', { hours: formatNumber(hours) })}
                </span>
            </span>
        </div>
    );
}

function Balance({ value }: { value: number | null }) {
    const { formatNumber } = useTranslation();
    if (value === null) return <span className="text-muted-foreground">—</span>;
    if (value === 0) return <span className="text-muted-foreground">0 h</span>;
    return (
        <span className={cn('font-medium', value > 0 ? 'text-balance-positive' : 'text-balance-negative')}>
            {value > 0 ? '+' : ''}
            {formatNumber(value, 2)} h
        </span>
    );
}

function Badges({ member: m, partner }: { member: Member; partner?: string | null }) {
    const { t } = useTranslation();
    return (
        <div className="flex flex-wrap gap-1">
            {m.role && (
                <span
                    className={cn(
                        'rounded px-1.5 py-0.5 text-xs font-medium',
                        m.role === 'trainee' ? 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300' : 'bg-primary/10 text-primary',
                    )}
                >
                    {t(`employee.${m.role}`)}
                </span>
            )}
            {m.can_work_ege && (
                <span className="rounded bg-sky-100 px-1.5 py-0.5 text-xs font-medium text-sky-800 dark:bg-sky-950 dark:text-sky-300">
                    {m.ege_only ? t('employees.badge.ege_only') : 'EG'}
                </span>
            )}
            {m.can_lead && (
                <span
                    className="rounded bg-neutral-900 px-1.5 py-0.5 text-xs font-medium text-white dark:bg-white dark:text-neutral-900"
                    title={t('employees.field.can_lead')}
                >
                    {t('employees.badge.lead')}
                </span>
            )}
            {(m.slk_only || m.can_work_slk) && (
                <span className="rounded bg-[#155E75]/15 px-1.5 py-0.5 text-xs font-medium text-[#155E75] dark:text-cyan-300">
                    {m.slk_only ? t('employees.badge.slk_only') : t('employees.badge.slk')}
                </span>
            )}
            {m.can_do_pd && (
                <span className="rounded bg-violet-100 px-1.5 py-0.5 text-xs font-medium text-violet-800 dark:bg-violet-950 dark:text-violet-300">
                    PD
                </span>
            )}
            {partner && (
                <span className="rounded bg-pink-100 px-1.5 py-0.5 text-xs font-medium text-pink-800 dark:bg-pink-950 dark:text-pink-300">
                    {t('employees.badge.work_with', { name: partner })}
                </span>
            )}
            {(m.office_weekdays?.length ?? 0) > 0 && (
                <span className="rounded bg-[#854D0E]/15 px-1.5 py-0.5 text-xs font-medium text-[#854D0E] dark:text-amber-300">
                    {t('employees.badge.office', { days: m.office_weekdays.map((d) => t(`weekday.${WEEKDAYS[d - 1]}`)).join(', ') })}
                </span>
            )}
            {(m.free_weekdays?.length ?? 0) > 0 && (
                <span className="rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                    {t('employees.badge.free', { days: m.free_weekdays.map((d) => t(`weekday.${WEEKDAYS[d - 1]}`)).join(', ') })}
                </span>
            )}
            {m.access_role !== 'staff' && (
                <span className={cn('rounded px-1.5 py-0.5 text-xs font-medium', accessTone[m.access_role])}>{t(`role.${m.access_role}`)}</span>
            )}
            {!m.active && <span className="bg-muted text-muted-foreground rounded px-1.5 py-0.5 text-xs">{t('common.inactive')}</span>}
        </div>
    );
}

function RowMenu({ member, onEdit, onInvite }: { member: Member; onEdit: () => void; onInvite: () => void }) {
    const { t } = useTranslation();
    const login = useStaffLogin() || member.access_role === 'admin';
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" aria-label={t('employees.actions')}>
                    <MoreHorizontal />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem onSelect={onEdit}>
                    <Pencil /> {t('common.edit')}
                </DropdownMenuItem>
                {member.employee_id && (
                    <DropdownMenuItem asChild>
                        <a href={route('statements.show', { month: new Date().toISOString().slice(0, 7), employee_id: member.employee_id })} download>
                            <FileText /> {t('statement.menu_one')}
                        </a>
                    </DropdownMenuItem>
                )}
                {login && (
                    <DropdownMenuItem onSelect={onInvite}>
                        <Mail /> {member.account_status === 'active' ? t('employees.send_reset') : t('employees.send_invite')}
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

const PCT_PRESETS = [100, 80, 70, 50, 30];

const ACCESS: { key: AccessRole; icon: typeof Users }[] = [
    { key: 'staff', icon: Users },
    { key: 'admin', icon: ShieldCheck },
    { key: 'doctor', icon: Stethoscope },
];

function MemberDialog({
    member,
    colleagues,
    fullTimeWeeklyHours,
    onClose,
}: {
    member: Member | null;
    colleagues: Member[];
    fullTimeWeeklyHours: number;
    onClose: () => void;
}) {
    const { t, formatNumber } = useTranslation();
    const [showPassword, setShowPassword] = useState(false);
    const staffLogin = useStaffLogin();
    const { data, setData, post, put, processing, errors, isDirty } = useForm<MemberForm>(
        member
            ? {
                  ...emptyForm,
                  first_name: member.first_name,
                  last_name: member.last_name,
                  email: member.email,
                  access_role: member.access_role,
                  in_roster: member.in_roster,
                  role: member.role ?? 'nurse',
                  employment_pct: member.employment_pct ?? 100,
                  vacation_days_per_year: member.vacation_days_per_year ?? 30,
                  opening_balance: member.opening_balance ?? 0,
                  is_core: member.is_core,
                  can_lead: member.can_lead,
                  can_work_ege: member.can_work_ege,
                  ege_only: member.ege_only,
                  can_do_pd: member.can_do_pd,
                  can_work_slk: member.can_work_slk,
                  slk_only: member.slk_only,
                  free_weekdays: member.free_weekdays ?? [],
                  office_weekdays: member.office_weekdays ?? [],
                  work_with_id: member.work_with_id ? String(member.work_with_id) : '',
                  active: member.active,
              }
            : emptyForm,
    );

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (member) put(route('employees.update', member.id), options);
        else post(route('employees.store'), options);
    };

    const name = `${data.first_name} ${data.last_name}`.trim();
    // without staff logins only the admin gets email / password
    const login = staffLogin || data.access_role === 'admin';
    const pct = Math.min(100, Math.max(0, Number(data.employment_pct) || 0));
    const weekly = (fullTimeWeeklyHours * pct) / 100;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                className="flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl sm:p-0"
                // editing: don't jump into (and select) the first name
                onOpenAutoFocus={(e) => member && e.preventDefault()}
            >
                <DialogHeader className="border-b px-5 py-4 text-left sm:px-6 sm:text-left">
                    <div className="flex items-center gap-3 pr-8">
                        {name ? (
                            <InitialsAvatar name={name} trainee={data.in_roster && data.role === 'trainee'} size="lg" />
                        ) : (
                            <span className="bg-muted text-muted-foreground flex size-9 shrink-0 items-center justify-center rounded-full">
                                <UserPlus className="size-4" />
                            </span>
                        )}
                        <div className="min-w-0">
                            <DialogTitle className="truncate">{member ? name || t('employees.edit') : name || t('employees.add')}</DialogTitle>
                            <DialogDescription className="truncate">{member ? t('employees.edit') : t('employees.dialog_hint')}</DialogDescription>
                        </div>
                    </div>
                    {member && (
                        <div className="flex flex-wrap gap-1.5 pt-2 text-xs">
                            {data.access_role !== 'staff' && (
                                <span className={cn('rounded-full px-2 py-0.5 font-medium', accessTone[data.access_role])}>
                                    {t(`role.${data.access_role}`)}
                                </span>
                            )}
                            {member.account_status === 'invited' && (
                                <span className="rounded-full bg-amber-100 px-2 py-0.5 font-medium text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                                    {t('employees.status.invited')}
                                </span>
                            )}
                            {data.in_roster && (
                                <>
                                    <span className="bg-muted rounded-full px-2 py-0.5">{t(`employee.${data.role}`)}</span>
                                    <span className="bg-muted rounded-full px-2 py-0.5 tabular-nums">
                                        {pct} % · {t('employees.per_week', { hours: formatNumber(weekly, 1) })}
                                    </span>
                                    {data.is_core && (
                                        <span className="rounded-full bg-amber-100 px-2 py-0.5 font-medium text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                                            ★ {t('employees.core')}
                                        </span>
                                    )}
                                    {data.can_work_ege && data.ege_only && (
                                        <span className="rounded-full bg-sky-100 px-2 py-0.5 font-medium text-sky-800 dark:bg-sky-950 dark:text-sky-300">
                                            {t('employees.badge.ege_only')}
                                        </span>
                                    )}
                                    {!data.active && (
                                        <span className="bg-muted text-muted-foreground rounded-full px-2 py-0.5">{t('common.inactive')}</span>
                                    )}
                                </>
                            )}
                        </div>
                    )}
                </DialogHeader>

                <form onSubmit={submit} id="member-form" className="grid min-h-0 flex-1 content-start gap-7 overflow-y-auto px-5 py-5 sm:px-6">
                    {/* Login & access */}
                    <Section icon={KeyRound} title={login ? t('employees.section.account') : t('employees.section.person')}>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="first_name" label={t('employees.field.first_name')} error={errors.first_name}>
                                <Input id="first_name" value={data.first_name} onChange={(e) => setData('first_name', e.target.value)} required />
                            </FormField>
                            <FormField id="last_name" label={t('employees.field.last_name')} error={errors.last_name}>
                                <Input id="last_name" value={data.last_name} onChange={(e) => setData('last_name', e.target.value)} required />
                            </FormField>
                            {login && (
                                <FormField id="email" label={t('employees.field.email')} error={errors.email} className="sm:col-span-2">
                                    <div className="relative">
                                        <Mail className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                        <Input
                                            id="email"
                                            type="email"
                                            className="pl-9"
                                            value={data.email}
                                            onChange={(e) => setData('email', e.target.value)}
                                            required={!member || member.email !== ''}
                                        />
                                    </div>
                                </FormField>
                            )}
                        </div>

                        <div className="grid gap-1.5">
                            <Label>{t('employees.field.access')}</Label>
                            <div role="radiogroup" aria-label={t('employees.field.access')} className="grid gap-2 sm:grid-cols-3">
                                {ACCESS.map(({ key, icon: Icon }) => {
                                    const on = data.access_role === key;
                                    return (
                                        <button
                                            key={key}
                                            type="button"
                                            role="radio"
                                            aria-checked={on}
                                            onClick={() => setData('access_role', key)}
                                            className={cn(
                                                'flex items-start gap-2.5 rounded-lg border p-3 text-left transition-colors',
                                                on ? 'border-primary bg-primary/5 ring-primary/20 ring-2' : 'hover:bg-muted/50',
                                            )}
                                        >
                                            <span
                                                className={cn(
                                                    'mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-md',
                                                    on ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground',
                                                )}
                                            >
                                                <Icon className="size-4" />
                                            </span>
                                            <span className="min-w-0">
                                                <span className="block text-sm font-medium">{t(`role.${key}`)}</span>
                                                <span className="text-muted-foreground block text-xs leading-snug">
                                                    {!staffLogin && key !== 'admin'
                                                        ? t('employees.access_hint.no_login')
                                                        : t(`employees.access_hint.${key}`)}
                                                </span>
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                            {errors.access_role && <p className="text-sm text-red-600">{errors.access_role}</p>}
                        </div>

                        {!login && (
                            <p className="text-muted-foreground bg-muted/40 rounded-lg border border-dashed p-3 text-sm">
                                {t('employees.no_login_hint')}
                            </p>
                        )}

                        {login && !member && (
                            <ToggleTile
                                icon={Send}
                                tone="sky"
                                checked={data.send_invite}
                                onChange={(v) => setData('send_invite', v)}
                                label={t('employees.field.send_invite')}
                                hint={t('employees.send_invite_hint')}
                            />
                        )}
                        {login && (member || !data.send_invite) && (
                            <FormField
                                id="password"
                                label={member ? t('employees.field.new_password') : t('employees.field.password')}
                                error={errors.password}
                                hint={member ? t('employees.password_keep') : undefined}
                            >
                                <div className="relative">
                                    <Input
                                        id="password"
                                        type={showPassword ? 'text' : 'password'}
                                        autoComplete="new-password"
                                        className="pr-10"
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        required={!member}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((v) => !v)}
                                        className="text-muted-foreground hover:text-foreground absolute top-1/2 right-2 -translate-y-1/2 rounded p-1"
                                        aria-label={t('employees.show_password')}
                                        title={t('employees.show_password')}
                                    >
                                        {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                    </button>
                                </div>
                            </FormField>
                        )}
                    </Section>

                    {/* Roster */}
                    <Section
                        icon={CalendarDays}
                        title={t('employees.section.roster')}
                        aside={
                            <label className="flex items-center gap-2 text-sm">
                                <span className="text-muted-foreground hidden sm:inline">{t('employees.field.in_roster')}</span>
                                <Switch
                                    checked={data.in_roster}
                                    disabled={member?.in_roster}
                                    onChange={(v) => setData('in_roster', v)}
                                    label={t('employees.field.in_roster')}
                                />
                            </label>
                        }
                    >
                        {errors.in_roster && <p className="text-sm text-red-600">{errors.in_roster}</p>}
                        {!data.in_roster ? (
                            <p className="text-muted-foreground bg-muted/40 rounded-lg border border-dashed p-4 text-sm">
                                {t('employees.not_planned_hint')}
                            </p>
                        ) : (
                            <>
                                {member?.in_roster && <p className="text-muted-foreground -mt-2 text-xs">{t('employees.in_roster_locked')}</p>}

                                <div className="grid gap-1.5">
                                    <Label>{t('employees.field.role')}</Label>
                                    <div
                                        role="radiogroup"
                                        aria-label={t('employees.field.role')}
                                        className="bg-muted inline-flex w-full rounded-lg p-1 sm:w-auto sm:justify-self-start"
                                    >
                                        {(
                                            [
                                                ['nurse', Users],
                                                ['trainee', GraduationCap],
                                            ] as const
                                        ).map(([key, Icon]) => (
                                            <button
                                                key={key}
                                                type="button"
                                                role="radio"
                                                aria-checked={data.role === key}
                                                onClick={() => setData('role', key)}
                                                className={cn(
                                                    'flex flex-1 items-center justify-center gap-2 rounded-md px-4 py-1.5 text-sm font-medium transition-colors sm:flex-none',
                                                    data.role === key ? 'bg-background shadow-sm' : 'text-muted-foreground hover:text-foreground',
                                                )}
                                            >
                                                <Icon className="size-4" />
                                                {t(`employee.${key}`)}
                                            </button>
                                        ))}
                                    </div>
                                    {errors.role && <p className="text-sm text-red-600">{errors.role}</p>}
                                </div>

                                <div className="grid gap-2">
                                    <div className="flex items-end justify-between gap-3">
                                        <Label htmlFor="employment_pct">{t('employees.field.employment')}</Label>
                                        <span className="text-muted-foreground text-xs tabular-nums">
                                            ≈ {t('employees.per_week', { hours: formatNumber(weekly, 1) })}
                                        </span>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {PCT_PRESETS.map((p) => (
                                            <button
                                                key={p}
                                                type="button"
                                                onClick={() => setData('employment_pct', p)}
                                                className={cn(
                                                    'h-9 min-w-14 rounded-md border px-3 text-sm font-medium tabular-nums transition-colors',
                                                    Number(data.employment_pct) === p
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'hover:bg-muted/60',
                                                )}
                                            >
                                                {p} %
                                            </button>
                                        ))}
                                        <Suffix unit="%" className="w-24">
                                            <Input
                                                id="employment_pct"
                                                type="number"
                                                min={5}
                                                max={100}
                                                step={5}
                                                className="pr-8 tabular-nums"
                                                value={data.employment_pct}
                                                onChange={(e) => setData('employment_pct', e.target.value)}
                                            />
                                        </Suffix>
                                    </div>
                                    <div className="bg-muted h-1.5 overflow-hidden rounded-full">
                                        <div className="bg-primary h-full rounded-full transition-all" style={{ width: `${pct}%` }} />
                                    </div>
                                    {errors.employment_pct && <p className="text-sm text-red-600">{errors.employment_pct}</p>}
                                </div>

                                <div className="grid items-start gap-4 sm:grid-cols-2">
                                    <FormField
                                        id="vacation_days_per_year"
                                        label={t('employees.field.vacation')}
                                        error={errors.vacation_days_per_year}
                                    >
                                        <Suffix unit={t('employees.unit.days')}>
                                            <Input
                                                id="vacation_days_per_year"
                                                type="number"
                                                min={0}
                                                max={60}
                                                step={0.5}
                                                className="pr-14 tabular-nums"
                                                value={data.vacation_days_per_year}
                                                onChange={(e) => setData('vacation_days_per_year', e.target.value)}
                                            />
                                        </Suffix>
                                    </FormField>
                                    <FormField
                                        id="opening_balance"
                                        label={t('employees.field.opening_balance')}
                                        error={errors.opening_balance}
                                        hint={t('employees.opening_balance_hint')}
                                    >
                                        <Suffix unit="h">
                                            <Input
                                                id="opening_balance"
                                                type="number"
                                                step={0.25}
                                                className={cn(
                                                    'pr-8 tabular-nums',
                                                    Number(data.opening_balance) > 0 && 'text-emerald-700 dark:text-emerald-400',
                                                    Number(data.opening_balance) < 0 && 'text-red-600',
                                                )}
                                                value={data.opening_balance}
                                                onChange={(e) => setData('opening_balance', e.target.value)}
                                            />
                                        </Suffix>
                                    </FormField>
                                </div>

                                <div className="grid gap-2">
                                    <ToggleTile
                                        icon={Star}
                                        tone="amber"
                                        checked={data.is_core}
                                        onChange={(v) => setData('is_core', v)}
                                        label={t('employees.field.core')}
                                        hint={t('employees.core_hint')}
                                    />
                                    {data.role === 'nurse' && (
                                        <ToggleTile
                                            icon={UserCheck}
                                            tone="amber"
                                            checked={data.can_lead}
                                            onChange={(v) => setData('can_lead', v)}
                                            label={t('employees.field.can_lead')}
                                            hint={t('employees.can_lead_hint')}
                                        />
                                    )}
                                    <ToggleTile
                                        icon={Building2}
                                        tone="sky"
                                        checked={data.can_work_ege}
                                        onChange={(v) =>
                                            setData((d) => ({ ...d, can_work_ege: v, ege_only: v && d.ege_only, can_do_pd: v && d.can_do_pd }))
                                        }
                                        label={t('employees.field.ege')}
                                        hint={t('employees.ege_hint')}
                                    />
                                    {data.can_work_ege && data.role === 'nurse' && (
                                        <div className="grid gap-2 border-l-2 border-sky-200 pl-3 dark:border-sky-900">
                                            <ToggleTile
                                                icon={MapPin}
                                                tone="sky"
                                                checked={data.ege_only}
                                                onChange={(v) => setData('ege_only', v)}
                                                label={t('employees.field.ege_only')}
                                                hint={t('employees.ege_only_hint')}
                                            />
                                            <ToggleTile
                                                icon={Droplets}
                                                tone="sky"
                                                checked={data.can_do_pd}
                                                onChange={(v) => setData('can_do_pd', v)}
                                                label={t('employees.field.pd')}
                                                hint={t('employees.pd_hint')}
                                            />
                                        </div>
                                    )}
                                    {data.role === 'nurse' && (
                                        <ToggleTile
                                            icon={Hospital}
                                            tone="sky"
                                            checked={data.can_work_slk || data.slk_only}
                                            onChange={(v) => setData((d) => ({ ...d, can_work_slk: v, slk_only: v && d.slk_only }))}
                                            label={t('employees.field.slk')}
                                            hint={t('employees.slk_hint')}
                                        />
                                    )}
                                    {data.role === 'nurse' && (data.can_work_slk || data.slk_only) && (
                                        <div className="grid gap-2 border-l-2 border-cyan-200 pl-3 dark:border-cyan-900">
                                            <ToggleTile
                                                icon={MapPin}
                                                tone="sky"
                                                checked={data.slk_only}
                                                onChange={(v) =>
                                                    setData((d) => ({ ...d, slk_only: v, can_work_slk: true, ege_only: v ? false : d.ege_only }))
                                                }
                                                label={t('employees.field.slk_only')}
                                                hint={t('employees.slk_only_hint')}
                                            />
                                        </div>
                                    )}
                                    <WeekdayPicker
                                        icon={CalendarOff}
                                        tone="amber"
                                        label={t('employees.field.free_weekdays')}
                                        hint={t('employees.free_weekdays_hint')}
                                        value={data.free_weekdays}
                                        onChange={(days) =>
                                            setData((d) => ({
                                                ...d,
                                                free_weekdays: days,
                                                office_weekdays: d.office_weekdays.filter((x) => !days.includes(x)),
                                            }))
                                        }
                                    />
                                    {data.role === 'nurse' && (
                                        <WeekdayPicker
                                            icon={Briefcase}
                                            tone="office"
                                            label={t('employees.field.office_weekdays')}
                                            hint={t('employees.office_weekdays_hint')}
                                            value={data.office_weekdays}
                                            onChange={(days) =>
                                                setData((d) => ({
                                                    ...d,
                                                    office_weekdays: days,
                                                    free_weekdays: d.free_weekdays.filter((x) => !days.includes(x)),
                                                }))
                                            }
                                        />
                                    )}
                                    <div className="bg-muted/30 grid gap-2 rounded-lg border p-3">
                                        <label htmlFor="work_with_id" className="flex items-center gap-3">
                                            <span
                                                className={cn(
                                                    'flex size-8 shrink-0 items-center justify-center rounded-md',
                                                    data.work_with_id
                                                        ? 'bg-pink-100 text-pink-700 dark:bg-pink-950 dark:text-pink-300'
                                                        : 'bg-muted text-muted-foreground',
                                                )}
                                            >
                                                <HeartHandshake className="size-4" />
                                            </span>
                                            <span className="min-w-0">
                                                <span className="block text-sm font-medium">{t('employees.field.work_with')}</span>
                                                <span className="text-muted-foreground block text-xs">{t('employees.work_with_hint')}</span>
                                            </span>
                                        </label>
                                        <NativeSelect
                                            id="work_with_id"
                                            value={data.work_with_id}
                                            onChange={(e) => setData('work_with_id', e.target.value)}
                                        >
                                            <option value="">{t('employees.work_with_none')}</option>
                                            {colleagues
                                                .filter((c) => c.employee_id && c.employee_id !== member?.employee_id)
                                                .map((c) => (
                                                    <option key={c.employee_id!} value={c.employee_id!}>
                                                        {c.first_name} {c.last_name}
                                                    </option>
                                                ))}
                                        </NativeSelect>
                                    </div>
                                    <ToggleTile
                                        icon={Power}
                                        tone="emerald"
                                        checked={data.active}
                                        onChange={(v) => setData('active', v)}
                                        label={t('employees.field.active')}
                                        hint={t('employees.active_hint')}
                                    />
                                </div>
                            </>
                        )}
                    </Section>
                </form>

                <footer className="bg-muted/30 flex items-center justify-between gap-3 border-t px-5 py-3 sm:px-6">
                    <span className="text-muted-foreground flex min-w-0 items-center gap-1.5 text-xs">
                        {isDirty && (
                            <>
                                <span className="size-1.5 shrink-0 rounded-full bg-amber-500" />
                                <span className="truncate">{t('staffing.unsaved')}</span>
                            </>
                        )}
                    </span>
                    <div className="flex shrink-0 gap-2">
                        <Button variant="outline" onClick={onClose} type="button">
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" form="member-form" disabled={processing || (member !== null && !isDirty)}>
                            {t('common.save')}
                        </Button>
                    </div>
                </footer>
            </DialogContent>
        </Dialog>
    );
}

function Section({ icon: Icon, title, aside, children }: { icon: typeof Users; title: string; aside?: ReactNode; children: ReactNode }) {
    return (
        <section className="grid gap-4">
            <div className="flex items-center justify-between gap-3 border-b pb-2">
                <h3 className="flex items-center gap-2 text-sm font-semibold">
                    <Icon className="text-primary size-4" />
                    {title}
                </h3>
                {aside}
            </div>
            {children}
        </section>
    );
}

function Suffix({ unit, className, children }: { unit: string; className?: string; children: ReactNode }) {
    return (
        <div className={cn('relative', className)}>
            {children}
            <span className="text-muted-foreground pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm">{unit}</span>
        </div>
    );
}

function Switch({ checked, onChange, disabled, label }: { checked: boolean; onChange: (v: boolean) => void; disabled?: boolean; label: string }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            className="disabled:cursor-not-allowed disabled:opacity-60"
        >
            <SwitchTrack checked={checked} />
        </button>
    );
}

function SwitchTrack({ checked }: { checked: boolean }) {
    return (
        <span
            className={cn('relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors', checked ? 'bg-primary' : 'bg-input')}
        >
            <span
                className={cn(
                    'bg-background inline-block size-4 rounded-full shadow transition-transform',
                    checked ? 'translate-x-4.5' : 'translate-x-0.5',
                )}
            />
        </span>
    );
}

const TONES = {
    amber: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
    sky: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300',
    emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
};

function ToggleTile({
    icon: Icon,
    tone,
    checked,
    onChange,
    label,
    hint,
}: {
    icon: typeof Users;
    tone: keyof typeof TONES;
    checked: boolean;
    onChange: (v: boolean) => void;
    label: string;
    hint?: string;
}) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            onClick={() => onChange(!checked)}
            className={cn(
                'focus-visible:ring-ring/50 flex w-full items-center gap-3 rounded-lg border p-3 text-left transition-colors outline-none focus-visible:ring-[3px]',
                checked ? 'bg-background border-primary/30' : 'bg-muted/30 hover:bg-muted/50',
            )}
        >
            <span
                className={cn(
                    'flex size-8 shrink-0 items-center justify-center rounded-md',
                    checked ? TONES[tone] : 'bg-muted text-muted-foreground',
                )}
            >
                <Icon className="size-4" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block text-sm font-medium">{label}</span>
                {hint && <span className="text-muted-foreground block text-xs leading-snug">{hint}</span>}
            </span>
            <SwitchTrack checked={checked} />
        </button>
    );
}

/** false: only the admin signs in – people get no email / password / invitation. */
function useStaffLogin() {
    return usePage<SharedData>().props.staffLogin === true;
}

/** Weekday toggles Mo–So (fixed days off, fixed office days). */
function WeekdayPicker({
    icon: Icon,
    tone,
    label,
    hint,
    value,
    onChange,
}: {
    icon: typeof Users;
    tone: 'amber' | 'office';
    label: string;
    hint: string;
    value: number[];
    onChange: (days: number[]) => void;
}) {
    const { t } = useTranslation();
    const active = tone === 'amber' ? 'border-amber-500 bg-amber-500 text-white' : 'border-[#854D0E] bg-[#854D0E] text-white';
    return (
        <div className="bg-muted/30 grid gap-2 rounded-lg border p-3">
            <div className="flex items-center gap-3">
                <span
                    className={cn(
                        'flex size-8 shrink-0 items-center justify-center rounded-md',
                        value.length > 0
                            ? tone === 'amber'
                                ? TONES.amber
                                : 'bg-[#854D0E]/15 text-[#854D0E] dark:text-amber-300'
                            : 'bg-muted text-muted-foreground',
                    )}
                >
                    <Icon className="size-4" />
                </span>
                <span className="min-w-0">
                    <span className="block text-sm font-medium">{label}</span>
                    <span className="text-muted-foreground block text-xs">{hint}</span>
                </span>
            </div>
            <div className="flex flex-wrap gap-1.5" role="group" aria-label={label}>
                {WEEKDAYS.map((key, index) => {
                    const day = index + 1;
                    const on = value.includes(day);
                    return (
                        <button
                            key={key}
                            type="button"
                            role="checkbox"
                            aria-checked={on}
                            onClick={() => onChange(on ? value.filter((d) => d !== day) : [...value, day].sort((a, b) => a - b))}
                            className={cn(
                                'min-w-11 rounded-md border px-2.5 py-1.5 text-sm font-medium',
                                on ? active : 'bg-background hover:bg-muted',
                            )}
                        >
                            {t(`weekday.${key}`)}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
