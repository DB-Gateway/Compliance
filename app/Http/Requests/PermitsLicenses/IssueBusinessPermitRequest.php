<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class IssueBusinessPermitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(User::ROLE_PERMITS_LICENSES, User::ROLE_SYSTEM_ADMIN) ?? false;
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
        return [
            'issued_permit_number' => ['required', 'string', 'max:120'],
            'issued_date' => ['required', 'date'],
            'printed_expiry_date' => ['nullable', 'date'],
            'expiry_override_confirmed' => ['boolean'],
            'printed_address' => ['required', 'string', 'max:1000'],
            'permit_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var BusinessPermitApplication|null $application */
            $application = $this->route('application');
            if (! $application || ! filled($this->input('printed_expiry_date'))) {
                return;
            }

            try {
                $printed = CarbonImmutable::parse((string) $this->input('printed_expiry_date'))->toDateString();
            } catch (\Throwable) {
                return;
            }

            $defaultDec31 = sprintf('%04d-12-31', (int) $application->permit_year);

            if ($printed !== $defaultDec31 && ! $this->boolean('expiry_override_confirmed')) {
                $validator->errors()->add(
                    'expiry_override_confirmed',
                    "The printed expiry date ({$printed}) differs from the default December 31, {$application->permit_year}. Confirm that the printed date is correct before recording issuance."
                );
            }
        });
    }
}
