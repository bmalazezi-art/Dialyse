<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveStaffMemberRequest;
use App\Models\Employee;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Employees" screen: everyone with a login. Roster staff also have an employees row;
 * doctors / secretary accounts usually do not.
 */
class StaffMemberController extends Controller
{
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

    public function store(SaveStaffMemberRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $user = User::create([
                ...$this->userAttributes($request),
                'password' => $request->validated('password'),
                'email_verified_at' => now(),
            ]);
            Audit::created($user, "Account {$user->name} created");

            if ($request->boolean('in_roster')) {
                $employee = $user->employee()->create([
                    ...$this->employeeAttributes($request),
                    'sort' => (Employee::max('sort') ?? 0) + 1,
                ]);
                Audit::created($employee, "{$user->name} added to roster");
            }
        });

        return back()->with('success', __('flash.saved'));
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
                $isNew
                    ? Audit::created($employee, "{$user->name} added to roster")
                    : Audit::updated($employee, "Roster data of {$user->name} updated");
            }
        });

        return back()->with('success', __('flash.saved'));
    }

    private function userAttributes(SaveStaffMemberRequest $request): array
    {
        return [
            'name' => trim($request->validated('first_name').' '.$request->validated('last_name')),
            'email' => $request->validated('email'),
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
            'can_work_ege' => $request->boolean('can_work_ege'),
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
            'email' => $user->email,
            'access_role' => $user->role->value,
            'in_roster' => $employee !== null,
            'role' => $employee?->role->value,
            'employment_pct' => $employee?->employment_pct,
            'vacation_days_per_year' => $employee ? (float) $employee->vacation_days_per_year : null,
            'opening_balance' => $employee ? (float) $employee->opening_balance : null,
            'is_core' => (bool) $employee?->is_core,
            'can_work_ege' => (bool) $employee?->can_work_ege,
            'active' => $employee?->active ?? true,
            'sort' => $employee?->sort ?? PHP_INT_MAX,
        ];
    }
}
