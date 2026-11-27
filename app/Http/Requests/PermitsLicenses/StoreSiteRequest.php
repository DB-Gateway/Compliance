<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSiteRequest extends FormRequest
{
    protected $errorBag = 'createSite';

    public function authorize(): bool
    {
        return $this->user()?->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_SYSTEM_ADMIN) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'has_workshop' => $this->boolean('has_workshop'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'operating_name' => ['required', 'string', 'max:200'],
            'origin_type' => ['nullable', 'string', Rule::in(array_keys(Site::ORIGINS))],
            'facility_type' => ['required', 'string', Rule::in(array_keys(Site::FACILITY_TYPES))],
            'facility_classification' => ['required', 'string', Rule::in(array_keys(Site::CLASSIFICATIONS))],
            'has_workshop' => ['boolean'],
            'project_type' => ['nullable', 'string', Rule::in(array_keys(Site::PROJECT_TYPES))],
            'lease_reference_address' => ['required', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', Rule::in(array_keys(Site::REGIONS))],
        ];
    }
}
