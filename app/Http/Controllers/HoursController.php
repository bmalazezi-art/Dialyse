<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BalanceAdjustment;
use App\Models\Employee;
use App\Models\MonthlyBalance;
use App\Services\Roster\BalanceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Stundenkonto": IST / SOLL / Saldo alt / bezahlt / Saldo neu per person for one month.
 * SOLL and Saldo alt can be set by hand; Saldo neu always follows (Saldo alt + IST − SOLL − bezahlt).
 */
class HoursController extends Controller
{
    public function index(Request $request, BalanceCalculator $balances): Response
    {
        $month = $this->month($request->query('month'));
        $employees = $this->employees();
        $totals = $balances->forMonth($month->year, $month->month, $employees);

        return Inertia::render('hours/index', [
            'month' => $month->format('Y-m'),
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->format('Y-m'),
            'rows' => $employees->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => $e->first_name.' '.$e->last_name,
                'role' => $e->role->value,
                'employment_pct' => $e->employment_pct,
                ...collect($totals[$e->id])->only(['actual', 'target', 'target_auto', 'paid', 'balance_prev', 'balance_prev_auto', 'balance_new', 'adjustment_note'])->all(),
            ])->values(),
        ]);
    }

    /** Set SOLL / Saldo alt by hand (null = calculated again). Logged in the Protokoll. */
    public function update(Request $request, BalanceCalculator $balances): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'target' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'balance_prev' => ['nullable', 'numeric', 'min:-2000', 'max:2000'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);
        $employee = Employee::findOrFail($data['employee_id']);
        $month = $this->month($data['month']);
        $keys = ['employee_id' => $employee->id, 'year' => $month->year, 'month' => $month->month];

        $before = $balances->forMonth($month->year, $month->month, collect([$employee]))[$employee->id];

        DB::transaction(function () use ($data, $keys, $employee, $month, $balances, $request, $before) {
            $target = $data['target'] ?? null;
            $prev = $data['balance_prev'] ?? null;
            if ($target === null && $prev === null) {
                BalanceAdjustment::where($keys)->delete();
            } else {
                BalanceAdjustment::updateOrCreate($keys, [
                    'target' => $target, 'balance_prev' => $prev, 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id,
                ]);
            }

            // published months keep a stored balance: bring this one and the later ones up to date, oldest first
            $stored = MonthlyBalance::where('employee_id', $employee->id)
                ->where(fn ($q) => $q->where('year', '>', $month->year)->orWhere(fn ($q) => $q->where('year', $month->year)->where('month', '>=', $month->month)))
                ->orderBy('year')->orderBy('month')->get();
            foreach ($stored as $row) {
                $fresh = $balances->forMonth($row->year, $row->month, collect([$employee]))[$employee->id];
                $row->update([
                    'target_hours' => $fresh['target'], 'balance_prev' => $fresh['balance_prev'], 'balance_new' => $fresh['balance_new'],
                ]);
            }

            $after = $balances->forMonth($month->year, $month->month, collect([$employee]))[$employee->id];
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'BalanceAdjustment.updated',
                'auditable_type' => $employee->getMorphClass(),
                'auditable_id' => $employee->id,
                'employee_id' => $employee->id,
                'subject_date' => $month->toDateString(),
                'reason' => 'hours_adjusted',
                'reason_params' => array_filter(['note' => $data['note'] ?? null]),
                'old_values' => ['target' => $before['target'], 'balance_prev' => $before['balance_prev'], 'balance_new' => $before['balance_new']],
                'new_values' => ['target' => $after['target'], 'balance_prev' => $after['balance_prev'], 'balance_new' => $after['balance_new']],
                'description' => sprintf('%s %s · %s: SOLL %.2f → %.2f h, Saldo alt %.2f → %.2f h',
                    $employee->first_name, $employee->last_name, $month->format('Y-m'),
                    $before['target'], $after['target'], $before['balance_prev'], $after['balance_prev']),
            ]);
        });

        return back()->with('success', __('flash.saved'));
    }

    private function employees()
    {
        return Employee::where('active', true)->orderByDesc('is_core')->orderByDesc('employment_pct')->orderBy('sort')->orderBy('last_name')->get();
    }

    private function month(mixed $value): CarbonImmutable
    {
        return is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)
            ? CarbonImmutable::create((int) $m[1], (int) $m[2], 1)
            : CarbonImmutable::now()->startOfMonth();
    }
}
