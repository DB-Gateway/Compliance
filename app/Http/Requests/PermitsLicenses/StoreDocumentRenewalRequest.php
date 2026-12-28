<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use App\Services\PermitsLicenses\DocumentRenewalService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreDocumentRenewalRequest extends FormRequest
{
    protected $errorBag = 'renewalUpload';

    public function authorize(): bool
    {
        $user = $this->user();
        /** @var Site|null $site */
        $site = $this->route('site');
        $documentType = (string) $this->route('documentType', '');

        if (! $user || ! $site || ! $user->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_SYSTEM_ADMIN)) {
            return false;
        }

        if (in_array($documentType, SitePermit::DND_HANDOFF_TYPES, true)) {
            return $site->canUserManageBaselineDocs($user);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'expiry_override_confirmed' => $this->boolean('expiry_override_confirmed'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $documentType = (string) $this->route('documentType', '');
        $service = app(DocumentRenewalService::class);

        $requiresExpiry = $service->requiresExpiryDate($documentType);
        $isPco = $documentType === SitePermit::TYPE_PCO_DENR_ACCREDITATION;
        $isDti = $documentType === SitePermit::TYPE_DTI_PERMIT;
        $isBusinessPermit = $documentType === DocumentRenewalService::TYPE_BUSINESS_PERMIT;
        $expiryMinimum = $this->filled('issued_date') ? 'issued_date' : now(config('compliance.sla.timezone', 'Asia/Manila'))->toDateString();

        return [
            ...($service->isValidDocumentType($documentType) && $documentType !== DocumentRenewalService::TYPE_BUSINESS_PERMIT
                ? ['current_permit_id' => ['required', 'integer', 'min:0']] : []),
            'permit_number' => ['nullable', 'string', 'max:120'],
            'issued_date' => ['nullable', 'date'],
            'expiry_date' => [
                $requiresExpiry ? 'required' : 'nullable',
                'date',
                'after_or_equal:'.$expiryMinimum,
                ...($isBusinessPermit ? ['after_or_equal:'.now(config('compliance.sla.timezone', 'Asia/Manila'))->toDateString()] : []),
            ],
            'expiry_override_confirmed' => ['boolean'],
            'printed_address' => ['nullable', 'string', 'max:1000'],
            'dti_star_rating' => $isDti ? ['nullable', 'integer', 'between:1,5'] : ['nullable'],
            'pco_name' => $isPco ? ['required', 'string', 'max:180'] : ['nullable', 'string', 'max:180'],
            'permit_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! filled($this->input('expiry_date'))) {
                return;
            }

            try {
                $expiry = CarbonImmutable::parse((string) $this->input('expiry_date'))->startOfDay();
            } catch (\Throwable) {
                return;
            }

            /** @var Site|null $site */
            $site = $this->route('site');
            $documentType = (string) $this->route('documentType', '');
            if ($site !== null) {
                $service = app(DocumentRenewalService::class);
                $currentExpiry = $documentType === DocumentRenewalService::TYPE_BUSINESS_PERMIT
                    ? $service->latestIssuedBusinessPermit($site)?->confirmed_expiry_date
                    : $site->currentPermits()->where('permit_type', $documentType)->first()?->expiry_date;

                if ($currentExpiry !== null && $expiry->lt(CarbonImmutable::parse($currentExpiry->toDateString())->startOfDay())) {
                    $validator->errors()->add(
                        'expiry_date',
                        'The new expiry date cannot be before the current expiry date ('.$currentExpiry->format('F j, Y').').'
                    );
                }
            }

            if ($documentType !== DocumentRenewalService::TYPE_BUSINESS_PERMIT) {
                return;
            }

            $defaultDec31 = sprintf('%04d-12-31', $expiry->year);
            if ($expiry->toDateString() !== $defaultDec31 && ! $this->boolean('expiry_override_confirmed')) {
                $validator->errors()->add(
                    'expiry_override_confirmed',
                    "The printed expiry date ({$expiry->toDateString()}) differs from December 31, {$expiry->year}. Confirm that the printed date is correct before recording the renewal."
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_permit_id.required' => 'Reload this permit before saving to confirm the version you are renewing.',
            'permit_number.required' => 'Please enter the new permit or certificate number.',
            'expiry_date.required' => 'Please enter the new expiry date shown on the renewed document.',
            'expiry_date.after_or_equal' => 'The expiry date must be on or after the issue date and, for Business Permit renewals, today.',
            'permit_file.required' => 'Please choose the new renewed document file to upload.',
            'permit_file.mimes' => 'Only PDF, JPG, or PNG files are accepted.',
            'permit_file.max' => 'The uploaded file must be 10 MB or smaller.',
            'pco_name.required' => 'Please enter the Pollution Control Officer name.',
        ];
    }
}
