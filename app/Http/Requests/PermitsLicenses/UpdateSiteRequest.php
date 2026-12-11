<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\FacilityOption;
use App\Models\Site;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSiteRequest extends FormRequest
{
    protected $errorBag = 'updateSite';

    public function authorize(): bool
    {
        $user = $this->user();
        /** @var Site|null $site */
        $site = $this->route('site');

        return $user !== null && $site !== null && $site->canUserManageBaselineDocs($user);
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
            'operating_name' => ['required', 'string', 'max:200'],
            'facility_type' => ['required', 'string', Rule::in(array_keys(Site::FACILITY_TYPES + FacilityOption::choices(FacilityOption::TYPE)))],
            'facility_classification' => ['required', 'string', Rule::in(array_keys(Site::CLASSIFICATIONS + FacilityOption::choices(FacilityOption::CLASSIFICATION)))],
            'has_workshop' => ['boolean'],
            'project_type' => ['nullable', 'string', Rule::in(array_keys(Site::PROJECT_TYPES))],
            'lease_reference_address' => ['required', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', Rule::in(array_keys(Site::REGIONS))],
        ];
    }
}
