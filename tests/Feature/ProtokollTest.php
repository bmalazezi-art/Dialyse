<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Roster;
use App\Models\ShiftCode;
use App\Models\StaffRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ProtokollTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Roster $roster;

    private Employee $anna;

    private Employee $daniel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-10 09:00:00');
        $this->seed(DatabaseSeeder::class);
        config(['dialyse.planner_attempts' => 2]);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
        $this->anna = Employee::where('last_name', 'Keller')->first();
        $this->daniel = Employee::where('last_name', 'Koch')->first();
        $this->roster = Roster::create(['year' => 2026, 'month' => 11]);
    }

    private function code(string $c): int
    {
        return ShiftCode::where('code', $c)->value('id');
    }

    private function putCell(Employee $e, string $date, array $data): void
    {
        $this->actingAs($this->admin)->put("/roster/{$this->roster->id}/cell", ['employee_id' => $e->id, 'date' => $date, ...$data])
            ->assertSessionHasNoErrors();
    }

    public function test_cell_rows_have_employee_day_chips_and_reason(): void
    {
        $this->putCell($this->anna, '2026-11-12', ['shift_code_id' => $this->code('V1')]);
        $this->putCell($this->anna, '2026-11-12', ['shift_code_id' => $this->code('S2'), 'extra_hours' => 1.25, 'extra_reason' => 'Overtime']);

        $this->actingAs($this->admin)->get('/audit-log')->assertInertia(fn (Assert $page) => $page
            ->component('audit-log/index')
            ->where('filters.area', 'roster')
            ->where('logs.total', 2)
            ->where('logs.data.0.employee', 'Anna Keller')
            ->where('logs.data.0.subject_date', '2026-11-12')
            ->where('logs.data.0.old_code', 'V1')
            ->where('logs.data.0.new_code', 'S2')
            ->where('logs.data.0.reason', 'extra_hours')
            ->where('logs.data.0.user', 'Petra Lang')
            ->where('logs.data.1.old_code', null)
            ->where('logs.data.1.reason', 'manual')
            ->where('codeColors.S2', '#C66D27'));
    }

    public function test_filters_by_month_person_and_area(): void
    {
        Roster::create(['year' => 2026, 'month' => 12]);
        $this->putCell($this->anna, '2026-11-12', ['shift_code_id' => $this->code('V1')]);
        $december = Roster::where('month', 12)->first();
        $this->actingAs($this->admin)->put("/roster/{$december->id}/cell", ['employee_id' => $this->daniel->id, 'date' => '2026-12-03', 'shift_code_id' => $this->code('V1')]);
        $this->actingAs($this->admin)->post('/holidays', ['date' => '2026-11-18', 'name' => 'Day of Prayer']);

        $total = fn (array $query) => $this->actingAs($this->admin)->get('/audit-log?'.http_build_query($query))->viewData('page')['props']['logs']['total'];

        $this->assertSame(2, $total([]));                                          // roster area (default)
        $this->assertSame(1, $total(['month' => '2026-11']));
        $this->assertSame(1, $total(['month' => '2026-12', 'employee' => $this->daniel->id]));
        $this->assertSame(0, $total(['month' => '2026-12', 'employee' => $this->anna->id]));
        $this->assertSame(1, $total(['area' => 'settings']));
        $this->assertSame(3, $total(['area' => 'all']));
    }

    public function test_request_approval_writes_reason_per_day(): void
    {
        $annaUser = User::where('email', 'anna.keller@dialyse.test')->first();
        $this->actingAs($annaUser)->post('/requests', ['type' => 'vacation', 'start_date' => '2026-11-16', 'end_date' => '2026-11-17']);
        $request = StaffRequest::first();
        $this->actingAs($this->admin)->post("/requests/{$request->id}/approve", ['comment' => 'OK']);

        $this->actingAs($this->admin)->get('/audit-log?employee='.$this->anna->id)->assertInertia(fn (Assert $page) => $page
            // Mon 16 – Tue 17: two vacation days + free weekend before (14, 15) + early shift on Fri 13
            ->where('logs.total', 5)
            ->where('logs.data.0.reason', 'request_vacation')
            ->where('logs.data.4.reason', 'request_vacation'));

        $this->actingAs($this->admin)->get('/audit-log?area=requests')->assertInertia(fn (Assert $page) => $page
            ->where('logs.data.0.reason', 'request_approved')
            ->where('logs.data.0.reason_params', ['type' => 'vacation', 'to' => '2026-11-17', 'comment' => 'OK'])
            ->where('logs.data.1.reason', 'request_open'));
    }

    public function test_generate_is_one_row(): void
    {
        $this->actingAs($this->admin)->post("/roster/{$this->roster->id}/generate", ['mode' => 'replace']);

        $this->actingAs($this->admin)->get('/audit-log?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('logs.total', 1)
            ->where('logs.data.0.reason', 'generated'));
    }

    public function test_export_follows_filters(): void
    {
        $this->putCell($this->anna, '2026-11-12', ['shift_code_id' => $this->code('V1')]);
        $this->putCell($this->daniel, '2026-11-13', ['shift_code_id' => $this->code('S1')]);
        $this->admin->update(['locale' => 'de']);

        $response = $this->actingAs($this->admin)->get('/audit-log/export?employee='.$this->daniel->id)
            ->assertOk()->assertDownload('protokoll-all.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame('Mitarbeiter', $sheet->getCell('C1')->getValue());
        $this->assertSame('Daniel Koch', $sheet->getCell('C2')->getValue());
        $this->assertSame('13.11.2026', $sheet->getCell('D2')->getValue());
        $this->assertSame('— → S1', $sheet->getCell('E2')->getValue());
        $this->assertSame('Manuell geändert', $sheet->getCell('F2')->getValue());
        $this->assertNull($sheet->getCell('C3')->getValue());

        $doctor = User::where('email', 'doctor@dialyse.test')->first();
        $this->actingAs($doctor)->get('/audit-log/export')->assertForbidden();
    }
}
