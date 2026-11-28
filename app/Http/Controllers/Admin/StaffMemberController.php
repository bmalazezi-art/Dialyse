<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveStaffMemberRequest;
use App\Models\Employee;
use App\Models\User;
use App\Services\Accounts\Invitations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Employees" screen: everyone with a login. Roster staff also have an employees row;
 * doctors / secretary accounts usually do not.
 */
class StaffMemberController extends Controller
{
    /** Placeholder email domain for people without a login. */
    public const NO_LOGIN_DOMAIN = 'kein-login.local';

    public function index(): Response
    {
        $members = User::with('employee')->get()
            ->map(fn (User $user) => $this->present($user))
            ->sortBy([['in_roster', 'desc'], ['is_core', 'desc'], ['employment_pct', 'desc'], ['sort', 'asc'], ['last_name', 'asc']])
            ->values();

        return Inertia::render('employees/index', [
            'members' => $members,
            'fullTimeWeeklyHours' => config('dialyse.full_time_weekly_hours'),
        ]);
    }

    public function store(SaveStaffMemberRequest $request, Invitations $invitations): RedirectResponse
    {
        $login = config('dialyse.staff_login') || $request->validated('access_role') === UserRole::Admin->value;
        $invite = $login && $request->boolean('send_invite');

        $user = DB::transaction(function () use ($request, $invite) {
            $user = User::create([
                ...$this->userAttributes($request),
                // with an invitation the person sets the password; until then nobody knows this one
                'password' => $invite || ! $request->filled('password') ? Str::password(40) : $request->validated('password'),
                'email_verified_at' => now(),
                'locale' => 'de',
            ]);
            Audit::created($user, "Account {$user->name} created");

            if ($request->boolean('in_roster')) {
                $employee = $user->employee()->create([
                    ...$this->employeeAttributes($request),
                    'sort' => (Employee::max('sort') ?? 0) + 1,
                ]);
                $this->linkPartner($employee, $request->validated('work_with_id'));
                Audit::created($employee, "{$user->name} added to roster");
            }

            return $user;
        });

        if ($invite) {
            $invitations->send($user);

            return back()->with('success', __('flash.invited', ['email' => $user->email]));
        }

        return back()->with('success', __('flash.saved'));
    }

    /** (Re)send the invitation – also the way to help someone who forgot their password. */
    public function invite(User $user, Invitations $invitations): RedirectResponse
    {
        abort_unless($user->canLogIn(), 422); // no logins for this person right now
        $invitations->send($user);

        return back()->with('success', __('flash.invited', ['email' => $user->email]));
    }

    public function update(SaveStaffMemberRequest $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user) {
            $user->fill($this->userAttributes($request));
            if ($request->filled('password')) {
                $user->password = $request->validated('password');
            }
            $user->save();
            Audit::updated($user, "Account {$user->name} updated");

            if ($request->boolean('in_roster')) {
                $employee = $user->employee ?? $user->employee()->make(['sort' => (Employee::max('sort') ?? 0) + 1]);
                $isNew = ! $employee->exists;
                $employee->fill($this->employeeAttributes($request))->save();
                $this->linkPartner($employee, $request->validated('work_with_id'));
                $isNew
                    ? Audit::created($employee, "{$user->name} added to roster")
                    : Audit::updated($employee, "Roster data of {$user->name} updated");
            }
        });

        return back()->with('success', __('flash.saved'));
    }

    /** "Arbeitet zusammen mit" is mutual: linking A with B links B with A and ends both people's old links. */
    private function linkPartner(Employee $employee, mixed $partnerId): void
    {
        $partnerId = $partnerId ? (int) $partnerId : null;
        if ($partnerId === $employee->id) {
            $partnerId = null;
        }
        if ($partnerId === $employee->work_with_id && ($partnerId === null || Employee::whereKey($partnerId)->value('work_with_id') === $employee->id)) {
            return;
        }
        // end old links on both sides
        Employee::where('work_with_id', $employee->id)->update(['work_with_id' => null]);
        if ($partnerId) {
            Employee::where('work_with_id', $partnerId)->update(['work_with_id' => null]);
            Employee::whereKey($partnerId)->update(['work_with_id' => $employee->id]);
        }
        $employee->update(['work_with_id' => $partnerId]);
    }

    private function userAttributes(SaveStaffMemberRequest $request): array
    {
        $name = trim($request->validated('first_name').' '.$request->validated('last_name'));
        /** @var User|null $member */
        $member = $request->route('user');

        return [
            'name' => $name,
            // without a login the email is optional: keep the old one or use an internal placeholder
            'email' => $request->validated('email')
                ?: $member?->email
                ?: Str::slug($name, '.').'.'.Str::lower(Str::random(6)).'@'.self::NO_LOGIN_DOMAIN,
            'role' => $request->validated('access_role'),
        ];
    }

    private function employeeAttributes(SaveStaffMemberRequest $request): array
    {
        return [
            'first_name' => $request->validated('first_name'),
            'last_name' => $request->validated('last_name'),
            'role' => $request->validated('role'),
            'employment_pct' => $request->validated('employment_pct'),
            'vacation_days_per_year' => $request->validated('vacation_days_per_year'),
            'opening_balance' => $request->validated('opening_balance') ?? 0,
            'is_core' => $request->boolean('is_core'),
            // trainees never lead a shift
            'can_lead' => $request->boolean('can_lead') && $request->validated('role') !== 'trainee',
            // "always EGE" implies "can work in EGE"
            'can_work_ege' => $request->boolean('can_work_ege') || $request->boolean('ege_only'),
            'ege_only' => $request->boolean('ege_only'),
            'can_do_pd' => $request->boolean('can_do_pd'),
            // SLK: "always in SLK" implies "can work in SLK"; never trainees; never together with "always EGE"
            'can_work_slk' => $request->validated('role') !== 'trainee' && ($request->boolean('can_work_slk') || $request->boolean('slk_only')),
            'slk_only' => $request->validated('role') !== 'trainee' && $request->boolean('slk_only') && ! $request->boolean('ege_only'),
            // a day is either a fixed office day or a fixed day off, office wins
            'office_weekdays' => collect($request->validated('office_weekdays') ?? [])->map(fn ($d) => (int) $d)->sort()->values()->all() ?: null,
            'free_weekdays' => collect($request->validated('free_weekdays') ?? [])->map(fn ($d) => (int) $d)
                ->diff(collect($request->validated('office_weekdays') ?? [])->map(fn ($d) => (int) $d))->sort()->values()->all() ?: null,
            'active' => $request->boolean('active', true),
        ];
    }

    private function present(User $user): array
    {
        $employee = $user->employee;
        [$first, $last] = $employee
            ? [$employee->first_name, $employee->last_name]
            : array_pad(explode(' ', $user->name, 2), 2, '');

        return [
            'id' => $user->id,
            'first_name' => $first,
            'last_name' => $last,
            'email' => str_ends_with($user->email, '@'.self::NO_LOGIN_DOMAIN) ? '' : $user->email,
            'access_role' => $user->role->value,
            // active = chose own password; invited = link sent, not used yet; password = set by the admin
            'account_status' => $user->activated_at ? 'active' : ($user->invited_at ? 'invited' : 'password'),
            'invited_at' => $user->invited_at?->toIso8601String(),
            'in_roster' => $employee !== null,
            'employee_id' => $employee?->id,
            'role' => $employee?->role->value,
            'employment_pct' => $employee?->employment_pct,
            'vacation_days_per_year' => $employee ? (float) $employee->vacation_days_per_year : null,
            'opening_balance' => $employee ? (float) $employee->opening_balance : null,
            'is_core' => (bool) $employee?->is_core,
            'can_lead' => (bool) $employee?->can_lead,
            'can_work_ege' => (bool) $employee?->can_work_ege,
            'ege_only' => (bool) $employee?->ege_only,
            'can_do_pd' => (bool) $employee?->can_do_pd,
            'can_work_slk' => (bool) $employee?->can_work_slk,
            'slk_only' => (bool) $employee?->slk_only,
            'free_weekdays' => $employee?->free_weekdays ?? [],
            'office_weekdays' => $employee?->office_weekdays ?? [],
            'work_with_id' => $employee?->work_with_id,
            'active' => $employee?->active ?? true,
            'sort' => $employee?->sort ?? PHP_INT_MAX,
        ];
    }
}
