<?php

namespace App\Http\Controllers\Bir;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Http\Requests\Bir\StoreBirSupportingDocumentRequest;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\SiteFile;
use App\Services\Dnd\DealerDevelopmentPersistence;
use App\Services\PermitsLicenses\CorporateDocumentRepository;
use App\Support\DndDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportingDocumentsController extends Controller
{
    public function __construct(
        private readonly DealerDevelopmentController $dealerDevelopment,
        private readonly DealerDevelopmentPersistence $persistence,
    ) {}

    public function dashboard(Request $request): View
    {
        $filter = $request->query('activity', 'all');
        $entries = $this->dealerDevelopment->persistedEntries(
            fn (DealerApplication $application): string => route('bir.supporting-documents.show', $application)
        );

        return view('dashboard', [
            'pageTitle' => 'BIR Compliance Dashboard',
            'dashboardRole' => 'bir',
            'hasDealerDraft' => false,
            'workflow' => DndDashboard::build(
                $entries,
                DealerDevelopmentController::workflowSteps(),
                is_string($filter) ? $filter : 'all',
                CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila')),
                is_string($request->query('search')) ? trim($request->query('search')) : '',
                is_string($request->query('region')) ? trim($request->query('region')) : '',
            ),
        ]);
    }

    public function index(Request $request): View
    {
        $allEntries = collect($this->dealerDevelopment->persistedEntries(
            fn (DealerApplication $application): string => route('bir.supporting-documents.show', $application)
        ));

        $steps = DealerDevelopmentController::workflowSteps();
        $stageOptions = collect($steps)->pluck('label', 'id')->all();
        $statusOptions = DealerDevelopmentController::statusLabels();

        $companyOptions = collect($this->persistence->activeCompanies())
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

        if ($status === 'pending') {
            $status = 'incomplete';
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

        return view('bir.supporting-documents.index', [
            'pageTitle' => 'Supporting Documents',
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

    public function show(DealerApplication $dealerApplication): View
    {
        $dealerApplication->load([
            'site.company.currentCorporateDocuments.uploader:id,name',
            'site.lease',
            'site.projectPlan.contractors',
            'site.files',
            'updater:id,name',
            'creator:id,name',
        ]);

        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $state = $this->persistence->toFormState($dealerApplication);
        $initialFiles = $this->persistence->initialFilesMap(
            $dealerApplication,
            fn (SiteFile $file): string => route('bir.supporting-documents.files.download', [
                'dealerApplication' => $dealerApplication,
                'siteFile' => $file,
                'preview' => 1,
            ])
        );

        $steps = array_values(array_filter(
            DealerDevelopmentController::workflowSteps(),
            fn (array $step) => (bool) ($step['implemented'] ?? false)
        ));

        $dealerInfoComplete = trim((string) ($state['company_name'] ?? '')) !== ''
            && trim((string) ($state['dealer_name'] ?? '')) !== ''
            && trim((string) ($state['proposed_location'] ?? '')) !== ''
            && trim((string) ($state['facility_classification'] ?? '')) !== ''
            && trim((string) ($state['facility_type'] ?? '')) !== '';

        $docs = $state['documents'] ?? DealerDevelopmentController::defaultDocumentsState();
        $documentsComplete = ($docs['business_plan']['status'] ?? '') === 'approved'
            && ($docs['notice_of_award']['status'] ?? '') === 'received'
            && filled($docs['notice_of_award']['award_file'] ?? '')
            && in_array($docs['secretary_certificate']['notarization_status'] ?? '', ['notarized', 'reused'], true)
            && filled($docs['secretary_certificate']['notarized_file'] ?? '')
            && ($docs['other_documents']['dispatched'] ?? '') === 'yes'
            && ($docs['dealer_agreement']['status'] ?? '') === 'executed'
            && filled($docs['dealer_agreement']['executed_file'] ?? '');

        $lease = $state['lease'] ?? DealerDevelopmentController::defaultLeaseState();
        $leaseComplete = filled($lease['lease_contract_file'] ?? '')
            && filled($lease['tax_declaration_file'] ?? '')
            && filled($lease['rpt_file'] ?? '')
            && filled($lease['site_address'] ?? '')
            && filled($lease['city'] ?? '')
            && filled($lease['region'] ?? '')
            && is_numeric($lease['lot_area'] ?? null) && (float) $lease['lot_area'] > 0
            && filled($lease['site_plan_file'] ?? '')
            && filled($lease['start_date'] ?? '')
            && filled($lease['end_date'] ?? '')
            && is_numeric($lease['monthly_rent'] ?? null) && (float) $lease['monthly_rent'] > 0;

        $plan = $state['project_plan'] ?? DealerDevelopmentController::defaultProjectPlanState();
        $projectPlanComplete = filled($plan['project_type'] ?? '')
            && filled($plan['turnover_date'] ?? '')
            && filled($plan['building_permit_file'] ?? '')
            && ($plan['gateway_acceptance_status'] ?? '') === 'accepted'
            && filled($plan['certificate_of_completion_file'] ?? '');

        $completedCount = ($dealerInfoComplete ? 1 : 0)
            + ($documentsComplete ? 1 : 0)
            + ($leaseComplete ? 1 : 0)
            + ($projectPlanComplete ? 1 : 0);
        $completionPercent = count($steps) > 0 ? (int) round(($completedCount / count($steps)) * 100) : 0;

        $steps = array_map(function (array $step) use ($dealerInfoComplete, $documentsComplete, $leaseComplete, $projectPlanComplete): array {
            $step['status'] = match ($step['id']) {
                'dealer-information' => $dealerInfoComplete ? 'completed' : 'pending',
                'documents' => $documentsComplete ? 'completed' : 'active',
                'lease-details' => $leaseComplete ? 'completed' : 'pending',
                'project-plan-billing' => $projectPlanComplete ? 'completed' : 'pending',
                default => 'pending',
            };

            return $step;
        }, $steps);

        $dndSupportingData = [
            'steps' => $steps,
            'initialCompletedCount' => $completedCount,
            'initialCompletion' => $completionPercent,
            'companies' => $this->persistence->activeCompanies(),
            'distributors' => DealerDevelopmentController::distributorOptions(),
            'companyDocumentsByCompany' => $this->persistence->corporateDocumentsByCompany(),
            'initialFiles' => $initialFiles,
            'dealerApplicationId' => $dealerApplication->id,
            'formState' => $state,
            'statusDates' => [
                'business_plan' => ['status' => 'status', 'date' => 'date', 'empty' => ''],
                'notice_of_award' => ['status' => 'status', 'date' => 'date', 'empty' => 'pending'],
                'secretary_certificate' => ['status' => 'notarization_status', 'date' => 'date', 'empty' => ''],
                'other_documents' => ['status' => 'dispatched', 'date' => 'dispatched_date', 'empty' => 'not_yet'],
                'dealer_agreement' => ['status' => 'status', 'date' => 'date', 'empty' => 'pending'],
            ],
            'todayDate' => now($timezone)->toDateString(),
            'facilityClassificationOptions' => DealerDevelopmentController::facilityClassificationOptions(),
            'facilityTypeOptions' => DealerDevelopmentController::facilityTypeOptions(),
            'regionOptions' => DealerDevelopmentController::regionOptions(),
            'projectTypeOptions' => DealerDevelopmentController::projectTypeOptions(),
            'ocularInspectionCompleted' => DealerDevelopmentController::isOcularInspectionCompleted($plan['ocular_inspection_status'] ?? null),
            'architecturalApprovalOptions' => DealerDevelopmentController::architecturalApprovalOptions(),
            'engineeringDisciplines' => DealerDevelopmentController::engineeringDisciplines(),
        ];

        $dealerName = $state['dealer_name'] ?: 'Untitled Dealer Entry';
        $site = $dealerApplication->site;
        $supportingCorporateDocs = $site ? $this->buildSupportingCorporateDocs($site, $timezone) : [];
        $lackingSupportingDocKeys = $site?->company?->is_active
            ? collect($supportingCorporateDocs)
                ->where('available', false)
                ->pluck('key')
                ->values()
                ->all()
            : [];

        return view('bir.supporting-documents.show', [
            'pageTitle' => "{$dealerName} — Supporting Documents",
            'dealerApplication' => $dealerApplication,
            'site' => $site,
            'dealerName' => $dealerName,
            'dndSupportingData' => $dndSupportingData,
            'supportingCorporateDocs' => $supportingCorporateDocs,
            'lackingSupportingDocKeys' => $lackingSupportingDocKeys,
        ]);
    }

    public function storeSupportingDocument(
        StoreBirSupportingDocumentRequest $request,
        DealerApplication $dealerApplication,
        CorporateDocumentRepository $repository
    ): RedirectResponse {
        $dealerApplication->loadMissing('site.company');
        $company = $dealerApplication->site?->company;
        abort_unless($company !== null, 404);

        $uploadedFiles = $request->file('files', []);
        $file = is_array($uploadedFiles)
            ? ($uploadedFiles[CorporateDocument::TYPE_FINANCIAL_STATEMENT] ?? null)
            : null;

        abort_unless($file instanceof UploadedFile, 422);

        $document = $repository->upload(
            $company,
            $file,
            ['document_type' => CorporateDocument::TYPE_FINANCIAL_STATEMENT],
            $request
        );

        return redirect()
            ->route('bir.supporting-documents.show', $dealerApplication)
            ->with('success', "Uploaded {$document->typeLabel()} (v{$document->version_number}) for {$company->legal_name}.");
    }

    /**
     * Build the company-level Financial Statement document owned by the BIR team
     * (shown inside Documents -> Part D. Other Documents).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildSupportingCorporateDocs(Site $site, string $timezone): array
    {
        $currentByType = $site->company
            ? $site->company->currentCorporateDocuments->keyBy('document_type')
            : collect();

        $rows = [];
        foreach (CorporateDocument::BIR_TYPES as $key => $label) {
            /** @var CorporateDocument|null $doc */
            $doc = $currentByType->get($key);
            $available = $doc !== null && filled($doc->file_path) && Storage::disk('local')->exists($doc->file_path);

            $rows[] = [
                'key' => $key,
                'label' => $label,
                'document' => $doc,
                'available' => $available,
                'file_name' => $doc?->downloadName(),
                'version' => $doc?->version_number,
                'updated_at' => $doc?->updated_at?->timezone($timezone)->format('M d, Y'),
                'uploader' => $doc?->uploader?->name,
                'preview_url' => $available ? route('corporate-documents.download', [$doc, 'preview' => 1]) : null,
                'download_url' => $available ? route('corporate-documents.download', $doc) : null,
            ];
        }

        return $rows;
    }

    public function downloadFile(
        Request $request,
        DealerApplication $dealerApplication,
        SiteFile $siteFile
    ): StreamedResponse {
        abort_unless((int) $siteFile->site_id === (int) $dealerApplication->site_id, 404);
        abort_unless(filled($siteFile->file_path) && Storage::disk('local')->exists($siteFile->file_path), 404);

        $mime = $siteFile->mime_type ?: 'application/octet-stream';
        $headers = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->boolean('preview')) {
            return Storage::disk('local')->response($siteFile->file_path, $siteFile->original_file_name, $headers);
        }

        return Storage::disk('local')->download($siteFile->file_path, $siteFile->original_file_name, $headers);
    }
}
