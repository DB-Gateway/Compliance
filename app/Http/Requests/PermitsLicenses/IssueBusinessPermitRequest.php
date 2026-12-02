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
            'issued_date' => ['nullable', 'date'],
            'printed_expiry_date' => ['nullable', 'date'],
            'expiry_override_confirmed' => ['boolean'],
            'printed_address' => ['nullable', 'string', 'max:1000'],
            'permit_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function permitYear(): int
    {
        $date = $this->input('issued_date') ?? $this->input('printed_expiry_date');

        return $date ? CarbonImmutable::parse($date)->year : now('Asia/Manila')->year;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var BusinessPermitApplication|null $application */
            $application = $this->route('application');
            if ($validator->errors()->isNotEmpty() || ! filled($this->input('printed_expiry_date'))) {
                return;
            }

            try {
                $printed = CarbonImmutable::parse((string) $this->input('printed_expiry_date'))->toDateString();
            } catch (\Throwable) {
                return;
            }

            $year = $application?->permit_year ?? $this->permitYear();
            $defaultDec31 = sprintf('%04d-12-31', $year);

            if ($printed !== $defaultDec31 && ! $this->boolean('expiry_override_confirmed')) {
                $validator->errors()->add(
                    'expiry_override_confirmed',
                    "The printed expiry date ({$printed}) differs from the default December 31, {$year}. Confirm that the printed date is correct before recording issuance."
                );
            }
        });
    }
}
