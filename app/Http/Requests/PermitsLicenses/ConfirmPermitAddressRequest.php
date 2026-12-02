<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\SitePermit;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class ConfirmPermitAddressRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'reviewed_reference_address' => ['nullable', 'string'],
        ];
    }

    public function ensureCurrentComparison(SitePermit|BusinessPermitApplication $permit, ?string $originalReference): void
    {
        $reviewedReference = $this->input('reviewed_reference_address', $originalReference);
        if ($permit->address_check_status !== SitePermit::ADDRESS_MATERIAL_MISMATCH
            || $reviewedReference !== $permit->compared_reference_address) {
            throw ValidationException::withMessages(['reason' => 'The address comparison changed. Review the current addresses before confirming.']);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Provide an explanation confirming the permit refers to the same site.',
            'reason.min' => 'Provide a clearer explanation (at least 10 characters) for confirming the same site.',
        ];
    }
}
