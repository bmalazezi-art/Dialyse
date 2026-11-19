<?php

namespace App\Http\Requests;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\ShiftGroup;
use App\Models\ShiftCode;
use App\Models\StaffRequest;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStaffRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('submit-requests');
    }

    protected function prepareForValidation(): void
    {
        // Single-day types: end = start
        if (in_array($this->input('type'), [RequestType::WishWork->value, RequestType::Swap->value], true) || ! $this->filled('end_date')) {
            $this->merge(['end_date' => $this->input('start_date')]);
        }
    }

    public function rules(): array
    {
        $type = $this->input('type');

        return [
            'type' => ['required', Rule::enum(RequestType::class)],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'shift_code_id' => [Rule::requiredIf($type === RequestType::WishWork->value), 'nullable', 'integer', Rule::exists('shift_codes', 'id')],
            'swap_with_employee_id' => [Rule::requiredIf($type === RequestType::Swap->value), 'nullable', 'integer', Rule::exists('employees', 'id')->where('active', true)],
            'message' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $employee = $this->user()->employee;
            $start = CarbonImmutable::parse($this->input('start_date'));
            $end = CarbonImmutable::parse($this->input('end_date'));

            if ($start->diffInDays($end) > 30) {
                $validator->errors()->add('end_date', __('errors.request_too_long'));
            }

            if ($this->input('type') === RequestType::WishWork->value) {
                $code = ShiftCode::find($this->input('shift_code_id'));
                if (! in_array($code->group, [ShiftGroup::Early, ShiftGroup::Late], true)) {
                    $validator->errors()->add('shift_code_id', __('errors.wish_needs_shift'));
                }
            }

            if ((int) $this->input('swap_with_employee_id') === $employee->id) {
                $validator->errors()->add('swap_with_employee_id', __('errors.swap_self'));
            }

            $overlaps = StaffRequest::where('employee_id', $employee->id)
                ->where('status', RequestStatus::Open)
                ->where('start_date', '<=', $end->toDateString())
                ->where('end_date', '>=', $start->toDateString())
                ->exists();
            if ($overlaps) {
                $validator->errors()->add('start_date', __('errors.request_overlaps'));
            }
        }];
    }
}
