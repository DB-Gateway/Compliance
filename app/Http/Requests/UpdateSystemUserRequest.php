<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSystemUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasFullAccess() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => strtolower(trim($this->input('username')))]);
        }

        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [...User::USERNAME_RULES, Rule::unique('users', 'username')->ignore($user)],
            'email' => ['nullable', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'system_role' => [
                'required',
                Rule::in(array_keys(User::ROLES)),
            ],
            'department' => ['nullable', 'string', 'max:100'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'account_status' => ['sometimes', 'required', Rule::in(array_keys(User::STATUSES))],
            'expected_system_role' => ['sometimes', 'required', Rule::in(array_keys(User::ROLES))],
            'expected_account_status' => ['sometimes', 'required', Rule::in(array_keys(User::STATUSES))],
            'assigned_branch_ids' => ['nullable', 'array'],
            'assigned_branch_ids.*' => ['integer', 'exists:branches,id'],
            'assigned_branches_present' => ['sometimes', 'accepted'],
        ];
    }
}
