<?php

namespace App\Services\Roster;

use App\Enums\RosterStatus;
use App\Enums\ShiftGroup;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MonthlyBalance;
use App\Models\Roster;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All write operations on a roster. Every change is written to the audit log;
 * changes to a published roster are flagged (red dot) until it is published again.
 */
class RosterEditor
{
    /** @var array{0: string, 1: array<string, mixed>}|null reason for the next logged changes (Protokoll "Grund") */
    private ?array $reason = null;

    public function __construct(private BalanceCalculator $balances) {}

    /** Sets the reason written to the audit log for the following changes; null = derive it automatically. */
    public function because(?string $key, array $params = []): static
    {
        $this->reason = $key === null ? null : [$key, $params];

        return $this;
    }

    /**
     * Create, change or clear (shift_code_id = null) one cell.
     * Keys missing from $data keep their current value (or the default for a new cell).
     * Changing the code of a locked cell unlocks it unless 'locked' is passed explicitly.
     *
     * @param  array{shift_code_id: ?int, location_id?: ?int, extra_hours?: float|int|string|null, extra_reason?: ?string, note?: ?string, locked?: bool}  $data
     */
    public function updateCell(Roster $roster, Employee $employee, CarbonImmutable $date, array $data, User $user): ?RosterEntry
    {
        return DB::transaction(function () use ($roster, $employee, $date, $data, $user) {
            $entry = RosterEntry::with(['shiftCode', 'location'])
                ->where(['employee_id' => $employee->id, 'date' => $date->toDateString()])->first();
            $before = $entry ? $this->snapshot($entry) : null;

            if ($data['shift_code_id'] === null) {
                if ($entry) {
                    $entry->delete();
                    $this->log($user, $roster, 'RosterEntry.deleted', $employee, $date, $before, null, $this->reason ?? ['cleared', []]);
                }

                return null;
            }

            // The main unit is the default location and stored as null; only other locations (EGE) are explicit.
            // A code bound to a location (VEG / SEG → EGE) decides the location itself.
            $codeLocation = ShiftCode::whereKey($data['shift_code_id'])->value('location_id');
            $locationId = $codeLocation ?? ($data['location_id'] ?? null);
            if ($locationId !== null && (int) $locationId === Location::where('code', 'MAIN')->value('id')) {
                $locationId = null;
            }

            $entry ??= new RosterEntry(['roster_id' => $roster->id, 'employee_id' => $employee->id, 'date' => $date]);
            $has = fn (string $key) => array_key_exists($key, $data);
            $extra = $has('extra_hours') ? (float) ($data['extra_hours'] ?? 0) : (float) ($entry->extra_hours ?? 0);

            $entry->fill([
                'shift_code_id' => $data['shift_code_id'],
                'location_id' => $locationId,
                'extra_hours' => $extra,
                'extra_reason' => $extra != 0 ? ($has('extra_reason') ? $data['extra_reason'] : $entry->extra_reason) : null,
                'note' => $has('note') ? $data['note'] : $entry->note,
                'updated_by' => $user->id,
            ]);

            // A changed code ends an earlier swap marker and – unless set explicitly – a request lock.
            if ($entry->exists && $entry->isDirty('shift_code_id')) {
                $entry->swapped_with_employee_id = null;
                if (! $has('locked')) {
                    $entry->locked = false;
                }
            }
            if ($has('locked')) {
                $entry->locked = (bool) $data['locked'];
            }

            if (! $entry->isDirty()) {
                return $entry;
            }

            if ($roster->isPublished()) {
                $entry->changed_after_publish = true;
            }
            $entry->save();
            $entry->load(['shiftCode', 'location']);

            $after = $this->snapshot($entry);
            $reason = $this->reason ?? match (true) {
                $after['extra_hours'] != 0 && $after['extra_reason'] => ['extra_hours', ['reason' => $after['extra_reason'], 'hours' => $after['extra_hours']]],
                default => ['manual', []],
            };
            $this->log($user, $roster, $before ? 'RosterEntry.updated' : 'RosterEntry.created', $employee, $date, $before, $after, $reason);

            return $entry;
        });
    }

    /**
     * Someone calls in sick (or is otherwise absent): they get the absence code, the replacement takes over
     * exactly their shift (code + location). Both cells are logged and – in a published roster – marked red.
     */
    public function replace(Roster $roster, Employee $absent, Employee $replacement, CarbonImmutable $date, int $absenceCodeId, User $user): void
    {
        DB::transaction(function () use ($roster, $absent, $replacement, $date, $absenceCodeId, $user) {
            $shift = $this->entryFor($absent, $date);
            if (! $shift || ! in_array($shift->shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true)) {
                throw ValidationException::withMessages(['replacement' => __('errors.replace_needs_shift')]);
            }
            [$codeId, $locationId, $code] = [$shift->shift_code_id, $shift->location_id, $shift->shiftCode->code];

            $previous = $this->reason;
            $this->because('reported_absent', ['name' => $this->name($replacement)]);
            $this->updateCell($roster, $absent, $date, ['shift_code_id' => $absenceCodeId, 'location_id' => null, 'extra_hours' => 0, 'locked' => false], $user);
            $this->because('replacement_for', ['name' => $this->name($absent), 'code' => $code]);
            $this->updateCell($roster, $replacement, $date, [
                'shift_code_id' => $codeId,
                'location_id' => $locationId,
                'extra_hours' => 0,
                'note' => __('roster.replaced_note', ['name' => $this->name($absent)]),
            ], $user);
            $this->reason = $previous;
        });
    }

    /** Exchange the cells of two employees on the same day. */
    public function swap(Roster $roster, CarbonImmutable $date, Employee $a, Employee $b, User $user, bool $lock = false): void
    {
        DB::transaction(function () use ($roster, $date, $a, $b, $user, $lock) {
            $entryA = $this->entryFor($a, $date);
            $entryB = $this->entryFor($b, $date);
            if (! $entryA || ! $entryB) {
                throw ValidationException::withMessages(['swap' => __('errors.swap_needs_two_entries')]);
            }

            $before = ['a' => $this->snapshot($entryA), 'b' => $this->snapshot($entryB)];

            [$codeA, $locA] = [$entryA->shift_code_id, $entryA->location_id];
            $entryA->fill(['shift_code_id' => $entryB->shift_code_id, 'location_id' => $entryB->location_id, 'swapped_with_employee_id' => $b->id, 'updated_by' => $user->id]);
            $entryB->fill(['shift_code_id' => $codeA, 'location_id' => $locA, 'swapped_with_employee_id' => $a->id, 'updated_by' => $user->id]);

            foreach ([$entryA, $entryB] as $entry) {
                if ($lock) {
                    $entry->locked = true;
                }
                if ($roster->isPublished()) {
                    $entry->changed_after_publish = true;
                }
                $entry->save();
                $entry->load(['shiftCode', 'location']);
            }

            foreach ([[$a, $b, $before['a'], $entryA], [$b, $a, $before['b'], $entryB]] as [$person, $other, $old, $entry]) {
                [$key, $params] = $this->reason ?? ['swap', []];
                $this->log($user, $roster, 'RosterEntry.swapped', $person, $date, $old, $this->snapshot($entry), [$key, [...$params, 'name' => $this->name($other)]]);
            }
        });
    }

    /** Publish (or re-publish): clears change markers and stores the month's balances. */
    public function publish(Roster $roster, User $user): void
    {
        DB::transaction(function () use ($roster, $user) {
            $roster->entries()->update(['changed_after_publish' => false]);
            $roster->update(['status' => RosterStatus::Published, 'published_at' => now(), 'published_by' => $user->id]);

            // everyone active (they all have a target) plus anyone with entries in this month
            $employees = Employee::where('active', true)->orWhereIn('id', $roster->entries()->select('employee_id'))->get();
            foreach ($this->balances->forMonth($roster->year, $roster->month, $employees) as $employeeId => $balance) {
                MonthlyBalance::updateOrCreate(
                    ['employee_id' => $employeeId, 'year' => $roster->year, 'month' => $roster->month],
                    [
                        'target_hours' => $balance['target'],
                        'actual_hours' => $balance['actual'],
                        'paid_hours' => $balance['paid'],
                        'balance_prev' => $balance['balance_prev'],
                        'balance_new' => $balance['balance_new'],
                        'vacation_left' => $balance['vacation_left'],
                    ],
                );
            }

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'Roster.published',
                'auditable_type' => $roster->getMorphClass(),
                'auditable_id' => $roster->id,
                'subject_date' => sprintf('%04d-%02d-01', $roster->year, $roster->month),
                'description' => sprintf('Roster %04d-%02d published', $roster->year, $roster->month),
                'reason' => 'published',
            ]);
        });
    }

    private function entryFor(Employee $employee, CarbonImmutable $date): ?RosterEntry
    {
        return RosterEntry::with(['shiftCode', 'location'])
            ->where(['employee_id' => $employee->id, 'date' => $date->toDateString()])->first();
    }

    /** @return array{code: string, location: ?string, extra_hours: float, extra_reason: ?string, note: ?string} */
    private function snapshot(RosterEntry $entry): array
    {
        return [
            'code' => $entry->shiftCode->code,
            'location' => $entry->location?->code,
            'extra_hours' => (float) $entry->extra_hours,
            'extra_reason' => $entry->extra_reason,
            'note' => $entry->note,
            'locked' => (bool) $entry->locked,
        ];
    }

    /** One id per request: everything saved in one step (e.g. a swap) can be undone together. */
    private static function batch(): string
    {
        if (! app()->bound('audit.batch')) {
            app()->instance('audit.batch', (string) \Illuminate\Support\Str::uuid());
        }

        return app('audit.batch');
    }

    /** @param array{0: string, 1: array<string, mixed>} $reason */
    private function log(User $user, Roster $roster, string $action, Employee $employee, CarbonImmutable $date, ?array $old, ?array $new, array $reason): void
    {
        $describe = fn (?array $s) => $s === null ? '—' : $s['code']
            .($s['location'] === 'EGE' ? ' (EG)' : '')
            .($s['extra_hours'] != 0 ? sprintf(' %+.2f h', $s['extra_hours']) : '');

        AuditLog::create([
            'user_id' => $user->id,
            'action' => $action,
            'auditable_type' => $roster->getMorphClass(),
            'auditable_id' => $roster->id,
            'old_values' => $old,
            'new_values' => $new,
            'description' => sprintf('%s · %s: %s → %s', $this->name($employee), $date->toDateString(), $describe($old), $describe($new)),
            'employee_id' => $employee->id,
            'subject_date' => $date->toDateString(),
            'reason' => $reason[0],
            'reason_params' => $reason[1] ?: null,
            'batch' => self::batch(),
        ]);
    }

    private function name(Employee $employee): string
    {
        return "{$employee->first_name} {$employee->last_name}";
    }
}
