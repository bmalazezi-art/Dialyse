<?php

namespace App\Services\Roster;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Models\ShiftCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Rückgängig": undo the last manual change in a roster month – one step at a time.
 * A step is everything saved together (one cell, a swap, a sick call with replacement).
 * Not undoable: automatic generation (use "Monat löschen" or generate again) and approved requests
 * (decide those on the requests page) – undo stops at the last generation.
 */
class UndoLastChange
{
    public function __construct(private RosterEditor $editor, private ShiftLeads $leads) {}

    /** @return Collection<int, AuditLog> the log rows of the step that would be undone (empty: nothing to undo) */
    public function lastStep(Roster $roster): Collection
    {
        $base = fn () => AuditLog::query()
            ->where('auditable_type', $roster->getMorphClass())
            ->where('auditable_id', $roster->id)
            ->whereIn('action', ['RosterEntry.created', 'RosterEntry.updated', 'RosterEntry.deleted', 'RosterEntry.swapped'])
            ->whereNull('undone_at')
            ->where(fn ($q) => $q->whereNull('reason')->orWhere(fn ($q) => $q->where('reason', '!=', 'undo')->where('reason', 'not like', 'request_%')));

        $generated = AuditLog::where(['auditable_type' => $roster->getMorphClass(), 'auditable_id' => $roster->id, 'action' => 'Roster.generated'])->max('id') ?? 0;
        $last = $base()->where('id', '>', $generated)->orderByDesc('id')->first();
        if (! $last) {
            return collect();
        }

        return $last->batch
            ? $base()->where('batch', $last->batch)->orderBy('id')->get()
            : collect([$last]);
    }

    /** Undo the last step. Returns the rows that were undone. */
    public function undo(Roster $roster, User $user): Collection
    {
        $step = $this->lastStep($roster);
        if ($step->isEmpty()) {
            return $step;
        }

        DB::transaction(function () use ($roster, $user, $step) {
            $codes = ShiftCode::pluck('id', 'code');
            $locations = Location::pluck('id', 'code');
            $this->editor->because('undo');

            foreach ($step->sortByDesc('id') as $log) {
                $employee = Employee::find($log->employee_id);
                $date = CarbonImmutable::parse($log->subject_date);
                if (! $employee) {
                    continue;
                }
                $old = $log->old_values;
                $data = $old === null
                    ? ['shift_code_id' => null]
                    : array_filter([
                        'shift_code_id' => $codes[$old['code']] ?? null,
                        'location_id' => isset($old['location']) ? ($locations[$old['location']] ?? null) : null,
                        'extra_hours' => $old['extra_hours'] ?? 0,
                        'extra_reason' => $old['extra_reason'] ?? null,
                        'note' => $old['note'] ?? null,
                        'locked' => $old['locked'] ?? null,
                    ], fn ($v, $k) => $k !== 'locked' || $v !== null, ARRAY_FILTER_USE_BOTH);
                $this->editor->updateCell($roster, $employee, $date, $data, $user);
            }

            $this->editor->because(null);
            AuditLog::whereIn('id', $step->pluck('id'))->update(['undone_at' => now()]);
            foreach ($step->pluck('subject_date')->unique() as $day) {
                $this->leads->assign($roster, CarbonImmutable::parse($day));
            }
        });

        return $step;
    }
}
