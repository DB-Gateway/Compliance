<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Http\Requests\PermitsLicenses\ConfirmPermitAddressRequest;
use App\Http\Requests\PermitsLicenses\StoreSitePermitRequest;
use App\Http\Requests\PermitsLicenses\StoreSiteRequest;
use App\Http\Requests\PermitsLicenses\StoreSiteSupportingDocumentsRequest;
use App\Http\Requests\PermitsLicenses\UpdatePrerequisiteDecisionRequest;
use App\Http\Requests\PermitsLicenses\UpdateSiteRequest;
use App\Models\Area;
use App\Models\ArchivedDocument;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DocumentStorageItem;
use App\Models\FacilityOption;
use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Notifications\BusinessPermitFilesReceived;
use App\Services\PermitsLicenses\CompanyDocumentDirectory;
use App\Services\PermitsLicenses\CorporateDocumentRepository;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitLifecycle;
use App\Services\PermitsLicenses\PermitAddressComparator;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitsAuditLogger;
use App\Services\PermitsLicenses\SitePermitVersionPolicy;
use App\Support\ChecklistValidity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SitePermitWorkspaceController extends Controller
{
    public function store(StoreSiteRequest $request, PermitsAuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $originType = $user->isSystemAdministrator() && filled($data['origin_type'] ?? null)
            ? $data['origin_type']
            : Site::ORIGIN_EXISTING_OPERATING;

        $site = DB::transaction(function () use ($request, $data, $originType, $user, $audit): Site {
            $site = Site::create([
                'reference_code' => Site::nextReferenceCode(),
                'company_id' => $data['company_id'],
                'area_id' => $data['area_id'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'operating_name' => trim($data['operating_name']),
                'origin_type' => $originType,
                'property_tenure' => Site::TENURE_LEASED,
                'facility_type' => $data['facility_type'],
                'facility_classification' => $data['facility_classification'],
                'has_workshop' => $data['facility_classification'] === '3S' ? true : (bool) $data['has_workshop'],
                'project_type' => $data['project_type'] ?? null,
                'lease_reference_address' => trim($data['lease_reference_address']),
                'city' => filled($data['city'] ?? null) ? trim((string) $data['city']) : null,
                'region' => $data['region'] ?? null,
                'status' => 'active',
                'created_by' => $user->id,
            ]);

            $audit->log(
                $request,
                $site,
                'site_onboarded',
                "Onboarded {$site->operating_name} ({$site->reference_code}) for Permits & Licenses tracking.",
                null,
                $site->only(['reference_code', 'operating_name', 'company_id', 'origin_type', 'facility_classification', 'has_workshop', 'project_type', 'lease_reference_address'])
            );

            return $site;
        });

        return redirect()
            ->route('permits-licenses.sites.show', $site)
            ->with('success', "Site \"{$site->operating_name}\" ({$site->reference_code}) onboarded.");
    }

    public function show(
        Request $request,
        Site $site,
        GreenPrerequisiteEvaluator $evaluator,
    ): View {
        abort_unless($site->isAvailableToPermits(), 404);

        $site->load([
            'company.currentCompanyWideCorporateDocuments',
            'currentCorporateDocuments',
            'area:id,name,code',
            'dealerApplication',
            'permits.uploader:id,name',
            'permits.addressReviewer:id,name',
            'prerequisiteDecisions.decider:id,name',
            'businessPermitApplications.starter:id,name',
            'businessPermitApplications.issuer:id,name',
            'businessPermitApplications.addressReviewer:id,name',
            'businessPermitApplications.submissions.submitter:id,name',
            'businessPermitApplications.submissions.correctionFlagger:id,name',
        ]);
        if ($site->isDndProposal()) {
            $site->loadMissing('lease');
        }
        $site->setRelation(
            'currentPermits',
            $site->permits->where('is_current', true)->values()
        );

        $evaluation = $evaluator->evaluate($site);
        $hiddenCount = collect($evaluation['items'])->filter(fn ($item, $key) => ! ($key === SitePermit::TYPE_LEASE_CONTRACT && $site->property_tenure === Site::TENURE_OWNED))
            ->where('is_auto_resolved', true)->where('status', 'not_applicable')->count();
        $evaluation['resolved_count'] -= $hiddenCount;
        $evaluation['total_count'] -= $hiddenCount;
        $permitHistory = $site->permits->groupBy('permit_type');
        $archivedPermitHistory = ArchivedDocument::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)
            ->forSite($site->id)
            ->orderByDesc('document_year')
            ->get()
            ->groupBy('document_type');
        $canManageBaseline = $site->canUserManageBaselineDocs($request->user());
        $timezone = config('compliance.sla.timezone', 'Asia/Manila');

        $supportingCorporateDocs = $this->buildSupportingCorporateDocs($site);
        $lackingSupportingDocKeys = $site->company?->is_active
            && $site->dealerApplication?->canRequestCompanyDocuments()
            ? collect($supportingCorporateDocs)
                ->where('available', false)
                ->pluck('key')
                ->values()
                ->all()
            : [];

        $requestedTab = $request->query('tab');
        $rawTab = is_string($requestedTab) ? trim($requestedTab) : '';
        if ($rawTab === '') {
            $activeTab = $lackingSupportingDocKeys !== [] ? 'supporting-documents' : 'permits';
        } else {
            $activeTab = $rawTab === 'supporting-documents' ? 'supporting-documents' : 'permits';
        }

        $permitsLayout = $this->buildPermitsLayoutData($site, $evaluation, $timezone, $request, $rawTab);
        $dealerClosed = config('compliance.features.dealer_operational_status') && $site->isDealerClosed();
        $showEditDialog = $canManageBaseline && ! $dealerClosed;

        return view('permits-licenses.compliance.show', [
            'pageTitle' => "{$site->operating_name} — Permits",
            'site' => $site,
            'evaluation' => $evaluation,
            'permitHistory' => $permitHistory,
            'archivedPermitHistory' => $archivedPermitHistory,
            'activeTab' => $activeTab,
            'canManageBaseline' => $canManageBaseline,
            'companies' => $showEditDialog ? Company::orderBy('legal_name')->get(['id', 'legal_name']) : collect(),
            'areas' => $showEditDialog ? Area::where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'classifications' => $showEditDialog ? Site::CLASSIFICATIONS + FacilityOption::choices(FacilityOption::CLASSIFICATION) : [],
            'facilityTypes' => $showEditDialog ? Site::FACILITY_TYPES + FacilityOption::choices(FacilityOption::TYPE) : [],
            'projectTypes' => Site::PROJECT_TYPES,
            'regions' => Site::REGIONS,
            'permitTypes' => SitePermit::TYPES,
            'currentYear' => (int) now($timezone)->year,
            'supportingCorporateDocs' => $supportingCorporateDocs,
            'lackingSupportingDocKeys' => $lackingSupportingDocKeys,
            'permitSteps' => $permitsLayout['steps'],
            'permitSections' => $permitsLayout['sections'],
            'businessPrerequisites' => $permitsLayout['businessPrerequisites'],
            'permitsCompletedCount' => $permitsLayout['completedCount'],
            'permitsCompletionPercent' => $permitsLayout['completionPercent'],
            'initialActivePermitStep' => $permitsLayout['initialActiveStep'],
        ]);
    }

    public function update(
        UpdateSiteRequest $request,
        Site $site,
        PermitAddressComparator $comparator,
        GreenPrerequisiteEvaluator $evaluator,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $data = $request->validated();
        $wasReadyForBusinessPermit = $this->isReadyForBusinessPermit($site, $evaluator);

        DB::transaction(function () use ($request, $site, $data, $comparator, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            FacilityOption::lockSelection(FacilityOption::CLASSIFICATION, $data['facility_classification'], array_keys(Site::CLASSIFICATIONS));
            FacilityOption::lockSelection(FacilityOption::TYPE, $data['facility_type'], array_keys(Site::FACILITY_TYPES));
            $oldValues = $site->only([
                'company_id', 'area_id', 'operating_name', 'facility_type',
                'facility_classification', 'has_workshop', 'project_type',
                'lease_reference_address', 'city', 'region',
            ]);

            $newAddress = trim($data['lease_reference_address']);
            $addressChanged = $site->lease_reference_address !== $newAddress;

            $site->update([
                'company_id' => $data['company_id'],
                'area_id' => $data['area_id'] ?? null,
                'operating_name' => trim($data['operating_name']),
                'facility_type' => $data['facility_type'],
                'facility_classification' => $data['facility_classification'],
                'has_workshop' => $data['facility_classification'] === '3S' ? true : (bool) $data['has_workshop'],
                'project_type' => $data['project_type'] ?? null,
                'lease_reference_address' => $newAddress,
                'city' => filled($data['city'] ?? null) ? trim((string) $data['city']) : null,
                'region' => $data['region'] ?? null,
            ]);

            if ($addressChanged) {
                $comparator->recheckSite($site);
            }

            $audit->log(
                $request,
                $site,
                'site_updated',
                "Updated site details for {$site->operating_name} ({$site->reference_code}).",
                $oldValues,
                $site->only(array_keys($oldValues))
            );
        });

        $unlockedBusinessPermit = ! $wasReadyForBusinessPermit && $this->isReadyForBusinessPermit($site, $evaluator);

        return redirect()
            ->route('permits-licenses.sites.show', $site)
            ->with('success', 'Site baseline details updated.')
            ->with('business_permit_unlocked', $unlockedBusinessPermit);
    }

    public function updateDecision(
        UpdatePrerequisiteDecisionRequest $request,
        Site $site,
        string $prerequisiteKey,
        GreenPrerequisiteEvaluator $evaluator,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless(
            in_array($prerequisiteKey, SitePermit::GREEN_PREREQUISITE_TYPES, true) || $prerequisiteKey === SitePermit::TYPE_CGLI_INSURANCE,
            404,
        );

        $data = $request->validated();
        $wasReadyForBusinessPermit = $this->isReadyForBusinessPermit($site, $evaluator);

        DB::transaction(function () use ($request, $site, $prerequisiteKey, $data, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            $existing = SitePrerequisiteDecision::query()
                ->where('site_id', $site->id)
                ->where('prerequisite_key', $prerequisiteKey)
                ->first();

            $oldValues = $existing?->only(['applicability', 'not_applicable_reason']);

            $decision = SitePrerequisiteDecision::updateOrCreate(
                [
                    'site_id' => $site->id,
                    'prerequisite_key' => $prerequisiteKey,
                ],
                [
                    'applicability' => $data['applicability'],
                    'not_applicable_reason' => $data['applicability'] === SitePrerequisiteDecision::NOT_APPLICABLE
                        ? trim((string) $data['not_applicable_reason'])
                        : null,
                    'decided_by' => $request->user()->id,
                    'decided_at' => now(),
                ]
            );

            $label = SitePermit::TYPES[$prerequisiteKey] ?? $prerequisiteKey;

            $audit->log(
                $request,
                $decision,
                'prerequisite_applicability_updated',
                "Set {$label} applicability to {$decision->applicability} for {$site->operating_name}.",
                $oldValues,
                $decision->only(['prerequisite_key', 'applicability', 'not_applicable_reason'])
            );
        });

        $unlockedBusinessPermit = ! $wasReadyForBusinessPermit && $this->isReadyForBusinessPermit($site, $evaluator);

        return redirect()
            ->route('permits-licenses.sites.show', [
                'site' => $site,
                'tab' => 'permits',
                'section' => $request->input('return_section') === 'business-permit' ? 'business-permit' : $this->sectionForPermitType($prerequisiteKey),
            ])
            ->with('success', (SitePermit::TYPES[$prerequisiteKey] ?? $prerequisiteKey).' applicability updated.')
            ->with('business_permit_unlocked', $unlockedBusinessPermit);
    }

    public function storePermit(
        StoreSitePermitRequest $request,
        Site $site,
        PermitAddressComparator $comparator,
        PermitComplianceStorage $storage,
        GreenPrerequisiteEvaluator $evaluator,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $data = $request->validated();
        $wasReadyForBusinessPermit = $this->isReadyForBusinessPermit($site, $evaluator);
        $permitType = $data['permit_type'];
        $requiresAddress = in_array($permitType, SitePermit::ADDRESS_CHECKED_TYPES, true);
        $isBir = $permitType === SitePermit::TYPE_BIR_REGISTRATION_OCN;

        $printedAddress = $requiresAddress ? ($data['printed_address'] ?? null) : null;
        $storedNewFile = null;

        try {
            $permit = DB::transaction(function () use (
                $request,
                $site,
                $data,
                $permitType,
                $isBir,
                $requiresAddress,
                $printedAddress,
                $comparator,
                $storage,
                &$storedNewFile,
                $evaluator,
                $audit
            ): SitePermit {
                $site = Site::query()->lockForUpdate()->findOrFail($site->id);
                abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
                if ($permitType === SitePermit::TYPE_PERFORMANCE_BOND && ! $evaluator->evaluate($site)['dti_renewal']['performance_bond']['required']) {
                    throw ValidationException::withMessages(['permit_type' => GreenPrerequisiteEvaluator::BOND_ELIGIBILITY_MESSAGE])
                        ->errorBag('uploadSitePermit');
                }

                $previousCurrent = SitePermit::query()
                    ->where('site_id', $site->id)
                    ->where('permit_type', $permitType)
                    ->where('is_current', true)
                    ->lockForUpdate()
                    ->get();

                $prior = $previousCurrent->first();
                if ((int) $data['current_permit_id'] !== ($prior?->id ?? 0)) {
                    throw ValidationException::withMessages([
                        'current_permit_id' => 'Reload this permit before saving. The permit version on this form is out of date.',
                    ])->errorBag('uploadSitePermit');
                }

                try {
                    SitePermitVersionPolicy::ensureExpiryCanReplaceCurrent($isBir ? null : ($data['expiry_date'] ?? null), $previousCurrent);
                } catch (ValidationException $exception) {
                    throw $exception->errorBag('uploadSitePermit');
                }

                $storedNewFile = $request->hasFile('permit_file')
                    ? $storage->store($request->file('permit_file'), "site-permits/site-{$site->id}/{$permitType}")
                    : null;
                $storedFile = $storedNewFile;
                if ($storedFile === null) {
                    if (
                        ! ($data['keep_existing_file'] ?? false)
                        || $prior === null
                        || blank($prior->file_path)
                        || ! Storage::disk('local')->exists($prior->file_path)
                    ) {
                        throw ValidationException::withMessages(['permit_file' => 'Upload a valid permit document file before saving.'])
                            ->errorBag('uploadSitePermit');
                    }

                    $storedFile = [
                        'file_path' => $prior->file_path,
                        'original_file_name' => $prior->original_file_name,
                        'mime_type' => $prior->mime_type,
                        'file_size' => $prior->file_size,
                        'file_sha256' => $prior->file_sha256,
                    ];

                    if ($requiresAddress && $printedAddress === null && filled($prior->printed_address)) {
                        $printedAddress = $prior->printed_address;
                    }
                }

                $addressComparison = $printedAddress !== null
                    ? $comparator->compare($site->lease_reference_address, $printedAddress)
                    : null;

                $maxVersion = (int) SitePermit::query()
                    ->where('site_id', $site->id)
                    ->where('permit_type', $permitType)
                    ->max('version_number');

                $permit = SitePermit::create([
                    'site_id' => $site->id,
                    'permit_type' => $permitType,
                    'version_number' => $maxVersion + 1,
                    'is_current' => true,
                    'permit_number' => $isBir
                        ? trim((string) $data['bir_ocn'])
                        : (filled($data['permit_number'] ?? null) ? trim((string) $data['permit_number']) : null),
                    'issued_date' => $data['issued_date'] ?? $prior?->issued_date,
                    'expiry_date' => $isBir ? null : ($data['expiry_date'] ?? null),
                    'dti_star_rating' => $permitType === SitePermit::TYPE_DTI_PERMIT && filled($data['dti_star_rating'] ?? null)
                        ? (int) $data['dti_star_rating']
                        : null,
                    'pco_name' => $permitType === SitePermit::TYPE_PCO_DENR_ACCREDITATION
                        ? ($data['pco_name'] ?? ($storedNewFile === null ? $prior?->pco_name : null))
                        : null,
                    'pco_covered_site_confirmed' => $permitType === SitePermit::TYPE_PCO_DENR_ACCREDITATION
                        && $storedNewFile === null && ($prior?->pco_covered_site_confirmed ?? false),
                    'bir_ocn' => $isBir ? trim((string) $data['bir_ocn']) : null,
                    'bir_tin' => $isBir ? trim((string) $data['bir_tin']) : null,
                    'file_path' => $storedFile['file_path'],
                    'original_file_name' => $storedFile['original_file_name'],
                    'mime_type' => $storedFile['mime_type'],
                    'file_size' => $storedFile['file_size'],
                    'file_sha256' => $storedFile['file_sha256'],
                    'printed_address' => $printedAddress,
                    'compared_reference_address' => $addressComparison ? $site->lease_reference_address : null,
                    'address_check_status' => $addressComparison ? $addressComparison['status'] : SitePermit::ADDRESS_NOT_APPLICABLE,
                    'address_check_message' => $addressComparison ? $addressComparison['message'] : null,
                    'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                    'uploaded_by' => $request->user()->id,
                ]);

                if ($storedNewFile && $prior) {
                    // Metadata-only edits can have several versions sharing one upload.
                    $paths = $previousCurrent->pluck('file_path')->all();
                    $site->permits()->where('permit_type', $permitType)->whereIn('file_path', $paths)
                        ->update(['file_path' => '']);
                    \App\Services\Dnd\SavedUploadCleanup::afterCommit($paths);
                }
                foreach ($previousCurrent as $old) {
                    $old->update([
                        'is_current' => false,
                        'superseded_by_id' => $permit->id,
                    ]);
                }

                $audit->log(
                    $request,
                    $permit,
                    $storedNewFile ? 'site_permit_uploaded' : 'site_permit_updated',
                    ($storedNewFile ? 'Uploaded' : 'Updated')." {$permit->typeLabel()} v{$permit->version_number} for {$site->operating_name}.",
                    $prior?->only(['id', 'version_number', 'permit_number', 'expiry_date', 'address_check_status']),
                    $permit->only(['id', 'permit_type', 'version_number', 'permit_number', 'expiry_date', 'address_check_status', 'file_sha256'])
                );

                return $permit;
            });
        } catch (Throwable $exception) {
            if ($storedNewFile !== null) {
                $storage->deleteStored($storedNewFile['file_path']);
            }
            throw $exception;
        }

        $flashType = $permit->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH ? 'warning' : 'success';
        $flashMessage = $permit->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH
            ? "{$permit->typeLabel()} saved, but a material address discrepancy keeps it Pending until confirmed or replaced."
            : ($storedNewFile
                ? "{$permit->typeLabel()} uploaded successfully."
                : "{$permit->typeLabel()} updated successfully.");

        $unlockedBusinessPermit = ! $wasReadyForBusinessPermit && $this->isReadyForBusinessPermit($site, $evaluator);

        return redirect()
            ->route('permits-licenses.sites.show', [
                'site' => $site,
                'tab' => 'permits',
                'section' => $this->sectionForPermitType($permitType),
            ])
            ->with($flashType, $flashMessage)
            ->with('business_permit_unlocked', $unlockedBusinessPermit);
    }

    public function storeSupportingDocuments(
        StoreSiteSupportingDocumentsRequest $request,
        Site $site,
        CorporateDocumentRepository $repository
    ): RedirectResponse {
        $site->loadMissing('company');
        $company = $site->company;
        abort_unless($company !== null, 404);

        $uploadedFiles = $request->file('files', []);
        $uploads = [];

        foreach (array_keys(CorporateDocument::SHARED_TYPES) as $type) {
            $file = is_array($uploadedFiles) ? ($uploadedFiles[$type] ?? null) : null;
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $uploads[] = ['file' => $file, 'data' => ['document_type' => $type]];
        }

        $documents = $repository->uploadBatch($company, $uploads, $request, $site, $request->integer('applicant_company_id'));
        $uploadedLabels = array_map(fn (CorporateDocument $document) => $document->typeLabel(), $documents);

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents'])
            ->with('success', 'Uploaded '.implode(', ', $uploadedLabels)." for {$company->legal_name}.");
    }

    public function downloadSiteFile(Request $request, Site $site, SiteFile $siteFile): StreamedResponse
    {
        $isOwnSiteFile = (int) $siteFile->site_id === (int) $site->id;
        $lease = $site->lease;
        $isCurrentLeaseFile = $lease
            && (int) $siteFile->site_lease_id === (int) $lease->id
            && collect([$lease->lease_contract_file_id, $lease->tax_declaration_file_id, $lease->rpt_file_id, $lease->site_plan_file_id])
                ->contains(fn ($id) => $id !== null && (int) $id === (int) $siteFile->id);
        abort_unless($isOwnSiteFile || $isCurrentLeaseFile, 404);

        $filePath = (string) $siteFile->file_path;
        abort_unless(
            $filePath !== ''
            && ! str_contains($filePath, '..')
            && ! str_contains($filePath, '\\')
            && ($isCurrentLeaseFile
                ? Str::startsWith($filePath, 'dnd-sites/')
                : Str::startsWith($filePath, "dnd-sites/{$site->id}/"))
            && Storage::disk('local')->exists($filePath),
            404
        );

        if ($request->isMethod('GET')) {
            foreach (GreenPrerequisiteEvaluator::DND_FILE_RELATIONS as $type => $relation) {
                if (data_get($site, $relation)?->is($siteFile)) {
                    $request->user()->unreadNotifications()->where('type', BusinessPermitFilesReceived::class)
                        ->where('data->site_id', $site->id)->whereJsonContains('data->document_types', $type)
                        ->update(['read_at' => now()]);
                    break;
                }
            }
        }

        $safeName = basename(str_replace('\\', '/', $siteFile->original_file_name ?: 'document'));
        $resolvedMime = Storage::disk('local')->mimeType($filePath) ?: ($siteFile->mime_type ?: 'application/octet-stream');

        if ($request->boolean('preview') && in_array($resolvedMime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            return Storage::disk('local')->response($filePath, $safeName, [
                'Content-Security-Policy' => 'sandbox',
                'Content-Type' => $resolvedMime,
                'Content-Disposition' => 'inline; filename="'.$safeName.'"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, private',
            ], 'inline');
        }

        return Storage::disk('local')->download($filePath, $safeName, [
            'Content-Type' => $resolvedMime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function confirmPermitAddress(
        ConfirmPermitAddressRequest $request,
        Site $site,
        SitePermit $sitePermit,
        GreenPrerequisiteEvaluator $evaluator,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless((int) $sitePermit->site_id === (int) $site->id, 404);

        if ($sitePermit->address_check_status !== SitePermit::ADDRESS_MATERIAL_MISMATCH) {
            return redirect()
                ->route('permits-licenses.sites.show', $site)
                ->with('success', 'This permit does not have a pending material address discrepancy.');
        }

        $reason = trim((string) $request->validated()['reason']);
        $wasReadyForBusinessPermit = $this->isReadyForBusinessPermit($site, $evaluator);

        DB::transaction(function () use ($request, $site, $sitePermit, $reason, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            $originalReference = $sitePermit->compared_reference_address;
            $sitePermit = $site->currentPermits()->lockForUpdate()->findOrFail($sitePermit->id);
            $request->ensureCurrentComparison($sitePermit, $originalReference);
            $oldValues = $sitePermit->only(['address_check_status', 'address_reviewed_by', 'address_review_reason']);

            $sitePermit->update([
                'address_check_status' => SitePermit::ADDRESS_CONFIRMED_SAME_SITE,
                'address_reviewed_by' => $request->user()->id,
                'address_reviewed_at' => now(),
                'address_review_reason' => $reason,
            ]);

            $audit->log(
                $request,
                $sitePermit,
                'permit_address_confirmed_same_site',
                "Confirmed same-site address override on {$sitePermit->typeLabel()} v{$sitePermit->version_number} for {$site->operating_name}.",
                $oldValues,
                $sitePermit->only(['address_check_status', 'address_reviewed_by', 'address_review_reason', 'printed_address', 'compared_reference_address'])
            );
        });

        $unlockedBusinessPermit = ! $wasReadyForBusinessPermit && $this->isReadyForBusinessPermit($site, $evaluator);

        return redirect()
            ->route('permits-licenses.sites.show', [
                'site' => $site,
                'tab' => 'permits',
                'section' => $this->sectionForPermitType($sitePermit->permit_type),
            ])
            ->with('success', "Confirmed same-site address for {$sitePermit->typeLabel()} with recorded reason.")
            ->with('business_permit_unlocked', $unlockedBusinessPermit);
    }

    private function isReadyForBusinessPermit(Site $site, GreenPrerequisiteEvaluator $evaluator): bool
    {
        $freshSite = $site->fresh([
            'company',
            'currentCorporateDocuments',
            'dealerApplication',
            'currentPermits',
            'prerequisiteDecisions',
        ]);

        return $freshSite !== null && (bool) $evaluator->evaluate($freshSite)['ready_for_business_permit'];
    }

    public function downloadPermit(
        Request $request,
        Site $site,
        SitePermit $sitePermit,
        PermitComplianceStorage $storage
    ): StreamedResponse {
        abort_unless((int) $sitePermit->site_id === (int) $site->id, 404);

        if ($request->user()->isDnd()) {
            abort_unless($sitePermit->is_current && filled($sitePermit->file_path) && $sitePermit->file_sha256 !== CompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256, 404);
        }

        if ($request->boolean('preview')) {
            return $storage->inline($sitePermit->file_path, $sitePermit->original_file_name);
        }

        return $storage->download(
            $sitePermit->file_path,
            $sitePermit->original_file_name,
            $sitePermit->mime_type
        );
    }

    private function sectionForPermitType(string $permitType): string
    {
        return match ($permitType) {
            SitePermit::TYPE_BFP_FSIC => 'bfp',
            SitePermit::TYPE_SANITARY_PERMIT => 'sanitary',
            SitePermit::TYPE_BUILDING_INSPECTION => 'building-inspection',
            SitePermit::TYPE_DTI_PERMIT => 'dti',
            SitePermit::TYPE_CGLI_INSURANCE, SitePermit::TYPE_PERFORMANCE_BOND => 'insurance',
            SitePermit::TYPE_BIR_REGISTRATION_OCN => 'bir',
            SitePermit::TYPE_DEALER_DENR, SitePermit::TYPE_PCO_DENR_ACCREDITATION, SitePermit::TYPE_DEALER_HWGR => 'denr',
            default => 'business-permit',
        };
    }

    /**
     * Build the company-level documents Permits & Licenses supplies to DND.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildSupportingCorporateDocs(Site $site): array
    {
        $currentByType = $site->company?->currentApplicantDocuments($site);

        $rows = [];
        foreach (CorporateDocument::SHARED_TYPES as $key => $label) {
            /** @var CorporateDocument|null $doc */
            $doc = $currentByType?->get($key);
            $available = $doc?->hasStoredFile() ?? false;

            $rows[] = [
                'key' => $key,
                'label' => $label,
                'available' => $available,
                'file_name' => $doc?->original_file_name ?: $doc?->downloadName(),
                'preview_url' => $available ? route('corporate-documents.download', [$doc, 'preview' => 1]) : null,
                'download_url' => $available ? route('corporate-documents.download', $doc) : null,
            ];
        }

        return $rows;
    }

    /**
     * Build the Business Permit Requirements sections & stepper state for the Permits tab
     * matching the previous dealership permits layout.
     *
     * @param  array<string, mixed>  $evaluation
     * @return array<string, mixed>
     */
    private function buildPermitsLayoutData(
        Site $site,
        array $evaluation,
        string $timezone,
        Request $request,
        string $rawTab = ''
    ): array {
        $businessPrerequisites = [];
        $today = now($timezone)->startOfDay();

        foreach ($evaluation['items'] as $key => $evalItem) {
            if ($evalItem['status'] === 'not_applicable' && $evalItem['is_auto_resolved']) {
                continue;
            }
            /** @var SitePermit|null $permit */
            $permit = $evalItem['permit'] ?? null;
            /** @var SiteFile|null $dndFile */
            $dndFile = $evalItem['dnd_file'] ?? null;
            $hasDndFile = $dndFile !== null;
            $hasPermitFile = $permit !== null && filled($permit->file_path) && Storage::disk('local')->exists($permit->file_path);
            $isAvailable = $hasPermitFile || $hasDndFile || $permit !== null;
            $isNa = ($evalItem['status'] ?? null) === 'not_applicable';
            $hasNoValidity = in_array($key, [SitePermit::TYPE_LEASE_CONTRACT, SitePermit::TYPE_RPT_DOCUMENT], true);
            $validUntil = $isNa || $hasNoValidity ? null : $permit?->expiry_date?->toDateString();
            if (! $isNa && ! $hasNoValidity && $validUntil === null && $hasDndFile) {
                $validUntil = match ($key) {
                    SitePermit::TYPE_BUILDING_PERMIT => $site->projectPlan?->building_permit_date?->toDateString(),
                    SitePermit::TYPE_OCCUPANCY_PERMIT => $site->projectPlan?->occupancy_permit_date?->toDateString(),
                    default => null,
                };
            }
            $permanent = $hasNoValidity || (! $isNa && $key === SitePermit::TYPE_TAX_DECLARATION);

            $fileName = $permit?->original_file_name ?: $dndFile?->original_file_name;
            $uploadedAt = $permit?->created_at?->timezone($timezone)->format('F j, Y')
                ?: $dndFile?->created_at?->timezone($timezone)->format('F j, Y');

            $previewUrl = null;
            $downloadUrl = null;
            if ($hasPermitFile) {
                $previewUrl = route('permits-licenses.sites.permits.download', [$site, $permit, 'preview' => 1]);
                $downloadUrl = route('permits-licenses.sites.permits.download', [$site, $permit]);
            } elseif ($hasDndFile) {
                $previewUrl = route('permits-licenses.sites.files.download', [$site, $dndFile, 'preview' => 1]);
                $downloadUrl = route('permits-licenses.sites.files.download', [$site, $dndFile]);
            }

            $businessPrerequisites[] = [
                'key' => $key,
                'label' => SitePermit::TYPES[$key] ?? $key,
                'section' => $this->sectionForPermitType($key),
                'available' => $isAvailable,
                'is_not_applicable' => $isNa,
                'file_name' => $fileName,
                'validity' => ChecklistValidity::describe($validUntil, $today, $permanent),
                'uploaded_at' => $uploadedAt,
                'preview_url' => $previewUrl,
                'download_url' => $downloadUrl,
                'permit' => $permit,
                'eval' => $evalItem,
            ];
        }

        $sections = [
            [
                'id' => 'bfp',
                'step_label' => 'BFP',
                'title' => 'BFP Certificate',
                'icon' => 'shield',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_BFP_FSIC,
                        'title' => 'BFP Certificate',
                        'document' => 'BFP / FSIC',
                        'number_label' => 'BFP / FSIC Number',
                        'has_expiry' => true,
                        'expiry_required' => true,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'icon' => 'shield',
                    ],
                ],
            ],
            [
                'id' => 'sanitary',
                'step_label' => 'Sanitary',
                'title' => 'Sanitary Permit',
                'icon' => 'droplets',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_SANITARY_PERMIT,
                        'title' => 'Sanitary Permit',
                        'document' => 'Sanitary Permit',
                        'number_label' => 'Sanitary Permit Number',
                        'has_expiry' => true,
                        'expiry_required' => true,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'icon' => 'droplets',
                    ],
                ],
            ],
            [
                'id' => 'building-inspection',
                'step_label' => 'Building Inspection',
                'title' => 'Building Inspection Certificate',
                'icon' => 'building-2',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_BUILDING_INSPECTION,
                        'title' => 'Building Inspection Certificate',
                        'document' => 'Building Inspection Certificate',
                        'number_label' => 'Certificate Number',
                        'has_expiry' => true,
                        'expiry_required' => false,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'icon' => 'building-2',
                    ],
                ],
            ],
            [
                'id' => 'dti',
                'step_label' => 'DTI',
                'title' => 'DTI Permit',
                'icon' => 'clipboard-check',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_DTI_PERMIT,
                        'title' => 'DTI Permit',
                        'document' => 'DTI Permit',
                        'number_label' => 'DTI Permit Number',
                        'has_expiry' => true,
                        'expiry_required' => true,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'has_star_rating' => true,
                        'icon' => 'clipboard-check',
                    ],
                ],
            ],
            [
                'id' => 'insurance',
                'step_label' => 'Insurance',
                'title' => 'Insurance',
                'icon' => 'shield',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_CGLI_INSURANCE,
                        'title' => 'Insurance - CGLI',
                        'document' => 'Insurance - CGLI',
                        'number_label' => 'CGLI Policy Number',
                        'has_expiry' => true,
                        'expiry_required' => true,
                        'address_checked' => false,
                        'is_green_gate' => false,
                        'dti_sub_key' => 'cgli',
                        'icon' => 'shield',
                    ],
                    [
                        'key' => SitePermit::TYPE_PERFORMANCE_BOND,
                        'title' => 'Performance Bond (5-Star DTI Renewal)',
                        'document' => 'Performance Bond',
                        'number_label' => 'Bond Policy Number',
                        'has_expiry' => true,
                        'expiry_required' => true,
                        'address_checked' => false,
                        'is_green_gate' => false,
                        'dti_sub_key' => 'performance_bond',
                        'icon' => 'shield',
                    ],
                ],
            ],
            [
                'id' => 'bir',
                'step_label' => 'BIR',
                'title' => 'BIR Registration',
                'icon' => 'landmark',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_BIR_REGISTRATION_OCN,
                        'title' => 'BIR OCN / Certificate of Registration & Branch TIN',
                        'document' => 'BIR Certificate of Registration',
                        'number_label' => 'BIR Official Certificate Number (OCN)',
                        'has_expiry' => false,
                        'expiry_required' => false,
                        'address_checked' => true,
                        'is_green_gate' => false,
                        'is_bir' => true,
                        'icon' => 'landmark',
                    ],
                ],
            ],
            [
                'id' => 'denr',
                'step_label' => 'DENR',
                'title' => 'DENR',
                'icon' => 'compass',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_DEALER_DENR,
                        'title' => 'For Dealer: DENR Certificate',
                        'document' => 'Dealer DENR Certificate',
                        'number_label' => 'DENR Certificate Number',
                        'has_expiry' => false,
                        'expiry_required' => false,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'icon' => 'award',
                    ],
                    [
                        'key' => SitePermit::TYPE_DEALER_HWGR,
                        'title' => 'For Dealer: DENR HWGR Certificate',
                        'document' => 'DENR HWGR Certificate',
                        'number_label' => 'HWGR Registration Number',
                        'has_expiry' => false,
                        'expiry_required' => false,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'icon' => 'compass',
                    ],
                    [
                        'key' => SitePermit::TYPE_PCO_DENR_ACCREDITATION,
                        'title' => 'For PCO: DENR COA',
                        'document' => 'PCO DENR COA',
                        'number_label' => 'PCO COA Number',
                        'has_expiry' => true,
                        'expiry_required' => true,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'is_pco' => true,
                        'icon' => 'award',
                    ],
                ],
            ],
        ];

        $steps = [];

        foreach ($sections as $sectionIndex => &$section) {
            $itemStatuses = [];
            $stepDocs = [];
            $summaryRows = [];
            $latestTimestamp = null;

            foreach ($section['items'] as $itemIndex => &$item) {
                $key = $item['key'];
                if ($item['is_green_gate']) {
                    $evalItem = $evaluation['items'][$key];
                    $item['eval'] = $evalItem;
                    $item['permit'] = $evalItem['permit'];
                    $item['status'] = $evalItem['status'];
                } elseif (! empty($item['is_bir'])) {
                    $bir = $evaluation['site_bir'];
                    $item['eval'] = null;
                    $item['permit'] = $bir['permit'];
                    $item['status'] = $bir['status'] === 'recorded' ? 'valid' : $bir['status'];
                } else {
                    $subKey = $item['dti_sub_key'];
                    $sub = $evaluation['dti_renewal'][$subKey];
                    $item['eval'] = null;
                    $item['dti_sub'] = $sub;
                    $item['permit'] = $sub['permit'];
                    $item['status'] = $sub['status'];
                }

                if ($item['status'] === 'not_applicable'
                    && ($item['eval']['is_auto_resolved'] ?? true)
                    && ! ($item['dti_sub']['optional'] ?? false)
                ) {
                    unset($section['items'][$itemIndex]);
                    continue;
                }

                /** @var SitePermit|null $permit */
                $permit = $item['permit'];
                $hasStoredFile = $permit !== null
                    && filled($permit->file_path)
                    && Storage::disk('local')->exists($permit->file_path);
                $uploadedAt = $permit?->updated_at ?? $permit?->created_at;
                $uploadedAtLabel = $uploadedAt?->timezone($timezone)->format('F j, Y · g:i A');
                $fileSizeLabel = $this->formatFileSize($permit?->file_size);

                $item['has_stored_file'] = $hasStoredFile;
                $item['file_name'] = $permit?->original_file_name;
                $item['file_size_label'] = $fileSizeLabel;
                $item['uploaded_at'] = $uploadedAtLabel;
                $item['uploader_name'] = $permit?->uploader?->name;
                $item['preview_url'] = $permit ? route('permits-licenses.sites.permits.download', [$site, $permit, 'preview' => 1]) : null;
                $item['download_url'] = $permit ? route('permits-licenses.sites.permits.download', [$site, $permit]) : null;
                $permanent = in_array($key, [
                    SitePermit::TYPE_BIR_REGISTRATION_OCN,
                    SitePermit::TYPE_DEALER_DENR,
                    SitePermit::TYPE_DEALER_HWGR,
                ], true);
                $item['validity'] = $item['status'] === 'not_applicable'
                    ? ChecklistValidity::describe(null, $today)
                    : ChecklistValidity::describe($permit?->expiry_date?->toDateString(), $today, $permanent);

                if ($uploadedAt !== null && ($latestTimestamp === null || $uploadedAt->gt($latestTimestamp))) {
                    $latestTimestamp = $uploadedAt;
                }

                if ($permit !== null) {
                    $stepDocs[] = [
                        'title' => $item['document'],
                        'file_name' => $permit->original_file_name ?: $item['document'],
                        'file_size_label' => $fileSizeLabel,
                        'uploaded_at' => $uploadedAtLabel,
                        'uploader_name' => $permit->uploader?->name,
                        'preview_url' => $item['preview_url'],
                        'download_url' => $item['download_url'],
                    ];
                }

                if (count($section['items']) === 1) {
                    if (! empty($item['is_bir'])) {
                        $summaryRows[] = ['label' => 'BIR OCN', 'value' => $permit?->bir_ocn ?: 'Pending', 'tone' => $permit?->bir_ocn ? 'default' : 'muted'];
                        $summaryRows[] = ['label' => 'Branch TIN', 'value' => $permit?->bir_tin ?: 'Pending', 'tone' => $permit?->bir_tin ? 'default' : 'muted'];
                    } else {
                        $summaryRows[] = ['label' => 'Permit #', 'value' => $permit?->permit_number ?: 'Pending', 'tone' => $permit?->permit_number ? 'default' : 'muted'];
                        $summaryRows[] = ['label' => 'Validity', 'value' => $permit?->expiry_date?->format('F j, Y') ?? ($item['has_expiry'] ? 'Not set' : 'No expiry'), 'tone' => $item['status'] === 'expired' ? 'danger' : 'default'];
                    }
                    if (! empty($item['has_star_rating'])) {
                        $summaryRows[] = [
                            'label' => 'Star Rating',
                            'value' => $permit?->dti_star_rating ? $permit->dti_star_rating.'-Star' : 'Rating needed',
                            'tone' => $permit?->dti_star_rating ? 'default' : 'warn',
                        ];
                    }
                    if ($permit !== null && $permit->requiresAddressCheck() && filled($permit->printed_address)) {
                        $summaryRows[] = [
                            'label' => 'Address Check',
                            'value' => $permit->isAddressCleared() ? 'Matched' : 'Pending Review',
                            'tone' => $permit->isAddressCleared() ? 'done' : 'danger',
                        ];
                    }
                } else {
                    $summaryRows[] = [
                        'label' => $item['document'],
                        'value' => match ($item['status']) {
                            'valid' => 'Uploaded',
                            'not_applicable' => 'Optional',
                            'expired' => 'Expired',
                            'address_pending' => 'Address Review',
                            'locked' => 'Locked',
                            'incomplete' => 'Incomplete',
                            default => 'Pending',
                        },
                        'tone' => match ($item['status']) {
                            'valid' => 'done',
                            'expired', 'address_pending' => 'danger',
                            'incomplete' => 'warn',
                            default => 'muted',
                        },
                    ];
                }

                $itemStatuses[] = $item['status'];
            }
            unset($item);
            if ($section['items'] === []) {
                unset($sections[$sectionIndex]);
                continue;
            }

            $section['items'] = array_values($section['items']);
            $section['status'] = PermitLifecycle::sectionProgress($itemStatuses);
            $isOptional = count(array_unique($itemStatuses)) === 1 && $itemStatuses[0] === 'not_applicable';
            $section['optional'] = $isOptional;
            $doneItemCount = collect($itemStatuses)->filter(fn (string $s): bool => in_array($s, ['valid', 'not_applicable'], true))->count();
            $totalItemCount = count($itemStatuses);

            $progressSummary = match (true) {
                $isOptional => 'Marked optional for this site',
                $section['status'] === 'completed' => null,
                $totalItemCount > 1 => "{$doneItemCount} of {$totalItemCount} resolved",
                $itemStatuses[0] === 'expired' => 'Renewal upload required',
                $itemStatuses[0] === 'address_pending' => 'Address review required',
                $itemStatuses[0] === 'rating_needed' => 'DTI star rating needed',
                default => 'Awaiting upload',
            };

            $steps[] = [
                'id' => $section['id'],
                'label' => $section['step_label'],
                'title' => $section['title'],
                'anchor' => 'section-'.$section['id'],
                'status' => $section['status'],
                'optional' => $isOptional,
                'completed_at' => $latestTimestamp?->timezone($timezone)->format('F j, Y · g:i A'),
                'progress_summary' => $progressSummary,
                'summary_rows' => $summaryRows,
                'documents' => $stepDocs,
            ];
        }
        unset($section);

        $latestBp = $site->businessPermitApplications->first();
        $bpStatus = match (true) {
            $latestBp !== null && $latestBp->isIssued() && $latestBp->isAddressCleared() => 'completed',
            $latestBp !== null || $evaluation['resolved_count'] > 0 => 'incomplete',
            default => 'pending',
        };
        $bpDocs = [];
        if ($latestBp !== null) {
            foreach (['permit' => 'Business Permit', 'receipt' => 'Official Receipt', 'ctc' => 'Certified True Copy'] as $fileKey => $docLabel) {
                $path = $latestBp->getAttribute($fileKey.'_file_path');
                $name = $latestBp->getAttribute($fileKey.'_original_file_name');
                if (filled($path) && Storage::disk('local')->exists((string) $path)) {
                    $recordedAt = $fileKey === 'permit'
                        ? ($latestBp->issued_recorded_at ?? $latestBp->updated_at)
                        : ($latestBp->getAttribute($fileKey.'_recorded_at') ?? $latestBp->updated_at);
                    $sizeBytes = Storage::disk('local')->size((string) $path);
                    $bpDocs[$fileKey] = [
                        'title' => $docLabel,
                        'file_name' => filled($name) ? (string) $name : $docLabel,
                        'file_size_label' => $this->formatFileSize($sizeBytes),
                        'uploaded_at' => $recordedAt?->timezone($timezone)->format('F j, Y · g:i A'),
                        'uploader_name' => $latestBp->issuer?->name ?? $latestBp->starter?->name,
                        'preview_url' => route('permits-licenses.sites.business-permits.download', [$site, $latestBp, $fileKey, 'preview' => 1]),
                        'download_url' => route('permits-licenses.sites.business-permits.download', [$site, $latestBp, $fileKey]),
                        'validity' => ChecklistValidity::describe(
                            $fileKey === 'permit' ? $latestBp->confirmed_expiry_date?->toDateString() : null,
                            $today,
                            $fileKey !== 'permit',
                        ),
                    ];
                }
            }
        }
        $permitStatusLabel = $latestBp
            ? (BusinessPermitApplication::STATUSES[$latestBp->status] ?? ucfirst($latestBp->status))
            : ($evaluation['ready_for_business_permit'] ? 'Ready to record' : 'Locked');
        $bpSummaryRows = [
            ['label' => 'Prerequisites', 'value' => "{$evaluation['resolved_count']}/{$evaluation['total_count']}", 'tone' => $evaluation['ready_for_business_permit'] ? 'done' : 'warn'],
            ['label' => 'Permit Status', 'value' => $permitStatusLabel, 'tone' => $bpStatus === 'completed' ? 'done' : 'default'],
        ];
        if ($latestBp?->isIssued()) {
            $bpSummaryRows[] = ['label' => 'Official Receipt', 'value' => $latestBp->hasReceipt() ? 'Recorded' : 'Pending', 'tone' => $latestBp->hasReceipt() ? 'done' : 'muted'];
            $bpSummaryRows[] = ['label' => 'CTC Copy', 'value' => $latestBp->hasCtc() ? 'Obtained' : 'Pending', 'tone' => $latestBp->hasCtc() ? 'done' : 'muted'];
        }
        array_unshift($steps, [
            'id' => 'business-permit',
            'label' => 'Business Permit',
            'title' => 'Business Permit',
            'anchor' => 'section-business-permit',
            'status_label' => $permitStatusLabel,
            'status' => $bpStatus,
            'optional' => false,
            'completed_at' => ($latestBp?->issued_recorded_at ?? $latestBp?->updated_at)?->timezone($timezone)->format('F j, Y · g:i A'),
            'progress_summary' => $bpStatus === 'completed'
                ? null
                : ($evaluation['ready_for_business_permit']
                    ? 'All prerequisites met · ready to record'
                    : "{$evaluation['resolved_count']} of {$evaluation['total_count']} prerequisites resolved"),
            'summary_rows' => $bpSummaryRows,
            'documents' => $bpDocs,
        ]);

        $completedCount = collect($steps)->where('status', 'completed')->count();
        $completionPercent = count($steps) > 0 ? (int) round(($completedCount / count($steps)) * 100) : 0;

        $validStepIds = array_column($steps, 'id');
        $requestedSection = (string) $request->query('section', '');
        $oldPermitType = (string) $request->old('permit_type', '');
        $initialActiveStep = 'business-permit';
        if ($oldPermitType !== '' && $request->session()->get('errors')?->getBag('uploadSitePermit')->any()) {
            $initialActiveStep = $this->sectionForPermitType($oldPermitType);
        } elseif ($requestedSection !== '' && in_array($requestedSection, $validStepIds, true)) {
            $initialActiveStep = $requestedSection;
        } elseif ($rawTab === 'dti-bir') {
            $initialActiveStep = 'dti';
        }

        return [
            'steps' => $steps,
            'sections' => $sections,
            'businessPrerequisites' => $businessPrerequisites,
            'completedCount' => $completedCount,
            'completionPercent' => $completionPercent,
            'initialActiveStep' => $initialActiveStep,
        ];
    }

    private function formatFileSize(?int $bytes): ?string
    {
        if ($bytes === null || $bytes <= 0) {
            return null;
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        return number_format(max($bytes / 1024, 0.1), 1).' KB';
    }
}
