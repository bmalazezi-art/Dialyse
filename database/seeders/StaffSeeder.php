<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Staff of the dialysis unit, taken from the paper roster (November 2026).
 * Spellings were read from handwriting – check them on the Employees screen.
 *
 * Local development only: every account uses the password "password".
 * Email = first.last@dialyse.test (umlauts without dots, e.g. monika.engel@dialyse.test).
 */
class StaffSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        User::updateOrCreate(['email' => 'admin@dialyse.test'], [
            'name' => 'Stationsleitung', 'role' => UserRole::Admin, 'locale' => 'de', 'password' => $password, 'email_verified_at' => now(), 'activated_at' => now(),
        ]);
        User::updateOrCreate(['email' => 'doctor@dialyse.test'], [
            'name' => 'Arzt Demo', 'role' => UserRole::Doctor, 'locale' => 'de', 'password' => $password, 'email_verified_at' => now(), 'activated_at' => now(),
        ]);

        // [first, last, role, employment %, core, can work EGE]
        $staff = [
            // core staff (3 key people)
            ['Katrin', 'Albrecht', 'nurse', 70, true, true],
            ['Murat', 'Demir', 'nurse', 100, true, true],
            ['Sabine', 'Vogt', 'nurse', 100, true, true], // % to confirm
            // order of the paper roster
            ['Jana', 'Lehmann', 'nurse', 100, false, true],
            ['Elif', 'Aydin', 'nurse', 100, false, true],
            ['Tobias', 'Brandt', 'nurse', 100, false, true],
            ['Mira', 'Kovac', 'nurse', 100, false, true],
            ['Stefan', 'Wolff', 'nurse', 100, false, true],
            ['Leonie', 'Hartung', 'nurse', 100, false, true],
            ['Arben', 'Rexhepi', 'nurse', 100, false, true],
            ['Nicole', 'Seidel', 'nurse', 100, false, true],
            ['Dilara', 'Ozturk', 'trainee', 100, false, false],
            ['Jonas', 'Ziegler', 'trainee', 100, false, false],
            ['Finn', 'Haas', 'trainee', 100, false, false],
            ['Monika', 'Engel', 'nurse', 80, false, true],
        ];

        foreach ($staff as $i => [$first, $last, $role, $pct, $core, $ege]) {
            $user = User::updateOrCreate(['email' => Str::slug("$first $last", '.').'@dialyse.test'], [
                'name' => "$first $last", 'role' => UserRole::Staff, 'locale' => 'de', 'password' => $password, 'email_verified_at' => now(), 'activated_at' => now(),
            ]);

            Employee::updateOrCreate(['user_id' => $user->id], [
                'first_name' => $first,
                'last_name' => $last,
                'role' => $role,
                'employment_pct' => $pct,
                'is_core' => $core,
                'can_work_ege' => $ege,
                'vacation_days_per_year' => round(30 * $pct / 100, 1),
                'sort' => $i,
            ]);
        }
    }
}
