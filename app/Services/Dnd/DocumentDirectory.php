<?php

namespace App\Services\Dnd;

use App\Http\Controllers\Dnd\DocumentEvidenceController;
use App\Models\ArchivedDocument;
use App\Models\CorporateDocument;
use App\Models\DealerApplication;
use App\Models\DndStorageItem;
use App\Models\DocumentStorageItem;
use App\Models\SiteFile;
use App\Models\SiteLease;
use App\Models\SitePermit;
use App\Models\SiteProjectPlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DocumentDirectory
{
    public function years(DealerApplication $dealer, Collection $uploads): Collection
    {
        $years = $uploads->toBase()->map(fn (array $file) => $file['date']->format('Y'));
        if ($years->isEmpty()) {
            $years->push($this->localDate($dealer->created_at?->toIso8601String())?->format('Y') ?? now()->format('Y'));
        }
        $stored = DndStorageItem::where('scope', 'like', "dealer:{$dealer->id}:year:%")
            ->distinct()->pluck('scope')->map(fn ($scope) => Str::afterLast($scope, ':'));
        $archived = ArchivedDocument::forDepartment(DocumentStorageItem::DEPARTMENT_DND)
            ->forSite($dealer->site_id)
            ->distinct()
            ->pluck('document_year')
            ->map(fn ($year) => (string) $year);

        return $years->concat($stored)->concat($archived)->unique()->values();
    }

    /** @return array<string, array{label: string, section_key: string, has_validity_hint: bool}> */
    public function archiveDocumentTypes(): array
    {
        return [
            SitePermit::TYPE_LEASE_CONTRACT => [
                'label' => 'Lease Contract',
                'section_key' => 'lease',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_RPT_DOCUMENT => [
                'label' => 'Real Property Tax Receipt',
                'section_key' => 'lease',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_BUILDING_PERMIT => [
                'label' => 'Building Permit',
                'section_key' => 'project',
                'has_validity_hint' => true,
            ],
        ];
    }

    public const SECTIONS = [
        'dealer' => 'Dealer Documents',
        'lease' => 'Lease Documents',
        'project' => 'Project Documents',
    ];

    private const DEALER_FILES = [
        'bp_final_file_input' => 'Final Business Plan',
        'noa_award_file_input' => 'Notice of Award',
        'sc_notarized_file_input' => 'Secretary Certificate or Board Resolution',
        'da_executed_file_input' => 'Dealer Agreement',
    ];

    private const LEASE_FILES = [
        'lease_contract_file_input' => 'Lease Contract',
        'tax_declaration_file_input' => 'Tax Declaration',
        'rpt_file_input' => 'Real Property Tax Receipt',
        'lease_site_plan_input' => 'Site Plan',
        'lease_pretermination_file_input' => 'Lease Pre-termination',
    ];

    private const PROJECT_FILES = [
        'pp_ocular_inspection_report_input' => 'Site Ocular Inspection',
        'pp_final_architectural_plan_input' => 'Final Architectural Plans',
        'pp_bid_comparison_input' => 'Bid Comparison Report',
        'pp_building_permit_file_input' => 'Building Permit',
        'pp_occupancy_permit_file_input' => 'Occupancy Permit',
        'pp_certificate_of_completion_input' => 'Certificate of Completion',
        'pp_contractor_proposal_' => 'Contractor Bid Proposal',
        'pp_contractor_comparison_' => 'Contractor Bid Comparison',
        'pp_contractor_inspection_' => 'Contractor Inspection Report',
        'pp_soa_statement_' => 'Statement of Account',
        'pp_soa_voucher_' => 'Check Voucher',
    ];

    public function __construct(private readonly DealerDevelopmentPersistence $persistence) {}

    public function files(DealerApplication $dealer): Collection
    {
        $site = $dealer->site;
        $additionalDocuments = collect($dealer->additional_documents);
        $additionalTitles = $additionalDocuments->pluck('name', 'id');
        $siteFiles = $site->evidenceFiles();
        $priorOwnedLeases = SiteLease::query()->where('site_id', $site->id)
            ->when($site->lease, fn ($query) => $query->whereKeyNot($site->lease->id))
            ->with(['files', 'priorTerms'])->get();
        $leases = $priorOwnedLeases->concat($site->lease ? [$site->lease->loadMissing('priorTerms')] : []);
        $expiries = $additionalDocuments->where('has_validity', true)->whereNotNull('file_id')
            ->pluck('validity', 'file_id')->all();
        $plan = $site->projectPlan;
        if ($plan?->building_permit_file_id) {
            $expiries[$plan->building_permit_file_id] = $plan->building_permit_date?->toDateString();
        }
        foreach ($leases as $lease) {
            foreach ($lease->priorTerms as $priorTerm) {
                $term = new SiteLease($priorTerm->terms ?? []);
                if ($term->lease_contract_file_id) {
                    $expiries[$term->lease_contract_file_id] ??= $term->applicableEndDate()?->toDateString();
                }
            }
            if ($lease->lease_contract_file_id) {
                $expiries[$lease->lease_contract_file_id] = $lease->applicableEndDate()?->toDateString();
            }
        }

        $disk = Storage::disk('local');
        $fileAvailability = [];
        $fileExists = function (string $path) use ($disk, &$fileAvailability): bool {
            return $fileAvailability[$path] ??= $disk->fileExists($path);
        };
        $referenceSet = array_flip(SavedUploadCleanup::references($site, $priorOwnedLeases, $dealer));
        $sharedLease = null;
        $uploads = $siteFiles->concat($priorOwnedLeases->flatMap->files)->unique('id')
            ->filter(fn (SiteFile $file) => isset($referenceSet[$file->id]) && filled($file->file_path) && $this->sectionForContext($file->context) !== null)
            ->sortByDesc('id')->unique('file_path')
            ->filter(fn (SiteFile $file) => $fileExists($file->file_path))
            ->map(function (SiteFile $file) use ($dealer, $site, $additionalTitles, $expiries, &$sharedLease) {
                $entry = $this->siteFile($file, $additionalTitles, $expiries[$file->id] ?? null);
                if ($entry && ! $site->isDealerClosed() && $dealer->status !== 'completed'
                    && ($slot = DocumentEvidenceController::slot($dealer, $file))
                    && DocumentEvidenceController::canChange($dealer, $slot[0])) {
                    $entry['evidence_url'] = route('dnd.documents.evidence', [$dealer, $file], absolute: false);
                    $entry['shared_lease'] = $slot[0] instanceof SiteLease
                        && ($sharedLease ??= $slot[0]->linkedSites()->whereKeyNot($site->id)->exists());
                }

                return $entry;
            })->filter();

        $companyFiles = collect($this->persistence->corporateDocumentsForApplicant($site->company, $site))
            ->where('available', true)
            ->map(fn (array $file) => [
                ...$file,
                'section' => 'dealer',
                'date' => $this->localDate($file['uploaded_at_datetime']),
            ]);

        $tz = config('compliance.sla.timezone', 'Asia/Manila');
        $isClosed = $site->isDealerClosed();
        $archivedFiles = ArchivedDocument::forDepartment(DocumentStorageItem::DEPARTMENT_DND)
            ->forSite($site->id)
            ->get()
            ->filter(fn (ArchivedDocument $archive): bool => filled($archive->file_path) && $fileExists($archive->file_path))
            ->map(function (ArchivedDocument $archive) use ($isClosed, $tz): array {
                $replaceUrl = $isClosed ? null : route('dnd.documents.archives.replace', $archive, absolute: false);
                $deleteUrl = $isClosed ? null : route('dnd.documents.archives.destroy', $archive, absolute: false);

                return $archive->directoryFile(
                    route('dnd.documents.archives.file', [$archive, 'preview' => 1]),
                    route('dnd.documents.archives.file', [$archive, 'download' => 1]),
                    $replaceUrl,
                    $deleteUrl,
                ) + [
                    'section' => $archive->section_key,
                    'date' => CarbonImmutable::create($archive->document_year, 12, 31, 0, 0, 0, $tz),
                    'expiry' => $archive->validity_date
                        ? CarbonImmutable::parse($archive->validity_date->toDateString(), $tz)->startOfDay()
                        : null,
                ];
            });

        return $uploads->concat($companyFiles)->concat($archivedFiles)->filter(fn (array $file) => $file['date'] !== null)->values();
    }

    /** Group only the visible uploads for this year, before applying pagination. */
    public function groupProjectFiles(Collection $files, ?SiteProjectPlan $plan, string $search): Collection
    {
        $matches = static fn (array $file) => $search === ''
            || Str::contains($file['title'].' '.$file['file_name'], $search, ignoreCase: true);
        if (! $plan || ! $files->contains('section', 'project')) {
            return $files->filter($matches);
        }

        // Upload context suffixes can be stale after a bidder or billing row is removed.
        $project = $files->where('section', 'project')->keyBy('id');
        $folders = collect();
        $addFolder = static function (string $kind, int $position, string $title, array $ids) use ($project, $folders, $matches, $search) {
            $children = collect($ids)->filter()->map(fn ($id) => $project->pull('site-'.$id))->filter();
            if ($search !== '' && ! Str::contains($title, $search, ignoreCase: true)) {
                $children = $children->filter($matches);
            }
            if ($children->isNotEmpty()) {
                $folders->push([
                    'id' => $kind.'-'.$position, 'section' => 'project', 'kind' => $kind,
                    'title' => $title, 'position' => $position, 'children' => $children->values(),
                    'date' => $children->max('date'),
                ]);
            }
        };

        foreach ($plan->contractors as $index => $contractor) {
            $addFolder('contractor', $index, $contractor->name ?: 'Contractor '.($index + 1), [
                $contractor->inspection_report_file_id, $contractor->proposal_file_id, $contractor->bid_comparison_file_id,
            ]);
        }
        foreach ($plan->soas ?? [] as $index => $row) {
            $addFolder('soa', $index, ! empty($row['is_retention']) ? 'Final SOA' : 'SOA '.($index + 1), [
                $row['statement_id'] ?? null, $row['voucher_id'] ?? null,
            ]);
        }

        return $files->where('section', '!=', 'project')->concat($project)->filter($matches)->concat($folders);
    }

    public function localDate(?string $date): ?CarbonImmutable
    {
        return $date === null ? null : CarbonImmutable::parse($date)
            ->setTimezone(config('compliance.sla.timezone', 'Asia/Manila'));
    }

    /** @return array<int, string> */
    public function yearSpans(Collection $dealers): array
    {
        if ($dealers->isEmpty()) {
            return [];
        }

        $sites = $dealers->pluck('site');
        $siteIds = $sites->pluck('id');
        $dealers->loadMissing(['site.projectPlan.contractors', 'site.lease.priorTerms']);
        $ownedLeases = SiteLease::whereIn('site_id', $siteIds)->with('priorTerms')->get()->groupBy('site_id');
        $leaseIds = $ownedLeases->flatten(1)->pluck('id')->merge($sites->pluck('current_lease_id')->filter());
        $uploads = SiteFile::query()->whereNotNull('file_path')->where('file_path', '<>', '')
            ->where(fn ($query) => $query
                ->whereIn('site_id', $siteIds)->orWhereIn('site_lease_id', $leaseIds))
            ->get(['id', 'site_id', 'site_lease_id', 'context', 'file_path', 'created_at'])
            ->filter(fn (SiteFile $file) => $this->sectionForContext($file->context) !== null);
        $siteUploads = $uploads->whereNotNull('site_id')->groupBy('site_id');
        $leaseUploads = $uploads->whereNotNull('site_lease_id')->groupBy('site_lease_id');
        $includeCorporate = config('compliance.features.permits_licenses', true);
        if ($includeCorporate) {
            $dealers->loadMissing(['site.currentCorporateDocuments', 'site.company.currentCompanyWideCorporateDocuments']);
        }

        $disk = Storage::disk('local');
        $fileAvailability = [];
        $fileExists = function (string $path) use ($disk, &$fileAvailability): bool {
            return $fileAvailability[$path] ??= $disk->fileExists($path);
        };
        $defaultYear = now(config('compliance.sla.timezone', 'Asia/Manila'))->year;

        return $dealers->mapWithKeys(function (DealerApplication $dealer) use ($ownedLeases, $siteUploads, $leaseUploads, $includeCorporate, $fileExists, $defaultYear): array {
            $site = $dealer->site;
            $leases = $ownedLeases->get($site->id, collect())->pluck('id')->push($site->current_lease_id)->filter()->unique();
            $referenceSet = array_flip(SavedUploadCleanup::references($site, $ownedLeases->get($site->id, []), $dealer));
            $dates = $siteUploads->get($site->id, collect())
                ->concat($leases->flatMap(fn ($id) => $leaseUploads->get($id, collect())))
                ->filter(fn (SiteFile $file) => isset($referenceSet[$file->id]))
                ->sortByDesc('id')->unique('file_path')
                ->filter(fn (SiteFile $file) => $fileExists($file->file_path))
                ->pluck('created_at')
                ->push($dealer->created_at);
            if ($includeCorporate) {
                $dates = $dates->concat($site->company->currentApplicantDocuments($site)
                    ->only(array_keys(CorporateDocument::SHARED_TYPES + CorporateDocument::BIR_TYPES))
                    ->filter(fn (CorporateDocument $document) => $document->hasStoredFile())->pluck('created_at'));
            }

            $years = $dates->filter()->map(fn ($date) => $this->localDate($date->toIso8601String())->year);
            $first = $years->min() ?? $defaultYear;
            $last = $years->max() ?? $first;

            return [$dealer->id => $first === $last ? (string) $first : $first.'–'.$last];
        })->all();
    }

    private function sectionForContext(string $context): ?string
    {
        return match (true) {
            isset(self::DEALER_FILES[$context]), str_starts_with($context, DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX) => 'dealer',
            isset(self::LEASE_FILES[$context]) => 'lease',
            str_starts_with($context, 'pp_') => 'project',
            default => null,
        };
    }

    private function siteFile(SiteFile $file, Collection $additionalTitles, ?string $expiry): ?array
    {
        $context = $file->context;
        $additional = DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX;
        $section = $this->sectionForContext($context);
        if ($section === null) {
            return null;
        }

        $title = match ($section) {
            'dealer' => self::DEALER_FILES[$context] ?? $additionalTitles->get(substr($context, strlen($additional)), 'Additional Dealer Document'),
            'lease' => self::LEASE_FILES[$context],
            'project' => $this->projectTitle($context),
        };
        $url = route('dnd.dealer-development.files.download', $file);

        return [
            'id' => 'site-'.$file->id,
            'section' => $section,
            'title' => $title,
            'file_name' => $file->original_file_name,
            'mime_type' => $file->mime_type,
            'date' => $this->localDate($file->created_at?->toIso8601String()),
            'expiry' => filled($expiry) ? CarbonImmutable::parse($expiry, config('compliance.sla.timezone', 'Asia/Manila'))->startOfDay() : null,
            'path' => $file->file_path,
            'available' => true,
            'preview_url' => $url,
            'download_url' => route('dnd.dealer-development.files.download', [$file, 'download' => 1]),
        ];
    }

    private function projectTitle(string $context): string
    {
        $key = preg_replace('/\d+$/', '', $context);

        return self::PROJECT_FILES[$key] ?? Str::headline(Str::of($context)
            ->after('pp_')->replaceFirst('discipline_', '')
            ->replaceMatches('/_(?:file|input)$/', '')
            ->toString());
    }
}
