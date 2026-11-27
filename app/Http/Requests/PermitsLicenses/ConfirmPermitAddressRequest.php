<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmPermitAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_SYSTEM_ADMIN) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Provide an explanation confirming the permit refers to the same site.',
            'reason.min' => 'Provide a clearer explanation (at least 10 characters) for confirming the same site.',
        ];
    }
}
