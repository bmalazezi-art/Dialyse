<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveShiftCodeRequest;
use App\Models\Holiday;
use App\Models\Location;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffRequest;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Shift codes" screen with three tabs: codes, minimum staffing, holidays.
 */
class ShiftCodeController extends Controller
{
    public function index(Request $request): Response
    {
        $year = (int) $request->integer('year', now()->year);

        return Inertia::render('shift-codes/index', [
            'codes' => ShiftCode::with('location')->orderBy('sort')->orderBy('code')->get()->map(fn (ShiftCode $code) => [
                'id' => $code->id,
                'code' => $code->code,
                'label' => $code->label,
                'color' => $code->color,
                'group' => $code->group->value,
                'starts_at' => $code->starts_at ? substr($code->starts_at, 0, 5) : null,
                'ends_at' => $code->ends_at ? substr($code->ends_at, 0, 5) : null,
                'hours' => (float) $code->hours,
                'counts_as_work' => $code->counts_as_work,
                'is_vacation' => $code->is_vacation,
                'confidential' => $code->confidential,
                'location' => $code->location?->code,
                'active' => $code->active,
                'in_use' => $this->inUse($code),
            ]),
            'locations' => Location::with('staffingRules')->orderBy('id')->get()->map(fn (Location $location) => [
                'id' => $location->id,
                'code' => $location->code,
                'name' => $location->name,
                // [group => [Mon..Sun]] – index 0 = Monday
                'rules' => collect(['early', 'late'])->mapWithKeys(fn ($group) => [
                    $group => collect(range(1, 7))->map(fn ($weekday) => $location->staffingRules
                        ->first(fn ($rule) => $rule->weekday === $weekday && $rule->shift_group->value === $group)?->required ?? 0)->all(),
                ]),
            ]),
            'year' => $year,
            'holidays' => Holiday::whereYear('date', $year)->orderBy('date')->get()
                ->map(fn (Holiday $holiday) => ['id' => $holiday->id, 'date' => $holiday->date->toDateString(), 'name' => $holiday->name]),
        ]);
    }

    public function store(SaveShiftCodeRequest $request): RedirectResponse
    {
        $code = ShiftCode::create([...$request->validated(), 'sort' => (ShiftCode::max('sort') ?? 0) + 1]);
        Audit::created($code, "Shift code {$code->code} created");

        return back()->with('success', __('flash.saved'));
    }

    public function update(SaveShiftCodeRequest $request, ShiftCode $shiftCode): RedirectResponse
    {
        $shiftCode->fill($request->validated())->save();
        Audit::updated($shiftCode, "Shift code {$shiftCode->code} updated");

        return back()->with('success', __('flash.saved'));
    }

    public function destroy(ShiftCode $shiftCode): RedirectResponse
    {
        if ($this->inUse($shiftCode)) {
            return back()->withErrors(['code' => __('errors.code_in_use')]);
        }

        $shiftCode->delete();
        Audit::deleted($shiftCode, "Shift code {$shiftCode->code} deleted");

        return back()->with('success', __('flash.deleted'));
    }

    private function inUse(ShiftCode $code): bool
    {
        return RosterEntry::where('shift_code_id', $code->id)->exists()
            || StaffRequest::where('shift_code_id', $code->id)->exists();
    }
}
