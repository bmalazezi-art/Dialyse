<?php

namespace Tests\Feature;

use App\Enums\RosterStatus;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ExportAndOverviewTest extends TestCase
{
    use RefreshDatabase;

    private Roster $roster;

    private User $admin;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-12 08:00:00');
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
        $this->doctor = User::where('email', 'doctor@dialyse.test')->first();

        $this->roster = Roster::create(['year' => 2026, 'month' => 11]);
        $code = fn ($c) => ShiftCode::where('code', $c)->value('id');
        $emp = fn ($last) => Employee::where('last_name', $last)->value('id');
        $ege = Location::where('code', 'EGE')->value('id');

        foreach ([
            ['Keller', 'V1', null, 'Training'], ['Wagner', 'V2', $ege, null], ['Koch', 'S1', null, null],
            ['Yılmaz', 'K', null, null], ['Hartmann', 'Sch', null, null],
        ] as [$last, $c, $loc, $note]) {
            RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $emp($last), 'date' => '2026-11-12',
                'shift_code_id' => $code($c), 'location_id' => $loc, 'note' => $note]);
        }
        RosterEntry::create(['roster_id' => $this->roster->id, 'employee_id' => $emp('Keller'), 'date' => '2026-11-13', 'shift_code_id' => $code('S2')]);
    }

    public function test_excel_export_matches_the_grid(): void
    {
        $response = $this->actingAs($this->admin)->get('/roster/export?month=2026-11&format=xlsx');
        $response->assertOk()->assertDownload('roster-2026-11.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertStringContainsString('November 2026', $sheet->getCell('A1')->getValue());
        $this->assertSame('Anna Keller', $sheet->getCell('A5')->getValue());
        // day 12 → column D + 11 = O
        $this->assertSame('V1', $sheet->getCell('O5')->getValue());
        // weekday colours: Thu 12 Nov → early green; Fri 13 Nov → late red
        $this->assertSame('16A34A', $sheet->getStyle('O5')->getFill()->getStartColor()->getRGB());
        $this->assertSame('DC2626', $sheet->getStyle('P5')->getFill()->getStartColor()->getRGB());
        $this->assertStringContainsString('Training', $sheet->getComment('O5')->getText()->getPlainText());
        $this->assertSame('S2', $sheet->getCell('P5')->getValue());
        $this->assertSame('Sophie Wagner', $sheet->getCell('A13')->getValue()); // core first, then by %
        $this->assertStringContainsString('EGE', $sheet->getComment('O13')->getText()->getPlainText());
        $this->assertSame(16.0, (float) $sheet->getCell('AH5')->getValue()); // IST: 2 shifts
    }

    public function test_pdf_export_in_german(): void
    {
        $this->admin->update(['locale' => 'de']);

        $this->actingAs($this->admin)->get('/roster/export?month=2026-11&format=pdf')
            ->assertOk()
            ->assertDownload('dienstplan-2026-11.pdf')
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_export_access(): void
    {
        $staff = User::where('email', 'anna.keller@dialyse.test')->first();

        $this->actingAs($staff)->get('/roster/export?month=2026-11&format=xlsx')->assertForbidden();
        $this->actingAs($this->doctor)->get('/roster/export?month=2026-11&format=xlsx')->assertNotFound(); // draft
        $this->actingAs($this->admin)->get('/roster/export?month=2027-03&format=pdf')->assertNotFound();    // no roster
        $this->actingAs($this->admin)->get('/roster/export?month=2026-11&format=doc')->assertSessionHasErrors('format');

        $this->roster->update(['status' => RosterStatus::Published]);
        $this->actingAs($this->doctor)->get('/roster/export?month=2026-11&format=xlsx')->assertOk();
    }

    public function test_doctors_only_see_published_rosters(): void
    {
        $this->actingAs($this->doctor)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('roster', null)->where('employees', []));
        $this->actingAs($this->doctor)->get('/today')->assertInertia(fn (Assert $page) => $page->where('planned', false));

        $this->roster->update(['status' => RosterStatus::Published]);
        $this->actingAs($this->doctor)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('roster.status', 'published'));
    }

    public function test_today_overview(): void
    {
        $this->roster->update(['status' => RosterStatus::Published]);

        $this->actingAs($this->doctor)->get('/today')->assertInertia(fn (Assert $page) => $page
            ->component('overview/index')
            ->where('date', '2026-11-12')
            ->where('planned', true)
            ->where('shifts.0.group', 'early')
            ->where('shifts.0.starts_at', '06:00')
            ->has('shifts.0.people', 2)
            ->where('shifts.0.people.0.name', 'Anna Keller') // main unit before EGE
            ->where('shifts.0.people.0.room', 1)
            ->where('shifts.0.people.0.trainee', false)
            ->where('shifts.0.need', 4)          // Thursday: 2 main + 2 EGE
            ->where('shifts.0.need_ege', 2)
            ->where('week.3.need_early', 0)      // Sunday closed
            ->where('shifts.0.people.1.location', 'EGE')
            ->where('shifts.1.people.0.name', 'Daniel Koch')
            ->where('absent', fn ($absent) => collect($absent)->pluck('code')->sort()->values()->all() === ['AB', 'Sch']) // sick is confidential
            ->has('week', 7)
            ->where('week.1.late.0.short', 'Anna K.'));

        $this->actingAs($this->doctor)->get('/today?date=2026-11-13')->assertInertia(fn (Assert $page) => $page
            ->where('date', '2026-11-13')
            ->where('prevDate', '2026-11-12'));
    }
}
