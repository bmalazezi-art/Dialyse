<?php

namespace Database\Seeders;

use App\Enums\RosterStatus;
use App\Models\Roster;
use App\Models\User;
use App\Services\Planner\RosterPlanner;
use App\Services\Roster\RosterEditor;
use Illuminate\Database\Seeder;

/**
 * Local development: November 2026 (published) and December 2026 (draft), both filled by the planner.
 */
class PlannedRosterSeeder extends Seeder
{
    public function run(RosterPlanner $planner, RosterEditor $editor): void
    {
        $admin = User::where('email', 'admin@dialyse.test')->first();

        foreach ([[2026, 11], [2026, 12]] as [$year, $month]) {
            $roster = Roster::updateOrCreate(['year' => $year, 'month' => $month], ['status' => RosterStatus::Draft]);
            $roster->entries()->delete();
            $result = $planner->generate($roster);
            $this->command?->info(sprintf('%04d-%02d: %d cells, %d problems', $year, $month, $result['created'], count($result['problems'])));
        }

        $editor->publish(Roster::where(['year' => 2026, 'month' => 11])->first(), $admin);
    }
}
