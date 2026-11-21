<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\RosterStatus;
use App\Enums\ShiftGroup;
use App\Http\Requests\UpdateRosterCellRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MonthlyBalance;
use App\Models\OvertimePayout;
use App\Models\Roster;
use App\Models\StaffRequest;
use App\Services\Planner\ReplacementFinder;
use App\Services\Planner\RosterChecker;
use App\Services\Planner\RosterPlanner;
use App\Services\Requests\RequestService;
use App\Services\Roster\BalanceCalculator;
use App\Services\Roster\RosterEditor;
use App\Services\Roster\RosterMonthView;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RosterController extends Controller
{
    public function index(Request $request, RosterMonthView $view, RosterChecker $checker): Response
    {
        $month = $this->parseMonth($request->query('month'));
        $canManage = $request->user()->can('manage-roster');
        $roster = $canManage ? Roster::where(['year' => $month->year, 'month' => $month->month])->first() : null;

        $data = $view->build($month->year, $month->month);
        // Read-only users (doctors) only see published rosters, without confidential details.
        if (! $canManage) {
            $data = ($data['roster']['status'] ?? null) === 'published'
                ? $view->redactForReadOnly($data)
                : [...$data, 'roster' => null, 'employees' => [], 'coverage' => [], 'codes' => [], 'showBalances' => false];
        }

        return Inertia::render('roster/index', [
            ...$data,
            'canManage' => $canManage,
            // rule check of the current roster (admin only)
            'problems' => $roster ? $checker->check($roster) : [],
            'locations' => Location::orderBy('id')->get(['id', 'code', 'name']),
            // open wishes of this month, shown (and approved) before generating
            'openWishes' => $canManage ? $this->openWishes($month) : [],
        ]);
    }

    /** @return Builder<StaffRequest> */
    private function openWishQuery(CarbonImmutable $month): Builder
    {
        return StaffRequest::with(['employee', 'shiftCode'])
            ->where('status', RequestStatus::Open)
            ->whereIn('type', [RequestType::WishOff, RequestType::WishWork, RequestType::Vacation])
            ->where('start_date', '<=', $month->endOfMonth()->toDateString())
            ->where('end_date', '>=', $month->startOfMonth()->toDateString());
    }

    /** @return list<array<string, mixed>> */
    private function openWishes(CarbonImmutable $month): array
    {
        return $this->openWishQuery($month)->orderBy('start_date')->get()
            ->map(fn (StaffRequest $r) => [
                'id' => $r->id,
                'type' => $r->type->value,
                'employee' => $r->employee->first_name.' '.$r->employee->last_name,
                'start_date' => $r->start_date->toDateString(),
                'end_date' => $r->end_date->toDateString(),
                'code' => $r->shiftCode?->code,
                // "early" / "late" / "ege_early" / "ege_late" for wishes entered as a shift (the room is not fixed)
                'option' => array_search($r->shiftCode?->code, RosterWishController::OPTIONS, true) ?: null,
                'message' => $r->message,
            ])->values()->all();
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
                'subject_date' => $month->toDateString(),
                'reason' => 'created',
                'description' => sprintf('Roster %s created', $validated['month']),
            ]);
        }

        return to_route('roster.index', ['month' => $validated['month']]);
    }

    public function updateCell(UpdateRosterCellRequest $request, Roster $roster, RosterEditor $editor): RedirectResponse
    {
        $this->applyCell($request, $roster, $editor);

        return back();
    }

    private function applyCell(UpdateRosterCellRequest $request, Roster $roster, RosterEditor $editor): void
    {
        $editor->updateCell(
            $roster,
            Employee::findOrFail($request->validated('employee_id')),
            CarbonImmutable::parse($request->validated('date')),
            $request->safe()->only(['shift_code_id', 'location_id', 'extra_hours', 'extra_reason', 'note']) + ['shift_code_id' => null],
            $request->user(),
        );
    }

    public function swap(Request $request, Roster $roster, RosterEditor $editor): RedirectResponse
    {
        $this->applySwap($request, $roster, $editor);

        return back()->with('success', __('flash.swapped'));
    }

    private function applySwap(Request $request, Roster $roster, RosterEditor $editor): void
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'swap_with_employee_id' => ['required', 'integer', 'different:employee_id', Rule::exists('employees', 'id')],
        ]);

        $date = CarbonImmutable::parse($validated['date']);
        abort_unless($date->year === $roster->year && $date->month === $roster->month, 422);

        $editor->swap($roster, $date, Employee::findOrFail($validated['employee_id']), Employee::findOrFail($validated['swap_with_employee_id']), $request->user());
    }

    /** Automatic planning of a draft roster. */
    public function generate(Request $request, Roster $roster, RosterPlanner $planner, RequestService $requests): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in([RosterPlanner::MODE_REPLACE, RosterPlanner::MODE_FILL_EMPTY])],
            'approve' => ['array'],
            'approve.*' => ['integer'],
        ]);
        $mode = $validated['mode'];

        if ($roster->isPublished()) {
            return back()->withErrors(['generate' => __('errors.generate_published')]);
        }

        // Approve the selected wishes first: they become locked cells that the planner keeps.
        $month = CarbonImmutable::create($roster->year, $roster->month, 1);
        $this->openWishQuery($month)->whereIn('id', $validated['approve'] ?? [])->get()
            ->each(fn (StaffRequest $wish) => $requests->approve($wish, $request->user(), null));

        $result = $planner->generate($roster, $mode);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'Roster.generated',
            'auditable_type' => $roster->getMorphClass(),
            'auditable_id' => $roster->id,
            'subject_date' => sprintf('%04d-%02d-01', $roster->year, $roster->month),
            'reason' => 'generated',
            'reason_params' => ['cells' => $result['created'], 'problems' => count($result['problems'])],
            'new_values' => ['mode' => $mode, 'cells' => $result['created'], 'kept' => $result['kept'], 'problems' => count($result['problems']), 'shortfall' => $result['shortfall']],
            'description' => sprintf('Roster %04d-%02d generated automatically (%d cells, %d kept, %d problems)',
                $roster->year, $roster->month, $result['created'], $result['kept'], count($result['problems'])),
        ]);

        return back()->with('success', count($result['problems']) === 0
            ? __('flash.generated_ok')
            : __('flash.generated_with_problems', ['count' => count($result['problems'])]));
    }

    /** "Ersatz finden": ranked candidates for one shift (JSON for the cell editor). */
    public function replacements(Request $request, Roster $roster, ReplacementFinder $finder): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $date = CarbonImmutable::parse($validated['date']);
        abort_unless($date->year === $roster->year && $date->month === $roster->month, 422);

        return response()->json($finder->candidates($roster, Employee::findOrFail($validated['employee_id']), $date));
    }

    public function replace(Request $request, Roster $roster, RosterEditor $editor): RedirectResponse
    {
        $this->applyReplace($request, $roster, $editor);

        return back()->with('success', __('flash.replaced'));
    }

    private function applyReplace(Request $request, Roster $roster, RosterEditor $editor): void
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'replacement_id' => ['required', 'integer', 'different:employee_id', Rule::exists('employees', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'absence_code_id' => ['required', 'integer', Rule::exists('shift_codes', 'id')->whereIn('group', [ShiftGroup::Absence->value, ShiftGroup::Off->value, ShiftGroup::Training->value])],
        ]);
        $date = CarbonImmutable::parse($validated['date']);
        abort_unless($date->year === $roster->year && $date->month === $roster->month, 422);

        $editor->replace($roster, Employee::findOrFail($validated['employee_id']), Employee::findOrFail($validated['replacement_id']),
            $date, (int) $validated['absence_code_id'], $request->user());
    }

    /*
     * "Achtung" before saving: the change is applied inside a transaction, the roster is checked,
     * and everything is rolled back. Only problems that the change would newly cause are returned.
     */
    public function previewCell(UpdateRosterCellRequest $request, Roster $roster, RosterEditor $editor, RosterChecker $checker): JsonResponse
    {
        return $this->simulate($roster, $checker, fn () => $this->applyCell($request, $roster, $editor));
    }

    public function previewSwap(Request $request, Roster $roster, RosterEditor $editor, RosterChecker $checker): JsonResponse
    {
        return $this->simulate($roster, $checker, fn () => $this->applySwap($request, $roster, $editor));
    }

    public function previewReplace(Request $request, Roster $roster, RosterEditor $editor, RosterChecker $checker): JsonResponse
    {
        return $this->simulate($roster, $checker, fn () => $this->applyReplace($request, $roster, $editor));
    }

    private function simulate(Roster $roster, RosterChecker $checker, \Closure $change): JsonResponse
    {
        $key = fn (array $problem) => json_encode($problem);
        $before = array_flip(array_map($key, $checker->check($roster)));

        DB::beginTransaction();
        try {
            $change();
            $after = $checker->check($roster);
        } finally {
            DB::rollBack();
        }

        return response()->json([
            'warnings' => array_values(array_filter($after, fn ($p) => ! isset($before[$key($p)]))),
        ]);
    }

    /** "davon bezahlt": overtime hours paid out this month (0 removes the entry). */
    public function payout(Request $request, Roster $roster, BalanceCalculator $balances): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'hours' => ['required', 'numeric', 'min:0', 'max:500'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);
        $employee = Employee::findOrFail($validated['employee_id']);
        $keys = ['employee_id' => $employee->id, 'year' => $roster->year, 'month' => $roster->month];
        $old = (float) (OvertimePayout::where($keys)->value('hours') ?? 0);

        if ((float) $validated['hours'] === 0.0) {
            OvertimePayout::where($keys)->delete();
        } else {
            OvertimePayout::updateOrCreate($keys, ['hours' => $validated['hours'], 'note' => $validated['note'] ?? null, 'created_by' => $request->user()->id]);
        }

        // keep a stored (published) month balance in sync
        if ($stored = MonthlyBalance::where($keys)->first()) {
            $fresh = $balances->forMonth($roster->year, $roster->month, collect([$employee]))[$employee->id];
            $stored->update(['paid_hours' => $fresh['paid'], 'balance_new' => $fresh['balance_new']]);
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'OvertimePayout.updated',
            'auditable_type' => $roster->getMorphClass(),
            'auditable_id' => $roster->id,
            'employee_id' => $employee->id,
            'subject_date' => sprintf('%04d-%02d-01', $roster->year, $roster->month),
            'reason' => 'payout',
            'reason_params' => array_filter(['note' => $validated['note'] ?? null]),
            'old_values' => ['hours' => $old],
            'new_values' => ['hours' => (float) $validated['hours'], 'note' => $validated['note'] ?? null],
            'description' => sprintf('%s %s · %04d-%02d: paid overtime %.2f h → %.2f h',
                $employee->first_name, $employee->last_name, $roster->year, $roster->month, $old, $validated['hours']),
        ]);

        return back()->with('success', __('flash.saved'));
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
