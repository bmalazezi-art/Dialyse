<?php

namespace App\Services\Planner;

use App\Enums\EmployeeRole;
use App\Enums\ShiftGroup;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use Illuminate\Support\Collection;
use App\Services\Roster\BalanceCalculator;
use Carbon\CarbonImmutable;

/**
 * "Ersatz finden": who can take over a shift when someone calls in sick – and
 * "Einspringer finden": who can fill an open place in an understaffed shift.
 *
 * Excluded (hard rules): already working / absent / in training that day, locked cells,
 * less than 11 h rest to the day before or after, EGE shift without EGE qualification.
 *
 * Ranked (best first): most hours missing this month, room left in the week (employment %),
 * a core person when the shift would otherwise have no core staff, a plain "F" day before an "FA" day.
 */
class ReplacementFinder
{
    public function __construct(private BalanceCalculator $balances) {}

    /** @return array{shift: array<string, mixed>, candidates: list<array<string, mixed>>} */
    public function candidates(Roster $roster, Employee $absent, CarbonImmutable $date): array
    {
        $entry = RosterEntry::with(['shiftCode.location', 'location'])
            ->where(['employee_id' => $absent->id, 'date' => $date->toDateString()])->first();
        abort_unless($entry && in_array($entry->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true), 422);

        $code = $entry->shiftCode;
        $group = $code->group;
        $location = $entry->location ?? $code->location; // VEG/SEG carry their own location
        $isEge = $location?->code === 'EGE';

        $employees = Employee::active()->where('id', '!=', $absent->id)->rosterOrder()->get();
        $around = RosterEntry::with('shiftCode')
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('date', [$date->subDay()->toDateString(), $date->addDay()->toDateString()])
            ->get()->groupBy('employee_id');
        $weekShifts = RosterEntry::query()
            ->join('shift_codes', 'shift_codes.id', '=', 'roster_entries.shift_code_id')
            ->whereIn('shift_codes.group', [ShiftGroup::Early->value, ShiftGroup::Late->value])
            ->whereBetween('roster_entries.date', [$date->startOfWeek()->toDateString(), $date->endOfWeek()->toDateString()])
            ->selectRaw('roster_entries.employee_id, count(*) as n')->groupBy('roster_entries.employee_id')
            ->pluck('n', 'roster_entries.employee_id');
        $balances = $this->balances->forMonth($date->year, $date->month, $employees);

        // Would the shift lose its only core person?
        $sameShift = RosterEntry::with(['shiftCode', 'employee'])->where('date', $date->toDateString())
            ->where('employee_id', '!=', $absent->id)->get()
            ->filter(fn ($e) => $e->shiftCode->group === $group);
        $needsCore = $absent->is_core && ! $sameShift->contains(fn ($e) => $e->employee->is_core);
        // PD day in the EGE: one PD nurse per shift is enough – a replacement must have PD only if nobody else there has
        $needsPd = $isEge && in_array($date->isoWeekday(), (array) config('dialyse.pd_weekdays'), true)
            && ! $sameShift->contains(fn ($e) => ($e->location_id ?? $e->shiftCode->location_id) === $location?->id && $e->employee->can_do_pd);

        $candidates = $this->rank($date, $code, $isEge, $location, $employees, $around, $weekShifts, $balances, $needsCore, $needsPd);

        return [
            'shift' => [
                'date' => $date->toDateString(),
                'code' => $code->code,
                'color' => $code->color,
                'group' => $group->value,
                'location' => $location?->code,
                'needs_core' => $needsCore,
            ],
            'candidates' => array_slice($candidates, 0, 8),
        ];
    }

    /**
     * "Einspringer finden": who can fill an open place in a shift (date, early/late, MAIN/EGE) that has
     * fewer people than the minimum staffing. Same hard rules as for a sick call, plus the trainee rules
     * (max. 2 per shift, never in the EGE).
     *
     * @return array{shift: array<string, mixed>, candidates: list<array<string, mixed>>}
     */
    public function standIns(Roster $roster, CarbonImmutable $date, ShiftGroup $group, string $locationCode): array
    {
        $location = Location::where('code', $locationCode)->firstOrFail();
        $isEge = $locationCode === 'EGE';
        $team = $this->team($date, $group, $location);
        $code = $this->codeForOpenPlace($team, $group, $location, false);

        $employees = Employee::active()->whereNotIn('id', $team->pluck('employee_id'))->rosterOrder()->get();
        $around = RosterEntry::with('shiftCode')
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('date', [$date->subDay()->toDateString(), $date->addDay()->toDateString()])
            ->get()->groupBy('employee_id');
        $weekShifts = RosterEntry::query()
            ->join('shift_codes', 'shift_codes.id', '=', 'roster_entries.shift_code_id')
            ->whereIn('shift_codes.group', [ShiftGroup::Early->value, ShiftGroup::Late->value])
            ->whereBetween('roster_entries.date', [$date->startOfWeek()->toDateString(), $date->endOfWeek()->toDateString()])
            ->selectRaw('roster_entries.employee_id, count(*) as n')->groupBy('roster_entries.employee_id')
            ->pluck('n', 'roster_entries.employee_id');
        $balances = $this->balances->forMonth($date->year, $date->month, $employees);

        $needsCore = ! $team->contains(fn ($e) => $e->employee->is_core);
        $needsPd = $isEge && in_array($date->isoWeekday(), (array) config('dialyse.pd_weekdays'), true)
            && ! $team->contains(fn ($e) => $e->employee->can_do_pd);
        $trainees = $team->filter(fn ($e) => $e->employee->role === EmployeeRole::Trainee)->count();
        $traineeAllowed = $locationCode === 'MAIN' && $trainees < (int) config('dialyse.max_trainees_per_shift', 2)
            && $team->contains(fn ($e) => $e->employee->role !== EmployeeRole::Trainee);

        $candidates = array_values(array_filter(
            $this->rank($date, $code, $isEge, $location, $employees, $around, $weekShifts, $balances, $needsCore, $needsPd),
            fn ($c) => $c['role'] !== EmployeeRole::Trainee->value || $traineeAllowed,
        ));

        return [
            'shift' => [
                'date' => $date->toDateString(),
                'group' => $group->value,
                'location' => $locationCode,
                'have' => $team->count(),
                'needs_core' => $needsCore,
                'needs_pd' => $needsPd,
            ],
            'candidates' => array_slice($candidates, 0, 10),
        ];
    }

    /** @return Collection<int, RosterEntry> people in this shift (date, group, location) */
    public function team(CarbonImmutable $date, ShiftGroup $group, Location $location): Collection
    {
        $mainId = Location::where('code', 'MAIN')->value('id');

        return RosterEntry::with(['shiftCode', 'employee'])->whereDate('date', $date->toDateString())->get()
            ->filter(fn ($e) => $e->shiftCode->group === $group && ($e->location_id ?? $e->shiftCode->location_id ?? $mainId) === $location->id)
            ->values();
    }

    /**
     * Code for someone joining a shift: in the EGE its own code (VEG / SEG); in the main unit the room
     * that is furthest below its target (Saal 1: 2, Saal 2: 1, Saal 3: 2) – a trainee goes to Saal 1 or 3
     * without a trainee yet.
     *
     * @param  Collection<int, RosterEntry>  $team
     */
    public function codeForOpenPlace(Collection $team, ShiftGroup $group, Location $location, bool $trainee): ShiftCode
    {
        if ($location->code !== 'MAIN') {
            return ShiftCode::where('group', $group->value)->where('location_id', $location->id)->where('active', true)->orderBy('sort')->firstOrFail();
        }
        $rooms = ShiftCode::where('group', $group->value)->whereNull('location_id')->where('active', true)->orderBy('sort')->get()->values();
        $targets = [2, 1, 2];
        $count = fn (ShiftCode $c) => $team->where('shift_code_id', $c->id)->count();
        $hasTrainee = fn (ShiftCode $c) => $team->contains(fn ($e) => $e->shift_code_id === $c->id && $e->employee->role === EmployeeRole::Trainee);

        if ($trainee) {
            foreach ([0, $rooms->count() - 1] as $index) {
                if (isset($rooms[$index]) && ! $hasTrainee($rooms[$index])) {
                    return $rooms[$index];
                }
            }
        }

        $index = $rooms->keys()->sortBy(fn (int $i) => [$count($rooms[$i]) / ($targets[$i] ?? 2), $i])->first();

        return $rooms[$index];
    }

    /**
     * Shared hard rules and ranking for "Ersatz finden" and "Einspringer finden".
     *
     * @return list<array<string, mixed>>
     */
    private function rank(CarbonImmutable $date, ShiftCode $code, bool $isEge, ?Location $location, Collection $employees, Collection $around,
        Collection $weekShifts, array $balances, bool $needsCore, bool $needsPd): array
    {
        $candidates = [];
        foreach ($employees as $employee) {
            $cells = $around->get($employee->id, collect())->keyBy(fn ($e) => $e->date->toDateString());
            $today = $cells->get($date->toDateString());

            if ($today && ($today->locked || ! in_array($today->shiftCode->group, [ShiftGroup::Off], true))) {
                continue; // working, absent, training or fixed by a request
            }
            if ($isEge && (! $employee->can_work_ege || $employee->role === EmployeeRole::Trainee)) {
                continue;
            }
            if ($isEge && $needsPd && ! $employee->can_do_pd) {
                continue; // peritoneal dialysis day: the shift would have no PD nurse
            }
            if (! $isEge && $employee->ege_only) {
                continue; // only ever works in the EGE
            }
            $isSlk = $location?->code === 'SLK';
            if ($isSlk ? ! $employee->canWorkSlk() : $employee->slk_only) {
                continue; // SLK: only people marked for SLK; the SLK regulars only work there
            }
            if ($employee->isFreeWeekday($date->isoWeekday())) {
                continue; // fixed day off every week
            }
            $before = $cells->get($date->subDay()->toDateString());
            $after = $cells->get($date->addDay()->toDateString());
            if (($before && ! Rules::restOk($before->shiftCode, $code)) || ($after && ! Rules::restOk($code, $after->shiftCode))) {
                continue;
            }

            $week = (int) ($weekShifts[$employee->id] ?? 0);
            $cap = Rules::weeklyCap($employee->employment_pct);
            $balance = $balances[$employee->id]['balance_new'];
            $hasFa = $today?->shiftCode->code === 'FA';

            $score = -$balance                       // fewer hours → higher
                + ($week < $cap ? 10 : -25)          // room in the week
                + ($needsCore && $employee->is_core ? 30 : 0)
                - ($hasFa ? 15 : 0);

            $candidates[] = [
                'employee_id' => $employee->id,
                'name' => "{$employee->first_name} {$employee->last_name}",
                'role' => $employee->role->value,
                'is_core' => $employee->is_core,
                'balance' => $balance,
                'week' => $week,
                'week_cap' => $cap,
                'today' => $today?->shiftCode->code,
                'warnings' => array_values(array_filter([
                    $week >= $cap ? 'week_full' : null,
                    $hasFa ? 'fa_day' : null,
                ])),
                'score' => round($score, 2),
            ];
        }

        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);

        return $candidates;
    }
}
