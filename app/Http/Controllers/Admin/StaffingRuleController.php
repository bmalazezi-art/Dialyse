<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\StaffingRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffingRuleController extends Controller
{
    /** Replaces the whole week matrix of one location. 0 = nobody required (no rule). */
    public function update(Request $request, Location $location): RedirectResponse
    {
        $validated = $request->validate([
            'rules' => ['required', 'array:early,late'],
            'rules.early' => ['required', 'array', 'size:7'],
            'rules.late' => ['required', 'array', 'size:7'],
            'rules.*.*' => ['required', 'integer', 'min:0', 'max:20'],
        ]);

        DB::transaction(function () use ($location, $validated) {
            $old = $location->staffingRules()->get()
                ->map(fn ($rule) => "{$rule->shift_group->value}:{$rule->weekday}={$rule->required}")->sort()->values()->all();

            foreach ($validated['rules'] as $group => $counts) {
                foreach ($counts as $index => $required) {
                    $keys = ['location_id' => $location->id, 'weekday' => $index + 1, 'shift_group' => $group];
                    $required > 0
                        ? StaffingRule::updateOrCreate($keys, ['required' => $required])
                        : StaffingRule::where($keys)->delete();
                }
            }

            $new = $location->staffingRules()->get()
                ->map(fn ($rule) => "{$rule->shift_group->value}:{$rule->weekday}={$rule->required}")->sort()->values()->all();

            if ($old !== $new) {
                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'StaffingRule.updated',
                    'auditable_type' => $location->getMorphClass(),
                    'auditable_id' => $location->id,
                    'old_values' => $old,
                    'new_values' => $new,
                    'description' => "Minimum staffing for {$location->code} updated",
                ]);
            }
        });

        return back()->with('success', __('flash.saved'));
    }
}
