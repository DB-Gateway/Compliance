<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DealerDevelopmentController extends Controller
{
    private const STATUS_DATES = [
        'business_plan' => ['status' => 'status', 'date' => 'date', 'empty' => ''],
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
                'implemented' => false,
                'description' => 'This section will be completed in the next phase.',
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
     * Default Documents section state (Parts A–D).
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
            'secretary_certificate' => [
                'signatory_name' => '',
                'notarization_status' => 'pending_notarization', // pending_notarization | draft_generated | notarized | reused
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
        $customCompanies = $request->session()->get(self::SESSION_COMPANIES_KEY, []);

        if (! is_array($customCompanies)) {
            $customCompanies = [];
        }

        return array_values(array_merge($this->defaultCompanies(), $customCompanies));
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
            filled($draft['dealer_name'] ?? null)
            || filled($draft['company_name'] ?? null)
            || filled($draft['proposed_location'] ?? null)
            || filled($draft['lease']['site_address'] ?? null)
        )) {
            $totalSteps = count(self::availableSteps());
            $completedList = is_array($draft['completed_sections'] ?? null) ? $draft['completed_sections'] : [];
            $completedSections = count(array_intersect(array_column(self::availableSteps(), 'id'), $completedList));
            $completionPercent = (int) round(($completedSections / $totalSteps) * 100);
            $isDealerInfoDone = in_array('dealer-information', $completedList, true);
            $isDocumentsDone = in_array('documents', $completedList, true);
            $stageId = match (true) {
                $isDealerInfoDone && $isDocumentsDone => 'lease-details',
                $isDealerInfoDone => 'documents',
                default => 'dealer-information',
            };
            $stageLabel = match ($stageId) {
                'lease-details' => 'Lease Details',
                'documents' => 'Documents',
                default => 'Dealer Information',
            };

            array_unshift($entries, [
                'id' => 'dd-session-draft',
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
            ]);
        }

        return $entries;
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
     * Evaluate whether the Documents section (Parts A–D) has all core milestones completed.
     *
     * @param  array<string, mixed>  $documents
     */
    private function isDocumentsSectionComplete(array $documents): bool
    {
        $bpApproved = ($documents['business_plan']['status'] ?? '') === 'approved';
        $secCertDone = in_array($documents['secretary_certificate']['notarization_status'] ?? '', ['notarized', 'reused'], true)
            && filled($documents['secretary_certificate']['notarized_file'] ?? '');
        $docsDispatched = ($documents['other_documents']['dispatched'] ?? '') === 'yes';
        $agreementExecuted = ($documents['dealer_agreement']['status'] ?? '') === 'executed'
            && filled($documents['dealer_agreement']['executed_file'] ?? '');

        return $bpApproved && $secCertDone && $docsDispatched && $agreementExecuted;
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

    public function create(Request $request): View
    {
        $steps = self::availableSteps();
        $companies = $this->companiesForSession($request);
        $draft = $request->session()->get(self::SESSION_DRAFT_KEY, []);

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
            is_array($draft['documents'] ?? null) ? $draft['documents'] : []
        );

        $leaseState = array_replace(
            self::defaultLeaseState(),
            is_array($draft['lease'] ?? null) ? $draft['lease'] : []
        );

        $dealerInfoComplete = trim($companyName) !== ''
            && trim($dealerName) !== ''
            && trim($proposedLocation) !== ''
            && trim($facilityClassification) !== ''
            && trim($facilityType) !== '';
        $documentsComplete = $this->isDocumentsSectionComplete($documentsState);
        $leaseComplete = $this->isLeaseDetailsComplete($leaseState);

        $completedCount = ($dealerInfoComplete ? 1 : 0)
            + ($documentsComplete ? 1 : 0)
            + ($leaseComplete ? 1 : 0);
        $completionPercent = (int) round(($completedCount / count($steps)) * 100);

        $steps = array_map(function (array $step) use ($dealerInfoComplete, $documentsComplete, $leaseComplete) {
            if ($step['id'] === 'dealer-information') {
                $step['status'] = $dealerInfoComplete ? 'completed' : 'active';
            } elseif ($step['id'] === 'documents') {
                $step['status'] = $documentsComplete ? 'completed' : 'pending';
            } elseif ($step['id'] === 'lease-details') {
                $step['status'] = $leaseComplete ? 'completed' : 'pending';
            } else {
                $step['status'] = 'pending';
            }

            return $step;
        }, $steps);

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');

        return view('dnd.dealer-development.create', [
            'statusDates' => self::STATUS_DATES,
            'todayDate' => now($timezone)->toDateString(),
            'pageTitle' => 'Create New Entry — Dealer Development',
            'steps' => $steps,
            'upcomingSteps' => array_filter(self::workflowSteps(), fn (array $step) => ! $step['implemented']),
            'companies' => $companies,
            'distributors' => self::distributorOptions(),
            'companyDocuments' => self::companyDocumentRepository(),
            'facilityClassificationOptions' => self::facilityClassificationOptions(),
            'facilityTypeOptions' => self::facilityTypeOptions(),
            'regionOptions' => self::regionOptions(),
            'formState' => [
                'dealer_name' => $dealerName,
                'company_id' => $companyId,
                'company_name' => $companyName,
                'proposed_location' => $proposedLocation,
                'facility_classification' => $facilityClassification,
                'facility_type' => $facilityType,
                'documents' => $documentsState,
                'lease' => $leaseState,
                'status' => $draft['status'] ?? 'new',
                'saved_at' => $draft['saved_at'] ?? null,
            ],
            'initialCompletedCount' => $completedCount,
            'initialCompletion' => $completionPercent,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $action = $request->input('submit_action', 'continue');
        $section = (string) $request->input('section', 'dealer-information');

        if (! in_array($action, ['draft', 'continue'], true)) {
            $action = 'continue';
        }

        if (! in_array($section, ['dealer-information', 'documents', 'lease-details'], true)) {
            $section = 'dealer-information';
        }

        $classificationRule = Rule::in(array_keys(self::facilityClassificationOptions()));
        $facilityTypeRule = Rule::in(array_keys(self::facilityTypeOptions()));
        $regionRule = Rule::in(array_keys(self::regionOptions()));

        $requireDealerInfo = $action === 'continue' && $section === 'dealer-information';
        $requireLeaseDetails = $action === 'continue' && $section === 'lease-details';

        $rules = [
            'company_id' => ['nullable', 'string', 'max:64'],
            'company_name' => [$requireDealerInfo ? 'required' : 'nullable', 'string', 'max:200'],
            'dealer_name' => [$requireDealerInfo ? 'required' : 'nullable', 'string', 'max:160'],
            'proposed_location' => [$requireDealerInfo ? 'required' : 'nullable', 'string', 'max:500'],
            'facility_classification' => [$requireDealerInfo ? 'required' : 'nullable', 'string', $classificationRule],
            'facility_type' => [$requireDealerInfo ? 'required' : 'nullable', 'string', $facilityTypeRule],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'documents' => ['nullable', 'array'],
            'lease' => ['nullable', 'array'],
            'status_changed_at' => ['sometimes', 'array:business_plan,other_documents,dealer_agreement'],
            'status_changed_at.*' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z'],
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
        ];

        $validated = $request->validate($rules, $messages);

        $existingDraft = $request->session()->get(self::SESSION_DRAFT_KEY, []);
        if (! is_array($existingDraft)) {
            $existingDraft = [];
        }

        $companyId = trim((string) ($validated['company_id'] ?? $existingDraft['company_id'] ?? ''));
        $companyName = trim((string) ($validated['company_name'] ?? $existingDraft['company_name'] ?? ''));
        $dealerName = trim((string) ($validated['dealer_name'] ?? $existingDraft['dealer_name'] ?? ''));
        $proposedLocation = trim((string) ($validated['proposed_location'] ?? $existingDraft['proposed_location'] ?? ''));
        $facilityClassification = trim((string) ($validated['facility_classification'] ?? $existingDraft['facility_classification'] ?? ''));
        $facilityType = trim((string) ($validated['facility_type'] ?? $existingDraft['facility_type'] ?? ''));
        $remarks = trim((string) ($validated['remarks'] ?? $existingDraft['remarks'] ?? ''));

        $previousDocuments = array_replace_recursive(
            self::defaultDocumentsState(),
            is_array($existingDraft['documents'] ?? null) ? $existingDraft['documents'] : []
        );
        $documentsState = array_replace_recursive(
            $previousDocuments,
            is_array($validated['documents'] ?? null) ? $validated['documents'] : []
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

        validator(['documents' => $documentsState, 'lease' => $leaseState], [
            'documents.business_plan.status' => [
                $action === 'continue' && $section === 'documents' ? 'required' : 'nullable',
                Rule::in(['submitted', 'revise', 'approved']),
            ],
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
        ], $messages)->validate();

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

        $totalSteps = count(self::availableSteps());
        $completedCount = count($completedSections);
        $completionPercent = (int) round(($completedCount / $totalSteps) * 100);
        $savedAt = now(config('compliance.sla.timezone', 'Asia/Manila'))->format('g:i A');

        $draft = [
            'company_id' => $companyId,
            'company_name' => $companyName,
            'dealer_name' => $dealerName,
            'proposed_location' => $proposedLocation,
            'facility_classification' => $facilityClassification,
            'facility_type' => $facilityType,
            'remarks' => $remarks,
            'documents' => $documentsState,
            'lease' => $leaseState,
            'status' => $action === 'draft' ? 'draft' : 'in_progress',
            'saved_at' => $savedAt,
            'completed_sections' => $completedSections,
        ];

        $request->session()->put(self::SESSION_DRAFT_KEY, $draft);

        $nextSection = match (true) {
            $action === 'continue' && $section === 'dealer-information' => 'documents',
            $action === 'continue' && $section === 'documents' => 'lease-details',
            default => null,
        };

        $feedbackMessage = match (true) {
            $action === 'draft' => 'Dealer Development draft saved. You can continue completing the remaining details anytime.',
            $section === 'documents' => 'Documents saved. Proceeding to Lease Details.',
            $section === 'lease-details' => 'Lease Details saved.',
            default => 'Dealer Information saved. Proceeding to Documents.',
        };

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'action' => $action,
                'section' => $section,
                'message' => $feedbackMessage,
                'saved_at' => $savedAt,
                'document_dates' => $documentDates,
                'status' => $draft['status'],
                'dealer_information_completed' => $dealerInfoComplete,
                'documents_completed' => $documentsComplete,
                'lease_details_completed' => $leaseComplete,
                'completed_count' => $completedCount,
                'completion_percent' => $completionPercent,
                'next_section' => $nextSection,
            ]);
        }

        return redirect()
            ->route('dnd.dealer-development.create')
            ->with('dealer_development_status', $feedbackMessage);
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
        $existingCompanies = $this->companiesForSession($request);

        foreach ($existingCompanies as $existing) {
            if (Str::lower($existing['name']) === Str::lower($name)) {
                return response()->json([
                    'message' => 'A company with this name already exists. Please select it from the list.',
                    'errors' => [
                        'name' => ['A company with this name already exists.'],
                    ],
                ], 422);
            }
        }

        $company = [
            'id' => 'cmp-'.Str::slug(Str::limit($name, 28, '')).'-'.Str::lower(Str::random(5)),
            'name' => $name,
            'address' => $address,
        ];

        $customCompanies = $request->session()->get(self::SESSION_COMPANIES_KEY, []);
        if (! is_array($customCompanies)) {
            $customCompanies = [];
        }

        $customCompanies[] = $company;
        $request->session()->put(self::SESSION_COMPANIES_KEY, $customCompanies);

        return response()->json([
            'ok' => true,
            'company' => $company,
        ], 201);
    }
}
