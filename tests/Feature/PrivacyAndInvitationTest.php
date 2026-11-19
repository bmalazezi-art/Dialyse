<?php

namespace Tests\Feature;

use App\Enums\RosterStatus;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use App\Notifications\InviteUser;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PrivacyAndInvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-12 08:00:00');
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@dialyse.test')->first();
        $this->doctor = User::where('email', 'doctor@dialyse.test')->first();
    }

    private function publishedRosterWithSickDay(): void
    {
        $roster = Roster::create(['year' => 2026, 'month' => 11, 'status' => RosterStatus::Published]);
        $code = fn ($c) => ShiftCode::where('code', $c)->value('id');
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => Employee::where('last_name', 'Keller')->value('id'),
            'date' => '2026-11-12', 'shift_code_id' => $code('K'), 'note' => 'Flu, doctor certificate']);
        RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => Employee::where('last_name', 'Koch')->value('id'),
            'date' => '2026-11-12', 'shift_code_id' => $code('V1'), 'extra_hours' => 1, 'extra_reason' => 'Personal reason']);
    }

    public function test_doctor_sees_absent_instead_of_sick_and_no_balances_or_notes(): void
    {
        $this->publishedRosterWithSickDay();

        $this->actingAs($this->doctor)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('showBalances', false)
            ->where('employees.0.name', 'Anna Keller')
            ->where('employees.0.entries.11.code_id', 0)
            ->where('employees.0.entries.11.note', null)
            ->where('employees.0.balance_new', null)
            ->where('employees.0.actual', null)
            ->where('codes', fn ($codes) => collect($codes)->pluck('code')->contains('AB') && ! collect($codes)->pluck('code')->contains('K'))
            ->where('employees.2.entries.11.extra_reason', null));

        $this->actingAs($this->doctor)->get('/today')->assertInertia(fn (Assert $page) => $page
            ->where('absent.0.code', 'AB')
            ->where('absent.0.label', 'Absent'));

        // the admin still sees everything
        $this->actingAs($this->admin)->get('/roster?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('showBalances', true)
            ->where('employees.0.entries.11.note', 'Flu, doctor certificate')
            ->whereNot('employees.0.balance_new', null));
        $this->actingAs($this->admin)->get('/today')->assertInertia(fn (Assert $page) => $page->where('absent.0.code', 'K'));
    }

    public function test_doctor_export_is_redacted(): void
    {
        $this->publishedRosterWithSickDay();

        $response = $this->actingAs($this->doctor)->get('/roster/export?month=2026-11&format=xlsx')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame('AB', $sheet->getCell('O5')->getValue());
        $this->assertNull($sheet->getCell('AH4')->getValue()); // no IST column
        $this->assertNull($sheet->getComment('O5')->getText()->getPlainText() ?: null);

        $this->actingAs($this->doctor)->get('/roster/export?month=2026-11&format=pdf')->assertOk();
    }

    public function test_admin_invites_new_person_who_sets_own_password(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)->post('/employees', [
            'first_name' => 'Eva', 'last_name' => 'Lorenz', 'email' => 'eva.lorenz@dialyse.test', 'access_role' => 'staff',
            'send_invite' => true, 'in_roster' => true, 'role' => 'nurse', 'employment_pct' => 70, 'vacation_days_per_year' => 21,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $eva = User::where('email', 'eva.lorenz@dialyse.test')->first();
        $this->assertNotNull($eva->invited_at);
        $this->assertNull($eva->activated_at);

        $this->actingAs($this->admin)->get('/employees')->assertInertia(fn (Assert $page) => $page
            ->where('members', fn ($members) => collect($members)->firstWhere('email', 'eva.lorenz@dialyse.test')['account_status'] === 'invited'));

        $token = null;
        Notification::assertSentTo($eva, InviteUser::class, function (InviteUser $n) use ($eva, &$token) {
            $url = $n->toMail($eva)->actionUrl;
            preg_match('#/invitation/([^?]+)#', $url, $m);
            $token = $m[1];

            return str_contains($url, 'email=eva.lorenz');
        });

        auth()->logout();
        $this->get("/invitation/{$token}?email=eva.lorenz@dialyse.test")->assertInertia(fn (Assert $page) => $page
            ->component('auth/accept-invitation')->where('name', 'Eva Lorenz')->where('locale', 'de'));

        // still valid after 6 days
        $this->travel(6)->days();
        $this->post('/invitation', ['token' => $token, 'email' => 'eva.lorenz@dialyse.test', 'password' => 'my-own-pass', 'password_confirmation' => 'my-own-pass'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($eva);
        $eva->refresh();
        $this->assertTrue(Hash::check('my-own-pass', $eva->password));
        $this->assertNotNull($eva->activated_at);
    }

    public function test_invalid_or_expired_invitation(): void
    {
        $user = User::where('email', 'anna.keller@dialyse.test')->first();
        $token = Password::broker('invites')->createToken($user);

        $this->travel(8)->days();
        $this->post('/invitation', ['token' => $token, 'email' => $user->email, 'password' => 'whatever1', 'password_confirmation' => 'whatever1'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_resends_invitation_and_password_is_required_without_invite(): void
    {
        Notification::fake();
        $anna = User::where('email', 'anna.keller@dialyse.test')->first();

        $this->actingAs($this->admin)->post("/employees/{$anna->id}/invite")->assertSessionHasNoErrors();
        Notification::assertSentTo($anna, InviteUser::class);

        $this->actingAs($this->admin)->post('/employees', [
            'first_name' => 'No', 'last_name' => 'Mail', 'email' => 'no.mail@dialyse.test', 'access_role' => 'doctor',
            'send_invite' => false, 'in_roster' => false,
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->doctor)->post("/employees/{$anna->id}/invite")->assertForbidden();
    }
}
