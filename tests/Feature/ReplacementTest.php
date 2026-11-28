<?php

namespace Tests\Feature;

use App\Enums\RosterStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReplacementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Roster $roster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
        $this->roster = Roster::create(['year' => 2026, 'month' => 11, 'status' => RosterStatus::Published]);
    }

    private function cell(string $last, string $date, string $code): void
    {
        RosterEntry::create([
            'roster_id' => $this->roster->id,
            'employee_id' => Employee::where('last_name', $last)->value('id'),
            'date' => $date,
            'shift_code_id' => ShiftCode::where('code', $code)->value('id'),
        ]);
    }

    private function candidates(string $last, string $date): array
    {
        return $this->actingAs($this->admin)->getJson(route('roster.replacements', [
            'roster' => $this->roster->id, 'employee_id' => Employee::where('last_name', $last)->value('id'), 'date' => $date,
        ]))->assertOk()->json();
    }

    public function test_candidates_respect_availability_rest_and_ege(): void
    {
        config(['dialyse.min_rest_hours' => 11]); // rest rule on (off by default)
        // Thursday 12 Nov: Anna (core) has the only early EGE shift
        $this->cell('Keller', '2026-11-12', 'VEG');
        $this->cell('Wagner', '2026-11-12', 'V1');   // already working (not core)
        $this->cell('Yılmaz', '2026-11-12', 'U');    // on vacation (core)
        $this->cell('Koch', '2026-11-11', 'S1');     // late the day before → no 11 h rest
        $this->cell('Hoffmann', '2026-11-12', 'F');  // free

        $result = $this->candidates('Keller', '2026-11-12');
        $names = array_column($result['candidates'], 'name');

        $this->assertSame('VEG', $result['shift']['code']);
        $this->assertSame('EGE', $result['shift']['location']);
        $this->assertTrue($result['shift']['needs_core']);
        $this->assertNotContains('Mehmet Yılmaz', $names);
        $this->assertNotContains('Sophie Wagner', $names);
        $this->assertNotContains('Daniel Koch', $names);
        $this->assertNotContains('Lukas Hartmann', $names);   // trainee, no EGE
        $this->assertNotContains('Nadine Fischer', $names);   // not set up for EGE
        // core staff come first when the shift has no other core person
        $this->assertSame('Thomas Becker', $names[0]);
        $this->assertContains('Maria Hoffmann', $names);
    }

    public function test_people_with_fewer_hours_rank_higher(): void
    {
        $this->cell('Weber', '2026-11-12', 'S2');
        // Lea and Lukas are both free trainees without core status; Lukas already worked 3 shifts this week
        foreach (['2026-11-09', '2026-11-10', '2026-11-11'] as $d) {
            $this->cell('Hartmann', $d, 'V1');
        }

        $names = array_column($this->candidates('Weber', '2026-11-12')['candidates'], 'name');
        $this->assertLessThan(array_search('Lukas Hartmann', $names), array_search('Lea Neumann', $names));
    }

    public function test_assign_replacement(): void
    {
        $this->cell('Keller', '2026-11-12', 'VEG');
        $becker = Employee::where('last_name', 'Becker')->first();
        $sick = ShiftCode::where('code', 'K')->value('id');

        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/replace", [
            'employee_id' => Employee::where('last_name', 'Keller')->value('id'),
            'replacement_id' => $becker->id, 'date' => '2026-11-12', 'absence_code_id' => $sick,
        ])->assertSessionHasNoErrors();

        $anna = RosterEntry::with('shiftCode')->whereHas('employee', fn ($q) => $q->where('last_name', 'Keller'))->first();
        $thomas = RosterEntry::with(['shiftCode', 'location'])->where('employee_id', $becker->id)->first();

        $this->assertSame('K', $anna->shiftCode->code);
        $this->assertSame('VEG', $thomas->shiftCode->code);
        $this->assertSame('EGE', $thomas->location->code);
        $this->assertSame('Replacement for Anna Keller', $thomas->note);
        $this->assertTrue($anna->changed_after_publish && $thomas->changed_after_publish);
        $absentLog = AuditLog::where(['employee_id' => $anna->employee_id, 'reason' => 'reported_absent'])->first();
        $this->assertSame(['name' => 'Thomas Becker'], $absentLog->reason_params);
        $this->assertSame('2026-11-12', $absentLog->subject_date->toDateString());
        $this->assertSame(['name' => 'Anna Keller', 'code' => 'VEG'], AuditLog::where(['employee_id' => $becker->id, 'reason' => 'replacement_for'])->value('reason_params'));
    }

    public function test_replacement_access_and_validation(): void
    {
        $this->cell('Keller', '2026-11-12', 'F');
        $doctor = User::where('email', 'doctor@dialyse.test')->first();
        $anna = Employee::where('last_name', 'Keller')->value('id');

        // not a shift → nothing to replace
        $this->actingAs($this->admin)->getJson(route('roster.replacements', ['roster' => $this->roster->id, 'employee_id' => $anna, 'date' => '2026-11-12']))
            ->assertStatus(422);
        $this->actingAs($doctor)->getJson(route('roster.replacements', ['roster' => $this->roster->id, 'employee_id' => $anna, 'date' => '2026-11-12']))
            ->assertForbidden();
        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/replace", [
            'employee_id' => $anna, 'replacement_id' => $anna, 'date' => '2026-11-12', 'absence_code_id' => ShiftCode::where('code', 'V1')->value('id'),
        ])->assertSessionHasErrors(['replacement_id', 'absence_code_id']);
    }
}
