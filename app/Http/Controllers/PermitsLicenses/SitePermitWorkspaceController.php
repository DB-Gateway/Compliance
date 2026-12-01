<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Http\Requests\PermitsLicenses\ConfirmPermitAddressRequest;
use App\Http\Requests\PermitsLicenses\StoreSitePermitRequest;
use App\Http\Requests\PermitsLicenses\StoreSiteRequest;
use App\Http\Requests\PermitsLicenses\StoreSiteSupportingDocumentsRequest;
use App\Http\Requests\PermitsLicenses\UpdatePrerequisiteDecisionRequest;
use App\Http\Requests\PermitsLicenses\UpdateSiteRequest;
use App\Models\Area;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Services\Dnd\DealerDevelopmentPersistence;
use App\Services\PermitsLicenses\CompanyDocumentDirectory;
use App\Services\PermitsLicenses\CorporateDocumentRepository;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitAddressComparator;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitsAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SitePermitWorkspaceController extends Controller
{
    public function index(Request $request, GreenPrerequisiteEvaluator $evaluator): View
    {
        $search = trim((string) $request->query('search', ''));
        $companyId = trim((string) $request->query('company_id', ''));
        $origin = trim((string) $request->query('origin', ''));
        $readiness = trim((string) $request->query('readiness', ''));

        if ($origin !== '' && ! array_key_exists($origin, Site::ORIGINS)) {
            $origin = '';
        }

        if (! in_array($readiness, ['', 'ready', 'blocked', 'expiring', 'address_pending'], true)) {
            $readiness = '';
        }

        $sites = Site::query()
            ->with([
                'company:id,legal_name',
                'area:id,name,code',
                'currentPermits.uploader:id,name',
                'currentPermits.addressReviewer:id,name',
                'prerequisiteDecisions.decider:id,name',
                'businessPermitApplications',
            ])
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('operating_name', 'like', "%{$search}%")
                    ->orWhere('reference_code', 'like', "%{$search}%")
                    ->orWhere('lease_reference_address', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhereHas('company', fn ($c) => $c->where('legal_name', 'like', "%{$search}%"));
            }))
            ->when($companyId !== '' && ctype_digit($companyId), fn ($q) => $q->where('company_id', (int) $companyId))
            ->when($origin !== '', fn ($q) => $q->where('origin_type', $origin))
            ->orderByDesc('id')
            ->get();

        $rows = $sites->map(function (Site $site) use ($evaluator): array {
            $eval = $evaluator->evaluate($site);
            $latestBp = $site->businessPermitApplications->first();

            return [
                'site' => $site,
                'evaluation' => $eval,
                'latest_bp' => $latestBp,
            ];
        });

        $totalCount = $rows->count();

        if ($readiness !== '') {
            $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();
            $rows = $rows->filter(function (array $row) use ($readiness, $today): bool {
                $eval = $row['evaluation'];

                return match ($readiness) {
                    'ready' => $eval['ready_for_business_permit'],
                    'blocked' => ! $eval['ready_for_business_permit'],
                    'expiring' => $row['site']->expiringPermits($today)->isNotEmpty(),
                    'address_pending' => $eval['address_pending_count'] > 0,
                    default => true,
                };
            })->values();
        }

        return view('permits-licenses.sites.index', [
            'pageTitle' => 'Permits — Permits & Licenses',
            'rows' => $rows,
            'totalCount' => $totalCount,
            'companies' => Company::orderBy('legal_name')->get(['id', 'legal_name']),
            'areas' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'classifications' => Site::CLASSIFICATIONS,
            'facilityTypes' => Site::FACILITY_TYPES,
            'projectTypes' => Site::PROJECT_TYPES,
            'regions' => Site::REGIONS,
            'origins' => Site::ORIGINS,
            'filters' => [
                'search' => $search,
                'company_id' => $companyId,
                'origin' => $origin,
                'readiness' => $readiness,
            ],
        ]);
    }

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
        DealerDevelopmentPersistence $dndPersistence
    ): View {
        $site->load([
            'company.currentCorporateDocuments.uploader:id,name',
            'area:id,name,code',
            'dealerApplication',
            'lease',
            'projectPlan.contractors',
            'files',
            'currentPermits.uploader:id,name',
            'currentPermits.addressReviewer:id,name',
            'permits.uploader:id,name',
            'permits.addressReviewer:id,name',
            'prerequisiteDecisions.decider:id,name',
            'businessPermitApplications.starter:id,name',
            'businessPermitApplications.issuer:id,name',
            'businessPermitApplications.addressReviewer:id,name',
            'businessPermitApplications.submissions.submitter:id,name',
            'businessPermitApplications.submissions.correctionFlagger:id,name',
        ]);

        $evaluation = $evaluator->evaluate($site);
        $permitHistory = $site->permits->groupBy('permit_type');
        $canManageBaseline = $site->canUserManageBaselineDocs($request->user());
        $timezone = config('compliance.sla.timezone', 'Asia/Manila');

        $supportingCorporateDocs = $this->buildSupportingCorporateDocs($site, $timezone);
        $lackingSupportingDocKeys = $site->company?->is_active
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

        $dndSupportingData = $this->buildReadOnlyDndFormData($site, $dndPersistence, $timezone);
        $permitsLayout = $this->buildPermitsLayoutData($site, $evaluation, $request, $rawTab, $timezone);

        return view('permits-licenses.sites.show', [
            'pageTitle' => "{$site->operating_name} — Permits",
            'site' => $site,
            'evaluation' => $evaluation,
            'permitHistory' => $permitHistory,
            'activeTab' => $activeTab,
            'canManageBaseline' => $canManageBaseline,
            'companies' => Company::orderBy('legal_name')->get(['id', 'legal_name']),
            'areas' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'classifications' => Site::CLASSIFICATIONS,
            'facilityTypes' => Site::FACILITY_TYPES,
            'projectTypes' => Site::PROJECT_TYPES,
            'regions' => Site::REGIONS,
            'permitTypes' => SitePermit::TYPES,
            'currentYear' => (int) now($timezone)->year,
            'supportingCorporateDocs' => $supportingCorporateDocs,
            'lackingSupportingDocKeys' => $lackingSupportingDocKeys,
            'dndSupportingData' => $dndSupportingData,
            'permitSteps' => $permitsLayout['steps'],
            'permitSections' => $permitsLayout['sections'],
            'dndPrerequisites' => $permitsLayout['dndPrerequisites'],
            'initialOpenPermitSection' => $permitsLayout['initialOpenSection'],
            'lackingPermitSectionIds' => $permitsLayout['lackingSectionIds'],
            'lackingPermitItemKeys' => $permitsLayout['lackingItemKeys'],
            'lackingPermitItemsBySection' => $permitsLayout['lackingItemsBySection'],
            'autoScrollLackingPermit' => $permitsLayout['autoScrollLacking'],
            'permitsCompletedCount' => $permitsLayout['completedCount'],
            'permitsCompletionPercent' => $permitsLayout['completionPercent'],
        ]);
    }

    public function update(
        UpdateSiteRequest $request,
        Site $site,
        PermitAddressComparator $comparator,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $data = $request->validated();

        DB::transaction(function () use ($request, $site, $data, $comparator, $audit): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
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
                $currentChecked = $site->currentPermits()
                    ->whereIn('permit_type', SitePermit::ADDRESS_CHECKED_TYPES)
                    ->get();

                $issued = $site->businessPermitApplications()
                    ->where('status', BusinessPermitApplication::STATUS_ISSUED)
                    ->lockForUpdate()->get();
                foreach ($currentChecked->toBase()->concat($issued) as $permit) {
                    $permit->update($comparator->recheckAttributes($newAddress, $permit->printed_address));
                }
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

        return redirect()
            ->route('permits-licenses.sites.show', $site)
            ->with('success', 'Site baseline details updated.');
    }

    public function updateDecision(
        UpdatePrerequisiteDecisionRequest $request,
        Site $site,
        string $prerequisiteKey,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless(in_array($prerequisiteKey, SitePermit::GREEN_PREREQUISITE_TYPES, true), 404);

        $data = $request->validated();

        DB::transaction(function () use ($request, $site, $prerequisiteKey, $data, $audit): void {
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

        return redirect()
            ->route('permits-licenses.sites.show', [
                'site' => $site,
                'tab' => 'permits',
                'section' => $this->sectionForPermitType($prerequisiteKey),
            ])
            ->with('success', (SitePermit::TYPES[$prerequisiteKey] ?? $prerequisiteKey).' applicability updated.');
    }

    public function storePermit(
        StoreSitePermitRequest $request,
        Site $site,
        PermitAddressComparator $comparator,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $data = $request->validated();
        $permitType = $data['permit_type'];
        $requiresAddress = in_array($permitType, SitePermit::ADDRESS_CHECKED_TYPES, true);
        $isBir = $permitType === SitePermit::TYPE_BIR_REGISTRATION_OCN;

        $printedAddress = $requiresAddress ? (string) ($data['printed_address'] ?? '') : null;

        $storedFile = $storage->store(
            $request->file('permit_file'),
            "site-permits/site-{$site->id}/{$permitType}"
        );

        try {
        $permit = DB::transaction(function () use (
            $request,
            $site,
            $data,
            $permitType,
            $isBir,
            $printedAddress,
            $comparator,
            $storedFile,
            $audit
        ): SitePermit {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            $addressComparison = $printedAddress !== null
                ? $comparator->compare($site->lease_reference_address, $printedAddress)
                : null;

            $previousCurrent = SitePermit::query()
                ->where('site_id', $site->id)
                ->where('permit_type', $permitType)
                ->where('is_current', true)
                ->lockForUpdate()
                ->get();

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
                'issued_date' => $data['issued_date'] ?? null,
                'expiry_date' => $isBir ? null : ($data['expiry_date'] ?? null),
                'dti_star_rating' => $permitType === SitePermit::TYPE_DTI_PERMIT && filled($data['dti_star_rating'] ?? null)
                    ? (int) $data['dti_star_rating']
                    : null,
                'pco_name' => $permitType === SitePermit::TYPE_PCO_DENR_ACCREDITATION
                    ? trim((string) $data['pco_name'])
                    : null,
                'pco_covered_site_confirmed' => $permitType === SitePermit::TYPE_PCO_DENR_ACCREDITATION
                    ? (bool) $data['pco_covered_site_confirmed']
                    : false,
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

            foreach ($previousCurrent as $old) {
                $old->update([
                    'is_current' => false,
                    'superseded_by_id' => $permit->id,
                ]);
            }

            $audit->log(
                $request,
                $permit,
                'site_permit_uploaded',
                "Uploaded {$permit->typeLabel()} v{$permit->version_number} for {$site->operating_name}.",
                $previousCurrent->first()?->only(['id', 'version_number', 'permit_number', 'expiry_date', 'address_check_status']),
                $permit->only(['id', 'permit_type', 'version_number', 'permit_number', 'expiry_date', 'address_check_status', 'file_sha256'])
            );

            return $permit;
        });
        } catch (Throwable $exception) {
            $storage->deleteStored($storedFile['file_path']);
            throw $exception;
        }

        $flashType = $permit->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH ? 'warning' : 'success';
        $flashMessage = $permit->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH
            ? "{$permit->typeLabel()} v{$permit->version_number} saved, but a material address discrepancy keeps it Pending until confirmed or replaced."
            : "{$permit->typeLabel()} v{$permit->version_number} uploaded successfully.";

        return redirect()
            ->route('permits-licenses.sites.show', [
                'site' => $site,
                'tab' => 'permits',
                'section' => $this->sectionForPermitType($permitType),
            ])
            ->with($flashType, $flashMessage);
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
        $uploadedLabels = [];

        foreach (array_keys(CorporateDocument::SHARED_TYPES) as $type) {
            $file = is_array($uploadedFiles) ? ($uploadedFiles[$type] ?? null) : null;
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $document = $repository->upload($company, $file, ['document_type' => $type], $request);
            $uploadedLabels[] = "{$document->typeLabel()} (v{$document->version_number})";
        }

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents'])
            ->with('success', 'Uploaded '.implode(', ', $uploadedLabels)." for {$company->legal_name}.");
    }

    public function downloadSiteFile(Request $request, Site $site, SiteFile $siteFile): StreamedResponse
    {
        abort_unless((int) $siteFile->site_id === (int) $site->id, 404);

        $filePath = (string) $siteFile->file_path;
        abort_unless(
            $filePath !== ''
            && ! str_contains($filePath, '..')
            && Str::startsWith($filePath, "dnd-sites/{$site->id}/")
            && Storage::disk('local')->exists($filePath),
            404
        );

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
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless((int) $sitePermit->site_id === (int) $site->id, 404);

        if ($sitePermit->address_check_status !== SitePermit::ADDRESS_MATERIAL_MISMATCH) {
            return redirect()
                ->route('permits-licenses.sites.show', $site)
                ->with('success', 'This permit does not have a pending material address discrepancy.');
        }

        $reason = trim((string) $request->validated()['reason']);

        DB::transaction(function () use ($request, $site, $sitePermit, $reason, $audit): void {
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

        return redirect()
            ->route('permits-licenses.sites.show', [
                'site' => $site,
                'tab' => 'permits',
                'section' => $this->sectionForPermitType($sitePermit->permit_type),
            ])
            ->with('success', "Confirmed same-site address for {$sitePermit->typeLabel()} with recorded reason.");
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
            default => 'prerequisites',
        };
    }

    /**
     * Build the 3 company-level supporting documents owned by Permits & Licenses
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
        foreach (CorporateDocument::SHARED_TYPES as $key => $label) {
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

    /**
     * Build read-only DND Dealer Development form data for the Supporting Documents tab.
     *
     * @return array<string, mixed>
     */
    private function buildReadOnlyDndFormData(
        Site $site,
        DealerDevelopmentPersistence $dndPersistence,
        string $timezone
    ): array {
        $application = $site->dealerApplication;
        $state = $application
            ? $dndPersistence->toFormState($application)
            : $this->fallbackDndFormState($site);

        $initialFiles = $application
            ? $dndPersistence->initialFilesMap(
                $application,
                fn (SiteFile $file): string => route('permits-licenses.sites.files.download', [$site, $file, 'preview' => 1])
            )
            : [];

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

        return [
            'steps' => $steps,
            'initialCompletedCount' => $completedCount,
            'initialCompletion' => $completionPercent,
            'companies' => $dndPersistence->activeCompanies(),
            'distributors' => DealerDevelopmentController::distributorOptions(),
            'companyDocumentsByCompany' => $dndPersistence->corporateDocumentsByCompany(),
            'initialFiles' => $initialFiles,
            'dealerApplicationId' => $application?->id,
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
    }

    /**
     * Synthesize DND form state for existing operating sites that were onboarded without a DealerApplication.
     *
     * @return array<string, mixed>
     */
    private function fallbackDndFormState(Site $site): array
    {
        $classification = match ($site->facility_classification) {
            '3S' => '3S (Sales, Service, Spare Parts)',
            '4S' => '4S (Sales, Service, Spare Parts, Body & Paint)',
            '2S' => '2S (Service & Spare Parts)',
            '1S' => '1S (Sales Showroom Only)',
            default => (string) ($site->facility_classification ?? ''),
        };

        $facilityType = match ($site->facility_type) {
            Site::FACILITY_TYPE_SATELLITE => 'Satellite Dealership',
            Site::FACILITY_TYPE_MAIN => 'Main Dealership',
            default => (string) ($site->facility_type ?? ''),
        };

        $lease = DealerDevelopmentController::defaultLeaseState();
        $lease['site_address'] = (string) ($site->lease_reference_address ?? '');
        $lease['city'] = (string) ($site->city ?? '');
        $lease['region'] = (string) ($site->region ?? '');

        $projectPlan = DealerDevelopmentController::defaultProjectPlanState();
        $projectPlan['project_type'] = (string) ($site->project_type ?? '');

        return [
            'id' => null,
            'reference_code' => $site->reference_code,
            'dealer_name' => $site->operating_name,
            'company_id' => (string) $site->company_id,
            'company_name' => (string) ($site->company?->legal_name ?? ''),
            'proposed_location' => (string) ($site->lease_reference_address ?? ''),
            'facility_classification' => $classification,
            'facility_type' => $facilityType,
            'remarks' => '',
            'documents' => DealerDevelopmentController::defaultDocumentsState(),
            'lease' => $lease,
            'project_plan' => $projectPlan,
            'status' => 'incomplete',
            'saved_at' => null,
        ];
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
        Request $request,
        string $rawTab,
        string $timezone
    ): array {
        $filesById = $site->files->keyBy('id');
        $lease = $site->lease;
        $plan = $site->projectPlan;

        $dndFileIds = [
            SitePermit::TYPE_LEASE_CONTRACT => $lease?->lease_contract_file_id,
            SitePermit::TYPE_TAX_DECLARATION => $lease?->tax_declaration_file_id,
            SitePermit::TYPE_RPT_DOCUMENT => $lease?->rpt_file_id,
            SitePermit::TYPE_BUILDING_PERMIT => $plan?->building_permit_file_id,
            SitePermit::TYPE_OCCUPANCY_PERMIT => $plan?->occupancy_permit_file_id,
        ];

        $dndPrerequisites = [];
        $prereqCompleteCount = 0;
        $prereqStartedCount = 0;

        foreach (SitePermit::DND_HANDOFF_TYPES as $key) {
            $evalItem = $evaluation['items'][$key] ?? null;
            /** @var SitePermit|null $permit */
            $permit = $evalItem['permit'] ?? null;
            $dndFileId = $dndFileIds[$key] ?? null;
            /** @var SiteFile|null $dndFile */
            $dndFile = $dndFileId ? $filesById->get($dndFileId) : null;

            $hasDndFile = $dndFile !== null && filled($dndFile->file_path) && Storage::disk('local')->exists($dndFile->file_path);
            $hasPermitFile = $permit !== null && filled($permit->file_path) && Storage::disk('local')->exists($permit->file_path);
            $isAvailable = $hasPermitFile || $hasDndFile || $permit !== null;
            $isNa = ($evalItem['status'] ?? null) === 'not_applicable';

            if ($isNa || ($permit !== null && ($evalItem['passes_gate'] ?? false)) || ($permit === null && $hasDndFile)) {
                $prereqCompleteCount++;
            }
            if ($isAvailable || $isNa || ($evalItem['status'] ?? null) === 'expired') {
                $prereqStartedCount++;
            }

            $fileName = $permit?->original_file_name ?: $dndFile?->original_file_name;
            $uploadedAt = $permit?->created_at?->timezone($timezone)->format('M d, Y')
                ?: $dndFile?->created_at?->timezone($timezone)->format('M d, Y');

            $previewUrl = null;
            $downloadUrl = null;
            if ($hasPermitFile) {
                $previewUrl = route('permits-licenses.sites.permits.download', [$site, $permit, 'preview' => 1]);
                $downloadUrl = route('permits-licenses.sites.permits.download', [$site, $permit]);
            } elseif ($hasDndFile) {
                $previewUrl = route('permits-licenses.sites.files.download', [$site, $dndFile, 'preview' => 1]);
                $downloadUrl = route('permits-licenses.sites.files.download', [$site, $dndFile]);
            }

            $dndPrerequisites[] = [
                'key' => $key,
                'label' => SitePermit::TYPES[$key] ?? $key,
                'available' => $isAvailable,
                'is_not_applicable' => $isNa,
                'file_name' => $fileName,
                'uploaded_at' => $uploadedAt,
                'preview_url' => $previewUrl,
                'download_url' => $downloadUrl,
                'permit' => $permit,
                'eval' => $evalItem,
            ];
        }

        $prereqStatus = match (true) {
            $prereqCompleteCount === count(SitePermit::DND_HANDOFF_TYPES) => 'completed',
            $prereqStartedCount > 0 => 'incomplete',
            default => 'pending',
        };

        $sections = [
            [
                'id' => 'bfp',
                'step_label' => 'BFP',
                'title' => 'BFP / FSIC (Fire Safety Inspection Certificate)',
                'icon' => 'shield',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_BFP_FSIC,
                        'title' => 'BFP / FSIC (Fire Safety Inspection Certificate)',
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
                'title' => 'DTI Permit & Accreditation Rating',
                'icon' => 'clipboard-check',
                'items' => [
                    [
                        'key' => SitePermit::TYPE_DTI_PERMIT,
                        'title' => 'DTI Permit & Accreditation Rating',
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
                        'title' => 'Comprehensive General Liability Insurance (CGLI)',
                        'document' => 'CGLI Policy',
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
                'title' => 'Site BIR Registration (OCN & TIN)',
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
                        'title' => 'Dealer DENR Certificate',
                        'document' => 'Dealer DENR Certificate',
                        'number_label' => 'DENR Certificate Number',
                        'has_expiry' => true,
                        'expiry_required' => false,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'icon' => 'award',
                    ],
                    [
                        'key' => SitePermit::TYPE_PCO_DENR_ACCREDITATION,
                        'title' => 'PCO DENR Certificate of Accreditation (COA)',
                        'document' => 'PCO DENR COA',
                        'number_label' => 'PCO COA Number',
                        'has_expiry' => true,
                        'expiry_required' => true,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'is_pco' => true,
                        'icon' => 'award',
                    ],
                    [
                        'key' => SitePermit::TYPE_DEALER_HWGR,
                        'title' => 'Dealer DENR Hazardous Waste Generator Registration (HWGR)',
                        'document' => 'DENR HWGR Certificate',
                        'number_label' => 'HWGR Registration Number',
                        'has_expiry' => true,
                        'expiry_required' => false,
                        'address_checked' => true,
                        'is_green_gate' => true,
                        'icon' => 'compass',
                    ],
                ],
            ],
        ];

        $steps = [
            [
                'id' => 'prerequisites',
                'label' => 'Prerequisites',
                'anchor' => 'section-prerequisites',
                'status' => $prereqStatus,
            ],
        ];

        $lackingItemKeys = [];
        $lackingSectionIds = [];
        $lackingItemsBySection = [];

        foreach ($sections as &$section) {
            $itemStatuses = [];
            $sectionLacking = [];
            foreach ($section['items'] as &$item) {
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

                $isAutoNa = (bool) ($item['eval']['is_auto_resolved'] ?? false);
                $isNonRequiredDtiSub = ! empty($item['dti_sub_key'])
                    && ! ($item['dti_sub']['required'] ?? false);
                $item['is_lacking'] = ! $isAutoNa
                    && ! $isNonRequiredDtiSub
                    && $item['status'] !== 'not_applicable'
                    && in_array($item['status'], ['missing', 'undecided', 'expired', 'incomplete', 'rating_needed'], true);

                if ($item['is_lacking']) {
                    $lackingItemKeys[] = $key;
                    $sectionLacking[] = $key;
                }

                $itemStatuses[] = $item['status'];
            }
            unset($item);

            if ($sectionLacking !== []) {
                $lackingSectionIds[] = $section['id'];
                $lackingItemsBySection[$section['id']] = $sectionLacking;
            }

            $allDone = collect($itemStatuses)->every(fn (string $s): bool => in_array($s, ['valid', 'not_applicable'], true));
            $hasActivity = collect($itemStatuses)->contains(fn (string $s): bool => in_array($s, ['valid', 'not_applicable', 'expired', 'address_pending', 'incomplete', 'rating_needed'], true));

            $section['status'] = $allDone ? 'completed' : ($hasActivity ? 'incomplete' : 'pending');
            $steps[] = [
                'id' => $section['id'],
                'label' => $section['step_label'],
                'anchor' => 'section-'.$section['id'],
                'status' => $section['status'],
            ];
        }
        unset($section);

        $latestBp = $site->businessPermitApplications->first();
        $bpStatus = match (true) {
            $latestBp !== null && $latestBp->isIssued() && $latestBp->isAddressCleared() => 'completed',
            $latestBp !== null => 'incomplete',
            default => 'pending',
        };
        $steps[] = [
            'id' => 'business-permit',
            'label' => 'Business Permit',
            'anchor' => 'section-business-permit',
            'status' => $bpStatus,
        ];

        $completedCount = collect($steps)->where('status', 'completed')->count();
        $completionPercent = count($steps) > 0 ? (int) round(($completedCount / count($steps)) * 100) : 0;

        $validStepIds = array_column($steps, 'id');
        $requestedSection = (string) $request->query('section', '');
        $oldPermitType = (string) $request->old('permit_type', '');
        $initialOpenSection = null;
        $autoScrollLacking = false;

        if ($oldPermitType !== '' && $request->session()->get('errors')?->getBag('uploadSitePermit')->any()) {
            $initialOpenSection = $this->sectionForPermitType($oldPermitType);
        } elseif ($request->session()->get('errors')?->getBag('startBusinessPermit')->any() || $rawTab === 'business-permits') {
            $initialOpenSection = 'business-permit';
        } elseif ($requestedSection !== '' && in_array($requestedSection, $validStepIds, true)) {
            $initialOpenSection = $requestedSection;
        } elseif ($rawTab === 'dti-bir') {
            $initialOpenSection = 'dti';
        } elseif ($rawTab === 'prerequisites') {
            $initialOpenSection = 'prerequisites';
        } elseif ($lackingSectionIds !== []) {
            $initialOpenSection = $lackingSectionIds[0];
            $autoScrollLacking = true;
        }

        return [
            'steps' => $steps,
            'sections' => $sections,
            'dndPrerequisites' => $dndPrerequisites,
            'bpStatus' => $bpStatus,
            'initialOpenSection' => $initialOpenSection,
            'lackingSectionIds' => $lackingSectionIds,
            'lackingItemKeys' => $lackingItemKeys,
            'lackingItemsBySection' => $lackingItemsBySection,
            'autoScrollLacking' => $autoScrollLacking,
            'completedCount' => $completedCount,
            'completionPercent' => $completionPercent,
        ];
    }
}
