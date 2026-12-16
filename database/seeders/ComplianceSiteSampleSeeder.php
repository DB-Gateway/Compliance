<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Optional realistic development sample data for Permits & Licenses walkthroughs.
 * Run with: php artisan db:seed --class=ComplianceSiteSampleSeeder
 */
class ComplianceSiteSampleSeeder extends Seeder
{
    public function run(): void
    {
        $actor = User::where('system_role', User::ROLE_PERMITS_LICENSES)->first()
            ?? User::where('system_role', User::ROLE_SYSTEM_ADMIN)->first();

        $ncrArea = Area::where('code', 'NCR')->first();
        $northLuzon = Area::where('code', 'NORTH-LUZON')->first() ?? $ncrArea;
        $visayas = Area::where('code', 'VISAYAS')->first() ?? $ncrArea;

        $motors = Company::firstOrCreate(
            ['legal_name' => 'Gateway Motors Philippines Inc.'],
            [
                'legal_address' => '1188 EDSA Balintawak, Quezon City, Metro Manila 1106',
                'tin' => '008-451-220-00000',
                'is_active' => true,
                'created_by' => $actor?->id,
            ]
        );

        $northCorp = Company::firstOrCreate(
            ['legal_name' => 'Gateway North Luzon Automotive Corp.'],
            [
                'legal_address' => 'McArthur Highway, Brgy. Dolores, City of San Fernando, Pampanga 2000',
                'tin' => '009-712-304-00000',
                'is_active' => true,
                'created_by' => $actor?->id,
            ]
        );

        $visayasCorp = Company::firstOrCreate(
            ['legal_name' => 'Gateway Visayas Auto Group Inc.'],
            [
                'legal_address' => 'A.S. Fortuna Street, Brgy. Banilad, Mandaue City, Cebu 6014',
                'tin' => '010-204-889-00000',
                'is_active' => true,
                'created_by' => $actor?->id,
            ]
        );

        $sampleFile = $this->ensureSamplePdf('compliance-evidence/samples/sample-compliance-document.pdf', 'Gateway CMS Sample Compliance Document');

        // Corporate VAT, SEC, GIS for Gateway Motors Philippines Inc.
        if (! CorporateDocument::where('company_id', $motors->id)->exists()) {
            foreach ([
                [CorporateDocument::TYPE_VAT_2303, 'BIR Form 2303 — Certificate of Registration (2026)', 'OCN-3RC0001829402', '2026-01-18'],
                [CorporateDocument::TYPE_SEC_REGISTRATION, 'SEC Certificate of Incorporation & Amended Articles', 'CS201904821', '2025-08-12'],
                [CorporateDocument::TYPE_GIS, '2026 General Information Sheet (SEC Received)', 'GIS-2026-04821', '2026-05-22'],
            ] as [$type, $label, $number, $filingDate]) {
                CorporateDocument::create([
                    'company_id' => $motors->id,
                    'document_type' => $type,
                    'version_number' => 1,
                    'document_label' => $label,
                    'document_number' => $number,
                    'filing_date' => $filingDate,
                    'effective_date' => $filingDate,
                    'file_path' => $sampleFile['path'],
                    'original_file_name' => "{$type}_sample.pdf",
                    'mime_type' => 'application/pdf',
                    'file_size' => $sampleFile['size'],
                    'file_sha256' => $sampleFile['sha256'],
                    'is_current' => true,
                    'uploaded_by' => $actor?->id,
                ]);
            }
        }

        // Site 1: DND Proposal — 3S Ground-up (Building Inspection auto-N/A, DTI applicable)
        $otis = Site::firstOrCreate(
            ['reference_code' => 'DEALER-2026-001'],
            [
                'company_id' => $motors->id,
                'area_id' => $ncrArea?->id,
                'operating_name' => 'Gateway MG Otis Manila',
                'origin_type' => Site::ORIGIN_DND_PROPOSAL,
                'property_tenure' => Site::TENURE_LEASED,
                'facility_type' => Site::FACILITY_TYPE_MAIN,
                'facility_classification' => '3S',
                'has_workshop' => true,
                'project_type' => Site::PROJECT_GROUND_UP,
                'lease_reference_address' => '1520 Paz Mendoza Guazon St., Paco, Manila 1007',
                'city' => 'Manila',
                'region' => 'NCR District 1',
                'status' => 'active',
                'created_by' => $actor?->id,
            ]
        );

        // Site 2: DND Proposal — 2S Renovation with workshop (5-star DTI awaiting Performance Bond + address mismatch)
        $sanFernando = Site::firstOrCreate(
            ['reference_code' => 'DEALER-2026-002'],
            [
                'company_id' => $northCorp->id,
                'area_id' => $northLuzon?->id,
                'operating_name' => 'Gateway Geely San Fernando',
                'origin_type' => Site::ORIGIN_DND_PROPOSAL,
                'property_tenure' => Site::TENURE_LEASED,
                'facility_type' => Site::FACILITY_TYPE_MAIN,
                'facility_classification' => '2S',
                'has_workshop' => true,
                'project_type' => Site::PROJECT_RENOVATION,
                'lease_reference_address' => 'McArthur Highway, Brgy. Dolores, San Fernando, Pampanga 2000',
                'city' => 'San Fernando',
                'region' => 'North Luzon',
                'status' => 'active',
                'created_by' => $actor?->id,
            ]
        );

        // Site 3: Existing Operating Site — 1S without workshop (DTI auto-N/A, expiring PCO & BFP, Issued BP awaiting CTC)
        $mandaue = Site::firstOrCreate(
            ['reference_code' => 'DEALER-2026-003'],
            [
                'company_id' => $visayasCorp->id,
                'area_id' => $visayas?->id,
                'operating_name' => 'Gateway Nissan Mandaue Showroom',
                'origin_type' => Site::ORIGIN_EXISTING_OPERATING,
                'property_tenure' => Site::TENURE_LEASED,
                'facility_type' => Site::FACILITY_TYPE_MAIN,
                'facility_classification' => '1S',
                'has_workshop' => false,
                'project_type' => Site::PROJECT_RENOVATION,
                'lease_reference_address' => 'A.S. Fortuna Street, Brgy. Banilad, Mandaue City, Cebu 6014',
                'city' => 'Mandaue City',
                'region' => 'Visayas',
                'status' => 'active',
                'created_by' => $actor?->id,
            ]
        );

        if (! SitePermit::where('site_id', $otis->id)->exists()) {
            $today = now('Asia/Manila')->toDateString();
            $nextYear = now('Asia/Manila')->addMonths(9)->toDateString();

            foreach ([
                SitePermit::TYPE_LEASE_CONTRACT => ['LEASE-OTIS-2026', $today, now('Asia/Manila')->addYears(5)->toDateString()],
                SitePermit::TYPE_TAX_DECLARATION => ['TD-MNL-2026-441', $today, null],
                SitePermit::TYPE_RPT_DOCUMENT => ['RPT-MNL-2026-889', $today, now('Asia/Manila')->endOfYear()->toDateString()],
                SitePermit::TYPE_BUILDING_PERMIT => ['BP-OBO-2026-019', $today, null],
                SitePermit::TYPE_OCCUPANCY_PERMIT => ['OP-OBO-2026-044', $today, null],
                SitePermit::TYPE_BFP_FSIC => ['FSIC-MNL-2026-9921', $today, $nextYear],
                SitePermit::TYPE_SANITARY_PERMIT => ['SAN-MNL-2026-310', $today, $nextYear],
            ] as $type => [$num, $issued, $expiry]) {
                SitePermit::create([
                    'site_id' => $otis->id,
                    'permit_type' => $type,
                    'version_number' => 1,
                    'is_current' => true,
                    'permit_number' => $num,
                    'issued_date' => $issued,
                    'expiry_date' => $expiry,
                    'file_path' => $sampleFile['path'],
                    'original_file_name' => "{$type}_otis.pdf",
                    'mime_type' => 'application/pdf',
                    'file_size' => $sampleFile['size'],
                    'file_sha256' => $sampleFile['sha256'],
                    'printed_address' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? $otis->lease_reference_address : null,
                    'compared_reference_address' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? $otis->lease_reference_address : null,
                    'address_check_status' => in_array($type, SitePermit::ADDRESS_CHECKED_TYPES, true) ? SitePermit::ADDRESS_MATCHED : SitePermit::ADDRESS_NOT_APPLICABLE,
                    'uploaded_by' => $actor?->id,
                ]);
            }

            SitePrerequisiteDecision::updateOrCreate(
                ['site_id' => $otis->id, 'prerequisite_key' => SitePermit::TYPE_SANITARY_PERMIT],
                ['applicability' => SitePrerequisiteDecision::APPLICABLE, 'decided_by' => $actor?->id, 'decided_at' => now()]
            );
        }

        if (! SitePermit::where('site_id', $sanFernando->id)->exists()) {
            // Material address mismatch on BFP FSIC + 5-star DTI without performance bond
            SitePermit::create([
                'site_id' => $sanFernando->id,
                'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'version_number' => 1,
                'is_current' => true,
                'permit_number' => 'FSIC-SF-2026-102',
                'issued_date' => now('Asia/Manila')->subMonths(1)->toDateString(),
                'expiry_date' => now('Asia/Manila')->addMonths(11)->toDateString(),
                'file_path' => $sampleFile['path'],
                'original_file_name' => 'bfp_fsic_sf.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => $sampleFile['size'],
                'file_sha256' => $sampleFile['sha256'],
                'printed_address' => 'Jose Abad Santos Ave., Brgy. San Jose, San Fernando, Pampanga 2000',
                'compared_reference_address' => $sanFernando->lease_reference_address,
                'address_check_status' => SitePermit::ADDRESS_MATERIAL_MISMATCH,
                'address_check_message' => 'Material address discrepancy detected against the lease reference address. Confirm same site with a reason or upload a corrected permit.',
                'uploaded_by' => $actor?->id,
            ]);

            SitePermit::create([
                'site_id' => $sanFernando->id,
                'permit_type' => SitePermit::TYPE_DTI_PERMIT,
                'version_number' => 1,
                'is_current' => true,
                'permit_number' => 'DTI-FTEB-2026-508',
                'issued_date' => now('Asia/Manila')->startOfYear()->toDateString(),
                'expiry_date' => now('Asia/Manila')->endOfYear()->toDateString(),
                'dti_star_rating' => 5,
                'file_path' => $sampleFile['path'],
                'original_file_name' => 'dti_permit_sf.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => $sampleFile['size'],
                'file_sha256' => $sampleFile['sha256'],
                'printed_address' => $sanFernando->lease_reference_address,
                'compared_reference_address' => $sanFernando->lease_reference_address,
                'address_check_status' => SitePermit::ADDRESS_MATCHED,
                'uploaded_by' => $actor?->id,
            ]);
        }

        if (! SitePermit::where('site_id', $mandaue->id)->exists()) {
            // Expiring BFP (within 45 days) and expiring PCO Accreditation (within 4 months)
            SitePermit::create([
                'site_id' => $mandaue->id,
                'permit_type' => SitePermit::TYPE_BFP_FSIC,
                'version_number' => 1,
                'is_current' => true,
                'permit_number' => 'FSIC-CEB-2025-771',
                'issued_date' => now('Asia/Manila')->subMonths(11)->toDateString(),
                'expiry_date' => now('Asia/Manila')->addDays(40)->toDateString(),
                'file_path' => $sampleFile['path'],
                'original_file_name' => 'bfp_mandaue.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => $sampleFile['size'],
                'file_sha256' => $sampleFile['sha256'],
                'printed_address' => $mandaue->lease_reference_address,
                'compared_reference_address' => $mandaue->lease_reference_address,
                'address_check_status' => SitePermit::ADDRESS_MATCHED,
                'uploaded_by' => $actor?->id,
            ]);

            SitePermit::create([
                'site_id' => $mandaue->id,
                'permit_type' => SitePermit::TYPE_PCO_DENR_ACCREDITATION,
                'version_number' => 1,
                'is_current' => true,
                'permit_number' => 'PCO-EMB7-2024-0192',
                'issued_date' => now('Asia/Manila')->subYears(2)->subMonths(8)->toDateString(),
                'expiry_date' => now('Asia/Manila')->addMonths(4)->toDateString(),
                'pco_name' => 'Engr. Clarissa D. Yap',
                'pco_covered_site_confirmed' => true,
                'file_path' => $sampleFile['path'],
                'original_file_name' => 'pco_mandaue.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => $sampleFile['size'],
                'file_sha256' => $sampleFile['sha256'],
                'printed_address' => $mandaue->lease_reference_address,
                'compared_reference_address' => $mandaue->lease_reference_address,
                'address_check_status' => SitePermit::ADDRESS_MATCHED,
                'uploaded_by' => $actor?->id,
            ]);

            BusinessPermitApplication::create([
                'site_id' => $mandaue->id,
                'application_reference' => 'BP-2026-0001',
                'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
                'permit_year' => (int) now('Asia/Manila')->year,
                'status' => BusinessPermitApplication::STATUS_ISSUED,
                'started_by' => $actor?->id,
                'started_at' => now()->subMonths(2),
                'issued_permit_number' => 'MP-MND-2026-10421',
                'issued_date' => now('Asia/Manila')->startOfYear()->addDays(20)->toDateString(),
                'printed_expiry_date' => now('Asia/Manila')->endOfYear()->toDateString(),
                'confirmed_expiry_date' => now('Asia/Manila')->endOfYear()->toDateString(),
                'expiry_override_confirmed' => false,
                'permit_file_path' => $sampleFile['path'],
                'permit_original_file_name' => 'mayors_permit_mandaue_2026.pdf',
                'permit_file_sha256' => $sampleFile['sha256'],
                'printed_address' => $mandaue->lease_reference_address,
                'compared_reference_address' => $mandaue->lease_reference_address,
                'address_check_status' => SitePermit::ADDRESS_MATCHED,
                'issued_by' => $actor?->id,
                'issued_recorded_at' => now()->subMonth(),
                'receipt_number' => 'OR-MND-2026-88412',
                'receipt_file_path' => $sampleFile['path'],
                'receipt_original_file_name' => 'or_mandaue_2026.pdf',
                'receipt_recorded_at' => now()->subMonth(),
                'ctc_status' => BusinessPermitApplication::CTC_PENDING,
            ]);
        }
    }

    /**
     * @return array{path: string, size: int, sha256: string}
     */
    private function ensureSamplePdf(string $path, string $title): array
    {
        $content = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n% {$title}\n%%EOF\n";
        if (! Storage::disk('local')->exists($path)) {
            Storage::disk('local')->put($path, $content);
        }

        return [
            'path' => $path,
            'size' => strlen($content),
            'sha256' => hash('sha256', $content),
        ];
    }
}
