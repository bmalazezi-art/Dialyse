<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Models\ShiftCode;
use App\Models\StaffingRule;
use App\Models\StaffRequest;
use App\Enums\ShiftGroup;
use App\Services\Wishes\WishTextParser;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Wishes and vacation from the paper list at the counter, entered by the admin before generating
 * ("Bajram wants to work early on the 20th", "Anna and Lukas: vacation 7–18"). Several people can be
 * picked at once: one open request is stored per person. They show up pre-ticked in the generate
 * dialog, which approves them before planning (vacation → U on weekdays, F on weekends / holidays).
 */
class RosterWishController extends Controller
{
    /** wish option => shift code it becomes (rooms are re-balanced by the planner); null = day off / vacation */
    public const OPTIONS = [
        'early' => 'V1', 'late' => 'S1', 'ege_early' => 'VEG', 'ege_late' => 'SEG', 'slk' => 'SLK',
        'off' => null, 'vacation' => null, 'school' => 'Sch', 'training' => 'FB', 'office' => 'B',
    ];

    /** options that cover a date range as one wish; all others are one wish per day */
    private const RANGE_OPTIONS = ['off', 'vacation'];

    public function store(Request $request, Roster $roster): RedirectResponse
    {
        $month = CarbonImmutable::create($roster->year, $roster->month, 1);
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'distinct', Rule::exists('employees', 'id')->where('active', true)],
            'option' => ['required', Rule::in(array_keys(self::OPTIONS))],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$month->toDateString(), 'before_or_equal:'.$month->endOfMonth()->toDateString()],
            // vacation / days off may run into the next month (e.g. 27.12.–07.01.), at most 31 days like staff requests
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'message' => ['nullable', 'string', 'max:200'],
        ]);

        $employees = Employee::whereIn('id', $data['employee_ids'])->orderBy('last_name')->get();
        $error = $this->check($employees, $data['option'], $data['start_date'], $data['end_date'] ?? null);
        if ($error) {
            throw ValidationException::withMessages([$error[0] => $error[1]]);
        }
        DB::transaction(fn () => $this->create($employees, $data['option'], $data['start_date'], $data['end_date'] ?? null, $data['message'] ?? null, $request->user()->id));

        return back();
    }

    /** "Als Text eintragen" → preview rows (nothing is saved). */
    public function parse(Request $request, Roster $roster, WishTextParser $parser): JsonResponse
    {
        $text = (string) $request->validate(['text' => ['required', 'string', 'max:5000']])['text'];
        $month = CarbonImmutable::create($roster->year, $roster->month, 1);
        $employees = Employee::where('active', true)->get();

        $rows = array_map(function (array $row) use ($employees, $month) {
            if ($row['problem'] === null) {
                if ($row['start_date'] < $month->toDateString() || $row['start_date'] > $month->endOfMonth()->toDateString()) {
                    $row['problem'] = 'other_month';
                } elseif ($error = $this->check($employees->where('id', $row['employee_id']), $row['option'], $row['start_date'], $row['end_date'])) {
                    $row['problem'] = $error[1];
                }
            }

            return $row;
        }, $parser->parse($text, $month, $employees));

        return response()->json(['rows' => $rows]);
    }

    /** "Übernehmen": store the rows ticked in the preview. */
    public function storeMany(Request $request, Roster $roster): RedirectResponse
    {
        $month = CarbonImmutable::create($roster->year, $roster->month, 1);
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*.employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('active', true)],
            'rows.*.option' => ['required', Rule::in(array_keys(self::OPTIONS))],
            'rows.*.start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$month->toDateString(), 'before_or_equal:'.$month->endOfMonth()->toDateString()],
            'rows.*.end_date' => ['nullable', 'date_format:Y-m-d'],
            'rows.*.message' => ['nullable', 'string', 'max:200'],
        ]);

        $saved = 0;
        $skipped = 0;
        DB::transaction(function () use ($data, $request, &$saved, &$skipped) {
            foreach ($data['rows'] as $row) {
                $employees = Employee::whereKey($row['employee_id'])->get();
                if ($this->check($employees, $row['option'], $row['start_date'], $row['end_date'] ?? null)) {
                    $skipped++;

                    continue;
                }
                $this->create($employees, $row['option'], $row['start_date'], $row['end_date'] ?? null, $row['message'] ?? null, $request->user()->id);
                $saved++;
            }
        });

        return back()->with('success', __('flash.wishes_from_text', ['count' => $saved])
            .($skipped ? ' '.__('flash.wishes_skipped', ['count' => $skipped]) : ''));
    }

    /**
     * Rules for a wish: EG / SLK qualification, a shift that exists that day, at most 31 days.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array{0: string, 1: string}|null [field, message] or null when fine
     */
    private function check(Collection $employees, string $option, string $start, ?string $end): ?array
    {
        if ($end && CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) > 30) {
            return ['end_date', __('errors.request_too_long')];
        }
        $code = self::OPTIONS[$option] ?? null;
        $shiftCode = $code ? ShiftCode::with('location')->where('code', $code)->first() : null;
        if ($code && ! $shiftCode) {
            return ['option', __('errors.unknown_code', ['code' => $code])];
        }
        $names = fn ($list) => ' ('.$list->map(fn (Employee $e) => $e->first_name.' '.$e->last_name)->join(', ').')';
        if ($shiftCode?->location?->code === 'EGE' && ($bad = $employees->reject(fn (Employee $e) => $e->can_work_ege))->isNotEmpty()) {
            return ['option', __('errors.not_ege_qualified').$names($bad)];
        }
        if ($shiftCode?->location?->code === 'SLK' && ($bad = $employees->reject(fn (Employee $e) => $e->canWorkSlk()))->isNotEmpty()) {
            return ['option', __('errors.not_slk_qualified').$names($bad)];
        }
        if ($shiftCode && in_array($shiftCode->group, [ShiftGroup::Early, ShiftGroup::Late], true)) {
            // no shift that day (e.g. Sunday, or no EG late shift on Tuesday)
            $hasShift = StaffingRule::where('weekday', CarbonImmutable::parse($start)->isoWeekday())
                ->where('shift_group', $shiftCode->group->value)
                ->where('location_id', $shiftCode->location_id ?? Location::where('code', 'MAIN')->value('id'))
                ->where('required', '>', 0)->exists();
            if (! $hasShift) {
                return ['start_date', __('errors.no_shift_that_day')];
            }
        }

        return null;
    }

    /** @param  Collection<int, Employee>  $employees */
    private function create(Collection $employees, string $option, string $start, ?string $end, ?string $message, int $userId): void
    {
        $code = self::OPTIONS[$option];
        $shiftCode = $code ? ShiftCode::where('code', $code)->first() : null;
        $type = match (true) {
            $shiftCode !== null => RequestType::WishWork,
            $option === 'vacation' => RequestType::Vacation,
            default => RequestType::WishOff,
        };

        foreach ($employees as $employee) {
            $wish = $employee->requests()->create([
                'type' => $type,
                'start_date' => $start,
                'end_date' => in_array($option, self::RANGE_OPTIONS, true) ? ($end ?? $start) : $start,
                'shift_code_id' => $shiftCode?->id,
                'message' => $message,
                'status' => RequestStatus::Open,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'StaffRequest.created',
                'auditable_type' => $wish->getMorphClass(),
                'auditable_id' => $wish->id,
                'employee_id' => $employee->id,
                'subject_date' => $wish->start_date->toDateString(),
                'reason' => 'request_entered',
                'reason_params' => ['type' => $wish->type->value, 'to' => $wish->end_date->toDateString()],
                'description' => sprintf('Wish %s %s–%s entered by the admin (paper list)', $wish->type->value,
                    $wish->start_date->toDateString(), $wish->end_date->toDateString()),
            ]);
        }
    }

    /** Remove a wish entered by mistake (only while still open). */
    public function destroy(Request $request, Roster $roster, StaffRequest $staffRequest): RedirectResponse
    {
        abort_unless($staffRequest->status === RequestStatus::Open, 422);
        $staffRequest->delete();

        return back();
    }
}
