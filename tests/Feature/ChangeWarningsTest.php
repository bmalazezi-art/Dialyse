<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use App\Services\Planner\RosterChecker;
use App\Services\Planner\RosterPlanner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChangeWarningsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Roster $roster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['dialyse.planner_attempts' => 3]);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
        $this->roster = Roster::create(['year' => 2026, 'month' => 11]);
    }

    private function emp(string $last): Employee
    {
        return Employee::where('last_name', $last)->first();
    }

    private function code(string $c): int
    {
        return ShiftCode::where('code', $c)->value('id');
    }

    private function cell(string $last, string $date, string $code): void
    {
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $this->emp($last)->id, 'date' => $date, 'shift_code_id' => $this->code($code)]);
    }

    public function test_preview_warns_about_new_problems_and_changes_nothing(): void
    {
        // Thu 12 Nov early: Anna (core) + Lukas (trainee) in the main unit
        $this->cell('Keller', '2026-11-12', 'V1');
        $this->cell('Hartmann', '2026-11-12', 'V2');
        $this->cell('Keller', '2026-11-13', 'V1');

        // Anna gets the late shift on the 11th → no core early on the 12th? no: rest rule late → early on the 12th
        $response = $this->actingAs($this->admin)->postJson(route('roster.cell.preview', $this->roster), [
            'employee_id' => $this->emp('Keller')->id, 'date' => '2026-11-12', 'shift_code_id' => $this->code('F'),
        ])->assertOk();

        $types = collect($response->json('warnings'))->pluck('type')->all();
        $this->assertContains('only_trainees', $types);   // Lukas alone in the main unit
        $this->assertContains('no_core', $types);
        $this->assertContains('understaffed', $types);

        // nothing was saved
        $this->assertSame('V1', RosterEntry::where(['employee_id' => $this->emp('Keller')->id, 'date' => '2026-11-12'])->first()->shiftCode->code);
    }

    public function test_preview_reports_rest_violation_and_is_empty_for_harmless_changes(): void
    {
        config(['dialyse.min_rest_hours' => 11]); // rest rule on (off by default)
        $this->cell('Keller', '2026-11-12', 'V1');
        $this->cell('Koch', '2026-11-12', 'V2');

        $warnings = $this->actingAs($this->admin)->postJson(route('roster.cell.preview', $this->roster), [
            'employee_id' => $this->emp('Keller')->id, 'date' => '2026-11-11', 'shift_code_id' => $this->code('S1'),
        ])->json('warnings');
        $this->assertSame('rest', collect($warnings)->firstWhere('type', 'rest')['type'] ?? null);

        // V1 → V2 for Anna: same shift, nothing new
        $this->actingAs($this->admin)->postJson(route('roster.cell.preview', $this->roster), [
            'employee_id' => $this->emp('Keller')->id, 'date' => '2026-11-12', 'shift_code_id' => $this->code('V2'),
        ])->assertOk()->assertJson(['warnings' => []]);
    }

    public function test_swap_and_replace_previews(): void
    {
        config(['dialyse.min_rest_hours' => 11]); // rest rule on (off by default)
        $this->cell('Keller', '2026-11-12', 'V1');
        $this->cell('Hartmann', '2026-11-12', 'S1');
        $this->cell('Becker', '2026-11-11', 'S1');

        $swap = $this->actingAs($this->admin)->postJson(route('roster.swap.preview', $this->roster), [
            'date' => '2026-11-12', 'employee_id' => $this->emp('Keller')->id, 'swap_with_employee_id' => $this->emp('Hartmann')->id,
        ])->assertOk()->json('warnings');
        $this->assertContains('only_trainees', collect($swap)->pluck('type')->all()); // Lukas would be alone early

        $this->actingAs($this->admin)->postJson(route('roster.replace.preview', $this->roster), [
            'employee_id' => $this->emp('Keller')->id, 'replacement_id' => $this->emp('Becker')->id,
            'date' => '2026-11-12', 'absence_code_id' => $this->code('K'),
        ])->assertOk()->assertJsonFragment(['type' => 'rest']);

        $this->assertSame(3, RosterEntry::count());
        $doctor = User::where('email', 'doctor@dialyse.test')->first();
        $this->actingAs($doctor)->postJson(route('roster.swap.preview', $this->roster), [])->assertForbidden();
    }

    public function test_checker_flags_trainee_only_shift(): void
    {
        $this->cell('Hartmann', '2026-11-12', 'V1');
        $this->cell('Weber', '2026-11-12', 'V2');

        $problems = collect(app(RosterChecker::class)->check($this->roster))->where('type', 'only_trainees')->values();
        $this->assertSame(['type' => 'only_trainees', 'date' => '2026-11-12', 'location' => 'MAIN', 'group' => 'early'], $problems[0]);
    }

    public function test_planner_fills_rooms_two_one_two(): void
    {
        app(RosterPlanner::class)->generate($this->roster);

        $teams = RosterEntry::with('shiftCode')->where('roster_id', $this->roster->id)->whereNull('location_id')->get()
            ->filter(fn ($e) => in_array($e->shiftCode->group->value, ['early', 'late'], true))
            ->groupBy(fn ($e) => $e->date->toDateString().'|'.$e->shiftCode->group->value);

        foreach ($teams as $key => $team) {
            $rooms = $team->countBy(fn ($e) => substr($e->shiftCode->code, -1))->all(); // '1', '2', '3'
            $n = $team->count();
            // 5 people → room 1: 2, room 2: 1, room 3: 2
            $expected = array_filter(['1' => min(2, $n), '2' => min(1, max(0, $n - 2)), '3' => min(2, max(0, $n - 3))]);
            if ($n <= 5) {
                ksort($rooms);
                $this->assertSame($expected, $rooms, "rooms on $key");
            }
        }
    }
}
