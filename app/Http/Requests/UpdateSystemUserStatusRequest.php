<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSystemUserStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasFullAccess() ?? false;
    }

    public function rules(): array
    {
        return [
            'account_status' => ['required', Rule::in(array_keys(User::STATUSES))],
            'expected_system_role' => ['required', Rule::in(array_keys(User::ROLES))],
            'expected_account_status' => ['required', Rule::in(array_keys(User::STATUSES))],
        ];
    }
}
