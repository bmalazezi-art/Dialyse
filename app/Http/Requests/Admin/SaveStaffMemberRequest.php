<?php

namespace App\Http\Requests\Admin;

use App\Enums\EmployeeRole;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * One person = a login (users) + optionally a row in the roster (employees).
 */
class SaveStaffMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-master-data');
    }

    public function rules(): array
    {
        /** @var User|null $member */
        $member = $this->route('user');
        $inRoster = $this->boolean('in_roster');
        // people without a login (staff logins switched off) need no email or password
        $login = config('dialyse.staff_login') || $this->input('access_role') === UserRole::Admin->value;

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => [Rule::requiredIf($login && ! $member), 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($member?->id)],
            'access_role' => ['required', Rule::enum(UserRole::class)],
            // New people normally get an invitation email and choose their own password.
            'send_invite' => ['boolean'],
            'password' => [Rule::requiredIf($login && ! $member && ! $this->boolean('send_invite')), 'nullable', 'string', Password::min(8)],
            'in_roster' => ['boolean'],
            'role' => [Rule::requiredIf($inRoster), 'nullable', Rule::enum(EmployeeRole::class)],
            'employment_pct' => [Rule::requiredIf($inRoster), 'nullable', 'integer', 'min:5', 'max:100'],
            'vacation_days_per_year' => [Rule::requiredIf($inRoster), 'nullable', 'numeric', 'min:0', 'max:60'],
            'opening_balance' => ['nullable', 'numeric', 'min:-500', 'max:500'],
            'is_core' => ['boolean'],
            'can_work_ege' => ['boolean'],
            'ege_only' => ['boolean'],
            'can_do_pd' => ['boolean'],
            'can_work_slk' => ['boolean'],
            'slk_only' => ['boolean'],
            'can_lead' => ['boolean'],
            'free_weekdays' => ['nullable', 'array', 'max:6'],
            'free_weekdays.*' => ['integer', 'distinct', 'between:1,7'],
            'office_weekdays' => ['nullable', 'array', 'max:6'],
            'office_weekdays.*' => ['integer', 'distinct', 'between:1,7'],
            'work_with_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('employees', 'id')],
            'active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $member = $this->route('user');

                // Do not let an admin lock themselves out.
                if ($member?->is($this->user()) && $this->input('access_role') !== UserRole::Admin->value) {
                    $validator->errors()->add('access_role', __('errors.self_admin'));
                }

                // A person already in the roster keeps their row (history); deactivate instead.
                if ($member?->employee && ! $this->boolean('in_roster')) {
                    $validator->errors()->add('in_roster', __('errors.keep_in_roster'));
                }
            },
        ];
    }
}
