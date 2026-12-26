<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Http\Requests\PermitsLicenses\StoreDocumentRenewalRequest;
use App\Models\BusinessPermitApplication;
use App\Models\BusinessPermitSubmission;
use App\Models\Site;
use App\Models\SitePermit;
use App\Services\PermitsLicenses\DocumentRenewalService;
use App\Services\PermitsLicenses\GreenPrerequisiteEvaluator;
use App\Services\PermitsLicenses\PermitAddressComparator;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitDocumentRequests;
use App\Services\PermitsLicenses\PermitsAuditLogger;
use App\Services\PermitsLicenses\SitePermitVersionPolicy;
use App\Support\TableSort;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentRenewalController extends Controller
{
    public function index(
        Request $request,
        DocumentRenewalService $service
    ): View {
        $filters = [
            'search' => trim($request->string('search')->toString()),
            'permit_type' => trim($request->string('permit_type')->toString()),
            'window' => trim($request->string('window')->toString()),
            'dealer' => trim($request->string('dealer')->toString()),
            'document_request' => PermitDocumentRequests::filterType($request->query('document_request')),
        ];

        $sort = TableSort::resolve($request, ['dealer', 'document', 'status', 'timing', 'expiry']);
        $fileExists = $service->localFileExistsChecker();
        $availableSites = $service->availableSitesForQueue($fileExists);
        $pagination = $service->paginateQueue($request, $filters, $sort, $availableSites->pluck('id'), $fileExists);

        $permitTypeOptions = [
            DocumentRenewalService::TYPE_BUSINESS_PERMIT => $service->documentLabel(DocumentRenewalService::TYPE_BUSINESS_PERMIT),
        ];
        foreach ([...SitePermit::EXPIRING_TYPES_REQUIRING_DATE, SitePermit::TYPE_BUILDING_INSPECTION] as $type) {
            $permitTypeOptions[$type] = $service->documentLabel($type);
        }

        return view('permits-licenses.renewals.index', [
            'pageTitle' => 'Permits Directory — Permits & Licenses',
            'rows' => $pagination->getCollection(),
            'pagination' => $pagination,
            'filters' => $filters,
            'sort' => $sort,
            'permitTypeOptions' => $permitTypeOptions,
            'dealerOptions' => $availableSites->pluck('operating_name', 'id'),
            'requestOptions' => PermitDocumentRequests::FILTER_OPTIONS,
            'windowOptions' => [
                'expired' => 'Expired',
                'expiring' => 'Expiring',
                'valid' => 'Active',
            ],
        ]);
    }

    public function show(
        Request $request,
        Site $site,
        string $documentType,
        DocumentRenewalService $service
    ): View {
        abort_unless($service->isValidDocumentType($documentType), 404);
        abort_unless($site->isAvailableToPermits(), 404);

        $viewModel = $service->buildRenewalViewModel($site, $documentType, $request->user());

        return view('permits-licenses.renewals.show', [
            'pageTitle' => 'Renew '.$viewModel['short_title'].' — '.$site->operating_name,
            'renewal' => $viewModel,
            'backUrl' => $this->safeBackUrl(
                $request->query('back'),
                route('permits-licenses.renewals.index')
            ),
        ]);
    }

    public function store(
        StoreDocumentRenewalRequest $request,
        Site $site,
        string $documentType,
        DocumentRenewalService $service,
        GreenPrerequisiteEvaluator $evaluator,
        PermitAddressComparator $comparator,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        abort_unless($service->isValidDocumentType($documentType), 404);
        abort_unless($site->isAvailableToPermits(), 404);

        $data = $request->validated();

        if ($documentType === DocumentRenewalService::TYPE_BUSINESS_PERMIT) {
            return $this->storeBusinessPermitRenewal(
                $request,
                $site,
                $data,
                $evaluator,
                $comparator,
                $storage,
                $audit
            );
        }

        return $this->storeSitePermitRenewal(
            $request,
            $site,
            $documentType,
            $data,
            $evaluator,
            $comparator,
            $storage,
            $audit
        );
    }

    public function file(
        Request $request,
        Site $site,
        string $documentType,
        DocumentRenewalService $service,
        PermitComplianceStorage $storage
    ): StreamedResponse {
        abort_unless($service->isValidDocumentType($documentType), 404);
        abort_unless($site->isAvailableToPermits(), 404);

        $file = $service->resolveCurrentFile($site, $documentType);
        abort_if($file === null, 404, 'No file is currently attached to this document.');

        $disposition = strtolower(trim((string) $request->query('disposition', 'inline')));
        if ($disposition === 'attachment') {
            return $storage->download(
                $file['file_path'],
                $file['original_file_name'],
                $file['mime_type']
            );
        }

        return $storage->inline(
            $file['file_path'],
            $file['original_file_name'],
            $file['mime_type']
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeBusinessPermitRenewal(
        StoreDocumentRenewalRequest $request,
        Site $site,
        array $data,
        GreenPrerequisiteEvaluator $evaluator,
        PermitAddressComparator $comparator,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $expiry = CarbonImmutable::parse((string) $data['expiry_date']);
        $issued = filled($data['issued_date'] ?? null)
            ? CarbonImmutable::parse((string) $data['issued_date'])
            : CarbonImmutable::now(config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay();
        $permitYear = $expiry->year;
        $printedAddress = $data['printed_address'] ?? null;
        $destination = route('permits-licenses.renewals.document.show', [$site, DocumentRenewalService::TYPE_BUSINESS_PERMIT]);
        $writtenPath = null;

        try {
            $application = DB::transaction(function () use (
                $request,
                $site,
                $data,
                $expiry,
                $issued,
                $permitYear,
                $printedAddress,
                $destination,
                $evaluator,
                $comparator,
                $storage,
                $audit,
                &$writtenPath
            ): BusinessPermitApplication {
                $site = Site::query()->lockForUpdate()->findOrFail($site->id);
                abort_unless($site->isAvailableToPermits(), 404);
                abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
                $check = $evaluator->evaluateForStart($site, BusinessPermitApplication::TYPE_RENEWAL);
                if (! $check['allowed']) {
                    throw ValidationException::withMessages(['prerequisites' => $check['message']])
                        ->errorBag('renewalUpload')->redirectTo($destination);
                }
                if ($site->businessPermitApplications()->where('permit_year', $permitYear)->exists()) {
                    throw ValidationException::withMessages(['permit_year' => "Use the existing Business Permit application for {$permitYear}."])
                        ->errorBag('renewalUpload')->redirectTo($destination);
                }

                $previous = $site->businessPermitApplications()->where('status', BusinessPermitApplication::STATUS_ISSUED)
                    ->orderByDesc('permit_year')->orderByDesc('id')->first();
                $permitNumber = trim((string) ($data['permit_number'] ?? '')) ?: $previous?->issued_permit_number;
                if (blank($permitNumber)) {
                    throw ValidationException::withMessages(['permit_number' => 'Enter the permit number when no current number is recorded.'])
                        ->errorBag('renewalUpload')->redirectTo($destination);
                }

                $addressComparison = $printedAddress !== null
                    ? $comparator->compare($site->lease_reference_address, $printedAddress)
                    : null;
                $defaultDec31 = sprintf('%04d-12-31', $permitYear);

                $application = BusinessPermitApplication::create([
                    'site_id' => $site->id,
                    'application_reference' => BusinessPermitApplication::nextReference($permitYear),
                    'application_type' => BusinessPermitApplication::TYPE_RENEWAL,
                    'permit_year' => $permitYear,
                    'status' => BusinessPermitApplication::STATUS_PREPARING,
                    'started_by' => $request->user()->id,
                    'started_at' => now(),
                    'ctc_status' => BusinessPermitApplication::CTC_PENDING,
                    'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                ]);

                BusinessPermitSubmission::create([
                    'business_permit_application_id' => $application->id,
                    'submission_number' => 1,
                    'submitted_at' => now(),
                    'submitted_by' => $request->user()->id,
                    'checklist_snapshot' => $evaluator->buildSubmissionSnapshot($site, $check['evaluation']),
                ]);

                $storedFile = $storage->store(
                    $request->file('permit_file'),
                    "business-permits/site-{$site->id}/app-{$application->id}"
                );
                $writtenPath = $storedFile['file_path'];

                $application->update([
                    'status' => BusinessPermitApplication::STATUS_ISSUED,
                    'issued_permit_number' => $permitNumber,
                    'issued_date' => $issued->toDateString(),
                    'printed_expiry_date' => $expiry->toDateString(),
                    'confirmed_expiry_date' => $expiry->toDateString(),
                    'expiry_override_confirmed' => $expiry->toDateString() !== $defaultDec31 && (bool) ($data['expiry_override_confirmed'] ?? false),
                    'permit_file_path' => $storedFile['file_path'],
                    'permit_original_file_name' => $storedFile['original_file_name'],
                    'permit_file_sha256' => $storedFile['file_sha256'],
                    'printed_address' => $printedAddress,
                    'compared_reference_address' => $addressComparison ? $site->lease_reference_address : null,
                    'address_check_status' => $addressComparison['status'] ?? SitePermit::ADDRESS_NOT_APPLICABLE,
                    'address_check_message' => $addressComparison['message'] ?? null,
                    'issued_by' => $request->user()->id,
                    'issued_recorded_at' => now(),
                ]);

                $audit->log(
                    $request,
                    $application,
                    'business_permit_renewed',
                    "Renewed Business Permit {$application->issued_permit_number} for {$site->operating_name} (valid until {$expiry->toDateString()}).",
                    null,
                    $application->only([
                        'application_reference',
                        'issued_permit_number',
                        'confirmed_expiry_date',
                        'address_check_status',
                        'permit_file_sha256',
                    ])
                );

                return $application;
            });
        } catch (Throwable $exception) {
            $storage->deleteStored($writtenPath);
            if ($exception instanceof ValidationException) {
                $exception->errorBag('renewalUpload')->redirectTo($destination);
            }
            throw $exception;
        }

        $mismatch = $application->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH;

        return redirect()
            ->route('permits-licenses.renewals.document.show', [
                'site' => $site,
                'documentType' => DocumentRenewalService::TYPE_BUSINESS_PERMIT,
            ])
            ->with(
                $mismatch ? 'warning' : 'success',
                $mismatch
                    ? "Business Permit renewed ({$application->issued_permit_number}), but the printed address does not match the lease reference. Confirm the address or replace the file. Receipt and CTC are recorded separately."
                    : "Business Permit renewed ({$application->issued_permit_number}). Your new file is now saved and active. Receipt and CTC are recorded separately."
            );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeSitePermitRenewal(
        StoreDocumentRenewalRequest $request,
        Site $site,
        string $permitType,
        array $data,
        GreenPrerequisiteEvaluator $evaluator,
        PermitAddressComparator $comparator,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $requiresAddress = in_array($permitType, SitePermit::ADDRESS_CHECKED_TYPES, true);
        $printedAddress = $requiresAddress ? ($data['printed_address'] ?? null) : null;

        $writtenPath = null;

        try {
            $permit = DB::transaction(function () use (
                $request,
                $site,
                $permitType,
                $data,
                $printedAddress,
                $comparator,
                $evaluator,
                $storage,
                &$writtenPath,
                $audit
            ): SitePermit {
                $site = Site::query()->lockForUpdate()->findOrFail($site->id);
                abort_unless($site->isAvailableToPermits(), 404);
                abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
                if ($permitType === SitePermit::TYPE_PERFORMANCE_BOND && ! $evaluator->evaluate($site)['dti_renewal']['performance_bond']['required']) {
                    throw ValidationException::withMessages(['permit_type' => GreenPrerequisiteEvaluator::BOND_ELIGIBILITY_MESSAGE])
                        ->errorBag('renewalUpload')->redirectTo(route('permits-licenses.renewals.document.show', [$site, $permitType]));
                }
                $previousCurrent = SitePermit::query()
                    ->where('site_id', $site->id)
                    ->where('permit_type', $permitType)
                    ->where('is_current', true)
                    ->lockForUpdate()
                    ->get();
                if ((int) $data['current_permit_id'] !== ($previousCurrent->first()?->id ?? 0)) {
                    throw ValidationException::withMessages(['current_permit_id' => 'This permit changed. Review the current version before renewing it.'])
                        ->errorBag('renewalUpload')->redirectTo(route('permits-licenses.renewals.document.show', [$site, $permitType]));
                }
                $permitNumber = trim((string) ($data['permit_number'] ?? '')) ?: $previousCurrent->first()?->permit_number;
                if (blank($permitNumber)) {
                    throw ValidationException::withMessages(['permit_number' => 'Enter the permit number when no current number is recorded.'])
                        ->errorBag('renewalUpload')->redirectTo(route('permits-licenses.renewals.document.show', [$site, $permitType]));
                }
                $today = now(config('compliance.sla.timezone', 'Asia/Manila'))->toDateString();
                try {
                    SitePermitVersionPolicy::ensureExpiryCanReplaceCurrent($data['expiry_date'] ?? null, $previousCurrent);
                } catch (ValidationException $exception) {
                    throw $exception->errorBag('renewalUpload')->redirectTo(route('permits-licenses.renewals.document.show', [$site, $permitType]));
                }

                $storedFile = $storage->store($request->file('permit_file'), "site-permits/site-{$site->id}/{$permitType}");
                $writtenPath = $storedFile['file_path'];
                $addressComparison = $printedAddress !== null
                    ? $comparator->compare($site->lease_reference_address, $printedAddress)
                    : null;

                $maxVersion = (int) SitePermit::query()
                    ->where('site_id', $site->id)
                    ->where('permit_type', $permitType)
                    ->max('version_number');

                $rating = $previousCurrent->first()?->dti_star_rating;
                if (array_key_exists('dti_star_rating', $data)) {
                    $rating = $data['dti_star_rating'];
                }

                $permit = SitePermit::create([
                    'site_id' => $site->id,
                    'permit_type' => $permitType,
                    'version_number' => $maxVersion + 1,
                    'is_current' => true,
                    'permit_number' => $permitNumber,
                    'issued_date' => $data['issued_date'] ?? $today,
                    'expiry_date' => $data['expiry_date'] ?? null,
                    'dti_star_rating' => $permitType === SitePermit::TYPE_DTI_PERMIT ? $rating : null,
                    'pco_name' => $permitType === SitePermit::TYPE_PCO_DENR_ACCREDITATION
                        ? trim((string) $data['pco_name'])
                        : null,
                    'pco_covered_site_confirmed' => false,
                    'file_path' => $storedFile['file_path'],
                    'original_file_name' => $storedFile['original_file_name'],
                    'mime_type' => $storedFile['mime_type'],
                    'file_size' => $storedFile['file_size'],
                    'file_sha256' => $storedFile['file_sha256'],
                    'printed_address' => $printedAddress,
                    'compared_reference_address' => $addressComparison ? $site->lease_reference_address : null,
                    'address_check_status' => $addressComparison['status'] ?? SitePermit::ADDRESS_NOT_APPLICABLE,
                    'address_check_message' => $addressComparison['message'] ?? null,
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
                    'site_permit_renewed',
                    "Renewed {$permit->typeLabel()} (v{$permit->version_number}) for {$site->operating_name}.",
                    $previousCurrent->first()?->only(['id', 'version_number', 'permit_number', 'expiry_date']),
                    $permit->only(['id', 'permit_type', 'version_number', 'permit_number', 'expiry_date', 'address_check_status', 'file_sha256'])
                );

                return $permit;
            });
        } catch (Throwable $exception) {
            $storage->deleteStored($writtenPath);
            throw $exception;
        }

        $mismatch = $permit->address_check_status === SitePermit::ADDRESS_MATERIAL_MISMATCH;

        return redirect()
            ->route('permits-licenses.renewals.document.show', [
                'site' => $site,
                'documentType' => $permitType,
            ])
            ->with(
                $mismatch ? 'warning' : 'success',
                $mismatch
                    ? "{$permit->typeLabel()} renewed ({$permit->permit_number}), but the printed address does not match the lease reference. Confirm the address or replace the file."
                    : "{$permit->typeLabel()} renewed ({$permit->permit_number}). Your new file is now saved."
            );
    }

    private function safeBackUrl(mixed $candidate, string $fallback): string
    {
        if (! is_string($candidate) || $candidate === '') {
            return $fallback;
        }

        if (str_starts_with($candidate, '/permits-licenses')) {
            return $candidate;
        }

        return $fallback;
    }
}
