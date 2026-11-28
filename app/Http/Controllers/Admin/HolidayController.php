<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HolidayController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => [
                'required', 'date',
                // whereDate: works for MySQL DATE columns and SQLite (which stores a time part).
                fn ($attribute, $value, $fail) => Holiday::whereDate('date', $value)->exists() ? $fail(__('errors.holiday_exists')) : null,
            ],
            'name' => ['required', 'string', 'max:100'],
        ]);

        $holiday = Holiday::create($validated);
        Audit::created($holiday, "Holiday {$holiday->name} ({$holiday->date->toDateString()}) added");

        return back()->with('success', __('flash.saved'));
    }

    /** "Bundesweite Feiertage eintragen": the nine nationwide holidays of a year (missing ones only). */
    public function national(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100']])['year'];
        $added = \App\Support\GermanHolidays::ensure($year);

        return back()->with('success', __('flash.holidays_added', ['count' => $added, 'year' => $year]));
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();
        Audit::deleted($holiday, "Holiday {$holiday->name} ({$holiday->date->toDateString()}) removed");

        return back()->with('success', __('flash.deleted'));
    }
}
