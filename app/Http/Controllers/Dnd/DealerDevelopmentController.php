<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use App\Services\AuditLogger;
use App\Services\Dnd\CompletedDealerDossier;
use App\Services\Dnd\DealerDevelopmentDeletion;
use App\Services\Dnd\DealerDevelopmentPersistence;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Support\DndDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DealerDevelopmentController extends Controller
{
    public function __construct(
        private readonly DealerDevelopmentPersistence $persistence,
        private readonly GreenPrerequisiteEvaluator $permitPrerequisites,
    ) {}
    private const STATUS_DATES = [
        'business_plan' => ['status' => 'status', 'date' => 'date', 'empty' => ''],
        'notice_of_award' => ['status' => 'status', 'date' => 'date', 'empty' => 'pending'],
        'secretary_certificate' => ['status' => 'notarization_status', 'date' => 'date', 'empty' => ''],
        'other_documents' => ['status' => 'dispatched', 'date' => 'dispatched_date', 'empty' => 'not_yet'],
        'dealer_agreement' => ['status' => 'status', 'date' => 'date', 'empty' => 'pending'],
    ];

    private const SESSION_DRAFT_KEY = 'dnd_dealer_development_draft';

    private const COMPLETED_OCULAR_INSPECTION_STATUSES = ['completed', 'completed_gateway', 'completed_architect'];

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
                'notarization_status' => 'pending_notarization',
                'date' => '',
                'notarized_file' => '',
            ],
            'other_documents' => [
                'dispatched' => 'not_yet', // yes | not_yet
                'dispatched_date' => '',
            ],
            'dealer_agreement' => [
                'status' => 'pending', // pending | executed
                'date' => '',
                'executed_file' => '',
            ],
        ];
    }

    private function normalizeDocumentStatuses(array $documents): array
    {
        if (is_array($documents['secretary_certificate'] ?? null)) {
            $certificate = Arr::only($documents['secretary_certificate'], ['notarization_status', 'date', 'notarized_file']);
            if (isset($certificate['notarization_status'])) {
                $certificate['notarization_status'] = DealerApplication::normalizeSecretaryCertificateStatus($certificate['notarization_status']);
            }
            $documents['secretary_certificate'] = $certificate;
        }

        if (($documents['dealer_agreement']['status'] ?? '') === 'final_draft_received') {
            $documents['dealer_agreement']['status'] = 'pending';
            $documents['dealer_agreement']['date'] = '';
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
            'escalation_start_date' => '',
            'renewal_intent' => '',
            'renewal_duration_months' => '',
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

    public static function isOcularInspectionCompleted(?string $status): bool
    {
        return in_array($status, self::COMPLETED_OCULAR_INSPECTION_STATUSES, true);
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
            'soas' => [],
            'contractors' => [
                [
                    'name' => '',
                    'awarded' => 'no',
                    'award_reason' => '',
                    'total_contract_cost' => '',
                    'bid_comparison' => '',
                    'bid_comparison_file' => '',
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
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            'incomplete' => 'Pending',
            'completed' => 'Completed',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function facilityClassificationOptions(): array
    {
        return [
            '3S (Sales, Service, Spare Parts)' => '3s',
            '2S (Service & Spare Parts)' => '2s',
            '1S (Sales Showroom Only)' => '1s',
            'Mall Inline' => 'Mall Inline',
            'Car Display only' => 'Car Display only',
            'Service only' => 'Service only',
            'Stock Yard' => 'Stock Yard',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function facilityTypeOptions(): array
    {
        return [
            'Main Dealership' => 'Main Dealership',
            'Satellite Dealership' => 'Satelite Dealership',
        ];
    }

    private static function availableSteps(): array
    {
        return array_values(array_filter(self::workflowSteps(), fn (array $step) => $step['implemented']));
    }

    private function entriesForSession(Request $request, ?CarbonImmutable $today = null): array
    {
        $entries = [];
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
            $company = $this->persistence->resolveCompany((string) ($draft['company_id'] ?? ''));
            $draft['company_id'] = (string) $company?->id;
            $draft['company_name'] = (string) $company?->legal_name;
            $draft['documents'] = array_replace_recursive(self::defaultDocumentsState(), $this->normalizeDocumentStatuses($draft['documents'] ?? []));
            $draft['lease'] = array_replace(self::defaultLeaseState(), $draft['lease'] ?? []);
            $draft['project_plan'] = $this->normalizeProjectPlanState([], $draft['project_plan'] ?? []);
            $companyDocuments = [];
            $completedList = $this->completedSectionIds($draft, $companyDocuments);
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
                'dealer_documents_complete' => $this->persistence->isApplicationDocumentsComplete($draft['documents']),
                'corporate_documents_progress' => $this->corporateDocumentsProgress($draft['documents'], $companyDocuments),
                'company_document_needs' => [],
                'company_documents' => [],
                'business_permit_document_needs' => [],
                'business_permit_documents' => [],
                'reference' => 'Unsaved draft',
                'state' => $draft,
                'updated_iso' => $draft['saved_at_iso'] ?? null,
                'dealer_name' => filled($draft['dealer_name'] ?? null) ? $draft['dealer_name'] : 'Untitled Dealer Entry',
                'company_name' => $company?->legal_name ?? 'Company not yet selected',
                'company_address' => (string) ($draft['proposed_location'] ?? $draft['company_address'] ?? ''),
                'stage_id' => $stageId,
                'stage_label' => $stageLabel,
                'status' => 'incomplete',
                'updated_at' => 'Today · '.($draft['saved_at'] ?? 'Just now'),
                'updated_by' => $request->user()?->name ?? 'DND Officer',
                'is_session_draft' => true,
                'edit_url' => route('dnd.dealer-development.create'),
            ]);
        }

        $businessPermitDate = config('compliance.features.permits_licenses', true)
            ? ($today ?? CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila')))
            : null;
        $dbEntries = $this->persistedEntries(businessPermitDate: $businessPermitDate);
        if ($dbEntries !== []) {
            $entries = array_merge($dbEntries, $entries);
        }

        return $entries;
    }

    /**
     * Normalized list of persisted DND dealer applications synced from the database.
     *
     * @param  (callable(DealerApplication): string)|null  $urlResolver
     * @return array<int, array<string, mixed>>
     */
    public function persistedEntries(?callable $urlResolver = null, ?CarbonImmutable $businessPermitDate = null): array
    {
        $relations = ['site.company', 'site.lease', 'site.projectPlan.contractors', 'site.files', 'bpFile:id,site_id,file_path', 'updater', 'creator'];
        if ($businessPermitDate !== null) {
            $relations = [...$relations, 'site.currentPermits.uploader', 'site.currentPermits.addressReviewer', 'site.prerequisiteDecisions.decider',
                ...array_map(fn (string $relation) => 'site.'.$relation, array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS))];
        }
        $dbApplications = DealerApplication::query()
            ->with($relations)
            ->latest('updated_at')
            ->get();

        if ($dbApplications->isEmpty()) {
            return [];
        }

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $totalSteps = count(self::availableSteps());

        $siteDocs = $this->persistence->corporateDocumentsBySite();
        return $dbApplications->map(function (DealerApplication $application) use ($timezone, $totalSteps, $urlResolver, $siteDocs, $businessPermitDate): array {
            $state = $this->persistence->toFormState($application);
            $state['documents'] = $this->normalizeDocumentStatuses($state['documents']);
            $companyDocuments = $siteDocs[$application->site_id] ?? [];
            $completedList = $this->completedSectionIds($state, $companyDocuments);
            $dealerInfoComplete = in_array('dealer-information', $completedList, true);
            $documentsComplete = in_array('documents', $completedList, true);
            $leaseComplete = in_array('lease-details', $completedList, true);
            $completedSections = count($completedList);
            $isCompleted = $application->status === 'completed';
            $needsCompanyDocuments = $application->site->company?->is_active
                && $application->canRequestCompanyDocuments()
                && config('compliance.features.permits_licenses', true);
            $businessPermitDocuments = $businessPermitDate !== null && $application->site->isDndProposal()
                ? collect($this->permitPrerequisites->evaluate($application->site, $businessPermitDate)['items'])
                    ->only(SitePermit::DND_HANDOFF_TYPES)
                    ->where('status', '!=', 'not_applicable')
                : collect();
            $completionPercent = DealerApplication::completionPercent($completedSections, $totalSteps, $isCompleted);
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
                'state' => $state,
                'updated_iso' => $application->updated_at?->toIso8601String(),
                'dealer_application_id' => $application->id,
                'completed_section_ids' => $completedList,
                'dealer_documents_complete' => $this->persistence->isApplicationDocumentsComplete($state['documents']),
                'corporate_documents_progress' => $this->corporateDocumentsProgress($state['documents'], $companyDocuments),
                'company_document_needs' => $needsCompanyDocuments ? $this->persistence->missingCompanyDocuments($companyDocuments) : [],
                'company_documents' => $needsCompanyDocuments
                    ? collect(\App\Models\CorporateDocument::BIR_TYPES + \App\Models\CorporateDocument::SHARED_TYPES)
                        ->map(fn (string $label, string $type) => [
                            'label' => $label,
                            'status' => in_array($type, array_column(array_filter($companyDocuments, fn (array $doc) => $doc['available']), 'type'), true) ? 'valid' : 'missing',
                            'passes_gate' => in_array($type, array_column(array_filter($companyDocuments, fn (array $doc) => $doc['available']), 'type'), true),
                        ])
                        ->values()
                        ->all()
                    : [],
                'business_permit_document_needs' => $businessPermitDocuments->where('status', 'missing')->pluck('label', 'key')->all(),
                'business_permit_documents' => $businessPermitDocuments->map(fn (array $item) => Arr::only($item, ['key', 'label', 'status', 'passes_gate']))->all(),
                'reference' => $application->reference_code,
                'dealer_name' => $state['dealer_name'] ?: 'Untitled Dealer Entry',
                'company_name' => $state['company_name'] ?: 'Company not yet selected',
                'company_address' => (string) ($state['proposed_location'] ?: $state['lease']['site_address']),
                'stage_id' => $stageId,
                'stage_label' => $stageLabel,
                'completed_sections' => $completedSections,
                'total_sections' => $totalSteps,
                'completion_percent' => $completionPercent,
                'status' => $isCompleted ? 'completed' : 'incomplete',
                'updated_at' => $application->updated_at?->timezone($timezone)->format('F j, Y · g:i A') ?? 'Just now',
                'updated_by' => $application->updater?->name ?? $application->creator?->name ?? 'DND Officer',
                'is_session_draft' => false,
                'edit_url' => $urlResolver
                    ? $urlResolver($application)
                    : route($isCompleted ? 'dnd.dealer-development.completed' : 'dnd.dealer-development.edit', $application),
            ];
        })->all();
    }

    public function dashboard(Request $request): View
    {
        $draft = $request->session()->get(self::SESSION_DRAFT_KEY);
        $draft = is_array($draft) ? $draft : [];
        $filter = $request->query('activity', 'all');
        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));

        return view('dashboard', [
            'pageTitle' => 'DND Compliance Dashboard',
            'hasDealerDraft' => $draft !== [],
            'workflow' => DndDashboard::build(
                $this->entriesForSession($request, $today), self::workflowSteps(),
                is_string($filter) ? $filter : 'all',
                $today,
                is_string($request->query('search')) ? trim($request->query('search')) : '',
                is_string($request->query('region')) ? trim($request->query('region')) : '',
                forDnd: true,
            ),
        ]);
    }

    public function destroy(Request $request, DealerDevelopmentDeletion $deletion): RedirectResponse
    {
        $selection = $request->validate(['selection' => ['required', 'string', 'json']])['selection'];
        $ids = validator(['ids' => json_decode($selection)], [
            'ids' => ['required', 'array', 'list', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ])->validate()['ids'];

        $filesRemoved = $deletion->delete($ids);
        $response = redirect()->route('dnd.dealer-development.index', $request->only(['search', 'stage', 'company', 'status', 'region', 'document_request']))
            ->with('dealer_development_status', count($ids).' dealer development '.Str::plural('record', count($ids)).' deleted.');

        return $filesRemoved ? $response : $response->withErrors(['ids' => 'Dealer records were deleted, but some private files could not be removed.']);
    }

    public function index(Request $request): View
    {
        $allEntries = collect($this->entriesForSession($request));
        $steps = self::workflowSteps();
        $stageOptions = collect($steps)->pluck('label', 'id')->all();
        $statusOptions = self::statusLabels();
        $documentRequestOptions = ['all' => 'All open requests'] + array_map(fn (array $type) => $type['label'], DndDashboard::DOCUMENT_REQUEST_TYPES);
        $documentRequest = $request->query('document_request');
        $documentRequest = is_string($documentRequest) && isset($documentRequestOptions[$documentRequest]) ? $documentRequest : '';
        $region = $request->query('region');
        $region = is_string($region) ? trim($region) : '';
        $regionOptions = $allEntries->map(DndDashboard::dealerRegion(...))->push($region)->filter()->unique()->sort()
            ->mapWithKeys(fn (string $option) => [$option => $option])->all();

        $companyOptions = Company::query()
            ->orderBy('legal_name')
            ->pluck('legal_name')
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

        if ($status === 'pending') {
            $status = 'incomplete';
        }
        if ($status !== '' && ! array_key_exists($status, $statusOptions)) {
            $status = '';
        }

        $filteredEntries = $allEntries->filter(function (array $entry) use ($search, $company, $stage, $status, $region, $documentRequest): bool {
            if ($search !== '') {
                $needle = Str::lower($search);
                $searchFields = [$entry['reference'], $entry['dealer_name'], $entry['company_name']];
                if ($documentRequest === '') {
                    $searchFields = [...$searchFields, $entry['company_address'], $entry['stage_label']];
                }

                if (! str_contains(Str::lower(implode(' ', $searchFields)), $needle)) {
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

            if ($region !== '' && DndDashboard::dealerRegion($entry) !== $region) {
                return false;
            }

            return match ($documentRequest) {
                '' => true,
                'all' => $entry['company_document_needs'] !== [] || $entry['business_permit_document_needs'] !== [],
                default => $entry[DndDashboard::DOCUMENT_REQUEST_TYPES[$documentRequest]['files']] !== [],
            };
        })->values();

        return view('dnd.dealer-development.index', [
            'pageTitle' => 'Dealer Development',
            'entries' => $filteredEntries,
            'progressSections' => DealerApplication::LIFECYCLE_SECTIONS,
            'totalCount' => $allEntries->count(),
            'companyOptions' => $companyOptions,
            'stageOptions' => $stageOptions,
            'statusOptions' => $statusOptions,
            'regionOptions' => $regionOptions,
            'documentRequestOptions' => $documentRequestOptions,
            'filters' => [
                'search' => $search,
                'company' => $company,
                'stage' => $stage,
                'status' => $status,
                'region' => $region,
                'document_request' => $documentRequest,
            ],
        ]);
    }

    /**
     * Evaluate whether the Lease Details section has all primary property documents,
     * site identity fields and commercial lease terms completed.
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
            && is_numeric($lotArea) && (float) $lotArea > 0;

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
     * @param  array<string, UploadedFile>  $uploadedFiles
     * @return array<string, mixed>
     */
    private function normalizeProjectPlanState(array $base, array $incoming = [], array $uploadedFiles = []): array
    {
        $defaults = self::defaultProjectPlanState();
        $state = [];

        foreach ($defaults as $key => $default) {
            if (in_array($key, ['soas', 'contractors', 'disciplines', 'certificate_of_completion_file'], true)) {
                continue;
            }
            $raw = array_key_exists($key, $incoming) ? $incoming[$key] : ($base[$key] ?? $default);
            if (is_bool($default)) {
                $state[$key] = filter_var($raw, FILTER_VALIDATE_BOOL);
            } else {
                $state[$key] = trim((string) ($raw ?? ''));
            }
        }

        $state['soas'] = [];
        foreach ($incoming['soas'] ?? $base['soas'] ?? [] as $index => $row) {
            $sourceIndex = array_key_exists('source_index', $row) ? $row['source_index'] : $index;
            $saved = $sourceIndex !== null ? ($base['soas'][$sourceIndex] ?? []) : [];
            foreach (['voucher', 'statement'] as $field) {
                $row[$field] = $this->projectEvidenceName(
                    $row, $field, $saved[$field] ?? '', $uploadedFiles["pp_soa_{$field}_{$index}"] ?? null,
                );
            }
            $state['soas'][] = Arr::only($row, ['date', 'amount', 'paid', 'voucher', 'statement', 'source_index']);
        }
        $rawContractors = array_key_exists('contractors', $incoming) && is_array($incoming['contractors'])
            ? $incoming['contractors']
            : (is_array($base['contractors'] ?? null) ? $base['contractors'] : $defaults['contractors']);

        $savedContractors = collect($base['contractors'] ?? [])->whereNotNull('id')->keyBy('id');
        $contractors = [];
        foreach ($rawContractors as $row) {
            if (! is_array($row)) {
                continue;
            }
            $saved = $savedContractors->get($row['id'] ?? 0, []);
            $index = count($contractors);
            $contractors[] = [
                ...Arr::only($row, ['id']),
                ...Arr::only(array_replace($saved, $row), ['total_contract_cost']),
                'name' => trim((string) ($row['name'] ?? '')),
                'awarded' => ($row['awarded'] ?? 'no') === 'yes' ? 'yes' : 'no',
                'award_reason' => trim((string) ($row['award_reason'] ?? '')),
                'bid_comparison' => $saved['bid_comparison'] ?? '',
                'bid_comparison_file' => $this->projectEvidenceName(
                    $row, 'bid_comparison_file', $saved['bid_comparison_file'] ?? '', $uploadedFiles["pp_contractor_comparison_{$index}"] ?? null,
                ),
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
            $disciplines[$disciplineKey] = [
                'status' => $baseRow['status'] ?? 'pending',
                'plan_file' => $this->projectEvidenceName(
                    $incomingRow, 'plan_file', $baseRow['plan_file'] ?? '', $uploadedFiles["pp_discipline_{$disciplineKey}_file"] ?? null,
                ),
            ];
        }
        $state['disciplines'] = $disciplines;
        $savedCertificate = $base['certificate_of_completion_file'] ?? '';
        $state['certificate_of_completion_file'] = $state['gateway_acceptance_status'] === 'accepted'
            ? $this->projectEvidenceName($incoming, 'certificate_of_completion_file', $savedCertificate, $uploadedFiles['pp_certificate_of_completion_input'] ?? null)
            : $savedCertificate;

        return self::withEngineeringPlanStatuses($state);
    }

    private function projectEvidenceName(array $incoming, string $key, string $savedName, ?UploadedFile $upload): string
    {
        return $upload?->getClientOriginalName()
            ?? (array_key_exists($key, $incoming) && blank($incoming[$key]) ? '' : $savedName);
    }

    public static function withEngineeringPlanStatuses(array $plan): array
    {
        foreach ($plan['disciplines'] as $key => $discipline) {
            if ($discipline['status'] !== 'not_applicable') {
                $plan['disciplines'][$key]['status'] = filled($discipline['plan_file']) ? 'compliant' : 'pending';
            }
        }

        return $plan;
    }

    public static function hasCompletedGatewayAcceptance(array $plan): bool
    {
        return ($plan['gateway_acceptance_status'] ?? null) === 'accepted'
            && filled($plan['certificate_of_completion_file'] ?? '')
            && collect(array_keys(self::engineeringDisciplines()))->every(fn (string $key): bool =>
                ($plan['disciplines'][$key]['status'] ?? null) === 'not_applicable'
                || filled($plan['disciplines'][$key]['plan_file'] ?? '')
            );
    }

    private function hasBidComparison(array $namedContractors, array $projectPlan): bool
    {
        return count($namedContractors) <= 1 || filled($projectPlan['bid_comparison_file'] ?? '')
            || collect($namedContractors)->every(fn ($row) => filled($row['bid_comparison_file'] ?? null) || filled($row['bid_comparison'] ?? null));
    }

    /**
     * Evaluate whether the Project Plan section has all SPEC-001 milestones completed.
     *
     * @param  array<string, mixed>  $projectPlan
     */
    private function isProjectPlanComplete(array $projectPlan): bool
    {
        $hasScope = array_key_exists((string) ($projectPlan['project_type'] ?? ''), self::projectTypeOptions())
            && (blank($projectPlan['revised_target_date'] ?? '') || filled($projectPlan['target_revision_reason'] ?? ''))
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($projectPlan['turnover_date'] ?? '')) === 1
            && filled($projectPlan['actual_end_date'] ?? '')
            && $projectPlan['turnover_date'] >= $projectPlan['actual_end_date']
            && ! empty($projectPlan['punch_list_resolved']);

        $hasInspection = self::isOcularInspectionCompleted($projectPlan['ocular_inspection_status'] ?? null)
            && filled($projectPlan['ocular_inspection_report_file'] ?? '');

        $hasArchitectural = in_array($projectPlan['architectural_approval_status'] ?? '', ['approved_gateway', 'approved_distributor', 'approved_both'], true)
            && filled($projectPlan['final_architectural_plan_file'] ?? '');

        $contractors = is_array($projectPlan['contractors'] ?? null) ? $projectPlan['contractors'] : [];
        $namedContractors = array_values(array_filter($contractors, fn (array $row) => filled($row['name'] ?? '')));
        $awardedContractors = array_values(array_filter($contractors, fn (array $row) => ($row['awarded'] ?? 'no') === 'yes'));
        $hasAward = count($awardedContractors) === 1
            && filled($awardedContractors[0]['name'] ?? '')
            && filled($awardedContractors[0]['proposal_file'] ?? '')
            && filled($awardedContractors[0]['total_contract_cost'] ?? null)
            && $this->hasBidComparison($namedContractors, $projectPlan);

        $hasBuildingPermit = filled($projectPlan['building_permit_number'] ?? '')
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($projectPlan['building_permit_date'] ?? '')) === 1
            && filled($projectPlan['building_permit_file'] ?? '');

        return $hasScope
            && $hasInspection
            && $hasArchitectural
            && $hasAward
            && $hasBuildingPermit
            && self::hasCompletedGatewayAcceptance($projectPlan)
            && ! array_any($projectPlan['soas'] ?? [], self::soaNeedsVoucher(...));
    }

    private static function soaNeedsVoucher(array $row): bool
    {
        return (float) ($row['paid'] ?? 0) > 0 && blank($row['voucher'] ?? null);
    }

    private function completedLifecycleSections(bool $identity, bool $applicationDocs, bool $corporateDocs, bool $lease, bool $project): array
    {
        return array_keys(array_filter([
            'dealer-information' => $identity,
            'documents' => $applicationDocs,
            'corporate-documents' => $corporateDocs,
            'lease-details' => $lease,
            'project-plan-billing' => $project,
        ]));
    }

    private function corporateDocumentsProgress(array $documents, array $companyDocuments): string
    {
        return match (true) {
            $this->persistence->isCorporateDocumentsComplete($documents, $companyDocuments) => 'Completed',
            ($documents['other_documents']['dispatched'] ?? '') === 'yes',
            array_any($companyDocuments, static fn (array $document) => $document['available']) => 'Pending',
            default => 'Not Started',
        };
    }

    private function completedSectionIds(array $state, array $companyDocuments): array
    {
        $hasDealerInformation = filled($state['company_name'] ?? '')
            && filled($state['dealer_name'] ?? '')
            && filled($state['proposed_location'] ?? '')
            && filled($state['facility_classification'] ?? '')
            && filled($state['facility_type'] ?? '')
            && filled($state['remarks'] ?? '');

        return array_keys(array_filter([
            'dealer-information' => $hasDealerInformation,
            'documents' => $this->persistence->isDocumentsSectionComplete($state['documents'], $companyDocuments),
            'lease-details' => $this->isLeaseDetailsComplete($state['lease']),
            'project-plan-billing' => $this->isProjectPlanComplete($state['project_plan']),
        ]));
    }

    public function complete(Request $request, DealerApplication $dealerApplication): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($request, $dealerApplication): void {
            $site = Site::query()->lockForUpdate()->findOrFail($dealerApplication->site_id);
            $dealerApplication->refresh();
            if ($dealerApplication->status === 'completed') {
                return;
            }

            $site->load(['company', 'lease', 'projectPlan.contractors', 'files']);
            $dealerApplication->setRelation('site', $site);
            $state = $this->persistence->toFormState($dealerApplication);
            $companyDocuments = $this->persistence->corporateDocumentsBySite($site->id)[$site->id] ?? [];
            if (count($this->completedSectionIds($state, $companyDocuments)) !== count(self::availableSteps())) {
                throw ValidationException::withMessages(['completion' => 'Finish saving all four sections before completing this dealer entry.']);
            }

            $previousStatus = $dealerApplication->status;
            $dealerApplication->update(['status' => 'completed', 'updated_by' => $request->user()->id]);
            $site->update(['status' => 'active']);

            app(AuditLogger::class)->record(
                action: 'dealer_application_completed',
                module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: "Completed dealer application {$dealerApplication->reference_code} for {$site->operating_name}.",
                subject: $dealerApplication,
                oldValues: ['status' => $previousStatus],
                newValues: [
                    'status' => 'completed',
                    'reference_code' => $dealerApplication->reference_code,
                    'dealer_name' => $site->operating_name,
                ],
                request: $request,
            );
        });

        $redirectUrl = route('dnd.dealer-development.completed', $dealerApplication);

        return $request->expectsJson()
            ? response()->json(['redirect_url' => $redirectUrl])
            : redirect($redirectUrl);
    }

    public function completed(DealerApplication $dealerApplication, CompletedDealerDossier $dossier): View
    {
        abort_unless($dealerApplication->status === 'completed', 404);

        return view('dnd.dealer-development.completed', [
            'dealerApplication' => $dealerApplication,
            'dossier' => $dossier->build($dealerApplication),
        ]);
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
        $companies = $this->persistence->activeCompanies();
        $draft = $dealerApplication
            ? $this->persistence->toFormState($dealerApplication)
            : $request->session()->get(self::SESSION_DRAFT_KEY, []);

        if (! is_array($draft)) {
            $draft = [];
        }

        $dealerName = (string) old('dealer_name', $draft['dealer_name'] ?? '');
        $companyId = (string) old('company_id', $draft['company_id'] ?? '');
        $selectedCompany = $this->persistence->resolveCompany($companyId, $dealerApplication?->site?->company_id);
        $companyId = (string) $selectedCompany?->id;
        $companyName = (string) $selectedCompany?->legal_name;
        $proposedLocation = (string) old('proposed_location', $draft['proposed_location'] ?? '');
        $facilityClassification = (string) old('facility_classification', $draft['facility_classification'] ?? '');
        $hasLegacy4sClassification = $dealerApplication?->site?->facility_classification === '4S';
        if (! $hasLegacy4sClassification && $facilityClassification === Site::LEGACY_4S_CLASSIFICATION_LABEL) {
            $facilityClassification = '';
        }
        $facilityType = (string) old('facility_type', $draft['facility_type'] ?? '');
        $remarks = (string) old('remarks', $draft['remarks'] ?? '');

        $documentsState = array_replace_recursive(
            self::defaultDocumentsState(),
            $this->normalizeDocumentStatuses(is_array($draft['documents'] ?? null) ? $draft['documents'] : [])
        );

        $leaseState = array_replace(
            self::defaultLeaseState(),
            is_array($draft['lease'] ?? null) ? $draft['lease'] : []
        );

        $draftProjectPlan = is_array($draft['project_plan'] ?? null) ? $draft['project_plan'] : [];
        $projectPlanState = $dealerApplication
            ? $this->normalizeProjectPlanState($draftProjectPlan)
            : $this->normalizeProjectPlanState([], $draftProjectPlan);

        $dealerInfoComplete = trim($companyName) !== ''
            && trim($dealerName) !== ''
            && trim($proposedLocation) !== ''
            && trim($facilityClassification) !== ''
            && trim($facilityType) !== ''
            && trim($remarks) !== '';
        $siteCompanyDocs = $dealerApplication?->site_id
            ? ($this->persistence->corporateDocumentsBySite($dealerApplication->site_id)[$dealerApplication->site_id] ?? [])
            : [];
        $companyDocs = $companyId !== '' ? [$companyId => $siteCompanyDocs] : [];
        $applicationDocsComplete = $this->persistence->isApplicationDocumentsComplete($documentsState);
        $corporateDocsComplete = $this->persistence->isCorporateDocumentsComplete($documentsState, $siteCompanyDocs);
        $documentsComplete = $applicationDocsComplete && $corporateDocsComplete;
        $leaseComplete = $this->isLeaseDetailsComplete($leaseState);
        $projectPlanComplete = $this->isProjectPlanComplete($projectPlanState);

        $completedCount = ($dealerInfoComplete ? 1 : 0)
            + ($documentsComplete ? 1 : 0)
            + ($leaseComplete ? 1 : 0)
            + ($projectPlanComplete ? 1 : 0);
        $completedLifecycleSections = $this->completedLifecycleSections($dealerInfoComplete, $applicationDocsComplete, $corporateDocsComplete, $leaseComplete, $projectPlanComplete);
        $lifecycleCompletedCount = count($completedLifecycleSections);
        $completionPercent = DealerApplication::completionPercent($completedCount, count($steps), $dealerApplication?->status === 'completed');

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
            'isNewEntry' => $dealerApplication === null && $draft === [],
            'dealerReference' => $dealerApplication?->reference_code,
            'dealerApplicationId' => $dealerApplication?->id,
            'initialFiles' => $dealerApplication
                ? $this->persistence->initialFilesMap($dealerApplication)
                : [],
            'steps' => $steps,
            'upcomingSteps' => array_filter(self::workflowSteps(), fn (array $step) => ! $step['implemented']),
            'companies' => $companies,
            'distributors' => self::distributorOptions(),
            'companyDocumentsByCompany' => $companyDocs,
            'facilityClassificationOptions' => self::facilityClassificationOptions(),
            'hasLegacy4sClassification' => $hasLegacy4sClassification,
            'facilityTypeOptions' => self::facilityTypeOptions(),
            'regionOptions' => self::regionOptions(),
            'projectTypeOptions' => self::projectTypeOptions(),
            'ocularInspectionCompleted' => self::isOcularInspectionCompleted($projectPlanState['ocular_inspection_status']),
            'architecturalApprovalOptions' => self::architecturalApprovalOptions(),
            'engineeringDisciplines' => self::engineeringDisciplines(),
            'formState' => [
                'dealer_name' => $dealerName,
                'company_id' => $companyId,
                'company_name' => $companyName,
                'proposed_location' => $proposedLocation,
                'facility_classification' => $facilityClassification,
                'facility_type' => $facilityType,
                'remarks' => $remarks,
                'documents' => $documentsState,
                'lease' => Arr::except($leaseState, ['site_plan_file']),
                'project_plan' => $projectPlanState,
                'status' => $dealerApplication?->status ?? 'incomplete',
                'saved_at' => $draft['saved_at'] ?? null,
            ],
            'lifecycleCompletedCount' => $lifecycleCompletedCount,
            'savedCompleteSections' => $dealerApplication ? $completedLifecycleSections : [],
            'lifecyclePercent' => DealerApplication::completionPercent($lifecycleCompletedCount, count($steps) + 1, $dealerApplication?->status === 'completed'),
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

        if (! in_array($action, ['draft', 'continue', 'progress'], true)) {
            $action = 'continue';
        }

        if (! in_array($section, ['dealer-information', 'documents', 'lease-details', 'project-plan-billing'], true)) {
            $section = 'dealer-information';
        }

        $allowedClassifications = array_keys(self::facilityClassificationOptions());
        if ($dealerApplication?->site?->facility_classification === '4S') {
            $allowedClassifications[] = Site::LEGACY_4S_CLASSIFICATION_LABEL;
        }
        $classificationRule = Rule::in($allowedClassifications);
        $facilityTypeRule = Rule::in(array_keys(self::facilityTypeOptions()));
        $regionRule = Rule::in(array_keys(self::regionOptions()));
        $projectTypeRule = Rule::in(array_keys(self::projectTypeOptions()));
        $projectStatusRule = Rule::in(array_keys(self::projectStatusOptions()));
        $ocularInspectionRule = Rule::in(['pending', ...self::COMPLETED_OCULAR_INSPECTION_STATUSES]);
        $architecturalApprovalRule = Rule::in(array_keys(self::architecturalApprovalOptions()));

        $requireIdentity = ($dealerApplication === null && $action !== 'progress') || ($action === 'continue' && $section === 'dealer-information');
        $requireDealerInfo = $action === 'continue' && $section === 'dealer-information';
        $requireLeaseDetails = $action === 'continue' && $section === 'lease-details';
        $requireProjectPlan = $action === 'continue' && $section === 'project-plan-billing';
        $uploadMimes = 'pdf,png,jpg,jpeg,doc,docx,xls,xlsx,dwg,dxf';

        $rules = [
            'company_id' => ['nullable', 'string', 'max:64'],
            'company_name' => [$requireIdentity ? 'required' : 'nullable', 'string', 'max:200'],
            'dealer_name' => [$requireIdentity ? 'required' : 'nullable', 'string', 'max:160'],
            'proposed_location' => [$requireDealerInfo ? 'required' : 'nullable', 'string', 'max:500'],
            'facility_classification' => [$requireDealerInfo ? 'required' : 'nullable', 'string', $classificationRule],
            'facility_type' => [$requireDealerInfo ? 'required' : 'nullable', 'string', $facilityTypeRule],
            'remarks' => [$requireDealerInfo ? 'required' : 'nullable', 'string', 'max:2000'],
            'documents' => ['nullable', 'array'],
            'documents.secretary_certificate' => ['sometimes', 'array'],
            'documents.secretary_certificate.notarization_status' => ['sometimes', 'required', Rule::in(['pending_notarization', 'notarized'])],
            'documents.secretary_certificate.notarized_file' => ['nullable', 'string', 'max:255'],
            'lease' => ['nullable', 'array'],
            'lease.renewal_intent' => ['nullable', Rule::in(['renew', 'extend', 'end'])],
            'lease.renewal_duration_months' => ['nullable', 'integer'],
            'project_plan' => ['nullable', 'array'],
            'status_changed_at' => ['sometimes', 'array:'.implode(',', array_keys(self::STATUS_DATES))],
            'status_changed_at.*' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z'],
            'files' => ['nullable', 'array'],
            'files.sc_notarized_file_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.pp_certificate_of_completion_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.pp_contractor_comparison_*' => ['nullable', 'file', 'max:10240', 'mimes:pdf,xls,xlsx,doc,docx'],
            'files.*' => Rule::forEach(fn ($file, string $attribute) => preg_match('/^files\.pp_soa_(?:statement|voucher)_/', $attribute)
                ? ['file', 'max:10240', 'mimes:pdf,png,jpg,jpeg']
                : ['nullable', 'file', 'max:10240', 'mimes:'.$uploadMimes.($attribute === 'files.bp_final_file_input' ? ',ppt,pptx' : '')]),
        ];
        foreach (array_keys(self::engineeringDisciplines()) as $key) {
            $rules["files.pp_discipline_{$key}_file"] = ['nullable', 'file', 'max:10240', 'mimes:pdf,dwg,dxf,png,jpg,jpeg'];
        }

        $messages = [
            'project_plan.soas.*.paid.lte' => 'Gateway Paid cannot exceed the SOA Amount.',
            'project_plan.contractors.*.total_contract_cost.regex' => 'Enter a non-negative Total Project Cost with up to 12 whole digits and two decimal places.',
            'project_plan.contractors.*.total_contract_cost.numeric' => 'Enter a numeric Total Project Cost.',
            'documents.business_plan.status.required' => 'Choose a Business Plan status before saving Documents.',
            'company_name.required' => 'Please select a registered company or register a new one.',
            'dealer_name.required' => 'Proposed Dealer Name is required before continuing.',
            'proposed_location.required' => 'Location is required before continuing.',
            'facility_classification.required' => 'Please select a Facility Classification.',
            'facility_type.required' => 'Please select a Facility Type.',
            'lease.renewal_duration_months.required' => 'Enter the proposed duration in months.',
            'lease.renewal_duration_months.integer' => 'Enter a whole number of months.',
            'lease.renewal_duration_months.between' => 'Enter a positive duration in months.',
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
            'lease.escalation_start_date.date_format' => 'Enter a valid Escalation Start Date.',
            'lease.escalation_start_date.after_or_equal' => 'Escalation Start Date cannot precede the Lease Start Date.',
            'lease.escalation_start_date.before_or_equal' => 'Escalation Start Date cannot be after the Lease End Date.',
            'project_plan.project_type.required' => 'Please select a Project Type (Ground-Up Construction or Renovation).',
            'project_plan.project_type.in' => 'Please select a valid Project Type.',
            'project_plan.project_status.in' => 'Please select a valid Project Status.',
            'project_plan.start_date.date_format' => 'Enter a valid Project Start Date.',
            'project_plan.target_completion_date.date_format' => 'Enter a valid target completion date.',
            'project_plan.revised_target_date.date_format' => 'Enter a valid Revised Target Date.',
            'project_plan.actual_end_date.after_or_equal' => 'Project End Date must be on or after Project Start Date.',
            'project_plan.actual_end_date.date_format' => 'Enter a valid Project End Date.',
            'project_plan.turnover_date.date_format' => 'Enter a valid Project Turnover Date.',
            'project_plan.building_permit_date.date_format' => 'Enter a valid Building Permit Date.',
            'project_plan.occupancy_permit_date.date_format' => 'Enter a valid Occupancy Permit Date.',
        ];

        $validated = $request->validate($rules, $messages);
        validator($validated, [
            'project_plan.contractors.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'project_plan.contractors.*.bid_comparison_file' => ['nullable', 'string', 'max:255'],
            'project_plan.contractors.*.total_contract_cost' => ['nullable', 'numeric', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'project_plan.soas' => ['sometimes', 'array', 'list'],
            'project_plan.soas.*' => ['array:date,amount,paid,voucher,statement,source_index'],
            'project_plan.soas.*.source_index' => ['nullable', 'integer', 'min:0'],
            'project_plan.soas.*.date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.soas.*.amount' => ['nullable', 'numeric', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'project_plan.soas.*.paid' => ['nullable', 'numeric', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/', 'lte:project_plan.soas.*.amount'],
            'project_plan.soas.*.voucher' => ['nullable', 'string', 'max:255'],
            'project_plan.soas.*.statement' => ['nullable', 'string', 'max:255'],
        ], $messages)->validate();

        $existingDraft = $dealerApplication
            ? $this->persistence->toFormState($dealerApplication)
            : [];

        $companyId = trim((string) ($validated['company_id'] ?? $existingDraft['company_id'] ?? ''));
        $company = $this->persistence->resolveCompany($companyId, $dealerApplication?->site?->company_id);
        if (! $company && ($companyId !== '' || $action !== 'progress')) {
            return response()->json([
                'message' => 'Please select a registered company or register a new one.',
                'errors' => [
                    'company_name' => ['Please select a registered company or register a new one.'],
                ],
            ], 422);
        }
        $companyName = $company?->legal_name ?? '';
        $dealerName = trim((string) ($validated['dealer_name'] ?? $existingDraft['dealer_name'] ?? ''));
        if ($dealerName !== '') {
            $duplicateExists = Site::query()
                ->whereRaw('LOWER(TRIM(operating_name)) = ?', [Str::lower($dealerName)])
                ->when($dealerApplication?->site_id, fn ($query, $siteId) => $query->where('id', '!=', $siteId))
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'dealer_name' => 'A dealer with this name already exists. Please enter a different dealer name.',
                ]);
            }
        }
        $identityErrors = [];
        if (! $company) {
            $identityErrors['company_name'] = 'Select a company in Dealer Information to start the other sections.';
        }
        if ($dealerName === '') {
            $identityErrors['dealer_name'] = 'Enter the dealer name in Dealer Information to start the other sections.';
        }
        $hasDealerIdentity = $identityErrors === [];
        $uploadedFiles = $validated['files'] ?? [];
        if (! $hasDealerIdentity && ($section !== 'dealer-information' || $uploadedFiles !== [])) {
            throw ValidationException::withMessages($identityErrors);
        }

        $proposedLocation = trim((string) ($validated['proposed_location'] ?? $existingDraft['proposed_location'] ?? ''));
        $facilityClassification = trim((string) ($validated['facility_classification'] ?? $existingDraft['facility_classification'] ?? ''));
        $facilityType = trim((string) ($validated['facility_type'] ?? $existingDraft['facility_type'] ?? ''));
        $remarks = array_key_exists('remarks', $validated)
            ? trim((string) $validated['remarks'])
            : (string) ($existingDraft['remarks'] ?? '');

        $previousDocuments = array_replace_recursive(
            self::defaultDocumentsState(),
            $this->normalizeDocumentStatuses(is_array($existingDraft['documents'] ?? null) ? $existingDraft['documents'] : [])
        );
        // Dealer Information can be saved as a partial draft before any other section can change.
        $documentsState = $hasDealerIdentity
            ? array_replace_recursive($previousDocuments, $this->normalizeDocumentStatuses($request->input('documents') ?? []))
            : $previousDocuments;
        $businessPlanUpload = $uploadedFiles['bp_final_file_input'] ?? null;
        if ($businessPlanUpload) {
            $documentsState['business_plan']['final_plan_file'] = $businessPlanUpload->getClientOriginalName();
            $documentsState['business_plan']['status'] = 'approved';
        }
        $awardFile = $request->file('files.noa_award_file_input')?->getClientOriginalName()
            ?? $documentsState['notice_of_award']['award_file'];
        $documentsState['notice_of_award']['award_file'] = $awardFile;
        $documentsState['notice_of_award']['status'] = filled($awardFile) ? 'signed_and_notarized' : 'pending';
        $certificateUpload = $request->file('files.sc_notarized_file_input');
        $previousCertificateName = $previousDocuments['secretary_certificate']['notarized_file'];
        $documentsState['secretary_certificate']['notarized_file'] = $certificateUpload?->getClientOriginalName()
            ?? (string) $documentsState['secretary_certificate']['notarized_file'];
        if ($certificateUpload && ! isset($validated['documents']['secretary_certificate']['notarization_status'])) {
            $documentsState['secretary_certificate']['notarization_status'] = 'notarized';
        }

        // The package belongs to the selected legal company. File selections already
        // recorded for a different applicant cannot carry over to this application.
        if ($dealerApplication && (string) $dealerApplication->site->company_id !== (string) $company?->id) {
            $documentsState['other_documents'] = self::defaultDocumentsState()['other_documents'];
        } else {
            foreach (['selected_fs_id', 'selected_vat_id', 'selected_sec_id', 'selected_gis_id'] as $key) {
                $documentsState['other_documents'][$key] = $previousDocuments['other_documents'][$key] ?? '';
            }
        }

        $previousLease = array_replace(
            self::defaultLeaseState(),
            is_array($existingDraft['lease'] ?? null) ? $existingDraft['lease'] : []
        );
        $incomingLease = $hasDealerIdentity ? ($request->input('lease') ?? []) : [];
        $leaseState = [];
        foreach (self::defaultLeaseState() as $key => $default) {
            $rawValue = array_key_exists($key, $incomingLease) ? $incomingLease[$key] : ($previousLease[$key] ?? $default);
            $leaseState[$key] = trim((string) ($rawValue ?? ''));
        }

        if ($previousLease['end_date'] !== $leaseState['end_date'] && ! array_key_exists('renewal_intent', $incomingLease)) {
            $leaseState['renewal_intent'] = '';
        }
        if (! in_array($leaseState['renewal_intent'], ['renew', 'extend'], true)) {
            $leaseState['renewal_duration_months'] = '';
        }

        $projectPlanState = $this->normalizeProjectPlanState(
            $existingDraft['project_plan'] ?? [],
            $hasDealerIdentity ? ($validated['project_plan'] ?? []) : [],
            $uploadedFiles,
        );
        // The shared comparison sheet is legacy evidence, separate from contractor uploads.
        $projectPlanState['bid_comparison_file'] = $existingDraft['project_plan']['bid_comparison_file'] ?? '';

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
            'documents.notice_of_award.status' => ['required', Rule::in(['pending', 'signed_and_notarized'])],
            'documents.notice_of_award.award_file' => ['nullable', 'string', 'max:255'],
            'documents.other_documents.dispatched' => ['required', Rule::in(['yes', 'not_yet'])],
            'documents.dealer_agreement.status' => ['required', Rule::in(['pending', 'executed'])],
            'lease.lease_contract_file' => ['nullable', 'string', 'max:255'],
            'lease.tax_declaration_file' => ['nullable', 'string', 'max:255'],
            'lease.rpt_file' => ['nullable', 'string', 'max:255'],
            'lease.site_plan_file' => ['nullable', 'string', 'max:255'],
            'lease.site_address' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', 'max:500'],
            'lease.lot_area' => [$requireLeaseDetails ? 'required' : 'nullable', 'numeric', 'gt:0'],
            'lease.city' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', 'max:120'],
            'lease.region' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', $regionRule],
            'lease.renewal_intent' => ['nullable', Rule::in(['renew', 'extend', 'end'])],
            'lease.renewal_duration_months' => [Rule::requiredIf(array_key_exists('renewal_intent', $incomingLease) && in_array($leaseState['renewal_intent'], ['renew', 'extend'], true)), 'nullable', 'integer', 'between:1,2147483647'],
            'lease.start_date' => [$requireLeaseDetails ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'lease.end_date' => array_values(array_filter([
                $requireLeaseDetails ? 'required' : 'nullable',
                'date_format:Y-m-d',
                ($requireLeaseDetails || ($leaseState['start_date'] !== '' && $leaseState['end_date'] !== '')) ? 'after:lease.start_date' : null,
            ])),
            'lease.monthly_rent' => [$requireLeaseDetails ? 'required' : 'nullable', 'numeric', 'gt:0'],
            'lease.annual_escalation' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lease.escalation_start_date' => array_values(array_filter([
                'nullable',
                'date_format:Y-m-d',
                ($leaseState['escalation_start_date'] !== '' && $leaseState['start_date'] !== '') ? 'after_or_equal:lease.start_date' : null,
                ($leaseState['escalation_start_date'] !== '' && $leaseState['end_date'] !== '') ? 'before_or_equal:lease.end_date' : null,
            ])),
            'project_plan.project_type' => [$requireProjectPlan ? 'required' : 'nullable', 'string', $projectTypeRule],
            'project_plan.project_status' => ['nullable', 'string', $projectStatusRule],
            'project_plan.start_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.target_completion_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.revised_target_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.target_revision_reason' => ['nullable', 'string', 'max:500'],
            'project_plan.actual_end_date' => array_filter(['nullable', 'date_format:Y-m-d',
                $projectPlanState['start_date'] !== '' ? 'after_or_equal:project_plan.start_date' : null,
            ]),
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
            'project_plan.gateway_acceptance_status' => ['required', Rule::in(['pending', 'accepted'])],
            'project_plan.certificate_of_completion_file' => ['nullable', 'string', 'max:255'],
        ], $messages);

        if (filled($incomingLease['renewal_intent'] ?? null)) {
            $sectionValidator->after(function ($validator) use ($leaseState): void {
                if ($validator->errors()->has('lease.end_date')) {
                    return;
                }
                $expiry = $leaseState['end_date'];
                $today = CarbonImmutable::today(config('compliance.sla.timezone'));
                if ($expiry === '' || $today->lt(CarbonImmutable::parse($expiry, $today->timezone)->subMonthsNoOverflow(12))) {
                    $validator->errors()->add('lease.renewal_intent', 'Record a decision from 12 months before the lease end date.');
                }
            });
        }

        $sectionValidator->after(function ($v) use ($documentsState, $previousDocuments, $certificateUpload, $previousCertificateName, $requireProjectPlan, $projectPlanState, $uploadedFiles): void {
            $soas = $projectPlanState['soas'];
            foreach (array_keys($uploadedFiles) as $inputId) {
                if (preg_match('/^pp_soa_(?:statement|voucher)_(.*)$/D', $inputId, $match) && ! isset($soas[$match[1]])) {
                    $v->errors()->add('files.'.$inputId, 'Add the SOA row before attaching a file.');
                }
            }
            foreach ($soas as $index => $row) {
                if (self::soaNeedsVoucher($row)) {
                    $v->errors()->add("project_plan.soas.{$index}.voucher", 'Upload a check voucher or proof of payment for SOA '.($index + 1).'.');
                }
            }

            $awardFile = $documentsState['notice_of_award']['award_file'];
            $attachingAward = isset($uploadedFiles['noa_award_file_input'])
                || (filled($awardFile) && $awardFile !== $previousDocuments['notice_of_award']['award_file']);
            $hasBusinessPlan = isset($uploadedFiles['bp_final_file_input'])
                || filled($documentsState['business_plan']['final_plan_file'] ?? '');
            if ($attachingAward && ! $hasBusinessPlan) {
                $v->errors()->add('documents.notice_of_award.award_file', 'Upload the final Business Plan before attaching the Notice of Award.');
            }

            $secCert = $documentsState['secretary_certificate'];
            $hasCertificateName = filled($secCert['notarized_file']);
            if (($hasCertificateName && $secCert['notarized_file'] !== $previousCertificateName && ! $certificateUpload)
                || ($secCert['notarization_status'] === 'notarized' && ! $hasCertificateName)) {
                $v->errors()->add('documents.secretary_certificate.notarized_file', 'Attach a PDF, PNG, or JPEG of the Secretary Certificate.');
            }

            if (isset($uploadedFiles['pp_certificate_of_completion_input']) && $projectPlanState['gateway_acceptance_status'] !== 'accepted') {
                $v->errors()->add('files.pp_certificate_of_completion_input', 'Select Yes for Gateway acceptance before uploading the Certificate of Completion.');
            }

            if (! $requireProjectPlan) {
                return;
            }

            if ($projectPlanState['revised_target_date'] !== '' && $projectPlanState['target_revision_reason'] === '') {
                $v->errors()->add('project_plan.target_revision_reason', 'Provide a reason whenever revising the target turnover date.');
            }

            $contractors = $projectPlanState['contractors'];
            $namedContractors = array_values(array_filter($contractors, fn (array $row) => $row['name'] !== ''));
            $awardedContractors = array_filter($contractors, fn (array $row) => $row['awarded'] === 'yes');

            if (count($awardedContractors) > 1) {
                $v->errors()->add('project_plan.contractors', 'Provisionally, each project may have at most one awarded contractor.');
            }

            if (count($awardedContractors) === 1) {
                $winnerIndex = array_key_first($awardedContractors);
                $winner = $awardedContractors[$winnerIndex];
                if ($winner['name'] === '') {
                    $v->errors()->add('project_plan.contractors', 'Enter the awarded contractor’s name.');
                }
                if ($winner['proposal_file'] === '') {
                    $v->errors()->add('project_plan.contractors', 'The awarded contractor must have a bid proposal on file.');
                }
                if (blank($winner['total_contract_cost'] ?? null)) {
                    $v->errors()->add("project_plan.contractors.{$winnerIndex}.total_contract_cost", 'Enter the Total Project Cost.');
                }
                if (! $this->hasBidComparison($namedContractors, $projectPlanState)) {
                    $v->errors()->add('project_plan.contractors', 'Upload a bid comparison file for each participating contractor.');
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
            }

            if ($projectPlanState['turnover_date'] !== '' || $projectPlanState['project_status'] === 'turned_over') {
                if ($projectPlanState['actual_end_date'] === '') {
                    $v->errors()->add('project_plan.actual_end_date', 'Record the Project End Date before recording turnover.');
                } elseif ($projectPlanState['turnover_date'] !== '' && $projectPlanState['turnover_date'] < $projectPlanState['actual_end_date']) {
                    $v->errors()->add('project_plan.turnover_date', 'Project Turnover Date cannot precede the Project End Date.');
                }
                if (! $projectPlanState['punch_list_resolved']) {
                    $v->errors()->add('project_plan.punch_list_resolved', 'All punch-list items must be resolved before recording turnover.');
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
            if ($status === $fields['empty'] || ($group === 'secretary_certificate' && blank($documentsState[$group]['notarized_file']))) {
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
            && $facilityType !== ''
            && trim($remarks) !== '';
        $siteId = $dealerApplication?->site_id;
        $companyDocs = $siteId ? ($this->persistence->corporateDocumentsBySite($siteId)[$siteId] ?? []) : [];
        $documentsComplete = $this->persistence->isDocumentsSectionComplete($documentsState, $companyDocs);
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
        $savedAt = now(config('compliance.sla.timezone', 'Asia/Manila'))->format('g:i A');

        $requirementsComplete = $completedCount === $totalSteps;
        $currentStage = match (true) {
            $dealerInfoComplete && $documentsComplete && $leaseComplete => 'project-plan-billing',
            $dealerInfoComplete && $documentsComplete => 'lease-details',
            $dealerInfoComplete => 'documents',
            default => 'dealer-information',
        };

        $savedApplication = $this->persistence->save(
            $dealerApplication,
            $company,
            [
                'dealer_name' => $dealerName,
                'proposed_location' => $proposedLocation,
                'facility_classification' => $facilityClassification,
                'facility_type' => $facilityType,
                'remarks' => $remarks,
                'requirements_complete' => $requirementsComplete,
                'current_stage' => $currentStage,
                'documents' => $documentsState,
                'lease' => $leaseState,
                'lease_decision_submitted' => array_key_exists('renewal_intent', $incomingLease),
                'project_plan' => $projectPlanState,
            ],
            $uploadedFiles,
            $request->user()
        );

        if ($dealerApplication === null) {
            $request->session()->forget(self::SESSION_DRAFT_KEY);
        }

        $isNewApplication = $dealerApplication === null;
        $subjectName = $savedApplication->site?->operating_name ?: ($dealerName !== '' ? $dealerName : $savedApplication->reference_code);
        app(AuditLogger::class)->record(
            action: $isNewApplication ? 'dealer_application_created' : 'dealer_application_updated',
            module: AuditLog::MODULE_DEALER_DEVELOPMENT,
            description: $isNewApplication
                ? "Created dealer application {$savedApplication->reference_code} for {$subjectName}."
                : "Updated dealer application {$savedApplication->reference_code} ({$section}) for {$subjectName}.",
            subject: $savedApplication,
            newValues: [
                'reference_code' => $savedApplication->reference_code,
                'dealer_name' => $subjectName,
                'section' => $section,
                'submit_action' => $action,
                'status' => $savedApplication->status,
            ],
            request: $request,
        );

        $nextSection = match (true) {
            $action === 'continue' && $section === 'dealer-information' => 'documents',
            $action === 'continue' && $section === 'documents' => 'lease-details',
            $action === 'continue' && $section === 'lease-details' => 'project-plan-billing',
            default => null,
        };

        $feedbackMessage = match (true) {
            $action === 'draft' => 'Dealer Development draft saved. You can continue completing the remaining details anytime.',
            $section === 'documents' => 'Documents saved.',
            $section === 'lease-details' => 'Lease Details saved.',
            $section === 'project-plan-billing' => 'Project Plan saved.',
            default => 'Dealer Information saved.',
        };

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'dealer_application_id' => $savedApplication->id,
                'reference_code' => $savedApplication->reference_code,
                'update_url' => route('dnd.dealer-development.update', $savedApplication),
                'edit_url' => route('dnd.dealer-development.edit', $savedApplication),
                'completion_url' => route('dnd.dealer-development.complete', $savedApplication),
                'ready_to_complete' => $requirementsComplete && $savedApplication->status !== 'completed',
                'files' => $this->persistence->initialFilesMap($savedApplication),
                'contractor_ids' => $savedApplication->site->projectPlan->contractors->modelKeys(),
                'company_id' => $company?->id,
                'company_documents' => $companyDocs,
                'action' => $action,
                'section' => $section,
                'message' => $feedbackMessage,
                'saved_at' => $savedAt,
                'document_dates' => $documentDates,
                'status' => $savedApplication->status,
                'saved_complete_sections' => $this->completedLifecycleSections(
                    $dealerInfoComplete,
                    $this->persistence->isApplicationDocumentsComplete($documentsState),
                    $this->persistence->isCorporateDocumentsComplete($documentsState, $companyDocs),
                    $leaseComplete,
                    $projectPlanComplete
                ),
                'dealer_information_completed' => $dealerInfoComplete,
                'documents_completed' => $documentsComplete,
                'lease_details_completed' => $leaseComplete,
                'project_plan_completed' => $projectPlanComplete,
                'completed_count' => $completedCount,
                'completion_percent' => DealerApplication::completionPercent($completedCount, $totalSteps, $savedApplication->status === 'completed'),
                'next_section' => $nextSection,
            ]);
        }

        return redirect()
            ->route('dnd.dealer-development.edit', $savedApplication)
            ->with('dealer_development_status', $feedbackMessage);
    }

    public function downloadFile(Request $request, SiteFile $siteFile): StreamedResponse
    {
        if (! filled($siteFile->file_path) || ! Storage::disk('local')->exists($siteFile->file_path)) {
            abort(404);
        }

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($siteFile->file_path, $siteFile->original_file_name);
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

        app(AuditLogger::class)->record(
            action: 'company_created',
            module: AuditLog::MODULE_DEALER_DEVELOPMENT,
            description: "Registered legal company {$created->legal_name}.",
            subject: $created,
            newValues: $created->only(['legal_name', 'legal_address', 'is_active']),
            request: $request,
        );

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
