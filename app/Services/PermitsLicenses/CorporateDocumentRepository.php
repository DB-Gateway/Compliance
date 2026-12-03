<?php

namespace App\Services\PermitsLicenses;

use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;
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
    public function __construct(private PermitsAuditLogger $audit) {}

    public function upload(Company $company, UploadedFile $file, array $data, Request $request): CorporateDocument
    {
        return $this->uploadBatch($company, [['file' => $file, 'data' => $data]], $request)[0];
    }

    /**
     * @param  list<array{file: UploadedFile, data: array<string, mixed>}>  $uploads
     * @return list<CorporateDocument>
     */
    public function uploadBatch(Company $company, array $uploads, Request $request): array
    {
        $writtenPaths = [];
        try {
            return DB::transaction(function () use ($company, $uploads, $request, &$writtenPaths) {
                $company = Company::query()->lockForUpdate()->findOrFail($company->id);
                if (! $company->is_active) {
                    throw ValidationException::withMessages(['company_id' => 'Archived companies are read-only.'])->errorBag('uploadCorporateDocument');
                }

                $documents = [];
                foreach ($uploads as ['file' => $file, 'data' => $data]) {
                    $documents[] = $this->storeDocument($company, $file, $data, $request, $writtenPaths);
                }

                $this->notifyDndOwners($company, $documents);

                return $documents;
            });
        } catch (Throwable $exception) {
            if ($writtenPaths !== []) {
                Storage::disk('local')->delete($writtenPaths);
            }

            throw $exception;
        }
    }

    private function storeDocument(Company $company, UploadedFile $file, array $data, Request $request, array &$writtenPaths): CorporateDocument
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
        $series = $company->corporateDocuments()->where('document_type', $type);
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
        $document = $company->corporateDocuments()->create([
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
            'current_key' => $company->id.':'.$type,
            'uploaded_by' => $request->user()?->id,
        ]);
        CorporateDocument::whereKey($previous->modelKeys())->update(['superseded_by_id' => $document->id]);
        $this->audit->log($request, $document, 'corporate_document_uploaded', "Filed {$name} for {$company->legal_name}.",
            $previous->first()?->only(['id', 'version_number', 'file_sha256']),
            $document->only(['company_id', 'document_type', 'version_number', 'stored_file_name', 'original_file_name', 'file_sha256']));

        return $document;
    }

    /** @param list<CorporateDocument> $documents */
    private function notifyDndOwners(Company $company, array $documents): void
    {
        if (! config('compliance.features.dnd_document_notifications', true)
            || ! config('compliance.features.permits_licenses', true)) {
            return;
        }

        $requiredTypes = CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES;
        $documents = array_values(array_filter($documents, fn (CorporateDocument $document) => isset($requiredTypes[$document->document_type])));
        if ($documents === []) {
            return;
        }

        $applications = DealerApplication::query()
            ->whereHas('site', fn ($query) => $query->where('company_id', $company->id))
            ->withWhereHas('creator', fn ($query) => $query
                ->where('system_role', User::ROLE_DND)
                ->where('account_status', User::STATUS_ACTIVE))
            ->latest('id')
            ->get(['id', 'created_by'])
            ->unique('created_by');

        foreach ($applications as $application) {
            $application->creator?->notify(new DndSupportingDocumentNotification($documents, $company, $application));
        }
    }
}
