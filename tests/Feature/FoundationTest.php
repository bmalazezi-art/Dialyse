<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\StaffingRule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_admin_can_log_in(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->post('/login', ['email' => 'admin@dialyse.test', 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs(User::where('email', 'admin@dialyse.test')->first());
        $this->assertSame(UserRole::Admin, auth()->user()->role);
    }

    public function test_seed_creates_staff_linked_to_users(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(12, Employee::count());
        $this->assertSame(5, Employee::where('is_core', true)->count());
        $this->assertTrue(Employee::whereNull('user_id')->doesntExist());
    }

    public function test_ege_rules_match_the_unit(): void
    {
        $this->seed(DatabaseSeeder::class);

        $ege = fn (int $weekday, string $group) => StaffingRule::whereHas('location', fn ($q) => $q->where('code', 'EGE'))
            ->where('weekday', $weekday)->where('shift_group', $group)->value('required');

        foreach ([1, 3, 5] as $day) {
            $this->assertSame(2, $ege($day, 'early'));
            $this->assertSame(2, $ege($day, 'late'));
        }
        foreach ([2, 4, 6] as $day) {
            $this->assertSame(2, $ege($day, 'early'));
            $this->assertNull($ege($day, 'late'));
        }
    }

    public function test_translations_follow_the_user_locale(): void
    {
        $user = User::factory()->create(['locale' => 'de']);

        $this->actingAs($user)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'de')
            ->where('translations', fn ($t) => $t['nav.roster'] === 'Dienstplan'));

        $user->update(['locale' => 'en']);

        $this->actingAs($user)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'en')
            ->where('translations', fn ($t) => $t['nav.roster'] === 'Roster'));
    }
}
