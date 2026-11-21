<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** With staff logins switched off (the current setup) only the admin signs in. */
class AdminOnlyLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['dialyse.staff_login' => false]);
    }

    public function test_only_the_admin_can_sign_in(): void
    {
        $this->post('/login', ['email' => 'admin@dialyse.test', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticated();
        $this->post('/logout');

        foreach (['doctor@dialyse.test', 'anna.keller@dialyse.test'] as $email) {
            $this->post('/login', ['email' => $email, 'password' => 'password'])->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }

    public function test_existing_staff_session_is_ended(): void
    {
        $staff = User::where('email', 'anna.keller@dialyse.test')->first();
        $this->actingAs($staff)->get('/my-schedule')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_adds_a_nurse_without_email_or_password(): void
    {
        Notification::fake();
        $admin = User::where('email', 'admin@dialyse.test')->first();

        $this->actingAs($admin)->post('/employees', [
            'first_name' => 'Test', 'last_name' => 'Person', 'access_role' => 'staff', 'send_invite' => true,
            'in_roster' => true, 'role' => 'nurse', 'employment_pct' => 80, 'vacation_days_per_year' => 24,
            'is_core' => false, 'can_work_ege' => false, 'active' => true,
        ])->assertSessionHasNoErrors();

        $employee = Employee::where('last_name', 'Person')->first();
        $this->assertNotNull($employee);
        $this->assertStringEndsWith('@kein-login.local', $employee->user->email);
        Notification::assertNothingSent();

        // a new admin still needs an email
        $this->actingAs($admin)->post('/employees', [
            'first_name' => 'Second', 'last_name' => 'Admin', 'access_role' => 'admin', 'password' => 'secret-password-1',
            'in_roster' => false,
        ])->assertSessionHasErrors('email');
    }
}
