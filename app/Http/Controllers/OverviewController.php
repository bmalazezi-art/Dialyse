<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeRole;
use App\Enums\RosterStatus;
use App\Enums\ShiftGroup;
use App\Models\Holiday;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffingRule;
use App\Services\Roster\RosterMonthView;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Today" overview for doctors (and the admin): who works early / late today, who is absent,
 * and the next 7 days. Doctors only see published rosters.
 */
class OverviewController extends Controller
{
    public function index(Request $request): Response
    {
        $value = $request->query('date');
        $date = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            ? CarbonImmutable::parse($value)
            : CarbonImmutable::today();
        $publishedOnly = ! $request->user()->can('manage-roster');
        $masked = RosterMonthView::maskedCode();

        $until = $date->addDays(6);
        $entries = RosterEntry::with(['shiftCode.location', 'employee', 'location', 'roster'])
            ->whereBetween('date', [$date->toDateString(), $until->toDateString()])
            ->when($publishedOnly, fn ($q) => $q->whereHas('roster', fn ($r) => $r->where('status', RosterStatus::Published)))
            ->get()
            ->groupBy(fn (RosterEntry $e) => $e->date->toDateString());

        $holidays = Holiday::whereBetween('date', [$date->toDateString(), $until->toDateString()])->get()
            ->mapWithKeys(fn ($h) => [$h->date->toDateString() => $h->name]);

        $today = $entries->get($date->toDateString(), collect());

        // required staff per weekday and group, split by location (for the status tiles and week cards)
        $rules = StaffingRule::with('location')->get();
        $need = fn (CarbonImmutable $day, string $group, ?string $location = null) => (int) $rules
            ->where('weekday', $day->isoWeekday())
            ->filter(fn ($r) => $r->shift_group->value === $group && ($location === null || $r->location->code === $location))
            ->sum('required');

        return Inertia::render('overview/index', [
            'date' => $date->toDateString(),
            'prevDate' => $date->subDay()->toDateString(),
            'nextDate' => $date->addDay()->toDateString(),
            'holiday' => $holidays[$date->toDateString()] ?? null,
            'planned' => $today->isNotEmpty(),
            'shifts' => collect(['early', 'late'])->map(fn ($group) => [
                'group' => $group,
                ...$this->times($today, $group),
                'need' => $need($date, $group),
                'need_ege' => $need($date, $group, 'EGE'),
                'people' => $this->people($today, $group),
            ]),
            'absent' => $today
                ->filter(fn ($e) => in_array($e->shiftCode->group, [ShiftGroup::Absence, ShiftGroup::Training, ShiftGroup::Office], true))
                // doctors never see the reason of a confidential absence (e.g. sick)
                ->map(fn ($e) => $publishedOnly && $e->shiftCode->confidential
                    ? ['name' => $this->name($e), 'code' => $masked['code'], 'label' => $masked['label'], 'color' => $masked['color']]
                    : ['name' => $this->name($e), 'code' => $e->shiftCode->code, 'label' => $e->shiftCode->label, 'color' => $e->shiftCode->color])
                ->values(),
            'week' => collect(range(0, 6))->map(function ($offset) use ($date, $entries, $holidays, $need) {
                $day = $date->addDays($offset);
                $dayEntries = $entries->get($day->toDateString(), collect());

                return [
                    'date' => $day->toDateString(),
                    'weekday' => $day->isoWeekday(),
                    'holiday' => $holidays[$day->toDateString()] ?? null,
                    'need_early' => $need($day, 'early'),
                    'need_late' => $need($day, 'late'),
                    'early' => $this->people($dayEntries, 'early'),
                    'late' => $this->people($dayEntries, 'late'),
                ];
            }),
        ]);
    }

    /** @return list<array{name: string, short: string, code: string, color: string, location: ?string}> */
    private function people(Collection $entries, string $group): array
    {
        return $entries
            ->filter(fn (RosterEntry $e) => $e->shiftCode->group->value === $group)
            ->sortBy(fn (RosterEntry $e) => [$e->location?->code === 'EGE' ? 1 : 0, $e->shiftCode->code])
            ->map(fn (RosterEntry $e) => [
                'name' => $this->name($e),
                'short' => $e->employee->first_name.' '.mb_substr($e->employee->last_name, 0, 1).'.',
                'code' => $e->shiftCode->code,
                'color' => \App\Support\ShiftColors::for($e->shiftCode->code, $e->shiftCode->group->value, $e->shiftCode->color, $e->date->isoWeekday())['background'],
                'text' => \App\Support\ShiftColors::for($e->shiftCode->code, $e->shiftCode->group->value, $e->shiftCode->color, $e->date->isoWeekday())['text'],
                'location' => $e->location?->code ?? $e->shiftCode->location?->code,
                'core' => $e->employee->is_core,
                'trainee' => $e->employee->role === EmployeeRole::Trainee,
                // room number for main-unit codes (V1 → 1); null for EGE / other
                'room' => preg_match('/^[A-Z]+(\d)$/', $e->shiftCode->code, $m) ? (int) $m[1] : null,
            ])->values()->all();
    }

    /** @return array{starts_at: ?string, ends_at: ?string} */
    private function times(Collection $entries, string $group): array
    {
        $code = $entries->first(fn ($e) => $e->shiftCode->group->value === $group)?->shiftCode
            ?? ShiftCode::where('group', $group)->orderBy('sort')->first();

        return ['starts_at' => $code?->starts_at ? substr($code->starts_at, 0, 5) : null, 'ends_at' => $code?->ends_at ? substr($code->ends_at, 0, 5) : null];
    }

    private function name(RosterEntry $e): string
    {
        return "{$e->employee->first_name} {$e->employee->last_name}";
    }
}
