<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\RosterStatus;
use App\Enums\ShiftGroup;
use App\Http\Requests\UpdateRosterCellRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\HourPlan;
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
use App\Services\Roster\ShiftLeads;
use App\Services\Roster\UndoLastChange;
use App\Models\RosterEntry;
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
            'shareLink' => $canManage ? optional(\App\Models\RosterShareLink::latest('id')->first(), fn ($l) => route('roster.shared', $l->token)) : null,
            // rule check of the current roster (admin only)
            'problems' => $roster ? $checker->check($roster) : [],
            'locations' => Location::orderBy('id')->get(['id', 'code', 'name']),
            // open wishes of this month, shown (and approved) before generating
            'openWishes' => $canManage ? $this->openWishes($month) : [],
            // "Stunden abbauen" plans that cover this month (admin only)
            'hourPlans' => $canManage ? $this->hourPlans($month) : [],
            // "Stunden-Warnung": balances above this are shown in a banner (admin only)
            'balanceWarnHours' => (float) config('dialyse.balance_warning_hours', 20),
            // rest between shifts (0 = rule off)
            'minRestHours' => (float) config('dialyse.min_rest_hours', 0),
            // "Rückgängig": what the undo button would undo (admin only)
            'undo' => $canManage && $roster ? $this->undoInfo($roster) : null,
        ]);
    }

    /** @return array{count: int, descriptions: list<string>, at: string}|null */
    private function undoInfo(Roster $roster): ?array
    {
        $step = app(UndoLastChange::class)->lastStep($roster);

        return $step->isEmpty() ? null : [
            'count' => $step->count(),
            'descriptions' => $step->pluck('description')->filter()->values()->all(),
            'at' => $step->last()->created_at->toIso8601String(),
        ];
    }

    public function undo(Request $request, Roster $roster, UndoLastChange $undo): RedirectResponse
    {
        $step = $undo->undo($roster, $request->user());

        return back()->with('success', $step->isEmpty() ? __('flash.nothing_to_undo') : __('flash.undone', ['count' => $step->count()]));
    }

    /** @return list<array<string, mixed>> */
    private function hourPlans(CarbonImmutable $month): array
    {
        return HourPlan::with('employee')->covering($month->year, $month->month)->orderBy('id')->get()
            ->map(fn (HourPlan $p) => [
                'id' => $p->id,
                'employee' => $p->employee->first_name.' '.$p->employee->last_name,
                'mode' => $p->mode,
                'hours' => (float) $p->hours,
                'months' => $p->months,
                'month_number' => $p->monthNumber($month->year, $month->month),
                'start' => $p->start()->format('Y-m'),
                'end' => $p->end()->format('Y-m'),
                'note' => $p->note,
            ])->values()->all();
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
                'option' => $r->shiftCode ? (array_search($r->shiftCode->code, RosterWishController::OPTIONS, true) ?: null) : null,
                'message' => $r->message,
            ])->values()->all();
    }

    /** Create an empty draft roster for a month. */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $validated['month']);

        $roster = Roster::firstOrCreate(['year' => $month->year, 'month' => $month->month], ['status' => RosterStatus::Draft]);
        \App\Support\GermanHolidays::ensure($month->year); // nationwide holidays of that year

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
        // keep exactly one Schichtleitung per shift that day
        app(ShiftLeads::class)->assign($roster, CarbonImmutable::parse($request->validated('date')));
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
        app(ShiftLeads::class)->assign($roster, $date);
    }

    /** Schichtleitung chosen by the admin (or removed again – then the program picks someone else). */
    public function setLead(Request $request, Roster $roster, ShiftLeads $leads): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'lead' => ['required', 'boolean'],
        ]);
        $entry = RosterEntry::with(['shiftCode', 'employee'])->where('roster_id', $roster->id)
            ->where('employee_id', $validated['employee_id'])->whereDate('date', $validated['date'])->first();
        abort_unless($entry && in_array($entry->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true), 422);
        if ($validated['lead'] && $entry->employee->role === \App\Enums\EmployeeRole::Trainee) {
            return back()->withErrors(['lead' => __('errors.trainee_cannot_lead')]);
        }

        $leads->setManual($roster, $entry, (bool) $validated['lead']);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'RosterEntry.lead',
            'auditable_type' => $entry->getMorphClass(),
            'auditable_id' => $entry->id,
            'employee_id' => $entry->employee_id,
            'subject_date' => $validated['date'],
            'reason' => $validated['lead'] ? 'lead_set' : 'lead_removed',
            'reason_params' => ['group' => $entry->shiftCode->group->value],
            'description' => sprintf('%s %s %s as shift lead (%s %s)', $entry->employee->first_name, $entry->employee->last_name,
                $validated['lead'] ? 'set' : 'removed', $validated['date'], $entry->shiftCode->group->value),
        ]);

        return back();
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

        $result = $planner->generate($roster, $mode); // also assigns the Schichtleitung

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

    /** "Einspringer finden": who could fill an open place in an understaffed shift. */
    public function standIns(Request $request, Roster $roster, ReplacementFinder $finder): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'group' => ['required', Rule::in([ShiftGroup::Early->value, ShiftGroup::Late->value])],
            'location' => ['required', Rule::exists('locations', 'code')],
        ]);
        $date = CarbonImmutable::parse($validated['date']);
        abort_unless($date->year === $roster->year && $date->month === $roster->month, 422);

        return response()->json($finder->standIns($roster, $date, ShiftGroup::from($validated['group']), $validated['location']));
    }

    /** Put the chosen person into the open place (room / EGE code chosen automatically). */
    public function standIn(Request $request, Roster $roster, ReplacementFinder $finder, RosterEditor $editor, ShiftLeads $leads): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'group' => ['required', Rule::in([ShiftGroup::Early->value, ShiftGroup::Late->value])],
            'location' => ['required', Rule::exists('locations', 'code')],
        ]);
        $date = CarbonImmutable::parse($validated['date']);
        abort_unless($date->year === $roster->year && $date->month === $roster->month, 422);
        $group = ShiftGroup::from($validated['group']);
        $location = \App\Models\Location::where('code', $validated['location'])->first();
        $employee = Employee::findOrFail($validated['employee_id']);

        // only people the finder offers (hard rules)
        $offered = collect($finder->standIns($roster, $date, $group, $location->code)['candidates'])->pluck('employee_id');
        if (! $offered->contains($employee->id)) {
            return back()->withErrors(['stand_in' => __('errors.stand_in_not_allowed')]);
        }

        $code = $finder->codeForOpenPlace($finder->team($date, $group, $location), $group, $location, $employee->role === \App\Enums\EmployeeRole::Trainee);
        $editor->because('stand_in');
        $editor->updateCell($roster, $employee, $date, [
            'shift_code_id' => $code->id,
            'location_id' => $location->code === 'MAIN' ? null : $location->id,
        ], $request->user());
        $editor->because(null);
        $leads->assign($roster, $date);

        return back()->with('success', __('flash.stand_in', ['name' => $employee->first_name.' '.$employee->last_name, 'code' => $code->code]));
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
        app(ShiftLeads::class)->assign($roster, $date);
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

    /**
     * Delete a draft month completely (cells, the month itself and any saved balances of that month).
     * Published months are protected: staff may already rely on them.
     * Wishes / vacation that were approved and touch this month are set back to "open",
     * so they show up again (pre-ticked) the next time the month is generated.
     * (A vacation 27.12.–07.01. keeps its January cells; approving it again rewrites them the same way.)
     */
    public function destroy(Request $request, Roster $roster): RedirectResponse
    {
        abort_if($roster->status !== RosterStatus::Draft, 422, __('errors.roster_published_delete'));

        $month = CarbonImmutable::create($roster->year, $roster->month, 1);
        $label = sprintf('%04d-%02d', $roster->year, $roster->month);

        DB::transaction(function () use ($request, $roster, $month, $label) {
            $cells = $roster->entries()->count();

            $reopened = StaffRequest::where('status', RequestStatus::Approved)
                ->whereIn('type', [RequestType::WishOff, RequestType::WishWork, RequestType::Vacation])
                ->where('start_date', '<=', $month->endOfMonth()->toDateString())
                ->where('end_date', '>=', $month->toDateString())
                ->update(['status' => RequestStatus::Open, 'decided_by' => null, 'decided_at' => null, 'admin_comment' => null]);

            MonthlyBalance::where(['year' => $roster->year, 'month' => $roster->month])->delete();
            $roster->entries()->delete();
            $roster->delete();

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'Roster.deleted',
                'auditable_type' => $roster->getMorphClass(),
                'auditable_id' => $roster->id,
                'subject_date' => $month->toDateString(),
                'reason' => 'deleted',
                'reason_params' => ['cells' => $cells],
                'old_values' => ['status' => $roster->status->value, 'cells' => $cells, 'reopened_requests' => $reopened],
                'description' => sprintf('Draft roster %s deleted (%d cells, %d requests reopened)', $label, $cells, $reopened),
            ]);
        });

        return to_route('roster.index', ['month' => $label])->with('success', __('flash.roster_deleted'));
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
