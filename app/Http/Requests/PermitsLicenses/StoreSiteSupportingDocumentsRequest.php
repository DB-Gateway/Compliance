<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class StoreSiteSupportingDocumentsRequest extends FormRequest
{
    protected $errorBag = 'uploadSupportingDocuments';

    public function authorize(): bool
    {
        $user = $this->user();
        /** @var Site|null $site */
        $site = $this->route('site');

        return $user !== null
            && $site !== null
            && $user->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_SYSTEM_ADMIN);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'applicant_company_id' => ['required', 'integer', 'min:1'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var Site|null $site */
            $site = $this->route('site');
            if ($site && ! $site->company?->is_active) {
                $validator->errors()->add('files', 'Archived companies are read-only.');

                return;
            }

            $allowedKeys = array_keys(CorporateDocument::SHARED_TYPES);
            $submittedFiles = $this->file('files', []);

            if (! is_array($submittedFiles)) {
                $validator->errors()->add('files', 'Choose at least one corporate document file to upload.');

                return;
            }

            $validUploadCount = 0;
            foreach ($submittedFiles as $key => $file) {
                if (! in_array((string) $key, $allowedKeys, true)) {
                    $validator->errors()->add("files.{$key}", 'Invalid supporting corporate document type.');

                    continue;
                }

                if ($file instanceof UploadedFile) {
                    $validUploadCount++;
                }
            }

            if ($validUploadCount === 0) {
                $validator->errors()->add('files', 'Choose at least one corporate document file to upload.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'applicant_company_id.required' => 'Reload the dealer before uploading to confirm the applicant company.',
            'files.required' => 'Choose at least one corporate document file to upload.',
            'files.*.mimes' => 'Supporting documents must be a PDF, JPG, or PNG file.',
            'files.*.max' => 'Each supporting document must not exceed 10 MB.',
        ];
    }
}
