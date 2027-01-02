<?php

namespace App\Http\Controllers\Dnd;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\FacilityOption;
use App\Models\LocationPreset;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\SiteProjectPlan;
use App\Services\AuditLogger;
use App\Services\Dnd\DealerDevelopmentDeletion;
use App\Services\Dnd\DealerDevelopmentPersistence;
use App\Services\Dnd\DealerDevelopmentReport;
use App\Services\Dnd\LeaseDashboardSummary;
use App\Services\Dnd\LeaseDirectory;
use App\Services\Dnd\LeaseReminders;
use App\Services\Dnd\LinkedLeases;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Support\DndDashboard;
use App\Support\PhilippineLocationPresets;
use App\Support\TableSort;
use App\Support\WorkflowPagination;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
        private readonly LinkedLeases $linkedLeases,
    ) {}

    private const STATUS_DATES = [
        'business_plan' => ['status' => 'status', 'date' => 'date', 'empty' => ''],
        'notice_of_award' => ['status' => 'status', 'date' => 'date', 'empty' => 'pending'],
        'secretary_certificate' => ['status' => 'notarization_status', 'date' => 'date', 'empty' => ''],
        'other_documents' => ['status' => 'dispatched', 'date' => 'dispatched_date', 'empty' => 'not_yet'],
        'dealer_agreement' => ['status' => 'status', 'date' => 'date', 'empty' => 'pending'],
    ];

    private const SESSION_DRAFT_KEY = 'dnd_dealer_development_draft';

    private const DRAFT_SECTION_FIELDS = [
        'dealer-information' => [
            'company_id', 'company_name', 'dealer_name',
            'facility_classification', 'property_tenure', 'confirm_tenure_reset',
            'facility_type', 'facility_hub', 'remarks',
        ],
        'documents' => ['documents', 'status_changed_at', 'corporate_dispatch_document_ids'],
        'lease-details' => ['lease'],
        'project-plan-billing' => ['project_plan'],
    ];

    private const COMPLETED_OCULAR_INSPECTION_STATUSES = ['completed', 'completed_gateway', 'completed_architect'];

    private const APPROVED_ARCHITECTURAL_DESIGN_STATUSES = ['approved', 'approved_gateway', 'approved_distributor', 'approved_both'];

    private const PROJECT_PERMITS = [
        'building' => 'Building Permit',
        'occupancy' => 'Occupancy Permit',
    ];

    private const LEGACY_FACILITY_TYPE_LABELS = [
        'Main Dealership' => 'Main Branch',
        'Satellite Dealership' => 'Satellite Branch',
        'Stockyard' => 'Stock Yard',
    ];

    private const FACILITY_HUB_OPTIONS = [
        'Standalone',
        'Bacoor hub',
        'Otis hub',
        'Carmona hub',
        'Talisay Cebu hub',
    ];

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
                'label' => 'Lease Documents',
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
            'pretermination_date' => '',
            'pretermination_file' => '',
            'renewal_intent' => '',
            'renewal_duration_months' => '',
            'renewal_end_date' => '',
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
            'approved' => 'Approved',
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
            'retention_percentage' => '',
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
    public static function facilityClassificationOptions(bool $includeCustom = true, ?array $customChoices = null): array
    {
        return [
            '3S (Sales, Service, Spare Parts)' => '3S',
            '2S (Service & Spare Parts)' => '2S',
            '1S (Sales Showroom Only)' => '1S',
            'Mall Inline' => 'Mall Inline',
            'Car Display only' => 'Car Display only',
            'Service only' => 'Service only',
            'Stock Yard' => 'Stock Yard',
        ] + ($includeCustom ? ($customChoices ?? FacilityOption::choices(FacilityOption::CLASSIFICATION)) : []);
    }

    /**
     * @return array<string, string>
     */
    public static function facilityTypeOptions(bool $includeCustom = true, ?array $customChoices = null): array
    {
        return [
            'Main Branch' => 'Main Branch',
            'Satellite Branch' => 'Satellite Branch',
            'Stock Yard' => 'Stock Yard',
        ] + ($includeCustom ? ($customChoices ?? FacilityOption::choices(FacilityOption::TYPE)) : []);
    }

    public static function facilityHubOptions(bool $includeCustom = true, ?array $customChoices = null): array
    {
        return [...self::FACILITY_HUB_OPTIONS, ...($includeCustom ? array_values($customChoices ?? FacilityOption::choices(FacilityOption::HUB)) : [])];
    }

    private static function availableSteps(): array
    {
        return array_values(array_filter(self::workflowSteps(), fn (array $step) => $step['implemented']));
    }

    private function sessionEntries(Request $request): array
    {
        $entries = [];
        $draft = $request->session()->get(self::SESSION_DRAFT_KEY);

        if (is_array($draft) && (
            filled($draft['saved_at'] ?? null)
            || filled($draft['lease']['end_date'] ?? null)
            || filled($draft['dealer_name'] ?? null)
            || filled($draft['company_name'] ?? null)
            || filled($draft['facility_hub'] ?? null)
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
            $stageId = $this->stageForCompletedSections($completedList);
            $stageLabel = match ($stageId) {
                'project-plan-billing' => 'Project Plan & Billing',
                'lease-details' => ($draft['property_tenure'] ?? Site::TENURE_LEASED) === Site::TENURE_OWNED ? 'Site Details' : 'Lease Documents',
                'documents' => 'Documents',
                default => 'Dealer Information',
            };

            array_unshift($entries, [
                'id' => 'dd-session-draft',
                'completed_section_ids' => $completedList,
                'has_company_documents' => array_any($companyDocuments, static fn (array $document) => $document['available']),
                'company_document_needs' => [],
                'company_documents' => [],
                'business_permit_document_needs' => [],
                'business_permit_documents' => [],
                'reference' => 'Unsaved draft',
                'state' => $draft,
                'updated_iso' => $draft['saved_at_iso'] ?? null,
                'dealer_name' => filled($draft['dealer_name'] ?? null) ? $draft['dealer_name'] : 'Untitled Dealer Entry',
                'company_name' => $company?->legal_name ?? 'Company not yet selected',
                'company_address' => (string) ($draft['lease']['site_address'] ?? ''),
                'stage_id' => $stageId,
                'stage_label' => $stageLabel,
                'status' => 'incomplete',
                'dealer_status' => Site::DEALER_STATUS_ACTIVE,
                'updated_at' => 'Today · '.($draft['saved_at'] ?? 'Just now'),
                'updated_by' => $request->user()?->name ?? 'DND Officer',
                'is_session_draft' => true,
                'edit_url' => route('dnd.dealer-development.create'),
            ]);
        }

        return $entries;
    }

    /**
     * Normalized list of persisted DND dealer applications synced from the database.
     *
     * @param  (callable(DealerApplication): string)|null  $urlResolver
     * @return array<int, array<string, mixed>>
     */
    public function persistedEntries(?callable $urlResolver = null, ?CarbonImmutable $businessPermitDate = null, ?Builder $query = null): array
    {
        $relations = ['site.company', 'site.lease', 'site.projectPlan.contractors', 'site.files', 'updater:id,name', 'creator:id,name'];
        $hasLeaseFiles = Site::hasLeaseFilesColumn();
        if ($hasLeaseFiles) {
            $relations[] = 'site.lease.files';
        }
        if (config('compliance.features.permits_licenses', true)) {
            $relations = [...$relations, 'site.currentCorporateDocuments', 'site.company.currentCompanyWideCorporateDocuments'];
        }
        if ($businessPermitDate !== null) {
            $relations += [
                'site.currentPermits' => fn ($permits) => $permits->whereIn('permit_type', SitePermit::DND_HANDOFF_TYPES),
                'site.prerequisiteDecisions' => fn ($decisions) => $decisions->whereIn('prerequisite_key', SitePermit::DND_HANDOFF_TYPES),
            ];
        }
        $dbApplications = ($query ?? DealerApplication::query())
            ->with($relations)
            ->latest('updated_at')
            ->latest('id')
            ->get();

        if ($dbApplications->isEmpty()) {
            return [];
        }

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $totalSteps = count(self::availableSteps());

        $permitsEnabled = config('compliance.features.permits_licenses', true);
        $disk = Storage::disk('local');
        $documentAvailability = [];
        $fileAvailability = [];
        $uploadedFiles = [];
        $fileExists = function (string $path) use ($disk, &$uploadedFiles): bool {
            return $uploadedFiles[$path] ??= $disk->fileExists($path);
        };

        return $dbApplications->map(function (DealerApplication $application) use ($timezone, $totalSteps, $urlResolver, $businessPermitDate, $hasLeaseFiles, $permitsEnabled, $fileExists, &$documentAvailability, &$fileAvailability): array {
            $site = $application->site;
            $files = $site->evidenceFiles($hasLeaseFiles)->keyBy('id');
            $site->lease?->setRelation('leaseContractFile', $files->get($site->lease->lease_contract_file_id));
            $site->lease?->setRelation('taxDeclarationFile', $files->get($site->lease->tax_declaration_file_id));
            $site->lease?->setRelation('rptFile', $files->get($site->lease->rpt_file_id));
            $application->setRelation('bpFile', $files->get($application->bp_file_id));
            $application->setRelation('noaFile', $files->get($application->noa_file_id));
            $state = $this->persistence->toFormState($application, forListing: true, filesById: $files, fileAvailability: $fileAvailability);
            $state['documents'] = $this->normalizeDocumentStatuses($state['documents']);
            $companyDocuments = [];
            if ($site->company && $permitsEnabled) {
                foreach ($site->company->currentApplicantDocuments($site)->only(array_keys(CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES)) as $type => $document) {
                    $documentAvailability[$document->id] ??= $document->hasStoredFile();
                    $companyDocuments[] = ['type' => $type, 'available' => $documentAvailability[$document->id]];
                }
            }
            $completedList = $this->completedSectionIds($state, $companyDocuments);
            $completedSections = count($completedList);
            $isCompleted = $application->status === 'completed';
            $needsCompanyDocuments = $permitsEnabled
                && $application->site->company?->is_active
                && $application->canRequestCompanyDocuments($fileExists);
            $missingCompanyDocuments = $needsCompanyDocuments ? $this->persistence->missingCompanyDocuments($companyDocuments) : [];
            $businessPermitDocuments = collect();
            if ($businessPermitDate !== null && $site->isDndProposal() && $application->hasConfirmedNoticeOfAward($fileExists)) {
                $site->projectPlan?->setRelation('buildingPermitFile', $files->get($site->projectPlan->building_permit_file_id));
                $site->projectPlan?->setRelation('occupancyPermitFile', $files->get($site->projectPlan->occupancy_permit_file_id));
                $businessPermitDocuments = collect($this->permitPrerequisites->evaluateLoadedDndHandoff($site, $businessPermitDate))
                    ->where('status', '!=', 'not_applicable');
            }
            $completionPercent = DealerApplication::completionPercent($completedSections, $totalSteps, $isCompleted);
            $stageId = $this->stageForCompletedSections($completedList);
            $stageLabel = match ($stageId) {
                'project-plan-billing' => 'Project Plan & Billing',
                'lease-details' => ($state['property_tenure'] ?? Site::TENURE_LEASED) === Site::TENURE_OWNED ? 'Site Details' : 'Lease Documents',
                'documents' => 'Documents',
                default => 'Dealer Information',
            };

            return [
                'id' => 'dd-app-'.$application->id,
                'state' => $state,
                'updated_iso' => $application->updated_at?->toIso8601String(),
                'dealer_application_id' => $application->id,
                'lease_id' => $site->lease?->id,
                'completed_section_ids' => $completedList,
                'has_company_documents' => array_any($companyDocuments, static fn (array $document) => $document['available']),
                'company_document_needs' => $missingCompanyDocuments,
                'company_documents' => $needsCompanyDocuments
                    ? collect(CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES)
                        ->map(fn (string $label, string $type) => [
                            'label' => $label,
                            'status' => array_key_exists($type, $missingCompanyDocuments) ? 'missing' : 'valid',
                            'passes_gate' => ! array_key_exists($type, $missingCompanyDocuments),
                        ])
                        ->all()
                    : [],
                'business_permit_document_needs' => $businessPermitDocuments->where('status', 'missing')->pluck('label', 'key')->all(),
                'business_permit_documents' => $businessPermitDocuments->map(fn (array $item) => Arr::only($item, ['key', 'label', 'status', 'passes_gate']))->all(),
                'reference' => $application->reference_code,
                'dealer_name' => $state['dealer_name'] ?: 'Untitled Dealer Entry',
                'company_name' => $state['company_name'] ?: 'Company not yet selected',
                'company_address' => (string) $state['lease']['site_address'],
                'stage_id' => $stageId,
                'stage_label' => $stageLabel,
                'completed_sections' => $completedSections,
                'total_sections' => $totalSteps,
                'completion_percent' => $completionPercent,
                'status' => $isCompleted ? 'completed' : 'incomplete',
                'dealer_status' => $site->dealer_operational_status ?? Site::DEALER_STATUS_ACTIVE,
                'updated_at' => $application->updated_at?->timezone($timezone)->format('F j, Y · g:i A') ?? 'Just now',
                'updated_by' => $application->updater?->name ?? $application->creator?->name ?? 'DND Officer',
                'is_session_draft' => false,
                'edit_url' => $urlResolver
                    ? $urlResolver($application)
                    : route($isCompleted ? 'dnd.dealer-development.completed' : 'dnd.dealer-development.edit', $application),
            ];
        })->all();
    }

    private function businessPermitDate(?CarbonImmutable $today = null): ?CarbonImmutable
    {
        return config('compliance.features.permits_licenses', true)
            ? ($today ?? CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila')))
            : null;
    }

    private function listingCandidates(string $search, string $region): Builder
    {
        $query = DealerApplication::query();
        if ($region === 'Region not recorded') {
            $query->where(fn (Builder $applications) => $applications
                ->whereDoesntHave('site.lease')
                ->orWhereHas('site.lease', fn (Builder $lease) => $lease->whereNull('region')->orWhere('region', '')));
        } elseif ($region !== '') {
            $query->whereHas('site.lease', fn (Builder $lease) => $lease->where('region', $region));
        }

        if ($search === '') {
            return $query;
        }
        $needle = Str::lower($search);
        $hasCurrentLeaseId = Site::hasCurrentLeaseColumn();
        $stages = ['Dealer Information', 'Documents', 'Lease Details', 'Lease Documents', 'Site Details', 'Project Plan & Billing'];
        $ids = (clone $query)->toBase()
            ->leftJoin('sites', 'sites.id', '=', 'dealer_applications.site_id')
            ->leftJoin('companies', 'companies.id', '=', 'sites.company_id')
            ->leftJoin('site_leases', 'site_leases.'.($hasCurrentLeaseId ? 'id' : 'site_id'), '=', $hasCurrentLeaseId ? 'sites.current_lease_id' : 'sites.id')
            ->select('dealer_applications.id', 'dealer_applications.reference_code',
                'sites.operating_name', 'companies.legal_name', 'site_leases.site_address')
            ->get()
            ->filter(function (object $row) use ($needle, $stages): bool {
                $dealer = $row->operating_name ?: 'Untitled Dealer Entry';
                $company = $row->legal_name ?: 'Company not yet selected';
                $identity = "{$row->reference_code} {$dealer}";
                $address = $row->site_address;
                if (str_contains(Str::lower("{$identity} Lease Contract"), $needle)) {
                    return true;
                }

                // Stage labels depend on evidence. Keep any plausible match for the full row filter.
                return array_any($stages, fn (string $stage) => str_contains(Str::lower("{$identity} {$company} {$address} {$stage}"), $needle));
            })->pluck('id');

        return $query->whereIntegerInRaw('dealer_applications.id', $ids);
    }

    private function listingRegions(array $sessionEntries): Collection
    {
        $hasCurrentLeaseId = Site::hasCurrentLeaseColumn();

        return DealerApplication::query()->join('sites', 'sites.id', '=', 'dealer_applications.site_id')
            ->leftJoin('site_leases', 'site_leases.'.($hasCurrentLeaseId ? 'id' : 'site_id'), '=', $hasCurrentLeaseId ? 'sites.current_lease_id' : 'sites.id')
            ->distinct()->pluck('site_leases.region')
            ->map(fn ($region) => $region ?: 'Region not recorded')
            ->merge(array_map(DndDashboard::dealerRegion(...), $sessionEntries))->unique()->sort()->values();
    }

    public function leases(Request $request, LeaseDirectory $directory): View
    {
        $search = trim((string) $request->query('search', ''));
        $dealer = trim((string) $request->query('dealer', ''));
        $status = trim((string) $request->query('status', ''));
        if (! in_array($status, $directory::FILTER_STATUSES, true)) {
            $status = '';
        }
        $progress = trim((string) $request->query('progress', ''));
        $term = trim((string) $request->query('term', ''));
        $all = $directory->summaries(in_array($progress, ['Completed', 'Pending'], true));
        $rows = $all->filter(function ($row) use ($search, $dealer, $status, $progress, $term) {
            $names = $row['sites']->map(fn ($site) => $site->operating_name.' '.($site->company?->legal_name ?? ''))->implode(' ');
            if ($search !== '' && ! str_contains(mb_strtolower($row['address'].' '.$names), mb_strtolower($search))) {
                return false;
            }
            if ($dealer !== '' && ! $row['sites']->contains(fn ($site) => (string) $site->id === $dealer)) {
                return false;
            }
            if ($status !== '' && $row['status'] !== $status) {
                return false;
            }
            if ($term === 'undated' && $row['term_band'] !== null) {
                return false;
            }
            if ($term !== '' && $term !== 'undated' && $row['term_band'] !== $term) {
                return false;
            }
            if ($progress === 'Completed' && count(array_filter($row['progress'], fn ($value) => $value === 'Completed')) !== 3) {
                return false;
            }
            if ($progress === 'Pending' && count(array_filter($row['progress'], fn ($value) => $value === 'Completed')) === 3) {
                return false;
            }

            return true;
        })->values();
        $dealers = $all->flatMap(fn ($row) => $row['sites'])->unique('id')->sortBy('operating_name')->mapWithKeys(fn ($site) => [$site->id => $site->operating_name])->all();
        $filters = compact('search', 'dealer', 'status', 'progress', 'term');
        $page = WorkflowPagination::fromRows($request, $rows, $filters);
        $page->setCollection($directory->describe($page->getCollection()));

        return view('dnd.leases.index', ['pageTitle' => 'Lease Directory', 'rows' => $page, 'dealers' => $dealers, 'filters' => $filters]);
    }

    public function showLease(Request $request, SiteLease $siteLease, LeaseDirectory $directory): View
    {
        $leaseRow = $directory->findRow($siteLease->id);
        abort_unless($leaseRow && $leaseRow['sites']->isNotEmpty(), 404);
        $dealerApplication = $leaseRow['sites']->first()->dealerApplication;
        $this->loadEntryRelations($dealerApplication);

        $closedSites = $siteLease->linkedSites()
            ->where('dealer_operational_status', Site::DEALER_STATUS_CLOSED)
            ->whereHas('dealerApplication')
            ->with(['company', 'dealerApplication'])
            ->orderBy('operating_name')
            ->get();

        return $this->renderEntryForm($request, $dealerApplication)->with([
            'leaseDirectoryView' => true,
            'pageTitle' => 'Lease Directory',
            'leaseDirectoryRow' => $leaseRow,
            'leaseOverviewSites' => $leaseRow['sites']->concat($closedSites),
        ]);
    }

    public function dashboard(Request $request): View
    {
        $draft = $request->session()->get(self::SESSION_DRAFT_KEY);
        $draft = is_array($draft) ? $draft : [];
        $filter = $request->query('activity', 'all');
        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $region = is_string($request->query('region')) ? trim($request->query('region')) : '';
        $sessionEntries = $this->sessionEntries($request);
        $workflow = DndDashboard::build(
            [...$this->persistedEntries(businessPermitDate: $this->businessPermitDate($today), query: $this->listingCandidates($search, $region)), ...$sessionEntries],
            self::workflowSteps(),
            is_string($filter) ? $filter : 'all',
            $today,
            $search,
            $region,
            forDnd: true,
        );
        $leaseDashboard = app(LeaseDashboardSummary::class)->build($today);
        $workflow['leaseCounts'] = $leaseDashboard['statusCounts'];
        $workflow['leaseSummary'] = $leaseDashboard['summary'];
        if ($search !== '' || $region !== '') {
            $workflow['regions'] = $this->listingRegions($sessionEntries);
        }
        $workflow['rows'] = WorkflowPagination::fromRows($request, $workflow['rows'], [
            'activity' => $workflow['filter'], 'search' => $workflow['search'], 'region' => $workflow['region'],
        ], 5)->fragment('recent-activity');

        return view('dashboard', [
            'pageTitle' => 'DND Compliance Dashboard',
            'hasDealerDraft' => $draft !== [],
            'workflow' => $workflow,
        ]);
    }

    public function destroy(Request $request, DealerDevelopmentDeletion $deletion): RedirectResponse
    {
        $selection = $request->validate(['selection' => ['required', 'string', 'json']])['selection'];
        $ids = array_map('intval', validator(['ids' => json_decode($selection)], [
            'ids' => ['required', 'array', 'list', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ])->validate()['ids']);

        $filesRemoved = $deletion->delete($ids);
        $response = redirect()->route('dnd.dealer-development.index', $request->only(['search', 'stage', 'company', 'status', 'dealer_status', 'region', 'document_request', 'submit_documents', 'receive_documents', 'updated', 'updated_from', 'updated_to']))
            ->with('dealer_development_status', count($ids).' dealer development '.Str::plural('record', count($ids)).' deleted.');

        return $filesRemoved ? $response : $response->withErrors(['ids' => 'Dealer records were deleted, but some private files could not be removed.']);
    }

    public function exportReport(Request $request, DealerDevelopmentReport $report): Response
    {
        $validated = $request->validateWithBag('dealerExport', [
            'dealer_ids' => ['required', 'array', 'list', 'min:1', 'max:25'],
            'dealer_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['dealer_ids']);
        $query = $this->listingCandidates('', '')->whereHas('site')->whereKey($ids);
        $entries = collect($this->persistedEntries(businessPermitDate: $this->businessPermitDate(), query: $query))
            ->keyBy('dealer_application_id');

        if ($entries->count() !== count($ids)) {
            throw ValidationException::withMessages(['dealer_ids' => 'Some selected dealer records are no longer available. Select your dealers again.'])
                ->errorBag('dealerExport');
        }

        return response($report->workbook(array_map(fn (int $id) => $entries->get($id), $ids)), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="dealer-development-report.xlsx"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function index(Request $request): View
    {
        $sessionEntries = $this->sessionEntries($request);
        $steps = self::workflowSteps();
        $stageOptions = collect($steps)->pluck('label', 'id')->all();
        $statusOptions = self::statusLabels();
        $dealerStatusOptions = config('compliance.features.dealer_operational_status')
            ? [Site::DEALER_STATUS_ACTIVE => 'Active', Site::DEALER_STATUS_CLOSED => 'Closed']
            : [];
        $documentStatuses = ['pending' => 'Pending', 'completed' => 'Completed'];
        $documentRequest = $request->query('document_request');
        $documentRequest = in_array($documentRequest, ['all', 'incoming', 'incoming_completed', 'outgoing', 'outgoing_completed', 'outgoing_permits', 'outgoing_bir'], true)
            ? $documentRequest : '';
        $submit = $request->query('submit_documents', match ($documentRequest) {
            'incoming' => 'pending',
            'incoming_completed' => 'completed',
            default => '',
        });
        $receive = $request->query('receive_documents', match ($documentRequest) {
            'outgoing', 'outgoing_permits', 'outgoing_bir' => 'pending',
            'outgoing_completed' => 'completed',
            default => '',
        });
        $region = $request->query('region');
        $region = is_string($region) ? trim($region) : '';
        $updatedOptions = [
            'today' => 'Today', 'yesterday' => 'Yesterday',
            '7d' => 'Last 7 days', '30d' => 'Last 30 days',
            'month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom range',
        ];
        $updated = $request->query('updated');
        $updated = is_string($updated) && isset($updatedOptions[$updated]) ? $updated : '';

        if ($updated === 'custom' && validator($request->query(), [
            'updated_from' => 'bail|required|string|date_format:Y-m-d',
            'updated_to' => 'bail|required|string|date_format:Y-m-d|after_or_equal:updated_from',
        ])->fails()) {
            $updated = '';
        }

        $companyOptions = Company::query()
            ->orderBy('legal_name')
            ->pluck('legal_name')
            ->merge(array_column($sessionEntries, 'company_name'))
            ->filter(fn ($name) => filled($name) && $name !== 'Company not yet selected')
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $name) => [$name => $name])
            ->all();

        $filterValue = static function (string $key) use ($request): string {
            $value = $request->query($key);

            return is_string($value) ? trim($value) : '';
        };
        $search = $filterValue('search');
        $company = $filterValue('company');
        $stage = $filterValue('stage');
        $status = $filterValue('status');
        $dealerStatus = $filterValue('dealer_status');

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

        $filters = [
            'search' => $search,
            'company' => $company,
            'stage' => $stage,
            'status' => $status,
            'dealer_status' => isset($dealerStatusOptions[$dealerStatus]) ? $dealerStatus : '',
            'region' => $region,
            'updated' => $updated,
            'updated_from' => $updated === 'custom' ? $request->query('updated_from') : '',
            'updated_to' => $updated === 'custom' ? $request->query('updated_to') : '',
            'document_request' => $documentRequest,
            'submit_documents' => is_string($submit) && isset($documentStatuses[$submit]) ? $submit : '',
            'receive_documents' => is_string($receive) && isset($documentStatuses[$receive]) ? $receive : '',
        ];
        $sortColumns = ['reference', 'dealer', 'received', 'sent', 'updated', 'progress'];
        if ($dealerStatusOptions !== []) {
            $sortColumns[] = 'dealer_status';
        }
        $sort = TableSort::resolve($request, $sortColumns);

        $savedCount = DealerApplication::query()->count();
        $totalCount = $savedCount + count($sessionEntries);
        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));
        [$updatedStart, $updatedEnd] = $this->updatedDateRange($filters, $today);
        $dbTimezone = config('app.timezone', 'UTC');
        $candidates = $this->listingCandidates($search, $region)
            ->when($company !== '', fn (Builder $applications) => $applications
                ->whereHas('site.company', fn (Builder $companies) => $companies->where('legal_name', $company)))
            ->when($status === 'completed', fn (Builder $applications) => $applications->where('status', 'completed'))
            ->when($status === 'incomplete', fn (Builder $applications) => $applications->where('status', '!=', 'completed'))
            ->when($filters['dealer_status'] !== '', fn (Builder $applications) => $applications
                ->whereHas('site', fn (Builder $site) => $site->where('dealer_operational_status', $filters['dealer_status'])))
            ->when($updatedStart !== null, fn (Builder $applications) => $applications
                ->where('dealer_applications.updated_at', '>=', $updatedStart->setTimezone($dbTimezone))
                ->where('dealer_applications.updated_at', '<', $updatedEnd->setTimezone($dbTimezone)));

        if ($sessionEntries === [] && in_array($sort['column'], ['dealer', 'reference', 'updated'], true)
            && ! array_any($filters, fn (string $value) => $value !== '')) {
            $rows = (clone $candidates)->toBase()
                ->join('sites', 'sites.id', '=', 'dealer_applications.site_id')
                ->select('dealer_applications.id', 'dealer_applications.reference_code', 'dealer_applications.updated_at', 'sites.operating_name')
                ->get();
            $rows = TableSort::apply($rows, $sort, [
                'reference' => fn ($row) => $row->reference_code,
                'dealer' => fn ($row) => $row->operating_name ?: 'Untitled Dealer Entry',
                'updated' => fn ($row) => $row->updated_at,
            ], fn ($row) => $row->reference_code)->values();
            $perPage = WorkflowPagination::ROWS_PER_PAGE;
            $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($totalCount / $perPage)));
            $ids = $rows->forPage($page, $perPage)->pluck('id')->all();
            $entriesById = collect($this->persistedEntries(businessPermitDate: $this->businessPermitDate(), query: $candidates->whereKey($ids)))
                ->keyBy('dealer_application_id');
            $onPage = collect($ids)->map(fn ($id) => $entriesById->get($id))->filter()->values()->all();
            $entries = new LengthAwarePaginator($onPage, $totalCount, $perPage, $page, ['path' => $request->url(), 'query' => TableSort::query($sort)]);
        } elseif ($sort['column'] === '' && ! array_any($filters, fn (string $value) => $value !== '')) {
            $perPage = WorkflowPagination::ROWS_PER_PAGE;
            $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($totalCount / $perPage)));
            $offset = ($page - 1) * $perPage;
            $onPage = $this->persistedEntries(businessPermitDate: $this->businessPermitDate(), query: $candidates->forPage($page, $perPage));
            $draftsOnPage = array_slice($sessionEntries, max(0, $offset - $savedCount), $perPage - count($onPage));
            $entries = new LengthAwarePaginator([...$onPage, ...$draftsOnPage], $totalCount, $perPage, $page, ['path' => $request->url()]);
        } elseif ($sessionEntries === [] && $sort['column'] === '' && $search !== ''
            && ! array_any(Arr::except($filters, ['search']), fn (string $value) => $value !== '')) {
            $entries = $this->searchDirectoryPage($request, $candidates, $search);
        } else {
            $this->restrictDirectoryRequestCandidates($candidates, $filters);
            $candidates = $this->persistedEntries(businessPermitDate: $this->businessPermitDate(), query: $candidates);
            $entries = $this->filterDirectoryEntries($request, collect([...$candidates, ...$sessionEntries]), $filters, $sort);
        }

        return view('dnd.dealer-development.index', [
            'pageTitle' => 'Dealer Development',
            'entries' => $entries,
            'progressSections' => DealerApplication::LIFECYCLE_SECTIONS,
            'totalCount' => $totalCount,
            'companyOptions' => $companyOptions,
            'statusOptions' => $statusOptions,
            'dealerStatusOptions' => $dealerStatusOptions,
            'updatedOptions' => $updatedOptions,
            'documentStatuses' => $documentStatuses,
            'filters' => $filters,
            'sort' => $sort,
        ]);
    }

    private function restrictDirectoryRequestCandidates(Builder $candidates, array $filters): void
    {
        $submit = $filters['submit_documents'] !== '';
        $receive = $filters['receive_documents'] !== ''
            || in_array($filters['document_request'], ['outgoing_permits', 'outgoing_bir'], true);
        $all = $filters['document_request'] === 'all';
        if (! $submit && ! $receive && ! $all) {
            return;
        }
        if (! config('compliance.features.permits_licenses', true)) {
            $candidates->whereRaw('1 = 0');

            return;
        }

        // Exclude impossible candidates before loading evidence. File availability still determines the final result.
        $candidates->where('noa_status', 'signed_and_notarized')->whereNotNull('noa_file_id');
        $submitEvidence = fn (Builder $query) => $query->whereHas('site', fn (Builder $site) => $site->where('origin_type', Site::ORIGIN_DND_PROPOSAL));
        $receiveEvidence = fn (Builder $query) => $query->where('bp_status', 'approved')->whereNotNull('bp_file_id')
            ->whereHas('site.company', fn (Builder $company) => $company->where('is_active', true));

        if ($all && ! $submit && ! $receive) {
            $candidates->where(fn (Builder $query) => $query->where($submitEvidence)->orWhere($receiveEvidence));

            return;
        }
        if ($submit) {
            $submitEvidence($candidates);
        }
        if ($receive) {
            $receiveEvidence($candidates);
        }
    }

    private function searchDirectoryPage(Request $request, Builder $candidates, string $search): LengthAwarePaginator
    {
        $needle = Str::lower($search);
        $leaseKey = Site::hasCurrentLeaseColumn();
        $rows = (clone $candidates)->toBase()
            ->join('sites', 'sites.id', '=', 'dealer_applications.site_id')
            ->leftJoin('companies', 'companies.id', '=', 'sites.company_id')
            ->leftJoin('site_leases', $leaseKey ? 'site_leases.id' : 'site_leases.site_id', '=', $leaseKey ? 'sites.current_lease_id' : 'sites.id')
            ->orderByDesc('dealer_applications.updated_at')->orderByDesc('dealer_applications.id')
            ->get(['dealer_applications.id', 'dealer_applications.reference_code', 'sites.operating_name', 'companies.legal_name', 'site_leases.site_address']);

        // Identity and address matches do not need progress or evidence calculations.
        $direct = $rows->filter(fn ($row) => str_contains(Str::lower(implode(' ', [
            $row->reference_code,
            $row->operating_name ?: 'Untitled Dealer Entry',
            $row->legal_name ?: 'Company not yet selected',
            $row->site_address,
        ])), $needle))->pluck('id')->flip();
        $uncertain = $rows->reject(fn ($row) => $direct->has($row->id))->pluck('id')->all();
        $date = $this->businessPermitDate();
        $stageMatches = $uncertain === [] ? [] : collect($this->persistedEntries(
            businessPermitDate: $date,
            query: (clone $candidates)->whereKey($uncertain),
        ))->filter(fn (array $entry) => str_contains(Str::lower(implode(' ', [
            $entry['reference'], $entry['dealer_name'], $entry['company_name'], $entry['company_address'], $entry['stage_label'],
        ])), $needle))->keyBy('dealer_application_id')->all();

        $matches = $rows->filter(fn ($row) => $direct->has($row->id) || isset($stageMatches[$row->id]))->pluck('id');
        $page = WorkflowPagination::fromRows($request, $matches, ['search' => $search]);
        $directIds = $page->getCollection()->filter(fn (int $id) => ! isset($stageMatches[$id]))->all();
        if ($directIds !== []) {
            $stageMatches += collect($this->persistedEntries(
                businessPermitDate: $date,
                query: (clone $candidates)->whereKey($directIds),
            ))->keyBy('dealer_application_id')->all();
        }

        return $page->setCollection($page->getCollection()
            ->map(fn (int $id) => $stageMatches[$id] ?? null)->filter()->values());
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} */
    private function updatedDateRange(array $filters, CarbonImmutable $today): array
    {
        $tomorrow = $today->addDay();

        return match ($filters['updated']) {
            'custom' => [
                CarbonImmutable::parse($filters['updated_from'], $today->timezone),
                CarbonImmutable::parse($filters['updated_to'], $today->timezone)->addDay(),
            ],
            'today' => [$today, $tomorrow],
            'yesterday' => [$today->subDay(), $today],
            '7d' => [$today->subDays(6), $tomorrow],
            '30d' => [$today->subDays(29), $tomorrow],
            'month' => [$today->startOfMonth(), $tomorrow],
            'last_month' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()],
            default => [null, null],
        };
    }

    private function filterDirectoryEntries(Request $request, Collection $allEntries, array $filters, array $sort): LengthAwarePaginator
    {
        ['search' => $search, 'company' => $company, 'stage' => $stage, 'status' => $status, 'dealer_status' => $dealerStatus,
            'region' => $region, 'document_request' => $documentRequest] = $filters;
        $today = CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));
        [$start, $end] = $this->updatedDateRange($filters, $today);
        $filteredEntries = $allEntries->filter(function (array $entry) use ($search, $company, $stage, $status, $dealerStatus, $region, $documentRequest, $filters, $start, $end): bool {
            if ($start !== null) {
                $updated = $entry['updated_iso'] ? CarbonImmutable::parse($entry['updated_iso']) : null;
                if (! $updated || $updated < $start || $updated >= $end) {
                    return false;
                }
            }

            if ($search !== '') {
                $needle = Str::lower($search);
                $searchFields = [$entry['reference'], $entry['dealer_name'], $entry['company_name']];
                if ($documentRequest === '' && ! $filters['submit_documents'] && ! $filters['receive_documents']) {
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

            if ($dealerStatus !== '' && $entry['dealer_status'] !== $dealerStatus) {
                return false;
            }

            if ($region !== '' && DndDashboard::dealerRegion($entry) !== $region) {
                return false;
            }

            $submitMatches = match ($filters['submit_documents']) {
                'pending' => $entry['business_permit_document_needs'] !== [],
                'completed' => DndDashboard::requestCompleted($entry, 'received'),
                default => true,
            };
            $receiveMatches = match ($filters['receive_documents']) {
                'pending' => $entry['company_document_needs'] !== [],
                'completed' => DndDashboard::requestCompleted($entry, 'sent'),
                default => true,
            };

            return $submitMatches && $receiveMatches && match ($documentRequest) {
                'all' => $entry['company_document_needs'] !== [] || $entry['business_permit_document_needs'] !== [],
                'outgoing_permits' => array_intersect_key($entry['company_document_needs'], CorporateDocument::SHARED_TYPES) !== [],
                'outgoing_bir' => array_intersect_key($entry['company_document_needs'], CorporateDocument::BIR_TYPES) !== [],
                default => true,
            };
        })->values();

        $filteredEntries = TableSort::apply($filteredEntries, $sort, [
            'reference' => fn ($row) => $row['reference'],
            'dealer' => fn ($row) => $row['dealer_name'],
            'dealer_status' => fn ($row) => $row['dealer_status'],
            'received' => fn ($row) => count($row['business_permit_document_needs']),
            'sent' => fn ($row) => collect($row['company_documents'])->where('passes_gate', true)->count(),
            'updated' => fn ($row) => $row['updated_iso'],
            'progress' => fn ($row) => count($row['completed_section_ids']),
        ], fn ($row) => $row['reference']);

        return WorkflowPagination::fromRows($request, $filteredEntries, $filters + TableSort::query($sort));
    }

    /**
     * Evaluate whether the Lease Details section has all primary property documents,
     * site identity fields and commercial lease terms completed.
     *
     * @param  array<string, mixed>  $lease
     */
    private function isLeaseDetailsComplete(array $lease, string $tenure = Site::TENURE_LEASED): bool
    {
        $hasPrimaryDocs = ($tenure === Site::TENURE_OWNED || filled($lease['lease_contract_file'] ?? ''))
            && filled($lease['tax_declaration_file'] ?? '')
            && filled($lease['rpt_file'] ?? '')
            && (! array_key_exists('primary_documents_available', $lease) || $lease['primary_documents_available']);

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

        return $hasPrimaryDocs && $hasSiteDetails && ($tenure === Site::TENURE_OWNED || $hasCommercialTerms);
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
            if (in_array($key, [
                'soas', 'contractors', 'disciplines', 'bid_comparison_file',
                'ocular_inspection_report_file', 'final_architectural_plan_file',
                'building_permit_file', 'occupancy_permit_file', 'certificate_of_completion_file',
            ], true)) {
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
            $state['soas'][] = Arr::only($row, ['date', 'amount', 'paid', 'voucher', 'statement', 'source_index', 'is_retention']);
        }
        $rawContractors = array_key_exists('contractors', $incoming) && is_array($incoming['contractors'])
            ? $incoming['contractors']
            : (is_array($base['contractors'] ?? null) ? $base['contractors'] : $defaults['contractors']);
        if ($rawContractors === []) {
            $rawContractors = [['id' => null, ...$defaults['contractors'][0]]];
        }

        $savedContractors = collect($base['contractors'] ?? [])->whereNotNull('id');
        $savedById = $savedContractors->keyBy('id');
        $savedByName = $savedContractors->groupBy('name');
        $assignedIds = array_map(intval(...), array_column($rawContractors, 'id'));
        $contractors = [];
        foreach ($rawContractors as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $matchingNames = $savedByName->get($name);
            $saved = array_key_exists('id', $row)
                ? $savedById->get($row['id'] ?? 0, [])
                : [];
            if (! array_key_exists('id', $row) && $matchingNames?->count() === 1) {
                $match = $matchingNames->first();
                if (! in_array($match['id'], $assignedIds, true)) {
                    $saved = $match;
                    $row['id'] = $match['id'];
                    $assignedIds[] = $match['id'];
                }
            }
            $index = count($contractors);
            $contractors[] = [
                ...Arr::only($row, ['id']),
                ...Arr::only(array_replace($saved, $row), ['total_contract_cost']),
                'name' => $name,
                'awarded' => ($row['awarded'] ?? 'no') === 'yes' ? 'yes' : 'no',
                'award_reason' => trim((string) ($row['award_reason'] ?? '')),
                'bid_comparison' => $saved['bid_comparison'] ?? '',
                'bid_comparison_file' => $this->projectEvidenceName(
                    $row, 'bid_comparison_file', $saved['bid_comparison_file'] ?? '', $uploadedFiles["pp_contractor_comparison_{$index}"] ?? null,
                ),
                'proposal_file' => $this->projectEvidenceName(
                    $row, 'proposal_file', $saved['proposal_file'] ?? '', $uploadedFiles["pp_contractor_proposal_{$index}"] ?? null,
                ),
                'inspection_report_file' => $this->projectEvidenceName(
                    $row, 'inspection_report_file', $saved['inspection_report_file'] ?? '', $uploadedFiles["pp_contractor_inspection_{$index}"] ?? null,
                ),
            ];
        }

        if ($contractors === []) {
            $contractors = $defaults['contractors'];
        }
        $state['contractors'] = array_values($contractors);
        $state['bid_comparison_file'] = $this->projectEvidenceName(
            $incoming, 'bid_comparison_file', $base['bid_comparison_file'] ?? '', $uploadedFiles['pp_bid_comparison_input'] ?? null,
        );
        foreach (['ocular_inspection_report_file' => 'pp_ocular_inspection_report_input',
            'final_architectural_plan_file' => 'pp_final_architectural_plan_input'] as $field => $input) {
            $state[$field] = $this->projectEvidenceName($incoming, $field, $base[$field] ?? '', $uploadedFiles[$input] ?? null);
        }
        foreach (array_keys(self::PROJECT_PERMITS) as $permit) {
            $field = $permit.'_permit_file';
            $state[$field] = $this->projectEvidenceName(
                $incoming, $field, $base[$field] ?? '', $uploadedFiles["pp_{$field}_input"] ?? null,
            );
        }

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
        $state['certificate_of_completion_file'] = $this->canUploadCompletionCertificate($state)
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

    private function canUploadCompletionCertificate(array $plan): bool
    {
        foreach (['start_date', 'actual_end_date', 'turnover_date', 'building_permit_date'] as $field) {
            if (! preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $plan[$field] ?? '', $date)
                || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                return false;
            }
        }

        return array_key_exists($plan['project_type'] ?? '', self::projectTypeOptions())
            && ! empty($plan['punch_list_resolved'])
            && $plan['start_date'] <= $plan['actual_end_date']
            && $plan['actual_end_date'] <= $plan['turnover_date']
            && (blank($plan['revised_target_date'] ?? '') || filled($plan['target_revision_reason'] ?? ''))
            && $this->hasProjectInspectionAndDesign($plan)
            && $this->hasCompleteProjectBidAward($plan)
            && $this->projectPermitErrors($plan, requiredPermits: array_keys(self::PROJECT_PERMITS)) === []
            && self::hasCompleteEngineeringPlans($plan);
    }

    public static function hasCompletionEvidence(array $plan): bool
    {
        return filled($plan['certificate_of_completion_file'] ?? '') && self::hasCompleteEngineeringPlans($plan);
    }

    private static function hasCompleteEngineeringPlans(array $plan): bool
    {
        return collect(array_keys(self::engineeringDisciplines()))->every(fn (string $key): bool => ($plan['disciplines'][$key]['status'] ?? null) === 'not_applicable'
            || filled($plan['disciplines'][$key]['plan_file'] ?? '')
        );
    }

    private function hasProjectInspectionAndDesign(array $plan): bool
    {
        return self::isOcularInspectionCompleted($plan['ocular_inspection_status'] ?? null)
            && filled($plan['ocular_inspection_report_file'] ?? '')
            && in_array($plan['architectural_approval_status'] ?? '', self::APPROVED_ARCHITECTURAL_DESIGN_STATUSES, true)
            && filled($plan['final_architectural_plan_file'] ?? '');
    }

    private function hasCompleteProjectBidAward(array $plan): bool
    {
        $contractors = is_array($plan['contractors'] ?? null) ? $plan['contractors'] : [];
        $awardedContractors = array_values(array_filter($contractors, fn (array $row) => ($row['awarded'] ?? 'no') === 'yes'));

        return $this->biddingErrors($contractors, requireAward: true) === []
            && filled($awardedContractors[0]['total_contract_cost'] ?? null)
            && $this->hasBidComparison($contractors, $plan);
    }

    private function hasBidComparison(array $contractors, array $projectPlan): bool
    {
        return count($contractors) <= 1 || filled($projectPlan['bid_comparison_file'] ?? '');
    }

    private function biddingErrors(array $contractors, bool $requireAward = false): array
    {
        $awardedCount = count(array_filter($contractors, fn (array $row) => ($row['awarded'] ?? 'no') === 'yes'));
        $started = count($contractors) > 1 || $awardedCount > 0
            || array_any($contractors, fn (array $row) => array_any(Arr::only($row, [
                'name', 'inspection_report_file', 'proposal_file', 'total_contract_cost', 'bid_comparison_file',
            ]), filled(...)));
        $errors = [];
        $incompleteAward = false;

        if ($started) {
            foreach ($contractors as $index => $row) {
                foreach ([
                    'name' => 'Enter contractor name.',
                    'inspection_report_file' => 'Upload site report.',
                    'proposal_file' => 'Upload bid proposal.',
                ] as $field => $message) {
                    if (blank($row[$field] ?? null)) {
                        $errors["project_plan.contractors.{$index}.{$field}"] = $message;
                        $incompleteAward = $incompleteAward || ($row['awarded'] ?? 'no') === 'yes';
                    }
                }
            }
        }

        if (($started || $requireAward) && $awardedCount !== 1) {
            $errors['project_plan.contractors'] = 'Select one contractor for the award.';
        } elseif ($incompleteAward) {
            $errors['project_plan.contractors'] = 'Complete the contractor’s required fields before awarding the project.';
        }

        return $errors;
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

        $isRenovation = ($projectPlan['project_type'] ?? '') === 'renovation';
        $hasBuildingPermit = $isRenovation || (
            filled($projectPlan['building_permit_number'] ?? '')
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($projectPlan['building_permit_date'] ?? '')) === 1
            && filled($projectPlan['building_permit_file'] ?? '')
        );

        return $hasScope
            && ($isRenovation || $this->hasProjectInspectionAndDesign($projectPlan))
            && $this->hasCompleteProjectBidAward($projectPlan)
            && $hasBuildingPermit
            && ($isRenovation || $this->projectPermitErrors($projectPlan) === [])
            && ($isRenovation || self::hasCompletionEvidence($projectPlan))
            && $this->soaBillingErrors($projectPlan) === []
            && $this->projectBillingComplete($projectPlan);
    }

    private function projectBillingComplete(array $projectPlan): bool
    {
        $awarded = array_values(array_filter($projectPlan['contractors'] ?? [], fn (array $row) => ($row['awarded'] ?? null) === 'yes'));
        $cost = $awarded[0]['total_contract_cost'] ?? null;
        if (blank($cost)) {
            return false;
        }
        $costCents = (int) round((float) $cost * 100);
        $rows = $projectPlan['soas'] ?? [];
        $paid = array_sum(array_map(fn (array $row) => (int) round((float) ($row['paid'] ?? 0) * 100), $rows));
        $retention = SiteProjectPlan::retentionCents($costCents, (string) ($projectPlan['retention_percentage'] ?? ''));
        $final = array_values(array_filter($rows, fn (array $row) => ! empty($row['is_retention'])));

        return $paid === $costCents && ($retention === 0 || count($final) === 1);
    }

    private static function soaHasDetails(array $row): bool
    {
        return array_any(Arr::only($row, ['date', 'amount', 'paid', 'voucher', 'statement']), filled(...));
    }

    private function projectPermitErrors(array $projectPlan, array $incoming = [], array $requiredPermits = []): array
    {
        $errors = [];
        foreach (self::PROJECT_PERMITS as $permit => $label) {
            $number = $permit.'_permit_number';
            $date = $permit.'_permit_date';
            $file = $permit.'_permit_file';
            $started = array_any(Arr::only($projectPlan, $permit === 'building' ? [$number, $date, $file] : [$number, $file]), filled(...))
                || filled($incoming[$file] ?? null);
            if (! $started && ! in_array($permit, $requiredPermits, true)) {
                continue;
            }

            $required = [
                $number => "Enter the {$label} number.",
                ...($permit === 'building' ? [$date => "Enter the {$label} validity date."] : []),
                $file => "Upload the {$label} file.",
            ];
            foreach ($required as $field => $message) {
                if (blank($projectPlan[$field] ?? null)) {
                    $errors['project_plan.'.$field] = $message;
                }
            }
        }

        return $errors;
    }

    private function soaBillingErrors(array $projectPlan): array
    {
        $rows = $projectPlan['soas'] ?? [];
        if (! array_any($rows, self::soaHasDetails(...))) {
            return [];
        }

        $errors = [];
        foreach ($rows as $index => $row) {
            $number = $index + 1;
            $key = "project_plan.soas.{$index}";
            $required = [
                'date' => "Enter a date for SOA {$number}.",
                'statement' => "Upload the SOA File for SOA {$number}.",
                'voucher' => "Upload the CV for SOA {$number}.",
                'amount' => "Enter the SOA Amount for SOA {$number}.",
                'paid' => "Enter the Gateway Paid amount for SOA {$number}.",
            ];
            foreach ($required as $field => $message) {
                if (blank($row[$field] ?? null)) {
                    $errors["{$key}.{$field}"] = $message;
                }
            }
            $previousDate = $rows[$index - 1]['date'] ?? null;
            if (filled($previousDate) && filled($row['date'] ?? null) && $row['date'] <= $previousDate) {
                $errors["{$key}.date"] = 'The SOA date must be after the previous SOA date.';
            }
            if (filled($row['amount'] ?? null) && (float) ($row['paid'] ?? 0) > (float) $row['amount']) {
                $errors["{$key}.paid"] = 'Gateway Paid cannot exceed the SOA Amount.';
            }
        }

        $awarded = array_values(array_filter($projectPlan['contractors'] ?? [], fn (array $row) => ($row['awarded'] ?? null) === 'yes'));
        $projectCost = count($awarded) === 1 ? ($awarded[0]['total_contract_cost'] ?? null) : null;
        if (blank($projectCost)) {
            $errors['project_plan.soas'] = 'Enter the awarded Total Project Cost before starting an SOA.';
        } else {
            $totalCents = array_sum(array_map(fn (array $row) => (int) round((float) ($row['amount'] ?? 0) * 100), $rows));
            $costCents = (int) round((float) $projectCost * 100);
            // The normalized certificate comes from saved evidence or a validated upload.
            $heldCents = blank($projectPlan['certificate_of_completion_file'] ?? null)
                ? SiteProjectPlan::retentionCents($costCents, (string) ($projectPlan['retention_percentage'] ?? ''))
                : 0;
            $limit = $costCents - $heldCents;
            $retentionCents = SiteProjectPlan::retentionCents($costCents, (string) ($projectPlan['retention_percentage'] ?? ''));
            $finalRows = array_filter($rows, fn (array $row) => ! empty($row['is_retention']));
            if ($finalRows !== []) {
                $finalIndex = array_key_first($finalRows);
                $earlier = array_slice($rows, 0, $finalIndex);
                $earlierCents = array_sum(array_map(fn (array $row) => (int) round((float) ($row['amount'] ?? 0) * 100), $earlier));
                if (count($finalRows) !== 1 || $finalIndex !== array_key_last($rows) || $retentionCents <= 0
                    || blank($projectPlan['certificate_of_completion_file'] ?? null) || $earlierCents !== $costCents - $retentionCents
                    || (int) round((float) ($rows[$finalIndex]['amount'] ?? 0) * 100) !== $retentionCents) {
                    $errors['project_plan.soas'] = 'The final retention SOA must follow the completed non-retention billing and match the retention amount.';
                }
            }
            if ($totalCents > $costCents) {
                $errors['project_plan.soas'] = 'Total SOA Amount cannot exceed the Total Project Cost.';
            } elseif ($heldCents > 0 && $totalCents === $limit && (float) ($rows[array_key_last($rows)]['amount'] ?? 0) === 0.0) {
                $errors['project_plan.soas'] = 'Billing limit reached. Upload the Certificate of Completion before adding another SOA.';
            } elseif ($heldCents > 0 && $totalCents > $limit) {
                $errors['project_plan.soas'] = 'Total SOA Amount cannot exceed ₱'.number_format($limit / 100, 2)
                    .' until the Certificate of Completion is uploaded.';
            }
        }

        return $errors;
    }

    public static function hasCompleteDealerInformation(array $state, bool $allowLegacyHub = true): bool
    {
        return filled($state['company_name'] ?? '')
            && filled($state['dealer_name'] ?? '')
            && filled($state['facility_classification'] ?? '')
            && filled($state['facility_type'] ?? '')
            && (filled($state['facility_hub'] ?? '') || ($allowLegacyHub && ($state['status'] ?? null) === 'completed'));
    }

    private function completedSectionIds(array $state, array $companyDocuments): array
    {
        return array_keys(array_filter([
            'dealer-information' => self::hasCompleteDealerInformation($state),
            'documents' => $this->persistence->isDocumentsSectionComplete($state['documents'], $companyDocuments),
            'lease-details' => $this->isLeaseDetailsComplete($state['lease'], $state['property_tenure'] ?? Site::TENURE_LEASED),
            'project-plan-billing' => $this->isProjectPlanComplete($state['project_plan']),
        ]));
    }

    private function savedRequirementsComplete(DealerApplication $application): bool
    {
        $application->load(['site.company', 'site.lease', 'site.projectPlan.contractors', 'site.files']);
        $state = $this->persistence->toFormState($application, verifyEvidence: true);
        $companyDocuments = $this->persistence->corporateDocumentsForApplicant($application->site->company, $application->site);

        return count($this->completedSectionIds($state, $companyDocuments)) === count(self::availableSteps());
    }

    /** @param  list<string>  $completedSections */
    private function stageForCompletedSections(array $completedSections): string
    {
        $dealerInfoComplete = in_array('dealer-information', $completedSections, true);
        $documentsComplete = in_array('documents', $completedSections, true);
        $leaseComplete = in_array('lease-details', $completedSections, true);

        return match (true) {
            $dealerInfoComplete && $documentsComplete && $leaseComplete => 'project-plan-billing',
            $dealerInfoComplete && $documentsComplete => 'lease-details',
            $dealerInfoComplete => 'documents',
            default => 'dealer-information',
        };
    }

    public function complete(Request $request, DealerApplication $dealerApplication): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($request, $dealerApplication): void {
            $site = Site::query()->lockForUpdate()->findOrFail($dealerApplication->site_id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before completing its application.');
            $dealerApplication->refresh();
            if ($dealerApplication->status === 'completed') {
                return;
            }

            $site->load(['company', 'lease', 'projectPlan.contractors', 'files']);
            $dealerApplication->setRelation('site', $site);
            $state = $this->persistence->toFormState($dealerApplication, verifyEvidence: true);
            $companyDocuments = $this->persistence->corporateDocumentsForApplicant($site->company, $site);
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

    public function completed(Request $request, DealerApplication $dealerApplication): View
    {
        abort_unless($dealerApplication->status === 'completed', 404);
        $this->loadEntryRelations($dealerApplication);

        return $this->renderEntryForm($request, $dealerApplication, completedView: true);
    }

    public function create(Request $request): View
    {
        return $this->renderEntryForm($request, null);
    }

    public function edit(Request $request, DealerApplication $dealerApplication): View
    {
        $this->loadEntryRelations($dealerApplication);

        return $this->renderEntryForm($request, $dealerApplication);
    }

    private function loadEntryRelations(DealerApplication $dealerApplication): void
    {
        $relations = [
            'site.company',
            'site.lease',
            'site.lease.priorTerms',
            'site.projectPlan.contractors',
            'site.files',
        ];
        if (Site::hasLeaseFilesColumn()) {
            $relations[] = 'site.lease.files';
        }
        if (config('compliance.features.permits_licenses', true)) {
            $relations = [...$relations, 'site.currentCorporateDocuments', 'site.company.currentCompanyWideCorporateDocuments'];
        }
        $dealerApplication->load($relations);
    }

    public function eligibleLeases(Request $request, DealerApplication $dealerApplication): JsonResponse
    {
        $dealerApplication->loadMissing('site');

        return response()->json(['leases' => $this->linkedLeases->eligible($request->user(), $dealerApplication->site)]);
    }

    private function dealerActivity(DealerApplication $application): array
    {
        return AuditLog::query()->with('user:id,name')
            ->where('module', AuditLog::MODULE_DEALER_DEVELOPMENT)
            ->where('subject_type', DealerApplication::class)
            ->where('subject_id', $application->id)
            ->latest('id')->limit(30)->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'actor' => $log->user?->name ?? 'Unknown user',
                'description' => $log->description ?: Str::headline($log->action),
                'time' => $log->created_at?->timezone(config('compliance.sla.timezone'))->format('M j, Y · g:i A'),
            ])->all();
    }

    private function renderEntryForm(Request $request, ?DealerApplication $dealerApplication, bool $completedView = false): View
    {
        $steps = self::availableSteps();
        $site = $dealerApplication?->site;
        $filesById = null;
        $linkedSites = collect();
        $fileAvailability = [];
        if ($dealerApplication) {
            $filesById = $site->evidenceFiles(Site::hasLeaseFilesColumn())->keyBy('id');
            if ($site->lease) {
                $site->lease->setRelation('leaseContractFile', $filesById->get($site->lease->lease_contract_file_id));
                $site->lease->setRelation('taxDeclarationFile', $filesById->get($site->lease->tax_declaration_file_id));
                $site->lease->setRelation('rptFile', $filesById->get($site->lease->rpt_file_id));
                if (Site::hasCurrentLeaseColumn()) {
                    $linkedSites = $site->lease->linkedSites()->with(['company', 'dealerApplication'])->get();
                }
            }
            $dealerApplication->setRelation('bpFile', $filesById->get($dealerApplication->bp_file_id));
            $dealerApplication->setRelation('noaFile', $filesById->get($dealerApplication->noa_file_id));
        }

        $dispatchHistory = $completedView
            ? $this->persistence->dispatchHistoryForDisplay($dealerApplication, $filesById, $fileAvailability)
            : [];
        $companies = $this->persistence->activeCompanies();
        $draft = $dealerApplication
            ? $this->persistence->toFormState(
                $dealerApplication,
                includeRenewalDraft: ! $completedView,
                filesById: $filesById,
                fileAvailability: $fileAvailability,
                linkedSites: $linkedSites,
            )
            : $request->session()->get(self::SESSION_DRAFT_KEY, []);

        if (! is_array($draft)) {
            $draft = [];
        }

        $dealerName = (string) old('dealer_name', $draft['dealer_name'] ?? '');
        $companyId = (string) old('company_id', $draft['company_id'] ?? '');
        $loadedCompany = $site?->relationLoaded('company') ? $site->company : null;
        $selectedCompany = $loadedCompany && (string) $loadedCompany->id === $companyId
            ? $loadedCompany
            : $this->persistence->resolveCompany($companyId, $site?->company_id);
        $companyId = (string) $selectedCompany?->id;
        $companyName = (string) $selectedCompany?->legal_name;
        $facilityClassification = (string) old('facility_classification', $draft['facility_classification'] ?? '');
        $hasLegacy4sClassification = $dealerApplication?->site?->facility_classification === '4S';
        if (! $hasLegacy4sClassification && $facilityClassification === Site::LEGACY_4S_CLASSIFICATION_LABEL) {
            $facilityClassification = '';
        }
        $facilityType = (string) old('facility_type', $draft['facility_type'] ?? '');
        $facilityType = self::LEGACY_FACILITY_TYPE_LABELS[$facilityType] ?? $facilityType;
        $facilityHub = (string) old('facility_hub', $draft['facility_hub'] ?? '');
        $propertyTenure = (string) ($draft['property_tenure'] ?? Site::TENURE_LEASED);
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

        $dealerInformation = [
            'dealer_name' => $dealerName,
            'company_id' => $companyId,
            'company_name' => $companyName,
            'facility_classification' => $facilityClassification,
            'facility_type' => $facilityType,
            'facility_hub' => $facilityHub,
            'property_tenure' => $propertyTenure,
            'status' => $dealerApplication?->status ?? 'incomplete',
        ];
        $savedFacilityHub = (string) ($draft['facility_hub'] ?? '');
        $siteCompanyDocs = $this->persistence->corporateDocumentsForApplicant($selectedCompany, $site);
        $companyDocs = $companyId === '' ? [] : [$companyId => $siteCompanyDocs];
        $savedEvidence = $dealerApplication ? $this->persistence->toFormState(
            $dealerApplication,
            filesById: $filesById,
            fileAvailability: $fileAvailability,
            verifyEvidence: true,
            linkedSites: $linkedSites,
        ) : null;
        $completedLifecycleSections = $this->completedSectionIds($savedEvidence ?? [
            ...$dealerInformation,
            'documents' => $documentsState,
            'lease' => $leaseState,
            'project_plan' => $projectPlanState,
        ], $siteCompanyDocs);
        $dealerInfoComplete = in_array('dealer-information', $completedLifecycleSections, true);
        $documentsComplete = in_array('documents', $completedLifecycleSections, true);
        $leaseComplete = in_array('lease-details', $completedLifecycleSections, true);
        $projectPlanComplete = in_array('project-plan-billing', $completedLifecycleSections, true);
        $completedCount = count($completedLifecycleSections);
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
        $allFacilityChoices = FacilityOption::allChoicesByField();
        $facilityOptionUsage = [];
        foreach (FacilityOption::FIELDS as $field) {
            $customOptions = array_values($allFacilityChoices[$field] ?? []);
            $facilityOptionUsage[$field] = [
                'custom' => $customOptions,
                'inUse' => $customOptions === []
                    ? []
                    : Site::withoutGlobalScopes()->whereIn($field, $customOptions)->distinct()->pluck($field)->all(),
            ];
        }

        return view('dnd.dealer-development.create', [
            'completedView' => $completedView,
            ...($request->user()->isSystemAdministrator() && $dealerApplication
                ? ['dealerActivity' => $this->dealerActivity($dealerApplication)] : []),
            'dispatchHistory' => $dispatchHistory,
            'dispatchWithoutVersions' => $completedView && $this->persistence->dispatchWithoutVersions($dealerApplication, $dispatchHistory),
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
            'sectionRevisions' => $dealerApplication ? $this->sectionRevisions($dealerApplication) : [],
            'initialFiles' => $dealerApplication
                ? $this->persistence->initialFilesMap(
                    $dealerApplication,
                    includeRenewalDraft: ! $completedView,
                    filesById: $filesById,
                    fileAvailability: $fileAvailability,
                )
                : [],
            'steps' => $steps,
            'upcomingSteps' => array_filter(self::workflowSteps(), fn (array $step) => ! $step['implemented']),
            'companies' => $companies,
            'selectedInactiveCompany' => $selectedCompany && ! $selectedCompany->is_active
                ? $this->persistence->companyOption($selectedCompany) : null,
            'distributors' => self::distributorOptions(),
            'companyDocumentsByCompany' => $companyDocs,
            'companyDocumentsEndpoint' => config('compliance.features.permits_licenses', true)
                ? route('dnd.dealer-development.companies.documents', ['company' => '__company__']) : null,
            'priorLeaseTerms' => $dealerApplication
                ? $this->persistence->leaseTermsHistory($dealerApplication, $filesById, $fileAvailability)
                : [],
            'pendingLeaseRenewal' => $site?->lease?->renewal_draft !== null,
            'currentSignedTerm' => $site?->lease?->termSnapshot(),
            'dealerOperationalStatus' => $site?->dealer_operational_status ?? Site::DEALER_STATUS_ACTIVE,
            'facilityClassificationOptions' => self::facilityClassificationOptions(true, $allFacilityChoices[FacilityOption::CLASSIFICATION] ?? []),
            'hasLegacy4sClassification' => $hasLegacy4sClassification,
            'facilityTypeOptions' => self::facilityTypeOptions(true, $allFacilityChoices[FacilityOption::TYPE] ?? []),
            'facilityHubOptions' => self::facilityHubOptions(true, $allFacilityChoices[FacilityOption::HUB] ?? []),
            'facilityOptionUsage' => $facilityOptionUsage,
            'cityPresets' => PhilippineLocationPresets::directoryOptions(),
            'regionOptions' => self::regionOptions(),
            'projectTypeOptions' => self::projectTypeOptions(),
            'ocularInspectionCompleted' => self::isOcularInspectionCompleted($projectPlanState['ocular_inspection_status']),
            'architecturalApprovalOptions' => self::architecturalApprovalOptions(),
            'engineeringDisciplines' => self::engineeringDisciplines(),
            'savedFacilityHub' => $savedFacilityHub,
            'formState' => [
                ...$dealerInformation,
                'remarks' => $remarks,
                'documents' => $documentsState,
                'lease' => Arr::except($leaseState, ['site_plan_file']),
                'project_plan' => $projectPlanState,
                'saved_at' => $draft['saved_at'] ?? null,
            ],
            'lifecycleCompletedCount' => $completedCount,
            'savedCompleteSections' => $dealerApplication ? $completedLifecycleSections : [],
            'lifecyclePercent' => $completionPercent,
            'initialCompletedCount' => $completedCount,
            'initialCompletion' => $completionPercent,
        ]);
    }

    public function companyDocuments(Company $company, ?DealerApplication $dealerApplication = null): JsonResponse
    {
        $site = $dealerApplication?->site;
        abort_unless($company->is_active || $company->id === $site?->company_id, 404);

        $documents = $this->persistence->corporateDocumentsForApplicant($company, $site);

        return response()->json(['documents' => $documents])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        return $this->persistEntry($request, null);
    }

    public function update(Request $request, DealerApplication $dealerApplication): JsonResponse|RedirectResponse
    {
        return DB::transaction(function () use ($request, $dealerApplication): JsonResponse|RedirectResponse {
            $site = Site::query()->lockForUpdate()->findOrFail($dealerApplication->site_id);
            $dealerApplication->refresh();
            $site->load(['company', 'lease', 'projectPlan.contractors', 'files']);
            $dealerApplication->setRelation('site', $site);

            return $this->persistEntry($request, $dealerApplication);
        });
    }

    public function destroyAdditionalDocuments(Request $request, DealerApplication $dealerApplication, DealerDevelopmentDeletion $deletion): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'list', 'min:1'],
            'ids.*' => ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/', 'distinct'],
            'section_revision' => ['required', 'string', 'size:64'],
            'section_scope' => ['nullable', Rule::in(['documents', 'all'])],
        ]);

        [$documents, $revisions, $paths] = DB::transaction(function () use ($request, $dealerApplication, $data): array {
            $site = Site::query()->lockForUpdate()->findOrFail($dealerApplication->site_id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before removing documents.');
            $dealerApplication->refresh();
            $dealerApplication->setRelation('site', $site->load(['lease', 'projectPlan.contractors']));

            $scope = $dealerApplication->status === 'completed' || ($data['section_scope'] ?? null) === 'all' ? 'all' : 'documents';
            abort_unless(hash_equals($this->sectionRevisions($dealerApplication)[$scope], $data['section_revision']), 409,
                'This entry changed. Reload it before removing documents.');

            $additional = collect($dealerApplication->additional_documents ?? [])->keyBy('id');
            $removed = $additional->only($data['ids']);
            if ($removed->count() !== count($data['ids'])) {
                throw ValidationException::withMessages(['ids' => 'Select documents added to this dealer.']);
            }

            $contexts = $removed->keys()->map(fn (string $id): string => DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX.$id);
            $files = $site->files()->whereIn('context', $contexts)->get(['id', 'file_path']);
            $site->files()->whereKey($files->modelKeys())->delete();
            $dealerApplication->update([
                'additional_documents' => $additional->except($data['ids'])->values()->all(),
                'updated_by' => $request->user()->id,
            ]);

            app(AuditLogger::class)->record(
                action: 'dealer_development.additional_documents_removed',
                module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: "Removed additional documents from dealer application {$dealerApplication->reference_code}.",
                subject: $dealerApplication,
                oldValues: ['document_ids' => $data['ids'], 'document_names' => $removed->pluck('name')->all()],
                request: $request,
            );

            $paths = $files->pluck('file_path')
                ->filter(fn ($path): bool => is_string($path) && str_starts_with($path, "dnd-sites/{$site->id}/"))
                ->unique()->values()->all();

            return [$this->persistence->additionalDocumentsForForm($dealerApplication), $this->sectionRevisions($dealerApplication), $paths];
        }, 3);

        return response()->json([
            'additional_documents' => $documents,
            'section_revisions' => $revisions,
            ...($request->user()->isSystemAdministrator() ? ['dealer_activity' => $this->dealerActivity($dealerApplication)] : []),
            'files_cleaned' => $deletion->removeUnreferencedFiles($paths),
        ]);
    }

    /** @return array<string, string> */
    private function sectionRevisions(DealerApplication $application): array
    {
        $site = $application->site;
        $lease = $site->lease;
        $plan = $site->projectPlan;
        $timestamps = ['created_at', 'updated_at'];
        $sections = [
            'dealer-information' => [
                $site->only(['company_id', 'operating_name', 'property_tenure', 'facility_classification', 'facility_type', 'facility_hub']),
                $application->only(['remarks']),
            ],
            'documents' => [
                $site->company_id,
                Arr::except($application->getAttributes(), [
                    'id', 'reference_code', 'site_id', 'proposed_location', 'remarks', 'status',
                    'current_stage', 'created_by', 'updated_by', ...$timestamps,
                ]),
            ],
            'lease-details' => [$site->property_tenure, Arr::except($lease?->getAttributes() ?? [], $timestamps)],
            'project-plan-billing' => [
                Arr::except($plan?->getAttributes() ?? [], $timestamps),
                $plan?->contractors->map(fn ($contractor) => Arr::except($contractor->getAttributes(), $timestamps))->all(),
            ],
        ];

        $revisions = array_map(fn (array $state): string => hash('sha256', json_encode($state, JSON_THROW_ON_ERROR)), $sections);
        $revisions['all'] = hash('sha256', implode('', $revisions));

        return $revisions;
    }

    private function sectionFiles(array $files, string $section): array
    {
        return match ($section) {
            'documents' => Arr::where($files, fn ($file, $name) => in_array($name, [
                'bp_final_file_input', 'noa_award_file_input', 'sc_notarized_file_input', 'da_executed_file_input',
            ], true) || str_starts_with($name, DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX)),
            'lease-details' => Arr::only($files, ['lease_contract_file_input', 'tax_declaration_file_input', 'rpt_file_input', 'lease_site_plan_input', 'lease_pretermination_file_input']),
            'project-plan-billing' => Arr::where($files, fn ($file, $name) => str_starts_with($name, 'pp_')),
            default => [],
        };
    }

    private function persistEntry(Request $request, ?DealerApplication $dealerApplication): JsonResponse|RedirectResponse
    {
        // PHP can silently drop the last multipart files before validation.
        $expected = $request->header('X-Upload-Count');
        if ($expected !== null && $expected !== (string) count((array) $request->file('files', []))) {
            throw ValidationException::withMessages([
                'files' => 'Some attachments did not reach the server. No changes were saved. Check the upload limits before trying again.',
            ]);
        }

        if ($request->has('payload') && is_string($request->input('payload'))) {
            $decoded = json_decode($request->input('payload'), true);
            if (is_array($decoded)) {
                $request->merge($decoded);
            }
        }

        $facilityType = $request->input('facility_type');
        if (is_string($facilityType) && isset(self::LEGACY_FACILITY_TYPE_LABELS[$facilityType])) {
            $request->merge(['facility_type' => self::LEGACY_FACILITY_TYPE_LABELS[$facilityType]]);
        }

        $action = $request->input('submit_action', 'continue');
        $section = (string) $request->input('section', 'dealer-information');

        if (! in_array($action, ['draft', 'continue', 'progress'], true)) {
            $action = 'continue';
        }

        if (! array_key_exists($section, self::DRAFT_SECTION_FIELDS)) {
            $section = 'dealer-information';
        }

        if ($dealerApplication?->site?->isDealerClosed()) {
            abort_unless($section === 'lease-details', 403, 'This dealer is closed. Reopen it before changing its work.');
            $request->replace(Arr::only($request->all(), ['section', 'submit_action', 'section_revision', 'section_scope', 'lease']));
            $request->files->replace(['files' => $this->sectionFiles($request->file('files', []), 'lease-details')]);
        }

        $input = $request->all();
        $decisionOnly = $dealerApplication?->status === 'completed'
            && $section === 'lease-details'
            && $action === 'progress'
            && is_array($input['lease'] ?? null)
            && array_key_exists('renewal_intent', $input['lease'])
            && Arr::except($input['lease'], ['renewal_intent', 'renewal_duration_months', 'renewal_end_date', 'start_date', 'end_date', 'lease_contract_file', 'lease_revision', 'shared_lease_confirmed']) === []
            && Arr::except($input, ['payload', 'submit_action', 'section', 'section_scope', 'section_revision', 'lease', 'files']) === [];
        if ($dealerApplication && array_key_exists('section_revision', $input)) {
            $scope = $dealerApplication->status === 'completed' || ($input['section_scope'] ?? null) === 'all' ? 'all' : $section;
            $revision = $input['section_revision'];
            if (! is_string($revision) || ! hash_equals($this->sectionRevisions($dealerApplication)[$scope], $revision)) {
                return response()->json([
                    'message' => 'This entry changed after you opened it. Review the latest version before saving your edits.',
                ], 409);
            }

            if ($scope !== 'all') {
                $input = Arr::only($input, [...self::DRAFT_SECTION_FIELDS[$section], 'files']);
                if (is_array($input['files'] ?? null)) {
                    $input['files'] = $this->sectionFiles($input['files'], $section);
                }
            }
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
            'facility_classification' => [$requireDealerInfo ? 'required' : 'nullable', 'string', $classificationRule],
            'facility_type' => [$requireDealerInfo ? 'required' : 'nullable', 'string', $facilityTypeRule],
            'facility_hub' => [$requireDealerInfo ? 'required' : 'nullable', 'string', Rule::in(self::facilityHubOptions())],
            'property_tenure' => ['nullable', Rule::in([Site::TENURE_LEASED, Site::TENURE_OWNED])],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'documents' => ['nullable', 'array'],
            'corporate_dispatch_document_ids' => ['sometimes', 'array', 'list', 'size:4'],
            'corporate_dispatch_document_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'documents.business_plan' => ['sometimes', 'array'],
            'documents.notice_of_award' => ['sometimes', 'array'],
            'documents.secretary_certificate' => ['sometimes', 'array'],
            'documents.secretary_certificate.notarization_status' => ['sometimes', 'required', Rule::in(['pending_notarization', 'notarized'])],
            'documents.secretary_certificate.notarized_file' => ['nullable', 'string', 'max:255'],
            'documents.additional_documents' => ['sometimes', 'array', 'list'],
            'documents.additional_documents.*' => ['required', 'array:id,name,has_validity,has_document_number,validity,document_number,file_name'],
            'documents.additional_documents.*.id' => ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/', 'distinct'],
            'documents.additional_documents.*.name' => ['required', 'string', 'max:160'],
            'documents.additional_documents.*.has_validity' => ['required', 'boolean'],
            'documents.additional_documents.*.has_document_number' => ['required', 'boolean'],
            'documents.additional_documents.*.validity' => ['nullable', 'date_format:Y-m-d'],
            'documents.additional_documents.*.document_number' => ['nullable', 'string', 'max:100'],
            'documents.additional_documents.*.file_name' => ['nullable', 'string', 'max:255'],
            'lease' => ['nullable', 'array'],
            'lease.lease_source' => ['nullable', Rule::in(['new', 'existing'])],
            'lease.existing_lease_id' => ['nullable', 'integer', 'min:1'],
            'lease.address_verified' => ['nullable', 'boolean'],
            'lease.lease_revision' => ['nullable', 'string', 'size:64'],
            'lease.shared_lease_confirmed' => ['nullable', 'boolean'],
            'lease.replace_pending_lease' => ['nullable', 'boolean'],
            'lease.replace_shared_lease' => ['nullable', 'boolean'],
            'lease.renewal_intent' => ['nullable', Rule::in(['renew', 'extend', 'end'])],
            'lease.renewal_duration_months' => ['nullable', 'integer'],
            'lease.renewal_end_date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan' => ['nullable', 'array'],
            'status_changed_at' => ['sometimes', 'array:'.implode(',', array_keys(self::STATUS_DATES))],
            'status_changed_at.*' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z'],
            'files' => ['nullable', 'array'],
            'files.lease_contract_file_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.bp_final_file_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.sc_notarized_file_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.pp_certificate_of_completion_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.pp_building_permit_file_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.pp_occupancy_permit_file_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.pp_bid_comparison_input' => ['nullable', 'file', 'max:10240', 'mimes:pdf,xls,xlsx,doc,docx'],
            'files.pp_contractor_comparison_*' => ['nullable', 'file', 'max:10240', 'mimes:pdf,xls,xlsx,doc,docx'],
            'files.'.DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX.'*' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'files.*' => Rule::forEach(fn ($file, string $attribute) => preg_match('/^files\.pp_soa_(?:statement|voucher)_/', $attribute)
                ? ['file', 'max:10240', 'mimes:pdf,png,jpg,jpeg']
                : ['nullable', 'file', 'max:10240', 'mimes:'.$uploadMimes.match ($attribute) {
                    'files.pp_final_architectural_plan_input' => ',zip',
                    default => '',
                }]),
        ];
        foreach (array_keys(self::engineeringDisciplines()) as $key) {
            $rules["files.pp_discipline_{$key}_file"] = ['nullable', 'file', 'max:10240', 'mimes:pdf,dwg,dxf,png,jpg,jpeg'];
        }

        $propertySectionLabel = ($input['property_tenure'] ?? $dealerApplication?->site?->property_tenure) === Site::TENURE_OWNED ? 'Site Details' : 'Lease Documents';
        $messages = [
            'project_plan.retention_percentage.*' => 'Enter a percentage from 0.01 to 100 with up to two decimal places.',
            'project_plan.contractors.*.total_contract_cost.regex' => 'Enter a non-negative Total Project Cost with up to 12 whole digits and two decimal places.',
            'project_plan.contractors.*.total_contract_cost.numeric' => 'Enter a numeric Total Project Cost.',
            'company_name.required' => 'Please select a registered company or register a new one.',
            'dealer_name.required' => 'Proposed Dealer Name is required before continuing.',
            'facility_classification.required' => 'Please select a Facility Classification.',
            'facility_type.required' => 'Please select a Facility Type.',
            'facility_hub.required' => 'Please select a Facility Hub.',
            'lease.renewal_duration_months.required' => 'Enter the proposed duration in months.',
            'lease.renewal_duration_months.integer' => 'Enter a whole number of months.',
            'lease.renewal_duration_months.between' => 'Enter a positive duration in months.',
            'lease.site_address.required' => "Site Address is required before saving {$propertySectionLabel}.",
            'lease.lot_area.required' => "Total Lot Area (sqm) is required before saving {$propertySectionLabel}.",
            'lease.lot_area.numeric' => 'Total Lot Area must be a valid number.',
            'lease.lot_area.gt' => 'Total Lot Area must be greater than zero.',
            'lease.city.required' => "City / Municipality is required before saving {$propertySectionLabel}.",
            'lease.region.required' => 'Please select a Region.',
            'lease.region.in' => 'Please select a valid Region.',
            'lease.start_date.required' => 'Lease Start Date is required before saving Lease Documents.',
            'lease.start_date.date_format' => 'Enter a valid Lease Start Date.',
            'lease.end_date.required' => 'Lease End Date is required before saving Lease Documents.',
            'lease.end_date.date_format' => 'Enter a valid Lease End Date.',
            'lease.end_date.after' => 'Lease End Date must be after the Lease Start Date.',
            'lease.monthly_rent.required' => 'Starting Monthly Rent (PHP) is required before saving Lease Documents.',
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

        $validated = validator($input, $rules, $messages)->validate();
        validator($validated, [
            'project_plan.bid_comparison_file' => ['nullable', 'string', 'max:255'],
            'project_plan.building_permit_file' => ['nullable', 'string', 'max:255'],
            'project_plan.occupancy_permit_file' => ['nullable', 'string', 'max:255'],
            'project_plan.retention_percentage' => ['nullable', 'numeric', 'between:0.01,100', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'project_plan.contractors' => ['sometimes', 'array', 'list'],
            'project_plan.contractors.*' => ['array'],
            'project_plan.contractors.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'project_plan.contractors.*.name' => ['nullable', 'string', 'max:255'],
            'project_plan.contractors.*.inspection_report_file' => ['nullable', 'string', 'max:255'],
            'project_plan.contractors.*.proposal_file' => ['nullable', 'string', 'max:255'],
            'project_plan.contractors.*.bid_comparison_file' => ['nullable', 'string', 'max:255'],
            'project_plan.contractors.*.total_contract_cost' => ['nullable', 'numeric', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'project_plan.soas' => ['sometimes', 'array', 'list'],
            'project_plan.soas.*' => ['array:date,amount,paid,voucher,statement,source_index,is_retention'],
            'project_plan.soas.*.is_retention' => ['sometimes', 'boolean'],
            'project_plan.soas.*.source_index' => ['nullable', 'integer', 'min:0'],
            'project_plan.soas.*.date' => ['nullable', 'date_format:Y-m-d'],
            'project_plan.soas.*.amount' => ['nullable', 'numeric', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'project_plan.soas.*.paid' => ['nullable', 'numeric', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'project_plan.soas.*.voucher' => ['nullable', 'string', 'max:255'],
            'project_plan.soas.*.statement' => ['nullable', 'string', 'max:255'],
        ], $messages)->validate();

        $existingDraft = $dealerApplication
            ? $this->persistence->toFormState($dealerApplication, includeRenewalDraft: true)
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
            $identityErrors['company_name'] = $dealerApplication
                ? 'Select a company in Dealer Information to start the other sections.'
                : 'Select a company in Dealer Information before saving this dealer.';
        }
        if ($dealerName === '') {
            $identityErrors['dealer_name'] = $dealerApplication
                ? 'Enter the dealer name in Dealer Information to start the other sections.'
                : 'Enter a dealer name in Dealer Information before saving this dealer.';
        }
        $hasDealerIdentity = $identityErrors === [];
        $uploadedFiles = $validated['files'] ?? [];
        if (! $hasDealerIdentity && (! $dealerApplication || $section !== 'dealer-information' || $uploadedFiles !== [])) {
            throw ValidationException::withMessages($identityErrors);
        }

        $facilityClassification = trim((string) ($validated['facility_classification'] ?? $existingDraft['facility_classification'] ?? ''));
        $propertyTenure = ($section === 'dealer-information' || ($input['section_scope'] ?? null) === 'all')
            ? ($validated['property_tenure'] ?? $existingDraft['property_tenure'] ?? Site::TENURE_LEASED)
            : ($existingDraft['property_tenure'] ?? Site::TENURE_LEASED);
        $requireLeaseTerms = $requireLeaseDetails && $propertyTenure !== Site::TENURE_OWNED;
        $facilityType = trim((string) ($validated['facility_type'] ?? $existingDraft['facility_type'] ?? ''));
        $facilityHub = array_key_exists('facility_hub', $validated)
            ? trim((string) $validated['facility_hub'])
            : (string) ($existingDraft['facility_hub'] ?? '');
        $remarks = array_key_exists('remarks', $validated)
            ? trim((string) $validated['remarks'])
            : (string) ($existingDraft['remarks'] ?? '');

        $previousDocuments = array_replace_recursive(
            self::defaultDocumentsState(),
            $this->normalizeDocumentStatuses(is_array($existingDraft['documents'] ?? null) ? $existingDraft['documents'] : [])
        );
        // Dealer Information can be saved as a partial draft before any other section can change.
        $documentsState = $hasDealerIdentity
            ? array_replace_recursive($previousDocuments, $this->normalizeDocumentStatuses($input['documents'] ?? []))
            : $previousDocuments;
        $documentsState['additional_documents'] = $hasDealerIdentity ? ($validated['documents']['additional_documents'] ?? []) : [];
        $additionalInputIds = array_map(
            fn (array $document): string => DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX.$document['id'],
            $documentsState['additional_documents'],
        );
        foreach (array_keys($uploadedFiles) as $inputId) {
            if (str_starts_with($inputId, DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX) && ! in_array($inputId, $additionalInputIds, true)) {
                throw ValidationException::withMessages(['files.'.$inputId => 'Add the document row before attaching a file.']);
            }
        }
        foreach ([
            'business_plan' => ['final_plan_file', 'bp_final_file_input', ''],
            'notice_of_award' => ['award_file', 'noa_award_file_input', 'pending'],
        ] as $group => [$fileField, $inputId, $pending]) {
            $incoming = $input['documents'][$group] ?? [];
            $upload = $uploadedFiles[$inputId] ?? null;
            if ($group === 'business_plan' && $upload) {
                $facilityType = trim((string) ($validated['facility_type'] ?? $existingDraft['facility_type'] ?? ''));
                $facilityHub = trim((string) ($validated['facility_hub'] ?? $existingDraft['facility_hub'] ?? ''));
                $isLegacyCompletedHub = $dealerApplication?->status === 'completed' && trim((string) ($existingDraft['facility_hub'] ?? '')) === '';
                if (! $hasDealerIdentity || $facilityClassification === '' || $facilityType === '' || ($facilityHub === '' && ! $isLegacyCompletedHub)) {
                    throw ValidationException::withMessages([
                        'files.bp_final_file_input' => 'Please complete the required fields in Dealer Information before uploading the Business Plan.',
                    ]);
                }
            }
            $fileName = $this->projectEvidenceName($incoming, $fileField, $previousDocuments[$group][$fileField], $upload);
            $documentsState[$group][$fileField] = $fileName;
            if ($upload) {
                $documentsState[$group]['status'] = $incoming['status'] ?? $pending;
            }
            if (blank($fileName) && ($group === 'notice_of_award' || $documentsState[$group]['status'] === 'approved'
                || filled($previousDocuments[$group][$fileField]))) {
                $documentsState[$group]['status'] = $pending;
            }
        }
        $certificateUpload = $uploadedFiles['sc_notarized_file_input'] ?? null;
        $previousCertificateName = $previousDocuments['secretary_certificate']['notarized_file'];
        $documentsState['secretary_certificate']['notarized_file'] = $certificateUpload?->getClientOriginalName()
            ?? (string) $documentsState['secretary_certificate']['notarized_file'];
        if ($certificateUpload && ! isset($validated['documents']['secretary_certificate']['notarization_status'])) {
            $documentsState['secretary_certificate']['notarization_status'] = 'notarized';
        }
        if ($agreementUpload = $uploadedFiles['da_executed_file_input'] ?? null) {
            $documentsState['dealer_agreement']['executed_file'] = $agreementUpload->getClientOriginalName();
            $documentsState['dealer_agreement']['status'] = 'executed';
        }

        // The package belongs to the selected legal company. File selections already
        // recorded for a different applicant cannot carry over to this application.
        $applicantChanged = $dealerApplication && (string) $dealerApplication->site->company_id !== (string) $company?->id;
        if ($applicantChanged) {
            if ($certificateUpload || $agreementUpload) {
                throw ValidationException::withMessages(['company_name' => 'Save the new company before uploading its Secretary Certificate or Dealer Agreement.']);
            }
            $documentsState = array_replace($documentsState, Arr::only(self::defaultDocumentsState(), [
                'secretary_certificate', 'other_documents', 'dealer_agreement',
            ]));
        } else {
            foreach (['selected_fs_id', 'selected_vat_id', 'selected_sec_id', 'selected_gis_id'] as $key) {
                $documentsState['other_documents'][$key] = $previousDocuments['other_documents'][$key] ?? '';
            }
        }

        $previousLease = array_replace(
            self::defaultLeaseState(),
            is_array($existingDraft['lease'] ?? null) ? $existingDraft['lease'] : []
        );
        $incomingLease = $hasDealerIdentity ? ($input['lease'] ?? []) : [];
        $replaceSharedLease = filter_var($incomingLease['replace_shared_lease'] ?? false, FILTER_VALIDATE_BOOL);
        if ($replaceSharedLease && ($action !== 'continue' || $section !== 'lease-details' || ! $dealerApplication
            || ($incomingLease['lease_source'] ?? 'new') !== 'new' || $propertyTenure === Site::TENURE_OWNED)) {
            throw ValidationException::withMessages(['lease.lease_source' => 'Use Save Changes in Lease Documents to create a separate lease.']);
        }
        if ($propertyTenure === Site::TENURE_OWNED && ($incomingLease['lease_source'] ?? 'new') === 'existing') {
            throw ValidationException::withMessages(['lease.lease_source' => 'An owned property cannot use an existing lease.']);
        }
        if (($incomingLease['lease_source'] ?? 'new') === 'existing' && array_intersect(array_keys($uploadedFiles), ['lease_contract_file_input', 'tax_declaration_file_input', 'rpt_file_input', 'lease_site_plan_input', 'lease_pretermination_file_input'])) {
            throw ValidationException::withMessages(['lease.lease_source' => 'Save the link before changing shared lease documents.']);
        }
        $leaseState = [];
        foreach (self::defaultLeaseState() as $key => $default) {
            $rawValue = array_key_exists($key, $incomingLease) ? $incomingLease[$key] : ($replaceSharedLease ? $default : ($previousLease[$key] ?? $default));
            $leaseState[$key] = trim((string) ($rawValue ?? ''));
        }
        foreach (['lease_source', 'existing_lease_id', 'address_verified', 'lease_revision', 'shared_lease_confirmed', 'replace_pending_lease'] as $metadataKey) {
            if (array_key_exists($metadataKey, $incomingLease)) {
                $leaseState[$metadataKey] = $incomingLease[$metadataKey];
            }
        }
        $leaseState['replace_shared_lease'] = $replaceSharedLease;

        if (($incomingLease['lease_source'] ?? 'new') === 'existing') {
            if ($facilityHub !== (string) $dealerApplication?->site?->facility_hub) {
                throw ValidationException::withMessages(['lease.existing_lease_id' => 'Save the facility hub before selecting a shared lease.']);
            }
            $selectedLease = $this->linkedLeases->resolve(
                $request->user(), $dealerApplication?->site ?? throw ValidationException::withMessages(['lease.existing_lease_id' => 'Save dealer information before selecting a shared lease.']),
                (int) ($incomingLease['existing_lease_id'] ?? 0), (string) ($incomingLease['lease_revision'] ?? ''),
                filter_var($incomingLease['address_verified'] ?? false, FILTER_VALIDATE_BOOL),
            );
            $leaseState = array_replace($leaseState, [
                'site_address' => $selectedLease->site_address, 'lot_area' => (string) $selectedLease->lot_area,
                'city' => $selectedLease->city, 'region' => $selectedLease->region,
                'start_date' => $selectedLease->start_date?->toDateString(), 'end_date' => $selectedLease->end_date?->toDateString(),
                'monthly_rent' => (string) $selectedLease->monthly_rent, 'annual_escalation' => (string) $selectedLease->annual_escalation,
                'escalation_start_date' => $selectedLease->escalation_start_date?->toDateString(),
                'pretermination_date' => $selectedLease->pretermination_date?->toDateString(),
                'pretermination_file' => $selectedLease->preterminationFile?->original_file_name ?? '',
                'lease_contract_file' => $selectedLease->leaseContractFile?->original_file_name ?? '',
                'tax_declaration_file' => $selectedLease->taxDeclarationFile?->original_file_name ?? '',
                'rpt_file' => $selectedLease->rptFile?->original_file_name ?? '',
                'site_plan_file' => $selectedLease->sitePlanFile?->original_file_name ?? '',
                'lease_source' => 'existing', 'existing_lease_id' => $selectedLease->id,
                'address_verified' => true, 'lease_revision' => $incomingLease['lease_revision'],
            ]);
        } else {
            $leaseState['lease_source'] = 'new';
        }

        // Missing stored files block completion without discarding their references on unrelated saves.
        $leaseRecord = $selectedLease ?? $dealerApplication?->site?->lease;
        $leaseState['primary_documents_available'] = true;
        foreach (['lease_contract_file', 'tax_declaration_file', 'rpt_file'] as $field) {
            $upload = $uploadedFiles[$field.'_input'] ?? null;
            if ($leaseState['lease_source'] === 'new') {
                $leaseState[$field] = $this->projectEvidenceName(
                    $incomingLease, $field, $replaceSharedLease ? '' : $previousLease[$field], $upload
                );
            }
            if ($upload || ($field === 'lease_contract_file' && $propertyTenure === Site::TENURE_OWNED)) {
                continue;
            }
            $path = $leaseRecord?->{Str::camel($field)}?->file_path;
            if (blank($path) || ! Storage::disk('local')->fileExists($path)) {
                $leaseState['primary_documents_available'] = false;
            }
        }

        if (array_key_exists('renewal_intent', $incomingLease) && ! array_key_exists('renewal_end_date', $incomingLease)) {
            $leaseState['renewal_end_date'] = '';
        }
        if (($incomingLease['renewal_intent'] ?? '') === 'renew' && isset($uploadedFiles['lease_contract_file_input'])
            && $previousLease['start_date'] !== $leaseState['start_date'] && ! array_key_exists('pretermination_date', $incomingLease)) {
            $leaseState['pretermination_date'] = '';
            $leaseState['pretermination_file'] = '';
        }
        if (($previousLease['end_date'] !== $leaseState['end_date'] || $previousLease['pretermination_date'] !== $leaseState['pretermination_date'])
            && ! array_key_exists('renewal_intent', $incomingLease)) {
            $leaseState['renewal_intent'] = '';
        }
        if (! in_array($leaseState['renewal_intent'], ['renew', 'extend'], true)) {
            $leaseState['renewal_duration_months'] = '';
            $leaseState['renewal_end_date'] = '';
        }

        $incomingProjectPlan = $hasDealerIdentity ? ($validated['project_plan'] ?? []) : [];
        $savedProjectPlan = $existingDraft['project_plan'] ?? [];
        $projectPlanState = $this->normalizeProjectPlanState(
            $savedProjectPlan,
            $incomingProjectPlan,
            $uploadedFiles,
        );
        $previousProjectPlan = $this->normalizeProjectPlanState($savedProjectPlan);
        // Completed entries use the project section to submit the entire form.
        $projectChanged = $projectPlanState !== $previousProjectPlan
            || $this->sectionFiles($uploadedFiles, 'project-plan-billing') !== [];
        $leaseFields = array_intersect_key(self::defaultLeaseState(), $incomingLease);
        $leaseChanged = $section === 'lease-details'
            || $leaseState['lease_source'] === 'existing'
            || array_intersect_key($leaseState, $leaseFields) !== array_intersect_key($previousLease, $leaseFields)
            || $this->sectionFiles($uploadedFiles, 'lease-details') !== [];
        $projectSectionSave = $section === 'project-plan-billing' && ($input['section_scope'] ?? null) !== 'all';
        if ($leaseChanged || $projectChanged || $projectSectionSave) {
            $award = $documentsState['notice_of_award'];
            if ($award['status'] !== 'signed_and_notarized' || blank($award['award_file'])
                || (! isset($uploadedFiles['noa_award_file_input']) && ! $dealerApplication?->hasUploadedNoticeOfAward())) {
                throw ValidationException::withMessages([
                    'documents.notice_of_award.award_file' => 'Upload the Notice of Award and check the confirmation before editing Lease Documents or Project Plan.',
                ]);
            }
            $plan = $documentsState['business_plan'];
            if ($plan['status'] !== 'approved' || blank($plan['final_plan_file'])
                || (! isset($uploadedFiles['bp_final_file_input']) && ! $dealerApplication?->hasUploadedBusinessPlan())) {
                throw ValidationException::withMessages([
                    'documents.business_plan.final_plan_file' => 'Upload and confirm the approved Business Plan before editing Lease Documents or Project Plan.',
                ]);
            }
        }
        $leaseEnd = $dealerApplication?->site?->lease?->applicableEndDate();
        $leaseExpired = $dealerApplication?->site?->property_tenure !== Site::TENURE_OWNED
            && $leaseEnd && $leaseEnd->toDateString() < now(config('compliance.sla.timezone', 'Asia/Manila'))->toDateString();
        if ($leaseExpired && $projectChanged) {
            throw ValidationException::withMessages(['project_plan' => 'The lease has expired. Update or renew the lease before changing project work.']);
        }
        if (! array_any($projectPlanState['soas'], self::soaHasDetails(...))) {
            $projectPlanState['soas'] = [];
        }

        $sectionValidator = validator([
            'documents' => $documentsState,
            'lease' => $leaseState,
            'project_plan' => $projectPlanState,
        ], [
            'documents.business_plan.status' => ['nullable', Rule::in(['submitted', 'revise', 'approved'])],
            'documents.notice_of_award' => ['required', 'array:status,date,award_file'],
            'documents.notice_of_award.status' => ['required', Rule::in(['pending', 'signed_and_notarized'])],
            'documents.notice_of_award.award_file' => ['nullable', 'string', 'max:255'],
            'documents.other_documents.dispatched' => ['required', Rule::in(['yes', 'not_yet'])],
            'documents.dealer_agreement.status' => ['required', Rule::in(['pending', 'executed'])],
            'lease.lease_contract_file' => ['nullable', 'string', 'max:255'],
            'lease.tax_declaration_file' => ['nullable', 'string', 'max:255'],
            'lease.rpt_file' => ['nullable', 'string', 'max:255'],
            'lease.site_plan_file' => ['nullable', 'string', 'max:255'],
            'lease.pretermination_file' => ['nullable', 'string', 'max:255'],
            'lease.pretermination_date' => ['nullable', 'date_format:Y-m-d'],
            'lease.site_address' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', 'max:500'],
            'lease.lot_area' => [$requireLeaseDetails ? 'required' : 'nullable', 'numeric', 'gt:0'],
            'lease.city' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', 'max:120'],
            'lease.region' => [$requireLeaseDetails ? 'required' : 'nullable', 'string', $regionRule],
            'lease.renewal_intent' => ['nullable', Rule::in(['renew', 'extend', 'end'])],
            'lease.renewal_duration_months' => [Rule::requiredIf(array_key_exists('renewal_intent', $incomingLease) && in_array($leaseState['renewal_intent'], ['renew', 'extend'], true) && blank($leaseState['renewal_end_date'])), 'nullable', 'integer', 'between:1,2147483647'],
            'lease.renewal_end_date' => ['nullable', 'date_format:Y-m-d'],
            'lease.start_date' => [$requireLeaseTerms ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'lease.end_date' => array_values(array_filter([
                $requireLeaseTerms ? 'required' : 'nullable',
                'date_format:Y-m-d',
                ($requireLeaseTerms || ($leaseState['start_date'] !== '' && $leaseState['end_date'] !== '')) ? 'after:lease.start_date' : null,
            ])),
            'lease.monthly_rent' => [$requireLeaseTerms ? 'required' : 'nullable', 'numeric', 'gt:0'],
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

        $sectionValidator->after(function ($validator) use ($leaseState): void {
            $mappedRegion = PhilippineLocationPresets::mappedRegionForCity($leaseState['city'] ?? null);
            if ($mappedRegion !== null && filled($leaseState['region'] ?? null) && $leaseState['region'] !== $mappedRegion) {
                $canonicalCity = PhilippineLocationPresets::canonicalCityName($leaseState['city']) ?? $leaseState['city'];
                $validator->errors()->add('lease.region', "{$canonicalCity} belongs to {$mappedRegion}. Select the matching region.");
            }
        });

        $leaseDateFields = array_flip(['start_date', 'end_date', 'escalation_start_date', 'pretermination_date']);
        $leaseDatesChanged = array_intersect_key($leaseState, $leaseDateFields) !== array_intersect_key($previousLease, $leaseDateFields);
        if ($section === 'lease-details' || $leaseDatesChanged) {
            $sectionValidator->after(function ($validator) use ($leaseState, $uploadedFiles): void {
                if (filled($leaseState['escalation_start_date']) && (blank($leaseState['start_date']) || blank($leaseState['end_date']))) {
                    $validator->errors()->add('lease.escalation_start_date', 'Enter lease start and end dates before setting an escalation date.');
                }
                if ((filled($leaseState['pretermination_date']) || filled($leaseState['pretermination_file']) || isset($uploadedFiles['lease_pretermination_file_input'])) && (blank($leaseState['start_date']) || blank($leaseState['end_date']))) {
                    $validator->errors()->add('lease.pretermination_date', 'Enter lease start and end dates before adding pre-termination details.');
                } elseif (filled($leaseState['pretermination_date']) && ($leaseState['pretermination_date'] <= $leaseState['start_date']
                    || $leaseState['pretermination_date'] > $leaseState['end_date'])) {
                    $validator->errors()->add('lease.pretermination_date', 'Choose a date after the lease start and on or before the lease end.');
                }
            });
        }

        if (filled($incomingLease['renewal_intent'] ?? null)) {
            $sectionValidator->after(function ($validator) use ($leaseState, $dealerApplication): void {
                if ($validator->errors()->has('lease.end_date')) {
                    return;
                }
                $expiry = $dealerApplication?->site->lease?->applicableEndDate()?->toDateString() ?? $leaseState['end_date'];
                $today = CarbonImmutable::today(config('compliance.sla.timezone'));
                if ($expiry === '' || $today->lt(CarbonImmutable::parse($expiry, $today->timezone)->subMonthsNoOverflow(12))) {
                    $validator->errors()->add('lease.renewal_intent', 'Record a decision from 12 months before the lease end date.');
                }
                if ($expiry !== '' && filled($leaseState['renewal_end_date'] ?? null)
                    && $leaseState['renewal_end_date'] <= $expiry) {
                    $validator->errors()->add('lease.renewal_end_date', 'Choose an end date after the current lease expiry.');
                }
                if ($expiry !== '' && ! $validator->errors()->has('lease.renewal_end_date')
                    && ! $validator->errors()->has('lease.renewal_duration_months')
                    && filled($leaseState['renewal_end_date'] ?? null)
                    && filled($leaseState['renewal_duration_months'] ?? null)
                    && ((int) $leaseState['renewal_duration_months'] > 120000
                        || CarbonImmutable::parse($expiry)->addMonthsNoOverflow((int) $leaseState['renewal_duration_months'])->toDateString() !== $leaseState['renewal_end_date'])) {
                    $validator->errors()->add('lease.renewal_duration_months', 'The duration and end date must match.');
                }
            });
        }

        $validateBidding = $projectSectionSave
            || $projectPlanState['contractors'] !== $previousProjectPlan['contractors']
            || $projectPlanState['bid_comparison_file'] !== $previousProjectPlan['bid_comparison_file'];
        $architecturalFileAdded = isset($uploadedFiles['pp_final_architectural_plan_input'])
            || (filled($incomingProjectPlan['final_architectural_plan_file'] ?? null)
                && $incomingProjectPlan['final_architectural_plan_file'] !== ($savedProjectPlan['final_architectural_plan_file'] ?? ''));
        $validateProjectGates = $projectSectionSave || $projectChanged;
        $sectionValidator->after(function ($v) use ($validateProjectGates, $documentsState, $previousDocuments, $certificateUpload, $previousCertificateName, $requireProjectPlan, $validateBidding, $projectPlanState, $incomingProjectPlan, $uploadedFiles, $architecturalFileAdded): void {
            $soas = $projectPlanState['soas'];
            $contractors = $projectPlanState['contractors'];
            $awardedContractors = array_filter($contractors, fn (array $row) => $row['awarded'] === 'yes');
            if (isset($uploadedFiles['pp_bid_comparison_input'])) {
                $complete = array_filter($contractors, fn ($row) => filled($row['name'])
                    && filled($row['inspection_report_file']) && filled($row['proposal_file']));
                if (count($complete) < 2) {
                    $v->errors()->add('files.pp_bid_comparison_input', 'Complete the name, Site Occular Report and Bid Proposal for at least two contractors.');
                }
            }
            foreach (array_keys($uploadedFiles) as $inputId) {
                if (preg_match('/^pp_soa_(?:statement|voucher)_(.*)$/D', $inputId, $match) && ! isset($soas[$match[1]])) {
                    $v->errors()->add('files.'.$inputId, 'Add the SOA row before attaching a file.');
                }
                if (preg_match('/^pp_contractor_(?:inspection|proposal)_(.*)$/D', $inputId, $match) && ! isset($contractors[$match[1]])) {
                    $v->errors()->add('files.'.$inputId, 'Add the contractor before attaching a file.');
                }
            }
            $soaErrors = $this->soaBillingErrors($projectPlanState);
            foreach ($soaErrors as $field => $message) {
                $v->errors()->add($field, $message);
            }
            $constructionStarted = in_array($projectPlanState['project_status'], ['under_construction', 'completed', 'turned_over'], true);
            if ($validateBidding) {
                if ($awardedContractors !== [] && ! $this->hasBidComparison($contractors, $projectPlanState)) {
                    $v->errors()->add('project_plan.bid_comparison_file', 'Upload the Bid Comparison Report before awarding a contractor when there are multiple bidders.');
                }
                foreach ($this->biddingErrors($contractors, $requireProjectPlan && $constructionStarted) as $field => $message) {
                    $v->errors()->add($field, $message);
                }
            }
            $requiredPermits = $requireProjectPlan && $constructionStarted ? ['building'] : [];
            foreach ($this->projectPermitErrors($projectPlanState, $incomingProjectPlan, $requiredPermits) as $field => $message) {
                $v->errors()->add($field, $message);
            }

            $plan = $documentsState['business_plan'];
            $award = $documentsState['notice_of_award'];
            $planConfirmed = $plan['status'] === 'approved' && filled($plan['final_plan_file']);
            $confirmingAward = $award['status'] === 'signed_and_notarized' && $award['status'] !== $previousDocuments['notice_of_award']['status'];
            if (! $planConfirmed && (isset($uploadedFiles['noa_award_file_input']) || $confirmingAward)) {
                $v->errors()->add('documents.notice_of_award.award_file', 'Upload and confirm the approved Business Plan before adding or confirming the Notice of Award.');
            }
            if (! $planConfirmed || $award['status'] !== 'signed_and_notarized' || blank($award['award_file'])) {
                $message = 'Upload and confirm the Notice of Award to unlock the remaining documents.';
                if ($certificateUpload) {
                    $v->errors()->add('files.sc_notarized_file_input', $message);
                }
                if ($documentsState['other_documents']['dispatched'] === 'yes' && $previousDocuments['other_documents']['dispatched'] !== 'yes') {
                    $v->errors()->add('documents.other_documents.dispatched', $message);
                }
            }

            $secCert = $documentsState['secretary_certificate'];
            $hasCertificateName = filled($secCert['notarized_file']);
            if (($hasCertificateName && $secCert['notarized_file'] !== $previousCertificateName && ! $certificateUpload)
                || ($secCert['notarization_status'] === 'notarized' && ! $hasCertificateName)) {
                $v->errors()->add('documents.secretary_certificate.notarized_file', 'Attach a PDF, PNG, or JPEG of the Secretary Certificate.');
            }

            if (isset($uploadedFiles['pp_certificate_of_completion_input']) && ! $this->canUploadCompletionCertificate($projectPlanState)) {
                $v->errors()->add('files.pp_certificate_of_completion_input', 'Complete the required Project Plan fields before uploading the Certificate of Completion.');
            }

            if ($architecturalFileAdded && ! in_array($projectPlanState['architectural_approval_status'], self::APPROVED_ARCHITECTURAL_DESIGN_STATUSES, true)) {
                $v->errors()->add('files.pp_final_architectural_plan_input', 'Confirm that the architectural design is final and approved.');
            }

            if ($validateProjectGates) {
                if (self::isOcularInspectionCompleted($projectPlanState['ocular_inspection_status']) && blank($projectPlanState['ocular_inspection_report_file'])) {
                    $v->errors()->add('files.pp_ocular_inspection_report_input', 'Upload the Site Occular report before confirming the inspection.');
                }
                if (in_array($projectPlanState['architectural_approval_status'], self::APPROVED_ARCHITECTURAL_DESIGN_STATUSES, true)
                    && blank($projectPlanState['final_architectural_plan_file'])) {
                    $v->errors()->add('files.pp_final_architectural_plan_input', 'Upload the Architectural Design before confirming approval.');
                }
                $turnover = $projectPlanState['turnover_date'];
                $hasProjectDates = filled($projectPlanState['start_date']) && filled($projectPlanState['actual_end_date']);
                if (filled($turnover) && ! $hasProjectDates) {
                    $v->errors()->add('project_plan.turnover_date', 'Enter the Project Start Date and Project End Date before recording turnover.');
                }
                if ($projectPlanState['punch_list_resolved']) {
                    $cost = count($awardedContractors) === 1 ? ($awardedContractors[array_key_first($awardedContractors)]['total_contract_cost'] ?? 0) : 0;
                    $costCents = (int) round((float) $cost * 100);
                    $retention = SiteProjectPlan::retentionCents($costCents, $projectPlanState['retention_percentage']);
                    if (! $hasProjectDates || blank($turnover) || $turnover < $projectPlanState['actual_end_date']
                        || ! $this->hasCompleteProjectBidAward($projectPlanState) || $soaErrors !== []
                        || ($costCents > $retention && $soas === [])) {
                        $v->errors()->add('project_plan.punch_list_resolved', 'Complete Bidding and SOA, and enter the Project Turnover Date before confirming the punch list.');
                    }
                }
            }

            if (! $requireProjectPlan) {
                return;
            }

            if ($projectPlanState['revised_target_date'] !== '' && $projectPlanState['target_revision_reason'] === '') {
                $v->errors()->add('project_plan.target_revision_reason', 'Provide a reason whenever revising the target turnover date.');
            }

            if (count($awardedContractors) === 1) {
                $winnerIndex = array_key_first($awardedContractors);
                $winner = $awardedContractors[$winnerIndex];
                if (blank($winner['total_contract_cost'] ?? null)) {
                    $v->errors()->add("project_plan.contractors.{$winnerIndex}.total_contract_cost", 'Enter the Total Project Cost.');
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
            $reconfirmedUpload = ($group === 'business_plan' && $status === 'approved' && isset($uploadedFiles['bp_final_file_input']))
                || ($group === 'notice_of_award' && $status === 'signed_and_notarized' && isset($uploadedFiles['noa_award_file_input']));
            if ($status === $fields['empty'] || ($group === 'secretary_certificate' && blank($documentsState[$group]['notarized_file']))) {
                $date = '';
            } elseif ($reconfirmedUpload || $status !== $previousDocuments[$group][$fields['status']]) {
                $event = $validated['status_changed_at'][$group] ?? null;
                $changedAt = $event ? Carbon::parse($event)->setTimezone($timezone) : $savedMoment;
                $date = $changedAt->min($savedMoment)->toDateString();
            }
            $documentsState[$group][$fields['date']] = $date;
            $documentDates[$group] = $date;
        }

        $recordingDispatch = $documentsState['other_documents']['dispatched'] === 'yes'
            && $previousDocuments['other_documents']['dispatched'] !== 'yes';
        if ($recordingDispatch && $dealerApplication && $company) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
        }
        $companyDocs = $this->persistence->corporateDocumentsForApplicant($company, $dealerApplication?->site);
        $agreement = $documentsState['dealer_agreement'];
        $certificatePath = $dealerApplication?->site->files
            ->where('context', 'sc_notarized_file_input')
            ->firstWhere('id', $dealerApplication->sec_cert_file_id)?->file_path;
        $hasAuthorization = $certificateUpload || (filled($certificatePath) && Storage::disk('local')->fileExists($certificatePath));
        if (! $applicantChanged && ($agreementUpload || Arr::only($agreement, ['status', 'executed_file']) !== Arr::only($previousDocuments['dealer_agreement'], ['status', 'executed_file']))) {
            if (! $this->persistence->canEditDealerAgreement($documentsState, $companyDocs)
                || ! $hasAuthorization) {
                throw ValidationException::withMessages([
                    'files.da_executed_file_input' => 'Complete the documents above and confirm submission to the distributor to unlock the Dealer Agreement.',
                ]);
            }
            if (! $agreementUpload && (($agreement['status'] === 'executed' && blank($agreement['executed_file']))
                || (filled($agreement['executed_file']) && $agreement['executed_file'] !== $previousDocuments['dealer_agreement']['executed_file']))) {
                throw ValidationException::withMessages(['files.da_executed_file_input' => 'Attach the signed and notarized Dealer Agreement.']);
            }
        }
        $dispatchEvidence = null;
        if ($recordingDispatch && $this->persistence->missingCompanyDocuments($companyDocs) === []) {
            if (! $hasAuthorization || $documentsState['secretary_certificate']['notarization_status'] !== 'notarized'
                || blank($documentsState['secretary_certificate']['notarized_file'])) {
                throw ValidationException::withMessages([
                    'documents.other_documents.dispatched' => 'Upload the signed and notarized Secretary Certificate or Board Resolution for this company before confirming submission.',
                ]);
            }
            $expectedIds = $validated['corporate_dispatch_document_ids'] ?? null;
            $currentIds = array_column($companyDocs, 'id');
            if ($expectedIds !== null && (array_diff($expectedIds, $currentIds) !== [] || array_diff($currentIds, $expectedIds) !== [])) {
                return response()->json(['message' => 'The company documents changed. Reload the current files before confirming dispatch.'], 409);
            }
            $dispatchEvidence = [
                'company_id' => $company->id,
                'company_name' => $company->legal_name,
                'dispatched_date' => $documentsState['other_documents']['dispatched_date'],
                'documents' => array_map(fn (array $doc) => Arr::only($doc, ['id', 'type', 'title', 'file_name', 'version_number']), $companyDocs),
            ];
            foreach ($companyDocs as $doc) {
                $documentsState['other_documents'][DealerApplication::DISPATCH_DOCUMENT_FIELDS[$doc['type']]] = $doc['id'];
            }
        } elseif ($recordingDispatch && isset($validated['corporate_dispatch_document_ids'])) {
            return response()->json(['message' => 'The company documents changed. Reload the current files before confirming dispatch.'], 409);
        } elseif ($recordingDispatch) {
            throw ValidationException::withMessages([
                'documents.other_documents.dispatched' => 'Upload all four company documents before confirming submission to the distributor.',
            ]);
        }
        $totalSteps = count(self::availableSteps());
        $savedAt = now(config('compliance.sla.timezone', 'Asia/Manila'))->format('g:i A');

        $hadPendingRenewal = $dealerApplication?->site->lease?->renewal_draft !== null;
        $documentRequestDepartments = [];
        $previousApplicantEvidence = $applicantChanged ? $dealerApplication->only(['sec_cert_file_id', 'da_file_id']) : [];
        $previousTenure = (string) ($existingDraft['property_tenure'] ?? $dealerApplication?->site?->property_tenure ?? Site::TENURE_LEASED);
        $confirmTenureReset = filter_var($input['confirm_tenure_reset'] ?? false, FILTER_VALIDATE_BOOL)
            && $propertyTenure !== $previousTenure;
        $previousLease = $confirmTenureReset ? $dealerApplication?->site?->lease : null;
        if ($confirmTenureReset) {
            $leaseState = [
                'lease_source' => 'new',
                'existing_lease_id' => '',
                'address_verified' => false,
                'shared_lease_confirmed' => false,
                'lease_revision' => '',
                'linked_dealers' => [],
                'shared_lease_dealers' => [],
                'primary_documents_available' => true,
                'lease_contract_file' => '',
                'tax_declaration_file' => '',
                'rpt_file' => '',
                'site_address' => '',
                'lot_area' => '',
                'city' => '',
                'region' => '',
                'start_date' => '',
                'end_date' => '',
                'monthly_rent' => '',
                'annual_escalation' => '',
                'escalation_start_date' => '',
                'pretermination_date' => '',
                'pretermination_file' => '',
                'renewal_intent' => '',
                'renewal_duration_months' => '',
                'renewal_end_date' => '',
            ];
        }

        $savedApplication = $this->persistence->save(
            $dealerApplication,
            $company,
            [
                'dealer_name' => $dealerName,
                'property_tenure' => $propertyTenure,
                'facility_classification' => $facilityClassification,
                'facility_type' => $facilityType,
                ...Arr::only($validated, ['facility_hub']),
                'remarks' => $remarks,
                'requirements_complete' => $decisionOnly || $dealerApplication?->status === 'completed',
                'current_stage' => $dealerApplication?->current_stage ?? 'dealer-information',
                'documents' => $documentsState,
                'dispatch_evidence' => $dispatchEvidence,
                'lease' => $leaseState,
                // The completed form submits from Project Plan even when the lease changed.
                // Older combined requests have no section key. Persist their validated lease uploads too.
                'section' => $leaseChanged && (($input['section_scope'] ?? null) === 'all' || ! $request->has('section')) ? 'all' : $section,
                'lease_decision_submitted' => array_key_exists('renewal_intent', $incomingLease),
                'closed_lease_only' => $section === 'lease-details',
                'project_plan' => $projectPlanState,
            ],
            $uploadedFiles,
            $request->user(),
            onDocumentRequestsSent: static function (array $departments) use (&$documentRequestDepartments): void {
                $documentRequestDepartments = $departments;
            },
        );

        $tenureChanged = $propertyTenure !== $previousTenure;
        if ($confirmTenureReset) {
            $savedSite = $savedApplication->site;
            $savedSite->update([
                'current_lease_id' => null,
                'lease_reference_address' => null,
                'city' => null,
                'region' => null,
            ]);
            if ($previousLease !== null) {
                $isSharedLease = $previousLease->linkedSites()->where('id', '!=', $savedSite->id)->exists();
                if (! $isSharedLease) {
                    $leaseFiles = $previousLease->files()->get();
                    foreach ($leaseFiles as $leaseFile) {
                        if (filled($leaseFile->file_path)) {
                            Storage::disk('local')->delete($leaseFile->file_path);
                        }
                        $leaseFile->delete();
                    }
                    $previousLease->delete();
                }
            }
            $savedSite->unsetRelation('lease');
        }

        if ($dealerApplication === null) {
            $request->session()->forget(self::SESSION_DRAFT_KEY);
        }

        $savedApplication->load(['site.company', 'site.lease', 'site.projectPlan.contractors', 'site.files']);
        if (! $confirmTenureReset && $propertyTenure !== Site::TENURE_OWNED && $savedApplication->site->lease !== null) {
            app(LeaseReminders::class)->dispatch();
        }
        $companyDocs = $this->persistence->corporateDocumentsForApplicant($savedApplication->site->company, $savedApplication->site);
        $savedEvidence = $this->persistence->toFormState($savedApplication, verifyEvidence: true);
        $completedSections = $this->completedSectionIds($savedEvidence, $companyDocs);
        $completedCount = count($completedSections);
        $requirementsComplete = $completedCount === $totalSteps;
        $savedApplication->update(['current_stage' => $this->stageForCompletedSections($completedSections)]);

        if ($savedApplication->status === 'completed' && ! $requirementsComplete) {
            $savedApplication->update(['status' => 'incomplete']);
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
            oldValues: $applicantChanged ? [
                'company_id' => $existingDraft['company_id'],
                'sec_cert_file_id' => $previousApplicantEvidence['sec_cert_file_id'],
                'da_file_id' => $previousApplicantEvidence['da_file_id'],
            ] : null,
            newValues: [
                ...($applicantChanged ? ['company_id' => $company->id] : []),
                'reference_code' => $savedApplication->reference_code,
                'dealer_name' => $subjectName,
                'section' => $section,
                'submit_action' => $action,
                'status' => $savedApplication->status,
            ],
            request: $request,
        );

        $nextSection = match (true) {
            $savedApplication->site->isDealerClosed() => null,
            $action === 'continue' && $section === 'dealer-information' => 'documents',
            $action === 'continue' && $section === 'documents' && $savedApplication->canRequestCompanyDocuments() => 'lease-details',
            $action === 'continue' && $section === 'lease-details' => 'project-plan-billing',
            default => null,
        };

        $feedbackMessage = match (true) {
            $action === 'draft' => 'Dealer Development draft saved. You can continue completing the remaining details anytime.',
            $section === 'documents' => 'Documents saved.',
            $section === 'lease-details' => $propertyTenure === Site::TENURE_OWNED ? 'Site Details saved.' : 'Lease Documents saved.',
            $section === 'project-plan-billing' => 'Project Plan saved.',
            default => 'Dealer Information saved.',
        };

        if ($request->expectsJson()) {
            $dealerInfoComplete = in_array('dealer-information', $completedSections, true);
            $documentsComplete = in_array('documents', $completedSections, true);
            $leaseComplete = in_array('lease-details', $completedSections, true);
            $projectPlanComplete = in_array('project-plan-billing', $completedSections, true);
            $additionalDocuments = $this->persistence->additionalDocumentsForForm($savedApplication);
            $savedLease = $savedApplication->site->lease;
            $cancelledRenewal = $hadPendingRenewal && ($incomingLease['renewal_intent'] ?? null) === 'end'
                && $savedLease?->renewal_draft === null;
            $response = response()->json([
                'ok' => true,
                'dealer_application_id' => $savedApplication->id,
                'reference_code' => $savedApplication->reference_code,
                'update_url' => route('dnd.dealer-development.update', $savedApplication),
                'edit_url' => route('dnd.dealer-development.edit', $savedApplication),
                'eligible_leases_url' => route('dnd.dealer-development.leases.eligible', $savedApplication),
                'completion_url' => route('dnd.dealer-development.complete', $savedApplication),
                'ready_to_complete' => $requirementsComplete && $savedApplication->status !== 'completed' && ! $savedApplication->site->isDealerClosed(),
                'section_revisions' => $this->sectionRevisions($savedApplication),
                'tenure_reset_applied' => $confirmTenureReset,
                'tenure_changed' => $tenureChanged,
                'lease_overview' => $savedLease ? LeaseDirectory::termOverview(
                    $savedLease, CarbonImmutable::today($timezone),
                ) : null,
                'lease_after_save' => $savedEvidence['lease'],
                ...($request->user()->isSystemAdministrator() ? ['dealer_activity' => $this->dealerActivity($savedApplication)] : []),
                'documents_after_company_change' => $applicantChanged
                    ? [...$documentsState, 'additional_documents' => $additionalDocuments] : null,
                'additional_documents' => $additionalDocuments,
                'additional_document_removal_url' => $request->user()->isSystemAdministrator()
                    ? route('dnd.dealer-development.additional-documents.destroy', $savedApplication) : null,
                'files' => $this->persistence->initialFilesMap($savedApplication),
                'contractor_ids' => $savedApplication->site->projectPlan->contractors->modelKeys(),
                'company_id' => $company?->id,
                'company_documents' => $companyDocs,
                'pending_lease_renewal' => $savedLease?->renewal_draft !== null,
                'current_signed_term' => $savedLease?->termSnapshot(),
                'lease_renewal_decision' => [
                    'renewal_intent' => (string) $savedLease?->renewal_intent,
                    'renewal_duration_months' => (string) $savedLease?->renewal_duration_months,
                    'renewal_end_date' => $savedLease?->renewal_end_date?->toDateString() ?? '',
                ],
                'lease_after_renewal_cancellation' => $cancelledRenewal ? $this->persistence->toFormState($savedApplication)['lease'] : null,
                'action' => $action,
                'section' => $section,
                'message' => $feedbackMessage,
                'saved_at' => $savedAt,
                'document_dates' => $documentDates,
                'document_request_departments' => [],
                'status' => $savedApplication->status,
                'saved_complete_sections' => $completedSections,
                'dealer_information_completed' => $dealerInfoComplete,
                'documents_completed' => $documentsComplete,
                'lease_details_completed' => $leaseComplete,
                'project_plan_completed' => $projectPlanComplete,
                'completed_count' => $completedCount,
                'completion_percent' => DealerApplication::completionPercent($completedCount, $totalSteps, $savedApplication->status === 'completed'),
                'next_section' => $nextSection,
            ]);

            // For updates, the inbox is refreshed after the outer transaction commits.
            DB::afterCommit(static function () use ($response, &$documentRequestDepartments): void {
                if ($documentRequestDepartments !== []) {
                    $response->setData([...$response->getData(true), 'document_request_departments' => $documentRequestDepartments]);
                }
            });

            return $response;
        }

        return redirect()
            ->route('dnd.dealer-development.edit', $savedApplication)
            ->with('dealer_development_status', $feedbackMessage);
    }

    public function downloadFile(Request $request, SiteFile $siteFile): StreamedResponse
    {
        if (! filled($siteFile->file_path) || ! Storage::disk('local')->fileExists($siteFile->file_path)) {
            abort(404);
        }

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($siteFile->file_path, $siteFile->original_file_name);
        }

        return Storage::disk('local')->response($siteFile->file_path, $siteFile->original_file_name);
    }

    public function storeFacilityOption(Request $request): JsonResponse
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => Str::squish($request->input('name'))]);
        }

        $validated = $request->validate([
            'field' => ['required', 'string', Rule::in(FacilityOption::FIELDS)],
            'name' => ['required', 'string', 'max:30'],
        ], ['name.required' => 'Enter a name.']);

        $field = $validated['field'];
        $name = $validated['name'];
        $normalized = Str::lower($name);
        $options = match ($field) {
            FacilityOption::CLASSIFICATION => self::facilityClassificationOptions(),
            FacilityOption::TYPE => self::facilityTypeOptions(),
            FacilityOption::HUB => self::FACILITY_HUB_OPTIONS,
        };
        $reserved = match ($field) {
            FacilityOption::CLASSIFICATION => [
                ...array_keys($options),
                ...array_values($options),
                ...array_keys(Site::CLASSIFICATIONS),
                '4S',
                Site::LEGACY_4S_CLASSIFICATION_LABEL,
            ],
            FacilityOption::TYPE => [
                ...array_values($options),
                ...array_keys(self::LEGACY_FACILITY_TYPE_LABELS),
                ...array_keys(Site::FACILITY_TYPES),
                ...array_values(Site::FACILITY_TYPES),
            ],
            FacilityOption::HUB => $options,
        };
        $duplicate = fn () => ValidationException::withMessages(['name' => 'This name already exists. Select it from the list.']);

        if (in_array($normalized, array_map(Str::lower(...), $reserved), true)) {
            throw $duplicate();
        }

        $option = DB::transaction(function () use ($request, $field, $name, $normalized, $duplicate): FacilityOption {
            $option = FacilityOption::firstOrCreate(
                ['field' => $field, 'normalized_name' => $normalized],
                ['name' => $name],
            );
            if (! $option->wasRecentlyCreated) {
                throw $duplicate();
            }

            app(AuditLogger::class)->record(
                action: 'facility_option_created',
                module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: 'Added '.str_replace('_', ' ', $field)." option {$name}.",
                subject: $option,
                newValues: $option->only(['field', 'name']),
                request: $request,
            );

            return $option;
        });

        return response()->json(['option' => $option->name], 201);
    }

    public function updateFacilityOption(Request $request): JsonResponse
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => Str::squish($request->input('name'))]);
        }

        $validated = $request->validate([
            'field' => ['required', 'string', Rule::in(FacilityOption::FIELDS)],
            'current_name' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:30'],
        ], ['name.required' => 'Enter a new name.']);

        $field = $validated['field'];
        $currentName = $validated['current_name'];
        $name = $validated['name'];
        $normalized = Str::lower($name);
        $currentNormalized = Str::lower($currentName);

        $defaults = match ($field) {
            FacilityOption::CLASSIFICATION => [
                ...array_keys(Site::CLASSIFICATIONS),
                ...array_values(Site::CLASSIFICATIONS),
                '4S',
                Site::LEGACY_4S_CLASSIFICATION_LABEL,
            ],
            FacilityOption::TYPE => [
                ...array_keys(Site::FACILITY_TYPES),
                ...array_values(Site::FACILITY_TYPES),
                ...array_keys(self::LEGACY_FACILITY_TYPE_LABELS),
                ...array_values(self::LEGACY_FACILITY_TYPE_LABELS),
            ],
            FacilityOption::HUB => self::FACILITY_HUB_OPTIONS,
        };
        if (in_array($normalized, array_map(Str::lower(...), $defaults), true)) {
            throw ValidationException::withMessages(['name' => 'This name conflicts with a built-in option. Choose another name.']);
        }

        [$option, $updatedSites] = DB::transaction(function () use ($request, $field, $currentName, $name, $normalized, $currentNormalized): array {
            $option = FacilityOption::query()
                ->where('field', $field)
                ->where('name', $currentName)
                ->lockForUpdate()
                ->first();
            abort_if($option === null, 404, 'This option is no longer available. Refresh the page and try again.');

            if ($normalized !== $currentNormalized) {
                $exists = FacilityOption::query()
                    ->where('field', $field)
                    ->where('normalized_name', $normalized)
                    ->whereKeyNot($option->id)
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages(['name' => 'This name already exists. Choose another name.']);
                }
            }

            if ($option->name === $name) {
                return [$option, 0];
            }

            $option->update([
                'name' => $name,
                'normalized_name' => $normalized,
            ]);

            $updatedSites = Site::withoutGlobalScopes()
                ->where($field, $currentName)
                ->update([$field => $name]);

            app(AuditLogger::class)->record(
                action: 'facility_option_renamed',
                module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: 'Renamed '.str_replace('_', ' ', $field)." option from {$currentName} to {$name}.",
                subject: $option,
                oldValues: ['field' => $field, 'name' => $currentName],
                newValues: ['field' => $field, 'name' => $name, 'updated_sites' => $updatedSites],
                request: $request,
            );

            return [$option, $updatedSites];
        }, 3);

        return response()->json([
            'old' => $currentName,
            'option' => $option->name,
            'updated_sites' => $updatedSites,
        ]);
    }

    public function destroyFacilityOption(Request $request): Response
    {
        $single = ! $request->has('names') && $request->has('name');
        $data = $request->validate([
            'field' => ['required', 'string', Rule::in(FacilityOption::FIELDS)],
            ...($single ? ['name' => ['required', 'string', 'max:30']] : [
                'names' => ['required', 'array', 'list', 'min:1'],
                'names.*' => ['required', 'string', 'max:30', 'distinct:ignore_case'],
            ]),
        ]);

        $field = $data['field'];
        $names = $single ? [$data['name']] : $data['names'];
        DB::transaction(function () use ($field, $names, $single, $request): void {
            $options = FacilityOption::query()->where('field', $field)->whereIn('name', $names)
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($options->count() === count($names), 404, 'An option is no longer available. Refresh the page and try again.');

            $inUse = Site::withoutGlobalScopes()->whereIn($field, $options->pluck('name'))->distinct()->pluck($field);
            if ($inUse->isNotEmpty()) {
                $message = 'Change the dealer selection before removing '.Arr::join($inUse->all(), ', ', ' and ').'.';
                throw ValidationException::withMessages([$single ? 'name' : 'names' => $message]);
            }

            $audit = app(AuditLogger::class);
            foreach ($options as $option) {
                $audit->record(
                    action: 'facility_option_deleted',
                    module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                    description: 'Removed '.str_replace('_', ' ', $field)." option {$option->name}.",
                    subject: $option,
                    oldValues: $option->only(['field', 'name']),
                    request: $request,
                );
                $option->delete();
            }
        }, 3);

        return response()->noContent();
    }

    public function storeCityPreset(Request $request): JsonResponse
    {
        if (is_string($request->input('city'))) {
            $request->merge(['city' => Str::squish($request->input('city'))]);
        }

        $validated = $request->validate([
            'city' => ['required', 'string', 'max:120'],
            'region' => ['required', 'string', Rule::in(array_keys(Site::REGIONS))],
        ], [
            'city.required' => 'Enter a city or municipality.',
            'region.required' => 'Select a region.',
        ]);

        $city = $validated['city'];
        $region = $validated['region'];
        $normalized = LocationPreset::normalizeCity($city);
        $duplicate = fn () => ValidationException::withMessages([
            'city' => 'This city or municipality already exists. Select or edit it in the list.',
        ]);

        $preset = DB::transaction(function () use ($request, $city, $region, $normalized, $duplicate): LocationPreset {
            $preset = LocationPreset::firstOrCreate(
                ['normalized_city' => $normalized],
                ['city' => $city, 'region' => $region],
            );
            if (! $preset->wasRecentlyCreated) {
                throw $duplicate();
            }

            app(AuditLogger::class)->record(
                action: 'location_preset_created',
                module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: "Added city/municipality preset {$city} ({$region}).",
                subject: $preset,
                newValues: $preset->only(['city', 'region']),
                request: $request,
            );

            return $preset;
        }, 3);

        return response()->json([
            'preset' => [
                'id' => (int) $preset->id,
                'city' => $preset->city,
                'region' => $preset->region,
                'inUse' => false,
            ],
        ], 201);
    }

    public function updateCityPreset(Request $request, LocationPreset $locationPreset): JsonResponse
    {
        if (is_string($request->input('city'))) {
            $request->merge(['city' => Str::squish($request->input('city'))]);
        }

        $validated = $request->validate([
            'city' => ['required', 'string', 'max:120'],
            'region' => ['required', 'string', Rule::in(array_keys(Site::REGIONS))],
        ], [
            'city.required' => 'Enter a city or municipality.',
            'region.required' => 'Select a region.',
        ]);

        $city = $validated['city'];
        $region = $validated['region'];
        $normalized = LocationPreset::normalizeCity($city);

        [$preset, $oldCity, $oldRegion, $updatedSites] = DB::transaction(function () use ($request, $locationPreset, $city, $region, $normalized): array {
            $preset = LocationPreset::query()
                ->whereKey($locationPreset->id)
                ->lockForUpdate()
                ->first();
            abort_if($preset === null, 404, 'This city or municipality is no longer available. Refresh the page and try again.');

            $oldCity = $preset->city;
            $oldNormalized = $preset->normalized_city;
            $oldRegion = $preset->region;

            if ($normalized !== $oldNormalized) {
                $exists = LocationPreset::query()
                    ->where('normalized_city', $normalized)
                    ->whereKeyNot($preset->id)
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages([
                        'city' => 'This city or municipality already exists. Choose another name.',
                    ]);
                }
            }

            if ($oldCity === $city && $oldRegion === $region) {
                return [$preset, $oldCity, $oldRegion, 0];
            }

            $preset->update([
                'city' => $city,
                'normalized_city' => $normalized,
                'region' => $region,
            ]);

            $updatedSites = Site::withoutGlobalScopes()
                ->whereRaw('LOWER(TRIM(city)) = ?', [$oldNormalized])
                ->update(['city' => $city, 'region' => $region]);

            $updatedLeases = SiteLease::query()
                ->whereRaw('LOWER(TRIM(city)) = ?', [$oldNormalized])
                ->update(['city' => $city, 'region' => $region]);

            if ($updatedSites > 0 || $updatedLeases > 0) {
                LocationPreset::clearDirectoryCache();
            }

            $affectedRecords = max($updatedSites, $updatedLeases);

            app(AuditLogger::class)->record(
                action: 'location_preset_updated',
                module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: "Updated city/municipality preset from {$oldCity} ({$oldRegion}) to {$city} ({$region}).",
                subject: $preset,
                oldValues: ['city' => $oldCity, 'region' => $oldRegion],
                newValues: [
                    'city' => $city,
                    'region' => $region,
                    'updated_sites' => $updatedSites,
                    'updated_leases' => $updatedLeases,
                ],
                request: $request,
            );

            return [$preset, $oldCity, $oldRegion, $affectedRecords];
        }, 3);

        return response()->json([
            'old_city' => $oldCity,
            'old_region' => $oldRegion,
            'preset' => [
                'id' => (int) $preset->id,
                'city' => $preset->city,
                'region' => $preset->region,
                'inUse' => in_array($preset->normalized_city, LocationPreset::inUseNormalizedCities(), true),
            ],
            'updated_sites' => $updatedSites,
        ]);
    }

    public function destroyCityPreset(Request $request): Response
    {
        $single = ! $request->has('ids') && $request->has('id');
        $data = $request->validate([
            ...($single ? ['id' => ['required', 'integer']] : [
                'ids' => ['required', 'array', 'list', 'min:1'],
                'ids.*' => ['required', 'integer', 'distinct'],
            ]),
        ]);

        $ids = $single ? [(int) $data['id']] : array_map(static fn (mixed $id): int => (int) $id, $data['ids']);

        DB::transaction(function () use ($ids, $single, $request): void {
            $presets = LocationPreset::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            abort_unless($presets->count() === count($ids), 404, 'A selected city or municipality is no longer available. Refresh the page and try again.');

            $inUseLookup = array_flip(LocationPreset::inUseNormalizedCities());
            $inUseCities = $presets
                ->filter(static fn (LocationPreset $preset): bool => isset($inUseLookup[$preset->normalized_city]))
                ->pluck('city')
                ->all();

            if ($inUseCities !== []) {
                $message = 'Change the dealer location before removing '.Arr::join($inUseCities, ', ', ' and ').'.';
                throw ValidationException::withMessages([$single ? 'id' : 'ids' => $message]);
            }

            $audit = app(AuditLogger::class);
            foreach ($presets as $preset) {
                $audit->record(
                    action: 'location_preset_deleted',
                    module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                    description: "Removed city/municipality preset {$preset->city} ({$preset->region}).",
                    subject: $preset,
                    oldValues: $preset->only(['city', 'region']),
                    request: $request,
                );
                $preset->delete();
            }
        }, 3);

        return response()->noContent();
    }

    public function storeCompany(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $this->validateCompanyFields($request);
        $fromDirectory = $request->routeIs('dnd.documents.companies.store');

        $name = trim((string) $validated['name']);
        $address = trim((string) ($validated['address'] ?? ''));

        $duplicate = Company::query()
            ->whereRaw('LOWER(legal_name) = ?', [Str::lower($name)])
            ->exists();

        if ($duplicate) {
            if ($fromDirectory) {
                throw ValidationException::withMessages(['name' => 'A company with this name already exists.']);
            }

            return response()->json([
                'message' => 'A company with this name already exists. Please select it from the list.',
                'errors' => [
                    'name' => ['A company with this name already exists.'],
                ],
            ], 422);
        }

        $created = Company::create([
            'legal_name' => $name,
            'legal_address' => $address,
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

        if ($fromDirectory) {
            return to_route('dnd.documents.index', ['group' => 'company'])->with('directory_status', 'Company created.');
        }

        return response()->json([
            'ok' => true,
            'company' => $this->persistence->companyOption($created),
        ], 201);
    }

    public function removeCompanies(Request $request, AuditLogger $audit): JsonResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'min:1'],
        ])['ids'];

        DB::transaction(function () use ($ids, $audit, $request): void {
            $companies = Company::query()->whereKey($ids)->where('is_active', true)
                ->orderBy('id')->lockForUpdate()->get();
            if ($companies->count() !== count($ids) || $companies->contains(
                fn (Company $company) => $company->sites()->exists() || $company->corporateDocuments()->exists()
            )) {
                throw ValidationException::withMessages(['ids' => 'A company is in use or unavailable. Refresh the page and try again.']);
            }
            foreach ($companies as $company) {
                $company->update(['is_active' => false]);
                $audit->record(
                    action: 'company_deactivated',
                    module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                    description: "Removed {$company->legal_name} from active companies.",
                    subject: $company,
                    oldValues: ['is_active' => true],
                    newValues: ['is_active' => false],
                    request: $request,
                );
            }
        }, 3);

        return response()->json(['ok' => true]);
    }

    public function updateCompany(Request $request, Company $company, AuditLogger $audit): JsonResponse
    {
        $validated = $this->validateCompanyFields($request);
        $name = trim($validated['name']);
        $address = trim($validated['address']);
        $duplicateName = ['name' => 'A company with this name already exists.'];

        try {
            $updated = DB::transaction(function () use ($company, $name, $address, $duplicateName, $audit, $request): Company {
                $current = Company::query()->lockForUpdate()->findOrFail($company->id);
                if (Company::query()->whereKeyNot($current->id)->whereRaw('LOWER(legal_name) = ?', [Str::lower($name)])->exists()) {
                    throw ValidationException::withMessages($duplicateName);
                }

                $fields = ['legal_name' => $name, 'legal_address' => $address];
                $old = $current->only(array_keys($fields));
                $current->fill($fields);
                if ($current->isDirty()) {
                    $current->save();
                    $audit->record(
                        action: 'company_updated',
                        module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                        description: "Updated legal company {$current->legal_name}.",
                        subject: $current,
                        oldValues: $old,
                        newValues: $fields,
                        request: $request,
                    );
                }

                return $current;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages($duplicateName);
        }

        return response()->json(['ok' => true, 'company' => $this->persistence->companyOption($updated)]);
    }

    /** @return array{name: string, address: string} */
    private function validateCompanyFields(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'address' => ['required', 'string', 'max:1000'],
        ], [
            'name.required' => 'Company Name is required.',
            'address.required' => 'Registered Corporate Address is required.',
        ]);
    }
}
