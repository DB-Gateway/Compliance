<?php

namespace App\Http\Controllers\Bir;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bir\StoreBirSupportingDocumentRequest;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\SiteFile;
use App\Services\PermitsLicenses\CorporateDocumentRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportingDocumentsController extends Controller
{
    public function dashboard(Request $request): View
    {
        $requests = $this->documentEntries(true)->sortByDesc('timestamp');
        $status = $request->query('activity');
        $activity = in_array($status, ['pending', 'completed'], true) ? $status : 'all';

        return view('bir.dashboard', [
            'pageTitle' => 'BIR Compliance Dashboard',
            'total' => $requests->count(),
            'pending' => $requests->where('status', 'pending')->count(),
            'completed' => $requests->where('status', 'completed')->count(),
            'entries' => \App\Support\WorkflowPagination::fromRows($request, $activity === 'all' ? $requests : $requests->where('status', $activity), ['activity' => $activity === 'all' ? '' : $activity], 5)->fragment('recent-activity'),
            'activity' => $activity,
        ]);
    }

    private function documentEntries(bool $requestsOnly = false): \Illuminate\Support\Collection
    {
        $timezone = config('compliance.sla.timezone', 'Asia/Manila');
        $type = CorporateDocument::TYPE_FINANCIAL_STATEMENT;
        return DealerApplication::query()
            ->with([
                'site.company',
                'site.lease',
                'site.company.currentCompanyWideCorporateDocuments' => fn ($query) => $query
                    ->where('document_type', $type)->with('uploader:id,name,system_role'),
                'site.currentCorporateDocuments' => fn ($query) => $query
                    ->where('document_type', $type)->with('uploader:id,name,system_role'),
                'bpFile:id,site_id,file_path',
                'noaFile:id,site_id,file_path',
            ])
            ->latest('updated_at')
            ->get()
            ->when($requestsOnly, fn ($rows) => $rows->filter(
                fn (DealerApplication $application) => $application->site->company?->is_active && $application->canRequestCompanyDocuments()
            ))
            ->map(function (DealerApplication $application) use ($timezone, $type): array {
                $site = $application->site;
                $company = $site->company;
                $statement = $company?->currentApplicantDocuments($site)->get($type);
                $available = $statement?->hasStoredFile() ?? false;
                $status = match (true) {
                    $available => 'completed',
                    $company?->is_active && $application->canRequestCompanyDocuments() => 'pending',
                    default => 'not_started',
                };
                $updatedAt = $available ? $statement->updated_at : $application->updated_at;
                $updatedBy = $available ? $statement->uploader : null;

                return [
                    'reference' => $application->reference_code,
                    'dealer_name' => $site->operating_name ?: 'Untitled Dealer Entry',
                    'company_name' => $company?->legal_name ?? '',
                    'address' => $application->proposed_location ?: $site->lease?->site_address,
                    'region' => $site->lease?->region ?: 'Region not recorded',
                    'status' => $status,
                    'file_name' => $available ? $statement->downloadName() : null,
                    'updated_at' => $updatedAt?->timezone($timezone)->format('F j, Y · g:i A') ?? 'Just now',
                    'updated_by' => $updatedBy?->isBir() ? $updatedBy->name : null,
                    'timestamp' => $updatedAt?->timestamp,
                    'edit_url' => route('bir.supporting-documents.show', $application),
                ];
            });
    }

    public function index(Request $request): View
    {
        $type = CorporateDocument::TYPE_FINANCIAL_STATEMENT;
        $allEntries = $this->documentEntries();
        $statusOptions = ['not_started' => 'Not Started', 'pending' => 'Pending', 'completed' => 'Completed'];
        $companyOptions = $allEntries->pluck('company_name')
            ->filter()
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $name) => [$name => $name])
            ->all();
        $regionOptions = $allEntries->pluck('region')
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $name) => [$name => $name])
            ->all();

        $query = array_map('trim', array_filter($request->query(), 'is_string'));
        $search = $query['search'] ?? '';
        $company = $query['company'] ?? '';
        $region = $query['region'] ?? '';
        $status = $query['status'] ?? '';
        $company = isset($companyOptions[$company]) ? $company : '';
        $region = isset($regionOptions[$region]) ? $region : '';
        $status = isset($statusOptions[$status]) ? $status : '';

        $needle = Str::lower($search);
        $filteredEntries = $allEntries
            ->when($company !== '', fn ($entries) => $entries->where('company_name', $company))
            ->when($region !== '', fn ($entries) => $entries->where('region', $region))
            ->when($status !== '', fn ($entries) => $entries->where('status', $status))
            ->when($needle !== '', fn ($entries) => $entries->filter(fn (array $entry): bool => str_contains(
                Str::lower(implode(' ', [$entry['reference'], $entry['dealer_name'], $entry['company_name'], $entry['address']])),
                $needle,
            )))
            ->values();

        return view('bir.supporting-documents.index', [
            'pageTitle' => 'BIR Documents',
            'documentLabel' => CorporateDocument::BIR_TYPES[$type],
            'entries' => $filteredEntries,
            'totalCount' => $allEntries->count(),
            'companyOptions' => $companyOptions,
            'regionOptions' => $regionOptions,
            'statusOptions' => $statusOptions,
            'filters' => [
                'search' => $search,
                'company' => $company,
                'region' => $region,
                'status' => $status,
            ],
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
            ->with('success', "Uploaded {$document->typeLabel()} (v{$document->version_number}) for {$company->legal_name}.");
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
