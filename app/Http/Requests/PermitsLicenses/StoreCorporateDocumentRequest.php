<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\CorporateDocument;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCorporateDocumentRequest extends FormRequest
{
    protected $errorBag = 'uploadCorporateDocument';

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
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'document_type' => ['required', 'string', Rule::in(array_keys(CorporateDocument::uploadTypesFor($this->user())))],
            'document_label' => ['nullable', 'string', 'max:200'],
            'document_number' => ['nullable', 'string', 'max:120'],
            'filing_date' => ['nullable', 'date'],
            'effective_date' => ['nullable', 'date'],
            'document_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($company = $this->route('company')) {
            $this->merge(['company_id' => $company]);
        }
    }
}
