<?php

namespace App\Http\Controllers;

use App\Models\Roster;
use App\Models\RosterShareLink;
use App\Services\Roster\RosterMonthView;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Clean plan without the program around it:
 *  - "Druckansicht" for the office (all workers, legend, nothing else – for the wall or as PDF),
 *  - "Link für Mitarbeiter": the same view behind a secret link, without logging in, only published months.
 * Both never show hours / balances or notes, and sick days only as a neutral "AB" (like the doctors' view).
 */
class RosterPrintController extends Controller
{
    public function print(Request $request, RosterMonthView $view): Response
    {
        $month = $this->month($request->query('month'));
        $data = $view->build($month->year, $month->month);
        $canManage = $request->user()->can('manage-roster');
        if (! $canManage && ($data['roster']['status'] ?? null) !== 'published') {
            $data = $this->empty($data);
        }

        return Inertia::render('roster/print', [
            ...$this->clean($view, $data),
            'token' => null,
        ]);
    }

    public function shared(string $token, Request $request, RosterMonthView $view): Response
    {
        abort_unless(RosterShareLink::where('token', $token)->exists(), 404);

        // default: this month if published, else the latest published month
        $published = Roster::where('status', 'published')->orderByDesc('year')->orderByDesc('month')->get(['year', 'month'])
            ->map(fn ($r) => sprintf('%04d-%02d', $r->year, $r->month))->values();
        $month = $request->query('month');
        if (! is_string($month) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = $published->contains(now()->format('Y-m')) ? now()->format('Y-m') : ($published->first() ?? now()->format('Y-m'));
        }
        $m = $this->month($month);
        $data = $view->build($m->year, $m->month);
        if (($data['roster']['status'] ?? null) !== 'published') {
            $data = $this->empty($data);
        }

        return Inertia::render('roster/print', [
            ...$this->clean($view, $data),
            'token' => $token,
            // only months that are published can be opened from the link
            'prevMonth' => $published->first(fn ($p) => $p < $month),
            'nextMonth' => $published->reverse()->first(fn ($p) => $p > $month),
        ]);
    }

    /** Admin: create a new link (the old one stops working). */
    public function renewLink(Request $request): RedirectResponse
    {
        RosterShareLink::renew($request->user()->id);

        return back()->with('success', __('flash.share_link_renewed'));
    }

    /** Admin: switch the link off. */
    public function destroyLink(): RedirectResponse
    {
        RosterShareLink::query()->delete();

        return back()->with('success', __('flash.share_link_deleted'));
    }

    private function clean(RosterMonthView $view, array $data): array
    {
        $data = $view->redactForReadOnly($data);
        $data['employees'] = collect($data['employees'])->map(fn ($e) => collect($e)->only(['id', 'name', 'role', 'employment_pct', 'is_core', 'entries'])->all())->values();

        return collect($data)->only(['month', 'prevMonth', 'nextMonth', 'days', 'roster', 'employees', 'codes'])->all();
    }

    private function empty(array $data): array
    {
        return [...$data, 'roster' => null, 'employees' => [], 'coverage' => [], 'codes' => []];
    }

    private function month(mixed $value): CarbonImmutable
    {
        return is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)
            ? CarbonImmutable::create((int) $m[1], (int) $m[2], 1)
            : CarbonImmutable::now()->startOfMonth();
    }
}
