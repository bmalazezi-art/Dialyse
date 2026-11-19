<?php

namespace Database\Seeders;

use App\Enums\EmployeeRole;
use App\Enums\RosterStatus;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffingRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Demo rosters so the grid has something to show: November 2026 (published) and December 2026 (draft).
 * This is a simple greedy filler for demo data only – the real planner comes in M6.
 */
class DemoRosterSeeder extends Seeder
{
    /** @var Collection<string, ShiftCode> */
    private Collection $codes;

    public function run(): void
    {
        $this->codes = ShiftCode::all()->keyBy('code');
        $admin = User::where('role', 'admin')->first();

        $november = $this->seedMonth(2026, 11, [
            'Keller' => ['U' => [16, 17, 18, 19, 20]],
            'Yılmaz' => ['K' => [10, 11]],
            'Wagner' => ['FB' => [25]],
            'Becker' => ['U' => [2, 3, 4]],
        ]);
        $november->update(['status' => RosterStatus::Published, 'published_at' => '2026-10-28 14:00:00', 'published_by' => $admin?->id]);
        $this->addNovemberChanges($november);

        $this->seedMonth(2026, 12, [
            'Hoffmann' => ['U' => [21, 22, 23, 24]],
            'Koch' => ['U' => [28, 29, 30, 31]],
        ]);
    }

    /** @param array<string, array<string, int[]>> $fixed last name => code => days */
    private function seedMonth(int $year, int $month, array $fixed): Roster
    {
        $roster = Roster::updateOrCreate(['year' => $year, 'month' => $month], ['status' => RosterStatus::Draft]);
        $roster->entries()->delete();

        $employees = Employee::active()->orderBy('sort')->get();
        $locations = Location::all()->keyBy('id');
        $rules = StaffingRule::all();
        $start = CarbonImmutable::create($year, $month, 1);

        /** @var array<int, array<int, array{0: string, 1: ?int}>> $plan employee_id => day => [code, location_id] */
        $plan = [];
        foreach ($employees as $employee) {
            foreach ($fixed[$employee->last_name] ?? [] as $code => $days) {
                foreach ($days as $day) {
                    $plan[$employee->id][$day] = [$code, null];
                }
            }
            // Trainees: vocational school every Tuesday
            if ($employee->role === EmployeeRole::Trainee) {
                for ($d = $start; $d->month === $month; $d = $d->addDay()) {
                    if ($d->isTuesday()) {
                        $plan[$employee->id][$d->day] = ['B', null];
                    }
                }
            }
        }

        $worked = array_fill_keys($employees->pluck('id')->all(), 0);
        $weekCount = [];

        for ($date = $start; $date->month === $month; $date = $date->addDay()) {
            $day = $date->day;
            $week = $date->isoWeek();
            // EGE first: fewer people may work there.
            $slots = $rules->where('weekday', $date->isoWeekday())
                ->sortBy(fn ($r) => $locations[$r->location_id]->code === 'EGE' ? 0 : 1);

            foreach ($slots as $rule) {
                $group = $rule->shift_group->value;
                $isEge = $locations[$rule->location_id]->code === 'EGE';

                for ($slot = 0; $slot < $rule->required; $slot++) {
                    $hasCore = $employees->contains(fn ($e) => $e->is_core
                        && ($plan[$e->id][$day][0] ?? null) !== null
                        && $this->groupOf($plan[$e->id][$day][0]) === $group);

                    $candidate = $employees
                        ->filter(function (Employee $e) use ($plan, $day, $week, $weekCount, $group, $isEge) {
                            if (isset($plan[$e->id][$day])) {
                                return false;
                            }
                            if ($isEge && (! $e->can_work_ege || $e->role === EmployeeRole::Trainee)) {
                                return false;
                            }
                            if (($weekCount[$e->id][$week] ?? 0) >= max(1, (int) round($e->employment_pct * 5 / 100))) {
                                return false;
                            }
                            // 11 h rest: no early shift right after a late shift
                            $yesterday = $plan[$e->id][$day - 1][0] ?? null;

                            return ! ($group === 'early' && $yesterday && $this->groupOf($yesterday) === 'late');
                        })
                        ->sortBy([
                            fn ($a, $b) => (! $hasCore && $b->is_core) <=> (! $hasCore && $a->is_core),
                            fn ($a, $b) => ($worked[$a->id] / $a->employment_pct) <=> ($worked[$b->id] / $b->employment_pct),
                            fn ($a, $b) => (($a->id + $day) % 7) <=> (($b->id + $day) % 7),
                        ])
                        ->first();

                    if (! $candidate) {
                        continue; // stays understaffed – shows amber in the grid
                    }

                    $prefix = $group === 'early' ? 'V' : 'S';
                    // main unit is stored as null (default location)
                    $plan[$candidate->id][$day] = [$prefix.(($slot % 3) + 1), $isEge ? $rule->location_id : null];
                    $worked[$candidate->id]++;
                    $weekCount[$candidate->id][$week] = ($weekCount[$candidate->id][$week] ?? 0) + 1;
                }
            }
        }

        $rows = [];
        $now = now();
        foreach ($employees as $employee) {
            for ($date = $start; $date->month === $month; $date = $date->addDay()) {
                [$code, $locationId] = $plan[$employee->id][$date->day] ?? ['F', null];
                $rows[] = [
                    'roster_id' => $roster->id,
                    'employee_id' => $employee->id,
                    'date' => $date->toDateString(),
                    'shift_code_id' => $this->codes[$code]->id,
                    'location_id' => $locationId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        RosterEntry::insert($rows);

        return $roster;
    }

    private function groupOf(string $code): string
    {
        return $this->codes[$code]->group->value;
    }

    /** A few post-publication changes to show the red markers and tooltips. */
    private function addNovemberChanges(Roster $roster): void
    {
        $entry = fn (string $lastName, int $day) => RosterEntry::where('roster_id', $roster->id)
            ->whereDate('date', sprintf('2026-11-%02d', $day))
            ->whereHas('employee', fn ($q) => $q->where('last_name', $lastName))->first();

        $koch = Employee::where('last_name', 'Koch')->first();

        $entry('Koch', 12)?->update(['extra_hours' => 1.25, 'extra_reason' => 'Overtime – late patient', 'changed_after_publish' => true]);
        $entry('Hoffmann', 20)?->update(['note' => 'Doctor appointment 13:00', 'changed_after_publish' => true]);
        $entry('Schneider', 6)?->update(['extra_hours' => -2, 'extra_reason' => 'Left early']);

        if ($swap = $entry('Keller', 5)) {
            $swap->update(['shift_code_id' => $this->codes['S1']->id, 'location_id' => null, 'swapped_with_employee_id' => $koch->id, 'changed_after_publish' => true, 'note' => 'V2 → S1']);
        }
        if ($sick = $entry('Hartmann', 24)) {
            $sick->update(['shift_code_id' => $this->codes['K']->id, 'location_id' => null, 'changed_after_publish' => true, 'updated_by' => null]);
        }
    }
}
