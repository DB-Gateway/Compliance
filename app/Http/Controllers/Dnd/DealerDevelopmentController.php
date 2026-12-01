<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Services\Dnd\DealerDevelopmentPersistence;
use App\Support\DndDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DealerDevelopmentController extends Controller
{
    public function __construct(
        private readonly DealerDevelopmentPersistence $persistence,
    ) {}
    private const STATUS_DATES = [
        'business_plan' => ['status' => 'status', 'date' => 'date', 'empty' => ''],
        'notice_of_award' => ['status' => 'status', 'date' => 'date', 'empty' => 'pending'],
        'secretary_certificate' => ['status' => 'notarization_status', 'date' => 'date', 'empty' => ''],
        'other_documents' => ['status' => 'dispatched', 'date' => 'dispatched_date', 'empty' => 'not_yet'],
        'dealer_agreement' => ['status' => 'status', 'date' => 'date', 'empty' => 'pending'],
    ];

    private const SESSION_DRAFT_KEY = 'dnd_dealer_development_draft';

    private const SESSION_COMPANIES_KEY = 'dnd_dealer_development_companies';

    /**
     * DND entry sections per SPEC-002 (Dealer Info, Documents, Lease Details, Project Plan & Billing, Review).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function workflowSteps(): array
    {
        return [
            [
                'id' => 'dealer-information',
                'number' => 1,
                'label' => 'Dealer Information',
                'anchor' => 'section-dealer-information',
                'icon' => 'building-2',
                'implemented' => true,
                'description' => 'Basic identity and classification details of the proposed dealership outlet.',
            ],
            [
                'id' => 'documents',
                'number' => 2,
                'label' => 'Documents',
                'anchor' => 'section-documents',
                'icon' => 'file-text',
                'implemented' => true,
                'description' => 'Track distributor submissions, Notice of Award, company package documents, and Dealer Agreement.',
            ],
            [
                'id' => 'lease-details',
                'number' => 3,
                'label' => 'Lease Details',
                'anchor' => 'section-lease-details',
                'icon' => 'map-pin',
                'implemented' => true,
                'description' => 'Property documents, site location, site plan blueprint, and commercial lease terms.',
            ],
            [
                'id' => 'project-plan-billing',
                'number' => 4,
                'label' => 'Project Plan & Billing',
                'anchor' => 'section-project-plan-billing',
                'icon' => 'briefcase',
                'implemented' => true,
                'description' => 'Civil works, architectural compliance, contractor awards, and building permits.',
            ],
            [
                'id' => 'review',
                'number' => 5,
                'label' => 'Review',
                'anchor' => 'section-review',
                'icon' => 'clipboard-check',
                'implemented' => false,
                'description' => 'This section will be completed in the next phase.',
            ],
        ];
    }

    /**
     * Participating distributor organizations for explicit recipient confirmation.
     *
     * @return array<int, string>
     */
    public static function distributorOptions(): array
    {
        return [
            'MG Philippines (SAIC Motor Philippines)',
            'Geely Philippines (Sojitz G Auto)',
            'Chery Auto Philippines',
            'Nissan Philippines Inc.',
            'BYD Cars Philippines (ACMobility)',
            'Kia Philippines (ACMobility)',
            'Honda Cars Philippines Inc.',
            'Mitsubishi Motors Philippines Corp.',
        ];
    }

    /**
     * Synthetic company document repository (BIR financial statements & Permits & Licenses corporate files).
     * Personal IDs are intentionally excluded from DND scope per SPEC-002.
     *
     * @return array<string, mixed>
     */
    public static function companyDocumentRepository(): array
    {
        return [
            'financial_statements' => [
                [
                    'id' => 'fs-2025-v1',
                    'label' => 'Audited Financial Statement — FY Ending Dec 31, 2025 (v1.0)',
                    'period_end' => '2025-12-31',
                    'file_name' => 'AFS_2025_v1.0_BIR_Stamped.pdf',
                    'uploaded_by' => 'BIR Compliance Team',
                    'uploaded_at' => 'Apr 15, 2026',
                    'is_latest' => true,
                    'is_replacement' => false,
                ],
                [
                    'id' => 'fs-2024-v1',
                    'label' => 'Audited Financial Statement — FY Ending Dec 31, 2024 (v1.0)',
                    'period_end' => '2024-12-31',
                    'file_name' => 'AFS_2024_v1.0_BIR_Stamped.pdf',
                    'uploaded_by' => 'BIR Compliance Team',
                    'uploaded_at' => 'Apr 14, 2025',
                    'is_latest' => false,
                    'is_replacement' => false,
                ],
            ],
            'vat_registrations' => [
                [
                    'id' => 'vat-2026-v1',
                    'label' => 'BIR Form 2303 — Certificate of Registration (Rev. 2026)',
                    'file_name' => 'BIR_Form_2303_COR_2026.pdf',
                    'maintained_by' => 'Permits & Licenses',
                    'updated_at' => 'Jan 18, 2026',
                ],
                [
                    'id' => 'vat-2024-v1',
                    'label' => 'BIR Form 2303 — Certificate of Registration (2024 Copy)',
                    'file_name' => 'BIR_Form_2303_COR_2024.pdf',
                    'maintained_by' => 'Permits & Licenses',
                    'updated_at' => 'Feb 06, 2024',
                ],
            ],
            'sec_registrations' => [
                [
                    'id' => 'sec-2025-amended',
                    'label' => 'SEC Certificate of Incorporation & Amended Articles (2025)',
                    'file_name' => 'SEC_Registration_Amended_2025.pdf',
                    'maintained_by' => 'Permits & Licenses',
                    'updated_at' => 'Aug 12, 2025',
                ],
                [
                    'id' => 'sec-orig',
                    'label' => 'SEC Certificate of Incorporation (Original)',
                    'file_name' => 'SEC_Registration_Original.pdf',
                    'maintained_by' => 'Permits & Licenses',
                    'updated_at' => 'Mar 04, 2019',
                ],
            ],
            'gis_records' => [
                [
                    'id' => 'gis-2026',
                    'label' => '2026 General Information Sheet (Filed May 2026)',
                    'file_name' => 'GIS_2026_SEC_Received.pdf',
                    'maintained_by' => 'Permits & Licenses',
                    'updated_at' => 'May 22, 2026',
                ],
                [
                    'id' => 'gis-2025',
                    'label' => '2025 General Information Sheet (Filed May 2025)',
                    'file_name' => 'GIS_2025_SEC_Received.pdf',
                    'maintained_by' => 'Permits & Licenses',
                    'updated_at' => 'May 19, 2025',
                ],
            ],
            'reusable_authorizations' => [
                [
                    'id' => 'auth-reuse-sec-2026',
                    'type' => 'secretary_certificate',
                    'label' => 'Secretary’s Certificate — General Dealership Applications (Notarized Mar 2026)',
                    'signatory' => 'Mark Anthony G. Goho',
                    'file_name' => 'SecCert_Notarized_Mar2026.pdf',
                    'notarized_date' => '2026-03-10',
                ],
                [
                    'id' => 'auth-reuse-br-2026',
                    'type' => 'board_resolution',
                    'label' => 'Board Resolution No. 2026-04 — Expansion Authorization (Notarized Feb 2026)',
                    'signatory' => 'Mark Anthony G. Goho',
                    'file_name' => 'BoardRes_2026-04_Notarized.pdf',
                    'notarized_date' => '2026-02-18',
                ],
            ],
        ];
    }

    /**
     * Default Documents section state (Parts A–E).
     *
     * @return array<string, mixed>
     */
    public static function defaultDocumentsState(): array
    {
        return [
            'business_plan' => [
                'status' => '', // submitted | revise | approved
                'date' => '',
                'final_plan_file' => '',
            ],
            'notice_of_award' => [
                'status' => 'pending',
                'date' => '',
                'award_file' => '',
            ],
            'secretary_certificate' => [
                'signatory_name' => '',
                'notarization_status' => 'pending_notarization',
                'date' => '',
                'notarized_file' => '',
            ],
            'other_documents' => [
                'dispatched' => 'not_yet', // yes | not_yet
                'dispatched_date' => '',
            ],
            'dealer_agreement' => [
                'status' => 'pending', // pending | final_draft_received | executed
                'date' => '',
                'executed_file' => '',
            ],
        ];
    }

    private function normalizeSecretaryCertificateStatus(array $documents): array
    {
        if (($documents['secretary_certificate']['notarization_status'] ?? '') === 'reused') {
            $documents['secretary_certificate']['notarization_status'] = 'notarized';
        }

        return $documents;
    }

    /**
     * Default Lease Details section state (Section 3).
     *
     * @return array<string, string>
     */
    public static function defaultLeaseState(): array
    {
        return [
            'lease_contract_file' => '',
            'tax_declaration_file' => '',
            'rpt_file' => '',
            'site_address' => '',
            'lot_area' => '',
            'city' => '',
            'region' => '',
            'site_plan_file' => '',
            'start_date' => '',
            'end_date' => '',
            'monthly_rent' => '',
            'annual_escalation' => '',
        ];
    }

    /**
     * Workbook region choices shared with Site master records.
     *
     * @return array<string, string>
     */
    public static function regionOptions(): array
    {
        return Site::REGIONS;
    }

    /**
     * Project Plan construction type options (SPEC-001 §3 Project Plan).
     *
     * @return array<string, string>
     */
    public static function projectTypeOptions(): array
    {
        return [
            'ground_up' => 'Ground-Up Construction',
            'renovation' => 'Renovation',
        ];
    }

    /**
     * Project Plan lifecycle status options.
     *
     * @return array<string, string>
     */
    public static function projectStatusOptions(): array
    {
        return [
            'design_permitting' => 'Design & Permitting',
            'bidding_award' => 'Bidding & Contractor Award',
            'under_construction' => 'Under Construction',
            'completed' => 'Construction Completed',
            'turned_over' => 'Turned Over',
        ];
    }

    /**
     * Initial site inspection status options (SPEC-001: Gateway or architect).
     *
     * @return array<string, string>
     */
    public static function ocularInspectionOptions(): array
    {
        return [
            'pending' => 'Pending Initial Inspection',
            'completed_gateway' => 'Completed by Gateway',
            'completed_architect' => 'Completed by Gateway Architect',
        ];
    }

    /**
     * Architectural design approval options (SPEC-001: Gateway or distributor).
     *
     * @return array<string, string>
     */
    public static function architecturalApprovalOptions(): array
    {
        return [
            'pending' => 'Pending Approval',
            'approved_gateway' => 'Approved by Gateway Internal Engineering',
            'approved_distributor' => 'Approved by Distributor',
            'approved_both' => 'Approved by Gateway & Distributor',
        ];
    }

    /**
     * Engineering disciplines requiring compliance checks and plan uploads (SPEC-001).
     *
     * @return array<string, array{label: string, icon: string}>
     */
    public static function engineeringDisciplines(): array
    {
        return [
            'mechanical' => ['label' => 'Mechanical', 'icon' => 'wrench'],
            'electrical' => ['label' => 'Electrical', 'icon' => 'zap'],
            'structural' => ['label' => 'Structural', 'icon' => 'landmark'],
            'plumbing' => ['label' => 'Plumbing', 'icon' => 'droplets'],
            'electronics' => ['label' => 'Electronics', 'icon' => 'cpu'],
        ];
    }

    /**
     * Default Project Plan section state (Section 4 — Construction / Project Plan).
     *
     * @return array<string, mixed>
     */
    public static function defaultProjectPlanState(): array
    {
        return [
            'project_type' => '',
            'project_status' => '',
            'start_date' => '',
            'target_completion_date' => '',
            'revised_target_date' => '',
            'target_revision_reason' => '',
            'actual_end_date' => '',
            'punch_list_resolved' => false,
            'turnover_date' => '',
            'ocular_inspection_status' => '',
            'ocular_inspection_report_file' => '',
            'architectural_approval_status' => '',
            'final_architectural_plan_file' => '',
            'contractors' => [
                [
                    'name' => '',
                    'awarded' => 'no',
                    'award_reason' => '',
                    'proposal_file' => '',
                    'inspection_report_file' => '',
                ],
            ],
            'bid_comparison_file' => '',
            'building_permit_number' => '',
            'building_permit_date' => '',
            'building_permit_file' => '',
            'occupancy_permit_number' => '',
            'occupancy_permit_date' => '',
            'occupancy_permit_file' => '',
            'disciplines' => [
                'mechanical' => ['status' => 'pending', 'plan_file' => ''],
                'electrical' => ['status' => 'pending', 'plan_file' => ''],
                'structural' => ['status' => 'pending', 'plan_file' => ''],
                'plumbing' => ['status' => 'pending', 'plan_file' => ''],
                'electronics' => ['status' => 'pending', 'plan_file' => ''],
            ],
            'certificate_of_completion_file' => '',
            'gateway_acceptance_status' => 'pending',
        ];
    }

    /**
     * Synthetic baseline company directory for the initial Dealer Development entry phase.
     *
     * @return array<int, array<string, string>>
     */
    private function defaultCompanies(): array
    {
        return [
            [
                'id' => 'cmp-gateway-motors-ncr',
                'name' => 'Gateway Motors Philippines Inc.',
                'address' => '1188 EDSA Balintawak, Quezon City, Metro Manila 1106',
            ],
            [
                'id' => 'cmp-gateway-north-luzon',
                'name' => 'Gateway North Luzon Automotive Corp.',
                'address' => 'McArthur Highway, Brgy. Dolores, City of San Fernando, Pampanga 2000',
            ],
            [
                'id' => 'cmp-gateway-south-luzon',
                'name' => 'Gateway South Mobility Holdings Inc.',
                'address' => 'National Highway, Brgy. Tunasan, Muntinlupa City, Metro Manila 1773',
            ],
            [
                'id' => 'cmp-gateway-visayas',
                'name' => 'Gateway Visayas Auto Group Inc.',
                'address' => 'A.S. Fortuna Street, Brgy. Banilad, Mandaue City, Cebu 6014',
            ],
            [
                'id' => 'cmp-gateway-mindanao',
                'name' => 'Gateway Mindanao Dealership Ventures Corp.',
                'address' => 'J.P. Laurel Avenue, Bajada, Davao City, Davao del Sur 8000',
            ],
            [
                'id' => 'cmp-premier-fleet-mobility',
                'name' => 'Premier Fleet & Mobility Enterprises Inc.',
                'address' => '2450 Chino Roces Avenue Extension, Taguig City, Metro Manila 1632',
            ],
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function companiesForSession(Request $request): array
    {
        return $this->persistence->activeCompanies();
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            'draft' => 'Draft',
            'in_progress' => 'In Progress',
            'under_review' => 'Under Review',
            'completed' => 'Completed',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function facilityClassificationOptions(): array
    {
        return [
            '3S (Sales, Service, Spare Parts)' => '3S (Sales, Service, Spare Parts)',
            '4S (Sales, Service, Spare Parts, Body & Paint)' => '4S (Sales, Service, Spare Parts, Body & Paint)',
            '2S (Service & Spare Parts)' => '2S (Service & Spare Parts)',
            '1S (Sales Showroom Only)' => '1S (Sales Showroom Only)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function facilityTypeOptions(): array
    {
        return [
            'Main Dealership' => 'Main Dealership',
            'Satellite Dealership' => 'Satellite Dealership',
            'Branch Outlet' => 'Branch Outlet',
            'Service Center' => 'Service Center',
            'Pop-Up / Mall Showroom' => 'Pop-Up / Mall Showroom',
        ];
    }

    /**
     * Synthetic baseline Dealer Development records for the initial shell phase.
     *
     * @return array<int, array<string, mixed>>
     */
    private function defaultEntries(): array
    {
        return [
            [
                'id' => 'dd-2026-006',
                'reference' => 'DD-2026-006',
                'dealer_name' => 'Gateway MG Otis Manila',
                'company_name' => 'Gateway Motors Philippines Inc.',
                'company_address' => '1188 EDSA Balintawak, Quezon City, Metro Manila 1106',
                'stage_id' => 'documents',
                'stage_label' => 'Documents',
                'completed_sections' => 1,
                'total_sections' => 5,
                'completion_percent' => 20,
                'status' => 'in_progress',
                'updated_at' => 'Nov 27, 2026 · 10:40 AM',
                'updated_by' => 'DND Officer',
                'is_session_draft' => false,
            ],
            [
                'id' => 'dd-2026-005',
                'reference' => 'DD-2026-005',
                'dealer_name' => 'Gateway Geely San Fernando',
                'company_name' => 'Gateway North Luzon Automotive Corp.',
                'company_address' => 'McArthur Highway, Brgy. Dolores, City of San Fernando, Pampanga 2000',
                'stage_id' => 'documents',
                'stage_label' => 'Documents',
                'completed_sections' => 2,
                'total_sections' => 5,
                'completion_percent' => 40,
                'status' => 'in_progress',
                'updated_at' => 'Nov 26, 2026 · 4:15 PM',
                'updated_by' => 'M. Villanueva',
                'is_session_draft' => false,
            ],
            [
                'id' => 'dd-2026-004',
                'reference' => 'DD-2026-004',
                'dealer_name' => 'Gateway Chery Alabang South',
                'company_name' => 'Gateway South Mobility Holdings Inc.',
                'company_address' => 'National Highway, Brgy. Tunasan, Muntinlupa City, Metro Manila 1773',
                'stage_id' => 'lease-details',
                'stage_label' => 'Lease Details',
                'completed_sections' => 3,
                'total_sections' => 5,
                'completion_percent' => 60,
                'status' => 'under_review',
                'updated_at' => 'Nov 25, 2026 · 2:20 PM',
                'updated_by' => 'R. Mendoza',
                'is_session_draft' => false,
            ],
            [
                'id' => 'dd-2026-003',
                'reference' => 'DD-2026-003',
                'dealer_name' => 'Gateway Nissan Mandaue Flagship',
                'company_name' => 'Gateway Visayas Auto Group Inc.',
                'company_address' => 'A.S. Fortuna Street, Brgy. Banilad, Mandaue City, Cebu 6014',
                'stage_id' => 'review',
                'stage_label' => 'Review',
                'completed_sections' => 5,
                'total_sections' => 5,
                'completion_percent' => 100,
                'status' => 'completed',
                'updated_at' => 'Nov 22, 2026 · 5:05 PM',
                'updated_by' => 'A. Reyes',
                'is_session_draft' => false,
            ],
            [
                'id' => 'dd-2026-002',
                'reference' => 'DD-2026-002',
                'dealer_name' => 'Gateway BYD Bajada Davao',
                'company_name' => 'Gateway Mindanao Dealership Ventures Corp.',
                'company_address' => 'J.P. Laurel Avenue, Bajada, Davao City, Davao del Sur 8000',
                'stage_id' => 'project-plan-billing',
                'stage_label' => 'Project Plan & Billing',
                'completed_sections' => 3,
                'total_sections' => 5,
                'completion_percent' => 60,
                'status' => 'under_review',
                'updated_at' => 'Nov 20, 2026 · 11:30 AM',
                'updated_by' => 'J. Santos',
                'is_session_draft' => false,
            ],
            [
                'id' => 'dd-2026-001',
                'reference' => 'DD-2026-001',
                'dealer_name' => 'Gateway Commercial Fleet Taguig',
                'company_name' => 'Premier Fleet & Mobility Enterprises Inc.',
                'company_address' => '2450 Chino Roces Avenue Extension, Taguig City, Metro Manila 1632',
                'stage_id' => 'dealer-information',
                'stage_label' => 'Dealer Information',
                'completed_sections' => 0,
                'total_sections' => 5,
                'completion_percent' => 0,
                'status' => 'draft',
                'updated_at' => 'Nov 18, 2026 · 9:10 AM',
                'updated_by' => 'DND Officer',
                'is_session_draft' => false,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function availableSteps(): array
    {
        return array_values(array_filter(self::workflowSteps(), fn (array $step) => $step['implemented']));
    }

    private function entriesForSession(Request $request): array
    {
        $entries = $this->defaultEntries();
        $draft = $request->session()->get(self::SESSION_DRAFT_KEY);

        if (is_array($draft) && (
            filled($draft['saved_at'] ?? null)
            || filled($draft['lease']['end_date'] ?? null)
            || filled($draft['dealer_name'] ?? null)
            || filled($draft['company_name'] ?? null)
            || filled($draft['proposed_location'] ?? null)
            || filled($draft['lease']['site_address'] ?? null)
            || filled($draft['project_plan']['project_type'] ?? null)
            || filled($draft['project_plan']['building_permit_number'] ?? null)
        )) {
            $totalSteps = count(self::availableSteps());
            $completedList = is_array($draft['completed_sections'] ?? null) ? $draft['completed_sections'] : [];
            if (! $this->isDocumentsSectionComplete($draft['documents'] ?? [])) {
                $completedList = array_diff($completedList, ['documents']);
            }
            $completedSections = count(array_intersect(array_column(self::availableSteps(), 'id'), $completedList));
            $completionPercent = (int) round(($completedSections / $totalSteps) * 100);
            $isDealerInfoDone = in_array('dealer-information', $completedList, true);
            $isDocumentsDone = in_array('documents', $completedList, true);
            $isLeaseDone = in_array('lease-details', $completedList, true);
            $stageId = match (true) {
                $isDealerInfoDone && $isDocumentsDone && $isLeaseDone => 'project-plan-billing',
                $isDealerInfoDone && $isDocumentsDone => 'lease-details',
                $isDealerInfoDone => 'documents',
                default => 'dealer-information',
            };
            $stageLabel = match ($stageId) {
                'project-plan-billing' => 'Project Plan & Billing',
                'lease-details' => 'Lease Details',
                'documents' => 'Documents',
                default => 'Dealer Information',
            };

            array_unshift($entries, [
                'id' => 'dd-session-draft',
                'completed_section_ids' => $completedList,
                'reference' => 'DD-2026-007',
                'dealer_name' => filled($draft['dealer_name'] ?? null) ? $draft['dealer_name'] : 'Untitled Dealer Entry',
                'company_name' => filled($draft['company_name'] ?? null) ? $draft['company_name'] : 'Company not yet selected',
                'company_address' => (string) ($draft['proposed_location'] ?? $draft['company_address'] ?? ''),
                'stage_id' => $stageId,
                'stage_label' => $stageLabel,
                'completed_sections' => $completedSections,
                'total_sections' => $totalSteps,
                'completion_percent' => $completionPercent,
                'status' => in_array($draft['status'] ?? '', array_keys(self::statusLabels()), true)
                    ? $draft['status']
                    : 'draft',
                'updated_at' => 'Today · '.($draft['saved_at'] ?? 'Just now'),
                'updated_by' => $request->user()?->name ?? 'DND Officer',
                'is_session_draft' => true,
                'edit_url' => route('dnd.dealer-development.create'),
            ]);
        }

        $dbApplications = DealerApplication::query()
            ->with(['site.company', 'site.lease', 'site.projectPlan.contractors', 'site.files', 'updater', 'creator'])
            ->latest('updated_at')
            ->get();

        if ($dbApplications->isNotEmpty()) {
            $timezone = config('compliance.sla.timezone', 'Asia/Manila');
            $totalSteps = count(self::availableSteps());
            $dbEntries = $dbApplications->map(function (DealerApplication $application) use ($timezone, $totalSteps): array {
                $state = $this->persistence->toFormState($application);
                $dealerInfoComplete = trim($state['company_name']) !== ''
                    && trim($state['dealer_name']) !== ''
                    && trim($state['proposed_location']) !== ''
                    && trim($state['facility_classification']) !== ''
                    && trim($state['facility_type']) !== '';
                $documentsComplete = $this->isDocumentsSectionComplete($state['documents']);
                $leaseComplete = $this->isLeaseDetailsComplete($state['lease']);
                $projectPlanComplete = $this->isProjectPlanComplete($state['project_plan']);

                $completedList = array_values(array_filter([
                    $dealerInfoComplete ? 'dealer-information' : null,
                    $documentsComplete ? 'documents' : null,
                    $leaseComplete ? 'lease-details' : null,
                    $projectPlanComplete ? 'project-plan-billing' : null,
                ]));
                $completedSections = count($completedList);
                $completionPercent = (int) round(($completedSections / $totalSteps) * 100);
                $stageId = match (true) {
                    $dealerInfoComplete && $documentsComplete && $leaseComplete => 'project-plan-billing',
                    $dealerInfoComplete && $documentsComplete => 'lease-details',
                    $dealerInfoComplete => 'documents',
                    default => 'dealer-information',
                };
                $stageLabel = match ($stageId) {
                    'project-plan-billing' => 'Project Plan & Billing',
                    'lease-details' => 'Lease Details',
                    'documents' => 'Documents',
                    default => 'Dealer Information',
                };

                return [
                    'id' => 'dd-app-'.$application->id,
                    'dealer_application_id' => $application->id,
                    'completed_section_ids' => $completedList,
                    'reference' => $application->reference_code,
                    'dealer_name' => $state['dealer_name'] ?: 'Untitled Dealer Entry',
                    'company_name' => $state['company_name'] ?: 'Company not yet selected',
                    'company_address' => (string) ($state['proposed_location'] ?: $state['lease']['site_address']),
                    'stage_id' => $stageId,
                    'stage_label' => $stageLabel,
                    'completed_sections' => $completedSections,
                    'total_sections' => $totalSteps,
                    'completion_percent' => $completionPercent,
                    'status' => array_key_exists($application->status, self::statusLabels()) ? $application->status : 'draft',
                    'updated_at' => $application->updated_at?->timezone($timezone)->format('M d, Y · g:i A') ?? 'Just now',
                    'updated_by' => $application->updater?->name ?? $application->creator?->name ?? 'DND Officer',
                    'is_session_draft' => false,
                    'edit_url' => route('dnd.dealer-development.edit', $application),
                ];
            })->all();

            $entries = array_merge($dbEntries, $entries);
        }

        return $entries;
    }

    public function dashboard(Request $request): View
    {
        $draft = $request->session()->get(self::SESSION_DRAFT_KEY);
        $draft = is_array($draft) ? $draft : [];
        $filter = $request->query('activity', 'all');

        return view('dashboard', [
            'pageTitle' => 'DND Compliance Dashboard',
            'hasDealerDraft' => $draft !== [],
            'workflow' => DndDashboard::build(
                $this->entriesForSession($request), $draft, self::workflowSteps(),
                is_string($filter) ? $filter : 'all',
                CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila')),
                is_string($request->query('search')) ? trim($request->query('search')) : '',
                is_string($request->query('region')) ? trim($request->query('region')) : '',
            ),
        ]);
    }

    public function index(Request $request): View
    {
        $allEntries = collect($this->entriesForSession($request));
        $steps = self::workflowSteps();
        $stageOptions = collect($steps)->pluck('label', 'id')->all();
        $statusOptions = self::statusLabels();

        $companyOptions = collect($this->companiesForSession($request))
            ->pluck('name')
            ->merge($allEntries->pluck('company_name'))
            ->filter(fn ($name) => filled($name) && $name !== 'Company not yet selected')
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $name) => [$name => $name])
            ->all();

        $search = trim((string) $request->query('search', ''));
        $company = trim((string) $request->query('company', ''));
        $stage = trim((string) $request->query('stage', ''));
        $status = trim((string) $request->query('status', ''));

        if ($company !== '' && ! array_key_exists($company, $companyOptions)) {
            $company = '';
        }

        if ($stage !== '' && ! array_key_exists($stage, $stageOptions)) {
            $stage = '';
        }

        if ($status !== '' && ! array_key_exists($status, $statusOptions)) {
            $status = '';
        }

        $filteredEntries = $allEntries->filter(function (array $entry) use ($search, $company, $stage, $status): bool {
            if ($search !== '') {
                $needle = Str::lower($search);
                $haystack = Str::lower(implode(' ', [
                    $entry['reference'],
                    $entry['dealer_name'],
                    $entry['company_name'],
                    $entry['company_address'],
                    $entry['stage_label'],
                ]));

                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            if ($company !== '' && $entry['company_name'] !== $company) {
                return false;
            }

            if ($stage !== '' && $entry['stage_id'] !== $stage) {
                return false;
            }

            if ($status !== '' && $entry['status'] !== $status) {
                return false;
            }

            return true;
        })->values();

        return view('dnd.dealer-development.index', [
            'pageTitle' => 'Dealer Development',
            'entries' => $filteredEntries,
            'totalCount' => $allEntries->count(),
            'companyOptions' => $companyOptions,
            'stageOptions' => $stageOptions,
            'statusOptions' => $statusOptions,
            'filters' => [
                'search' => $search,
                'company' => $company,
                'stage' => $stage,
                'status' => $status,
            ],
        ]);
    }

    /**
     * Evaluate whether the Documents section (Parts A–E) has all core milestones completed.
     *
     * @param  array<string, mixed>  $documents
     */
    private function isDocumentsSectionComplete(array $documents): bool
    {
        $bpApproved = ($documents['business_plan']['status'] ?? '') === 'approved';
        $noticeReceived = ($documents['notice_of_award']['status'] ?? '') === 'received'
            && filled($documents['notice_of_award']['award_file'] ?? '');
        $secCertDone = in_array($documents['secretary_certificate']['notarization_status'] ?? '', ['notarized', 'reused'], true)
            && filled($documents['secretary_certificate']['notarized_file'] ?? '');
        $docsDispatched = ($documents['other_documents']['dispatched'] ?? '') === 'yes';
        $agreementExecuted = ($documents['dealer_agreement']['status'] ?? '') === 'executed'
            && filled($documents['dealer_agreement']['executed_file'] ?? '');

        return $bpApproved && $noticeReceived && $secCertDone && $docsDispatched && $agreementExecuted;
    }

    /**
     * Evaluate whether the Lease Details section has all primary property documents,
     * site identity fields, blueprint, and commercial lease terms completed.
     *
     * @param  array<string, mixed>  $lease
     */
    private function isLeaseDetailsComplete(array $lease): bool
    {
        $hasPrimaryDocs = filled($lease['lease_contract_file'] ?? '')
            && filled($lease['tax_declaration_file'] ?? '')
            && filled($lease['rpt_file'] ?? '');

        $lotArea = $lease['lot_area'] ?? '';
        $hasSiteDetails = filled($lease['site_address'] ?? '')
            && filled($lease['city'] ?? '')
            && array_key_exists((string) ($lease['region'] ?? ''), self::regionOptions())
            && is_numeric($lotArea) && (float) $lotArea > 0
            && filled($lease['site_plan_file'] ?? '');

        $startDate = trim((string) ($lease['start_date'] ?? ''));
        $endDate = trim((string) ($lease['end_date'] ?? ''));
        $monthlyRent = $lease['monthly_rent'] ?? '';
        $hasValidDates = preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) === 1
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) === 1
            && $endDate > $startDate;
        $hasCommercialTerms = $hasValidDates
            && is_numeric($monthlyRent) && (float) $monthlyRent > 0;

        return $hasPrimaryDocs && $hasSiteDetails && $hasCommercialTerms;
    }

    /**
     * Normalize Project Plan payload against defaults, preserving contractor rows and discipline maps.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function normalizeProjectPlanState(array $base, array $incoming = []): array
    {
        $defaults = self::defaultProjectPlanState();
        $state = [];

        foreach ($defaults as $key => $default) {
            if ($key === 'contractors' || $key === 'disciplines') {
                continue;
            }
            $raw = array_key_exists($key, $incoming) ? $incoming[$key] : ($base[$key] ?? $default);
            if (is_bool($default)) {
                $state[$key] = filter_var($raw, FILTER_VALIDATE_BOOL);
            } else {
                $state[$key] = trim((string) ($raw ?? ''));
            }
        }

        $rawContractors = array_key_exists('contractors', $incoming) && is_array($incoming['contractors'])
            ? $incoming['contractors']
            : (is_array($base['contractors'] ?? null) ? $base['contractors'] : $defaults['contractors']);

        $contractors = [];
        foreach ($rawContractors as $row) {
            if (! is_array($row)) {
                continue;
            }
            $contractors[] = [
                'name' => trim((string) ($row['name'] ?? '')),
                'awarded' => ($row['awarded'] ?? 'no') === 'yes' ? 'yes' : 'no',
                'award_reason' => trim((string) ($row['award_reason'] ?? '')),
                'proposal_file' => trim((string) ($row['proposal_file'] ?? '')),
                'inspection_report_file' => trim((string) ($row['inspection_report_file'] ?? '')),
            ];
        }

        if ($contractors === []) {
            $contractors = $defaults['contractors'];
        }
        $state['contractors'] = array_values($contractors);

        $baseDisciplines = is_array($base['disciplines'] ?? null) ? $base['disciplines'] : [];
        $incomingDisciplines = is_array($incoming['disciplines'] ?? null) ? $incoming['disciplines'] : [];
        $disciplines = [];
        foreach (array_keys(self::engineeringDisciplines()) as $disciplineKey) {
            $baseRow = is_array($baseDisciplines[$disciplineKey] ?? null) ? $baseDisciplines[$disciplineKey] : [];
            $incomingRow = is_array($incomingDisciplines[$disciplineKey] ?? null) ? $incomingDisciplines[$disciplineKey] : [];
            $status = trim((string) ($incomingRow['status'] ?? $baseRow['status'] ?? 'pending'));
            if (! in_array($status, ['pending', 'compliant', 'not_applicable'], true)) {
                $status = 'pending';
            }
            $disciplines[$disciplineKey] = [
                'status' => $status,
                'plan_file' => trim((string) ($incomingRow['plan_file'] ?? $baseRow['plan_file'] ?? '')),
            ];
        }
        $state['disciplines'] = $disciplines;

        return $state;
    }

    /**
     * Evaluate whether the Project Plan section has all SPEC-001 milestones completed.
     *
     * @param  array<string, mixed>  $projectPlan
     */
    private function isProjectPlanComplete(array $projectPlan): bool
    {
        $hasScope = array_key_exists((string) ($projectPlan['project_type'] ?? ''), self::projectTypeOptions())
            && array_key_exists((string) ($projectPlan['project_status'] ?? ''), self::projectStatusOptions())
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($projectPlan['target_completion_date'] ?? '')) === 1;

        $hasInspection = in_array($projectPlan['ocular_inspection_status'] ?? '', ['completed_gateway', 'completed_architect'], true)
            && filled($projectPlan['ocular_inspection_report_file'] ?? '');

        $hasArchitectural = in_array($projectPlan['architectural_approval_status'] ?? '', ['approved_gateway', 'approved_distributor', 'approved_both'], true)
            && filled($projectPlan['final_architectural_plan_file'] ?? '');

        $contractors = is_array($projectPlan['contractors'] ?? null) ? $projectPlan['contractors'] : [];
        $namedContractors = array_values(array_filter($contractors, fn (array $row) => filled($row['name'] ?? '')));
        $awardedContractors = array_values(array_filter($contractors, fn (array $row) => ($row['awarded'] ?? 'no') === 'yes'));
        $hasAward = count($awardedContractors) === 1
            && filled($awardedContractors[0]['name'] ?? '')
            && filled($awardedContractors[0]['proposal_file'] ?? '')
            && filled($awardedContractors[0]['award_reason'] ?? '')
            && (count($namedContractors) <= 1 || filled($projectPlan['bid_comparison_file'] ?? ''));

        $hasBuildingPermit = filled($projectPlan['building_permit_number'] ?? '')
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($projectPlan['building_permit_date'] ?? '')) === 1
            && filled($projectPlan['building_permit_file'] ?? '');

        $disciplines = is_array($projectPlan['disciplines'] ?? null) ? $projectPlan['disciplines'] : [];
        $allDisciplinesDone = true;
        foreach (array_keys(self::engineeringDisciplines()) as $key) {
            $row = $disciplines[$key] ?? ['status' => 'pending', 'plan_file' => ''];
            if (($row['status'] ?? 'pending') === 'not_applicable') {
                continue;
            }
            if (($row['status'] ?? 'pending') !== 'compliant' || ! filled($row['plan_file'] ?? '')) {
                $allDisciplinesDone = false;
                break;
            }
        }

        $hasAcceptance = filled($projectPlan['certificate_of_completion_file'] ?? '')
            && ($projectPlan['gateway_acceptance_status'] ?? '') === 'accepted';

        return $hasScope
            && $hasInspection
            && $hasArchitectural
            && $hasAward
            && $hasBuildingPermit
            && $allDisciplinesDone
            && $hasAcceptance;
    }

    public function create(Request $request): View
    {
        return $this->renderEntryForm($request, null);
    }

    public function edit(Request $request, DealerApplication $dealerApplication): View
    {
        $dealerApplication->load([
            'site.company',
            'site.lease',
            'site.projectPlan.contractors',
            'site.files',
        ]);

        return $this->renderEntryForm($request, $dealerApplication);
    }

    private function renderEntryForm(Request $request, ?DealerApplication $dealerApplication): View
    {
        $steps = self::availableSteps();
        $companies = $this->companiesForSession($request);
        $draft = $dealerApplication
            ? $this->persistence->toFormState($dealerApplication)
            : $request->session()->get(self::SESSION_DRAFT_KEY, []);

        if (! is_array($draft)) {
            $draft = [];
        }

        $dealerName = (string) old('dealer_name', $draft['dealer_name'] ?? '');
        $companyId = (string) old('company_id', $draft['company_id'] ?? '');
        $companyName = (string) old('company_name', $draft['company_name'] ?? '');
        $proposedLocation = (string) old('proposed_location', $draft['proposed_location'] ?? '');
        $facilityClassification = (string) old('facility_classification', $draft['facility_classification'] ?? '');
        $facilityType = (string) old('facility_type', $draft['facility_type'] ?? '');

        $documentsState = array_replace_recursive(
            self::defaultDocumentsState(),
            $this->normalizeSecretaryCertificateStatus(is_array($draft['documents'] ?? null) ? $draft['documents'] : [])
        );

        $leaseState = array_replace(
            self::defaultLeaseState(),
            is_array($draft['lease'] ?? null) ? $draft['lease'] : []
        );

        $projectPlanState = $this->normalizeProjectPlanState(
            self::defaultProjectPlanState(),
            is_array($draft['project_plan'] ?? null) ? $draft['project_plan'] : []
        );

        $dealerInfoComplete = trim($companyName) !== ''
            && trim($dealerName) !== ''
            && trim($proposedLocation) !== ''
            && trim($facilityClassification) !== ''
            && trim($facilityType) !== '';
        $documentsComplete = $this->isDocumentsSectionComplete($documentsState);
        $leaseComplete = $this->isLeaseDetailsComplete($leaseState);
        $projectPlanComplete = $this->isProjectPlanComplete($projectPlanState);

        $completedCount = ($dealerInfoComplete ? 1 : 0)
            + ($documentsComplete ? 1 : 0)
            + ($leaseComplete ? 1 : 0)
            + ($projectPlanComplete ? 1 : 0);
        $completionPercent = (int) round(($completedCount / count($steps)) * 100);

        $steps = array_map(function (array $step) use ($dealerInfoComplete, $documentsComplete, $leaseComplete, $projectPlanComplete) {
            if ($step['id'] === 'dealer-information') {
                $step['status'] = $dealerInfoComplete ? 'completed' : 'active';
            } elseif ($step['id'] === 'documents') {
                $step['status'] = $documentsComplete ? 'completed' : 'pending';
            } elseif ($step['id'] === 'lease-details') {
                $step['status'] = $leaseComplete ? 'completed' : 'pending';
            } elseif ($step['id'] === 'project-plan-billing') {
                $step['status'] = $projectPlanComplete ? 'completed' : 'pending';
            } else {
                $step['status'] = 'pending';
            }

            return $step;
        }, $steps);

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');

        return view('dnd.dealer-development.create', [
            'statusDates' => self::STATUS_DATES,
            'todayDate' => now($timezone)->toDateString(),
            'pageTitle' => $dealerApplication
                ? "{$dealerName} — Dealer Development"
                : 'Create New Entry — Dealer Development',
            'storeUrl' => $dealerApplication
                ? route('dnd.dealer-development.update', $dealerApplication)
                : route('dnd.dealer-development.store'),
            'dealerApplicationId' => $dealerApplication?->id,
            'initialFiles' => $dealerApplication
                ? $this->persistence->initialFilesMap($dealerApplication)
                : [],
            'steps' => $steps,
            'upcomingSteps' => array_filter(self::workflowSteps(), fn (array $step) => ! $step['implemented']),
            'companies' => $companies,
            'distributors' => self::distributorOptions(),
            'companyDocuments' => self::companyDocumentRepository(),
            'companyDocumentsByCompany' => $this->persistence->corporateDocumentsByCompany(),
            'facilityClassificationOptions' => self::facilityClassificationOptions(),
            'facilityTypeOptions' => self::facilityTypeOptions(),
            'regionOptions' => self::regionOptions(),
            'projectTypeOptions' => self::projectTypeOptions(),
            'projectStatusOptions' => self::projectStatusOptions(),
            'ocularInspectionOptions' => self::ocularInspectionOptions(),
            'architecturalApprovalOptions' => self::architecturalApprovalOptions(),
            'engineeringDisciplines' => self::engineeringDisciplines(),
            'formState' => [
                'dealer_name' => $dealerName,
                'company_id' => $companyId,
                'company_name' => $companyName,
                'proposed_location' => $proposedLocation,
                'facility_classification' => $facilityClassification,
                'facility_type' => $facilityType,
                'documents' => $documentsState,
                'lease' => $leaseState,
                'project_plan' => $projectPlanState,
                'status' => $draft['status'] ?? 'new',
                'saved_at' => $draft['saved_at'] ?? null,
            ],
            'initialCompletedCount' => $completedCount,
            'initialCompletion' => $completionPercent,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        return $this->persistEntry($request, null);
    }

    public function update(Request $request, DealerApplication $dealerApplication): JsonResponse|RedirectResponse
    {
        $dealerApplication->load([
            'site.company',
            'site.lease',
            'site.projectPlan.contractors',
            'site.files',
        ]);

        return $this->persistEntry($request, $dealerApplication);
    }

    private function persistEntry(Request $request, ?DealerApplication $dealerApplication): JsonResponse|RedirectResponse
    {
        if ($request->has('payload') && is_string($request->input('payload'))) {
            $decoded = json_decode($request->input('payload'), true);
            if (is_array($decoded)) {
                $request->merge($decoded);
            }
        }

        $action = $request->input('submit_action', 'continue');
        $section = (string) $request->input('section', 'dealer-information');

        if (! in_array($action, ['draft', 'continue'], true)) {
            $action = 'continue';
        }

        if (! in_array($section, ['dealer-information', 'documents', 'lease-details', 'project-plan-billing'], true)) {
            $section = 'dealer-information';
        }

        $classificationRule = Rule::in(array_keys(self::facilityClassificationOptions()));
        $facilityTypeRule = Rule::in(array_keys(self::facilityTypeOptions()));
        $regionRule = Rule::in(array_keys(self::regionOptions()));
        $projectTypeRule = Rule::in(array_keys(self::projectTypeOptions()));
        $projectStatusRule = Rule::in(array_keys(self::projectStatusOptions()));
        $ocularInspectionRule = Rule::in(array_keys(self::ocularInspectionOptions()));
        $architecturalApprovalRule = Rule::in(array_keys(self::architecturalApprovalOptions()));

        $requireIdentity = $dealerApplication === null || ($action === 'continue' && $section === 'dealer-information');
        $requireDealerInfo = $action === 'continue' && $section === 'dealer-information';
        $requireLeaseDetails = $action === 'continue' && $section === 'lease-details';
        $requireProjectPlan = $action === 'continue' && $section === 'project-plan-billing';

        $rules = [
            'company_id' => ['nullable', 'string', 'max:64'],
            'company_name' => [$requireIdentity ? 'required' : 'nullable', 'string', 'max:200'],
            'dealer_name' => [$requireIdentity ? 'required' : 'nullable', 'string', 'max:160'],
            'proposed_location' => [$requireDealerInfo ? 'required' : 'nullable', 'string', 'max:500'],
            'facility_classification' => [$requireDealerInfo ? 'required' : 'nullable', 'string', $classificationRule],
            'facility_type' => [$requireDealerInfo ? 'required' : 'nullable', 'string', $facilityTypeRule],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'documents' => ['nullable', 'array'],
            'lease' => ['nullable', 'array'],
            'project_plan' => ['nullable', 'array'],
            'status_changed_at' => ['sometimes', 'array:'.implode(',', array_keys(self::STATUS_DATES))],
            'status_changed_at.*' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z'],
            'files' => ['nullable', 'array'],
            'files.*' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,doc,docx,xls,xlsx,dwg,dxf'],
        ];

        $messages = [
            'documents.business_plan.status.required' => 'Choose a Business Plan status before saving Documents.',
            'company_name.required' => 'Please select a registered company or register a new one.',
            'dealer_name.required' => 'Proposed Dealer Name is required before continuing.',
            'proposed_location.required' => 'Proposed Location is required before continuing.',
            'facility_classification.required' => 'Please select a Facility Classification.',
            'facility_type.required' => 'Please select a Facility Type.',
            'lease.site_address.required' => 'Physical Site Address is required before saving Lease Details.',
            'lease.lot_area.required' => 'Total Lot Area (sqm) is required before saving Lease Details.',
            'lease.lot_area.numeric' => 'Total Lot Area must be a valid number.',
            'lease.lot_area.gt' => 'Total Lot Area must be greater than zero.',
            'lease.city.required' => 'City / Municipality is required before saving Lease Details.',
            'lease.region.required' => 'Please select a Region.',
            'lease.region.in' => 'Please select a valid Region.',
            'lease.start_date.required' => 'Lease Start Date is required before saving Lease Details.',
            'lease.start_date.date_format' => 'Enter a valid Lease Start Date.',
            'lease.end_date.required' => 'Lease End Date is required before saving Lease Details.',
            'lease.end_date.date_format' => 'Enter a valid Lease End Date.',
            'lease.end_date.after' => 'Lease End Date must be after the Lease Start Date.',
            'lease.monthly_rent.required' => 'Starting Monthly Rent (PHP) is required before saving Lease Details.',
            'lease.monthly_rent.numeric' => 'Starting Monthly Rent must be a valid amount.',
            'lease.monthly_rent.gt' => 'Starting Monthly Rent must be greater than zero.',
            'lease.annual_escalation.numeric' => 'Annual Escalation (%) must be a valid number.',
            'lease.annual_escalation.min' => 'Annual Escalation (%) cannot be negative.',
            'lease.annual_escalation.max' => 'Annual Escalation (%) cannot exceed 100%.',
            'project_plan.project_type.required' => 'Please select a Project Type (Ground-Up Construction or Renovation).',
            'project_plan.project_type.in' => 'Please select a valid Project Type.',
            'project_plan.project_status.required' => 'Please select a Project Status before saving Project Plan.',
            'project_plan.project_status.in' => 'Please select a valid Project Status.',
            'project_plan.start_date.date_format' => 'Enter a valid Project Start Date.',
            'project_plan.target_completion_date.date_format' => 'Enter a valid Target Turnover Date.',
            'project_plan.revised_target_date.date_format' => 'Enter a valid Revised Target Date.',
            'project_plan.actual_end_date.date_format' => 'Enter a valid Actual End Date.',
            'project_plan.turnover_date.date_format' => 'Enter a valid Turnover Date.',
            'project_plan.building_permit_date.date_format' => 'Enter a valid Building Permit Date.',
            'project_plan.occupancy_permit_date.date_format' => 'Enter a valid Occupancy Permit Date.',
        ];

        $validated = $request->validate($rules, $messages);

        $existingDraft = $dealerApplication
            ? $this->persistence->toFormState($dealerApplication)
            : [];

        $companyId = trim((string) ($validated['company_id'] ?? $existingDraft['company_id'] ?? ''));
        $companyName = trim((string) ($validated['company_name'] ?? $existingDraft['company_name'] ?? ''));
        $dealerName = trim((string) ($validated['dealer_name'] ?? $existingDraft['dealer_name'] ?? ''));
        $proposedLocation = trim((string) ($validated['proposed_location'] ?? $existingDraft['proposed_location'] ?? ''));
        $facilityClassification = trim((string) ($validated['facility_classification'] ?? $existingDraft['facility_classification'] ?? ''));
        $facilityType = trim((string) ($validated['facility_type'] ?? $existingDraft['facility_type'] ?? ''));
        $remarks = trim((string) ($validated['remarks'] ?? $existingDraft['remarks'] ?? ''));

        $previousDocuments = array_replace_recursive(
            self::defaultDocumentsState(),
            $this->normalizeSecretaryCertificateStatus(is_array($existingDraft['documents'] ?? null) ? $existingDraft['documents'] : [])
        );
        $documentsState = array_replace_recursive(
            $previousDocuments,
            $this->normalizeSecretaryCertificateStatus(is_array($validated['documents'] ?? null) ? $validated['documents'] : [])
        );

        $previousLease = array_replace(
            self::defaultLeaseState(),
            is_array($existingDraft['lease'] ?? null) ? $existingDraft['lease'] : []
        );
        $incomingLease = is_array($validated['lease'] ?? null) ? $validated['lease'] : [];
        $leaseState = [];
        foreach (self::defaultLeaseState() as $key => $default) {
            $rawValue = array_key_exists($key, $incomingLease) ? $incomingLease[$key] : ($previousLease[$key] ?? $default);
            $leaseState[$key] = trim((string) ($rawValue ?? ''));
        }

        $previousProjectPlan = $this->normalizeProjectPlanState(
            self::defaultProjectPlanState(),
            is_array($existingDraft['project_plan'] ?? null) ? $existingDraft['project_plan'] : []
        );
        $projectPlanState = $this->normalizeProjectPlanState(
            $previousProjectPlan,
            is_array($validated['project_plan'] ?? null) ? $validated['project_plan'] : []
        );

        $sectionValidator = validator([
            'documents' => $documentsState,
            'lease' => $leaseState,
            'project_plan' => $projectPlanState,
        ], [
            'documents.business_plan.status' => [
                $action === 'continue' && $section === 'documents' ? 'required' : 'nullable',
                Rule::in(['submitted', 'revise', 'approved']),
            ],
            'documents.notice_of_award' => ['required', 'array:status,date,award_file'],
            'documents.notice_of_award.status' => ['required', Rule::in(['pending', 'received'])],
            'documents.notice_of_award.award_file' => ['nullable', 'string', 'max:255'],
            'documents.secretary_certificate' => ['required', 'array'],
            'documents.secretary_certificate.notarization_status' => ['required', Rule::in(['draft_generated', 'pending_notarization', 'notarized'])],
            'documents.secretary_certificate.signatory_name' => ['nullable', 'string', 'max:200'],
            'documents.other_documents.dispatched' => ['required', Rule::in(['yes', 'not_yet'])],
            'documents.dealer_agreement.status' => ['required', Rule::in(['pending', 'final_draft_received', 'executed'])],
            'lease.lease_contract_file' => ['nullable', 'string', 'max:255'],
            'lease.tax_declaration_file' => ['nullable', 'string', 'max:255'],
            'lease.rpt_file' => ['nullable', 'string', 'max:255'],
            'lease.site_plan_file' => ['nullable', 'string', 'max:255'],
            'lease.site_address' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', 'max:500'],
            'lease.lot_area' => [$requireLeaseDetails ? 'required' : 'nullable', 'numeric', 'gt:0'],
            'lease.city' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', 'max:120'],
            'lease.region' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', $regionRule],
            'lease.start_date' => [$requireLeaseDetails ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'lease.end_date' => array_values(array_filter([
                $requireLeaseDetails ? 'required' : 'nullable',
                'date_format:Y-m-d',
                ($requireLeaseDetails || ($leaseState['start_date'] !== '' && $leaseState['end_date'] !== '')) ? 'after:lease.start_date' : null,
            ])),
            'lease.monthly_rent' => [$requireLeaseDetails ? 'required' : 'nullable', 'numeric', 'gt:0'],
            'lease.annual_escalation' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'project_plan.project_type' => [$requireProjectPlan ? 'required' : 'nullable', 'string', $projectTypeRule],
            'project_plan.project_status' => [$requireProjectPlan ? 'required' : 'nullable', 'string', $projectStatusRule],
            'project_plan.start_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.target_completion_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.revised_target_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.target_revision_reason' => ['nullable', 'string', 'max:500'],
            'project_plan.actual_end_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.turnover_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.ocular_inspection_status' => ['nullable', 'string', $ocularInspectionRule],
            'project_plan.ocular_inspection_report_file' => ['nullable', 'string', 'max:255'],
            'project_plan.architectural_approval_status' => ['nullable', 'string', $architecturalApprovalRule],
            'project_plan.final_architectural_plan_file' => ['nullable', 'string', 'max:255'],
            'project_plan.bid_comparison_file' => ['nullable', 'string', 'max:255'],
            'project_plan.building_permit_number' => ['nullable', 'string', 'max:120'],
            'project_plan.building_permit_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.building_permit_file' => ['nullable', 'string', 'max:255'],
            'project_plan.occupancy_permit_number' => ['nullable', 'string', 'max:120'],
            'project_plan.occupancy_permit_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.occupancy_permit_file' => ['nullable', 'string', 'max:255'],
            'project_plan.certificate_of_completion_file' => ['nullable', 'string', 'max:255'],
            'project_plan.gateway_acceptance_status' => ['required', Rule::in(['pending', 'accepted'])],
        ], $messages);

        $sectionValidator->after(function ($v) use ($documentsState, $requireProjectPlan, $projectPlanState): void {
            $award = $documentsState['notice_of_award'];
            $bpReadyForNoa = ($documentsState['business_plan']['status'] ?? '') === 'approved'
                && filled($documentsState['business_plan']['final_plan_file'] ?? '');
            if (! $bpReadyForNoa
                && (($award['status'] ?? '') === 'received' || filled($award['award_file'] ?? ''))) {
                $v->errors()->add('documents.business_plan.status', 'Record distributor approval and upload the final Business Plan before confirming receipt or attaching the Notice of Award.');
            }

            $secCert = $documentsState['secretary_certificate'];
            if (($secCert['notarization_status'] ?? '') === 'notarized'
                && ! filled($secCert['notarized_file'] ?? '')) {
                $v->errors()->add('documents.secretary_certificate.notarized_file', 'Upload the notarized Secretary Certificate before marking it Signed & notarized.');
            }

            if (! $requireProjectPlan) {
                return;
            }

            if ($projectPlanState['revised_target_date'] !== '' && $projectPlanState['target_revision_reason'] === '') {
                $v->errors()->add('project_plan.target_revision_reason', 'Provide a reason whenever revising the target turnover date.');
            }

            $contractors = $projectPlanState['contractors'];
            $namedContractors = array_values(array_filter($contractors, fn (array $row) => $row['name'] !== ''));
            $awardedContractors = array_values(array_filter($contractors, fn (array $row) => $row['awarded'] === 'yes'));

            if (count($awardedContractors) > 1) {
                $v->errors()->add('project_plan.contractors', 'Provisionally, each project may have at most one awarded contractor.');
            }

            if (count($awardedContractors) === 1) {
                $winner = $awardedContractors[0];
                if ($winner['name'] === '') {
                    $v->errors()->add('project_plan.contractors', 'Enter the awarded contractor’s name.');
                }
                if ($winner['proposal_file'] === '') {
                    $v->errors()->add('project_plan.contractors', 'The awarded contractor must have a bid proposal on file.');
                }
                if ($winner['award_reason'] === '') {
                    $v->errors()->add('project_plan.contractors', 'Record the award reason (and single-bid circumstance if applicable).');
                }
                if (count($namedContractors) > 1 && $projectPlanState['bid_comparison_file'] === '') {
                    $v->errors()->add('project_plan.bid_comparison_file', 'Attach a Bid Comparison sheet when multiple contractors participate.');
                }
            }

            if (in_array($projectPlanState['project_status'], ['under_construction', 'completed', 'turned_over'], true)) {
                if (count($awardedContractors) !== 1) {
                    $v->errors()->add('project_plan.contractors', 'Starting construction requires a recorded contractor award.');
                }
                if ($projectPlanState['building_permit_number'] === '') {
                    $v->errors()->add('project_plan.building_permit_number', 'Building Permit Number is required before starting construction.');
                }
                if ($projectPlanState['building_permit_date'] === '') {
                    $v->errors()->add('project_plan.building_permit_date', 'Building Permit Date is required before starting construction.');
                }
                if ($projectPlanState['building_permit_file'] === '') {
                    $v->errors()->add('project_plan.building_permit_file', 'Upload the Building Permit before starting construction.');
                }
                if ($projectPlanState['target_completion_date'] === '') {
                    $v->errors()->add('project_plan.target_completion_date', 'Target Turnover Date is required when starting construction.');
                }
            }

            if ($projectPlanState['turnover_date'] !== '' || $projectPlanState['project_status'] === 'turned_over') {
                if ($projectPlanState['actual_end_date'] === '') {
                    $v->errors()->add('project_plan.actual_end_date', 'Record the Actual End Date before recording turnover.');
                } elseif ($projectPlanState['turnover_date'] !== '' && $projectPlanState['turnover_date'] < $projectPlanState['actual_end_date']) {
                    $v->errors()->add('project_plan.turnover_date', 'Turnover Date cannot precede the Actual End Date.');
                }
                if (! $projectPlanState['punch_list_resolved']) {
                    $v->errors()->add('project_plan.punch_list_resolved', 'All punch-list items must be resolved before recording turnover.');
                }
            }

            if ($projectPlanState['gateway_acceptance_status'] === 'accepted') {
                if ($projectPlanState['certificate_of_completion_file'] === '') {
                    $v->errors()->add('project_plan.certificate_of_completion_file', 'Upload the Certificate of Completion before recording Gateway acceptance.');
                }
                foreach (self::engineeringDisciplines() as $key => $meta) {
                    $disc = $projectPlanState['disciplines'][$key] ?? ['status' => 'pending', 'plan_file' => ''];
                    if ($disc['status'] === 'not_applicable') {
                        continue;
                    }
                    if ($disc['status'] !== 'compliant' || $disc['plan_file'] === '') {
                        $v->errors()->add('project_plan.gateway_acceptance_status', 'Gateway acceptance requires all applicable engineering disciplines to be compliant with plans on file.');
                        break;
                    }
                }
            }
        });

        $sectionValidator->validate();

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $savedMoment = now($timezone);
        $documentDates = [];
        foreach (self::STATUS_DATES as $group => $fields) {
            $status = (string) ($documentsState[$group][$fields['status']] ?? '');
            $date = $previousDocuments[$group][$fields['date']] ?? '';
            if ($status === $fields['empty']) {
                $date = '';
            } elseif ($status !== $previousDocuments[$group][$fields['status']]) {
                $event = $validated['status_changed_at'][$group] ?? null;
                $changedAt = $event ? Carbon::parse($event)->setTimezone($timezone) : $savedMoment;
                $date = $changedAt->min($savedMoment)->toDateString();
            }
            $documentsState[$group][$fields['date']] = $date;
            $documentDates[$group] = $date;
        }

        $dealerInfoComplete = $companyName !== ''
            && $dealerName !== ''
            && $proposedLocation !== ''
            && $facilityClassification !== ''
            && $facilityType !== '';
        $documentsComplete = $this->isDocumentsSectionComplete($documentsState);
        $leaseComplete = $this->isLeaseDetailsComplete($leaseState);
        $projectPlanComplete = $this->isProjectPlanComplete($projectPlanState);

        $completedSections = [];
        if ($dealerInfoComplete) {
            $completedSections[] = 'dealer-information';
        }
        if ($documentsComplete) {
            $completedSections[] = 'documents';
        }
        if ($leaseComplete) {
            $completedSections[] = 'lease-details';
        }
        if ($projectPlanComplete) {
            $completedSections[] = 'project-plan-billing';
        }

        $totalSteps = count(self::availableSteps());
        $completedCount = count($completedSections);
        $completionPercent = (int) round(($completedCount / $totalSteps) * 100);
        $savedAt = now(config('compliance.sla.timezone', 'Asia/Manila'))->format('g:i A');

        $company = $this->persistence->resolveCompany($companyId, $companyName);
        if (! $company) {
            return response()->json([
                'message' => 'Please select a registered company or register a new one.',
                'errors' => [
                    'company_name' => ['Please select a registered company or register a new one.'],
                ],
            ], 422);
        }

        $status = $completedCount === $totalSteps
            ? 'completed'
            : ($action === 'draft' ? 'draft' : 'in_progress');
        $currentStage = match (true) {
            $dealerInfoComplete && $documentsComplete && $leaseComplete => 'project-plan-billing',
            $dealerInfoComplete && $documentsComplete => 'lease-details',
            $dealerInfoComplete => 'documents',
            default => 'dealer-information',
        };

        $uploadedFiles = $request->file('files', []);
        if (! is_array($uploadedFiles)) {
            $uploadedFiles = [];
        }

        $savedApplication = $this->persistence->save(
            $dealerApplication,
            $company,
            [
                'dealer_name' => $dealerName,
                'proposed_location' => $proposedLocation,
                'facility_classification' => $facilityClassification,
                'facility_type' => $facilityType,
                'remarks' => $remarks,
                'status' => $status,
                'current_stage' => $currentStage,
                'documents' => $documentsState,
                'lease' => $leaseState,
                'project_plan' => $projectPlanState,
            ],
            $uploadedFiles,
            $request->user()
        );

        $nextSection = match (true) {
            $action === 'continue' && $section === 'dealer-information' => 'documents',
            $action === 'continue' && $section === 'documents' => 'lease-details',
            $action === 'continue' && $section === 'lease-details' => 'project-plan-billing',
            default => null,
        };

        $feedbackMessage = match (true) {
            $action === 'draft' => 'Dealer Development draft saved. You can continue completing the remaining details anytime.',
            $section === 'documents' => 'Documents saved. Proceeding to Lease Details.',
            $section === 'lease-details' => 'Lease Details saved. Proceeding to Project Plan.',
            $section === 'project-plan-billing' => 'Project Plan saved.',
            default => 'Dealer Information saved. Proceeding to Documents.',
        };

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'dealer_application_id' => $savedApplication->id,
                'reference_code' => $savedApplication->reference_code,
                'update_url' => route('dnd.dealer-development.update', $savedApplication),
                'edit_url' => route('dnd.dealer-development.edit', $savedApplication),
                'files' => $this->persistence->initialFilesMap($savedApplication),
                'action' => $action,
                'section' => $section,
                'message' => $feedbackMessage,
                'saved_at' => $savedAt,
                'document_dates' => $documentDates,
                'status' => $savedApplication->status,
                'dealer_information_completed' => $dealerInfoComplete,
                'documents_completed' => $documentsComplete,
                'lease_details_completed' => $leaseComplete,
                'project_plan_completed' => $projectPlanComplete,
                'completed_count' => $completedCount,
                'completion_percent' => $completionPercent,
                'next_section' => $nextSection,
            ]);
        }

        return redirect()
            ->route('dnd.dealer-development.edit', $savedApplication)
            ->with('dealer_development_status', $feedbackMessage);
    }

    public function downloadFile(SiteFile $siteFile): StreamedResponse
    {
        if (! filled($siteFile->file_path) || ! Storage::disk('local')->exists($siteFile->file_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($siteFile->file_path, $siteFile->original_file_name);
    }

    public function storeCompany(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Company Name is required.',
        ]);

        $name = trim((string) $validated['name']);
        $address = trim((string) ($validated['address'] ?? ''));

        $duplicate = Company::query()
            ->whereRaw('LOWER(legal_name) = ?', [Str::lower($name)])
            ->exists();

        if ($duplicate) {
            return response()->json([
                'message' => 'A company with this name already exists. Please select it from the list.',
                'errors' => [
                    'name' => ['A company with this name already exists.'],
                ],
            ], 422);
        }

        $created = Company::create([
            'legal_name' => $name,
            'legal_address' => $address !== '' ? $address : 'Address not provided',
            'is_active' => true,
            'created_by' => $request->user()?->id,
        ]);

        return response()->json([
            'ok' => true,
            'company' => [
                'id' => (string) $created->id,
                'name' => $created->legal_name,
                'address' => $created->legal_address,
                'tin' => (string) ($created->tin ?? ''),
            ],
        ], 201);
    }
}
