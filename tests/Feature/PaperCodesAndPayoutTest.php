<?php

namespace Tests\Feature;

use App\Enums\RosterStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MonthlyBalance;
use App\Models\OvertimePayout;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use App\Services\Planner\RosterPlanner;
use App\Services\Roster\BalanceCalculator;
use App\Services\Roster\RosterEditor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaperCodesAndPayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Roster $roster;

    private Employee $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['dialyse.planner_attempts' => 3]);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
        $this->anna = Employee::where('last_name', 'Keller')->first();
        $this->roster = Roster::create(['year' => 2026, 'month' => 11]);
    }

    private function code(string $code): int
    {
        return ShiftCode::where('code', $code)->value('id');
    }

    public function test_paper_codes_exist(): void
    {
        $this->assertEqualsCanonicalizing(
            ['V1', 'V2', 'V3', 'VEG', 'S1', 'S2', 'S3', 'SEG', 'SLK', 'B', 'F', 'FA', 'U', 'A', 'K', 'M', 'UA', 'FB', 'Sch'],
            ShiftCode::pluck('code')->all(),
        );
        $this->assertSame('EGE', ShiftCode::where('code', 'VEG')->first()->location->code);
        $this->assertTrue(ShiftCode::where('code', 'M')->value('confidential'));
    }

    public function test_veg_sets_ege_location_and_checks_qualification(): void
    {
        $ege = Location::where('code', 'EGE')->value('id');
        $put = fn (Employee $e, string $code) => $this->actingAs($this->admin)->put("/roster/{$this->roster->id}/cell", [
            'employee_id' => $e->id, 'date' => '2026-11-12', 'shift_code_id' => $this->code($code), 'location_id' => null,
        ]);

        $put($this->anna, 'VEG')->assertSessionHasNoErrors();
        $this->assertSame($ege, RosterEntry::where('employee_id', $this->anna->id)->value('location_id'));

        $put($this->anna, 'V2')->assertSessionHasNoErrors();
        $this->assertNull(RosterEntry::where('employee_id', $this->anna->id)->value('location_id'));

        $lukas = Employee::where('last_name', 'Hartmann')->first(); // not set up for EGE
        $put($lukas, 'SEG')->assertSessionHasErrors('shift_code_id');
    }

    public function test_planner_uses_veg_and_seg_for_ege(): void
    {
        app(RosterPlanner::class)->generate($this->roster);
        $ege = Location::where('code', 'EGE')->value('id');

        $entries = RosterEntry::with('shiftCode')->where('roster_id', $this->roster->id)->get();
        $egeCodes = $entries->where('location_id', $ege)->map(fn ($e) => $e->shiftCode->code)->unique()->sort()->values()->all();
        $this->assertSame(['SEG', 'VEG'], $egeCodes);
        $this->assertFalse($entries->whereNull('location_id')->contains(fn ($e) => in_array($e->shiftCode->code, ['VEG', 'SEG'], true)));
    }

    public function test_unpaid_absence_lowers_target_and_fa_is_a_day_off(): void
    {
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $this->anna->id, 'date' => '2026-11-10', 'shift_code_id' => $this->code('UA')]);
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $this->anna->id, 'date' => '2026-11-11', 'shift_code_id' => $this->code('FA')]);
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $this->anna->id, 'date' => '2026-11-12', 'shift_code_id' => $this->code('A')]);

        $b = (new BalanceCalculator)->forMonth(2026, 11, collect([$this->anna]))[$this->anna->id];

        $this->assertSame(160.0, $b['target']); // 168 − 8 (UA)
        $this->assertSame(8.0, $b['actual']);   // A credited, FA and UA not
    }

    public function test_paid_overtime_reduces_balance(): void
    {
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $this->anna->id, 'date' => '2026-11-12', 'shift_code_id' => $this->code('V1')]);
        $this->anna->update(['opening_balance' => 30]);

        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/payouts", ['employee_id' => $this->anna->id, 'hours' => 12.5, 'note' => 'Paid in December'])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('employees.0.paid', 12.5)
            ->where('employees.0.paid_note', 'Paid in December')
            ->where('employees.0.balance_new', round(30 + 8 - 168 - 12.5, 2)));
        $this->assertTrue(AuditLog::where('action', 'OvertimePayout.updated')->exists());

        // carried into the next month
        $december = (new BalanceCalculator)->forMonth(2026, 12, collect([$this->anna->fresh()]))[$this->anna->id];
        $this->assertSame(round(30 + 8 - 168 - 12.5, 2), $december['balance_prev']);

        // 0 removes it
        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/payouts", ['employee_id' => $this->anna->id, 'hours' => 0]);
        $this->assertSame(0, OvertimePayout::count());
    }

    public function test_payout_updates_published_balance_and_is_admin_only(): void
    {
        $this->roster->update(['status' => RosterStatus::Published]);
        app(RosterEditor::class)->publish($this->roster, $this->admin);
        $before = (float) MonthlyBalance::where(['employee_id' => $this->anna->id, 'year' => 2026, 'month' => 11])->value('balance_new');

        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/payouts", ['employee_id' => $this->anna->id, 'hours' => 5]);

        $row = MonthlyBalance::where(['employee_id' => $this->anna->id, 'year' => 2026, 'month' => 11])->first();
        $this->assertEquals(5, $row->paid_hours);
        $this->assertEquals($before - 5, (float) $row->balance_new);

        $doctor = User::where('email', 'doctor@dialyse.test')->first();
        $this->actingAs($doctor)->post("/roster/{$this->roster->id}/payouts", ['employee_id' => $this->anna->id, 'hours' => 5])->assertForbidden();
        $this->actingAs($doctor)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page->where('employees.0.paid', null));

        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/payouts", ['employee_id' => $this->anna->id, 'hours' => -3])
            ->assertSessionHasErrors('hours');
    }
}
