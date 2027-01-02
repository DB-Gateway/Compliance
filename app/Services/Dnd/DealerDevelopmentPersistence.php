<?php

namespace App\Services\Dnd;

use App\Http\Controllers\Dnd\DealerDevelopmentController;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\FacilityOption;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\SiteProjectContractor;
use App\Models\SiteProjectPlan;
use App\Models\User;
use App\Notifications\BusinessPermitFilesReceived;
use App\Services\AuditLogger;
use App\Services\PermitsLicenses\PermitAddressComparator;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DealerDevelopmentPersistence
{
    private const LEASE_SUPPORTING_FILES = [
        'tax_declaration_file' => 'tax_declaration_file_input',
        'rpt_file' => 'rpt_file_input',
        'site_plan_file' => 'lease_site_plan_input',
        'pretermination_file' => 'lease_pretermination_file_input',
    ];

    /**
     * @return array<int, array<string, string>>
     */
    public function activeCompanies(): array
    {
        return Company::query()
            ->where('is_active', true)
            ->orderBy('legal_name')
            ->select(['id', 'legal_name', 'legal_address', 'tin'])
            ->withExists(['sites', 'corporateDocuments'])->get()
            ->map($this->companyOption(...))
            ->values()
            ->all();
    }

    /** @return array{id: string, name: string, address: string, tin: string, inUse: bool} */
    public function companyOption(Company $company): array
    {
        return [
            'id' => (string) $company->id,
            'name' => $company->legal_name,
            'address' => $company->legal_address,
            'tin' => (string) ($company->tin ?? ''),
            'inUse' => ($company->sites_exists ?? $company->sites()->exists())
                || ($company->corporate_documents_exists ?? $company->corporateDocuments()->exists()),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function corporateDocumentsForApplicant(?Company $company, ?Site $site = null): array
    {
        if ($company === null || ! config('compliance.features.permits_licenses', true)) {
            return [];
        }

        return $company->currentApplicantDocuments($site)
            ->only(array_keys(CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES))
            ->sortKeys()
            ->map($this->corporateDocumentData(...))
            ->values()
            ->all();
    }

    private function corporateDocumentData(CorporateDocument $document): array
    {
        return [
            'id' => (string) $document->id,
            'type' => $document->document_type,
            'title' => $document->typeLabel(),
            'subtitle' => $document->downloadName(),
            'file_name' => $document->downloadName(),
            'mime_type' => $document->mime_type,
            'size' => $document->file_size,
            'version_number' => $document->version_number,
            'uploaded_at' => $document->created_at?->toDateString(),
            'uploaded_at_datetime' => $document->created_at?->toIso8601String(),
            'owner' => $document->document_type === CorporateDocument::TYPE_FINANCIAL_STATEMENT ? 'BIR' : 'Permits & Licenses',
            'updated_at' => $document->updated_at?->format('M d, Y'),
            'available' => $document->hasStoredFile(),
            'preview_url' => route('corporate-documents.download', [$document, 'preview' => 1]),
            'download_url' => route('corporate-documents.download', $document),
        ];
    }

    public function dispatchHistoryForDisplay(
        DealerApplication $application,
        ?Collection $filesById = null,
        ?array &$fileAvailability = null,
    ): array {
        $history = $application->corporate_dispatch_history ?? [];
        if ($history === []) {
            return [];
        }

        $documents = CorporateDocument::whereKey(collect($history)->pluck('documents')->flatten(1)->pluck('id')->unique()->all())
            ->get()->keyBy('id');
        $siteFiles = $filesById ?? $application->site->evidenceFiles()->keyBy('id');
        $disk = Storage::disk('local');
        $fileExists = static function (string $path) use ($disk, &$fileAvailability): bool {
            if ($fileAvailability === null) {
                return $disk->fileExists($path);
            }

            return $fileAvailability[$path] ??= $disk->fileExists($path);
        };

        return array_map(function (array $dispatch) use ($documents, $siteFiles, $fileExists): array {
            $dispatch['documents'] = array_map(function (array $evidence) use ($dispatch, $documents): array {
                $file = $documents->get($evidence['id']);
                $available = $file && (int) $file->company_id === (int) $dispatch['company_id']
                    && $file->document_type === $evidence['type'] && $file->hasStoredFile();

                return $evidence + ['download_url' => $available ? route('corporate-documents.download', $file) : null];
            }, $dispatch['documents']);
            $authorization = $siteFiles->get($dispatch['authorization_file_id'] ?? null);
            $dispatch['authorization_download_url'] = filled($authorization?->file_path) && $fileExists($authorization->file_path)
                ? route('dnd.dealer-development.files.download', [$authorization, 'download' => 1]) : null;

            return $dispatch;
        }, array_reverse($history));
    }

    public function dispatchWithoutVersions(DealerApplication $application, array $history): bool
    {
        return $application->other_docs_dispatched === 'yes' && ! collect($history)->contains(
            fn (array $dispatch) => (int) $dispatch['company_id'] === (int) $application->site->company_id
                && $dispatch['dispatched_date'] === $application->other_docs_dispatched_date?->toDateString()
        );
    }

    public function leaseTermsHistory(
        DealerApplication $application,
        ?Collection $filesById = null,
        ?array &$fileAvailability = null,
    ): array {
        $site = $application->site;
        $files = $filesById ?? $site->evidenceFiles()->keyBy('id');
        $disk = Storage::disk('local');
        $fileExists = static function (string $path) use ($disk, &$fileAvailability): bool {
            if ($fileAvailability === null) {
                return $disk->fileExists($path);
            }

            return $fileAvailability[$path] ??= $disk->fileExists($path);
        };

        return $site->lease?->priorTerms?->map(function ($term) use ($files, $fileExists): array {
            $snapshot = $term->terms;
            $documents = [];
            foreach ([
                'lease_contract_file_id' => 'Lease Contract', 'tax_declaration_file_id' => 'Tax Declaration',
                'rpt_file_id' => 'Real Property Tax Receipt', 'site_plan_file_id' => 'Site Plan', 'pretermination_file_id' => 'Pre-termination Document',
            ] as $key => $label) {
                $file = $files->get($snapshot[$key] ?? null);
                if ($file) {
                    $documents[] = [
                        'label' => $label,
                        'file_name' => $file->original_file_name,
                        'download_url' => filled($file->file_path) && $fileExists($file->file_path)
                            ? route('dnd.dealer-development.files.download', [$file, 'download' => 1]) : null,
                    ];
                }
            }

            return $snapshot + ['documents' => $documents];
        })->all() ?? [];
    }

    public function isDocumentsSectionComplete(array $documents, array $companyDocuments): bool
    {
        return $this->canEditDealerAgreement($documents, $companyDocuments)
            && ($documents['dealer_agreement']['status'] ?? '') === 'executed'
            && filled($documents['dealer_agreement']['executed_file'] ?? '');
    }

    public function isCorporateDocumentsComplete(array $documents, array $companyDocuments): bool
    {
        return $this->missingCompanyDocuments($companyDocuments) === []
            && ($documents['other_documents']['dispatched'] ?? '') === 'yes';
    }

    public function canEditDealerAgreement(array $documents, array $companyDocuments): bool
    {
        return ($documents['business_plan']['status'] ?? '') === 'approved'
            && filled($documents['business_plan']['final_plan_file'] ?? '')
            && ($documents['notice_of_award']['status'] ?? '') === 'signed_and_notarized'
            && filled($documents['notice_of_award']['award_file'] ?? '')
            && in_array($documents['secretary_certificate']['notarization_status'] ?? '', ['notarized', 'reused'], true)
            && filled($documents['secretary_certificate']['notarized_file'] ?? '')
            && $this->isCorporateDocumentsComplete($documents, $companyDocuments);
    }

    /** @return array<string, string> */
    public function missingCompanyDocuments(array $companyDocuments): array
    {
        $available = array_column(array_filter($companyDocuments, fn (array $doc) => $doc['available']), 'type');

        return array_diff_key(CorporateDocument::BIR_TYPES + CorporateDocument::SHARED_TYPES, array_flip($available));
    }

    public function resolveCompany(?string $companyId, ?int $linkedCompanyId = null): ?Company
    {
        $trimmedId = trim((string) $companyId);
        if ($trimmedId === '' || ! ctype_digit($trimmedId)) {
            return null;
        }

        $company = Company::query()->find((int) $trimmedId);
        if (! $company) {
            return null;
        }

        if ($company->is_active || ($linkedCompanyId !== null && (int) $company->id === $linkedCompanyId)) {
            return $company;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $uploadedFiles
     * @param  (Closure(list<string>): void)|null  $onDocumentRequestsSent
     */
    public function save(
        ?DealerApplication $existing,
        ?Company $company,
        array $data,
        array $uploadedFiles,
        ?User $user,
        ?Closure $onDocumentRequestsSent = null,
    ): DealerApplication {
        return DB::transaction(function () use ($existing, $company, $data, $uploadedFiles, $user, $onDocumentRequestsSent): DealerApplication {
            $section = $data['section'] ?? 'lease-details';
            $leaseMutation = in_array($section, ['lease-details', 'all'], true);
            $replaceSharedLease = $data['lease']['replace_shared_lease'] ?? false;
            $site = null;
            if ($existing) {
                $initial = Site::query()->findOrFail($existing->site_id);
                $ids = collect([$initial->id]);
                if ($leaseMutation && Schema::hasColumn('sites', 'current_lease_id') && $initial->current_lease_id) {
                    $ids = $ids->merge(Site::query()->where('current_lease_id', $initial->current_lease_id)->pluck('id'));
                }
                $locked = Site::query()->whereIn('id', $ids->unique()->all())->orderBy('id')->lockForUpdate()->get();
                $site = $locked->firstWhere('id', $initial->id);
                if (! $site || $site->current_lease_id !== $initial->current_lease_id) {
                    throw ValidationException::withMessages(['lease.lease_revision' => 'The dealer lease changed. Reload before saving.']);
                }
            }
            if ($replaceSharedLease && (! $site?->lease || ! Schema::hasColumn('sites', 'current_lease_id'))) {
                throw ValidationException::withMessages(['lease.lease_revision' => 'The shared lease changed. Reload before saving.']);
            }
            if ($site && $leaseMutation && Schema::hasColumn('sites', 'current_lease_id') && $site->lease
                && ($data['lease']['lease_source'] ?? 'new') !== 'existing') {
                $currentLeaseId = (int) $site->lease->id;
                $linkedIds = Site::query()->where('current_lease_id', $currentLeaseId)->orderBy('id')->pluck('id');
                Site::query()->whereIn('id', $linkedIds)->orderBy('id')->lockForUpdate()->get();
                $lockedLease = SiteLease::query()->lockForUpdate()->findOrFail($currentLeaseId);
                if ($replaceSharedLease && $linkedIds->count() <= 1) {
                    throw ValidationException::withMessages(['lease.lease_revision' => 'The lease is no longer shared. Reload before saving.']);
                }
                if ($linkedIds->count() > 1) {
                    if (! $replaceSharedLease && ! filter_var($data['lease']['shared_lease_confirmed'] ?? false, FILTER_VALIDATE_BOOL)) {
                        throw ValidationException::withMessages(['lease.shared_lease_confirmed' => 'Confirm that your changes apply to every linked dealer.']);
                    }
                    if (! hash_equals(app(LinkedLeases::class)->revision($lockedLease), (string) ($data['lease']['lease_revision'] ?? ''))) {
                        throw ValidationException::withMessages(['lease.lease_revision' => 'The shared lease changed while you were editing. Reload the latest values before saving.']);
                    }
                }
            }
            $previousUploads = $site ? SavedUploadCleanup::references($site) : [];
            if ($site?->isDealerClosed()) {
                abort_unless($data['closed_lease_only'] ?? false, 403, 'This dealer is closed.');
                if (($data['lease']['lease_source'] ?? 'new') === 'existing') {
                    app(LinkedLeases::class)->link($site, (int) $data['lease']['existing_lease_id'],
                        (string) $data['lease']['lease_revision'], (bool) $data['lease']['address_verified'], filter_var($data['lease']['replace_pending_lease'] ?? false, FILTER_VALIDATE_BOOL));
                    $site->refresh();
                }
                $storedFiles = [];
                foreach (['lease_contract_file_input', ...array_values(self::LEASE_SUPPORTING_FILES)] as $inputId) {
                    $file = $uploadedFiles[$inputId] ?? null;
                    if (! $file instanceof UploadedFile) {
                        continue;
                    }
                    $path = Storage::disk('local')->putFile("dnd-sites/{$site->id}", $file);
                    if ($path === false) {
                        throw ValidationException::withMessages(['files.'.$inputId => 'The file could not be stored. Try uploading it again.']);
                    }
                    DB::afterRollBack(fn () => Storage::disk('local')->delete($path));
                    $storedFiles[$inputId] = SiteFile::create([
                        'site_id' => $site->id, 'context' => $inputId,
                        'original_file_name' => $file->getClientOriginalName(), 'file_path' => $path,
                        'mime_type' => $file->getClientMimeType(), 'file_size' => $file->getSize(),
                        'uploaded_by' => $user?->id,
                    ]);
                }
                $site->load(['lease', 'files']);
                $siteFields = [
                    'city' => $this->nullIfEmpty($data['lease']['city']),
                    'region' => $this->nullIfEmpty($data['lease']['region']),
                ];
                if ($data['lease']['site_address'] !== '' || filled($site->lease?->site_address)) {
                    $siteFields['lease_reference_address'] = $this->nullIfEmpty($data['lease']['site_address']);
                }
                $site->update($siteFields);
                if ($site->wasChanged('lease_reference_address')) {
                    app(PermitAddressComparator::class)->recheckSite($site);
                }
                $this->saveLease($site, $replaceSharedLease ? null : $site->lease, $data['lease'], $storedFiles, $user, $data['lease_decision_submitted']);

                SavedUploadCleanup::retire($site, [...$previousUploads, ...array_column($storedFiles, 'id')]);

                return $existing->fresh(['site.company', 'site.lease', 'site.projectPlan.contractors', 'site.files']);
            }
            $applicantChanged = $site !== null && (string) $site->company_id !== (string) $company?->id;
            $existing?->refresh();
            $status = $existing?->status === 'completed' && $data['requirements_complete'] ? 'completed' : 'incomplete';
            if ($site && $leaseMutation && ($data['lease']['lease_source'] ?? 'new') === 'existing') {
                app(LinkedLeases::class)->link($site, (int) $data['lease']['existing_lease_id'],
                    (string) $data['lease']['lease_revision'], (bool) $data['lease']['address_verified'], filter_var($data['lease']['replace_pending_lease'] ?? false, FILTER_VALIDATE_BOOL));
                $site->refresh();
            }
            $existingLease = $replaceSharedLease ? null : $site?->lease;
            $leaseData = $data['lease'];
            if (! $leaseMutation && $existingLease) {
                $leaseData = array_replace($leaseData, [
                    'site_address' => (string) $existingLease->site_address, 'city' => (string) $existingLease->city,
                    'region' => (string) $existingLease->region,
                ]);
            }
            if ($leaseMutation && $existingLease && Schema::hasColumn('sites', 'current_lease_id') && $existingLease->linkedSites()->count() > 1
                && ($leaseData['lease_source'] ?? 'new') !== 'existing') {
                if (! filter_var($leaseData['shared_lease_confirmed'] ?? false, FILTER_VALIDATE_BOOL)) {
                    throw ValidationException::withMessages(['lease.shared_lease_confirmed' => 'Confirm that your changes apply to every linked dealer.']);
                }
                if (! hash_equals(app(LinkedLeases::class)->revision($existingLease), (string) ($leaseData['lease_revision'] ?? ''))) {
                    throw ValidationException::withMessages(['lease.lease_revision' => 'The shared lease changed while you were editing. Reload the latest values before saving.']);
                }
            }
            $projectPlanData = $data['project_plan'];
            $documentsData = $data['documents'];
            $classification = $this->mapFacilityClassification($data['facility_classification']);
            FacilityOption::lockSelection(FacilityOption::CLASSIFICATION, $data['facility_classification'], [
                ...array_keys(DealerDevelopmentController::facilityClassificationOptions(false)), Site::LEGACY_4S_CLASSIFICATION_LABEL,
            ]);
            FacilityOption::lockSelection(FacilityOption::TYPE, $data['facility_type'], array_keys(DealerDevelopmentController::facilityTypeOptions(false)));
            FacilityOption::lockSelection(FacilityOption::HUB, $data['facility_hub'] ?? null, DealerDevelopmentController::facilityHubOptions(false));

            $sitePayload = [
                'company_id' => $company?->id,
                'operating_name' => $data['dealer_name'],
                'origin_type' => Site::ORIGIN_DND_PROPOSAL,
                'property_tenure' => $data['property_tenure'] ?? $site?->property_tenure ?? Site::TENURE_LEASED,
                'facility_type' => $this->mapFacilityType($data['facility_type']),
                'facility_classification' => $classification,
                'has_workshop' => $site?->facility_classification === $classification
                    ? $site->has_workshop
                    : in_array($classification, ['4S', '3S', '2S', 'Service only'], true),
                'project_type' => $projectPlanData['project_type'] !== '' ? $projectPlanData['project_type'] : null,
                'city' => $leaseData['city'] !== '' ? $leaseData['city'] : null,
                'region' => $leaseData['region'] !== '' ? $leaseData['region'] : null,
                'status' => $status === 'completed' ? 'active' : 'draft',
            ];

            if ($leaseData['site_address'] !== '' || filled($existingLease?->site_address)) {
                $sitePayload['lease_reference_address'] = $this->nullIfEmpty($leaseData['site_address']);
            }

            if (array_key_exists('facility_hub', $data)) {
                $sitePayload['facility_hub'] = $this->nullIfEmpty($data['facility_hub']);
            }

            if ($site === null) {
                $site = Site::create($sitePayload + [
                    'reference_code' => Site::nextReferenceCode(),
                    'created_by' => $user?->id,
                ]);
            } else {
                $site->update($sitePayload);
                if ($site->wasChanged('lease_reference_address')) {
                    app(PermitAddressComparator::class)->recheckSite($site);
                }
            }

            $previousBidders = $site->projectPlan?->contractors()->get()->keyBy('id') ?? collect();
            $previousFiles = null;
            $bidders = [];
            foreach ($projectPlanData['contractors'] as $idx => $row) {
                $bidder = null;
                if (isset($row['id'])) {
                    $bidder = $previousBidders->pull($row['id']);
                    if (! $bidder) {
                        throw ValidationException::withMessages(['project_plan.contractors' => 'The contractor list changed. Reload the entry before saving.']);
                    }
                } elseif (! array_key_exists('id', $row) && $previousBidders->isNotEmpty()) {
                    // Older open forms have no row IDs. Only reuse an unambiguous bidder.
                    $matches = $previousBidders->where('name', $row['name']);
                    $hasPriorEvidence = false;
                    foreach (['proposal' => 'proposal_file', 'inspection' => 'inspection_report_file'] as $slot => $field) {
                        if ($row[$field] !== '' && ! isset($uploadedFiles["pp_contractor_{$slot}_{$idx}"])) {
                            $previousFiles ??= $site->evidenceFiles()->keyBy('id');
                            $owners = $previousBidders->filter(fn ($candidate) => $previousFiles
                                ->get($candidate->getAttribute($field.'_id'))?->original_file_name === $row[$field]);
                            if ($owners->isNotEmpty()) {
                                $hasPriorEvidence = true;
                                $matches = $matches->intersectByKeys($owners);
                            }
                        }
                    }
                    if ($matches->count() === 1) {
                        $bidder = $previousBidders->pull($matches->first()->id);
                    } elseif ($hasPriorEvidence) {
                        throw ValidationException::withMessages(['project_plan.contractors' => 'Reload the entry to identify the contractor for these attachments.']);
                    }
                }
                $bidders[$idx] = $bidder ?? new SiteProjectContractor;
            }

            $storedFiles = [];
            foreach ($uploadedFiles as $inputId => $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }
                $path = Storage::disk('local')->putFile("dnd-sites/{$site->id}", $file);
                if ($path === false) {
                    throw ValidationException::withMessages(['files.'.$inputId => 'The file could not be stored. Try uploading it again.']);
                }
                DB::afterRollBack(fn () => Storage::disk('local')->delete($path));
                $storedFiles[$inputId] = SiteFile::create([
                    'site_id' => $site->id,
                    'context' => $inputId,
                    'original_file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'mime_type' => $file->getClientMimeType(),
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $user?->id,
                ]);
            }

            $appPayload = [
                'site_id' => $site->id,
                'remarks' => $data['remarks'] !== '' ? $data['remarks'] : null,
                'status' => $status,
                'current_stage' => $data['current_stage'],
                'bp_status' => $this->nullIfEmpty($documentsData['business_plan']['status'] ?? ''),
                'bp_distributor' => $this->nullIfEmpty($documentsData['business_plan']['distributor'] ?? ''),
                'bp_date' => $this->nullIfEmpty($documentsData['business_plan']['date'] ?? ''),
                'bp_file_id' => $this->resolveFileId($storedFiles, 'bp_final_file_input', $documentsData['business_plan']['final_plan_file'] ?? '', $existing?->bp_file_id),
                'bp_notes' => $this->nullIfEmpty($documentsData['business_plan']['notes'] ?? ''),
                'noa_status' => $documentsData['notice_of_award']['status'] ?? 'pending',
                'noa_date' => $this->nullIfEmpty($documentsData['notice_of_award']['date'] ?? ''),
                'noa_file_id' => $this->resolveFileId($storedFiles, 'noa_award_file_input', $documentsData['notice_of_award']['award_file'] ?? '', $existing?->noa_file_id),
                'sec_cert_status' => $this->nullIfEmpty($documentsData['secretary_certificate']['notarization_status'] ?? ''),
                'sec_cert_date' => $this->nullIfEmpty($documentsData['secretary_certificate']['date'] ?? ''),
                'sec_cert_file_id' => $storedFiles['sc_notarized_file_input']->id
                    ?? (filled($documentsData['secretary_certificate']['notarized_file']) ? $existing?->sec_cert_file_id : null),
                'other_docs_dispatched' => $documentsData['other_documents']['dispatched'] ?? 'not_yet',
                'other_docs_dispatched_date' => $this->nullIfEmpty($documentsData['other_documents']['dispatched_date'] ?? ''),
                'selected_fs_id' => $this->nullIfEmpty($documentsData['other_documents']['selected_fs_id'] ?? ''),
                'selected_vat_id' => $this->nullIfEmpty($documentsData['other_documents']['selected_vat_id'] ?? ''),
                'selected_sec_id' => $this->nullIfEmpty($documentsData['other_documents']['selected_sec_id'] ?? ''),
                'selected_gis_id' => $this->nullIfEmpty($documentsData['other_documents']['selected_gis_id'] ?? ''),
                'da_status' => $documentsData['dealer_agreement']['status'] ?? 'pending',
                'da_date' => $this->nullIfEmpty($documentsData['dealer_agreement']['date'] ?? ''),
                'da_file_id' => $this->resolveFileId($storedFiles, 'da_executed_file_input', $documentsData['dealer_agreement']['executed_file'] ?? '', $existing?->da_file_id),
                'updated_by' => $user?->id,
            ];

            if ($applicantChanged) {
                $appPayload['sec_cert_signatory'] = null;
                $appPayload['sec_cert_reused'] = false;
            }

            if (isset($data['dispatch_evidence'])) {
                $dispatch = $data['dispatch_evidence'];
                $authorization = $storedFiles['sc_notarized_file_input'] ?? $site->evidenceFiles()->firstWhere('id', $appPayload['sec_cert_file_id']);
                if ($authorization && filled($authorization->file_path) && Storage::disk('local')->fileExists($authorization->file_path)) {
                    $dispatch['authorization_file_id'] = $authorization->id;
                }
                $appPayload['corporate_dispatch_history'] = [...($existing?->corporate_dispatch_history ?? []), $dispatch];
            }

            if (! empty($documentsData['additional_documents'])) {
                $additional = collect($existing?->additional_documents ?? [])->keyBy('id');
                foreach ($documentsData['additional_documents'] as $document) {
                    $id = $document['id'];
                    $inputId = DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX.$id;
                    $previousFileId = $additional->get($id)['file_id'] ?? null;
                    $removeFile = array_key_exists('file_name', $document) && blank($document['file_name']);
                    $additional->put($id, [
                        'id' => $id,
                        'name' => trim($document['name']),
                        'has_validity' => (bool) $document['has_validity'],
                        'has_document_number' => (bool) $document['has_document_number'],
                        'validity' => $document['has_validity'] ? ($document['validity'] ?? null) : null,
                        'document_number' => $document['has_document_number'] ? $this->nullIfEmpty($document['document_number'] ?? '') : null,
                        'file_id' => $storedFiles[$inputId]->id ?? ($removeFile ? null : $previousFileId),
                    ]);
                }
                $appPayload['additional_documents'] = $additional->values()->all();
            }

            if ($existing === null) {
                $application = DealerApplication::create($appPayload + [
                    'reference_code' => $site->reference_code,
                    'created_by' => $user?->id,
                ]);
            } else {
                $existing->update($appPayload);
                $application = $existing;
            }

            // saveLease mutates the model, including the draft when a renewal is promoted.
            $beforeLease = $existingLease ? clone $existingLease : null;
            $lease = $leaseMutation
                ? $this->saveLease($site, $existingLease, $leaseData, $storedFiles, $user, $data['lease_decision_submitted'])
                : $existingLease;

            $existingPlan = $site->projectPlan;
            $soas = [];
            foreach ($projectPlanData['soas'] ?? [] as $index => $row) {
                $sourceIndex = array_key_exists('source_index', $row) ? $row['source_index'] : $index;
                $existingSoa = $sourceIndex !== null ? ($existingPlan?->soas[$sourceIndex] ?? []) : [];
                $soa = [
                    'date' => $row['date'] ?? '',
                    'amount' => (string) ($row['amount'] ?? ''),
                    'paid' => (string) ($row['paid'] ?? ''),
                    'is_retention' => (bool) ($row['is_retention'] ?? false),
                    'voucher_id' => $storedFiles["pp_soa_voucher_{$index}"]->id
                        ?? (filled($row['voucher'] ?? null) ? ($existingSoa['voucher_id'] ?? null) : null),
                    'statement_id' => $storedFiles["pp_soa_statement_{$index}"]->id
                        ?? (filled($row['statement'] ?? null) ? ($existingSoa['statement_id'] ?? null) : null),
                ];
                $soas[] = $soa;
            }
            $disciplines = [];
            foreach ($projectPlanData['disciplines'] ?? [] as $key => $row) {
                $existingDisc = $existingPlan?->disciplines[$key] ?? [];
                $inputId = "pp_discipline_{$key}_file";
                $fileId = $this->resolveFileId($storedFiles, $inputId, $row['plan_file'] ?? '', $existingDisc['plan_file_id'] ?? null);
                $disciplines[$key] = [
                    'status' => $row['status'] ?? 'pending',
                    'plan_file' => $storedFiles[$inputId]->original_file_name ?? ($row['plan_file'] ?? ''),
                    'plan_file_id' => $fileId,
                ];
            }

            $projectPlan = SiteProjectPlan::updateOrCreate(
                ['site_id' => $site->id],
                [
                    'retention_percentage' => $this->nullIfEmpty($projectPlanData['retention_percentage'] ?? ''),
                    'project_type' => $this->nullIfEmpty($projectPlanData['project_type'] ?? ''),
                    'project_status' => $this->nullIfEmpty($projectPlanData['project_status'] ?? ''),
                    'start_date' => $this->nullIfEmpty($projectPlanData['start_date'] ?? ''),
                    'target_completion_date' => $this->nullIfEmpty($projectPlanData['target_completion_date'] ?? ''),
                    'revised_target_date' => $this->nullIfEmpty($projectPlanData['revised_target_date'] ?? ''),
                    'target_revision_reason' => $this->nullIfEmpty($projectPlanData['target_revision_reason'] ?? ''),
                    'actual_end_date' => $this->nullIfEmpty($projectPlanData['actual_end_date'] ?? ''),
                    'turnover_date' => $this->nullIfEmpty($projectPlanData['turnover_date'] ?? ''),
                    'punch_list_resolved' => (bool) ($projectPlanData['punch_list_resolved'] ?? false),
                    'ocular_inspection_status' => $this->nullIfEmpty($projectPlanData['ocular_inspection_status'] ?? ''),
                    'ocular_inspection_report_file_id' => $this->resolveFileId($storedFiles, 'pp_ocular_inspection_report_input', $projectPlanData['ocular_inspection_report_file'] ?? '', $existingPlan?->ocular_inspection_report_file_id),
                    'architectural_approval_status' => $this->nullIfEmpty($projectPlanData['architectural_approval_status'] ?? ''),
                    'final_architectural_plan_file_id' => $this->resolveFileId($storedFiles, 'pp_final_architectural_plan_input', $projectPlanData['final_architectural_plan_file'] ?? '', $existingPlan?->final_architectural_plan_file_id),
                    'bid_comparison_file_id' => $this->resolveFileId($storedFiles, 'pp_bid_comparison_input', $projectPlanData['bid_comparison_file'] ?? '', $existingPlan?->bid_comparison_file_id),
                    'building_permit_number' => $this->nullIfEmpty($projectPlanData['building_permit_number'] ?? ''),
                    'building_permit_date' => $this->nullIfEmpty($projectPlanData['building_permit_date'] ?? ''),
                    'building_permit_file_id' => $this->resolveFileId($storedFiles, 'pp_building_permit_file_input', $projectPlanData['building_permit_file'] ?? '', $existingPlan?->building_permit_file_id),
                    'occupancy_permit_number' => $this->nullIfEmpty($projectPlanData['occupancy_permit_number'] ?? ''),
                    'occupancy_permit_date' => $this->nullIfEmpty($projectPlanData['occupancy_permit_date'] ?? ''),
                    'occupancy_permit_file_id' => $this->resolveFileId($storedFiles, 'pp_occupancy_permit_file_input', $projectPlanData['occupancy_permit_file'] ?? '', $existingPlan?->occupancy_permit_file_id),
                    'certificate_of_completion_file_id' => $this->resolveFileId($storedFiles, 'pp_certificate_of_completion_input', $projectPlanData['certificate_of_completion_file'] ?? '', $existingPlan?->certificate_of_completion_file_id),
                    'gateway_acceptance_status' => $this->nullIfEmpty($projectPlanData['gateway_acceptance_status'] ?? 'pending'),
                    'disciplines' => $disciplines,
                    'soas' => $soas,
                ]
            );

            $projectPlan->contractors()->whereKey($previousBidders->keys()->all())->delete();
            foreach (array_values($projectPlanData['contractors'] ?? []) as $idx => $row) {
                $bidder = $bidders[$idx];
                $bidder->fill([
                    'site_project_plan_id' => $projectPlan->id,
                    'sort_order' => $idx,
                    'name' => $this->nullIfEmpty($row['name'] ?? ''),
                    'awarded' => ($row['awarded'] ?? 'no') === 'yes',
                    'bid_comparison_file_id' => $storedFiles["pp_contractor_comparison_{$idx}"]->id
                        ?? (filled($row['bid_comparison_file']) ? $bidder->bid_comparison_file_id : null),
                    'award_reason' => $bidder->award_reason ?? $this->nullIfEmpty($row['award_reason'] ?? ''),
                    'total_contract_cost' => array_key_exists('total_contract_cost', $row)
                        ? $this->nullIfEmpty($row['total_contract_cost'] ?? '')
                        : $bidder->total_contract_cost,
                    'proposal_file_id' => $this->resolveFileId($storedFiles, "pp_contractor_proposal_{$idx}", $row['proposal_file'] ?? '', $bidder->proposal_file_id),
                    'inspection_report_file_id' => $this->resolveFileId($storedFiles, "pp_contractor_inspection_{$idx}", $row['inspection_report_file'] ?? '', $bidder->inspection_report_file_id),
                ])->save();
            }

            // Only the active lease triggers a handoff, including files promoted from a renewal draft.
            $handoffs = array_keys(Arr::only($storedFiles, ['pp_building_permit_file_input', 'pp_occupancy_permit_file_input']));
            foreach (['lease_contract_file', 'tax_declaration_file', 'rpt_file'] as $field) {
                $input = $field.'_input';
                $key = $field.'_id';
                $currentId = $lease?->{$key};
                $readyIds = [$storedFiles[$input]->id ?? null, $beforeLease?->renewal_draft[$key] ?? null];
                if ($currentId && $currentId !== $beforeLease?->{$key} && in_array($currentId, $readyIds, true)) {
                    $handoffs[] = $input;
                }
            }
            $this->notifyPermits($user, $application, $site, $handoffs);

            SavedUploadCleanup::retire($site, [...$previousUploads, ...array_column($storedFiles, 'id')]);
            if ($applicantChanged || $application->wasRecentlyCreated
                || $application->wasChanged(['bp_file_id', 'bp_status', 'noa_file_id', 'noa_status'])) {
                DB::afterCommit(static function () use ($application, $onDocumentRequestsSent): void {
                    $departments = rescue(static fn () => app(DndFileRequestInbox::class)->refreshForDealer($application->id), []);
                    $onDocumentRequestsSent?->__invoke($departments);
                });
            }

            return $application->fresh([
                'site.company',
                'site.lease',
                'site.projectPlan.contractors',
                'site.files',
            ]);
        });
    }

    public function notifyPermits(?User $user, DealerApplication $dealer, Site $site, array $inputs): void
    {
        $types = array_intersect_key([
            'pp_building_permit_file_input' => SitePermit::TYPE_BUILDING_PERMIT,
            'pp_occupancy_permit_file_input' => SitePermit::TYPE_OCCUPANCY_PERMIT,
            'lease_contract_file_input' => SitePermit::TYPE_LEASE_CONTRACT,
            'tax_declaration_file_input' => SitePermit::TYPE_TAX_DECLARATION,
            'rpt_file_input' => SitePermit::TYPE_RPT_DOCUMENT,
        ], array_flip($inputs));
        if (! $types || ! $user?->isDnd() || ! config('compliance.features.permits_licenses')
            || ! config('compliance.features.dnd_document_notifications') || ! $dealer->canRequestCompanyDocuments()) {
            return;
        }
        $recipients = User::where('system_role', User::ROLE_PERMITS_LICENSES)
            ->where('account_status', User::STATUS_ACTIVE)->get();
        Notification::send($recipients, new BusinessPermitFilesReceived($site, array_values($types)));
    }

    private function saveLease(Site $site, ?SiteLease $existing, array $state, array $files, ?User $user, bool $decisionSubmitted): SiteLease
    {
        $storedFileId = $files['lease_contract_file_input']->id ?? null;
        $draft = $existing?->renewal_draft;
        $current = $existing?->termSnapshot();
        $supportingFields = array_map(fn (string $field) => $field.'_id', array_keys(self::LEASE_SUPPORTING_FILES));
        if ($existing) {
            $current += $existing->only($supportingFields);
        }
        $filename = $state['lease_contract_file'] ?? '';
        $candidate = [
            'lease_contract_file_id' => $this->resolveFileId($files, 'lease_contract_file_input', $filename,
                $draft['lease_contract_file_id'] ?? $existing?->lease_contract_file_id),
            'start_date' => $this->nullIfEmpty($state['start_date']),
            'end_date' => $this->nullIfEmpty($state['end_date']),
            'monthly_rent' => $this->nullIfEmpty($state['monthly_rent']),
            'annual_escalation' => $this->nullIfEmpty($state['annual_escalation']),
            'escalation_start_date' => $this->nullIfEmpty($state['escalation_start_date']),
            'pretermination_date' => $this->nullIfEmpty($state['pretermination_date'] ?? ''),
        ];

        $signedFileId = $current['lease_contract_file_id'] ?? null;
        $signedContract = $signedFileId ? $site->evidenceFiles()->firstWhere('id', $signedFileId) : null;
        $recordedEnd = $current['end_date'] ?? null;
        $applicableEnd = $existing?->applicableEndDate()?->toDateString();
        $decision = $decisionSubmitted ? $this->nullIfEmpty($state['renewal_intent']) : $existing?->renewal_intent;
        $expectsRenewal = in_array($decision, ['renew', 'extend'], true);
        $changesExpiry = $recordedEnd !== null && $candidate['end_date'] !== null && $candidate['end_date'] !== $recordedEnd;
        $replacesTerm = $changesExpiry && ($expectsRenewal || $candidate['end_date'] > $recordedEnd);
        $decisionDuration = $decisionSubmitted ? $this->nullIfEmpty($state['renewal_duration_months']) : $existing?->renewal_duration_months;
        $decisionEndDate = $decisionSubmitted ? $this->nullIfEmpty($state['renewal_end_date']) : $existing?->renewal_end_date?->toDateString();
        $expectedEndDate = $decisionEndDate;
        if ($expectedEndDate === null && $applicableEnd !== null && $decisionDuration !== null && (int) $decisionDuration <= 120000) {
            $expectedEndDate = CarbonImmutable::parse($applicableEnd)->addMonthsNoOverflow((int) $decisionDuration)->toDateString();
        }
        $changesTerms = $current && ($candidate['start_date'] !== $current['start_date']
            || $candidate['end_date'] !== $current['end_date']
            || $candidate['escalation_start_date'] !== $current['escalation_start_date']
            || $candidate['pretermination_date'] !== ($current['pretermination_date'] ?? null)
            || (float) $candidate['monthly_rent'] !== (float) $current['monthly_rent']
            || (float) $candidate['annual_escalation'] !== (float) $current['annual_escalation']);
        $newContract = $storedFileId ?? ($draft['lease_contract_file_id'] ?? null);
        // An expiry-only correction belongs to the current term. A new start date,
        // renewal decision, or replacement contract signals a separate term.
        $preparingReplacement = $expectsRenewal
            || $candidate['start_date'] !== ($current['start_date'] ?? null)
            || ($newContract !== null && $newContract !== $signedFileId);
        foreach (self::LEASE_SUPPORTING_FILES as $field => $input) {
            $key = $field.'_id';
            $previousId = $draft !== null && array_key_exists($key, $draft) ? $draft[$key] : ($current[$key] ?? null);
            $candidate[$key] = $this->resolveFileId($files, $input, $state[$field], $previousId);
        }
        $changesSupportingFiles = $current && array_intersect_key($candidate, array_flip($supportingFields))
            !== array_intersect_key($current, array_flip($supportingFields));
        $pending = null;
        $promoted = false;

        if ($decisionSubmitted && $decision === 'end' && $draft) {
            $candidate = $current;
        } elseif ($recordedEnd !== null && filled($signedContract?->file_path)
            && $preparingReplacement && ($replacesTerm || $draft !== null || ($expectsRenewal && ($storedFileId || $changesTerms || $changesSupportingFiles)))) {
            $draftFile = $newContract !== null && $newContract !== $storedFileId ? $site->evidenceFiles()->firstWhere('id', $newContract) : null;
            $hasReplacement = $storedFileId !== null || (filled($draftFile?->file_path) && Storage::disk('local')->fileExists($draftFile->file_path));
            if ($replacesTerm && $candidate['end_date'] > $applicableEnd
                && (! $expectsRenewal || $expectedEndDate === null || $candidate['end_date'] === $expectedEndDate)
                && filled($candidate['start_date']) && filled($candidate['monthly_rent']) && $hasReplacement
                && $candidate['lease_contract_file_id'] === $newContract && $newContract !== $signedFileId) {
                $existing->priorTerms()->create(['terms' => $current + $existing->only([
                    'renewal_intent', 'renewal_duration_months', 'renewal_end_date',
                ])]);
                $promoted = true;
            } else {
                $pending = $candidate;
                $candidate = $current;
            }
        }

        if ($promoted || (! $decisionSubmitted && ($candidate['end_date'] !== $recordedEnd
            || $candidate['pretermination_date'] !== ($current['pretermination_date'] ?? null)))) {
            $decision = null;
            $decisionDuration = null;
            $decisionEndDate = null;
        }

        $attributes = $candidate + [
            'site_address' => $this->nullIfEmpty($state['site_address']),
            'lot_area' => $this->nullIfEmpty($state['lot_area']),
            'city' => $this->nullIfEmpty($state['city']),
            'region' => $this->nullIfEmpty($state['region']),
            'renewal_intent' => $decision,
            'renewal_duration_months' => $decisionDuration,
            'renewal_end_date' => $decisionEndDate,
            'renewal_draft' => $pending,
        ];
        $lease = $existing ?? new SiteLease(['site_id' => ($state['replace_shared_lease'] ?? false)
            && SiteLease::where('site_id', $site->id)->exists() ? null : $site->id]);
        $decisionFields = ['end_date', 'renewal_intent', 'renewal_duration_months', 'renewal_end_date'];
        $oldDecision = $existing?->only($decisionFields);
        $lease->forceFill($attributes)->save();
        if (($lease->wasRecentlyCreated && $lease->renewal_intent)
            || $lease->wasChanged(['renewal_intent', 'renewal_duration_months', 'renewal_end_date'])) {
            app(AuditLogger::class)->record(
                action: 'lease_renewal_decision',
                module: AuditLog::MODULE_DEALER_DEVELOPMENT,
                description: "Updated lease decision for {$site->operating_name}.",
                subject: $lease,
                oldValues: $oldDecision,
                newValues: $lease->only($decisionFields),
                actor: $user,
            );
        }
        if (Schema::hasColumn('sites', 'current_lease_id')) {
            $site->forceFill(['current_lease_id' => $lease->id])->save();
        }
        $sharedLocation = [
            'lease_reference_address' => $lease->site_address,
            'city' => $lease->city,
            'region' => $lease->region,
        ];
        foreach (Schema::hasColumn('sites', 'current_lease_id') ? $lease->linkedSites()->get() : collect() as $linkedSite) {
            $linkedSite->fill($sharedLocation);
            if ($linkedSite->isDirty(['lease_reference_address', 'city', 'region'])) {
                $linkedSite->save();
                app(PermitAddressComparator::class)->recheckSite($linkedSite);
            }
        }

        $evidenceIds = array_filter(array_merge(
            array_values(array_intersect_key($candidate, array_flip(['lease_contract_file_id', ...array_map(fn ($field) => $field.'_id', array_keys(self::LEASE_SUPPORTING_FILES))]))),
            array_values(array_intersect_key($pending ?? [], array_flip(['lease_contract_file_id', ...array_map(fn ($field) => $field.'_id', array_keys(self::LEASE_SUPPORTING_FILES))]))),
        ));
        foreach ($lease->priorTerms()->get(['terms']) as $priorTerm) {
            foreach (['lease_contract_file_id', 'tax_declaration_file_id', 'rpt_file_id', 'site_plan_file_id', 'pretermination_file_id'] as $field) {
                if (! empty($priorTerm->terms[$field])) {
                    $evidenceIds[] = $priorTerm->terms[$field];
                }
            }
        }
        if ($evidenceIds && Schema::hasColumn('site_files', 'site_lease_id')) {
            SiteFile::whereIn('id', array_unique($evidenceIds))->update(['site_lease_id' => $lease->id, 'site_id' => null]);
        }

        return $lease;
    }

    /**
     * @return array<string, mixed>
     */
    public function toFormState(
        DealerApplication $application,
        bool $includeRenewalDraft = false,
        bool $forListing = false,
        ?Collection $filesById = null,
        ?array &$fileAvailability = null,
        bool $verifyEvidence = false,
        ?Collection $linkedSites = null,
    ): array {
        $site = $application->site;
        $company = $site->company;
        $lease = $site->lease;
        $projectPlan = $site->projectPlan;
        $filesById ??= $site->evidenceFiles()->keyBy('id');

        $fileName = fn (?int $id): string => $id ? (string) ($filesById->get($id)?->original_file_name ?? '') : '';
        $fileAvailable = function ($file) use (&$fileAvailability): bool {
            if (! $file || blank($file->file_path)) {
                return false;
            }
            if ($fileAvailability === null) {
                return Storage::disk('local')->fileExists($file->file_path);
            }

            return $fileAvailability[$file->file_path] ??= Storage::disk('local')->fileExists($file->file_path);
        };
        $uploadedFileName = function (?int $id, ?string $context = null) use ($filesById, $fileAvailable, $site): string {
            $file = $filesById->get($id);

            return $file && (int) $file->site_id === (int) $site->id
                && ($context === null || $file->context === $context) && $fileAvailable($file)
                ? $file->original_file_name
                : '';
        };
        // Editable state retains existing references when storage is temporarily unavailable.
        $retainNames = ! $verifyEvidence && ! $forListing;
        $mappedFileName = fn (?int $id, ?string $context = null): string => $retainNames
            ? $fileName($id)
            : $uploadedFileName($id, $context);

        $documents = array_replace_recursive(DealerDevelopmentController::defaultDocumentsState(), [
            'additional_documents' => $forListing ? [] : $this->additionalDocumentsForForm($application, $filesById),
            'business_plan' => [
                'status' => (string) ($application->bp_status ?? ''),
                'distributor' => (string) ($application->bp_distributor ?? ''),
                'date' => $application->bp_date?->toDateString() ?? '',
                'final_plan_file' => $mappedFileName($application->bp_file_id, 'bp_final_file_input'),
                'notes' => (string) ($application->bp_notes ?? ''),
            ],
            'notice_of_award' => [
                'status' => $application->noa_status ?? 'pending',
                'date' => $application->noa_file_id ? ($application->noa_date?->toDateString() ?? '') : '',
                'award_file' => $mappedFileName($application->noa_file_id, 'noa_award_file_input'),
            ],
            'secretary_certificate' => [
                'notarization_status' => DealerApplication::normalizeSecretaryCertificateStatus($application->sec_cert_status),
                'date' => $application->sec_cert_date?->toDateString() ?? '',
                'notarized_file' => $mappedFileName($application->sec_cert_file_id, 'sc_notarized_file_input'),
            ],
            'other_documents' => [
                'dispatched' => (string) ($application->other_docs_dispatched ?? 'not_yet'),
                'dispatched_date' => $application->other_docs_dispatched_date?->toDateString() ?? '',
                'selected_fs_id' => (string) ($application->selected_fs_id ?? ''),
                'selected_vat_id' => (string) ($application->selected_vat_id ?? ''),
                'selected_sec_id' => (string) ($application->selected_sec_id ?? ''),
                'selected_gis_id' => (string) ($application->selected_gis_id ?? ''),
            ],
            'dealer_agreement' => [
                'status' => (string) ($application->da_status ?? 'pending'),
                'date' => $application->da_date?->toDateString() ?? '',
                'executed_file' => $mappedFileName($application->da_file_id, 'da_executed_file_input'),
            ],
        ]);

        $leaseState = array_replace(DealerDevelopmentController::defaultLeaseState(), $lease ? [
            'lease_contract_file' => $fileName($lease->lease_contract_file_id),
            'tax_declaration_file' => $fileName($lease->tax_declaration_file_id),
            'rpt_file' => $fileName($lease->rpt_file_id),
            'site_plan_file' => $fileName($lease->site_plan_file_id),
            'pretermination_file' => $fileName($lease->pretermination_file_id),
            'site_address' => (string) ($lease->site_address ?? ''),
            'lot_area' => $lease->lot_area !== null ? rtrim(rtrim((string) $lease->lot_area, '0'), '.') : '',
            'city' => (string) ($lease->city ?? ''),
            'region' => (string) ($lease->region ?? ''),
            'start_date' => $lease->start_date?->toDateString() ?? '',
            'end_date' => $lease->end_date?->toDateString() ?? '',
            'applicable_end_date' => $lease->applicableEndDate()?->toDateString() ?? '',
            'monthly_rent' => $lease->monthly_rent !== null ? rtrim(rtrim((string) $lease->monthly_rent, '0'), '.') : '',
            'annual_escalation' => $lease->annual_escalation !== null ? rtrim(rtrim((string) $lease->annual_escalation, '0'), '.') : '',
            'escalation_start_date' => $lease->escalation_start_date?->toDateString() ?? '',
            'pretermination_date' => $lease->pretermination_date?->toDateString() ?? '',
            'renewal_intent' => (string) ($lease->renewal_intent ?? ''),
            'renewal_duration_months' => (string) ($lease->renewal_duration_months ?? ''),
            'renewal_end_date' => $lease->renewal_end_date?->toDateString() ?? '',
        ] : []);
        $linkedSites = $linkedSites ?? (! $forListing && $lease && Site::hasCurrentLeaseColumn()
            ? $lease->linkedSites()->with(['company', 'dealerApplication'])->get() : collect());
        $leaseState += [
            'lease_source' => 'new', 'existing_lease_id' => '', 'address_verified' => false,
            'uses_existing_lease' => $lease?->site_id !== null && (int) $lease->site_id !== (int) $site->id,
            'shared_lease_confirmed' => false,
            'lease_revision' => ! $forListing && $lease ? app(LinkedLeases::class)->revision($lease) : '',
            'is_shared' => $linkedSites->count() > 1,
            'shared_lease_dealers' => LinkedLeases::sharedDealerSummaries($linkedSites),
            'linked_dealers' => $linkedSites
                ->filter(fn (Site $linkedSite) => $linkedSite->isDealerActive() && $linkedSite->dealerApplication)
                ->map(fn (Site $linkedSite) => [
                    'id' => $linkedSite->id, 'dealer_application_id' => $linkedSite->dealerApplication->id,
                    'name' => $linkedSite->operating_name, 'reference' => $linkedSite->reference_code,
                    'company' => $linkedSite->company?->legal_name,
                ])->values()->all(),
        ];
        $requiredPropertyFiles = [
            'tax_declaration_file_input' => $lease?->taxDeclarationFile,
            'rpt_file_input' => $lease?->rptFile,
        ];
        if ($site->property_tenure !== Site::TENURE_OWNED) {
            $requiredPropertyFiles['lease_contract_file_input'] = $lease?->leaseContractFile;
        }
        $leaseState['primary_documents_available'] = $lease !== null
            && collect($requiredPropertyFiles)->every(fn (?SiteFile $file, string $context): bool => $file?->context === $context
                && ($file->site_lease_id === null
                    ? $lease->site_id !== null && (int) $file->site_id === (int) $lease->site_id
                    : (int) $file->site_lease_id === (int) $lease->id)
                && $fileAvailable($file)
            );

        if ($includeRenewalDraft && $lease?->renewal_draft !== null) {
            foreach (array_diff(SiteLease::TERM_FIELDS, ['lease_contract_file_id']) as $field) {
                $leaseState[$field] = (string) ($lease->renewal_draft[$field] ?? '');
            }
            $leaseState['lease_contract_file'] = $fileName($lease->renewal_draft['lease_contract_file_id'] ?? null);
            foreach (self::LEASE_SUPPORTING_FILES as $field => $input) {
                $key = $field.'_id';
                if (array_key_exists($key, $lease->renewal_draft)) {
                    $leaseState[$field] = $fileName($lease->renewal_draft[$key]);
                }
            }
        }

        $contractors = $projectPlan?->contractors->map(fn (SiteProjectContractor $c) => [
            'id' => $c->id,
            'name' => (string) ($c->name ?? ''),
            'awarded' => $c->awarded ? 'yes' : 'no',
            'bid_comparison' => (string) ($c->bid_comparison ?? ''),
            'bid_comparison_file' => $mappedFileName($c->bid_comparison_file_id),
            'award_reason' => (string) ($c->award_reason ?? ''),
            'total_contract_cost' => (string) ($c->total_contract_cost ?? ''),
            'proposal_file' => $mappedFileName($c->proposal_file_id),
            'inspection_report_file' => $mappedFileName($c->inspection_report_file_id),
        ])->values()->all() ?? [];

        $disciplines = [];
        foreach (array_keys(DealerDevelopmentController::engineeringDisciplines()) as $key) {
            $row = $projectPlan?->disciplines[$key] ?? [];
            $disciplines[$key] = [
                'status' => (string) ($row['status'] ?? 'pending'),
                'plan_file' => $mappedFileName($row['plan_file_id'] ?? null),
            ];
        }

        $projectPlanState = array_replace(DealerDevelopmentController::defaultProjectPlanState(), $projectPlan ? [
            'soas' => array_map(fn (array $row) => [
                'date' => $row['date'], 'amount' => $row['amount'], 'paid' => $row['paid'],
                'is_retention' => (bool) ($row['is_retention'] ?? false),
                'voucher' => $mappedFileName($row['voucher_id'] ?? null),
                'statement' => $mappedFileName($row['statement_id'] ?? null),
            ], $projectPlan->soas ?? []),
            'retention_percentage' => (string) ($projectPlan->retention_percentage ?? ''),
            'project_type' => (string) ($projectPlan->project_type ?? ''),
            'project_status' => (string) ($projectPlan->project_status ?? ''),
            'start_date' => $projectPlan->start_date?->toDateString() ?? '',
            'target_completion_date' => $projectPlan->target_completion_date?->toDateString() ?? '',
            'revised_target_date' => $projectPlan->revised_target_date?->toDateString() ?? '',
            'target_revision_reason' => (string) ($projectPlan->target_revision_reason ?? ''),
            'actual_end_date' => $projectPlan->actual_end_date?->toDateString() ?? '',
            'turnover_date' => $projectPlan->turnover_date?->toDateString() ?? '',
            'punch_list_resolved' => (bool) $projectPlan->punch_list_resolved,
            'ocular_inspection_status' => (string) ($projectPlan->ocular_inspection_status ?? ''),
            'ocular_inspection_report_file' => $mappedFileName($projectPlan->ocular_inspection_report_file_id, 'pp_ocular_inspection_report_input'),
            'architectural_approval_status' => (string) ($projectPlan->architectural_approval_status ?? ''),
            'final_architectural_plan_file' => $mappedFileName($projectPlan->final_architectural_plan_file_id, 'pp_final_architectural_plan_input'),
            'contractors' => $contractors !== [] ? $contractors : DealerDevelopmentController::defaultProjectPlanState()['contractors'],
            'bid_comparison_file' => $mappedFileName($projectPlan->bid_comparison_file_id, 'pp_bid_comparison_input'),
            'building_permit_number' => (string) ($projectPlan->building_permit_number ?? ''),
            'building_permit_date' => $projectPlan->building_permit_date?->toDateString() ?? '',
            'building_permit_file' => $mappedFileName($projectPlan->building_permit_file_id, 'pp_building_permit_file_input'),
            'occupancy_permit_number' => (string) ($projectPlan->occupancy_permit_number ?? ''),
            'occupancy_permit_date' => $projectPlan->occupancy_permit_date?->toDateString() ?? '',
            'occupancy_permit_file' => $mappedFileName($projectPlan->occupancy_permit_file_id, 'pp_occupancy_permit_file_input'),
            'disciplines' => $disciplines,
            'gateway_acceptance_status' => $projectPlan->gateway_acceptance_status ?? 'pending',
            'certificate_of_completion_file' => $mappedFileName($projectPlan->certificate_of_completion_file_id, 'pp_certificate_of_completion_input'),
        ] : []);

        return [
            'id' => $application->id,
            'reference_code' => $application->reference_code,
            'dealer_name' => $site->operating_name,
            'company_id' => (string) $site->company_id,
            'company_name' => $company?->legal_name ?? '',
            'property_tenure' => $site->property_tenure ?: Site::TENURE_LEASED,
            'facility_classification' => $this->unmapFacilityClassification($site->facility_classification),
            'facility_type' => $this->unmapFacilityType($site->facility_type),
            'facility_hub' => (string) $site->facility_hub,
            'remarks' => (string) ($application->remarks ?? ''),
            'documents' => $documents,
            'lease' => $leaseState,
            'project_plan' => DealerDevelopmentController::withEngineeringPlanStatuses($projectPlanState),
            'status' => $application->status,
            'saved_at' => $application->updated_at?->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->format('g:i A'),
        ];
    }

    /**
     * @param  (callable(SiteFile): string)|null  $urlBuilder
     * @return array<string, array<string, mixed>>
     */
    public function initialFilesMap(
        DealerApplication $application,
        ?callable $urlBuilder = null,
        bool $includeRenewalDraft = true,
        ?Collection $filesById = null,
        ?array &$fileAvailability = null,
    ): array {
        $site = $application->site;
        $filesById ??= $site->evidenceFiles()->keyBy('id');
        $lease = $site->lease;
        $plan = $site->projectPlan;
        $disk = Storage::disk('local');
        $fileExists = static function (string $path) use ($disk, &$fileAvailability): bool {
            if ($fileAvailability === null) {
                return $disk->fileExists($path);
            }

            return $fileAvailability[$path] ??= $disk->fileExists($path);
        };

        $documentPairs = [
            'bp_final_file_input' => $application->bp_file_id,
            'noa_award_file_input' => $application->noa_file_id,
            'sc_notarized_file_input' => $application->sec_cert_file_id,
            'da_executed_file_input' => $application->da_file_id,
        ];
        if ($urlBuilder === null) {
            foreach ($application->additional_documents ?? [] as $document) {
                $documentPairs[DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX.$document['id']] = $document['file_id'] ?? null;
            }
        }

        $leaseDraft = $urlBuilder === null && $includeRenewalDraft ? ($lease?->renewal_draft ?? []) : [];
        $leaseFiles = [];
        foreach (['lease_contract_file' => 'lease_contract_file_input'] + array_diff_key(self::LEASE_SUPPORTING_FILES, ['site_plan_file' => true]) as $field => $input) {
            $key = $field.'_id';
            $leaseFiles[$input] = array_key_exists($key, $leaseDraft) ? $leaseDraft[$key] : $lease?->{$key};
        }

        $pairs = $documentPairs + $leaseFiles + [
            'pp_ocular_inspection_report_input' => $plan?->ocular_inspection_report_file_id,
            'pp_final_architectural_plan_input' => $plan?->final_architectural_plan_file_id,
            'pp_bid_comparison_input' => $plan?->bid_comparison_file_id,
            'pp_building_permit_file_input' => $plan?->building_permit_file_id,
            'pp_occupancy_permit_file_input' => $plan?->occupancy_permit_file_id,
            'pp_certificate_of_completion_input' => $plan?->certificate_of_completion_file_id,
        ];

        foreach ($plan?->contractors ?? [] as $idx => $contractor) {
            $pairs["pp_contractor_proposal_{$idx}"] = $contractor->proposal_file_id;
            $pairs["pp_contractor_comparison_{$idx}"] = $contractor->bid_comparison_file_id;
            $pairs["pp_contractor_inspection_{$idx}"] = $contractor->inspection_report_file_id;
        }

        foreach ($plan?->soas ?? [] as $index => $row) {
            $pairs["pp_soa_voucher_{$index}"] = $row['voucher_id'] ?? null;
            $pairs["pp_soa_statement_{$index}"] = $row['statement_id'] ?? null;
        }

        foreach ($plan?->disciplines ?? [] as $key => $row) {
            $pairs["pp_discipline_{$key}_file"] = $row['plan_file_id'] ?? null;
        }

        $result = [];
        foreach ($pairs as $inputId => $fileId) {
            if (! $fileId || ! ($file = $filesById->get($fileId))) {
                continue;
            }
            $result[$inputId] = [
                'name' => $file->original_file_name,
                'uploaded_at_datetime' => $file->created_at?->toIso8601String(),
                'type' => (string) ($file->mime_type ?? ''),
                'size' => (int) ($file->file_size ?? 0),
                'url' => $urlBuilder
                    ? $urlBuilder($file)
                    : route('dnd.dealer-development.files.download', $file),
            ];
            if ($urlBuilder === null) {
                $result[$inputId]['uploaded_at'] = $file->created_at?->toDateString();
                $result[$inputId]['downloadUrl'] = route('dnd.dealer-development.files.download', [$file, 'download' => 1]);
                $result[$inputId]['available'] = match ($inputId) {
                    'bp_final_file_input' => $application->hasUploadedBusinessPlan($fileExists),
                    'noa_award_file_input' => $application->hasUploadedNoticeOfAward($fileExists),
                    default => filled($file->file_path) && $fileExists($file->file_path),
                };
            }
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function additionalDocumentsForForm(DealerApplication $application, ?Collection $filesById = null): array
    {
        $documents = $application->additional_documents ?? [];
        if ($documents === []) {
            return [];
        }

        $filesById ??= $application->site->evidenceFiles()->keyBy('id');

        return array_map(function (array $document) use ($filesById): array {
            $file = $filesById->get($document['file_id'] ?? null);
            unset($document['file_id']);
            $document['file_name'] = (string) ($file?->original_file_name ?? '');

            return $document;
        }, $documents);
    }

    /**
     * @param  array<string, SiteFile>  $storedFiles
     */
    private function resolveFileId(array $storedFiles, string $inputId, string $submittedName, ?int $existingId): ?int
    {
        if (isset($storedFiles[$inputId])) {
            return $storedFiles[$inputId]->id;
        }

        return blank($submittedName) ? null : $existingId;
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function mapFacilityType(string $label): string
    {
        return match ($label) {
            'Main Branch' => Site::FACILITY_TYPE_MAIN,
            'Satellite Branch' => Site::FACILITY_TYPE_SATELLITE,
            'Stock Yard' => Site::FACILITY_TYPE_STOCKYARD,
            default => $label,
        };
    }

    private function unmapFacilityType(?string $code): string
    {
        return match ($code) {
            Site::FACILITY_TYPE_SATELLITE => 'Satellite Branch',
            Site::FACILITY_TYPE_MAIN => 'Main Branch',
            Site::FACILITY_TYPE_STOCKYARD => 'Stock Yard',
            default => (string) ($code ?? ''),
        };
    }

    private function mapFacilityClassification(string $label): string
    {
        return match ($label) {
            Site::CLASSIFICATIONS['3S'] => '3S',
            Site::CLASSIFICATIONS['2S'] => '2S',
            Site::CLASSIFICATIONS['1S'] => '1S',
            Site::LEGACY_4S_CLASSIFICATION_LABEL => '4S',
            default => $label,
        };
    }

    private function unmapFacilityClassification(?string $code): string
    {
        return match ($code) {
            '3S' => '3S (Sales, Service, Spare Parts)',
            '4S' => Site::LEGACY_4S_CLASSIFICATION_LABEL,
            '2S' => '2S (Service & Spare Parts)',
            '1S' => '1S (Sales Showroom Only)',
            default => (string) ($code ?? ''),
        };
    }
}
