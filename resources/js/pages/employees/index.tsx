import { FormField, NativeSelect } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, router, useForm } from '@inertiajs/react';
import { Mail, Pencil, Plus, Search, Star } from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';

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
    role: EmployeeRole | null;
    employment_pct: number | null;
    vacation_days_per_year: number | null;
    opening_balance: number | null;
    is_core: boolean;
    can_work_ege: boolean;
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
    can_work_ege: boolean;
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
    can_work_ege: false,
    active: true,
};

const accessTone: Record<AccessRole, string> = {
    admin: 'bg-primary/10 text-primary',
    doctor: 'bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300',
    staff: 'bg-muted text-muted-foreground',
};

export default function EmployeesIndex({ members, fullTimeWeeklyHours }: Props) {
    const { t, formatNumber } = useTranslation();
    const [query, setQuery] = useState('');
    const [showInactive, setShowInactive] = useState(false);
    const [editing, setEditing] = useState<Member | 'new' | null>(null);

    const visible = useMemo(() => {
        const q = query.trim().toLowerCase();
        return members.filter(
            (m) => (showInactive || m.active) && (q === '' || `${m.first_name} ${m.last_name} ${m.email}`.toLowerCase().includes(q)),
        );
    }, [members, query, showInactive]);

    const title = t('nav.employees');

    return (
        <AppLayout breadcrumbs={[{ title, href: '/employees' }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="mr-auto text-xl font-semibold tracking-tight">{title}</h1>
                    <label className="relative">
                        <Search className="text-muted-foreground absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                        <Input
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder={t('employees.search')}
                            className="w-56 pl-8"
                            aria-label={t('employees.search')}
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={showInactive} onCheckedChange={(v) => setShowInactive(v === true)} />
                        {t('employees.show_inactive')}
                    </label>
                    <Button onClick={() => setEditing('new')}>
                        <Plus /> {t('employees.add')}
                    </Button>
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full min-w-[900px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="px-3 py-2.5 font-medium">{t('employees.col.name')}</th>
                                <th className="px-3 py-2.5 font-medium">{t('employees.col.role')}</th>
                                <th className="px-3 py-2.5 font-medium">{t('employees.col.employment')}</th>
                                <th className="px-3 py-2.5 text-right font-medium">{t('employees.col.weekly_hours')}</th>
                                <th className="px-3 py-2.5 text-right font-medium">{t('employees.col.vacation')}</th>
                                <th className="px-3 py-2.5 text-right font-medium">{t('employees.col.opening_balance')}</th>
                                <th className="px-3 py-2.5 font-medium">{t('employees.col.planning')}</th>
                                <th className="px-3 py-2.5 font-medium">{t('employees.col.access')}</th>
                                <th className="px-3 py-2.5" />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {visible.map((m) => (
                                <tr key={m.id} className={cn('hover:bg-muted/30', !m.active && 'opacity-50')}>
                                    <td className="px-3 py-2">
                                        <div className="font-medium">
                                            {m.first_name} {m.last_name}
                                        </div>
                                        <div className="text-muted-foreground text-xs">{m.email}</div>
                                    </td>
                                    <td className="px-3 py-2">
                                        {m.role ? (
                                            <span
                                                className={cn(
                                                    'rounded px-1.5 py-0.5 text-xs font-medium',
                                                    m.role === 'trainee'
                                                        ? 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300'
                                                        : 'bg-primary/10 text-primary',
                                                )}
                                            >
                                                {t(`employee.${m.role}`)}
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground text-xs">{t('employees.not_in_roster')}</span>
                                        )}
                                    </td>
                                    <td className="px-3 py-2">
                                        {m.employment_pct !== null && (
                                            <div className="flex items-center gap-2">
                                                <span className="w-10 tabular-nums">{m.employment_pct}%</span>
                                                <span className="bg-muted h-1.5 w-16 overflow-hidden rounded-full">
                                                    <span className="bg-primary block h-full" style={{ width: `${m.employment_pct}%` }} />
                                                </span>
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums">
                                        {m.employment_pct !== null && `${formatNumber((fullTimeWeeklyHours * m.employment_pct) / 100)} h`}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums">
                                        {m.vacation_days_per_year !== null && t('employees.days', { count: formatNumber(m.vacation_days_per_year) })}
                                    </td>
                                    <td
                                        className={cn(
                                            'px-3 py-2 text-right tabular-nums',
                                            (m.opening_balance ?? 0) > 0 && 'text-balance-positive',
                                            (m.opening_balance ?? 0) < 0 && 'text-balance-negative',
                                        )}
                                    >
                                        {m.opening_balance !== null && `${m.opening_balance > 0 ? '+' : ''}${formatNumber(m.opening_balance, 2)} h`}
                                    </td>
                                    <td className="px-3 py-2">
                                        <div className="flex gap-1">
                                            {m.is_core && (
                                                <span
                                                    title={t('employees.core_hint')}
                                                    className="inline-flex items-center gap-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                                                >
                                                    <Star className="size-3 fill-current" /> {t('employees.core')}
                                                </span>
                                            )}
                                            {m.can_work_ege && (
                                                <span className="rounded bg-sky-100 px-1.5 py-0.5 text-xs font-medium text-sky-800 dark:bg-sky-950 dark:text-sky-300">
                                                    EGE
                                                </span>
                                            )}
                                        </div>
                                    </td>
                                    <td className="px-3 py-2">
                                        <span className={cn('rounded px-1.5 py-0.5 text-xs font-medium', accessTone[m.access_role])}>
                                            {t(`role.${m.access_role}`)}
                                        </span>
                                        {m.account_status === 'invited' && (
                                            <span className="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                                                {t('employees.status.invited')}
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                confirm(t('employees.confirm_invite', { email: m.email })) &&
                                                router.post(route('employees.invite', m.id), {}, { preserveScroll: true })
                                            }
                                            title={m.account_status === 'active' ? t('employees.send_reset') : t('employees.send_invite')}
                                            aria-label={m.account_status === 'active' ? t('employees.send_reset') : t('employees.send_invite')}
                                        >
                                            <Mail />
                                        </Button>
                                        <Button variant="ghost" size="sm" onClick={() => setEditing(m)} aria-label={t('common.edit')}>
                                            <Pencil />
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                            {visible.length === 0 && (
                                <tr>
                                    <td colSpan={9} className="text-muted-foreground px-3 py-8 text-center">
                                        {t('common.no_results')}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {editing !== null && (
                <MemberDialog
                    key={editing === 'new' ? 'new' : editing.id}
                    member={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function MemberDialog({ member, onClose }: { member: Member | null; onClose: () => void }) {
    const { t } = useTranslation();
    const { data, setData, post, put, processing, errors } = useForm<MemberForm>(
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
                  can_work_ege: member.can_work_ege,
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

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{member ? t('employees.edit') : t('employees.add')}</DialogTitle>
                    <DialogDescription>{t('employees.dialog_hint')}</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4" id="member-form">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="first_name" label={t('employees.field.first_name')} error={errors.first_name}>
                            <Input id="first_name" value={data.first_name} onChange={(e) => setData('first_name', e.target.value)} required />
                        </FormField>
                        <FormField id="last_name" label={t('employees.field.last_name')} error={errors.last_name}>
                            <Input id="last_name" value={data.last_name} onChange={(e) => setData('last_name', e.target.value)} required />
                        </FormField>
                        <FormField id="email" label={t('employees.field.email')} error={errors.email}>
                            <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                        </FormField>
                        <FormField id="access_role" label={t('employees.field.access')} error={errors.access_role}>
                            <NativeSelect
                                id="access_role"
                                value={data.access_role}
                                onChange={(e) => setData('access_role', e.target.value as AccessRole)}
                            >
                                {(['staff', 'admin', 'doctor'] as const).map((r) => (
                                    <option key={r} value={r}>
                                        {t(`role.${r}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        {!member && (
                            <div className="sm:col-span-2">
                                <CheckRow
                                    id="send_invite"
                                    checked={data.send_invite}
                                    onChange={(v) => setData('send_invite', v)}
                                    label={t('employees.field.send_invite')}
                                    hint={t('employees.send_invite_hint')}
                                />
                            </div>
                        )}
                        {(member || !data.send_invite) && (
                            <FormField
                                id="password"
                                label={member ? t('employees.field.new_password') : t('employees.field.password')}
                                error={errors.password}
                                hint={member ? t('employees.password_keep') : undefined}
                                className="sm:col-span-2"
                            >
                                <Input
                                    id="password"
                                    type="password"
                                    autoComplete="new-password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    required={!member}
                                />
                            </FormField>
                        )}
                    </div>

                    <label className="flex items-center gap-2 text-sm font-medium">
                        <Checkbox checked={data.in_roster} disabled={member?.in_roster} onCheckedChange={(v) => setData('in_roster', v === true)} />
                        {t('employees.field.in_roster')}
                    </label>
                    {errors.in_roster && <p className="text-sm text-red-600">{errors.in_roster}</p>}

                    {data.in_roster && (
                        <div className="bg-muted/40 grid gap-4 rounded-lg border p-4 sm:grid-cols-2">
                            <FormField id="role" label={t('employees.field.role')} error={errors.role}>
                                <NativeSelect id="role" value={data.role} onChange={(e) => setData('role', e.target.value as EmployeeRole)}>
                                    <option value="nurse">{t('employee.nurse')}</option>
                                    <option value="trainee">{t('employee.trainee')}</option>
                                </NativeSelect>
                            </FormField>
                            <FormField id="employment_pct" label={t('employees.field.employment')} error={errors.employment_pct}>
                                <Input
                                    id="employment_pct"
                                    type="number"
                                    min={5}
                                    max={100}
                                    step={5}
                                    value={data.employment_pct}
                                    onChange={(e) => setData('employment_pct', e.target.value)}
                                />
                            </FormField>
                            <FormField id="vacation_days_per_year" label={t('employees.field.vacation')} error={errors.vacation_days_per_year}>
                                <Input
                                    id="vacation_days_per_year"
                                    type="number"
                                    min={0}
                                    max={60}
                                    step={0.5}
                                    value={data.vacation_days_per_year}
                                    onChange={(e) => setData('vacation_days_per_year', e.target.value)}
                                />
                            </FormField>
                            <FormField
                                id="opening_balance"
                                label={t('employees.field.opening_balance')}
                                error={errors.opening_balance}
                                hint={t('employees.opening_balance_hint')}
                            >
                                <Input
                                    id="opening_balance"
                                    type="number"
                                    step={0.25}
                                    value={data.opening_balance}
                                    onChange={(e) => setData('opening_balance', e.target.value)}
                                />
                            </FormField>
                            <div className="grid gap-2 sm:col-span-2">
                                <CheckRow
                                    id="is_core"
                                    checked={data.is_core}
                                    onChange={(v) => setData('is_core', v)}
                                    label={t('employees.field.core')}
                                    hint={t('employees.core_hint')}
                                />
                                <CheckRow
                                    id="can_work_ege"
                                    checked={data.can_work_ege}
                                    onChange={(v) => setData('can_work_ege', v)}
                                    label={t('employees.field.ege')}
                                />
                                <CheckRow
                                    id="active"
                                    checked={data.active}
                                    onChange={(v) => setData('active', v)}
                                    label={t('employees.field.active')}
                                    hint={t('employees.active_hint')}
                                />
                            </div>
                        </div>
                    )}
                </form>

                <DialogFooter>
                    <Button variant="outline" onClick={onClose} type="button">
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" form="member-form" disabled={processing}>
                        {t('common.save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function CheckRow({
    id,
    checked,
    onChange,
    label,
    hint,
}: {
    id: string;
    checked: boolean;
    onChange: (v: boolean) => void;
    label: string;
    hint?: string;
}) {
    return (
        <div className="flex items-start gap-2">
            <Checkbox id={id} checked={checked} onCheckedChange={(v) => onChange(v === true)} className="mt-0.5" />
            <div>
                <Label htmlFor={id}>{label}</Label>
                {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            </div>
        </div>
    );
}
