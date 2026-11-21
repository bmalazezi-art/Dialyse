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
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Wishes from the paper list at the counter, entered by the admin before generating
 * ("Bajram wants to work early on the 20th"). They are stored as open requests and
 * show up pre-ticked in the generate dialog, which approves them before planning.
 */
class RosterWishController extends Controller
{
    /** wish option => shift code it becomes (rooms are re-balanced by the planner) */
    public const OPTIONS = ['early' => 'V1', 'late' => 'S1', 'ege_early' => 'VEG', 'ege_late' => 'SEG', 'off' => null];

    public function store(Request $request, Roster $roster): RedirectResponse
    {
        $month = CarbonImmutable::create($roster->year, $roster->month, 1);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('active', true)],
            'option' => ['required', Rule::in(array_keys(self::OPTIONS))],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$month->toDateString(), 'before_or_equal:'.$month->endOfMonth()->toDateString()],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:'.$month->endOfMonth()->toDateString()],
            'message' => ['nullable', 'string', 'max:200'],
        ]);

        $employee = Employee::findOrFail($data['employee_id']);
        $code = self::OPTIONS[$data['option']];
        $shiftCode = $code ? ShiftCode::where('code', $code)->first() : null;
        if ($shiftCode?->location?->code === 'EGE' && ! $employee->can_work_ege) {
            throw ValidationException::withMessages(['option' => __('errors.not_ege_qualified')]);
        }
        if ($shiftCode) {
            // no shift that day (e.g. Sunday, or no EGE late shift on Tuesday)
            $hasShift = StaffingRule::where('weekday', CarbonImmutable::parse($data['start_date'])->isoWeekday())
                ->where('shift_group', $shiftCode->group->value)
                ->where('location_id', $shiftCode->location_id ?? Location::where('code', 'MAIN')->value('id'))
                ->where('required', '>', 0)->exists();
            if (! $hasShift) {
                throw ValidationException::withMessages(['start_date' => __('errors.no_shift_that_day')]);
            }
        }

        $wish = $employee->requests()->create([
            'type' => $code ? RequestType::WishWork : RequestType::WishOff,
            'start_date' => $data['start_date'],
            'end_date' => $code ? $data['start_date'] : ($data['end_date'] ?? $data['start_date']),
            'shift_code_id' => $shiftCode?->id,
            'message' => $data['message'] ?? null,
            'status' => RequestStatus::Open,
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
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

        return back();
    }

    /** Remove a wish entered by mistake (only while still open). */
    public function destroy(Request $request, Roster $roster, StaffRequest $staffRequest): RedirectResponse
    {
        abort_unless($staffRequest->status === RequestStatus::Open, 422);
        $staffRequest->delete();

        return back();
    }
}
