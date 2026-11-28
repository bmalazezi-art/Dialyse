<?php

namespace Tests\Feature;

use App\Enums\EmployeeRole;
use App\Enums\RosterStatus;
use App\Enums\ShiftGroup;
use App\Models\DayNote;
use App\Models\Employee;
use App\Models\HourPlan;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use App\Services\Planner\RosterChecker;
use App\Services\Planner\RosterPlanner;
use App\Services\Roster\ShiftLeads;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Features added on top of the paper roster: Schichtleitung, Azubi rooms, fixed days off,
 * "Stunden abbauen", deleting a draft month, day notes, sick call, vacation plan and hours statement.
 */
class PlanningExtrasTest extends TestCase
{
    use RefreshDatabase;

    private Roster $roster;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['dialyse.planner_attempts' => 3]); // keep tests fast
        $this->roster = Roster::create(['year' => 2026, 'month' => 12]);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
    }

    private function shifts()
    {
        return RosterEntry::with(['shiftCode', 'employee'])->where('roster_id', $this->roster->id)->get()
            ->filter(fn ($e) => in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true));
    }

    public function test_every_shift_gets_one_lead_per_floor(): void
    {
        app(RosterPlanner::class)->generate($this->roster);

        $teams = $this->shifts()->groupBy(fn ($e) => ShiftLeads::key($e));
        $this->assertNotEmpty($teams);
        foreach ($teams as $key => $team) {
            $this->assertSame(1, $team->where('is_lead', true)->count(), "exactly one lead in $key");
            $this->assertNotSame(EmployeeRole::Trainee, $team->firstWhere('is_lead', true)->employee->role);
        }
    }

    public function test_manual_lead_is_kept_and_sick_lead_is_replaced(): void
    {
        app(RosterPlanner::class)->generate($this->roster);
        // a shift (upstairs) with someone who is not the lead yet
        $pick = $this->shifts()->first(fn ($e) => str_ends_with(ShiftLeads::key($e), '|MAIN') && ! $e->is_lead && $e->employee->role !== EmployeeRole::Trainee);
        $key = ShiftLeads::key($pick);
        $date = $pick->date->toDateString();
        $leadsOf = fn () => $this->shifts()->filter(fn ($e) => ShiftLeads::key($e) === $key && $e->is_lead);

        $this->actingAs($this->admin)->post(route('roster.lead', $this->roster), ['employee_id' => $pick->employee_id, 'date' => $date, 'lead' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame([$pick->employee_id], $leadsOf()->pluck('employee_id')->values()->all());
        $this->assertTrue($leadsOf()->first()->lead_manual);

        // the manual pick survives re-planning when the cell stays the same (locked)
        RosterEntry::whereKey($pick->id)->update(['locked' => true]);
        app(RosterPlanner::class)->generate($this->roster);
        $this->assertSame([$pick->employee_id], $leadsOf()->pluck('employee_id')->values()->all());

        // the lead calls in sick → another examined nurse in that shift becomes lead
        $team = $this->shifts()->groupBy(fn ($e) => ShiftLeads::key($e))
            ->first(fn ($t) => $t->filter(fn ($e) => $e->employee->role !== EmployeeRole::Trainee)->count() >= 2);
        $sick = $team->firstWhere('is_lead', true);
        $sickKey = ShiftLeads::key($sick);
        $this->actingAs($this->admin)->put(route('roster.cell', $this->roster), [
            'employee_id' => $sick->employee_id, 'date' => $sick->date->toDateString(), 'shift_code_id' => ShiftCode::where('code', 'K')->value('id'),
        ])->assertSessionHasNoErrors();
        $leads = $this->shifts()->filter(fn ($e) => ShiftLeads::key($e) === $sickKey && $e->is_lead);
        $this->assertCount(1, $leads);
        $this->assertNotSame($sick->employee_id, $leads->first()->employee_id);
        $this->assertNotSame(EmployeeRole::Trainee, $leads->first()->employee->role);
    }

    public function test_trainees_max_two_per_shift_and_never_in_the_same_room(): void
    {
        app(RosterPlanner::class)->generate($this->roster);

        $types = array_column(app(RosterChecker::class)->check($this->roster), 'type');
        $this->assertNotContains('too_many_trainees', $types);
        $this->assertNotContains('trainees_same_room', $types);
        $this->assertNotContains('trainee_alone', $types);
    }

    public function test_fixed_day_off_is_never_planned(): void
    {
        $employee = Employee::where('role', 'nurse')->where('employment_pct', 100)->first();
        $employee->update(['free_weekdays' => [1]]); // every Monday

        app(RosterPlanner::class)->generate($this->roster);

        $mondays = $this->shifts()->where('employee_id', $employee->id)->filter(fn ($e) => $e->date->isMonday());
        $this->assertCount(0, $mondays);
        $this->assertGreaterThan(0, $this->shifts()->where('employee_id', $employee->id)->count());
    }

    public function test_hour_plan_gives_fewer_shifts(): void
    {
        $employee = Employee::where('role', 'nurse')->where('employment_pct', 100)->where('ege_only', false)->first();
        app(RosterPlanner::class)->generate($this->roster);
        $before = $this->shifts()->where('employee_id', $employee->id)->count();

        $this->actingAs($this->admin)->post(route('roster.hour-plans.store', $this->roster), [
            'employee_ids' => [$employee->id], 'mode' => 'total', 'hours' => 48, 'months' => 2,
        ])->assertSessionHasNoErrors();
        $plan = HourPlan::first();
        $this->assertEquals(24.0, (float) $plan->hours); // 48 h over 2 months
        $this->assertSame(1, HourPlan::covering(2027, 1)->count());
        $this->assertSame(0, HourPlan::covering(2027, 2)->count());

        app(RosterPlanner::class)->generate($this->roster);
        $after = $this->shifts()->where('employee_id', $employee->id)->count();
        $this->assertLessThan($before, $after);
    }

    public function test_only_draft_months_can_be_deleted(): void
    {
        app(RosterPlanner::class)->generate($this->roster);
        $this->actingAs($this->admin)->delete(route('roster.destroy', $this->roster))->assertRedirect();
        $this->assertNull(Roster::find($this->roster->id));
        $this->assertSame(0, RosterEntry::where('roster_id', $this->roster->id)->count());

        $published = Roster::create(['year' => 2027, 'month' => 1, 'status' => RosterStatus::Published]);
        $this->actingAs($this->admin)->delete(route('roster.destroy', $published))->assertStatus(422);
        $this->assertNotNull($published->fresh());
    }

    public function test_day_note_is_saved_shown_and_removed(): void
    {
        $this->actingAs($this->admin)->put(route('day-notes.update'), ['date' => '2026-12-03', 'text' => 'Techniker Saal 2'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/roster?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->where('days.2.note', 'Techniker Saal 2'));

        $this->actingAs($this->admin)->put(route('day-notes.update'), ['date' => '2026-12-03', 'text' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, DayNote::count());
    }

    public function test_vacation_plan_and_hours_statement(): void
    {
        $employee = Employee::first();
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $employee->id, 'date' => '2026-12-07',
            'shift_code_id' => ShiftCode::where('code', 'U')->value('id')]);

        $this->actingAs($this->admin)->get('/vacation?year=2026')->assertInertia(fn (Assert $page) => $page
            ->component('vacation/index')
            ->where('year', 2026)
            ->where('employees', fn ($list) => collect($list)->firstWhere('id', $employee->id)['taken'] === ['2026-12-07']));

        $response = $this->actingAs($this->admin)->get('/statements?month=2026-12&employee_id='.$employee->id);
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_vacation_entered_in_the_vacation_plan_goes_into_the_roster(): void
    {
        $people = Employee::where('role', 'nurse')->take(2)->pluck('id')->all();

        // straight into the roster – also into a month that does not exist yet (draft is created)
        $this->actingAs($this->admin)->post(route('vacation.store'), [
            'employee_ids' => $people, 'start_date' => '2027-03-08', 'end_date' => '2027-03-12', 'approve' => true,
        ])->assertSessionHasNoErrors();

        $march = Roster::where(['year' => 2027, 'month' => 3])->first();
        $this->assertSame(RosterStatus::Draft, $march->status);
        foreach ($people as $id) {
            $codes = RosterEntry::with('shiftCode')->where('employee_id', $id)->whereBetween('date', ['2027-03-05', '2027-03-14'])->orderBy('date')->get()
                ->mapWithKeys(fn ($e) => [$e->date->day => $e->shiftCode->code])->all();
            // Fri before: early, weekend before: free, Mon–Fri: U, weekend after: free
            $this->assertSame([5 => 'V1', 6 => 'F', 7 => 'F', 8 => 'U', 9 => 'U', 10 => 'U', 11 => 'U', 12 => 'U', 13 => 'F', 14 => 'F'], $codes);
        }

        // kept open instead: shown striped, can be removed again
        $this->actingAs($this->admin)->post(route('vacation.store'), [
            'employee_ids' => [$people[0]], 'start_date' => '2027-05-03', 'end_date' => '2027-05-07', 'approve' => false,
        ])->assertSessionHasNoErrors();
        $open = \App\Models\StaffRequest::where('status', 'open')->first();
        $this->actingAs($this->admin)->get('/vacation?year=2027')->assertInertia(fn (Assert $page) => $page
            // Mon 3 – Fri 7 May: 4 vacation days, Thu 6 May 2027 is Ascension Day (holiday)
            ->where('employees', fn ($list) => collect($list)->firstWhere('id', $people[0])['pending'] === ['2027-05-03', '2027-05-04', '2027-05-05', '2027-05-07']));
        $this->actingAs($this->admin)->delete(route('vacation.destroy', $open))->assertRedirect();
        $this->assertNull($open->fresh());
    }

    public function test_undo_goes_back_one_step_at_a_time_and_stops_at_generation(): void
    {
        app(RosterPlanner::class)->generate($this->roster);
        \App\Models\AuditLog::create(['action' => 'Roster.generated', 'auditable_type' => $this->roster->getMorphClass(), 'auditable_id' => $this->roster->id]);
        $a = $this->shifts()->first(fn ($e) => $e->date->toDateString() === '2026-12-02');
        $b = RosterEntry::with('shiftCode')->where('roster_id', $this->roster->id)->whereDate('date', '2026-12-02')
            ->where('employee_id', '!=', $a->employee_id)->get()->first(fn ($e) => $e->shift_code_id !== $a->shift_code_id);
        $codeOf = fn ($id) => RosterEntry::with('shiftCode')->where(['employee_id' => $id])->whereDate('date', '2026-12-02')->first()?->shiftCode->code;
        [$aBefore, $bBefore] = [$codeOf($a->employee_id), $codeOf($b->employee_id)];

        // step 1: a single cell
        $this->actingAs($this->admin)->put(route('roster.cell', $this->roster), [
            'employee_id' => $a->employee_id, 'date' => '2026-12-02', 'shift_code_id' => ShiftCode::where('code', 'K')->value('id'),
        ])->assertSessionHasNoErrors();
        app()->forgetInstance('audit.batch'); // next request
        // step 2: a swap (two cells, one step)
        $this->actingAs($this->admin)->post(route('roster.swap', $this->roster), [
            'employee_id' => $b->employee_id, 'swap_with_employee_id' => $a->employee_id, 'date' => '2026-12-02',
        ])->assertSessionHasNoErrors();
        app()->forgetInstance('audit.batch');

        $this->actingAs($this->admin)->get('/roster?month=2026-12')->assertInertia(fn (Assert $page) => $page->where('undo.count', 2));

        // undo the swap → K back at a, b back to its shift
        $this->actingAs($this->admin)->post(route('roster.undo', $this->roster))->assertSessionHasNoErrors();
        app()->forgetInstance('audit.batch');
        $this->assertSame('K', $codeOf($a->employee_id));
        $this->assertSame($bBefore, $codeOf($b->employee_id));

        // undo the sick call → everything as generated
        $this->actingAs($this->admin)->post(route('roster.undo', $this->roster))->assertSessionHasNoErrors();
        app()->forgetInstance('audit.batch');
        $this->assertSame($aBefore, $codeOf($a->employee_id));

        // nothing before the generation is undone
        $this->actingAs($this->admin)->get('/roster?month=2026-12')->assertInertia(fn (Assert $page) => $page->where('undo', null));
        // every shift still has its Schichtleitung
        $this->assertNotContains('no_lead', array_column(app(RosterChecker::class)->check($this->roster), 'type'));
    }

    public function test_statistics_page_counts_shifts_holidays_and_sick_days(): void
    {
        app(RosterPlanner::class)->generate($this->roster);
        $someone = $this->shifts()->first()->employee;
        RosterEntry::where(['employee_id' => $someone->id])->whereDate('date', '2026-12-25')->delete();
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $someone->id, 'date' => '2026-12-25', 'shift_code_id' => ShiftCode::where('code', 'V1')->value('id')]);
        RosterEntry::where(['employee_id' => $someone->id])->whereDate('date', '2026-12-28')->delete();
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $someone->id, 'date' => '2026-12-28', 'shift_code_id' => ShiftCode::where('code', 'K')->value('id')]);

        $this->actingAs($this->admin)->get('/statistics?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->component('statistics/index')
            ->where('rows', function ($rows) use ($someone) {
                $row = collect($rows)->firstWhere('id', $someone->id);

                return $row['sick'] === 1 && $row['holidays_12m'] >= 1 && $row['sundays_holidays'] >= 1 && $row['shifts'] > 0;
            })
            ->where('sick.months.11.days', fn ($days) => $days >= 1)
            ->where('sick.people.0.days', fn ($days) => $days >= 1));

        // health data: only the admin
        $doctor = User::where('email', 'doctor@dialyse.test')->first();
        $this->actingAs($doctor)->get('/statistics')->assertForbidden();
    }

    public function test_fixed_office_days_are_filled_in_when_generating(): void
    {
        $employee = Employee::where('role', 'nurse')->where('employment_pct', 100)->where('ege_only', false)->first();
        $employee->update(['office_weekdays' => [1]]); // every Monday Büro
        // vacation on Monday 14 Dec stays vacation
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $employee->id, 'date' => '2026-12-14',
            'shift_code_id' => ShiftCode::where('code', 'U')->value('id'), 'locked' => true]);

        app(RosterPlanner::class)->generate($this->roster);

        $mondays = RosterEntry::with('shiftCode')->where('employee_id', $employee->id)->get()
            ->filter(fn ($e) => $e->date->isMonday())->mapWithKeys(fn ($e) => [$e->date->day => $e->shiftCode->code])->sortKeys()->all();
        $this->assertSame([7 => 'B', 14 => 'U', 21 => 'B', 28 => 'B'], $mondays);
        // office days count as working days: no more than 5 working days in a week
        $week = RosterEntry::with('shiftCode')->where('employee_id', $employee->id)->whereBetween('date', ['2026-12-07', '2026-12-13'])->get()
            ->filter(fn ($e) => in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late, ShiftGroup::Office], true));
        $this->assertLessThanOrEqual(5, $week->count());

        // "fill empty" never overwrites what is there
        RosterEntry::where('employee_id', $employee->id)->whereDate('date', '2026-12-21')->update(['shift_code_id' => ShiftCode::where('code', 'V1')->value('id')]);
        app(RosterPlanner::class)->generate($this->roster, RosterPlanner::MODE_FILL_EMPTY);
        $this->assertSame('V1', RosterEntry::with('shiftCode')->where('employee_id', $employee->id)->whereDate('date', '2026-12-21')->first()->shiftCode->code);
    }

    public function test_ege_never_without_pd_nurse_on_pd_days_even_with_few_pd_nurses(): void
    {
        $ege = \App\Models\Location::where('code', 'EGE')->value('id');
        // only three PD nurses, one of them on vacation for a week
        $pd = Employee::where('can_work_ege', true)->where('role', 'nurse')->orderBy('sort')->take(3)->pluck('id');
        Employee::whereNotIn('id', $pd)->update(['can_do_pd' => false]);
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $day) {
            RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $pd[0], 'date' => $day,
                'shift_code_id' => ShiftCode::where('code', 'U')->value('id'), 'locked' => true]);
        }

        app(RosterPlanner::class)->generate($this->roster);

        $teams = $this->shifts()->filter(fn ($e) => $e->location_id === $ege && in_array($e->date->isoWeekday(), [2, 4, 6], true))
            ->groupBy(fn ($e) => $e->date->toDateString().'|'.$e->shiftCode->group->value);
        foreach ($teams as $key => $team) {
            $this->assertTrue($team->contains(fn ($e) => $e->employee->can_do_pd), "no PD nurse in $key");
        }
        $this->assertNotContains('no_pd', array_column(app(RosterChecker::class)->check($this->roster), 'type'));
    }

    public function test_couples_are_linked_both_ways_and_mostly_share_their_shifts(): void
    {
        [$a, $b] = Employee::where('role', 'nurse')->where('employment_pct', 100)->where('ege_only', false)->orderBy('sort')->skip(1)->take(2)->get()->all();
        $userA = User::whereKey($a->user_id)->first();

        // linking A with B links B with A
        $this->actingAs($this->admin)->put(route('employees.update', $userA), [
            'first_name' => $a->first_name, 'last_name' => $a->last_name, 'email' => '', 'access_role' => 'staff', 'in_roster' => true,
            'role' => 'nurse', 'employment_pct' => 100, 'vacation_days_per_year' => 30, 'opening_balance' => 0, 'active' => true,
            'work_with_id' => $b->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $a->fresh()->work_with_id);
        $this->assertSame($a->id, $b->fresh()->work_with_id);

        app(RosterPlanner::class)->generate($this->roster);

        $shiftsOf = fn ($id) => $this->shifts()->where('employee_id', $id)->mapWithKeys(fn ($e) => [$e->date->toDateString() => $e->shiftCode->group->value]);
        [$sa, $sb] = [$shiftsOf($a->id), $shiftsOf($b->id)];
        $together = $sa->filter(fn ($group, $date) => ($sb[$date] ?? null) === $group)->count();
        $this->assertGreaterThanOrEqual(0.7 * min($sa->count(), $sb->count()), $together, "together $together of {$sa->count()}/{$sb->count()}");

        // the statistics show it
        $this->actingAs($this->admin)->get('/statistics?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->where('rows', fn ($rows) => collect($rows)->firstWhere('id', $a->id)['together'] === $together));
    }

    public function test_stand_in_fills_an_understaffed_shift(): void
    {
        app(RosterPlanner::class)->generate($this->roster);
        // take one nurse out of the main early shift on Wed 9 Dec → one short
        $out = $this->shifts()->first(fn ($e) => $e->date->toDateString() === '2026-12-09' && ShiftLeads::key($e) === '2026-12-09|early|MAIN'
            && $e->employee->role !== EmployeeRole::Trainee);
        $before = $this->shifts()->filter(fn ($e) => ShiftLeads::key($e) === '2026-12-09|early|MAIN')->count();
        RosterEntry::whereKey($out->id)->update(['shift_code_id' => ShiftCode::where('code', 'F')->value('id')]);
        $this->assertContains('understaffed', array_column(app(RosterChecker::class)->check($this->roster), 'type'));

        $result = $this->actingAs($this->admin)->getJson(route('roster.stand-ins', ['roster' => $this->roster, 'date' => '2026-12-09', 'group' => 'early', 'location' => 'MAIN']))
            ->assertOk()->json();
        $this->assertSame($before - 1, $result['shift']['have']);
        $this->assertNotEmpty($result['candidates']);
        // nobody who already works that day is offered
        $working = $this->shifts()->filter(fn ($e) => $e->date->toDateString() === '2026-12-09')->pluck('employee_id');
        foreach ($result['candidates'] as $c) {
            $this->assertNotContains($c['employee_id'], $working->all());
        }

        // put the first one in → the shift is full again, in a room
        $pick = $result['candidates'][0]['employee_id'];
        $this->actingAs($this->admin)->post(route('roster.stand-in', $this->roster), ['employee_id' => $pick, 'date' => '2026-12-09', 'group' => 'early', 'location' => 'MAIN'])
            ->assertSessionHasNoErrors();
        $cell = RosterEntry::with('shiftCode')->where('employee_id', $pick)->whereDate('date', '2026-12-09')->first();
        $this->assertContains($cell->shiftCode->code, ['V1', 'V2', 'V3']);
        $this->assertNotContains('2026-12-09', collect(app(RosterChecker::class)->check($this->roster))->where('type', 'understaffed')->pluck('date')->all());

        // someone who already works that day is refused
        $busy = $this->shifts()->first(fn ($e) => $e->date->toDateString() === '2026-12-09' && $e->shiftCode->group === ShiftGroup::Late)->employee_id;
        $this->actingAs($this->admin)->post(route('roster.stand-in', $this->roster), ['employee_id' => $busy, 'date' => '2026-12-09', 'group' => 'early', 'location' => 'MAIN'])
            ->assertSessionHasErrors('stand_in');
    }

    public function test_slk_team_stand_ins_and_plasmapheresis(): void
    {
        $slk = \App\Models\Location::where('code', 'SLK')->first();
        foreach (range(1, 6) as $weekday) {
            \App\Models\StaffingRule::updateOrCreate(['location_id' => $slk->id, 'weekday' => $weekday, 'shift_group' => 'early'], ['required' => 2]);
        }
        $nurses = Employee::where('role', 'nurse')->where('ege_only', false)->orderBy('sort')->get();
        [$r1, $r2] = [$nurses[1], $nurses[2]];
        $r1->update(['slk_only' => true, 'can_work_slk' => true]);
        $r2->update(['slk_only' => true, 'can_work_slk' => true]);
        $standIns = $nurses->slice(3, 3)->pluck('id');
        Employee::whereIn('id', $standIns)->update(['can_work_slk' => true]);
        // regular 1 on vacation Mon 14 – Fri 18 Dec; Plasmapherese on Wed 9 Dec
        foreach (['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18'] as $day) {
            RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $r1->id, 'date' => $day,
                'shift_code_id' => ShiftCode::where('code', 'U')->value('id'), 'locked' => true]);
        }
        $this->actingAs($this->admin)->put(route('day-flags.plasmapheresis'), ['date' => '2026-12-09', 'plasmapheresis' => true])->assertSessionHasNoErrors();

        app(RosterPlanner::class)->generate($this->roster);

        $slkShifts = $this->shifts()->filter(fn ($e) => $e->location_id === $slk->id);
        $this->assertTrue($slkShifts->every(fn ($e) => $e->shiftCode->code === 'SLK' && $e->shiftCode->group === ShiftGroup::Early));
        // only SLK people in SLK, the regulars never elsewhere
        $this->assertTrue($slkShifts->every(fn ($e) => $e->employee->canWorkSlk()));
        $this->assertSame(0, $this->shifts()->whereIn('employee_id', [$r1->id, $r2->id])->where('location_id', '!=', $slk->id)->count());
        // Plasmapherese day: 3 people; normal day: 2
        $this->assertSame(3, $slkShifts->filter(fn ($e) => $e->date->toDateString() === '2026-12-09')->count());
        $this->assertSame(2, $slkShifts->filter(fn ($e) => $e->date->toDateString() === '2026-12-08')->count());
        // during the vacation a stand-in works there
        $vacationWeek = $slkShifts->filter(fn ($e) => $e->date->between('2026-12-14', '2026-12-18'));
        $this->assertTrue($vacationWeek->contains(fn ($e) => $standIns->contains($e->employee_id)));
        // the checker is happy with SLK, and the count row knows about the 3rd person
        $types = collect(app(RosterChecker::class)->check($this->roster))->filter(fn ($p) => ($p['location'] ?? null) === 'SLK' || in_array($p['type'], ['not_slk', 'slk_only'], true));
        $this->assertSame([], $types->values()->all());
        $this->actingAs($this->admin)->get('/roster?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->where('days.8.plasmapheresis', true)
            ->where('coverage.8.locations', fn ($l) => collect($l)->firstWhere('location', 'SLK')['early'] === ['have' => 3, 'need' => 3]));

        // someone not marked for SLK cannot be put there by hand
        $other = $nurses->last();
        $this->actingAs($this->admin)->put(route('roster.cell', $this->roster), [
            'employee_id' => $other->id, 'date' => '2026-12-21', 'shift_code_id' => ShiftCode::where('code', 'SLK')->value('id'),
        ])->assertSessionHasErrors('shift_code_id');
    }

    public function test_nationwide_german_holidays_for_any_year(): void
    {
        $h = \App\Support\GermanHolidays::national(2028);
        $this->assertCount(9, $h);
        $this->assertSame('Karfreitag', $h['2028-04-14']);          // Easter 2028: 16 April
        $this->assertSame('Christi Himmelfahrt', $h['2028-05-25']);
        $this->assertSame('Pfingstmontag', $h['2028-06-05']);
        $this->assertSame('Tag der Deutschen Einheit', $h['2028-10-03']);
        $this->assertSame('Ostermontag', \App\Support\GermanHolidays::national(2026)['2026-04-06']);

        // the button on the Dienstcodes page adds the missing ones (only once)
        $this->actingAs($this->admin)->post(route('holidays.national'), ['year' => 2029])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('holidays.national'), ['year' => 2029])->assertSessionHasNoErrors();
        $this->assertSame(9, \App\Models\Holiday::whereYear('date', 2029)->count());

        // a new month gets the holidays of its year automatically
        $this->actingAs($this->admin)->post(route('roster.store'), ['month' => '2030-01'])->assertRedirect();
        $this->assertSame('Neujahr', \App\Models\Holiday::whereDate('date', '2030-01-01')->value('name'));
    }

    public function test_minutes_are_counted_exactly(): void
    {
        $employee = Employee::where('role', 'nurse')->where('employment_pct', 100)->first();
        $v1 = ShiftCode::where('code', 'V1')->value('id');
        // three times 20 minutes late (entered as minutes in the cell popup → hours with 6 decimals)
        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $day) {
            $this->actingAs($this->admin)->put(route('roster.cell', $this->roster), [
                'employee_id' => $employee->id, 'date' => $day, 'shift_code_id' => $v1,
                'extra_hours' => -20 / 60, 'extra_reason' => 'Später gekommen 06:20',
            ])->assertSessionHasNoErrors();
        }
        $balance = (new \App\Services\Roster\BalanceCalculator)->forMonth(2026, 12, collect([$employee]))[$employee->id];
        // 3 × 8 h − 3 × 20 min = 23 h exactly (with 2 decimals it would have been 23.01)
        $this->assertSame(23.0, $balance['actual']);
        $this->assertSame('−0:20', \App\Support\Minutes::hm((float) RosterEntry::where('employee_id', $employee->id)->whereDate('date', '2026-12-01')->value('extra_hours')));
    }

    public function test_wishes_can_be_written_as_free_text(): void
    {
        [$a, $b] = Employee::where('role', 'nurse')->where('ege_only', false)->orderBy('sort')->take(2)->get()->all();
        $text = "{$a->first_name} arbeitet am 9. Frühdienst, am 15. ist er in der Schule, am 20. hat er frei.\n"
            ."{$b->first_name} {$b->last_name} 22.–24. Urlaub\n"
            ."Niemand am 7. frei\n"
            ."{$a->first_name} am 6. Frühdienst"; // Sunday: no shift

        $rows = $this->actingAs($this->admin)->postJson(route('roster.wishes.parse', $this->roster), ['text' => $text])->assertOk()->json('rows');
        $ok = collect($rows)->whereNull('problem')->values();
        $this->assertSame(
            [[$a->id, 'early', '2026-12-09', '2026-12-09'], [$a->id, 'school', '2026-12-15', '2026-12-15'], [$a->id, 'off', '2026-12-20', '2026-12-20'], [$b->id, 'vacation', '2026-12-22', '2026-12-24']],
            $ok->map(fn ($r) => [$r['employee_id'], $r['option'], $r['start_date'], $r['end_date']])->all(),
        );
        $problems = collect($rows)->whereNotNull('problem')->pluck('problem')->all();
        $this->assertContains('no_name', $problems);
        $this->assertContains(__('errors.no_shift_that_day'), $problems);

        // "Übernehmen" stores the ticked rows as open wishes, approved when generating
        $this->actingAs($this->admin)->post(route('roster.wishes.many', $this->roster), ['rows' => $ok->all()])->assertSessionHasNoErrors();
        $this->assertSame(4, \App\Models\StaffRequest::where('status', 'open')->count());
        $school = \App\Models\StaffRequest::with('shiftCode')->where('employee_id', $a->id)->whereDate('start_date', '2026-12-15')->first();
        $this->assertSame('Sch', $school->shiftCode->code);

        $ids = \App\Models\StaffRequest::where('status', 'open')->pluck('id')->all();
        $this->actingAs($this->admin)->post(route('roster.generate', $this->roster), ['mode' => 'replace', 'approve' => $ids])->assertSessionHasNoErrors();
        $codeOn = fn ($id, $day) => RosterEntry::with('shiftCode')->where('employee_id', $id)->whereDate('date', $day)->first()?->shiftCode->code;
        $this->assertSame('early', ShiftCode::where('code', $codeOn($a->id, '2026-12-09'))->first()->group->value);
        $this->assertSame('Sch', $codeOn($a->id, '2026-12-15'));
        $this->assertSame('F', $codeOn($a->id, '2026-12-20'));
        $this->assertSame('U', $codeOn($b->id, '2026-12-23'));
    }

    public function test_rest_rule_is_off_by_default_and_can_be_switched_on(): void
    {
        $late = ShiftCode::where('code', 'S1')->first();
        $early = ShiftCode::where('code', 'V1')->first();
        // Spät (until 19:20) → Früh next day (06:00) = 10 h 40 min rest
        $this->assertTrue(\App\Services\Planner\Rules::restOk($late, $early));
        config(['dialyse.min_rest_hours' => 11]);
        $this->assertFalse(\App\Services\Planner\Rules::restOk($late, $early));
        config(['dialyse.min_rest_hours' => 10]);
        $this->assertTrue(\App\Services\Planner\Rules::restOk($late, $early));
    }

    public function test_vacation_in_the_roster_can_be_deleted_from_the_vacation_plan(): void
    {
        $employee = Employee::where('role', 'nurse')->first();
        $this->actingAs($this->admin)->post(route('vacation.store'), [
            'employee_ids' => [$employee->id], 'start_date' => '2026-12-14', 'end_date' => '2026-12-18', 'approve' => true,
        ])->assertSessionHasNoErrors();
        $codeOn = fn ($day) => RosterEntry::with('shiftCode')->where('employee_id', $employee->id)->whereDate('date', $day)->first();
        $this->assertSame('U', $codeOn('2026-12-16')->shiftCode->code);
        $this->assertTrue($codeOn('2026-12-12')->locked); // free weekend before

        // click a green day → delete the whole vacation
        $this->actingAs($this->admin)->delete(route('vacation.destroy-taken'), ['employee_id' => $employee->id, 'date' => '2026-12-16'])->assertSessionHasNoErrors();
        foreach (['2026-12-14', '2026-12-16', '2026-12-18'] as $day) {
            $this->assertNull($codeOn($day), "$day is empty again");
        }
        $this->assertFalse($codeOn('2026-12-12')->locked); // weekend before is released again
        $this->assertSame(0, \App\Models\StaffRequest::where('employee_id', $employee->id)->where('type', 'vacation')->count());
        $this->actingAs($this->admin)->get('/vacation?year=2026')->assertInertia(fn (Assert $page) => $page
            ->where('employees', fn ($list) => collect($list)->firstWhere('id', $employee->id)['taken'] === []));

        // a U entered by hand (no request) is deleted as a block too
        foreach (['2026-12-21', '2026-12-22'] as $day) {
            RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $employee->id, 'date' => $day, 'shift_code_id' => ShiftCode::where('code', 'U')->value('id')]);
        }
        $this->actingAs($this->admin)->delete(route('vacation.destroy-taken'), ['employee_id' => $employee->id, 'date' => '2026-12-22'])->assertSessionHasNoErrors();
        $this->assertNull($codeOn('2026-12-21'));
    }

    public function test_deleting_a_vacation_that_is_already_gone_shows_a_message_not_an_error(): void
    {
        $employee = \App\Models\Employee::first();
        $this->actingAs($this->admin)->from(route('vacation.index'))
            ->delete(route('vacation.destroy-taken'), ['employee_id' => $employee->id, 'date' => '2026-01-12'])
            ->assertRedirect(route('vacation.index'))
            ->assertSessionHas('success', __('flash.vacation_already_gone'));
    }

    public function test_target_and_previous_balance_can_be_set_by_hand_and_new_balance_follows(): void
    {
        $employee = Employee::where('active', true)->first();
        $calc = app(\App\Services\Roster\BalanceCalculator::class);
        $auto = $calc->forMonth(2026, 12, collect([$employee]))[$employee->id];

        $this->actingAs($this->admin)->put(route('hours.update'), [
            'employee_id' => $employee->id, 'month' => '2026-12', 'target' => 100, 'balance_prev' => -12.5,
        ])->assertSessionHasNoErrors();

        $now = $calc->forMonth(2026, 12, collect([$employee]))[$employee->id];
        $this->assertEquals(100, $now['target']);
        $this->assertEquals($auto['target'], $now['target_auto']);
        $this->assertEquals(-12.5, $now['balance_prev']);
        $this->assertEqualsWithDelta(-12.5 + $now['actual'] - 100 - $now['paid'], $now['balance_new'], 0.001);
        $this->assertDatabaseHas('audit_logs', ['action' => 'BalanceAdjustment.updated', 'employee_id' => $employee->id]);

        // carries into the next month (January has no roster: the balance stays)
        $jan = $calc->forMonth(2027, 1, collect([$employee]))[$employee->id];
        $this->assertEqualsWithDelta($now['balance_new'], $jan['balance_prev'], 0.001);

        // empty = calculated again
        $this->actingAs($this->admin)->put(route('hours.update'), ['employee_id' => $employee->id, 'month' => '2026-12'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('balance_adjustments', ['employee_id' => $employee->id]);
        $this->assertEquals($auto['target'], $calc->forMonth(2026, 12, collect([$employee]))[$employee->id]['target']);

        $this->actingAs($this->admin)->get(route('hours.index', ['month' => '2026-12']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('hours/index')->has('rows'));
    }

    public function test_print_view_shows_the_plan_without_hours(): void
    {
        app(RosterPlanner::class)->generate($this->roster);

        $this->actingAs($this->admin)->get(route('roster.print', ['month' => '2026-12']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('roster/print')
                ->where('roster.id', $this->roster->id)
                ->where('token', null)
                ->has('employees.0.entries')
                ->missing('employees.0.balance_new')
                ->missing('employees.0.actual'));
    }

    public function test_staff_link_shows_only_published_months_without_login(): void
    {
        app(RosterPlanner::class)->generate($this->roster);
        $this->actingAs($this->admin)->post(route('roster-link.renew'))->assertSessionHasNoErrors();
        $token = \App\Models\RosterShareLink::value('token');
        auth()->logout();

        // draft: nothing to see
        $this->get(route('roster.shared', ['token' => $token, 'month' => '2026-12']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('roster/print')->where('roster', null)->where('employees', []));

        // published: plan, but sick days masked and no balances
        $this->roster->update(['status' => RosterStatus::Published, 'published_at' => now()]);
        $sick = ShiftCode::where('code', 'K')->first();
        $cell = RosterEntry::where('roster_id', $this->roster->id)->first();
        $cell->update(['shift_code_id' => $sick->id]);
        $this->get(route('roster.shared', ['token' => $token, 'month' => '2026-12']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('roster.id', $this->roster->id)
                ->missing('employees.0.balance_new')
                ->where('codes', fn ($codes) => collect($codes)->doesntContain('code', 'K')));

        // wrong or renewed token: gone
        $this->get('/plan/'.str_repeat('a', 40))->assertNotFound();
        $this->actingAs($this->admin)->post(route('roster-link.renew'));
        auth()->logout();
        $this->get(route('roster.shared', ['token' => $token]))->assertNotFound();
    }
}
