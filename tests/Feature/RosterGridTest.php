<?php

namespace Tests\Feature;

use App\Enums\RosterStatus;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MonthlyBalance;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use App\Services\Roster\BalanceCalculator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RosterGridTest extends TestCase
{
    use RefreshDatabase;

    private Employee $anna;   // 100 %

    private Employee $sophie; // 80 %

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->anna = Employee::where('last_name', 'Keller')->first();
        $this->sophie = Employee::where('last_name', 'Wagner')->first();
    }

    private function entry(Roster $roster, Employee $employee, string $date, string $code, array $extra = []): RosterEntry
    {
        return RosterEntry::create([
            'roster_id' => $roster->id,
            'employee_id' => $employee->id,
            'date' => $date,
            'shift_code_id' => ShiftCode::where('code', $code)->value('id'),
            ...$extra,
        ]);
    }

    public function test_target_hours_follow_working_days_and_employment(): void
    {
        // November 2026: 21 weekdays, no nationwide holiday → 168 h at 100 %, 134.4 h at 80 %
        $result = (new BalanceCalculator)->forMonth(2026, 11, collect([$this->anna, $this->sophie]));

        $this->assertSame(168.0, $result[$this->anna->id]['target']);
        $this->assertSame(134.4, $result[$this->sophie->id]['target']);

        // SOLL is a fixed 168 h per month (config dialyse.full_time_monthly_hours), also in December
        $december = (new BalanceCalculator)->forMonth(2026, 12, collect([$this->anna]));
        $this->assertSame(168.0, $december[$this->anna->id]['target']);

        // with the fixed monthly hours switched off: working days × daily hours
        // (December 2026: 23 weekdays minus Christmas Day (Fri 25th) = 22 → 176 h)
        config(['dialyse.full_time_monthly_hours' => 0]);
        $december = (new BalanceCalculator)->forMonth(2026, 12, collect([$this->anna]));
        $this->assertSame(176.0, $december[$this->anna->id]['target']);
    }

    public function test_actual_hours_extra_hours_absences_and_vacation(): void
    {
        $roster = Roster::create(['year' => 2026, 'month' => 11]);
        $this->entry($roster, $this->sophie, '2026-11-02', 'V1');                                   // 8
        $this->entry($roster, $this->sophie, '2026-11-03', 'S1', ['extra_hours' => 1.25]);          // 9.25
        $this->entry($roster, $this->sophie, '2026-11-04', 'U');                                    // credited 6.4 (80 % of 8 h)
        $this->entry($roster, $this->sophie, '2026-11-05', 'K');                                    // 6.4
        $this->entry($roster, $this->sophie, '2026-11-06', 'F');                                    // 0
        $this->entry($roster, $this->sophie, '2026-11-07', 'V2', ['extra_hours' => -2]);            // 6

        $result = (new BalanceCalculator)->forMonth(2026, 11, collect([$this->sophie]))[$this->sophie->id];

        $this->assertSame(36.05, $result['actual']);
        $this->assertSame(0.0, $result['balance_prev']);
        $this->assertSame(round(36.05 - 134.4, 2), $result['balance_new']);
        $this->assertSame(23.0, $result['vacation_left']); // 24 days per year − 1
    }

    public function test_balance_carries_over_from_opening_balance_and_stored_months(): void
    {
        $this->anna->update(['opening_balance' => 10]);

        $october = Roster::create(['year' => 2026, 'month' => 10]);
        $this->entry($october, $this->anna, '2026-10-01', 'V1');
        // October 2026: fixed target 168 h, actual 8 → −160 + 10
        $november = (new BalanceCalculator)->forMonth(2026, 11, collect([$this->anna]))[$this->anna->id];
        $this->assertSame(-150.0, $november['balance_prev']);

        // A stored (published) balance wins over the live calculation
        MonthlyBalance::create(['employee_id' => $this->anna->id, 'year' => 2026, 'month' => 10, 'balance_new' => 4.5]);
        $november = (new BalanceCalculator)->forMonth(2026, 11, collect([$this->anna]))[$this->anna->id];
        $this->assertSame(4.5, $november['balance_prev']);
    }

    public function test_grid_payload_with_coverage_and_markers(): void
    {
        $roster = Roster::create(['year' => 2026, 'month' => 11, 'status' => RosterStatus::Published]);
        $ege = Location::where('code', 'EGE')->value('id');
        $koch = Employee::where('last_name', 'Koch')->first();

        // Monday 2 Nov: 1 early in MAIN, 1 early in EGE, 1 late
        $this->entry($roster, $this->anna, '2026-11-02', 'V1', ['swapped_with_employee_id' => $koch->id, 'changed_after_publish' => true]);
        $this->entry($roster, $this->sophie, '2026-11-02', 'V2', ['location_id' => $ege]);
        $this->entry($roster, $koch, '2026-11-02', 'S1', ['note' => 'Training']);

        $admin = User::where('email', 'admin@dialyse.test')->first();

        $this->actingAs($admin)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->component('roster/index')
            ->where('month', '2026-11')
            ->where('prevMonth', '2026-10')
            ->where('nextMonth', '2026-12')
            ->has('days', 30)
            ->where('days.0.weekday', 7) // 1 Nov 2026 is a Sunday
            ->where('roster.status', 'published')
            ->where('roster.changes_after_publish', 1)
            ->has('employees', 12)
            ->where('employees.0.name', 'Anna Keller')
            ->where('employees.0.entries.1.swapped_with', 'Daniel Koch')
            ->where('employees.0.entries.1.changed', true)
            ->where('employees.0.entries.0', null)
            ->where('employees.8.entries.1.location', 'EGE') // Sophie: non-core 80 % comes after the 100 % people
            ->where('coverage.1.early', ['have' => 2, 'need' => 4])
            ->where('coverage.1.late', ['have' => 1, 'need' => 4])
            ->where('coverage.1.locations.1', ['location' => 'EGE', 'early' => ['have' => 1, 'need' => 2], 'late' => ['have' => 0, 'need' => 2]])
            ->where('coverage.0.early.need', 0) // Sunday closed
            ->where('canManage', true));
    }

    public function test_rows_are_ordered_core_first_then_by_employment(): void
    {
        Roster::create(['year' => 2026, 'month' => 11]);
        $admin = User::where('email', 'admin@dialyse.test')->first();

        $this->actingAs($admin)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('employees', fn ($rows) => collect($rows)->map(fn ($r) => ($r['is_core'] ? '*' : '').$r['employment_pct'])->all() === [
                '*100', '*100', '*100', '*100', '*80', '100', '100', '100', '80', '80', '50', '30',
            ]));
    }

    public function test_month_without_roster_and_invalid_month(): void
    {
        $doctor = User::where('email', 'doctor@dialyse.test')->first();

        $this->actingAs($doctor)->get('/roster?month=2027-02')->assertInertia(fn (Assert $page) => $page
            ->where('roster', null)
            ->has('days', 28)
            ->where('employees', [])
            ->where('canManage', false));

        $this->actingAs($doctor)->get('/roster?month=garbage')->assertInertia(fn (Assert $page) => $page
            ->where('month', now()->format('Y-m')));
    }
}
