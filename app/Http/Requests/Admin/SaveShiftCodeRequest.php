<?php

namespace App\Http\Requests\Admin;

use App\Enums\ShiftGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveShiftCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-master-data');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'alpha_num:ascii', 'max:5', Rule::unique('shift_codes', 'code')->ignore($this->route('shiftCode'))],
            'label' => ['required', 'string', 'max:60'],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'group' => ['required', Rule::enum(ShiftGroup::class)],
            'starts_at' => ['nullable', 'date_format:H:i', 'required_with:ends_at'],
            'ends_at' => ['nullable', 'date_format:H:i', 'required_with:starts_at'],
            'hours' => ['required', 'numeric', 'min:0', 'max:24'],
            'counts_as_work' => ['boolean'],
            'is_vacation' => ['boolean'],
            'confidential' => ['boolean'],
            'active' => ['boolean'],
        ];
    }
}
