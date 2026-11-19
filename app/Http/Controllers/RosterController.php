<?php

namespace App\Http\Controllers;

use App\Enums\RosterStatus;
use App\Http\Requests\UpdateRosterCellRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Services\Roster\RosterEditor;
use App\Services\Roster\RosterMonthView;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RosterController extends Controller
{
    public function index(Request $request, RosterMonthView $view): Response
    {
        $month = $this->parseMonth($request->query('month'));

        return Inertia::render('roster/index', [
            ...$view->build($month->year, $month->month),
            'canManage' => $request->user()->can('manage-roster'),
            'locations' => Location::orderBy('id')->get(['id', 'code', 'name']),
        ]);
    }

    /** Create an empty draft roster for a month. */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $validated['month']);

        $roster = Roster::firstOrCreate(['year' => $month->year, 'month' => $month->month], ['status' => RosterStatus::Draft]);

        if ($roster->wasRecentlyCreated) {
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'Roster.created',
                'auditable_type' => $roster->getMorphClass(),
                'auditable_id' => $roster->id,
                'description' => sprintf('Roster %s created', $validated['month']),
            ]);
        }

        return to_route('roster.index', ['month' => $validated['month']]);
    }

    public function updateCell(UpdateRosterCellRequest $request, Roster $roster, RosterEditor $editor): RedirectResponse
    {
        $editor->updateCell(
            $roster,
            Employee::findOrFail($request->validated('employee_id')),
            CarbonImmutable::parse($request->validated('date')),
            $request->safe()->only(['shift_code_id', 'location_id', 'extra_hours', 'extra_reason', 'note']) + ['shift_code_id' => null],
            $request->user(),
        );

        return back();
    }

    public function swap(Request $request, Roster $roster, RosterEditor $editor): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'swap_with_employee_id' => ['required', 'integer', 'different:employee_id', Rule::exists('employees', 'id')],
        ]);

        $date = CarbonImmutable::parse($validated['date']);
        abort_unless($date->year === $roster->year && $date->month === $roster->month, 422);

        $editor->swap($roster, $date, Employee::findOrFail($validated['employee_id']), Employee::findOrFail($validated['swap_with_employee_id']), $request->user());

        return back()->with('success', __('flash.swapped'));
    }

    public function publish(Request $request, Roster $roster, RosterEditor $editor): RedirectResponse
    {
        $editor->publish($roster, $request->user());

        return back()->with('success', __('flash.published'));
    }

    /** "2026-11" → first day of that month; invalid or missing → current month. */
    private function parseMonth(mixed $value): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1);
        }

        return CarbonImmutable::now()->startOfMonth();
    }
}
