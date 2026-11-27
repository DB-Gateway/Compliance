<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Http\Requests\PermitsLicenses\StoreCompanyRequest;
use App\Http\Requests\PermitsLicenses\StoreCorporateDocumentRequest;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitsAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CorporateDocumentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $documentType = trim((string) $request->query('document_type', ''));
        if ($documentType !== '' && ! array_key_exists($documentType, CorporateDocument::TYPES)) {
            $documentType = '';
        }

        $companies = Company::query()
            ->with([
                'corporateDocuments' => fn ($q) => $q->with('uploader:id,name,username')->orderByDesc('version_number'),
                'sites:id,company_id,operating_name',
            ])
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('legal_name', 'like', "%{$search}%")
                    ->orWhere('legal_address', 'like', "%{$search}%")
                    ->orWhere('tin', 'like', "%{$search}%");
            }))
            ->orderBy('legal_name')
            ->get();

        $allCompanies = Company::orderBy('legal_name')->get(['id', 'legal_name']);

        return view('permits-licenses.corporate-documents.index', [
            'pageTitle' => 'Corporate Documents — Permits & Licenses',
            'companies' => $companies,
            'allCompanies' => $allCompanies,
            'documentTypes' => CorporateDocument::TYPES,
            'filters' => [
                'search' => $search,
                'document_type' => $documentType,
            ],
        ]);
    }

    public function storeCompany(StoreCompanyRequest $request, PermitsAuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();

        $company = DB::transaction(function () use ($request, $data, $audit): Company {
            $company = Company::create([
                'legal_name' => $data['legal_name'],
                'legal_address' => $data['legal_address'],
                'tin' => $data['tin'] ?? null,
                'is_active' => true,
                'created_by' => $request->user()->id,
            ]);

            $audit->log(
                $request,
                $company,
                'company_created',
                "Registered legal company {$company->legal_name}.",
                null,
                $company->only(['legal_name', 'legal_address', 'tin'])
            );

            return $company;
        });

        return redirect()
            ->route('permits-licenses.corporate-documents.index')
            ->with('success', "Legal company \"{$company->legal_name}\" registered.");
    }

    public function store(
        StoreCorporateDocumentRequest $request,
        PermitComplianceStorage $storage,
        PermitsAuditLogger $audit
    ): RedirectResponse {
        $data = $request->validated();
        $company = Company::findOrFail($data['company_id']);

        $storedFile = $storage->store(
            $request->file('document_file'),
            "corporate-documents/company-{$company->id}/{$data['document_type']}"
        );

        $document = DB::transaction(function () use ($request, $company, $data, $storedFile, $audit): CorporateDocument {
            $previousCurrent = CorporateDocument::query()
                ->where('company_id', $company->id)
                ->where('document_type', $data['document_type'])
                ->where('is_current', true)
                ->lockForUpdate()
                ->get();

            $maxVersion = (int) CorporateDocument::query()
                ->where('company_id', $company->id)
                ->where('document_type', $data['document_type'])
                ->max('version_number');

            $document = CorporateDocument::create([
                'company_id' => $company->id,
                'document_type' => $data['document_type'],
                'version_number' => $maxVersion + 1,
                'document_label' => trim($data['document_label']),
                'document_number' => filled($data['document_number'] ?? null) ? trim((string) $data['document_number']) : null,
                'filing_date' => $data['filing_date'] ?? null,
                'effective_date' => $data['effective_date'] ?? null,
                'file_path' => $storedFile['file_path'],
                'original_file_name' => $storedFile['original_file_name'],
                'mime_type' => $storedFile['mime_type'],
                'file_size' => $storedFile['file_size'],
                'file_sha256' => $storedFile['file_sha256'],
                'is_current' => true,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'uploaded_by' => $request->user()->id,
            ]);

            foreach ($previousCurrent as $old) {
                $old->update([
                    'is_current' => false,
                    'superseded_by_id' => $document->id,
                ]);
            }

            $audit->log(
                $request,
                $document,
                'corporate_document_uploaded',
                "Uploaded {$document->typeLabel()} v{$document->version_number} for {$company->legal_name}.",
                $previousCurrent->first()?->only(['id', 'version_number', 'document_label', 'file_sha256']),
                $document->only(['id', 'company_id', 'document_type', 'version_number', 'document_label', 'document_number', 'file_sha256'])
            );

            return $document;
        });

        return redirect()
            ->route('permits-licenses.corporate-documents.index')
            ->with('success', "{$document->typeLabel()} (v{$document->version_number}) uploaded for {$company->legal_name}.");
    }

    public function download(
        Request $request,
        CorporateDocument $corporateDocument,
        PermitComplianceStorage $storage
    ): StreamedResponse {
        return $storage->download(
            $corporateDocument->file_path,
            $corporateDocument->original_file_name,
            $corporateDocument->mime_type
        );
    }
}
