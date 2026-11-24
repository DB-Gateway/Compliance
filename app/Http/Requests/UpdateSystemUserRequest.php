<?php

namespace App\Http\Requests;

use App\Models\Branch;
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
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [...User::USERNAME_RULES, Rule::unique('users', 'username')->ignore($user)],
            'system_role' => [
                'required',
                Rule::in(array_keys(User::ROLES)),
            ],
            'department' => ['nullable', 'string', 'max:100'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'account_status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_INACTIVE, User::STATUS_SUSPENDED])],
            'assigned_branch_ids' => ['nullable', 'array'],
            'assigned_branch_ids.*' => ['integer', 'exists:branches,id'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $areaId = $this->input('area_id');
                $branchId = $this->input('branch_id');

                if ($branchId && $areaId) {
                    $branch = Branch::find($branchId);

                    if ($branch && (int) $branch->area_id !== (int) $areaId) {
                        $validator->errors()->add(
                            'branch_id',
                            'The selected branch does not belong to the selected area.'
                        );
                    }
                }
            },
        ];
    }
}
