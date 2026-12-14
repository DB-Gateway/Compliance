<?php

namespace App\Http\Requests\Bir;

use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class StoreBirSupportingDocumentRequest extends FormRequest
{
    protected $errorBag = 'uploadSupportingDocuments';

    public function authorize(): bool
    {
        $user = $this->user();
        /** @var DealerApplication|null $dealerApplication */
        $dealerApplication = $this->route('dealerApplication');

        return $user !== null
            && $dealerApplication !== null
            && $dealerApplication->site !== null
            && $user->hasRole(User::ROLE_BIR, User::ROLE_SYSTEM_ADMIN);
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
            /** @var DealerApplication|null $dealerApplication */
            $dealerApplication = $this->route('dealerApplication');
            $company = $dealerApplication?->site?->company;

            if (! $company || ! $company->is_active) {
                $validator->errors()->add('files', 'Archived companies are read-only.');

                return;
            }

            $allowedKeys = array_keys(CorporateDocument::BIR_TYPES);
            $submittedFiles = $this->file('files', []);

            if (! is_array($submittedFiles)) {
                $validator->errors()->add('files', 'Choose a Financial Statement file to upload.');

                return;
            }

            $validUploadCount = 0;
            foreach ($submittedFiles as $key => $file) {
                if (! in_array((string) $key, $allowedKeys, true)) {
                    $validator->errors()->add("files.{$key}", 'BIR can only upload Financial Statement documents.');

                    continue;
                }

                if ($file instanceof UploadedFile) {
                    $validUploadCount++;
                }
            }

            if ($validUploadCount === 0) {
                $validator->errors()->add('files', 'Choose a Financial Statement file to upload.');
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
            'files.required' => 'Choose a Financial Statement file to upload.',
            'files.*.mimes' => 'Financial Statement must be a PDF, JPG, or PNG file.',
            'files.*.max' => 'Financial Statement must not exceed 10 MB.',
        ];
    }
}
