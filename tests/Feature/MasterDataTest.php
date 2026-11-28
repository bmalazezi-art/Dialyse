<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Location;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffingRule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
    }

    private function memberPayload(array $overrides = []): array
    {
        return [
            'first_name' => 'Eva', 'last_name' => 'Lorenz', 'email' => 'eva.lorenz@dialyse.test',
            'access_role' => 'staff', 'password' => 'secret-pass', 'in_roster' => true,
            'role' => 'nurse', 'employment_pct' => 70, 'vacation_days_per_year' => 21,
            'opening_balance' => -3.5, 'is_core' => false, 'can_work_ege' => true, 'active' => true,
            ...$overrides,
        ];
    }

    public function test_employees_page_lists_everyone(): void
    {
        $this->actingAs($this->admin)->get('/employees')->assertInertia(fn (Assert $page) => $page
            ->component('employees/index')
            ->has('members', 14) // 12 staff + admin + doctor
            ->where('fullTimeWeeklyHours', 40));
    }

    public function test_admin_creates_roster_person_with_login(): void
    {
        $this->actingAs($this->admin)->post('/employees', $this->memberPayload())->assertSessionHasNoErrors();

        $user = User::where('email', 'eva.lorenz@dialyse.test')->first();
        $this->assertSame('Eva Lorenz', $user->name);
        $this->assertTrue(Hash::check('secret-pass', $user->password));
        $this->assertSame(70, $user->employee->employment_pct);
        $this->assertTrue($user->employee->can_work_ege);
        $this->assertEquals(-3.5, $user->employee->opening_balance);
        $this->assertTrue(AuditLog::where('action', 'Employee.created')->exists());
    }

    public function test_admin_creates_doctor_account_without_roster_row(): void
    {
        $this->actingAs($this->admin)->post('/employees', $this->memberPayload([
            'email' => 'dr.k@dialyse.test', 'access_role' => 'doctor', 'in_roster' => false,
            'role' => null, 'employment_pct' => null, 'vacation_days_per_year' => null,
        ]))->assertSessionHasNoErrors();

        $doctor = User::where('email', 'dr.k@dialyse.test')->first();
        $this->assertSame(UserRole::Doctor, $doctor->role);
        $this->assertNull($doctor->employee);
    }

    public function test_update_keeps_password_when_empty_and_logs_changes(): void
    {
        $anna = User::where('email', 'anna.keller@dialyse.test')->first();
        $hash = $anna->password;

        $this->actingAs($this->admin)->put("/employees/{$anna->id}", $this->memberPayload([
            'first_name' => 'Anna', 'last_name' => 'Keller', 'email' => $anna->email,
            'password' => '', 'employment_pct' => 80, 'is_core' => true,
        ]))->assertSessionHasNoErrors();

        $anna->refresh();
        $this->assertSame($hash, $anna->password);
        $this->assertSame(80, $anna->employee->employment_pct);

        $log = AuditLog::where('action', 'Employee.updated')->latest('id')->first();
        $this->assertSame(100, $log->old_values['employment_pct']);
        $this->assertSame(80, $log->new_values['employment_pct']);
    }

    public function test_validation_rules(): void
    {
        $this->actingAs($this->admin);

        $this->post('/employees', $this->memberPayload(['email' => 'anna.keller@dialyse.test']))->assertSessionHasErrors('email');
        $this->post('/employees', $this->memberPayload(['employment_pct' => 120]))->assertSessionHasErrors('employment_pct');
        $this->post('/employees', $this->memberPayload(['password' => '']))->assertSessionHasErrors('password');

        // Admin cannot demote themselves
        $this->put("/employees/{$this->admin->id}", $this->memberPayload([
            'email' => $this->admin->email, 'access_role' => 'staff', 'in_roster' => false, 'password' => '',
        ]))->assertSessionHasErrors('access_role');

        // Roster people cannot be removed from the roster
        $anna = User::where('email', 'anna.keller@dialyse.test')->first();
        $this->put("/employees/{$anna->id}", $this->memberPayload(['email' => $anna->email, 'in_roster' => false, 'password' => '']))
            ->assertSessionHasErrors('in_roster');
    }

    public function test_shift_code_crud(): void
    {
        $this->actingAs($this->admin);

        $this->post('/shift-codes', [
            'code' => 'n1', 'label' => 'Night', 'color' => '#334455', 'group' => 'late',
            'starts_at' => '22:00', 'ends_at' => '06:15', 'hours' => 8, 'counts_as_work' => true, 'active' => true,
        ])->assertSessionHasNoErrors();

        $code = ShiftCode::where('code', 'N1')->firstOrFail(); // upper-cased

        $this->put("/shift-codes/{$code->id}", [...$code->only('code', 'color', 'group', 'hours'), 'label' => 'Night shift', 'group' => 'late', 'starts_at' => null, 'ends_at' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame('Night shift', $code->fresh()->label);

        $this->post('/shift-codes', ['code' => 'V1', 'label' => 'x', 'color' => '#000000', 'group' => 'early', 'hours' => 8])
            ->assertSessionHasErrors('code');
        $this->post('/shift-codes', ['code' => 'X', 'label' => 'x', 'color' => 'blue', 'group' => 'early', 'hours' => 8, 'starts_at' => '07:00'])
            ->assertSessionHasErrors(['color', 'ends_at']);

        $this->delete("/shift-codes/{$code->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($code);
    }

    public function test_shift_code_in_use_cannot_be_deleted(): void
    {
        $v1 = ShiftCode::where('code', 'V1')->first();
        $roster = Roster::create(['year' => 2026, 'month' => 12]);
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => Employee::first()->id, 'date' => '2026-12-01', 'shift_code_id' => $v1->id]);

        $this->actingAs($this->admin)->delete("/shift-codes/{$v1->id}")->assertSessionHasErrors('code');
        $this->assertModelExists($v1);
    }

    public function test_staffing_matrix_is_replaced(): void
    {
        $ege = Location::where('code', 'EGE')->first();

        $this->actingAs($this->admin)->put("/staffing-rules/{$ege->id}", ['rules' => [
            'early' => [2, 2, 2, 2, 2, 3, 0],
            'late' => [2, 0, 2, 0, 2, 0, 0],
        ]])->assertSessionHasNoErrors();

        $rules = StaffingRule::where('location_id', $ege->id);
        $this->assertSame(9, $rules->count()); // 6 early + 3 late
        $this->assertSame(3, StaffingRule::where(['location_id' => $ege->id, 'weekday' => 6, 'shift_group' => 'early'])->value('required'));
        $this->assertTrue(AuditLog::where('action', 'StaffingRule.updated')->exists());

        $this->put("/staffing-rules/{$ege->id}", ['rules' => ['early' => [1, 2, 3], 'late' => [0, 0, 0, 0, 0, 0, 0]]])
            ->assertSessionHasErrors('rules.early');
    }

    public function test_holidays_by_year(): void
    {
        $this->actingAs($this->admin);

        $this->post('/holidays', ['date' => '2026-11-01', 'name' => 'All Saints'])->assertSessionHasNoErrors();
        $this->post('/holidays', ['date' => '2026-11-01', 'name' => 'Dup'])->assertSessionHasErrors('date');

        $this->get('/shift-codes?year=2026')->assertInertia(fn (Assert $page) => $page
            ->where('year', 2026)
            ->has('holidays', 10)
            ->has('codes', 19) // 17 paper codes + B (Büro) + SLK
            ->has('locations', 3) // Station, EGE, SLK
            ->where('locations.1.rules.late', [2, 0, 2, 0, 2, 0, 0]));

        $holiday = Holiday::where('name', 'All Saints')->first();
        $this->delete("/holidays/{$holiday->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($holiday);
    }

    public function test_non_admins_cannot_write_master_data(): void
    {
        $staff = User::where('email', 'anna.keller@dialyse.test')->first();
        $doctor = User::where('email', 'doctor@dialyse.test')->first();

        foreach ([$staff, $doctor] as $user) {
            $this->actingAs($user)->post('/employees', $this->memberPayload())->assertForbidden();
            $this->actingAs($user)->post('/shift-codes', [])->assertForbidden();
            $this->actingAs($user)->post('/holidays', [])->assertForbidden();
            $this->actingAs($user)->put('/staffing-rules/1', [])->assertForbidden();
        }
    }
}
