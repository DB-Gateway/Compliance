<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use Illuminate\Validation\Rule;

class RecordBusinessPermitRequest extends IssueBusinessPermitRequest
{
    protected $errorBag = 'recordBusinessPermit';

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->filled('printed_expiry_date')) {
            $this->merge(['expiry_override_confirmed' => true]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return route('permits-licenses.sites.show', ['site' => $this->route('site'), 'tab' => 'business-permits']);
    }

    public function rules(): array
    {
        $fileRules = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];

        $rules = [
            ...parent::rules(),
            'receipt_number' => ['nullable', 'required_with:receipt_file', 'string', 'max:120'],
            'receipt_file' => ['nullable', 'required_with:receipt_number', ...$fileRules],
            'ctc_status' => ['required', Rule::in([BusinessPermitApplication::CTC_PENDING, BusinessPermitApplication::CTC_OBTAINED])],
            'ctc_file' => ['nullable', 'required_if:ctc_status,obtained', 'prohibited_if:ctc_status,pending', ...$fileRules],
            'printed_expiry_date' => ['nullable', 'date', Rule::when($this->filled('issued_date'), 'after_or_equal:issued_date')],
        ];
        if ($this->boolean('save_progress')) {
            $rules['remove_files'] = ['sometimes', 'array', 'max:3'];
            $rules['remove_files.*'] = ['string', 'distinct', Rule::in(['permit', 'receipt', 'ctc'])];
            $rules['issued_id'] = ['nullable', 'integer', 'prohibits:draft_id'];
            $rules['draft_id'] = ['nullable', 'integer'];
            $rules['issued_permit_number'] = ['nullable', 'string', 'max:120'];
            $rules['permit_file'] = $rules['receipt_file'] = ['nullable', ...$fileRules];
            $rules['receipt_number'] = ['nullable', 'string', 'max:120'];
            $rules['ctc_file'] = ['nullable', 'prohibited_if:ctc_status,pending', ...$fileRules];
        }
        return $rules;
    }
}
