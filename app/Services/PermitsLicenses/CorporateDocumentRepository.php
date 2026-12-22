<?php

namespace App\Services\PermitsLicenses;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\Site;
use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\Dnd\SavedUploadCleanup;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CorporateDocumentRepository
{
    public function __construct(private PermitsAuditLogger $audit, private DndFileRequestInbox $fileRequests) {}

    public function upload(Company $company, UploadedFile $file, array $data, Request $request, ?Site $site = null, ?int $expectedCompanyId = null): CorporateDocument
    {
        return $this->uploadBatch($company, [['file' => $file, 'data' => $data]], $request, $site, $expectedCompanyId)[0];
    }

    /**
     * @param  list<array{file: UploadedFile, data: array<string, mixed>}>  $uploads
     * @return list<CorporateDocument>
     */
    public function uploadBatch(Company $company, array $uploads, Request $request, ?Site $site = null, ?int $expectedCompanyId = null): array
    {
        $writtenPaths = [];
        try {
            return DB::transaction(function () use ($company, $uploads, $request, $site, $expectedCompanyId, &$writtenPaths) {
                if ($site !== null) {
                    $site = Site::query()->lockForUpdate()->findOrFail($site->id);
                    abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
                    if ((int) $site->company_id !== $expectedCompanyId || (int) $site->company_id !== (int) $company->id) {
                        throw ValidationException::withMessages(['applicant_company_id' => 'The applicant company changed. Reload the dealer before uploading.'])
                            ->errorBag('uploadSupportingDocuments');
                    }
                }
                $company = Company::query()->lockForUpdate()->findOrFail($company->id);
                if (! $company->is_active) {
                    throw ValidationException::withMessages(['company_id' => 'Archived companies are read-only.'])->errorBag('uploadCorporateDocument');
                }

                $documents = [];
                foreach ($uploads as ['file' => $file, 'data' => $data]) {
                    $documents[] = $this->storeDocument($company, $file, $data, $request, $writtenPaths, $site);
                }

                $this->notifyDndOwners($company, $documents, $site);
                $requestedTypes = CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES;
                if (array_any($documents, fn (CorporateDocument $document): bool => isset($requestedTypes[$document->document_type]))) {
                    DB::afterCommit(fn () => rescue(fn () => $this->fileRequests->refreshForCompany($company->id, $site?->id)));
                }

                return $documents;
            });
        } catch (Throwable $exception) {
            if ($writtenPaths !== []) {
                Storage::disk('local')->delete($writtenPaths);
            }

            throw $exception;
        }
    }

    public function removeFinancialStatement(Site $site, int $expectedCompanyId, int $expectedDocumentId, Request $request): void
    {
        DB::transaction(function () use ($site, $expectedCompanyId, $expectedDocumentId, $request): void {
            $site = Site::query()->lockForUpdate()->findOrFail($site->id);
            abort_if($site->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its work.');
            if ((int) $site->company_id !== $expectedCompanyId) {
                throw ValidationException::withMessages([
                    'applicant_company_id' => 'The applicant company changed. Reload the dealer before removing its statement.',
                ])->errorBag('removeSupportingDocument');
            }

            $company = Company::query()->lockForUpdate()->findOrFail($expectedCompanyId);
            abort_unless($company->is_active, 403, 'Archived companies are read-only.');
            $current = $company->currentApplicantDocuments($site)->get(CorporateDocument::TYPE_FINANCIAL_STATEMENT);
            if ($current?->id !== $expectedDocumentId) {
                throw ValidationException::withMessages([
                    'document_id' => 'The current Financial Statement changed. Review it before removing it.',
                ])->errorBag('removeSupportingDocument');
            }

            $previous = $current->only(['company_id', 'site_id', 'version_number', 'is_current', 'file_sha256']);
            $current->update(['is_current' => false, 'current_key' => null]);
            $this->audit->log($request, $current, 'corporate_document_removed',
                'Removed the current Financial Statement.', $previous, ['is_current' => false]);
            DB::afterCommit(fn () => rescue(fn () => $this->fileRequests->refreshForCompany($company->id, $current->site_id)));
        });
    }

    private function storeDocument(Company $company, UploadedFile $file, array $data, Request $request, array &$writtenPaths, ?Site $site = null): CorporateDocument
    {
        $type = $data['document_type'];
        $shortName = match ($type) {
            CorporateDocument::TYPE_SECRETARY_CERTIFICATE => 'Secretary-Certificate',
            CorporateDocument::TYPE_VAT_2303 => 'VAT-2303',
            CorporateDocument::TYPE_SEC_REGISTRATION => 'SEC-Registration',
            CorporateDocument::TYPE_GIS => 'GIS',
            CorporateDocument::TYPE_FINANCIAL_STATEMENT => 'Financial-Statement',
            default => Str::of($type)->replace('_', ' ')->title()->replace(' ', '-')->toString(),
        };
        $mime = $file->getMimeType();
        $extension = match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => throw ValidationException::withMessages(['document_file' => 'Choose a PDF, JPEG or PNG file.'])->errorBag('uploadCorporateDocument'),
        };
        $series = $company->corporateDocuments()
            ->where('document_type', $type)
            ->when(
                $site !== null,
                fn ($query) => $query->where('site_id', $site->id),
                fn ($query) => $query->whereNull('site_id')
            );
        $version = (int) (clone $series)->max('version_number') + 1;
        $previous = (clone $series)->where('is_current', true)->get();
        CorporateDocument::whereKey($previous->modelKeys())->update([
            'is_current' => false,
            'current_key' => null,
        ]);
        $name = sprintf('%s_%s_%s_v%02d.%s', $company->documentAcronym(), $shortName, now('Asia/Manila')->toDateString(), $version, $extension);
        // The unique directory also protects evidence retained across database resets.
        $directory = PermitComplianceStorage::ROOT_DIRECTORY."/corporate-documents/company-{$company->id}/{$type}/".Str::uuid();
        $writtenPath = $directory.'/'.$name;
        $writtenPaths[] = $writtenPath;
        if (! $file->storeAs($directory, $name, 'local')) {
            throw new RuntimeException('Unable to store company document.');
        }
        $hash = hash_file('sha256', $file->getPathname());
        if ($hash === false) {
            throw new RuntimeException('Unable to verify company document.');
        }
        $currentKey = $site !== null
            ? $company->id.':site:'.$site->id.':'.$type
            : $company->id.':'.$type;
        $document = $company->corporateDocuments()->create([
            'site_id' => $site?->id,
            'document_type' => $type,
            'version_number' => $version,
            'document_label' => $data['document_label'] ?? CorporateDocument::TYPES[$type],
            'document_number' => $data['document_number'] ?? null,
            'filing_date' => $data['filing_date'] ?? null,
            'effective_date' => $data['effective_date'] ?? null,
            'notes' => $data['notes'] ?? null,
            'file_path' => $writtenPath,
            'stored_file_name' => $name,
            'original_file_name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 255, ''),
            'mime_type' => $mime,
            'file_size' => $file->getSize(),
            'file_sha256' => $hash,
            'is_current' => true,
            'current_key' => $currentKey,
            'uploaded_by' => $request->user()?->id,
        ]);
        CorporateDocument::whereKey($previous->modelKeys())->update(['superseded_by_id' => $document->id, 'file_path' => '']);
        SavedUploadCleanup::afterCommit($previous->pluck('file_path')->all());
        $this->audit->log($request, $document, 'corporate_document_uploaded', "Filed {$name} for {$company->legal_name}.",
            $previous->first()?->only(['id', 'version_number', 'file_sha256']),
            $document->only(['company_id', 'site_id', 'document_type', 'version_number', 'stored_file_name', 'original_file_name', 'file_sha256']));

        return $document;
    }

    /** @param list<CorporateDocument> $documents */
    private function notifyDndOwners(Company $company, array $documents, ?Site $site = null): void
    {
        if (! config('compliance.features.dnd_document_notifications', true)
            || ! config('compliance.features.permits_licenses', true)) {
            return;
        }

        $requiredTypes = CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES;
        $documents = array_values(array_filter($documents, fn (CorporateDocument $document) => isset($requiredTypes[$document->document_type])
            && $document->hasStoredFile()));
        if ($documents === []) {
            return;
        }

        $applications = DealerApplication::query()
            ->when($site !== null, fn ($query) => $query->where('site_id', $site->id))
            ->whereHas('site', fn ($query) => $query->where('company_id', $company->id))
            ->with([config('compliance.features.dealer_operational_status') ? 'site:id,company_id,operating_name,dealer_operational_status' : 'site:id,company_id,operating_name', 'site.currentCorporateDocuments:id,site_id,company_id,document_type',
                'bpFile:id,site_id,file_path', 'noaFile:id,site_id,file_path'])
            ->withWhereHas('creator', fn ($query) => $query
                ->where('system_role', User::ROLE_DND)
                ->where('account_status', User::STATUS_ACTIVE))
            ->latest('id')
            ->get(['id', 'site_id', 'created_by', 'bp_status', 'bp_file_id', 'noa_status', 'noa_file_id'])
            ->groupBy('created_by');

        foreach ($applications as $entries) {
            $activeNotified = false;
            foreach ($entries as $application) {
                if ((int) $application->site?->company_id !== (int) $company->id) {
                    continue;
                }

                $current = $company->currentApplicantDocuments($application->site);
                $effective = array_values(array_filter($documents, fn (CorporateDocument $document) => $current->get($document->document_type)?->is($document)));
                if ($effective !== []) {
                    $closed = config('compliance.features.dealer_operational_status') && $application->site->isDealerClosed();
                    if ($closed || ! $activeNotified) {
                        $application->creator?->notify(new DndSupportingDocumentNotification($effective, $company, $application, $closed));
                        $activeNotified = $activeNotified || ! $closed;
                    }
                }
            }
        }
    }
}
