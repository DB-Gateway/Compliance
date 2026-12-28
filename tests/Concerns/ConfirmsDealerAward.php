<?php

namespace Tests\Concerns;

use Illuminate\Http\UploadedFile;

trait ConfirmsDealerAward
{
    private function confirmedAward(): array
    {
        return $this->awardDocuments() + ['files' => $this->awardUploads()];
    }

    private function awardDocuments(): array
    {
        return [
            'facility_classification' => '3S (Sales, Service, Spare Parts)',
            'facility_type' => 'Main Dealership',
            'facility_hub' => 'Standalone',
            'documents' => [
                'business_plan' => ['status' => 'approved'],
                'notice_of_award' => ['status' => 'signed_and_notarized'],
            ],
        ];
    }

    private function awardUploads(): array
    {
        return [
            'bp_final_file_input' => UploadedFile::fake()->createWithContent('Final_Business_Plan.pdf', "%PDF-1.4\nPlan\n%%EOF"),
            'noa_award_file_input' => UploadedFile::fake()->createWithContent('Notice_of_Award.pdf', "%PDF-1.4\nAward\n%%EOF"),
        ];
    }
}
