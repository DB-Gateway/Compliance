<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordPermitCtcRequest extends FormRequest
{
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
            'ctc_status' => [
                'required',
                'string',
                Rule::in([BusinessPermitApplication::CTC_PENDING, BusinessPermitApplication::CTC_OBTAINED]),
            ],
            'ctc_file' => [
                'nullable',
                'required_if:ctc_status,'.BusinessPermitApplication::CTC_OBTAINED,
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:10240',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ctc_file.required_if' => 'Upload the Certified True Copy (CTC) file when marking CTC as Obtained.',
        ];
    }
}
