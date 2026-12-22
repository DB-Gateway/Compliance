<?php

namespace App\Services\SalesSupport;

use App\Models\Company;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Support\WorkflowPagination;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CompanyDocumentDirectory
{
    public const CATEGORIES = [
        'applications' => 'LTO Accreditation',
        'renewals' => 'LTO Renewal',
        'business-permits' => 'Business Permit',
    ];

    public function __construct(private readonly LtoBusinessPermitDocuments $businessPermits) {}

    public function listing(): array
    {
        return Company::orderBy('legal_name')->get()
            ->map(fn (Company $company) => $this->folder($company))
            ->all();
    }

    public function contents(Company $company, Request $request, array $filters): array
    {
        $sites = $company->sites()->with([
            'dealerApplication:id,site_id,reference_code,bp_status,bp_file_id,noa_status,noa_file_id',
            'dealerApplication.bpFile:id,site_id,file_path',
            'dealerApplication.noaFile:id,site_id,file_path',
            'businessPermitApplications:id,site_id,status,permit_year,updated_at,ctc_status,ctc_file_path,ctc_original_file_name,receipt_number,receipt_file_path,receipt_original_file_name',
        ])->orderBy('id')->get(['id', 'reference_code', 'operating_name']);
        $accreditations = LtoAccreditation::whereIn('site_id', $sites->modelKeys())->get(['id', 'site_id'])->keyBy('site_id');

        $applicationReferences = $sites->pluck('dealerApplication.reference_code')->filter()->reject(
            fn (string $reference) => $reference === LtoDraftItem::REFERENCE
        );
        $renewalReferences = $sites->whereIn('id', $accreditations->keys())
            ->map(fn (Site $site) => LtoDraftItem::renewalReference($site->reference_code));
        $drafts = LtoDraftItem::where('user_id', $request->user()->id)
            ->whereIn('reference', $applicationReferences->merge($renewalReferences))
            ->orderBy('id')
            ->get(['id', 'reference', 'item_key', 'renewal_cycle', 'version', 'files', 'updated_at'])
            ->groupBy('reference');
        $applicationReferences = array_fill_keys($applicationReferences->all(), true);

        $applicationLabels = $this->itemLabels(LtoDraftItem::sections());
        $renewalLabels = $this->itemLabels(LtoDraftItem::renewalSections());
        $files = [];

        foreach ($sites as $site) {
            $dealer = $site->dealerApplication;
            $accreditation = $accreditations->get($site->id);
            $applicationDraft = $dealer?->hasConfirmedNoticeOfAward() && isset($applicationReferences[$dealer->reference_code])
                ? $drafts->get($dealer->reference_code, collect())
                : collect();

            array_push($files, ...$this->draftFiles($site, $applicationDraft, $applicationLabels, 'applications'));

            if ($accreditation) {
                $reference = LtoDraftItem::renewalReference($site->reference_code);
                array_push($files, ...$this->draftFiles($site, $drafts->get($reference, collect()), $renewalLabels, 'renewals', $accreditation));
            }

            if ($accreditation || $applicationDraft->isNotEmpty() || $dealer?->canRequestCompanyDocuments()) {
                array_push($files, ...$this->permitFiles($site));
            }
        }

        $matching = collect($files)->filter(fn (array $file) => in_array($filters['category'], ['', $file['category_key']], true)
            && in_array($filters['folder'], ['', $file['category_key']], true)
            && ($filters['search'] === '' || Str::contains(join(' ', [
                $file['title'], $file['file_name'], $file['category_label'],
            ]), $filters['search'], ignoreCase: true)));
        $matching = match ($filters['sort']) {
            'name_desc' => $matching->sortByDesc('title', SORT_NATURAL | SORT_FLAG_CASE),
            'updated_desc' => $matching->sortByDesc('updated_at'),
            default => $matching->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE),
        };
        $pagination = WorkflowPagination::fromRows($request, $matching, [], WorkflowPagination::FILES_PER_PAGE);

        return $this->folder($company, array_unique(array_column($files, 'category_key'))) + [
            'files' => $pagination->getCollection()->map(fn (array $file) => $this->presentFile($file))->all(),
            'has_files' => $files !== [],
            'file_page' => [
                'current' => $pagination->currentPage(),
                'last' => $pagination->lastPage(),
                'total' => $pagination->total(),
                'categories' => $matching->pluck('category_key')->unique()->values()->all(),
            ],
        ];
    }

    private function folder(Company $company, array $categories = []): array
    {
        return [
            'key' => (string) $company->id,
            'code' => $company->documentAcronym(),
            'name' => $company->documentFolderName().($company->is_active ? '' : ' — Archived'),
            'folder_url' => route('sales-support.documents.show', $company),
            'categories' => collect(self::CATEGORIES)
                ->only($categories)
                ->map(fn ($name, $key) => compact('key', 'name'))->values()->all(),
        ];
    }

    private function itemLabels(array $sections): Collection
    {
        return collect($sections)
            ->flatMap(fn (array $section) => collect($section['items'])->values())
            ->pluck('label', 'key')
            ->put(LtoDraftItem::ACCREDITATION_KEY, 'LTO Accreditation Certificate');
    }

    private function draftFiles(Site $site, Collection $drafts, Collection $labels, string $category, ?LtoAccreditation $accreditation = null): array
    {
        $files = [];
        foreach ($drafts as $draft) {
            $label = $labels->get($draft->item_key);
            if (! $label || ! LtoDraftItem::allowsUpload($draft->item_key)) {
                continue;
            }

            foreach ($draft->files ?? [] as $index => $file) {
                $files[] = $this->file(
                    $site, $category, $draft->id.'-'.$index, $label, $file['name'],
                    $file['path'], $draft->updated_at?->toDateString(),
                ) + [
                    'route' => $accreditation ? 'sales-support.renewals.file' : 'sales-support.applications.file',
                    'parameters' => [
                        ...($accreditation ? [$accreditation->id] : []),
                        $draft->item_key, $index, 'version' => $draft->version,
                        ...($accreditation
                            ? ($draft->renewal_cycle > 1 ? ['cycle' => $draft->renewal_cycle] : [])
                            : ['dealer' => $draft->reference]),
                    ],
                ];
            }
        }

        return $files;
    }

    private function permitFiles(Site $site): array
    {
        $permit = $this->businessPermits->permitForSite($site);
        if (! $permit) {
            return [];
        }

        $files = [];
        foreach (['ctc' => 'Business Permit CTC', 'receipt' => 'Business Permit Receipt'] as $type => $title) {
            if (! ($type === 'ctc' ? $permit->hasCtc() : $permit->hasReceipt())) {
                continue;
            }
            $path = $permit->getAttribute($type.'_file_path');
            if (! PermitComplianceStorage::hasFile($path)) {
                continue;
            }

            $files[] = $this->file($site, 'business-permits', $site->id.'-business_permit_'.$type, $title,
                $permit->getAttribute($type.'_original_file_name') ?: basename($path), $path, $permit->updated_at?->toDateString()) + [
                    'available' => true,
                    'route' => 'sales-support.business-permits.file',
                    'parameters' => [$site->id, $type],
                ];
        }

        return $files;
    }

    private function file(Site $site, string $category, string $id, string $title, string $name, string $path, ?string $updatedAt): array
    {
        return [
            'id' => $category.'-'.$id,
            'title' => $title.' · '.$site->operating_name,
            'category_key' => $category,
            'category_label' => self::CATEGORIES[$category],
            'file_name' => $name,
            'updated_at' => $updatedAt,
            'path' => $path,
        ];
    }

    private function presentFile(array $file): array
    {
        $available = $file['available'] ?? Storage::disk('local')->fileExists($file['path']);
        $url = route($file['route'], $file['parameters']);
        unset($file['path'], $file['route'], $file['parameters']);

        return $file + [
            'available' => $available,
            'preview_url' => $url.(str_contains($url, '?') ? '&' : '?').'preview=1',
            'download_url' => $url,
        ];
    }
}
