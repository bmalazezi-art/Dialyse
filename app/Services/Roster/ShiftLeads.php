<?php

namespace App\Services\Roster;

use App\Enums\EmployeeRole;
use App\Enums\ShiftGroup;
use App\Models\Roster;
use App\Models\RosterEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Schichtleitung: every early and every late shift of a day gets exactly one shift lead per floor –
 * one upstairs (OG: main unit, Saal 1–3) and one downstairs (EG: EGE), as long as people work there.
 *
 *  - A lead chosen by the admin (lead_manual) is kept as long as that person still works that shift.
 *  - Otherwise the program picks one of the examined nurses working that shift (never a trainee):
 *    experienced ("can lead") about 3× as often as the others, so the younger ones lead sometimes too,
 *    main unit before EGE, and shares the role fairly: whoever has led least often this month goes first,
 *    core staff before others on a tie.
 *  - Entries that are no longer a working shift lose the lead mark.
 */
class ShiftLeads
{
    /**
     * @param  CarbonImmutable|null  $onlyDate  only this day (after a single change); null = whole month
     * @param  array<string, int>  $manual  "Y-m-d|group|location" => employee id: manual picks to restore after re-planning
     * @return int shifts whose lead was (re)assigned
     */
    public function assign(Roster $roster, ?CarbonImmutable $onlyDate = null, array $manual = []): int
    {
        $month = RosterEntry::with(['shiftCode', 'employee'])->where('roster_id', $roster->id)->orderBy('date')->get();

        // lead counts this month, for fair rotation
        $count = [];
        foreach ($month as $e) {
            if ($e->is_lead && $this->isShift($e)) {
                $count[$e->employee_id] = ($count[$e->employee_id] ?? 0) + 1;
            }
        }

        $entries = $onlyDate ? $month->filter(fn ($e) => $e->date->isSameDay($onlyDate)) : $month;
        $changed = 0;

        // marks on entries that are no longer a working shift – and never on a trainee
        foreach ($entries->filter(fn ($e) => ($e->is_lead || $e->lead_manual) && (! $this->isShift($e) || $e->employee->role === EmployeeRole::Trainee)) as $e) {
            $this->mark($e, false, false);
        }

        $teams = $entries->filter(fn ($e) => $this->isShift($e))->groupBy(fn ($e) => self::key($e));

        foreach ($teams as $key => $team) {
            /** @var Collection<int, RosterEntry> $team */
            $wanted = null;
            $manualPick = false;

            if (isset($manual[$key]) && ($hit = $team->firstWhere('employee_id', $manual[$key]))) {
                [$wanted, $manualPick] = [$hit, true];
            } else {
                $leads = $team->where('is_lead', true);
                if ($leads->count() === 1) {
                    continue; // already exactly one lead
                }
                $wanted = $leads->firstWhere('lead_manual', true)
                    ?? $leads->sortBy(fn ($e) => $count[$e->employee_id] ?? 0)->first()
                    ?? $this->pick($team, $count);
                $manualPick = (bool) $wanted?->lead_manual;
            }

            foreach ($team as $e) {
                $isWanted = $wanted && $e->id === $wanted->id;
                if ($e->is_lead && ! $isWanted) {
                    $count[$e->employee_id] = max(0, ($count[$e->employee_id] ?? 1) - 1);
                }
                if ($isWanted && ! $e->is_lead) {
                    $count[$e->employee_id] = ($count[$e->employee_id] ?? 0) + 1;
                }
                $this->mark($e, $isWanted, $isWanted && $manualPick);
            }
            $changed++;
        }

        return $changed;
    }

    /** Admin picks the lead of this person's shift on that day (or removes the pick). */
    public function setManual(Roster $roster, RosterEntry $entry, bool $lead): void
    {
        $team = RosterEntry::with('shiftCode')->where('roster_id', $roster->id)
            ->whereDate('date', $entry->date)->get()
            ->filter(fn ($e) => $this->isShift($e) && self::key($e) === self::key($entry));

        foreach ($team as $e) {
            if ($lead) {
                $this->mark($e, $e->id === $entry->id, $e->id === $entry->id);
            } elseif ($e->id === $entry->id) {
                $this->mark($e, false, false);
            }
        }

        if (! $lead) {
            // the program picks someone else, so the shift is never without a lead
            $this->assign($roster, CarbonImmutable::instance($entry->date));
        }
    }

    /** Team of one shift on one floor: "Y-m-d|early|MAIN" or "Y-m-d|late|EGE". */
    public static function key(RosterEntry $e): string
    {
        $location = $e->location_id ?? $e->shiftCode->location_id;

        return $e->date->toDateString().'|'.$e->shiftCode->group->value.'|'.($location ?? 'MAIN');
    }

    /**
     * Every examined nurse can lead, never a trainee. The role is shared by weight: experienced people
     * ("Kann Schichtleitung") lead about 3× as often as the others (config dialyse.lead_weight_experienced),
     * so the experienced lead most shifts but the younger nurses get the chance too.
     * Whoever has the lowest "leads this month ÷ weight" goes next; on a tie experienced / core staff first.
     *
     * @param  Collection<int, RosterEntry>  $team
     */
    private function pick(Collection $team, array $count): ?RosterEntry
    {
        $weightExperienced = max(1.0, (float) config('dialyse.lead_weight_experienced', 3));
        $weight = fn (RosterEntry $e) => $e->employee->can_lead ? $weightExperienced : 1.0;
        $share = fn (RosterEntry $e) => (($count[$e->employee_id] ?? 0) + 1) / $weight($e);

        return $team
            ->filter(fn ($e) => $e->employee->role !== EmployeeRole::Trainee)
            ->sortBy([
                fn ($a, $b) => $share($a) <=> $share($b),
                fn ($a, $b) => (int) $b->employee->can_lead <=> (int) $a->employee->can_lead,
                fn ($a, $b) => (int) $b->employee->is_core <=> (int) $a->employee->is_core,
                fn ($a, $b) => $a->employee->last_name <=> $b->employee->last_name,
            ])
            ->first();
    }

    /** Re-share the leads of a month from scratch; leads chosen by hand stay. */
    public function redistribute(Roster $roster): int
    {
        RosterEntry::where(['roster_id' => $roster->id, 'lead_manual' => false, 'is_lead' => true])->update(['is_lead' => false]);

        return $this->assign($roster);
    }

    private function mark(RosterEntry $e, bool $lead, bool $manual): void
    {
        if ((bool) $e->is_lead !== $lead || (bool) $e->lead_manual !== $manual) {
            RosterEntry::whereKey($e->id)->update(['is_lead' => $lead, 'lead_manual' => $manual]);
            $e->is_lead = $lead;
            $e->lead_manual = $manual;
        }
    }

    private function isShift(RosterEntry $e): bool
    {
        return in_array($e->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true);
    }
}
