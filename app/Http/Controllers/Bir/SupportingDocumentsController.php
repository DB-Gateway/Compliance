<?php

namespace App\Http\Controllers\Bir;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bir\StoreBirSupportingDocumentRequest;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\SiteFile;
use App\Services\PermitsLicenses\CorporateDocumentRepository;
use App\Support\DirectorySearch;
use App\Support\WorkflowPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportingDocumentsController extends Controller
{
    public function dashboard(Request $request): View
    {
        $status = $request->query('activity');
        $activity = in_array($status, ['pending', 'completed'], true) ? $status : 'all';
        $requests = collect();
        $available = [];
        $counts = ['pending' => 0, 'completed' => 0];

        $candidates = $this->documentQuery(DealerApplication::query()
            ->where('bp_status', 'approved')->whereNotNull('bp_file_id')
            ->where('noa_status', 'signed_and_notarized')->whereNotNull('noa_file_id')
            ->whereHas('site.company', fn (Builder $query) => $query->where('is_active', true)));
        foreach ($candidates->lazy(200) as $application) {
            if (! $application->canRequestCompanyDocuments()) {
                continue;
            }

            $statement = $this->statement($application);
            $completed = $statement && ($available[$statement->id] ??= $statement->hasStoredFile());
            $state = $completed ? 'completed' : 'pending';
            $counts[$state]++;
            if ($activity === 'all' || $state === $activity) {
                $requests->push([
                    'id' => $application->id,
                    'timestamp' => ($completed ? $statement->updated_at : $application->updated_at)?->timestamp,
                ]);
            }
        }

        $entries = WorkflowPagination::fromRows($request, $requests->sortByDesc('timestamp'), [
            'activity' => $activity === 'all' ? '' : $activity,
        ], 5)->fragment('recent-activity');
        $details = $this->documentQuery(DealerApplication::query()->whereKey($entries->getCollection()->pluck('id')->all()))
            ->get()->keyBy('id');
        $entries->setCollection($entries->getCollection()->pluck('id')
            ->map(fn (int $id) => $details->get($id))->filter()->values()
            ->map($this->documentEntry(...)));

        return view('bir.dashboard', [
            'pageTitle' => 'BIR Compliance Dashboard',
            'total' => array_sum($counts),
            'pending' => $counts['pending'],
            'completed' => $counts['completed'],
            'entries' => $entries,
            'activity' => $activity,
        ]);
    }

    private function documentQuery(Builder $query): Builder
    {
        $type = CorporateDocument::TYPE_FINANCIAL_STATEMENT;

        return $query->with([
            'site.company',
            'site.lease',
            'site.company.currentCompanyWideCorporateDocuments' => fn ($query) => $query
                ->where('document_type', $type)->with('uploader:id,name,system_role'),
            'site.currentCorporateDocuments' => fn ($query) => $query
                ->where('document_type', $type)->with('uploader:id,name,system_role'),
            'bpFile:id,site_id,file_path',
            'noaFile:id,site_id,file_path',
        ])->latest('dealer_applications.updated_at')->latest('dealer_applications.id');
    }

    private function statement(DealerApplication $application): ?CorporateDocument
    {
        return $application->site->company?->currentApplicantDocuments($application->site)
            ->get(CorporateDocument::TYPE_FINANCIAL_STATEMENT);
    }

    private function documentStatus(DealerApplication $application, ?CorporateDocument $statement): string
    {
        return match (true) {
            $statement?->hasStoredFile() => 'completed',
            $application->site->company?->is_active && $application->canRequestCompanyDocuments() => 'pending',
            default => 'not_started',
        };
    }

    private function documentEntry(DealerApplication $application): array
    {
        $site = $application->site;
        $statement = $this->statement($application);
        $status = $this->documentStatus($application, $statement);
        $updatedAt = $status === 'completed' ? $statement->updated_at : $application->updated_at;
        $updatedBy = $status === 'completed' ? $statement->uploader : null;

        return [
            'reference' => $application->reference_code,
            'dealer_name' => $site->operating_name ?: 'Untitled Dealer Entry',
            'company_name' => $site->company?->legal_name ?? '',
            'address' => $application->proposed_location ?: $site->lease?->site_address,
            'region' => $site->lease?->region ?: 'Region not recorded',
            'status' => $status,
            'file_name' => $status === 'completed' ? $statement->downloadName() : null,
            'updated_at' => $updatedAt?->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->format('F j, Y · g:i A') ?? 'Just now',
            'updated_by' => $updatedBy?->isBir() ? $updatedBy->name : null,
            'timestamp' => $updatedAt?->timestamp,
            'edit_url' => route('bir.supporting-documents.show', $application),
        ];
    }

    public function index(Request $request): View
    {
        $statusOptions = ['not_started' => 'Not Started', 'pending' => 'Pending', 'completed' => 'Completed'];
        $regionName = "COALESCE(NULLIF(NULLIF(site_leases.region, ''), '0'), 'Region not recorded')";
        $directory = DealerApplication::query()->whereHas('site')
            ->join('sites', 'sites.id', '=', 'dealer_applications.site_id')
            ->leftJoin('companies', 'companies.id', '=', 'sites.company_id');
        if (Schema::hasColumn('sites', 'current_lease_id')) {
            $directory->leftJoin('site_leases', 'site_leases.id', '=', 'sites.current_lease_id');
        } else {
            $directory->leftJoin('site_leases', 'site_leases.site_id', '=', 'sites.id');
        }

        $total = (clone $directory)->count();
        $companyOptions = (clone $directory)->toBase()->distinct()->pluck('companies.legal_name')
            ->filter()->sort()->mapWithKeys(fn (string $name) => [$name => $name])->all();
        $regionOptions = (clone $directory)->toBase()->selectRaw("{$regionName} AS region")->distinct()
            ->pluck('region')->sort()->mapWithKeys(fn (string $name) => [$name => $name])->all();

        $input = array_map('trim', array_filter($request->query(), 'is_string'));
        $filters = [
            'search' => $input['search'] ?? '',
            'company' => isset($companyOptions[$input['company'] ?? '']) ? $input['company'] : '',
            'region' => isset($regionOptions[$input['region'] ?? '']) ? $input['region'] : '',
            'status' => isset($statusOptions[$input['status'] ?? '']) ? $input['status'] : '',
        ];
        $directory
            ->when($filters['company'] !== '', fn (Builder $query) => $query->where('companies.legal_name', $filters['company']))
            ->when($filters['region'] !== '', fn (Builder $query) => $query->whereRaw("{$regionName} = ?", [$filters['region']]));
        if ($filters['search'] !== '') {
            DirectorySearch::contains($directory->getQuery(), [
                'dealer_applications.reference_code',
                "COALESCE(NULLIF(NULLIF(sites.operating_name, ''), '0'), 'Untitled Dealer Entry')",
                'companies.legal_name',
                "COALESCE(NULLIF(NULLIF(dealer_applications.proposed_location, ''), '0'), site_leases.site_address)",
            ], $filters['search']);
        }

        $candidates = $this->documentQuery($directory->select('dealer_applications.*'));
        if ($filters['status'] === '') {
            $entries = WorkflowPagination::fromQuery($candidates, $filters);
        } else {
            // A recorded path can be missing, so classify status against storage before paging.
            $matches = collect();
            foreach ($candidates->lazy(200) as $application) {
                if ($this->documentStatus($application, $this->statement($application)) === $filters['status']) {
                    $matches->push($application->id);
                }
            }
            $page = WorkflowPagination::fromRows($request, $matches, $filters);
            $details = $this->documentQuery(DealerApplication::query()->whereKey($page->items()))->get()->keyBy('id');
            $entries = $page->setCollection($page->getCollection()
                ->map(fn (int $id) => $details->get($id))->filter()->values());
        }
        $entries->through($this->documentEntry(...));

        return view('bir.supporting-documents.index', [
            'pageTitle' => 'BIR Documents',
            'documentLabel' => CorporateDocument::BIR_TYPES[CorporateDocument::TYPE_FINANCIAL_STATEMENT],
            'entries' => $entries,
            'totalCount' => $total,
            'companyOptions' => $companyOptions,
            'regionOptions' => $regionOptions,
            'statusOptions' => $statusOptions,
            'filters' => $filters,
        ]);
    }

    public function show(DealerApplication $dealerApplication): View
    {
        $type = CorporateDocument::TYPE_FINANCIAL_STATEMENT;
        $dealerApplication->load([
            'site.company.currentCompanyWideCorporateDocuments' => fn ($query) => $query->where('document_type', $type),
            'site.currentCorporateDocuments' => fn ($query) => $query->where('document_type', $type),
        ]);

        $site = $dealerApplication->site;
        $company = $site?->company;
        $statement = $company?->currentApplicantDocuments($site)->get($type);
        $savedFile = $statement?->hasStoredFile() ? [
            'id' => $statement->id,
            'shared' => $statement->site_id === null,
            'file_name' => $statement->downloadName(),
            'version' => $statement->version_number,
            'preview_url' => route('corporate-documents.download', [$statement, 'preview' => 1]),
            'download_url' => route('corporate-documents.download', $statement),
        ] : null;

        $dealerName = $site?->operating_name ?: 'Untitled Dealer Entry';
        $lackingSupportingDocKeys = ! $savedFile && $company?->is_active && $dealerApplication->canRequestCompanyDocuments()
            ? [$type]
            : [];

        return view('bir.supporting-documents.show', [
            'pageTitle' => "{$dealerName} — BIR Documents",
            'dealerApplication' => $dealerApplication,
            'dealerName' => $dealerName,
            'company' => $company,
            'documentKey' => $type,
            'documentLabel' => CorporateDocument::BIR_TYPES[$type],
            'savedFile' => $savedFile,
            'canUpload' => $company?->is_active && ! $site?->isDealerClosed(),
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
            $request,
            $dealerApplication->site,
            $request->integer('applicant_company_id'),
        );

        return redirect()
            ->route('bir.supporting-documents.show', $dealerApplication)
            ->with('success', "Uploaded {$document->typeLabel()} (v{$document->version_number}) for {$company->legal_name}");
    }

    public function destroySupportingDocument(
        Request $request,
        DealerApplication $dealerApplication,
        CorporateDocumentRepository $repository
    ): RedirectResponse {
        abort_unless($dealerApplication->site, 404);

        $data = $request->validateWithBag('removeSupportingDocument', [
            'applicant_company_id' => ['required', 'integer', 'min:1'],
            'document_id' => ['required', 'integer', 'min:1'],
            'confirm' => ['accepted'],
        ]);

        $repository->removeFinancialStatement(
            $dealerApplication->site,
            (int) $data['applicant_company_id'],
            (int) $data['document_id'],
            $request,
        );

        return to_route('bir.supporting-documents.show', $dealerApplication)
            ->with('success', 'Financial Statement removed');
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
