<?php

namespace App\Http\Requests;

use App\Enums\ShiftGroup;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Roster;
use App\Models\ShiftCode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateRosterCellRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-roster');
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'shift_code_id' => ['nullable', 'integer', Rule::exists('shift_codes', 'id')],
            'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')],
            'extra_hours' => ['nullable', 'numeric', 'min:-24', 'max:24'],
            'extra_reason' => ['nullable', 'string', 'max:120', Rule::requiredIf(fn () => (float) $this->input('extra_hours') != 0)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Roster $roster */
            $roster = $this->route('roster');
            $date = CarbonImmutable::parse($this->input('date'));
            if ($date->year !== $roster->year || $date->month !== $roster->month) {
                $validator->errors()->add('date', __('errors.date_outside_roster'));
            }

            $code = $this->filled('shift_code_id') ? ShiftCode::find($this->input('shift_code_id')) : null;
            if ($this->filled('location_id') && $code && ! in_array($code->group, [ShiftGroup::Early, ShiftGroup::Late], true)) {
                $validator->errors()->add('location_id', __('errors.location_needs_shift'));
            }

            // effective location: the code's own (VEG/SEG) or the chosen one
            $locationId = $code?->location_id ?? ($this->filled('location_id') ? (int) $this->input('location_id') : null);
            if ($locationId && Location::whereKey($locationId)->value('code') === 'EGE' && ! Employee::find($this->input('employee_id'))->can_work_ege) {
                $validator->errors()->add($code?->location_id ? 'shift_code_id' : 'location_id', __('errors.not_ege_qualified'));
            }
            if ($locationId && Location::whereKey($locationId)->value('code') === 'SLK' && ! Employee::find($this->input('employee_id'))->canWorkSlk()) {
                $validator->errors()->add('shift_code_id', __('errors.not_slk_qualified'));
            }
        }];
    }
}
