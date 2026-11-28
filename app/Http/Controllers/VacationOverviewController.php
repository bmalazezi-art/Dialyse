<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\RosterEntry;
use App\Models\StaffRequest;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use App\Models\AuditLog;
use App\Services\Requests\RequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Urlaubsplan": who is on vacation when, for a whole year – to spot overlaps early.
 * Vacation in the roster (U) is solid; open vacation requests / wishes not yet approved are shown striped.
 */
class VacationOverviewController extends Controller
{
    public function index(Request $request): Response
    {
        $year = (int) $request->integer('year', now()->year);
        $year = max(2000, min(2100, $year));
        $from = CarbonImmutable::create($year, 1, 1);
        $to = $from->endOfYear();

        $employees = Employee::where('active', true)->orderByDesc('is_core')->orderByDesc('employment_pct')->orderBy('sort')->orderBy('last_name')->get();

        // vacation in the roster
        $taken = RosterEntry::query()
            ->join('shift_codes', 'shift_codes.id', '=', 'roster_entries.shift_code_id')
            ->where('shift_codes.is_vacation', true)
            ->whereBetween('roster_entries.date', [$from->toDateString(), $to->toDateString()])
            ->get(['roster_entries.employee_id', 'roster_entries.date'])
            ->groupBy('employee_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => CarbonImmutable::parse($r->date)->toDateString())->unique()->values()->all());

        // open vacation requests (not yet in the roster)
        $holidays = Holiday::whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->mapWithKeys(fn (Holiday $h) => [$h->date->toDateString() => $h->name]);
        $openRequests = StaffRequest::where('type', RequestType::Vacation)->where('status', RequestStatus::Open)
            ->where('start_date', '<=', $to->toDateString())->where('end_date', '>=', $from->toDateString())
            ->get()->groupBy('employee_id');
        $pending = $openRequests
            ->map(fn ($requests) => $requests->flatMap(fn (StaffRequest $r) => collect(CarbonPeriod::create($r->start_date, $r->end_date))
                ->map(fn ($d) => CarbonImmutable::instance($d))
                ->filter(fn (CarbonImmutable $d) => $d->year === $year && $d->isWeekday() && ! isset($holidays[$d->toDateString()]))
                ->map(fn ($d) => $d->toDateString()))->unique()->values()->all());

        return Inertia::render('vacation/index', [
            'year' => $year,
            'holidays' => $holidays,
            'warnAt' => (int) config('dialyse.vacation_overlap_warn', 0),
            'employees' => $employees->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => $e->first_name.' '.$e->last_name,
                'role' => $e->role->value,
                'entitlement' => (float) $e->vacation_days_per_year,
                'taken' => $taken->get($e->id, []),
                'pending' => array_values(array_diff($pending->get($e->id, []), $taken->get($e->id, []))),
                // open vacation requests (striped) with their id, so they can be removed here
                'open_requests' => $openRequests->get($e->id, collect())->map(fn (StaffRequest $r) => [
                    'id' => $r->id, 'start' => $r->start_date->toDateString(), 'end' => $r->end_date->toDateString(),
                ])->values(),
            ])->values(),
        ]);
    }

    /**
     * Enter vacation right here: one request per person; with "approve" (default) it is written into the
     * roster at once (U on working days, F on weekends / holidays, free weekend around it, Früh before),
     * creating draft months that do not exist yet. Without it, it stays open and is approved when generating.
     */
    public function store(Request $request, RequestService $requests): RedirectResponse
    {
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'distinct', Rule::exists('employees', 'id')->where('active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'approve' => ['boolean'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        if (CarbonImmutable::parse($data['start_date'])->diffInDays(CarbonImmutable::parse($data['end_date'])) > 61) {
            throw ValidationException::withMessages(['end_date' => __('errors.vacation_too_long')]);
        }
        $approve = $request->boolean('approve', true);

        DB::transaction(function () use ($data, $approve, $request, $requests) {
            foreach (Employee::whereIn('id', $data['employee_ids'])->get() as $employee) {
                $vacation = $employee->requests()->create([
                    'type' => RequestType::Vacation,
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'],
                    'message' => $data['note'] ?? null,
                    'status' => RequestStatus::Open,
                ]);
                AuditLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'StaffRequest.created',
                    'auditable_type' => $vacation->getMorphClass(),
                    'auditable_id' => $vacation->id,
                    'employee_id' => $employee->id,
                    'subject_date' => $data['start_date'],
                    'reason' => 'request_entered',
                    'reason_params' => ['type' => 'vacation', 'to' => $data['end_date']],
                    'description' => sprintf('Vacation %s–%s entered by the admin (vacation plan)', $data['start_date'], $data['end_date']),
                ]);
                if ($approve) {
                    $requests->approve($vacation, $request->user(), $data['note'] ?? null);
                }
            }
        });

        return back()->with('success', $approve ? __('flash.vacation_saved') : __('flash.vacation_requested'));
    }

    /** Remove a vacation that is still open (striped) – e.g. entered by mistake. */
    public function destroy(StaffRequest $staffRequest): RedirectResponse
    {
        abort_unless($staffRequest->type === RequestType::Vacation && $staffRequest->status === RequestStatus::Open, 422);
        $staffRequest->delete();

        return back();
    }

    /**
     * Delete a vacation that is already in the roster (green): the vacation days (U, and the F on weekends /
     * holidays inside it) become empty again, so they can be planned; the free weekend and the early shift that
     * were added around it are unlocked. The approved request is removed. Logged in the Protokoll.
     */
    public function destroyTaken(Request $request, \App\Services\Roster\RosterEditor $editor, \App\Services\Roster\ShiftLeads $leads): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $employee = Employee::findOrFail($data['employee_id']);
        $day = CarbonImmutable::parse($data['date']);

        // the approved vacation covering that day – otherwise the block of vacation days around it
        $vacation = StaffRequest::where(['employee_id' => $employee->id, 'type' => RequestType::Vacation, 'status' => RequestStatus::Approved])
            ->whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)->first();
        [$from, $to] = $vacation
            ? [CarbonImmutable::instance($vacation->start_date), CarbonImmutable::instance($vacation->end_date)]
            : $this->vacationBlock($employee, $day);
        if ($from === null) {
            // nothing there any more (e.g. deleted in another tab / an old page): just show the current state
            return back()->with('success', __('flash.vacation_already_gone'));
        }

        DB::transaction(function () use ($employee, $from, $to, $vacation, $editor, $leads, $request) {
            $editor->because('vacation_deleted');
            $cells = RosterEntry::with(['shiftCode', 'roster'])->where('employee_id', $employee->id)
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get();
            foreach ($cells as $cell) {
                // the vacation days themselves (U) and the F that the vacation put on weekends / holidays
                if ($cell->shiftCode->is_vacation || ($vacation && $cell->locked && $cell->shiftCode->code === 'F')) {
                    $editor->updateCell($cell->roster, $employee, CarbonImmutable::instance($cell->date), ['shift_code_id' => null], $request->user());
                }
            }
            // free weekend / early shift added around the vacation: unlock, so the planner may change them again
            RosterEntry::where('employee_id', $employee->id)->where('locked', true)
                ->where(fn ($q) => $q->whereBetween('date', [$from->subDays(3)->toDateString(), $from->subDay()->toDateString()])
                    ->orWhereBetween('date', [$to->addDay()->toDateString(), $to->addDays(2)->toDateString()]))
                ->update(['locked' => false]);
            $editor->because(null);
            $vacation?->delete();

            foreach (\App\Models\Roster::whereIn('id', $cells->pluck('roster_id')->unique())->get() as $roster) {
                for ($d = $from; $d <= $to; $d = $d->addDay()) {
                    if ($d->year === $roster->year && $d->month === $roster->month) {
                        $leads->assign($roster, $d);
                    }
                }
            }
        });

        return back()->with('success', __('flash.vacation_deleted', ['from' => $from->format('d.m.'), 'to' => $to->format('d.m.Y')]));
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} consecutive vacation days (U, weekends between them) around $day */
    private function vacationBlock(Employee $employee, CarbonImmutable $day): array
    {
        $codes = RosterEntry::with('shiftCode')->where('employee_id', $employee->id)
            ->whereBetween('date', [$day->subDays(40)->toDateString(), $day->addDays(40)->toDateString()])->get()
            ->keyBy(fn ($e) => $e->date->toDateString());
        $isVacation = fn (CarbonImmutable $d) => (bool) $codes->get($d->toDateString())?->shiftCode->is_vacation;
        if (! $isVacation($day)) {
            return [null, null];
        }
        [$from, $to] = [$day, $day];
        while ($isVacation($from->subDay())) {
            $from = $from->subDay();
        }
        while ($isVacation($to->addDay())) {
            $to = $to->addDay();
        }

        return [$from, $to];
    }
}
