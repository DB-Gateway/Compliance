<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StoreSitePermitRequest extends FormRequest
{
    protected $errorBag = 'uploadSitePermit';

    public function authorize(): bool
    {
        $user = $this->user();
        /** @var Site|null $site */
        $site = $this->route('site');

        if (! $user || ! $site || ! $user->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_SYSTEM_ADMIN)) {
            return false;
        }

        $permitType = (string) $this->input('permit_type', '');
        if (in_array($permitType, SitePermit::DND_HANDOFF_TYPES, true)) {
            return $site->canUserManageBaselineDocs($user);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'pco_covered_site_confirmed' => $this->boolean('pco_covered_site_confirmed'),
            'keep_existing_file' => $this->boolean('keep_existing_file'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $permitType = (string) $this->input('permit_type', '');
        $requiresExpiry = in_array($permitType, SitePermit::EXPIRING_TYPES_REQUIRING_DATE, true);
        $isPco = $permitType === SitePermit::TYPE_PCO_DENR_ACCREDITATION;
        $isDti = $permitType === SitePermit::TYPE_DTI_PERMIT;
        $isBir = $permitType === SitePermit::TYPE_BIR_REGISTRATION_OCN;
        /** @var Site|null $site */
        $site = $this->route('site');
        $existingPermit = $this->boolean('keep_existing_file') && $site && $permitType !== ''
            ? $site->currentPermit($permitType)
            : null;
        $canReuseExistingFile = $existingPermit !== null
            && filled($existingPermit->file_path)
            && Storage::disk('local')->exists($existingPermit->file_path);

        return [
            'permit_type' => ['required', 'string', Rule::in(array_keys(SitePermit::TYPES))],
            'permit_number' => [$isBir ? 'nullable' : 'required', 'string', 'max:120'],
            'issued_date' => ['nullable', 'date'],
            'expiry_date' => $isBir
                ? ['nullable', 'date']
                : [$requiresExpiry ? 'required' : 'nullable', 'date'],
            'dti_star_rating' => $isDti ? ['nullable', 'integer', 'between:1,5'] : ['nullable'],
            'pco_name' => ['nullable', 'string', 'max:180'],
            'pco_covered_site_confirmed' => $isPco ? ['accepted'] : ['boolean'],
            'bir_ocn' => $isBir ? ['required', 'string', 'max:120'] : ['nullable', 'string', 'max:120'],
            'bir_tin' => $isBir ? ['required', 'string', 'max:50'] : ['nullable', 'string', 'max:50'],
            'printed_address' => ['nullable', 'string', 'max:1000'],
            'current_permit_id' => ['required', 'integer', 'min:0'],
            'keep_existing_file' => ['boolean'],
            'permit_file' => [$canReuseExistingFile ? 'nullable' : 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_permit_id.required' => 'Reload the page before saving this permit.',
            'printed_address.required' => 'Enter the address printed on the permit for lease-address verification.',
            'pco_covered_site_confirmed.accepted' => 'Confirm that the PCO accreditation explicitly covers this dealership site.',
            'bir_ocn.required' => 'Enter the BIR Official Certificate Number (OCN).',
            'bir_tin.required' => 'Enter the site/branch TIN.',
        ];
    }
}
