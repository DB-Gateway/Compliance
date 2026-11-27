<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class RecordPermitReceiptRequest extends FormRequest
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
            'receipt_number' => ['required', 'string', 'max:120'],
            'receipt_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }
}
