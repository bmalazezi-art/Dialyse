<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\HourPlan;
use App\Models\Roster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * "Stunden abbauen" in the generate dialog: reduce the hours of one or more people
 * for one or more months, starting with the month being planned.
 */
class HourPlanController extends Controller
{
    public function store(Request $request, Roster $roster): RedirectResponse
    {
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'distinct', Rule::exists('employees', 'id')->where('active', true)],
            // total: X hours less, spread evenly over N months; per_month: X hours less every month; limit: only X hours per month
            'mode' => ['required', Rule::in(['total', 'per_month', 'limit'])],
            'hours' => ['required', 'numeric', 'min:0', 'max:400'],
            'months' => ['required', 'integer', 'min:1', 'max:12'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $perMonth = match ($data['mode']) {
            'total' => round($data['hours'] / $data['months'], 2),
            default => (float) $data['hours'],
        };

        DB::transaction(function () use ($data, $perMonth, $roster, $request) {
            foreach (Employee::whereIn('id', $data['employee_ids'])->get() as $employee) {
                $plan = HourPlan::create([
                    'employee_id' => $employee->id,
                    'start_year' => $roster->year,
                    'start_month' => $roster->month,
                    'months' => $data['months'],
                    'mode' => $data['mode'] === 'limit' ? HourPlan::LIMIT : HourPlan::REDUCE,
                    'hours' => $perMonth,
                    'note' => $data['note'] ?? null,
                    'created_by' => $request->user()->id,
                ]);

                AuditLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'HourPlan.created',
                    'auditable_type' => $plan->getMorphClass(),
                    'auditable_id' => $plan->id,
                    'employee_id' => $employee->id,
                    'subject_date' => $plan->start()->toDateString(),
                    'reason' => 'hour_plan_'.$plan->mode,
                    'reason_params' => ['hours' => (float) $plan->hours, 'months' => $plan->months],
                    'new_values' => $plan->only(['start_year', 'start_month', 'months', 'mode', 'hours', 'note']),
                    'description' => sprintf('Hour plan for %s %s: %s %.2f h/month for %d month(s) from %04d-%02d',
                        $employee->first_name, $employee->last_name, $plan->mode, $plan->hours, $plan->months, $plan->start_year, $plan->start_month),
                ]);
            }
        });

        return back();
    }

    public function destroy(Request $request, HourPlan $hourPlan): RedirectResponse
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'HourPlan.deleted',
            'auditable_type' => $hourPlan->getMorphClass(),
            'auditable_id' => $hourPlan->id,
            'employee_id' => $hourPlan->employee_id,
            'subject_date' => $hourPlan->start()->toDateString(),
            'reason' => 'hour_plan_deleted',
            'old_values' => $hourPlan->only(['start_year', 'start_month', 'months', 'mode', 'hours', 'note']),
            'description' => sprintf('Hour plan %d deleted', $hourPlan->id),
        ]);
        $hourPlan->delete();

        return back();
    }
}
