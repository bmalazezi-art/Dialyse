<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Local demo team: 34 FICTIONAL employees (no real staff data in the code base).
 * Structure mirrors a real dialysis unit: 5 core people, mostly 100 % nurses,
 * some part-timers (80/70/50/30 %) and 4 trainees.
 *
 * Local development only: every account uses the password "password".
 * Email = first.last@dialyse.test (umlauts without dots).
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

        // [first, last, role, employment %, core, can work EGE] – all names are invented
        $staff = [
            // core staff (key experienced people)
            ['Katrin', 'Albrecht', 'nurse', 100, true, true],
            ['Murat', 'Demir', 'nurse', 100, true, true],
            ['Jana', 'Lehmann', 'nurse', 100, true, true],
            ['Florian', 'Becker', 'nurse', 100, true, true],
            ['Svenja', 'Krüger', 'nurse', 100, true, true],
            // 100 %
            ['Emre', 'Yıldız', 'nurse', 100, false, true],
            ['Lukas', 'Brandl', 'nurse', 100, false, false],
            ['Ana', 'Petrović', 'nurse', 100, false, true],
            ['Elif', 'Aydın', 'nurse', 100, false, true],
            ['Tobias', 'Brandt', 'nurse', 100, false, true],
            ['Mira', 'Kovač', 'nurse', 100, false, true],
            ['Stefan', 'Wolff', 'nurse', 100, false, true],
            ['Leonie', 'Hartung', 'nurse', 100, false, true],
            ['Arben', 'Rexhepi', 'nurse', 100, false, true],
            ['Nicole', 'Seidel', 'nurse', 100, false, false],
            ['Dennis', 'Kraus', 'nurse', 100, false, true],
            ['Aylin', 'Şahin', 'nurse', 100, false, false],
            // part-time
            ['Monika', 'Engel', 'nurse', 80, false, true],
            ['Patrick', 'Lorenz', 'nurse', 80, false, true],
            ['Vesna', 'Marić', 'nurse', 80, false, false],
            ['Katharina', 'Roth', 'nurse', 80, false, true],
            ['Daniel', 'Vogel', 'nurse', 80, false, false],
            ['Fatima', 'Haddad', 'nurse', 60, false, true],
            ['Sabine', 'Vogt', 'nurse', 70, false, true], // always planned in the EGE (see $egeOnly)
            ['Claudia', 'Busch', 'nurse', 70, false, true],
            ['Rina', 'Berisha', 'nurse', 70, false, true],
            ['Heike', 'Sommer', 'nurse', 50, false, true],
            ['Oliver', 'Graf', 'nurse', 50, false, false],
            ['Selin', 'Kaya', 'nurse', 50, false, true],
            ['Ursula', 'Franke', 'nurse', 30, false, false],
            // trainees (Azubis)
            ['Lena', 'Pohl', 'trainee', 100, false, false],
            ['Jonas', 'Ziegler', 'trainee', 100, false, false],
            ['Dilara', 'Öztürk', 'trainee', 100, false, false],
            ['Finn', 'Haas', 'trainee', 100, false, false],
        ];

        // people who only ever work in the EGE
        $egeOnly = ['Sabine Vogt'];
        // qualified for peritoneal dialysis (EGE on Tue / Thu / Sat)
        $pd = ['Sabine Vogt', 'Elif Aydın', 'Arben Rexhepi', 'Monika Engel', 'Rina Berisha', 'Heike Sommer', 'Svenja Krüger', 'Ana Petrović'];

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
                'can_lead' => $core && $role === 'nurse', // Schichtleitung: core nurses
                'can_work_ege' => $ege,
                'ege_only' => in_array("$first $last", $egeOnly, true),
                'can_do_pd' => in_array("$first $last", $pd, true),
                'vacation_days_per_year' => round(30 * $pct / 100, 1),
                'sort' => $i,
            ]);
        }
    }
}
