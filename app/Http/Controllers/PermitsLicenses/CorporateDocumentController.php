<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Http\Requests\PermitsLicenses\StoreCompanyRequest;
use App\Http\Requests\PermitsLicenses\StoreCorporateDocumentRequest;
use App\Models\Company;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\User;
use App\Notifications\DndSupportingDocumentNotification;
use App\Services\Dnd\CompletedDealerDossier;
use App\Services\PermitsLicenses\CompanyDocumentDirectory;
use App\Services\PermitsLicenses\CorporateDocumentRepository;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\PermitsLicenses\PermitsAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CorporateDocumentController extends Controller
{
    public function directory(Request $request, CompanyDocumentDirectory $directory): View
    {
        $filters = [];
        foreach (['search', 'status', 'category', 'sort', 'view', 'company', 'folder'] as $key) {
            $value = $request->query($key);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }

        $showCompletedDealers = $request->user()->hasRole(User::ROLE_SYSTEM_ADMIN, User::ROLE_PERMITS_LICENSES);

        if ($showCompletedDealers) {
            $filters['folder'] = '';
            $filters['category'] = '';
        }

        return view('permits-licenses.prototype.company-documents.index', [
            'pageTitle' => 'Documents',
            'readOnly' => $request->user()->isDnd(),
            'folders' => $directory->folders($showCompletedDealers),
            'showCompletedDealers' => $showCompletedDealers,
            'initialFilters' => $filters,
        ]);
    }

    public function show(Request $request, Company $company): View
    {
        $types = CorporateDocument::TYPES;

        return view('permits-licenses.company-record', [
            'company' => $company->load(['corporateDocuments' => fn ($query) => $query->whereIn('document_type', array_keys($types))]),
            'documentTypes' => $types,
            'canUpload' => ! $request->user()->isDnd() && $company->is_active,
        ]);
    }

    public function completedDealerFolder(
        Request $request,
        Company $company,
        DealerApplication $dealerApplication,
        CompletedDealerDossier $dossiers,
        CompanyDocumentDirectory $directory,
        ?string $section = null,
    ): View {
        abort_unless($dealerApplication->status === 'completed'
            && (int) $dealerApplication->site?->company_id === (int) $company->id, 404);

        $sections = [
            'dealer-information' => 'Dealer Information',
            'documents' => 'Documents',
            'lease-details' => 'Lease Documents',
            'project-plan-billing' => 'Project Plan & Billing',
        ];
        abort_unless($section === null || isset($sections[$section]), 404);

        $files = [];
        if (in_array($section, ['documents', 'lease-details', 'project-plan-billing'], true)) {
            $dossier = $dossiers->build($dealerApplication);
            $rows = match ($section) {
                'documents' => $dossier['documents']['rows'],
                'lease-details' => $dossier['lease']['files'],
                'project-plan-billing' => $dossier['project']['files'],
            };
            foreach (collect($rows)->pluck('files')->collapse()->where('available', true) as $file) {
                if ($request->user()->isPermitsLicenses() && isset($file['site_file_id'])) {
                    $params = [$dealerApplication->site, $file['site_file_id']];
                    $file['preview_url'] = route('permits-licenses.sites.files.download', [...$params, 'preview' => 1]);
                    $file['download_url'] = route('permits-licenses.sites.files.download', $params);
                }
                $files[] = $file;
            }
        }

        if ($section === 'documents') {
            foreach ($directory->siteFiles($dealerApplication->site) as $file) {
                if ($file['available']) {
                    $files[] = $file + ['name' => $file['file_name'], 'label' => $file['title']];
                }
            }
        }

        return view('permits-licenses.company-documents.completed-dealer', [
            'company' => $company,
            'application' => $dealerApplication,
            'dealerName' => $dealerApplication->site->operating_name,
            'sections' => $sections,
            'section' => $section,
            'files' => $files,
        ]);
    }

    public function certificate(Request $request, PermitComplianceStorage $storage): StreamedResponse
    {
        $company = Company::where('document_acronym', 'GFMC')->firstOrFail();
        $document = $company->currentCorporateDocuments()
            ->where('document_type', CorporateDocument::TYPE_SECRETARY_CERTIFICATE)->firstOrFail();

        return $request->boolean('download')
            ? $storage->download($document->file_path, $document->downloadName(), $document->mime_type)
            : $storage->inline($document->file_path, $document->downloadName(), $document->mime_type);
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $documentType = trim((string) $request->query('document_type', ''));
        if ($documentType !== '' && ! array_key_exists($documentType, CorporateDocument::TYPES)) {
            $documentType = '';
        }

        $companies = Company::query()
            ->select(['id', 'legal_name', 'legal_address', 'tin'])
            ->with([
                'corporateDocuments' => fn ($q) => $q
                    ->select([
                        'id',
                        'company_id',
                        'document_type',
                        'document_label',
                        'document_number',
                        'filing_date',
                        'version_number',
                        'is_current',
                        'stored_file_name',
                        'original_file_name',
                        'created_at',
                        'uploaded_by',
                    ])
                    ->with('uploader:id,name')
                    ->orderByDesc('version_number'),
            ])
            ->withCount('sites')
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('legal_name', 'like', "%{$search}%")
                    ->orWhere('legal_address', 'like', "%{$search}%")
                    ->orWhere('tin', 'like', "%{$search}%");
            }))
            ->orderBy('legal_name')
            ->get();

        $allCompanies = $search === ''
            ? $companies
            : Company::orderBy('legal_name')->get(['id', 'legal_name']);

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

    public function store(StoreCorporateDocumentRequest $request, CorporateDocumentRepository $repository): RedirectResponse
    {
        $data = $request->validated();
        $company = Company::findOrFail($data['company_id']);
        $document = $repository->upload($company, $request->file('document_file'), $data, $request);

        $redirect = $request->routeIs('permits-licenses.company-documents.store')
            ? redirect()->route('permits-licenses.company-documents.show', $company)
            : redirect()->route('permits-licenses.corporate-documents.index');

        return $redirect->with('success', "{$document->typeLabel()} (v{$document->version_number}) uploaded for {$company->legal_name}.");
    }

    public function download(
        Request $request,
        CorporateDocument $corporateDocument,
        PermitComplianceStorage $storage
    ): StreamedResponse {
        $response = $request->boolean('preview')
            ? $storage->inline($corporateDocument->file_path, $corporateDocument->downloadName(), $corporateDocument->mime_type)
            : $storage->download($corporateDocument->file_path, $corporateDocument->downloadName(), $corporateDocument->mime_type);

        if ($request->isMethod('GET') && $request->user()->isDnd()) {
            \App\Services\Dnd\DeferredDealerNotifications::excludePaused($request->user()->unreadNotifications())->where('type', DndSupportingDocumentNotification::class)
                ->whereJsonContains('data->document_ids', $corporateDocument->id)
                ->update(['read_at' => now()]);
        }

        return $response;
    }
}
