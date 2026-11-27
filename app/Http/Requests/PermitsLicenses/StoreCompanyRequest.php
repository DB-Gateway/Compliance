<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreCompanyRequest extends FormRequest
{
    protected $errorBag = 'createCompany';

    public function authorize(): bool
    {
        return $this->user()?->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_SYSTEM_ADMIN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'legal_name' => trim((string) $this->input('legal_name', '')),
            'legal_address' => trim((string) $this->input('legal_address', '')),
            'tin' => filled($this->input('tin')) ? trim((string) $this->input('tin')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:200', 'unique:companies,legal_name'],
            'legal_address' => ['required', 'string', 'max:1000'],
            'tin' => ['nullable', 'string', 'max:50'],
        ];
    }
}
