<?php

namespace Database\Seeders;

use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Models\User;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class SampleDocumentRenewalSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing')) {
            return;
        }

        $samplePdfPath = database_path('seeders/samples/secretarys-certificate-sample.pdf');
        if (! is_file($samplePdfPath)) {
            throw new \RuntimeException("Sample PDF not found at {$samplePdfPath}");
        }

        $storage = app(PermitComplianceStorage::class);
        $uploader = User::query()
            ->whereIn('system_role', [User::ROLE_PERMITS_LICENSES, User::ROLE_SYSTEM_ADMIN])
            ->orderByRaw("CASE WHEN system_role = 'permits_licenses' THEN 0 ELSE 1 END")
            ->first();

        $today = CarbonImmutable::now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();

        $fairviewAddress = 'Neopolitan Business Center Blk 4 Lot 4, Regalado Avenue, Lagro, Novaliches, Quezon City';
        $cebuAddress = 'North Reclamation Area, Subangdaku, Mandaue City, Cebu';

        $company = Company::where('document_acronym', 'GFMC')->first() ?? Company::query()->firstOrCreate(
            ['legal_name' => 'Gateway Fairview Motors Corp.'],
            [
                'document_acronym' => 'GFMC',
                'legal_address' => $fairviewAddress,
                'tin' => '009-482-710-000',
                'is_active' => true,
                'created_by' => $uploader?->id,
            ]
        );

        // Site 1: Expired Mayor's / Business Permit + Expired Sanitary Permit prerequisite
        $fairviewSite = Site::query()->firstOrCreate(
            ['reference_code' => 'TEST-2026-001'],
            [
                'company_id' => $company->id,
                'operating_name' => 'Gateway Fairview Motors (Quezon City)',
                'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
                'property_tenure' => Site::TENURE_LEASED,
                'facility_type' => Site::FACILITY_TYPE_MAIN,
                'facility_classification' => '1S',
                'has_workshop' => false,
                'project_type' => null,
                'lease_reference_address' => $fairviewAddress,
                'city' => 'Quezon City',
                'region' => 'NCR District 2',
                'status' => 'active',
                'created_by' => $uploader?->id,
            ]
        );

        // Site 2: Expiring Soon Sanitary Permit & BFP FSIC with all prerequisites Ready
        $cebuSite = Site::query()->firstOrCreate(
            ['reference_code' => 'TEST-2026-002'],
            [
                'company_id' => $company->id,
                'operating_name' => 'Gateway Cebu North',
                'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
                'property_tenure' => Site::TENURE_LEASED,
                'facility_type' => Site::FACILITY_TYPE_MAIN,
                'facility_classification' => '1S',
                'has_workshop' => false,
                'project_type' => null,
                'lease_reference_address' => $cebuAddress,
                'city' => 'Cebu City',
                'region' => 'Visayas',
                'status' => 'active',
                'created_by' => $uploader?->id,
            ]
        );

        // Mark non-needed optional/construction items Not Applicable so the Prerequisites list stays uncluttered
        $waivedKeys = [
            SitePermit::TYPE_BUILDING_PERMIT => 'Existing operating leased facility — no active construction.',
            SitePermit::TYPE_OCCUPANCY_PERMIT => 'Existing operating leased facility — occupancy previously cleared.',
            SitePermit::TYPE_BUILDING_INSPECTION => 'Covered by lessor building management.',
            SitePermit::TYPE_DEALER_DENR => 'Sales showroom only — no service bay emissions.',
            SitePermit::TYPE_PCO_DENR_ACCREDITATION => 'Sales showroom only — no hazardous waste generation.',
            SitePermit::TYPE_DEALER_HWGR => 'Sales showroom only — no workshop waste stream.',
        ];

        foreach ([$fairviewSite, $cebuSite] as $site) {
            SitePrerequisiteDecision::query()->updateOrCreate(
                ['site_id' => $site->id, 'prerequisite_key' => SitePermit::TYPE_SANITARY_PERMIT],
                [
                    'applicability' => SitePrerequisiteDecision::APPLICABLE,
                    'not_applicable_reason' => null,
                    'decided_by' => $uploader?->id,
                    'decided_at' => now(),
                ]
            );

            foreach ($waivedKeys as $key => $reason) {
                SitePrerequisiteDecision::query()->updateOrCreate(
                    ['site_id' => $site->id, 'prerequisite_key' => $key],
                    [
                        'applicability' => SitePrerequisiteDecision::NOT_APPLICABLE,
                        'not_applicable_reason' => $reason,
                        'decided_by' => $uploader?->id,
                        'decided_at' => now(),
                    ]
                );
            }
        }

        // Seed Site 1 baseline & permits (with real attached PDF)
        $this->seedSitePermit($fairviewSite, SitePermit::TYPE_LEASE_CONTRACT, [
            'permit_number' => 'LEASE-QC-2025-001',
            'issued_date' => $today->subYear()->toDateString(),
            'expiry_date' => $today->addYears(3)->toDateString(),
            'file_name' => 'Lease_Contract_Gateway_Fairview.pdf',
        ], $samplePdfPath, $storage, $uploader);

        $this->seedSitePermit($fairviewSite, SitePermit::TYPE_TAX_DECLARATION, [
            'permit_number' => 'TD-QC-2025-1102',
            'issued_date' => $today->subYear()->toDateString(),
            'expiry_date' => null,
            'file_name' => 'Tax_Declaration_Gateway_Fairview.pdf',
        ], $samplePdfPath, $storage, $uploader);

        $this->seedSitePermit($fairviewSite, SitePermit::TYPE_RPT_DOCUMENT, [
            'permit_number' => 'RPT-QC-2026-4410',
            'issued_date' => $today->subMonths(6)->toDateString(),
            'expiry_date' => $today->addYear()->toDateString(),
            'file_name' => 'RPT_Receipt_Gateway_Fairview.pdf',
        ], $samplePdfPath, $storage, $uploader);

        $this->seedSitePermit($fairviewSite, SitePermit::TYPE_BFP_FSIC, [
            'permit_number' => 'FSIC-QC-2026-0731',
            'issued_date' => $today->subMonths(2)->toDateString(),
            'expiry_date' => $today->addMonths(10)->toDateString(),
            'printed_address' => $fairviewAddress,
            'file_name' => 'BFP_FSIC_Gateway_Fairview_2026.pdf',
        ], $samplePdfPath, $storage, $uploader);

        // Expired Sanitary Permit on Site 1 (demonstrates Needed prerequisite + direct link + expired renewal)
        $this->seedSitePermit($fairviewSite, SitePermit::TYPE_SANITARY_PERMIT, [
            'permit_number' => 'SP-2025-01402',
            'issued_date' => $today->subYear()->subDays(11)->toDateString(),
            'expiry_date' => $today->subDays(11)->toDateString(),
            'printed_address' => $fairviewAddress,
            'file_name' => 'Secretarys_Certificate_Sanitary_Fairview.pdf',
        ], $samplePdfPath, $storage, $uploader);

        // Expired Mayor's / Business Permit on Site 1 (expired 5 days ago, attached with real Secretary's Certificate PDF)
        if (! BusinessPermitApplication::query()->where('site_id', $fairviewSite->id)->exists()) {
            $storedBpFile = $storage->storeFromLocalPath(
                $samplePdfPath,
                'Secretarys_Certificate_Gateway_Fairview.pdf',
                "business-permits/site-{$fairviewSite->id}/seed",
                'application/pdf'
            );

            BusinessPermitApplication::query()->create([
                'site_id' => $fairviewSite->id,
                'application_reference' => 'BP-2025-04821',
                'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
                'permit_year' => $today->year,
                'status' => BusinessPermitApplication::STATUS_ISSUED,
                'started_by' => $uploader?->id,
                'started_at' => $today->subYear(),
                'issued_permit_number' => 'BP-2025-04821',
                'issued_date' => $today->subYear()->subDays(5)->toDateString(),
                'printed_expiry_date' => $today->subDays(5)->toDateString(),
                'confirmed_expiry_date' => $today->subDays(5)->toDateString(),
                'expiry_override_confirmed' => false,
                'permit_file_path' => $storedBpFile['file_path'],
                'permit_original_file_name' => $storedBpFile['original_file_name'],
                'permit_file_sha256' => $storedBpFile['file_sha256'],
                'printed_address' => $fairviewAddress,
                'compared_reference_address' => $fairviewAddress,
                'address_check_status' => SitePermit::ADDRESS_MATCHED,
                'address_check_message' => 'Printed address matches the lease reference address.',
                'issued_by' => $uploader?->id,
                'issued_recorded_at' => $today->subYear()->subDays(5),
                'ctc_status' => BusinessPermitApplication::CTC_OBTAINED,
            ]);
        }

        // Seed Site 2 baseline & Expiring Soon permits (all prerequisites Ready, attached with real PDF)
        $this->seedSitePermit($cebuSite, SitePermit::TYPE_LEASE_CONTRACT, [
            'permit_number' => 'LEASE-CEB-2025-009',
            'issued_date' => $today->subYear()->toDateString(),
            'expiry_date' => $today->addYears(2)->toDateString(),
            'file_name' => 'Lease_Contract_Cebu_North.pdf',
        ], $samplePdfPath, $storage, $uploader);

        $this->seedSitePermit($cebuSite, SitePermit::TYPE_TAX_DECLARATION, [
            'permit_number' => 'TD-CEB-2025-3310',
            'issued_date' => $today->subYear()->toDateString(),
            'expiry_date' => null,
            'file_name' => 'Tax_Declaration_Cebu_North.pdf',
        ], $samplePdfPath, $storage, $uploader);

        $this->seedSitePermit($cebuSite, SitePermit::TYPE_RPT_DOCUMENT, [
            'permit_number' => 'RPT-CEB-2026-2290',
            'issued_date' => $today->subMonths(5)->toDateString(),
            'expiry_date' => $today->addYear()->toDateString(),
            'file_name' => 'RPT_Receipt_Cebu_North.pdf',
        ], $samplePdfPath, $storage, $uploader);

        // Expiring Soon Sanitary Permit (expires in 14 days, all prerequisites Ready)
        $this->seedSitePermit($cebuSite, SitePermit::TYPE_SANITARY_PERMIT, [
            'permit_number' => 'SP-2025-01904',
            'issued_date' => $today->subYear()->addDays(14)->toDateString(),
            'expiry_date' => $today->addDays(14)->toDateString(),
            'printed_address' => $cebuAddress,
            'file_name' => 'Secretarys_Certificate_Sanitary_Cebu_North.pdf',
        ], $samplePdfPath, $storage, $uploader);

        // Expiring Soon BFP FSIC (expires in 20 days, all prerequisites Ready)
        $this->seedSitePermit($cebuSite, SitePermit::TYPE_BFP_FSIC, [
            'permit_number' => 'FSIC-2025-08812',
            'issued_date' => $today->subYear()->addDays(20)->toDateString(),
            'expiry_date' => $today->addDays(20)->toDateString(),
            'printed_address' => $cebuAddress,
            'file_name' => 'Secretarys_Certificate_FSIC_Cebu_North.pdf',
        ], $samplePdfPath, $storage, $uploader);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedSitePermit(
        Site $site,
        string $permitType,
        array $attributes,
        string $samplePdfPath,
        PermitComplianceStorage $storage,
        ?User $uploader
    ): void {
        if ($site->currentPermits()->where('permit_type', $permitType)->exists()) {
            return;
        }

        $stored = $storage->storeFromLocalPath(
            $samplePdfPath,
            (string) $attributes['file_name'],
            "site-permits/site-{$site->id}/{$permitType}",
            'application/pdf'
        );

        $requiresAddress = in_array($permitType, SitePermit::ADDRESS_CHECKED_TYPES, true);
        $printedAddress = $requiresAddress
            ? (string) ($attributes['printed_address'] ?? $site->lease_reference_address)
            : null;

        SitePermit::query()->create([
            'site_id' => $site->id,
            'permit_type' => $permitType,
            'version_number' => 1,
            'is_current' => true,
            'permit_number' => $attributes['permit_number'],
            'issued_date' => $attributes['issued_date'] ?? null,
            'expiry_date' => $attributes['expiry_date'] ?? null,
            'file_path' => $stored['file_path'],
            'original_file_name' => $stored['original_file_name'],
            'mime_type' => $stored['mime_type'],
            'file_size' => $stored['file_size'],
            'file_sha256' => $stored['file_sha256'],
            'printed_address' => $printedAddress,
            'compared_reference_address' => $requiresAddress ? $site->lease_reference_address : null,
            'address_check_status' => $requiresAddress ? SitePermit::ADDRESS_MATCHED : SitePermit::ADDRESS_NOT_APPLICABLE,
            'address_check_message' => $requiresAddress ? 'Printed address matches the lease reference address.' : null,
            'uploaded_by' => $uploader?->id,
        ]);
    }
}
