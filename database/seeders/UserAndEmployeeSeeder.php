<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fictional team used by the automated tests (same people as in the Figma design).
 * All demo accounts use the password "password" – local development only.
 */
class UserAndEmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        User::updateOrCreate(['email' => 'admin@dialyse.test'], [
            'name' => 'Petra Lang', 'role' => UserRole::Admin, 'password' => $password, 'email_verified_at' => now(), 'activated_at' => now(),
        ]);
        User::updateOrCreate(['email' => 'doctor@dialyse.test'], [
            'name' => 'Dr. Martin Roth', 'role' => UserRole::Doctor, 'password' => $password, 'email_verified_at' => now(), 'activated_at' => now(),
        ]);

        // [first, last, role, employment %, core, can work EGE]
        $staff = [
            ['Anna', 'Keller', 'nurse', 100, true, true],
            ['Mehmet', 'Yılmaz', 'nurse', 100, true, true],
            ['Sophie', 'Wagner', 'nurse', 80, false, true],
            ['Lukas', 'Hartmann', 'trainee', 100, false, false],
            ['Julia', 'Schneider', 'nurse', 50, false, true],
            ['Daniel', 'Koch', 'nurse', 100, true, true],
            ['Maria', 'Hoffmann', 'nurse', 80, true, true],
            ['Jonas', 'Weber', 'trainee', 100, false, false],
            ['Nadine', 'Fischer', 'nurse', 30, false, false],
            ['Thomas', 'Becker', 'nurse', 100, true, true],
            ['Lea', 'Neumann', 'trainee', 100, false, false],
            ['Sarah', 'Bauer', 'nurse', 80, false, true],
        ];

        foreach ($staff as $i => [$first, $last, $role, $pct, $core, $ege]) {
            $email = Str::slug("$first $last", '.').'@dialyse.test';

            $user = User::updateOrCreate(['email' => $email], [
                'name' => "$first $last", 'role' => UserRole::Staff, 'password' => $password, 'email_verified_at' => now(), 'activated_at' => now(),
            ]);

            Employee::updateOrCreate(['user_id' => $user->id], [
                'first_name' => $first,
                'last_name' => $last,
                'role' => $role,
                'employment_pct' => $pct,
                'is_core' => $core,
                'can_lead' => $core && $role === 'nurse', // Schichtleitung: core nurses
                'can_work_ege' => $ege,
                'can_do_pd' => $ege, // test team: every EGE nurse is also PD-qualified
                'vacation_days_per_year' => round(30 * $pct / 100, 1),
                'sort' => $i,
            ]);
        }
    }
}
