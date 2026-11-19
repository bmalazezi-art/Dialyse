<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['role' => UserRole::from($role)]);

        if ($role === 'staff') {
            Employee::create(['user_id' => $user->id, 'first_name' => 'Test', 'last_name' => 'Staff']);
        }

        return $user;
    }

    /** @return array<string, array{string, string, int}> */
    public static function accessMatrix(): array
    {
        $pages = ['/today', '/roster', '/my-schedule', '/requests', '/employees', '/shift-codes', '/audit-log'];
        $allowed = [
            'admin' => ['/today', '/roster', '/requests', '/employees', '/shift-codes', '/audit-log'],
            'doctor' => ['/today', '/roster'],
            'staff' => ['/my-schedule', '/requests'],
        ];

        $cases = [];
        foreach ($allowed as $role => $ok) {
            foreach ($pages as $page) {
                $cases["$role $page"] = [$role, $page, in_array($page, $ok, true) ? 200 : 403];
            }
        }

        return $cases;
    }

    #[DataProvider('accessMatrix')]
    public function test_role_access(string $role, string $page, int $status): void
    {
        $this->actingAs($this->userWithRole($role))->get($page)->assertStatus($status);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/roster')->assertRedirect('/login');
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_dashboard_sends_each_role_to_its_start_page(): void
    {
        $this->actingAs($this->userWithRole('admin'))->get('/dashboard')->assertRedirect('/roster');
        $this->actingAs($this->userWithRole('doctor'))->get('/dashboard')->assertRedirect('/today');
        $this->actingAs($this->userWithRole('staff'))->get('/dashboard')->assertRedirect('/my-schedule');
    }

    public function test_abilities_are_shared_with_the_frontend(): void
    {
        $this->actingAs($this->userWithRole('doctor'))->get('/roster')->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.view-roster', true)
            ->where('auth.can.manage-roster', false)
            ->where('auth.can.submit-requests', false));

        $this->actingAs($this->userWithRole('staff'))->get('/requests')->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.submit-requests', true)
            ->where('auth.can.decide-requests', false));
    }

    public function test_registration_and_self_deletion_are_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();

        $this->actingAs($this->userWithRole('staff'))->delete('/settings/profile')->assertStatus(405);
    }

    public function test_user_can_switch_language(): void
    {
        $user = $this->userWithRole('staff');

        $this->actingAs($user)->patch('/settings/locale', ['locale' => 'de'])->assertRedirect();
        $this->assertSame('de', $user->fresh()->locale);

        $this->actingAs($user)->patch('/settings/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');
    }
}
