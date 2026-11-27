<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartBusinessPermitRequest extends FormRequest
{
    protected $errorBag = 'startBusinessPermit';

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
            'application_type' => ['required', 'string', Rule::in(array_keys(BusinessPermitApplication::TYPES))],
            'permit_year' => ['required', 'integer', 'between:2020,2100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
