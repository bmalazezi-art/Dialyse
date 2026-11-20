<?php

namespace App\Services\Planner;

use App\Enums\EmployeeRole;
use App\Enums\ShiftGroup;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Services\Roster\BalanceCalculator;
use Carbon\CarbonImmutable;

/**
 * "Ersatz finden": who can take over a shift when someone calls in sick.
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
            if ($isEge && ! $employee->can_do_pd && in_array($date->isoWeekday(), (array) config('dialyse.pd_weekdays'), true)) {
                continue; // peritoneal dialysis day: PD-qualified only
            }
            if (! $isEge && $employee->ege_only) {
                continue; // only ever works in the EGE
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
}
