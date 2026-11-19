<?php

namespace Tests\Feature;

use App\Enums\RosterStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MonthlyBalance;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RosterEditingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Roster $roster;

    private Employee $anna;

    private Employee $daniel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
        $this->anna = Employee::where('last_name', 'Keller')->first();
        $this->daniel = Employee::where('last_name', 'Koch')->first();
        $this->roster = Roster::create(['year' => 2026, 'month' => 11]);
    }

    private function code(string $code): int
    {
        return ShiftCode::where('code', $code)->value('id');
    }

    private function putCell(array $data)
    {
        return $this->actingAs($this->admin)->put("/roster/{$this->roster->id}/cell", [
            'employee_id' => $this->anna->id, 'date' => '2026-11-12', ...$data,
        ]);
    }

    public function test_admin_creates_roster_for_month(): void
    {
        $this->actingAs($this->admin)->post('/roster', ['month' => '2027-01'])->assertRedirect('/roster?month=2027-01');
        $this->assertTrue(Roster::where(['year' => 2027, 'month' => 1, 'status' => 'draft'])->exists());
        $this->assertTrue(AuditLog::where('action', 'Roster.created')->exists());

        // idempotent
        $this->actingAs($this->admin)->post('/roster', ['month' => '2027-01']);
        $this->assertSame(1, Roster::where(['year' => 2027, 'month' => 1])->count());
    }

    public function test_cell_create_update_and_clear_with_audit(): void
    {
        $this->putCell(['shift_code_id' => $this->code('V1')])->assertSessionHasNoErrors();
        $entry = RosterEntry::where('employee_id', $this->anna->id)->first();
        $this->assertSame('2026-11-12', $entry->date->toDateString());
        $this->assertFalse($entry->changed_after_publish); // draft → no marker

        $this->putCell(['shift_code_id' => $this->code('S2'), 'extra_hours' => 1.25, 'extra_reason' => 'Overtime', 'note' => 'Stayed longer'])
            ->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame($this->code('S2'), $entry->shift_code_id);
        $this->assertEquals(1.25, $entry->extra_hours);

        $log = AuditLog::where('action', 'RosterEntry.updated')->latest('id')->first();
        $this->assertSame('Anna Keller · 2026-11-12: V1 → S2 +1.25 h', $log->description);
        $this->assertSame('V1', $log->old_values['code']);

        $this->putCell(['shift_code_id' => null])->assertSessionHasNoErrors();
        $this->assertModelMissing($entry);
        $this->assertTrue(AuditLog::where('action', 'RosterEntry.deleted')->exists());
    }

    public function test_balances_recalculate_after_edit(): void
    {
        $this->putCell(['shift_code_id' => $this->code('V1'), 'extra_hours' => 2, 'extra_reason' => 'Overtime']);

        $this->actingAs($this->admin)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('employees.0.actual', 10)
            ->where('employees.0.balance_new', -158));
    }

    public function test_cell_validation(): void
    {
        $ege = Location::where('code', 'EGE')->value('id');
        $lukas = Employee::where('last_name', 'Hartmann')->first(); // trainee, no EGE

        $this->putCell(['shift_code_id' => $this->code('V1'), 'date' => '2026-12-01'])->assertSessionHasErrors('date');
        $this->putCell(['shift_code_id' => $this->code('V1'), 'extra_hours' => 1])->assertSessionHasErrors('extra_reason');
        $this->putCell(['shift_code_id' => $this->code('U'), 'location_id' => $ege])->assertSessionHasErrors('location_id');
        $this->putCell(['shift_code_id' => $this->code('V1'), 'location_id' => $ege, 'employee_id' => $lukas->id])->assertSessionHasErrors('location_id');
        $this->putCell(['shift_code_id' => $this->code('V1'), 'location_id' => $ege])->assertSessionHasNoErrors();
        $this->assertSame($ege, RosterEntry::first()->location_id);

        // main unit is normalised to null
        $main = Location::where('code', 'MAIN')->value('id');
        $this->putCell(['shift_code_id' => $this->code('V1'), 'location_id' => $main])->assertSessionHasNoErrors();
        $this->assertNull(RosterEntry::first()->location_id);
    }

    public function test_swap_exchanges_codes_and_marks_both(): void
    {
        $ege = Location::where('code', 'EGE')->value('id');
        $this->roster->update(['status' => RosterStatus::Published]);
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $this->anna->id, 'date' => '2026-11-05', 'shift_code_id' => $this->code('V2'), 'location_id' => $ege]);
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $this->daniel->id, 'date' => '2026-11-05', 'shift_code_id' => $this->code('S1')]);

        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/swap", [
            'date' => '2026-11-05', 'employee_id' => $this->anna->id, 'swap_with_employee_id' => $this->daniel->id,
        ])->assertSessionHasNoErrors();

        $anna = RosterEntry::where('employee_id', $this->anna->id)->first();
        $daniel = RosterEntry::where('employee_id', $this->daniel->id)->first();
        $this->assertSame($this->code('S1'), $anna->shift_code_id);
        $this->assertNull($anna->location_id);
        $this->assertSame($this->daniel->id, $anna->swapped_with_employee_id);
        $this->assertSame($this->code('V2'), $daniel->shift_code_id);
        $this->assertSame($ege, $daniel->location_id);
        $this->assertTrue($anna->changed_after_publish && $daniel->changed_after_publish);
        $this->assertSame('Anna Keller ↔ Daniel Koch · 2026-11-05: V2 ↔ S1', AuditLog::where('action', 'RosterEntry.swapped')->value('description'));
    }

    public function test_publish_clears_markers_and_stores_balances(): void
    {
        $this->roster->update(['status' => RosterStatus::Published]);
        $this->putCell(['shift_code_id' => $this->code('V1')]);
        $this->assertTrue(RosterEntry::first()->changed_after_publish);

        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/publish")->assertSessionHasNoErrors();

        $this->assertFalse(RosterEntry::first()->changed_after_publish);
        $this->roster->refresh();
        $this->assertSame(RosterStatus::Published, $this->roster->status);
        $this->assertSame($this->admin->id, $this->roster->published_by);

        $balance = MonthlyBalance::where(['employee_id' => $this->anna->id, 'year' => 2026, 'month' => 11])->first();
        $this->assertEquals(8, $balance->actual_hours);
        $this->assertEquals(168, $balance->target_hours);
        $this->assertEquals(-160, $balance->balance_new);
        $this->assertTrue(AuditLog::where('action', 'Roster.published')->exists());
    }

    public function test_doctors_and_staff_cannot_edit(): void
    {
        foreach (['doctor@dialyse.test', 'anna.keller@dialyse.test'] as $email) {
            $user = User::where('email', $email)->first();
            $this->actingAs($user)->put("/roster/{$this->roster->id}/cell", ['employee_id' => $this->anna->id, 'date' => '2026-11-12', 'shift_code_id' => $this->code('V1')])->assertForbidden();
            $this->actingAs($user)->post("/roster/{$this->roster->id}/publish")->assertForbidden();
            $this->actingAs($user)->post('/roster', ['month' => '2027-01'])->assertForbidden();
        }
        $this->assertSame(0, RosterEntry::count());
    }

    public function test_audit_log_page_lists_and_filters(): void
    {
        $this->putCell(['shift_code_id' => $this->code('V1')]);
        $this->actingAs($this->admin)->post('/holidays', ['date' => '2026-11-18', 'name' => 'Day of Prayer']);

        $this->actingAs($this->admin)->get('/audit-log')->assertInertia(fn (Assert $page) => $page
            ->component('audit-log/index')
            ->where('logs.total', 2)
            ->where('logs.data.0.action', 'Holiday.created')
            ->where('logs.data.0.user', 'Petra Lang'));

        $this->actingAs($this->admin)->get('/audit-log?area=roster')->assertInertia(fn (Assert $page) => $page
            ->where('logs.total', 1)
            ->where('logs.data.0.action', 'RosterEntry.created'));

        $this->actingAs($this->admin)->get('/audit-log?search=Prayer')->assertInertia(fn (Assert $page) => $page->where('logs.total', 1));
    }
}
