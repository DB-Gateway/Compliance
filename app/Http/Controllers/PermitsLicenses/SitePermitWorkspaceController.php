<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Http\Requests\PermitsLicenses\ConfirmPermitAddressRequest;
use App\Http\Requests\PermitsLicenses\StoreSitePermitRequest;
use App\Http\Requests\PermitsLicenses\StoreSiteRequest;
use App\Http\Requests\PermitsLicenses\UpdatePrerequisiteDecisionRequest;
use App\Http\Requests\PermitsLicenses\UpdateSiteRequest;
use App\Models\Area;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\SitePrerequisiteDecision;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitAddressComparator;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitsAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function show(Request $request, Site $site, GreenPrerequisiteEvaluator $evaluator): View
    {
        $site->load([
            'company.currentCorporateDocuments.uploader:id,name',
            'area:id,name,code',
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
        $tab = (string) $request->query('tab', 'prerequisites');
        if (! in_array($tab, ['prerequisites', 'dti-bir', 'business-permits'], true)) {
            $tab = 'prerequisites';
        }

        $permitHistory = $site->permits->groupBy('permit_type');
        $canManageBaseline = $site->canUserManageBaselineDocs($request->user());

        return view('permits-licenses.sites.show', [
            'pageTitle' => "{$site->operating_name} — Permits",
            'site' => $site,
            'evaluation' => $evaluation,
            'permitHistory' => $permitHistory,
            'activeTab' => $tab,
            'canManageBaseline' => $canManageBaseline,
            'companies' => Company::orderBy('legal_name')->get(['id', 'legal_name']),
            'areas' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'classifications' => Site::CLASSIFICATIONS,
            'facilityTypes' => Site::FACILITY_TYPES,
            'projectTypes' => Site::PROJECT_TYPES,
            'regions' => Site::REGIONS,
            'permitTypes' => SitePermit::TYPES,
            'currentYear' => (int) now(config('compliance.sla.timezone', 'Asia/Manila'))->year,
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
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'prerequisites'])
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

        $targetTab = in_array($permitType, [
            SitePermit::TYPE_CGLI_INSURANCE,
            SitePermit::TYPE_PERFORMANCE_BOND,
            SitePermit::TYPE_BIR_REGISTRATION_OCN,
        ], true) ? 'dti-bir' : 'prerequisites';

        $flashType = $permit->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH ? 'warning' : 'success';
        $flashMessage = $permit->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH
            ? "{$permit->typeLabel()} v{$permit->version_number} saved, but a material address discrepancy keeps it Pending until confirmed or replaced."
            : "{$permit->typeLabel()} v{$permit->version_number} uploaded successfully.";

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => $targetTab])
            ->with($flashType, $flashMessage);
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

        $targetTab = $sitePermit->permit_type === SitePermit::TYPE_BIR_REGISTRATION_OCN ? 'dti-bir' : 'prerequisites';

        return redirect()
            ->route('permits-licenses.sites.show', ['site' => $site, 'tab' => $targetTab])
            ->with('success', "Confirmed same-site address for {$sitePermit->typeLabel()} with recorded reason.");
    }

    public function downloadPermit(
        Request $request,
        Site $site,
        SitePermit $sitePermit,
        PermitComplianceStorage $storage
    ): StreamedResponse {
        abort_unless((int) $sitePermit->site_id === (int) $site->id, 404);

        return $storage->download(
            $sitePermit->file_path,
            $sitePermit->original_file_name,
            $sitePermit->mime_type
        );
    }
}
