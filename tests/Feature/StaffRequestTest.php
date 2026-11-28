<?php

namespace Tests\Feature;

use App\Enums\RosterStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $annaUser;

    private Employee $anna;

    private Employee $daniel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-10 09:00:00');
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
        $this->annaUser = User::where('email', 'anna.keller@dialyse.test')->first();
        $this->anna = $this->annaUser->employee;
        $this->daniel = Employee::where('last_name', 'Koch')->first();
    }

    private function code(string $code): int
    {
        return ShiftCode::where('code', $code)->value('id');
    }

    private function submit(array $data)
    {
        return $this->actingAs($this->annaUser)->post('/requests', $data);
    }

    public function test_staff_submits_and_withdraws_requests(): void
    {
        $this->submit(['type' => 'vacation', 'start_date' => '2026-12-21', 'end_date' => '2026-12-31', 'message' => 'Christmas'])
            ->assertSessionHasNoErrors();
        $request = StaffRequest::first();
        $this->assertSame('open', $request->status->value);
        $this->assertSame($this->anna->id, $request->employee_id);

        // overlapping open request is refused
        $this->submit(['type' => 'wish_off', 'start_date' => '2026-12-24'])->assertSessionHasErrors('start_date');

        $this->actingAs($this->annaUser)->delete("/requests/{$request->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($request);
    }

    public function test_request_validation(): void
    {
        $this->submit(['type' => 'wish_off', 'start_date' => '2026-11-01'])->assertSessionHasErrors('start_date'); // past
        $this->submit(['type' => 'wish_work', 'start_date' => '2026-11-20'])->assertSessionHasErrors('shift_code_id');
        $this->submit(['type' => 'wish_work', 'start_date' => '2026-11-20', 'shift_code_id' => $this->code('U')])->assertSessionHasErrors('shift_code_id');
        $this->submit(['type' => 'swap', 'start_date' => '2026-11-20', 'swap_with_employee_id' => $this->anna->id])->assertSessionHasErrors('swap_with_employee_id');
        $this->submit(['type' => 'vacation', 'start_date' => '2026-11-20', 'end_date' => '2027-01-31'])->assertSessionHasErrors('end_date');
    }

    public function test_at_most_two_wish_days_off_per_month(): void
    {
        $this->submit(['type' => 'wish_off', 'start_date' => '2026-12-04'])->assertSessionHasNoErrors();
        $this->submit(['type' => 'wish_off', 'start_date' => '2026-12-11'])->assertSessionHasNoErrors();
        // a third day in December is refused, January is fine
        $this->submit(['type' => 'wish_off', 'start_date' => '2026-12-18'])->assertSessionHasErrors('end_date');
        $this->submit(['type' => 'wish_off', 'start_date' => '2027-01-08', 'end_date' => '2027-01-09'])->assertSessionHasNoErrors();
        $this->submit(['type' => 'wish_off', 'start_date' => '2027-01-15'])->assertSessionHasErrors('end_date');
        $this->assertSame(3, StaffRequest::count());
    }

    public function test_generate_lists_and_approves_selected_wishes(): void
    {
        $this->submit(['type' => 'wish_off', 'start_date' => '2026-12-04'])->assertSessionHasNoErrors();
        $this->actingAs($this->daniel->user)->post('/requests', ['type' => 'wish_off', 'start_date' => '2026-12-05'])->assertSessionHasNoErrors();
        [$annaWish, $danielWish] = StaffRequest::orderBy('id')->get();
        $roster = Roster::create(['year' => 2026, 'month' => 12]);

        $this->actingAs($this->admin)->get('/roster?month=2026-12')
            ->assertInertia(fn (Assert $page) => $page->has('openWishes', 2)->where('openWishes.0.employee', 'Anna Keller'));

        config(['dialyse.planner_attempts' => 2]);
        $this->actingAs($this->admin)->post(route('roster.generate', $roster), ['mode' => 'replace', 'approve' => [$annaWish->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame('approved', $annaWish->fresh()->status->value);
        $this->assertSame('open', $danielWish->fresh()->status->value);
        $cell = RosterEntry::where(['employee_id' => $this->anna->id, 'date' => '2026-12-04'])->first();
        $this->assertSame('F', $cell->shiftCode->code);
        $this->assertTrue($cell->locked);
    }

    public function test_admin_enters_paper_wishes_and_generate_keeps_the_shift(): void
    {
        $roster = Roster::create(['year' => 2026, 'month' => 12]);

        // "Anna: early on the 9th" and "Daniel: off 11.–12."
        $this->actingAs($this->admin)->post(route('roster.wishes.store', $roster), ['employee_ids' => [$this->anna->id], 'option' => 'early', 'start_date' => '2026-12-09'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('roster.wishes.store', $roster), ['employee_ids' => [$this->daniel->id], 'option' => 'off', 'start_date' => '2026-12-11', 'end_date' => '2026-12-12'])
            ->assertSessionHasNoErrors();
        // outside the month is refused, staff cannot use the admin route
        $this->actingAs($this->admin)->post(route('roster.wishes.store', $roster), ['employee_ids' => [$this->anna->id], 'option' => 'off', 'start_date' => '2027-01-02'])
            ->assertSessionHasErrors('start_date');
        // no shifts on Sundays
        $this->actingAs($this->admin)->post(route('roster.wishes.store', $roster), ['employee_ids' => [$this->anna->id], 'option' => 'early', 'start_date' => '2026-12-20'])
            ->assertSessionHasErrors('start_date');
        $this->actingAs($this->annaUser)->post(route('roster.wishes.store', $roster), ['employee_ids' => [$this->anna->id], 'option' => 'off', 'start_date' => '2026-12-02'])
            ->assertForbidden();

        $ids = StaffRequest::where('status', 'open')->pluck('id')->all();
        $this->assertCount(2, $ids);

        config(['dialyse.planner_attempts' => 2]);
        $this->actingAs($this->admin)->post(route('roster.generate', $roster), ['mode' => 'replace', 'approve' => $ids])->assertSessionHasNoErrors();

        $early = RosterEntry::with('shiftCode')->where(['employee_id' => $this->anna->id, 'date' => '2026-12-09'])->first();
        $this->assertSame('early', $early->shiftCode->group->value);
        $this->assertTrue($early->locked);
        $off = RosterEntry::with('shiftCode')->where('employee_id', $this->daniel->id)->whereIn('date', ['2026-12-11', '2026-12-12'])->get();
        $this->assertSame(['F', 'F'], $off->pluck('shiftCode.code')->all());

        // a wish entered by mistake can be removed while open
        $this->actingAs($this->admin)->post(route('roster.wishes.store', $roster), ['employee_ids' => [$this->anna->id], 'option' => 'late', 'start_date' => '2026-12-15']);
        $wrong = StaffRequest::where('status', 'open')->first();
        $this->actingAs($this->admin)->delete(route('roster.wishes.destroy', [$roster, $wrong]))->assertRedirect();
        $this->assertNull($wrong->fresh());
    }

    public function test_others_cannot_withdraw_or_decide(): void
    {
        $this->submit(['type' => 'wish_off', 'start_date' => '2026-11-20']);
        $request = StaffRequest::first();
        $sophie = User::where('email', 'sophie.wagner@dialyse.test')->first();
        $doctor = User::where('email', 'doctor@dialyse.test')->first();

        $this->actingAs($sophie)->delete("/requests/{$request->id}")->assertForbidden();
        $this->actingAs($sophie)->post("/requests/{$request->id}/approve")->assertForbidden();
        $this->actingAs($doctor)->post('/requests', ['type' => 'wish_off', 'start_date' => '2026-11-20'])->assertForbidden();
        $this->actingAs($this->admin)->post('/requests', ['type' => 'wish_off', 'start_date' => '2026-11-20'])->assertForbidden();
    }

    public function test_approved_vacation_writes_locked_cells_and_creates_draft_roster(): void
    {
        // Mon 21 – Sun 27 Dec 2026, Christmas Day (Fri 25) and Boxing Day are holidays
        $this->submit(['type' => 'vacation', 'start_date' => '2026-12-21', 'end_date' => '2026-12-27']);
        $request = StaffRequest::first();

        $this->actingAs($this->admin)->post("/requests/{$request->id}/approve", ['comment' => 'Have a nice holiday'])->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame('approved', $request->status->value);
        $this->assertSame('Have a nice holiday', $request->admin_comment);
        $this->assertSame($this->admin->id, $request->decided_by);

        $roster = Roster::where(['year' => 2026, 'month' => 12])->first();
        $this->assertSame(RosterStatus::Draft, $roster->status);

        $codes = RosterEntry::with('shiftCode')->where('employee_id', $this->anna->id)->orderBy('date')->get()
            ->mapWithKeys(fn ($e) => [$e->date->day => $e->shiftCode->code.($e->locked ? '*' : '')])->all();
        // vacation from Monday: the Friday before is an early shift, the weekend before is free (all locked)
        $this->assertSame([18 => 'V1*', 19 => 'F*', 20 => 'F*', 21 => 'U*', 22 => 'U*', 23 => 'U*', 24 => 'U*', 25 => 'F*', 26 => 'F*', 27 => 'F*'], $codes);
        $this->assertTrue(AuditLog::where('action', 'StaffRequest.approved')->exists());
    }

    public function test_approved_wish_work_and_manual_change_unlocks(): void
    {
        $this->submit(['type' => 'wish_work', 'start_date' => '2026-11-20', 'shift_code_id' => $this->code('S2')]);
        $request = StaffRequest::first();
        $this->actingAs($this->admin)->post("/requests/{$request->id}/approve");

        $entry = RosterEntry::where('employee_id', $this->anna->id)->first();
        $this->assertSame($this->code('S2'), $entry->shift_code_id);
        $this->assertTrue($entry->locked);

        // the admin overrides it manually → no longer locked
        $roster = Roster::where(['year' => 2026, 'month' => 11])->first();
        $this->actingAs($this->admin)->put("/roster/{$roster->id}/cell", ['employee_id' => $this->anna->id, 'date' => '2026-11-20', 'shift_code_id' => $this->code('V1')]);
        $this->assertFalse($entry->fresh()->locked);
    }

    public function test_swap_request_and_rejection(): void
    {
        $roster = Roster::create(['year' => 2026, 'month' => 11, 'status' => RosterStatus::Published]);
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => $this->anna->id, 'date' => '2026-11-20', 'shift_code_id' => $this->code('V1')]);

        $this->submit(['type' => 'swap', 'start_date' => '2026-11-20', 'swap_with_employee_id' => $this->daniel->id]);
        $swap = StaffRequest::first();

        // Daniel has no entry yet → warning, approval fails
        $this->actingAs($this->admin)->get('/requests')->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'admin')
            ->where('requests.0.warnings.0.type', 'swap_missing'));
        $this->actingAs($this->admin)->post("/requests/{$swap->id}/approve")->assertSessionHasErrors('swap');
        $this->assertSame('open', $swap->fresh()->status->value);

        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => $this->daniel->id, 'date' => '2026-11-20', 'shift_code_id' => $this->code('S1')]);
        $this->actingAs($this->admin)->post("/requests/{$swap->id}/approve")->assertSessionHasNoErrors();

        $annaEntry = RosterEntry::where('employee_id', $this->anna->id)->first();
        $this->assertSame($this->code('S1'), $annaEntry->shift_code_id);
        $this->assertTrue($annaEntry->locked && $annaEntry->changed_after_publish);

        // rejection
        $this->submit(['type' => 'wish_off', 'start_date' => '2026-11-25']);
        $wish = StaffRequest::where('type', 'wish_off')->first();
        $this->actingAs($this->admin)->post("/requests/{$wish->id}/reject", ['comment' => 'Too few staff'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $wish->fresh()->status->value);
        $this->assertSame(1, RosterEntry::where('employee_id', $this->anna->id)->count());
    }

    public function test_inbox_warns_about_understaffing_and_vacation_balance(): void
    {
        $roster = Roster::create(['year' => 2026, 'month' => 11]);
        // Wed 25 Nov: Anna is one of the early shift, required early = 4 → off would leave 0/4
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => $this->anna->id, 'date' => '2026-11-25', 'shift_code_id' => $this->code('V1')]);
        $this->anna->update(['vacation_days_per_year' => 2]);

        $this->submit(['type' => 'vacation', 'start_date' => '2026-11-23', 'end_date' => '2026-11-27']);

        $this->actingAs($this->admin)->get('/requests')->assertInertia(fn (Assert $page) => $page
            ->where('counts.open', 1)
            ->where('counts.approved', 0)
            ->has('requests.0.current', 5)
            ->where('requests.0.current.2.mine.code', 'V1')     // Wed 25: early shift today …
            ->where('requests.0.current.2.after.code', 'U')     // … vacation after approval
            ->where('requests.0.vacation_days', 5)
            ->where('requests.0.warnings.0', ['type' => 'understaffed', 'date' => '2026-11-25', 'group' => 'early', 'have' => 0, 'need' => 4])
            ->where('requests.0.warnings.1', ['type' => 'vacation_exceeded', 'requested' => 5, 'left' => 2])
            ->where('openRequests', 1));
    }

    public function test_my_schedule_shows_only_published_months(): void
    {
        $roster = Roster::create(['year' => 2026, 'month' => 11]);
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => $this->anna->id, 'date' => '2026-11-12', 'shift_code_id' => $this->code('V1')]);
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => $this->daniel->id, 'date' => '2026-11-12', 'shift_code_id' => $this->code('V2')]);

        $this->actingAs($this->annaUser)->get('/my-schedule?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->component('schedule/mine')
            ->where('published', false)
            ->where('days', [])
            ->where('summary', null));

        $roster->update(['status' => RosterStatus::Published]);

        $this->actingAs($this->annaUser)->get('/my-schedule?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('published', true)
            ->where('firstWeekday', 7)
            ->has('days', 30)
            ->where('days.11.entry.code', 'V1')
            ->where('days.11.entry.starts_at', '06:00')
            ->where('days.11.coworkers.0.name', 'Daniel Koch')
            ->where('days.11.coworkers.0.room', 2)
            ->where('days.11.entry.room', 1)
            ->where('vacationTotal', 30)
            ->where('next.date', '2026-11-12')   // first shift from "today" (10 Nov) on
            ->where('next.code', 'V1')
            ->where('next.coworkers.0.name', 'Daniel Koch')
            ->where('summary.actual', 8)
            ->where('summary.target', 168)
            ->has('shiftOptions')
            ->has('colleagues', 11));
    }
}
