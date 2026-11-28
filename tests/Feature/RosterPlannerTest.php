<?php

namespace Tests\Feature;

use App\Enums\RosterStatus;
use App\Enums\ShiftGroup;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffingRule;
use App\Models\User;
use App\Services\Planner\RosterChecker;
use App\Services\Planner\RosterPlanner;
use App\Services\Planner\Rules;
use App\Services\Roster\BalanceCalculator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RosterPlannerTest extends TestCase
{
    use RefreshDatabase;

    private Roster $roster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['dialyse.planner_attempts' => 5]); // keep tests fast
        $this->roster = Roster::create(['year' => 2026, 'month' => 12]);
    }

    private function code(string $code): int
    {
        return ShiftCode::where('code', $code)->value('id');
    }

    private function fix(string $lastName, string $date, string $code, bool $locked = false): void
    {
        RosterEntry::create([
            'roster_id' => $this->roster->id,
            'employee_id' => Employee::where('last_name', $lastName)->value('id'),
            'date' => $date,
            'shift_code_id' => $this->code($code),
            'locked' => $locked,
        ]);
    }

    private function shifts()
    {
        return RosterEntry::with(['shiftCode', 'employee'])->where('roster_id', $this->roster->id)->get()
            ->filter(fn ($e) => in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true));
    }

    public function test_generated_roster_meets_all_hard_rules(): void
    {
        $result = app(RosterPlanner::class)->generate($this->roster);

        $this->assertSame([], $result['problems'], json_encode($result['problems']));
        // 12 employees × 31 days, every cell filled (F where off)
        $this->assertSame(372, RosterEntry::where('roster_id', $this->roster->id)->count());
        $this->assertSame([], app(RosterChecker::class)->check($this->roster));

        $shifts = $this->shifts();
        $ege = Location::where('code', 'EGE')->value('id');

        // nobody works on Sundays (closed)
        $this->assertFalse($shifts->contains(fn ($e) => $e->date->isSunday()));
        // EGE only for qualified, never trainees
        $this->assertTrue($shifts->where('location_id', $ege)->every(fn ($e) => $e->employee->can_work_ege));
        // EGE on Tuesday: early only
        $this->assertFalse($shifts->contains(fn ($e) => $e->location_id === $ege && $e->date->isTuesday() && $e->shiftCode->group === ShiftGroup::Late));
    }

    public function test_ege_only_person_is_never_planned_in_the_main_unit(): void
    {
        $person = Employee::where('can_work_ege', true)->where('is_core', false)->where('role', 'nurse')->first();
        $person->update(['ege_only' => true]);

        $result = app(RosterPlanner::class)->generate($this->roster);

        $theirs = $this->shifts()->where('employee_id', $person->id);
        $this->assertNotEmpty($theirs);
        $this->assertTrue($theirs->every(fn ($e) => ($e->location_id ?? $e->shiftCode->location_id) === Location::where('code', 'EGE')->value('id')));
        $this->assertSame([], collect($result['problems'])->where('type', 'ege_only')->values()->all());

        // a manual main-unit shift is reported by the checker
        RosterEntry::where(['roster_id' => $this->roster->id, 'employee_id' => $person->id, 'date' => '2026-12-06'])
            ->update(['shift_code_id' => $this->code('V1'), 'location_id' => null]);
        $this->assertContains('ege_only', array_column(app(RosterChecker::class)->check($this->roster), 'type'));
    }

    public function test_peritoneal_dialysis_days_get_one_pd_nurse_per_ege_shift(): void
    {
        $ege = Location::where('code', 'EGE')->value('id');
        // only three people keep the PD qualification
        $pd = Employee::where('can_work_ege', true)->where('role', 'nurse')->orderBy('sort')->take(3)->pluck('id');
        Employee::whereNotIn('id', $pd)->update(['can_do_pd' => false]);

        app(RosterPlanner::class)->generate($this->roster);

        $teams = $this->shifts()->filter(fn ($e) => $e->location_id === $ege && in_array($e->date->isoWeekday(), [2, 4, 6], true))
            ->groupBy(fn ($e) => $e->date->toDateString().'|'.$e->shiftCode->group->value);
        $this->assertNotEmpty($teams);
        foreach ($teams as $key => $team) {
            // at least one PD nurse – one is enough, so non-PD EGE nurses work there too
            $this->assertTrue($team->contains(fn ($e) => $e->employee->can_do_pd), "PD nurse in $key");
        }
        $this->assertTrue($teams->flatten()->contains(fn ($e) => ! $e->employee->can_do_pd), 'non-PD EGE nurses also work on PD days');
        $this->assertNotContains('no_pd', array_column(app(RosterChecker::class)->check($this->roster), 'type'));

        // taking the PD nurse out of a PD shift is reported
        $team = $teams->first();
        foreach ($team->filter(fn ($e) => $e->employee->can_do_pd) as $e) {
            RosterEntry::whereKey($e->id)->update(['shift_code_id' => $this->code('F'), 'location_id' => null]);
        }
        $this->assertContains('no_pd', array_column(app(RosterChecker::class)->check($this->roster), 'type'));
    }

    public function test_balance_explains_target_as_working_days_times_daily_hours(): void
    {
        $employee = Employee::where('employment_pct', 100)->first();
        $balance = (new BalanceCalculator)->forMonth(2026, 12, collect([$employee]))[$employee->id];

        // December 2026: 23 weekdays minus Christmas Day (Fri) = 22 working days; SOLL is the fixed 168 h
        $this->assertSame(22, $balance['target_days']);
        $this->assertEquals(8.0, $balance['daily_hours']);
        $this->assertEquals(168.0, $balance['target']);
    }

    public function test_everyone_keeps_two_saturdays_free(): void
    {
        config(['dialyse.saturdays_off_per_month' => 2, 'dialyse.main_staffing' => 1]);
        StaffingRule::where('location_id', Location::where('code', 'MAIN')->value('id'))->update(['required' => 1]);
        app(RosterPlanner::class)->generate($this->roster);

        // December 2026 has 4 Saturdays → at most 2 worked
        $perPerson = $this->shifts()->filter(fn ($e) => $e->date->isSaturday())->countBy('employee_id');
        $this->assertLessThanOrEqual(2, $perPerson->max());

        $someone = $perPerson->keys()->first();
        foreach (['2026-12-05', '2026-12-12', '2026-12-19'] as $date) {
            RosterEntry::updateOrCreate(['roster_id' => $this->roster->id, 'employee_id' => $someone, 'date' => $date], ['shift_code_id' => $this->code('V1'), 'location_id' => null]);
        }
        $this->assertContains('saturdays', array_column(app(RosterChecker::class)->check($this->roster), 'type'));
    }

    public function test_wished_shifts_keep_the_shift_but_rooms_follow_the_pattern(): void
    {
        // three locked "early" wishes on the same day all in room 1
        $people = Employee::where('role', 'nurse')->orderBy('sort')->skip(3)->take(3)->get();
        foreach ($people as $p) {
            $this->fix($p->last_name, '2026-12-09', 'V1', locked: true);
        }

        app(RosterPlanner::class)->generate($this->roster);

        $early = $this->shifts()->filter(fn ($e) => $e->date->toDateString() === '2026-12-09' && $e->shiftCode->group === ShiftGroup::Early && ! $e->location_id);
        $this->assertTrue($people->every(fn ($p) => $early->contains('employee_id', $p->id)));
        // test unit: 2 per early shift → room 1: 2, room 2: 1 is impossible here, but never 3 in room 1
        $this->assertLessThanOrEqual(2, $early->filter(fn ($e) => $e->shiftCode->code === 'V1')->count());
    }

    public function test_core_staff_in_every_shift_and_rest_rule(): void
    {
        config(['dialyse.min_rest_hours' => 11]); // rest rule on (off by default)
        app(RosterPlanner::class)->generate($this->roster);

        foreach ($this->shifts()->groupBy(fn ($e) => $e->date->toDateString().'|'.$e->shiftCode->group->value) as $key => $group) {
            $this->assertTrue($group->contains(fn ($e) => $e->employee->is_core), "No core staff on $key");
        }

        $late = ShiftCode::where('code', 'S1')->first();
        $early = ShiftCode::where('code', 'V1')->first();
        $this->assertFalse(Rules::restOk($late, $early)); // 19:20 → 06:00 = 10 h 40 min

        foreach ($this->shifts()->groupBy('employee_id') as $entries) {
            $byDate = $entries->keyBy(fn ($e) => $e->date->toDateString());
            foreach ($entries as $e) {
                $next = $byDate->get($e->date->addDay()->toDateString());
                $this->assertFalse($e->shiftCode->group === ShiftGroup::Late && $next?->shiftCode->group === ShiftGroup::Early,
                    "Early after late for {$e->employee->last_name} on {$next?->date}");
            }
        }
    }

    public function test_without_top_up_every_main_shift_has_exactly_the_minimum(): void
    {
        app(RosterPlanner::class)->generate($this->roster);

        $main = Location::where('code', 'MAIN')->value('id');
        $teams = $this->shifts()->filter(fn ($e) => ($e->location_id ?? $e->shiftCode->location_id ?? $main) === $main)
            ->groupBy(fn ($e) => $e->date->toDateString().'|'.$e->shiftCode->group->value);
        $this->assertNotEmpty($teams);
        $this->assertTrue($teams->every(fn ($team) => $team->count() === config('dialyse.main_staffing')));
    }

    public function test_part_timers_work_evenly_and_reach_their_target(): void
    {
        config(['dialyse.planner_top_up' => true]); // fill everyone up to their target hours
        app(RosterPlanner::class)->generate($this->roster);

        $employees = Employee::orderBy('sort')->get();
        $balances = (new BalanceCalculator)->forMonth(2026, 12, $employees);

        foreach ($employees as $employee) {
            $weeks = $this->shifts()->where('employee_id', $employee->id)->groupBy(fn ($e) => $e->date->startOfWeek()->toDateString())->map->count();
            $this->assertLessThanOrEqual(Rules::weeklyCap($employee->employment_pct), $weeks->max(), "{$employee->last_name} weekly cap");

            // within one shift (8 h) of the monthly target
            $this->assertEqualsWithDelta($balances[$employee->id]['target'], $balances[$employee->id]['actual'], 8.0, "{$employee->last_name} hours");
        }

        // 50 % (Julia): no empty full week and no 5-day week
        $julia = Employee::where('last_name', 'Schneider')->first();
        $fullWeeks = $this->shifts()->where('employee_id', $julia->id)
            ->filter(fn ($e) => $e->date->between('2026-12-07', '2026-12-27'))
            ->groupBy(fn ($e) => $e->date->startOfWeek()->toDateString())->map->count();
        $this->assertCount(3, $fullWeeks);
        $this->assertTrue($fullWeeks->every(fn ($n) => $n >= 2 && $n <= 3));
    }

    public function test_fixed_cells_are_kept(): void
    {
        $this->fix('Keller', '2026-12-21', 'U');
        $this->fix('Yılmaz', '2026-12-09', 'K');
        $this->fix('Koch', '2026-12-10', 'S2', locked: true);         // approved wish to work
        $this->fix('Wagner', '2026-12-15', 'V1');                     // plain manual cell → re-planned
        $this->fix('Hartmann', '2026-12-08', 'Sch');

        $result = app(RosterPlanner::class)->generate($this->roster);
        $this->assertSame(4, $result['kept']);

        $cell = fn ($last, $date) => RosterEntry::where(['roster_id' => $this->roster->id, 'date' => $date])
            ->whereHas('employee', fn ($q) => $q->where('last_name', $last))->first();

        $this->assertSame('U', $cell('Keller', '2026-12-21')->shiftCode->code);
        $this->assertSame('K', $cell('Yılmaz', '2026-12-09')->shiftCode->code);
        // the wished late shift stays (the room follows the 2 + 1 + 2 pattern)
        $this->assertSame('late', $cell('Koch', '2026-12-10')->shiftCode->group->value);
        $this->assertTrue($cell('Koch', '2026-12-10')->locked);
        $this->assertSame('Sch', $cell('Hartmann', '2026-12-08')->shiftCode->code);
        // rest rule around the fixed late shift: Koch not early on 11 Dec
        $this->assertNotSame(ShiftGroup::Early, $cell('Koch', '2026-12-11')->shiftCode->group);
    }

    public function test_fill_empty_mode_keeps_every_existing_cell(): void
    {
        $this->fix('Wagner', '2026-12-15', 'V3');
        $result = app(RosterPlanner::class)->generate($this->roster, RosterPlanner::MODE_FILL_EMPTY);

        $this->assertSame(1, $result['kept']);
        $this->assertSame('V3', RosterEntry::where(['roster_id' => $this->roster->id, 'date' => '2026-12-15'])
            ->whereHas('employee', fn ($q) => $q->where('last_name', 'Wagner'))->first()->shiftCode->code);
    }

    public function test_checker_reports_manual_rule_breaks(): void
    {
        config(['dialyse.min_rest_hours' => 11]); // rest rule on (off by default)
        $roster = Roster::create(['year' => 2027, 'month' => 2]);
        $lukas = Employee::where('last_name', 'Hartmann')->first(); // trainee, not core, no EGE
        $ege = Location::where('code', 'EGE')->value('id');
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => $lukas->id, 'date' => '2027-02-01', 'shift_code_id' => $this->code('S1'), 'location_id' => $ege]);
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => $lukas->id, 'date' => '2027-02-02', 'shift_code_id' => $this->code('V1')]);

        $types = collect(app(RosterChecker::class)->check($roster))->pluck('type')->unique()->values()->all();

        $this->assertContains('understaffed', $types);
        $this->assertContains('no_core', $types);
        $this->assertContains('rest', $types);
        $this->assertContains('not_ege', $types);
    }

    public function test_generate_endpoint(): void
    {
        $admin = User::where('email', 'admin@dialyse.test')->first();

        $this->actingAs($admin)->post("/roster/{$this->roster->id}/generate", ['mode' => 'replace'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertTrue(AuditLog::where('action', 'Roster.generated')->exists());

        $this->actingAs($admin)->get('/roster?month=2026-12')->assertInertia(fn (Assert $page) => $page->where('problems', []));

        $this->actingAs($admin)->post("/roster/{$this->roster->id}/generate", ['mode' => 'nonsense'])->assertSessionHasErrors('mode');

        $this->roster->update(['status' => RosterStatus::Published]);
        $this->actingAs($admin)->post("/roster/{$this->roster->id}/generate", ['mode' => 'replace'])->assertSessionHasErrors('generate');

        $doctor = User::where('email', 'doctor@dialyse.test')->first();
        $this->actingAs($doctor)->post("/roster/{$this->roster->id}/generate", ['mode' => 'replace'])->assertForbidden();
    }
}
