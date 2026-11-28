<?php

namespace App\Services\Planner;

use App\Enums\EmployeeRole;
use App\Enums\ShiftGroup;
use App\Models\DayFlag;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HourPlan;
use App\Models\Location;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Services\Roster\ShiftLeads;
use App\Models\ShiftCode;
use App\Models\StaffingRule;
use App\Services\Roster\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Automatic roster generation (deterministic constraint heuristic, no AI service involved).
 *
 * Hard rules
 *  1. Fixed cells are never touched: locked cells (approved requests), absences, training and office (U, K, FB, B),
 *     and – in "fill empty" mode – every existing cell.
 *  2. Fill the minimum staffing per day / location / shift (staffing_rules).
 *  3. EGE only for employees with "can work in EGE" (never trainees); people marked "always EGE"
 *     are planned in the EGE only, never in the main unit. On peritoneal dialysis days (Tue / Thu / Sat)
 *     every EGE shift has at least one PD-qualified nurse – one is enough, the second place can be any
 *     EGE nurse (two PD nurses in one shift are avoided, so PD staff are spread).
 *  4. Every early and every late shift of a day gets at least one core staff member.
 *  5. At least 11 h rest between shifts (no early shift after a late shift).
 *  6. Shifts per calendar week ≤ the employment % allows (100 % → 5, 80 % → 4 …), so part-timers
 *     work evenly every week instead of 5 days one week and 0 the next.
 *  7. Everyone keeps at least 2 Saturdays per month off (config dialyse.saturdays_off_per_month).
 *  8. At most 2 trainees (Azubis) per shift (config dialyse.max_trainees_per_shift). In the main unit
 *     trainees are put into different rooms – the 1st into room 1, the 2nd into room 3 – each together
 *     with a qualified nurse; never two trainees in the same room.
 *  9. "Stunden abbauen" (hour plans): a person with a plan for this month gets fewer shifts
 *     (target − X hours, or at most X hours). Minimum staffing still wins if nobody else is free.
 * 10. Fixed days off every week (employee setting "feste freie Tage", e.g. every Monday): never planned then.
 * 11. Fixed office days every week (employee setting "feste Bürotage", e.g. every Monday): B is put there
 *     before planning (not over vacation, sickness, training or approved requests) and counts as a working day.
 * 12. SLK (other location, early shift only): only people marked for SLK work there – the regulars
 *     ("Immer in SLK", only ever planned there) first, stand-ins ("Kann in SLK arbeiten") when one of them is
 *     away. On Plasmapherese days (marked per day) SLK needs 3 people instead of 2.
 *
 * Soft goals (scored)
 *  - People who work together (employee setting "Arbeitet zusammen mit", e.g. a couple) get the same shift
 *    on the same day whenever the hard rules allow it – and so the same days off.
 *  - Holidays are shared fairly: on a public holiday (and 24.12. / 31.12.) whoever worked the fewest
 *    such days in the last 12 months (plus this month) goes first.
 *  - Shifts are shared fairly: whoever is furthest below their target hours (SOLL) gets the next one.
 *    Every shift gets exactly its minimum; extra people only with config dialyse.planner_top_up.
 *  - Late shifts and Saturdays are shared fairly relative to employment %.
 *  - Shifts come in short blocks (early→early) rather than zig-zag.
 *
 * Several randomised attempts are made; the plan with the fewest problems wins.
 */
class RosterPlanner
{
    public const MODE_REPLACE = 'replace';      // re-plan every non-fixed cell

    public const MODE_FILL_EMPTY = 'fill_empty'; // keep every existing cell, only fill empty days

    /** People per room in the main unit: 5 people → room 1: 2, room 2: 1, room 3: 2. Extra people go to the emptiest room. */
    private const ROOM_TARGETS = [2, 1, 2];

    /** @var Collection<int, Employee> */
    private Collection $employees;

    /** @var array<int, array<string, int>> day index => "location:group" => trainees (current attempt) */
    private array $traineesIn = [];

    private int $maxTrainees = 2;

    /** @var array<int, true> day index => public holiday or special day (24.12., 31.12.) */
    private array $holidayDays = [];

    /** @var array<int, int> employee => holiday shifts worked in the 12 months before this month */
    private array $pastHolidays = [];

    /** @var list<CarbonImmutable> */
    private array $days;

    /** @var array<int, list<array{location: int, group: string, required: int, ege: bool}>> day index => slots */
    private array $slots;

    /** @var array<int, array{core: bool, ege: bool, ege_only: bool, pd: bool, cap: int, pct: int, trainee: bool}> plain copies of hot employee attributes */
    private array $emp = [];

    /** @var array<string, bool> "prevCodeId:nextCodeId" => rest ok */
    private array $restCache = [];

    /** @var array<int, array<string, true>> day index => groups with staffing that day */
    private array $groupsByDay = [];

    /** @var array<int, array<int, array{code: ShiftCode, location: ?int}>> employee => day index => fixed cell */
    private array $fixed;

    /** @var array<int, int> employee => shifts to plan this month */
    private array $need;

    /** @var array<int, array<int, float>> employee => week index => target shifts */
    private array $weekTarget;

    /** @var array<int, int> day index => week index */
    private array $weekOf;

    private int $mainId;

    /** Saturday shifts one person may work this month (Saturdays minus the ones that must stay free). */
    private int $saturdayMax;

    private string $mode;

    private int $egeId;

    private int $slkId = -2;

    /** @var array<string, ShiftCode> group => representative code (for rest checks) */
    private array $groupCode;

    /** @var array<string, list<ShiftCode>> group => room codes in order (V1, V2, V3 …) */
    private array $roomCodes;

    /** @var array<int, array<string, list<ShiftCode>>> location => group => codes bound to that location (VEG, SEG) */
    private array $locationCodes = [];

    /** @return array{created: int, kept: int, problems: list<array<string, mixed>>, shortfall: array<string, int>} */
    public function generate(Roster $roster, string $mode = self::MODE_REPLACE): array
    {
        // Schichtleitung picked by the admin – kept if that person still works the same shift afterwards
        $manualLeads = RosterEntry::with('shiftCode')->where(['roster_id' => $roster->id, 'lead_manual' => true])->get()
            ->mapWithKeys(fn (RosterEntry $e) => [ShiftLeads::key($e) => $e->employee_id])->all();

        $this->placeOfficeDays($roster, $mode);
        $this->prepare($roster, $mode);

        $best = null;
        $attempts = max(1, (int) config('dialyse.planner_attempts'));
        $deadline = microtime(true) + (float) config('dialyse.planner_seconds', 4);
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            if ($attempt >= min(5, $attempts) && microtime(true) > $deadline) {
                break; // enough attempts within the time budget
            }
            mt_srand(1000 + $attempt);
            $plan = $this->attempt(jitter: $attempt === 0 ? 0.0 : 1.0);
            if ($best === null || $plan['score'] < $best['score']) {
                $best = $plan;
            }
        }
        mt_srand();

        $created = $this->write($roster, $mode, $best['assign']);
        // one Schichtleitung per shift and floor
        app(ShiftLeads::class)->assign($roster, null, $manualLeads);

        return [
            'created' => $created,
            'kept' => array_sum(array_map('count', $this->fixed)),
            'problems' => app(RosterChecker::class)->check($roster),
            'shortfall' => array_filter($best['shortfall']),
        ];
    }

    /* ------------------------------------------------------------------ setup */

    /**
     * "Feste Bürotage": put B on each person's office weekdays before planning. Never over vacation,
     * sickness, training, office or locked cells (approved requests); in "fill empty" mode only on empty days.
     * Public holidays are skipped.
     */
    private function placeOfficeDays(Roster $roster, string $mode): void
    {
        $office = ShiftCode::where('code', 'B')->where('active', true)->first();
        $people = Employee::where('active', true)->whereNotNull('office_weekdays')->get()->filter(fn (Employee $e) => ! empty($e->office_weekdays));
        if (! $office || $people->isEmpty()) {
            return;
        }
        $start = CarbonImmutable::create($roster->year, $roster->month, 1);
        $holidays = Holiday::whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->get()
            ->mapWithKeys(fn ($h) => [$h->date->toDateString() => true])->all();
        $existing = RosterEntry::with('shiftCode')->where('roster_id', $roster->id)->get()
            ->keyBy(fn (RosterEntry $e) => $e->employee_id.'|'.$e->date->toDateString());

        foreach ($people as $employee) {
            for ($d = $start; $d->month === $start->month; $d = $d->addDay()) {
                if (! $employee->isOfficeWeekday($d->isoWeekday()) || isset($holidays[$d->toDateString()])) {
                    continue;
                }
                $entry = $existing->get($employee->id.'|'.$d->toDateString());
                if (! $entry) {
                    RosterEntry::create(['roster_id' => $roster->id, 'employee_id' => $employee->id, 'date' => $d->toDateString(),
                        'shift_code_id' => $office->id, 'extra_hours' => 0, 'locked' => false]);

                    continue;
                }
                $keep = $mode === self::MODE_FILL_EMPTY
                    || $entry->locked
                    || in_array($entry->shiftCode->group, [ShiftGroup::Absence, ShiftGroup::Training, ShiftGroup::Office], true);
                if (! $keep) {
                    $entry->update(['shift_code_id' => $office->id, 'location_id' => null, 'is_lead' => false, 'lead_manual' => false]);
                }
            }
        }
    }

    private function prepare(Roster $roster, string $mode): void
    {
        $start = CarbonImmutable::create($roster->year, $roster->month, 1);
        $locations = Location::all();
        $this->mainId = $locations->firstWhere('code', 'MAIN')->id;
        $this->egeId = $locations->firstWhere('code', 'EGE')?->id ?? -1;
        $this->slkId = $locations->firstWhere('code', 'SLK')?->id ?? -2;

        $codes = ShiftCode::where('active', true)->orderBy('sort')->get();
        foreach (['early', 'late'] as $group) {
            $inGroup = $codes->filter(fn ($c) => $c->group->value === $group);
            // main unit: room codes without a fixed location (V1–V3 / S1–S3)
            $this->roomCodes[$group] = $inGroup->whereNull('location_id')->values()->all();
            $this->groupCode[$group] = $this->roomCodes[$group][0];
            // other locations: their own codes (VEG / SEG for EGE)
            foreach ($inGroup->whereNotNull('location_id')->groupBy('location_id') as $locationId => $locationCodes) {
                $this->locationCodes[$locationId][$group] = $locationCodes->values()->all();
            }
        }

        $this->mode = $mode;
        $this->maxTrainees = (int) config('dialyse.max_trainees_per_shift', 2);
        $this->days = [];
        $this->weekOf = [];
        $weekIndex = -1;
        $lastWeek = null;
        for ($d = $start; $d->month === $start->month; $d = $d->addDay()) {
            $i = count($this->days);
            $this->days[] = $d;
            $key = $d->startOfWeek()->toDateString();
            if ($key !== $lastWeek) {
                $weekIndex++;
                $lastWeek = $key;
            }
            $this->weekOf[$i] = $weekIndex;
        }

        $saturdays = count(array_filter($this->days, fn (CarbonImmutable $d) => $d->isSaturday()));
        $this->saturdayMax = max(0, $saturdays - (int) config('dialyse.saturdays_off_per_month'));

        $rules = StaffingRule::where('required', '>', 0)->get();
        $plasma = DayFlag::plasmapheresisDays($start, $start->endOfMonth());
        $this->slots = [];
        foreach ($this->days as $i => $d) {
            $this->slots[$i] = $rules->where('weekday', $d->isoWeekday())
                ->map(fn ($r) => ['location' => $r->location_id, 'group' => $r->shift_group->value,
                    // Plasmapherese day: SLK needs a 3rd person
                    'required' => $r->location_id === $this->slkId && isset($plasma[$d->toDateString()]) ? max($r->required, DayFlag::plasmapheresisStaff()) : $r->required,
                    'ege' => $r->location_id === $this->egeId,
                    'slk' => $r->location_id === $this->slkId,
                    'pd' => $r->location_id === $this->egeId && in_array($d->isoWeekday(), (array) config('dialyse.pd_weekdays'), true)])
                // SLK and EGE first (smallest pools), early before late
                ->sortBy(fn ($s) => ($s['slk'] ? 0 : ($s['ege'] ? 1 : 3)) + ($s['group'] === 'early' ? 0 : 1))
                ->values()->all();
            $this->groupsByDay[$i] = array_fill_keys(array_column($this->slots[$i], 'group'), true);
        }

        $this->employees = Employee::active()->orderBy('sort')->get()->keyBy('id');
        foreach ($this->employees as $id => $e) {
            $this->emp[$id] = [
                'core' => $e->is_core,
                'ege' => ($e->can_work_ege || $e->ege_only) && $e->role !== EmployeeRole::Trainee,
                'ege_only' => $e->ege_only && $e->role !== EmployeeRole::Trainee,
                'slk' => $e->canWorkSlk(),
                'slk_only' => $e->slk_only && $e->role !== EmployeeRole::Trainee,
                'pd' => $e->can_do_pd && $e->role !== EmployeeRole::Trainee,
                'cap' => Rules::weeklyCap($e->employment_pct),
                'pct' => $e->employment_pct,
                'trainee' => $e->role === EmployeeRole::Trainee,
                // fixed days off every week (ISO weekdays), e.g. [1] = every Monday
                'free' => array_fill_keys(array_map('intval', $e->free_weekdays ?? []), true),
                'partner' => $e->work_with_id,
            ];
        }
        $dayIndex = array_flip(array_map(fn ($d) => $d->toDateString(), $this->days));

        $this->fixed = [];
        $existing = RosterEntry::with('shiftCode')->where('roster_id', $roster->id)->get();
        foreach ($existing as $entry) {
            $keep = $mode === self::MODE_FILL_EMPTY
                || $entry->locked
                || in_array($entry->shiftCode->group, [ShiftGroup::Absence, ShiftGroup::Training, ShiftGroup::Office], true);
            if ($keep && isset($dayIndex[$entry->date->toDateString()])) {
                $this->fixed[$entry->employee_id][$dayIndex[$entry->date->toDateString()]] = [
                    'code' => $entry->shiftCode, 'location' => $entry->location_id ?? $entry->shiftCode->location_id, 'group' => $entry->shiftCode->group->value,
                    'id' => $entry->id,
                ];
            }
        }

        // Shifts each person should get: target hours minus hours already covered by fixed cells.
        $holidays = Holiday::whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->get()
            ->mapWithKeys(fn ($h) => [$h->date->toDateString() => true])->all();
        $shiftHours = max(1.0, (float) $this->groupCode['early']->hours);

        // holiday fairness: holidays in this month and holiday shifts worked in the last 12 months
        $special = (array) config('dialyse.special_days', ['12-24', '12-31']);
        $isHoliday = fn (CarbonImmutable $d, array $set) => isset($set[$d->toDateString()]) || in_array($d->format('m-d'), $special, true);
        $this->holidayDays = [];
        foreach ($this->days as $i => $d) {
            if ($isHoliday($d, $holidays)) {
                $this->holidayDays[$i] = true;
            }
        }
        $from = $start->subYear();
        $pastSet = Holiday::whereBetween('date', [$from->toDateString(), $start->subDay()->toDateString()])->get()
            ->mapWithKeys(fn ($h) => [$h->date->toDateString() => true])->all();
        $this->pastHolidays = RosterEntry::with('shiftCode')
            ->whereBetween('date', [$from->toDateString(), $start->subDay()->toDateString()])
            ->get()
            ->filter(fn ($e) => $this->isShift($e->shiftCode) && $isHoliday(CarbonImmutable::instance($e->date), $pastSet))
            ->countBy('employee_id')->all();
        $hourPlans = HourPlan::covering($start->year, $start->month)->get()->groupBy('employee_id');

        foreach ($this->employees as $employee) {
            $credited = 0.0;
            $unpaid = 0;
            foreach ($this->fixed[$employee->id] ?? [] as $i => $cell) {
                $credited += WorkTime::creditedHours($cell['code'], 0, $employee);
                if (WorkTime::reducesTarget($cell['code']) && $this->days[$i]->isWeekday() && ! isset($holidays[$this->days[$i]->toDateString()])) {
                    $unpaid++;
                }
            }
            $target = WorkTime::targetHours($employee, $start->year, $start->month, $holidays) - $unpaid * WorkTime::dailyHours($employee);
            foreach ($hourPlans->get($employee->id, collect()) as $plan) {
                $target = $plan->apply($target);
            }
            $this->need[$employee->id] = max(0, (int) round(($target - $credited) / $shiftHours));

            // Spread over weeks proportionally to the open days the person is still available.
            $available = [];
            foreach ($this->days as $i => $d) {
                $open = $employee->slk_only
                    ? collect($this->slots[$i])->contains(fn ($s) => $s['slk'])
                    : ($employee->ege_only
                    ? collect($this->slots[$i])->contains(fn ($s) => $s['ege'])
                    : $this->slots[$i] !== []);
                if ($open && ! isset($this->fixed[$employee->id][$i]) && ! $employee->isFreeWeekday($d->isoWeekday())) {
                    $available[$this->weekOf[$i]] = ($available[$this->weekOf[$i]] ?? 0) + 1;
                }
            }
            $total = max(1, array_sum($available));
            foreach ($available as $week => $count) {
                $this->weekTarget[$employee->id][$week] = $this->need[$employee->id] * $count / $total;
            }
        }
    }

    /* ---------------------------------------------------------------- attempt */

    /** @return array{assign: array<int, array<int, array{group: string, location: int}>>, score: float, shortfall: array<string, int>} */
    private function attempt(float $jitter): array
    {
        $assign = [];          // employee => day => [group, location]
        $count = [];           // employee => shifts planned
        $week = [];            // employee => week => shifts (incl. fixed shifts)
        $late = [];            // employee => late shifts
        $saturday = [];        // employee => saturday shifts
        $unfilled = 0;
        $noCore = 0;
        $onlyTrainees = 0;
        $noPd = 0;             // EGE shifts on PD days without a PD nurse (must never happen)
        $staffed = [];        // day => group => people (fixed + planned)
        $this->traineesIn = [];

        foreach ($this->employees as $id => $e) {
            $count[$id] = 0;
            $late[$id] = 0;
            $saturday[$id] = 0;
            foreach ($this->fixed[$id] ?? [] as $i => $cell) {
                if ($this->isShift($cell['code']) || $cell['code']->group === ShiftGroup::Office) { // office days count towards the week
                    $week[$id][$this->weekOf[$i]] = ($week[$id][$this->weekOf[$i]] ?? 0) + 1;
                    $saturday[$id] += $this->days[$i]->isSaturday() ? 1 : 0;
                }
            }
        }

        foreach ($this->days as $i => $day) {
            $w = $this->weekOf[$i];
            $coreIn = ['early' => false, 'late' => false];
            $groupsToday = array_unique(array_column($this->slots[$i], 'group'));

            // fixed shifts already on this day
            $filled = [];
            $trainees = [];  // "location:group" => trainees in this team
            $pdIn = [];      // "location:group" => PD-qualified people in this team
            $qualified = []; // "location:group" => a qualified nurse (not a trainee) is in this team
            foreach ($this->employees as $id => $e) {
                $cell = $this->fixed[$id][$i] ?? null;
                if ($cell && $this->isShift($cell['code'])) {
                    $g = $cell['code']->group->value;
                    $loc = $cell['location'] ?? $this->mainId;
                    $filled["$loc:$g"] = ($filled["$loc:$g"] ?? 0) + 1;
                    $trainees["$loc:$g"] = ($trainees["$loc:$g"] ?? 0) + ($this->emp[$id]['trainee'] ? 1 : 0);
                    $pdIn["$loc:$g"] = ($pdIn["$loc:$g"] ?? 0) + ($this->emp[$id]['pd'] ? 1 : 0);
                    $qualified["$loc:$g"] = ($qualified["$loc:$g"] ?? false) || ! $this->emp[$id]['trainee'];
                    $staffed[$i][$g] = ($staffed[$i][$g] ?? 0) + 1;
                    $coreIn[$g] = $coreIn[$g] || $this->emp[$id]['core'];
                }
            }

            foreach ($this->slots[$i] as $slot) {
                $key = "{$slot['location']}:{$slot['group']}";
                $missing = $slot['required'] - ($filled[$key] ?? 0);

                for ($n = 0; $n < $missing; $n++) {
                    $pick = null;
                    // pass 1: within weekly caps; pass 2 (only if still empty): allow one extra shift that week;
                    // the PD nurse an EGE shift on a PD day still lacks may even get a second extra shift
                    $passes = ($slot['pd'] ?? false) && ($pdIn[$key] ?? 0) === 0 && $n === $missing - 1 ? [0, 1, 2] : [0, 1];
                    foreach ($passes as $relax) {
                        $pick = $this->bestCandidate($i, $slot, $assign, $count, $week, $late, $saturday, $coreIn, $groupsToday, $relax, $jitter,
                            teamQualified: $qualified[$key] ?? false, lastSlot: $n === $missing - 1, teamTrainees: $trainees[$key] ?? 0, teamPd: $pdIn[$key] ?? 0);
                        if ($pick !== null) {
                            break;
                        }
                    }
                    if ($pick === null) {
                        $unfilled++;

                        continue;
                    }

                    $assign[$pick][$i] = ['group' => $slot['group'], 'location' => $slot['location']];
                    $staffed[$i][$slot['group']] = ($staffed[$i][$slot['group']] ?? 0) + 1;
                    $count[$pick]++;
                    $week[$pick][$w] = ($week[$pick][$w] ?? 0) + 1;
                    $late[$pick] += $slot['group'] === 'late' ? 1 : 0;
                    $saturday[$pick] += $day->isSaturday() ? 1 : 0;
                    $coreIn[$slot['group']] = $coreIn[$slot['group']] || $this->emp[$pick]['core'];
                    $qualified[$key] = ($qualified[$key] ?? false) || ! $this->emp[$pick]['trainee'];
                    $trainees[$key] = ($trainees[$key] ?? 0) + ($this->emp[$pick]['trainee'] ? 1 : 0);
                    $pdIn[$key] = ($pdIn[$key] ?? 0) + ($this->emp[$pick]['pd'] ? 1 : 0);
                }
                $this->traineesIn[$i][$key] = $trainees[$key] ?? 0;

                if (($filled[$key] ?? 0) + $missing > 0 && ! ($qualified[$key] ?? false)) {
                    $onlyTrainees++;
                }
                if (($slot['pd'] ?? false) && ($pdIn[$key] ?? 0) === 0) {
                    $noPd++;
                }
            }

            foreach ($groupsToday as $g) {
                if (! $coreIn[$g]) {
                    $noCore++;
                }
            }
        }

        // Optional top-up (off by default: the unit works with exactly the minimum, e.g. 5 per shift):
        // give people still below their target extra shifts in the main unit,
        // on the days with the fewest people, as long as all hard rules hold.
        $topUp = (bool) config('dialyse.planner_top_up');
        foreach ($this->employees as $id => $e) {
            if (! $topUp || $this->emp[$id]['ege_only'] || $this->emp[$id]['slk_only']) {
                continue; // top-up shifts are in the main unit
            }
            while ($count[$id] < $this->need[$id]) {
                $bestDay = null;
                $bestScore = INF;
                foreach ($this->days as $i => $day) {
                    if ($this->slots[$i] === [] || isset($this->fixed[$id][$i]) || isset($assign[$id][$i]) || isset($this->emp[$id]['free'][$day->isoWeekday()])) {
                        continue;
                    }
                    $w = $this->weekOf[$i];
                    if (($week[$id][$w] ?? 0) >= $this->emp[$id]['cap']) {
                        continue;
                    }
                    if ($day->isSaturday() && $saturday[$id] >= $this->saturdayMax) {
                        continue;
                    }
                    foreach (['early', 'late'] as $g) {
                        if (! isset($this->groupsByDay[$i][$g]) || ! $this->restAllows($id, $i, $g, $assign)) {
                            continue;
                        }
                        if ($this->emp[$id]['trainee'] && ($this->traineesIn[$i]["{$this->mainId}:$g"] ?? 0) >= $this->maxTrainees) {
                            continue; // at most 2 trainees per shift
                        }
                        $score = ($staffed[$i][$g] ?? 0)
                            + (($week[$id][$w] ?? 0) - ($this->weekTarget[$id][$w] ?? 0)) * 2
                            + ($g === 'late' ? 0.3 : 0)
                            + mt_rand(0, 100) / 1000 * $jitter;
                        if ($score < $bestScore) {
                            $bestScore = $score;
                            $bestDay = [$i, $g];
                        }
                    }
                }
                if ($bestDay === null) {
                    break;
                }
                [$i, $g] = $bestDay;
                $assign[$id][$i] = ['group' => $g, 'location' => $this->mainId];
                if ($this->emp[$id]['trainee']) {
                    $this->traineesIn[$i]["{$this->mainId}:$g"] = ($this->traineesIn[$i]["{$this->mainId}:$g"] ?? 0) + 1;
                }
                $staffed[$i][$g] = ($staffed[$i][$g] ?? 0) + 1;
                $count[$id]++;
                $week[$id][$this->weekOf[$i]] = ($week[$id][$this->weekOf[$i]] ?? 0) + 1;
                $late[$id] += $g === 'late' ? 1 : 0;
                $saturday[$id] += $this->days[$i]->isSaturday() ? 1 : 0;
            }
        }

        // Score: hard problems dominate, then distance to targets and fairness.
        $shortfall = [];
        $distance = 0.0;
        $unevenWeeks = 0.0;
        foreach ($this->employees as $id => $e) {
            $shortfall[$e->first_name.' '.$e->last_name] = max(0, $this->need[$id] - $count[$id]);
            $distance += abs($this->need[$id] - $count[$id]);
            foreach ($this->weekTarget[$id] ?? [] as $w => $target) {
                $unevenWeeks += abs(($week[$id][$w] ?? 0) - $target);
            }
        }
        $lateRatios = [];
        foreach ($this->employees as $id => $e) {
            if ($count[$id] > 0) {
                $lateRatios[] = $late[$id] / $count[$id];
            }
        }
        $lateSpread = $lateRatios ? max($lateRatios) - min($lateRatios) : 0;

        return [
            'assign' => $assign,
            'score' => $noPd * 5000 + $unfilled * 1000 + $noCore * 500 + $onlyTrainees * 500 + $distance * 10 + $unevenWeeks * 3 + $lateSpread * 20,
            'shortfall' => $shortfall,
        ];
    }

    /**
     * @param  array{location: int, group: string, required: int, ege: bool}  $slot
     */
    private function bestCandidate(int $i, array $slot, array $assign, array $count, array $week, array $late, array $saturday, array $coreIn, array $groupsToday, int $relax, float $jitter, bool $teamQualified = true, bool $lastSlot = false, int $teamTrainees = 0, int $teamPd = 0): ?int
    {
        $w = $this->weekOf[$i];
        $group = $slot['group'];
        $otherGroup = $group === 'early' ? 'late' : 'early';
        $isSaturday = $this->days[$i]->isSaturday();

        $best = null;
        $bestScore = -INF;

        foreach ($this->employees as $id => $e) {
            // hard filters
            if (isset($this->fixed[$id][$i]) || isset($assign[$id][$i])) {
                continue;
            }
            $p = $this->emp[$id];
            if ($slot['ege'] ? ! $p['ege'] : $p['ege_only']) {
                continue;
            }
            // SLK: only people marked for SLK; the SLK regulars never work anywhere else
            if (($slot['slk'] ?? false) ? ! $p['slk'] : $p['slk_only']) {
                continue;
            }
            // peritoneal dialysis day in the EGE: at least one PD nurse per shift – the last free place
            // must go to a PD nurse if there is none yet; one is enough
            if (($slot['pd'] ?? false) && ! $p['pd'] && $teamPd === 0 && $lastSlot) {
                continue;
            }
            if (isset($p['free'][$this->days[$i]->isoWeekday()])) {
                continue; // fixed day off every week (e.g. every Monday)
            }
            if ($p['trainee'] && $teamTrainees >= $this->maxTrainees) {
                continue; // at most 2 trainees per shift
            }
            if (($week[$id][$w] ?? 0) >= $p['cap'] + $relax) {
                continue;
            }
            if ($isSaturday && $saturday[$id] >= $this->saturdayMax && $relax < 2) {
                continue; // keeps 2 Saturdays a month free (only bent for the missing PD nurse)
            }
            if ($relax === 0 && $count[$id] >= $this->need[$id]) {
                continue;
            }
            if (! $this->restAllows($id, $i, $group, $assign)) {
                continue;
            }

            // soft score (higher = better)
            $need = max(1, $this->need[$id]);
            $score = 0.0;
            $score += (1 - $count[$id] / $need) * 10;                               // behind on the month
            $score += (($this->weekTarget[$id][$w] ?? 0) - ($week[$id][$w] ?? 0)) * 6; // behind this week

            // SLK: the regulars first, stand-ins only when needed
            if ($slot['slk'] ?? false) {
                $score += $p['slk_only'] ? 40 : -10;
            } elseif ($p['slk']) {
                $score -= 3; // keep SLK stand-ins a little free for SLK
            }

            // couples / people who work together: same shift on the same day
            if ($p['partner'] !== null) {
                $partnerHere = $assign[$p['partner']][$i]['group'] ?? (($c = $this->fixed[$p['partner']][$i] ?? null) && $this->isShift($c['code']) ? $c['group'] : null);
                if ($partnerHere === $group) {
                    $score += 35;
                } elseif ($partnerHere !== null) {
                    $score -= 25; // partner works the other shift today
                } elseif (isset($this->fixed[$p['partner']][$i]) || isset($this->emp[$p['partner']]['free'][$this->days[$i]->isoWeekday()])) {
                    $score -= 15; // partner is off / absent today
                }
            }

            // holidays fairly shared: fewer holiday shifts in the last 12 months (and this month) go first
            if (isset($this->holidayDays[$i])) {
                $thisMonth = count(array_intersect_key($assign[$id] ?? [], $this->holidayDays)) + count(array_filter(array_intersect_key($this->fixed[$id] ?? [], $this->holidayDays), fn ($c) => $this->isShift($c['code'])));
                $score -= (($this->pastHolidays[$id] ?? 0) + $thisMonth) * 8;
            }

            if ($slot['pd'] ?? false) {
                if ($teamPd === 0 && $p['pd']) {
                    $score += 30; // this PD shift still needs its PD nurse
                } elseif ($teamPd > 0 && $p['pd']) {
                    $score -= 15; // one PD nurse is enough – keep the others for other PD shifts
                }
            }

            // never leave a team with trainees only: the last free place must go to a qualified nurse
            if ($p['trainee'] && ! $teamQualified) {
                if ($lastSlot && $relax === 0) {
                    continue;
                }
                $score -= 30;
            }

            if ($p['core'] && ! $coreIn[$group]) {
                $score += 40; // this shift still lacks experience
            } elseif ($p['core'] && in_array($otherGroup, $groupsToday, true) && ! $coreIn[$otherGroup]) {
                $score -= 15; // keep this core person for the other shift today
            }

            $pct = max(10, $p['pct']) / 100;
            if ($group === 'late') {
                $score -= $late[$id] / $pct * 4;
            }
            if ($isSaturday) {
                $score -= $saturday[$id] / $pct * 3;
            }

            // prefer blocks: same group as yesterday
            $yesterday = $assign[$id][$i - 1]['group'] ?? ($this->fixed[$id][$i - 1]['group'] ?? null);
            if ($yesterday === $group) {
                $score += 2;
            }

            $score += mt_rand(0, 1000) / 1000 * 3 * $jitter;

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $id;
            }
        }

        return $best;
    }

    /** 11 h rest with the previous and the next day (planned or fixed). */
    private function restAllows(int $employeeId, int $i, string $group, array $assign): bool
    {
        $code = $this->groupCode[$group];

        $prev = $this->codeOn($employeeId, $i - 1, $assign);
        if ($prev && ! $this->restOk($prev, $code)) {
            return false;
        }
        $next = $this->codeOn($employeeId, $i + 1, $assign);

        return ! ($next && ! $this->restOk($code, $next));
    }

    private function restOk(ShiftCode $previous, ShiftCode $next): bool
    {
        return $this->restCache[$previous->id.':'.$next->id] ??= Rules::restOk($previous, $next);
    }

    private function codeOn(int $employeeId, int $i, array $assign): ?ShiftCode
    {
        if ($i < 0 || $i >= count($this->days)) {
            return null;
        }
        if (isset($assign[$employeeId][$i])) {
            return $this->groupCode[$assign[$employeeId][$i]['group']];
        }

        return $this->fixed[$employeeId][$i]['code'] ?? null;
    }

    /**
     * First room (in order) still below its target (2 / 1 / 2); when every room is full, the emptiest one
     * relative to its target. Locations with their own codes (VEG / SEG) simply fill in order, 2 per code.
     *
     * @param  list<ShiftCode>  $pool
     * @param  array<int, int>  $counts  code id => people already in that room
     */
    private function pickRoom(array $pool, array $counts): int
    {
        $target = fn (int $index) => self::ROOM_TARGETS[$index] ?? 2;
        foreach ($pool as $index => $code) {
            if (($counts[$code->id] ?? 0) < $target($index)) {
                return $code->id;
            }
        }

        $best = 0;
        foreach ($pool as $index => $code) {
            if (($counts[$code->id] ?? 0) / $target($index) < ($counts[$pool[$best]->id] ?? 0) / $target($best)) {
                $best = $index;
            }
        }

        return $pool[$best]->id;
    }

    /**
     * Room for a trainee: a room without a trainee yet, in the order room 1, last room (3), then the others,
     * that still has space for a qualified nurse next to the trainee (target ≥ 2).
     *
     * @param  list<ShiftCode>  $pool
     * @param  array<int, int>  $counts  code id => people
     * @param  array<int, int>  $trainees  code id => trainees
     */
    private function pickTraineeRoom(array $pool, array $counts, array $trainees): int
    {
        $target = fn (int $index) => self::ROOM_TARGETS[$index] ?? 2;
        $order = array_values(array_unique([0, count($pool) - 1, ...array_keys($pool)]));
        foreach ([true, false] as $needsPartnerSpace) {
            foreach ($order as $index) {
                $id = $pool[$index]->id;
                if (($trainees[$id] ?? 0) > 0 || ($counts[$id] ?? 0) >= $target($index)) {
                    continue;
                }
                if ($needsPartnerSpace && $target($index) - ($counts[$id] ?? 0) < 2 && ($counts[$id] ?? 0) === 0) {
                    continue; // e.g. room 2 (1 place): the trainee would be alone
                }

                return $id;
            }
        }

        return $this->pickRoom($pool, $counts);
    }

    private function isShift(ShiftCode $code): bool
    {
        return in_array($code->group, [ShiftGroup::Early, ShiftGroup::Late], true);
    }

    /* ------------------------------------------------------------------ write */

    /** Replaces non-fixed cells; rooms (V1/V2/V3 …) are numbered per day, location and shift. Returns cells written. */
    private function write(Roster $roster, string $mode, array $assign): int
    {
        $offId = ShiftCode::where('code', 'F')->value('id');
        $now = now();

        return DB::transaction(function () use ($roster, $mode, $assign, $offId, $now) {
            if ($mode === self::MODE_REPLACE) {
                $fixedIds = [];
                foreach ($this->fixed as $employeeId => $cells) {
                    foreach (array_keys($cells) as $i) {
                        $fixedIds[] = [$employeeId, $this->days[$i]->toDateString()];
                    }
                }
                RosterEntry::where('roster_id', $roster->id)->get()
                    ->reject(fn ($e) => in_array([$e->employee_id, $e->date->toDateString()], $fixedIds, true))
                    ->each->delete();
            }

            $rows = [];
            foreach ($this->days as $i => $day) {
                // People per room (5 people → room 1: 2, room 2: 1, room 3: 2). Fixed main-unit shifts (wishes like
                // "early on the 20th") only fix the shift, not the room: when re-planning they get a room like everyone.
                // Trainees are placed first – the 1st into room 1, the 2nd into room 3 – so each works next to a
                // qualified nurse and two trainees never share a room.
                $roomCount = [];    // "location:group" => code id => people
                $roomTrainee = [];  // "location:group" => code id => trainees
                $toRoom = [];       // "location:group" => list of [employee id, fixed entry id|null]

                foreach ($this->employees as $id => $e) {
                    $cell = $this->fixed[$id][$i] ?? null;
                    if (! $cell || ! $this->isShift($cell['code'])) {
                        continue;
                    }
                    $g = $cell['code']->group->value;
                    $key = ($cell['location'] ?? $this->mainId).':'.$g;
                    $isRoom = ($cell['location'] ?? $this->mainId) === $this->mainId
                        && in_array($cell['code']->id, array_map(fn ($c) => $c->id, $this->roomCodes[$g] ?? []), true);
                    if ($isRoom && $this->mode === self::MODE_REPLACE) {
                        $toRoom[$key][] = [$id, $cell['id']];

                        continue;
                    }
                    // room stays as it is (fill-empty mode, EGE codes …)
                    $roomCount[$key][$cell['code']->id] = ($roomCount[$key][$cell['code']->id] ?? 0) + 1;
                    $roomTrainee[$key][$cell['code']->id] = ($roomTrainee[$key][$cell['code']->id] ?? 0) + ($this->emp[$id]['trainee'] ? 1 : 0);
                }
                foreach ($assign as $id => $days) {
                    if (isset($days[$i]) && ! isset($this->fixed[$id][$i])) {
                        $toRoom["{$days[$i]['location']}:{$days[$i]['group']}"][] = [$id, null];
                    }
                }

                $chosen = []; // employee id => [code id, location id|null]
                foreach ($toRoom as $key => $people) {
                    [$loc, $g] = explode(':', $key);
                    $loc = (int) $loc;
                    $pool = $loc !== $this->mainId && ! empty($this->locationCodes[$loc][$g])
                        ? $this->locationCodes[$loc][$g]
                        : $this->roomCodes[$g];
                    // trainees first
                    usort($people, fn ($a, $b) => (int) $this->emp[$b[0]]['trainee'] <=> (int) $this->emp[$a[0]]['trainee']);
                    foreach ($people as [$id, $entryId]) {
                        $codeId = $this->emp[$id]['trainee']
                            ? $this->pickTraineeRoom($pool, $roomCount[$key] ?? [], $roomTrainee[$key] ?? [])
                            : $this->pickRoom($pool, $roomCount[$key] ?? []);
                        $roomCount[$key][$codeId] = ($roomCount[$key][$codeId] ?? 0) + 1;
                        $roomTrainee[$key][$codeId] = ($roomTrainee[$key][$codeId] ?? 0) + ($this->emp[$id]['trainee'] ? 1 : 0);
                        if ($entryId !== null) {
                            RosterEntry::whereKey($entryId)->where('shift_code_id', '!=', $codeId)->update(['shift_code_id' => $codeId]);
                        } else {
                            $chosen[$id] = [$codeId, $loc === $this->mainId ? null : $loc];
                        }
                    }
                }

                foreach ($this->employees as $id => $e) {
                    if (isset($this->fixed[$id][$i])) {
                        continue;
                    }
                    [$codeId, $locationId] = $chosen[$id] ?? [$offId, null];
                    $rows[] = [
                        'roster_id' => $roster->id,
                        'employee_id' => $id,
                        'date' => $day->toDateString(),
                        'shift_code_id' => $codeId,
                        'location_id' => $locationId,
                        'extra_hours' => 0,
                        'locked' => false,
                        'changed_after_publish' => false,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                RosterEntry::insert($chunk);
            }

            return count($rows);
        });
    }
}
