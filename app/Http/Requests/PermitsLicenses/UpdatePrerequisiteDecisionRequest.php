<?php

namespace App\Http\Requests\PermitsLicenses;

use App\Models\Site;
use App\Models\SitePrerequisiteDecision;
use App\Models\User;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePrerequisiteDecisionRequest extends FormRequest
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
            'applicability' => [
                'required',
                'string',
                Rule::in([
                    SitePrerequisiteDecision::APPLICABLE,
                    SitePrerequisiteDecision::NOT_APPLICABLE,
                ]),
            ],
            'not_applicable_reason' => [
                'nullable',
                'required_if:applicability,'.SitePrerequisiteDecision::NOT_APPLICABLE,
                'string',
                'min:5',
                'max:1000',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var Site|null $site */
            $site = $this->route('site');
            $key = (string) $this->route('prerequisiteKey');

            if (! $site) {
                return;
            }

            if ($this->input('applicability') === SitePrerequisiteDecision::NOT_APPLICABLE) {
                $evaluator = app(GreenPrerequisiteEvaluator::class);
                if (! $evaluator->canMarkNotApplicable($site, $key)) {
                    $validator->errors()->add(
                        'applicability',
                        'This prerequisite cannot be marked Not Applicable for this site.'
                    );
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'not_applicable_reason.required_if' => 'Provide a reason when marking a prerequisite as Not Applicable.',
        ];
    }
}
