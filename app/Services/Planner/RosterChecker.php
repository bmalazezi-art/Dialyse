<?php

namespace App\Services\Planner;

use App\Enums\EmployeeRole;
use App\Enums\ShiftGroup;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\StaffingRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Checks a roster against the planning rules. Used after generating and on every roster page load,
 * so manual edits are checked too.
 *
 * Problem types:
 *  understaffed  – fewer people than required for a location/shift on a day
 *  no_core       – an early or late shift on a day without any core staff member
 *  rest          – less than 11 h between two shifts (late → early next day)
 *  not_ege       – someone in EGE who is not set up for it
 *  ege_only      – someone marked "always EGE" planned in the main unit
 *  saturdays     – someone works more Saturdays than allowed (2 per month stay free)
 *  not_slk       – someone in SLK who is not marked for SLK
 *  slk_only      – an SLK regular ("Immer in SLK") planned outside SLK
 *  no_pd         – an EGE shift on a peritoneal dialysis day (Tue / Thu / Sat) without any PD-qualified nurse
 *  week_overload – more shifts in a week than the employment % allows
 *  only_trainees – a location/shift staffed only by trainees (no qualified nurse)
 *  too_many_trainees – more trainees in one shift than allowed (config dialyse.max_trainees_per_shift, 2)
 *  trainees_same_room – two or more trainees in the same room (Saal)
 *  trainee_alone – a trainee in a room without a qualified nurse
 *  fixed_day_off – someone works on their fixed day off (employee setting "feste freie Tage")
 *  no_lead       – an early or late shift without a Schichtleitung on a floor (OG = main unit, EG = EGE)
 *  multiple_leads – more than one Schichtleitung in the same shift on the same floor
 */
class RosterChecker
{
    /** @return list<array<string, mixed>> */
    public function check(Roster $roster): array
    {
        $start = CarbonImmutable::create($roster->year, $roster->month, 1);
        $end = $start->endOfMonth();
        $locations = Location::all()->keyBy('id');
        $mainId = $locations->firstWhere('code', 'MAIN')?->id;
        $rules = StaffingRule::all();

        $entries = RosterEntry::with(['shiftCode', 'employee'])->where('roster_id', $roster->id)->get();
        $working = $entries->filter(fn ($e) => in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true));
        $byDate = $working->groupBy(fn ($e) => $e->date->toDateString());

        $problems = [];
        $plasma = \App\Models\DayFlag::plasmapheresisDays($start, $end);
        $slkId = $locations->firstWhere('code', 'SLK')?->id;

        for ($d = $start; $d <= $end; $d = $d->addDay()) {
            $date = $d->toDateString();
            $day = $byDate->get($date, collect());

            foreach ($rules->where('weekday', $d->isoWeekday()) as $rule) {
                $have = $day->filter(fn ($e) => $e->shiftCode->group === $rule->shift_group && ($e->location_id ?? $mainId) === $rule->location_id)->count();
                // Plasmapherese day: SLK needs a 3rd person
                $required = $rule->location_id === $slkId && $rule->required > 0 && isset($plasma[$date])
                    ? max($rule->required, \App\Models\DayFlag::plasmapheresisStaff()) : $rule->required;
                if ($have < $required) {
                    $problems[] = ['type' => 'understaffed', 'date' => $date, 'location' => $locations[$rule->location_id]->code,
                        'group' => $rule->shift_group->value, 'have' => $have, 'need' => $required];
                }
            }

            foreach ($day->groupBy(fn ($e) => ($e->location_id ?? $mainId).'|'.$e->shiftCode->group->value) as $key => $team) {
                if ($team->every(fn ($e) => $e->employee->role === EmployeeRole::Trainee)) {
                    [$locationId, $groupValue] = explode('|', $key);
                    $problems[] = ['type' => 'only_trainees', 'date' => $date, 'location' => $locations[(int) $locationId]->code, 'group' => $groupValue];
                }
            }

            foreach ($day as $entry) {
                if ($entry->employee->isFreeWeekday($d->isoWeekday())) {
                    $problems[] = ['type' => 'fixed_day_off', 'date' => $date,
                        'employee' => $entry->employee->first_name.' '.$entry->employee->last_name];
                }
            }

            // trainees: max. per shift, and in the main unit one per room next to a qualified nurse
            $maxTrainees = (int) config('dialyse.max_trainees_per_shift', 2);
            foreach ($day->groupBy(fn ($e) => ($e->location_id ?? $mainId).'|'.$e->shiftCode->group->value) as $key => $team) {
                [$locationId, $groupValue] = explode('|', $key);
                $count = $team->filter(fn ($e) => $e->employee->role === EmployeeRole::Trainee)->count();
                if ($count > $maxTrainees) {
                    $problems[] = ['type' => 'too_many_trainees', 'date' => $date, 'location' => $locations[(int) $locationId]->code,
                        'group' => $groupValue, 'have' => $count, 'need' => $maxTrainees];
                }
            }
            foreach ($day->filter(fn ($e) => ($e->location_id ?? $mainId) === $mainId)->groupBy('shift_code_id') as $room) {
                $inRoom = $room->filter(fn ($e) => $e->employee->role === EmployeeRole::Trainee)->count();
                if ($inRoom === 0) {
                    continue;
                }
                $label = $room->first()->shiftCode->label;
                if ($inRoom > 1) {
                    $problems[] = ['type' => 'trainees_same_room', 'date' => $date, 'room' => $label, 'have' => $inRoom];
                } elseif ($inRoom === $room->count()) {
                    $problems[] = ['type' => 'trainee_alone', 'date' => $date, 'room' => $label,
                        'employee' => $room->first()->employee->first_name.' '.$room->first()->employee->last_name];
                }
            }

            // peritoneal dialysis days: every EGE shift needs at least one PD-qualified nurse (one is enough)
            if (in_array($d->isoWeekday(), (array) config('dialyse.pd_weekdays'), true)) {
                $egeId = $locations->firstWhere('code', 'EGE')?->id;
                foreach ($day->filter(fn ($e) => ($e->location_id ?? $e->shiftCode->location_id) === $egeId)->groupBy(fn ($e) => $e->shiftCode->group->value) as $groupValue => $team) {
                    if (! $team->contains(fn ($e) => $e->employee->can_do_pd)) {
                        $problems[] = ['type' => 'no_pd', 'date' => $date, 'group' => $groupValue];
                    }
                }
            }

            // Schichtleitung: one per shift and floor
            foreach ($day->groupBy(fn ($e) => ($e->location_id ?? $e->shiftCode->location_id ?? $mainId).'|'.$e->shiftCode->group->value) as $key => $team) {
                [$locationId, $groupValue] = explode('|', $key);
                $leads = $team->where('is_lead', true)->count();
                $location = $locations[(int) $locationId]->code;
                foreach ($team->filter(fn ($e) => $e->is_lead && $e->employee->role === EmployeeRole::Trainee) as $e) {
                    $problems[] = ['type' => 'trainee_lead', 'date' => $date, 'employee' => $e->employee->first_name.' '.$e->employee->last_name];
                }
                if ($leads === 0) {
                    $problems[] = ['type' => 'no_lead', 'date' => $date, 'group' => $groupValue, 'location' => $location];
                } elseif ($leads > 1) {
                    $problems[] = ['type' => 'multiple_leads', 'date' => $date, 'group' => $groupValue, 'location' => $location, 'have' => $leads];
                }
            }

            foreach ([ShiftGroup::Early, ShiftGroup::Late] as $group) {
                $inGroup = $day->filter(fn ($e) => $e->shiftCode->group === $group);
                if ($inGroup->isNotEmpty() && ! $inGroup->contains(fn ($e) => $e->employee->is_core)) {
                    $problems[] = ['type' => 'no_core', 'date' => $date, 'group' => $group->value];
                }
            }
        }

        foreach ($entries->groupBy('employee_id') as $employeeEntries) {
            /** @var Employee $employee */
            $employee = $employeeEntries->first()->employee;
            $byDay = $employeeEntries->keyBy(fn ($e) => $e->date->toDateString());

            foreach ($employeeEntries as $entry) {
                $next = $byDay->get($entry->date->addDay()->toDateString());
                if ($next && ! Rules::restOk($entry->shiftCode, $next->shiftCode)) {
                    $problems[] = ['type' => 'rest', 'date' => $next->date->toDateString(), 'employee' => $this->name($employee),
                        'from' => $entry->shiftCode->code, 'to' => $next->shiftCode->code];
                }
                $locationId = $entry->location_id ?? $entry->shiftCode->location_id;
                $inEge = $locationId && $locationId !== $mainId && $locations[$locationId]->code === 'EGE';
                if ($inEge && ! $employee->can_work_ege && ! $employee->ege_only) {
                    $problems[] = ['type' => 'not_ege', 'date' => $entry->date->toDateString(), 'employee' => $this->name($employee)];
                }
                if (! $inEge && $employee->ege_only && in_array($entry->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true)) {
                    $problems[] = ['type' => 'ege_only', 'date' => $entry->date->toDateString(), 'employee' => $this->name($employee)];
                }
                $inSlk = $slkId && $locationId === $slkId;
                if ($inSlk && ! $employee->canWorkSlk()) {
                    $problems[] = ['type' => 'not_slk', 'date' => $entry->date->toDateString(), 'employee' => $this->name($employee)];
                }
                if (! $inSlk && $employee->slk_only && in_array($entry->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true)) {
                    $problems[] = ['type' => 'slk_only', 'date' => $entry->date->toDateString(), 'employee' => $this->name($employee)];
                }
            }

            $this->weeks($employeeEntries, $employee, $problems);
            $this->saturdays($employeeEntries, $employee, $start, $problems);
        }

        return $problems;
    }

    private function weeks(Collection $entries, Employee $employee, array &$problems): void
    {
        $cap = Rules::weeklyCap($employee->employment_pct);
        $perWeek = $entries
            ->filter(fn ($e) => in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true))
            ->groupBy(fn ($e) => $e->date->startOfWeek()->toDateString());

        foreach ($perWeek as $weekStart => $shifts) {
            if ($shifts->count() > $cap) {
                $problems[] = ['type' => 'week_overload', 'date' => $weekStart, 'employee' => $this->name($employee),
                    'have' => $shifts->count(), 'need' => $cap];
            }
        }
    }

    private function saturdays(Collection $entries, Employee $employee, CarbonImmutable $start, array &$problems): void
    {
        $saturdays = 0;
        for ($d = $start; $d->month === $start->month; $d = $d->addDay()) {
            $saturdays += $d->isSaturday() ? 1 : 0;
        }
        $max = max(0, $saturdays - (int) config('dialyse.saturdays_off_per_month'));
        $worked = $entries->filter(fn ($e) => $e->date->isSaturday() && in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true))->count();
        if ($worked > $max) {
            $problems[] = ['type' => 'saturdays', 'date' => $start->toDateString(), 'employee' => $this->name($employee), 'have' => $worked, 'need' => $max];
        }
    }

    private function name(Employee $employee): string
    {
        return "{$employee->first_name} {$employee->last_name}";
    }
}
