<?php

namespace App\Http\Controllers;

use App\Services\Roster\RosterMonthView;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RosterController extends Controller
{
    public function index(Request $request, RosterMonthView $view): Response
    {
        $month = $this->parseMonth($request->query('month'));

        return Inertia::render('roster/index', [
            ...$view->build($month->year, $month->month),
            'canManage' => $request->user()->can('manage-roster'),
        ]);
    }

    /** "2026-11" → first day of that month; invalid or missing → current month. */
    private function parseMonth(mixed $value): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1);
        }

        return CarbonImmutable::now()->startOfMonth();
    }
}
