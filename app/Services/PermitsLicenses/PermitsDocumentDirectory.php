<?php

namespace App\Services\PermitsLicenses;

use App\Contracts\DocumentDirectoryAdapter;
use App\Models\ArchivedDocument;
use App\Models\BusinessPermitSubmission;
use App\Models\CorporateDocument;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Models\SiteFile;
use App\Models\SitePermit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class PermitsDocumentDirectory implements DocumentDirectoryAdapter
{
    public const SECTIONS = [
        'dnd_requirements' => 'Requirements from DND',
        'business_permit' => 'Business Permit',
        'other_permits' => 'Other Permits',
    ];

    public function department(): string
    {
        return DocumentStorageItem::DEPARTMENT_PERMITS;
    }

    public function title(): string
    {
        return 'Documents Directory';
    }

    public function storageFoldersHeading(): string
    {
        return 'Permits folders';
    }

    public function storagePanelTitle(): string
    {
        return 'Permits storage';
    }

    public function sections(): array
    {
        return self::SECTIONS;
    }

    public function perPage(): int
    {
        return 10;
    }

    public function supportsCreateCompany(): bool
    {
        return false;
    }

    public function archiveDocumentTypes(): array
    {
        return [
            'business_permit' => [
                'label' => 'Business Permit',
                'section_key' => 'business_permit',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_BFP_FSIC => [
                'label' => SitePermit::TYPES[SitePermit::TYPE_BFP_FSIC],
                'section_key' => 'other_permits',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_SANITARY_PERMIT => [
                'label' => SitePermit::TYPES[SitePermit::TYPE_SANITARY_PERMIT],
                'section_key' => 'other_permits',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_BUILDING_INSPECTION => [
                'label' => SitePermit::TYPES[SitePermit::TYPE_BUILDING_INSPECTION],
                'section_key' => 'other_permits',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_DTI_PERMIT => [
                'label' => SitePermit::TYPES[SitePermit::TYPE_DTI_PERMIT],
                'section_key' => 'other_permits',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_CGLI_INSURANCE => [
                'label' => SitePermit::TYPES[SitePermit::TYPE_CGLI_INSURANCE],
                'section_key' => 'other_permits',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_PERFORMANCE_BOND => [
                'label' => SitePermit::TYPES[SitePermit::TYPE_PERFORMANCE_BOND],
                'section_key' => 'other_permits',
                'has_validity_hint' => true,
            ],
            SitePermit::TYPE_PCO_DENR_ACCREDITATION => [
                'label' => SitePermit::TYPES[SitePermit::TYPE_PCO_DENR_ACCREDITATION],
                'section_key' => 'other_permits',
                'has_validity_hint' => true,
            ],
        ];
    }

    public function visibleSites(?callable $fileExists = null): Collection
    {
        if ($fileExists === null) {
            $disk = Storage::disk('local');
            $availability = [];
            $fileExists = static function (string $path) use ($disk, &$availability): bool {
                return $availability[$path] ??= $disk->fileExists($path);
            };
        }

        return Site::query()
            ->availableToPermits()
            ->with(['company', 'dealerApplication.noaFile', 'lease'])
            ->get()
            ->filter(fn (Site $site): bool => $site->isAvailableToPermits($fileExists))
            ->values();
    }

    public function files(Site $site): Collection
    {
        $site->loadMissing([
            'company.currentCompanyWideCorporateDocuments',
            'currentCorporateDocuments',
            'permits',
            'businessPermitApplications.submissions',
            'lease',
            'projectPlan',
            ...array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS),
        ]);

        $disk = Storage::disk('local');
        $entries = collect();
        $isClosed = $site->isDealerClosed();
        $pinned = $this->pinnedSubmissionEvidence($site);

        if ($site->isDndProposal()) {
            foreach (GreenPrerequisiteEvaluator::DND_FILE_RELATIONS as $permitType => $relation) {
                $siteFile = data_get($site, $relation);
                if (! $siteFile instanceof SiteFile || ! filled($siteFile->file_path)) {
                    continue;
                }
                if (! $this->isAuthorizedDndSiteFile($site, $permitType, $siteFile) || ! $disk->fileExists($siteFile->file_path)) {
                    continue;
                }

                $expiry = match ($permitType) {
                    SitePermit::TYPE_LEASE_CONTRACT => $this->localExpiry($site->lease?->applicableEndDate()),
                    SitePermit::TYPE_BUILDING_PERMIT => $this->localExpiry($site->projectPlan?->building_permit_date),
                    default => null,
                };

                $entries->push([
                    'id' => 'dnd-site-file-'.$siteFile->id,
                    'section' => 'dnd_requirements',
                    'title' => SitePermit::TYPES[$permitType] ?? $permitType,
                    'file_name' => $siteFile->original_file_name ?: basename($siteFile->file_path),
                    'mime_type' => $siteFile->mime_type ?: ($disk->mimeType($siteFile->file_path) ?: 'application/octet-stream'),
                    'date' => $this->localDate($siteFile->created_at),
                    'expiry' => $expiry,
                    'path' => $siteFile->file_path,
                    'available' => true,
                    'preview_url' => route('permits-licenses.sites.files.download', [$site, $siteFile, 'preview' => 1]),
                    'download_url' => route('permits-licenses.sites.files.download', [$site, $siteFile]),
                ]);
            }
        }

        if ($site->company) {
            $corporateDocs = $site->company
                ->currentApplicantDocuments($site)
                ->only(array_keys(CorporateDocument::SHARED_TYPES));

            foreach ($corporateDocs as $doc) {
                if ($doc->file_sha256 === CompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256 || ! $doc->hasStoredFile()) {
                    continue;
                }

                $date = $this->localDate($doc->created_at ?? $doc->updated_at);
                $editable = ! $isClosed && $site->company->is_active && $doc->is_current;
                $entry = [
                    'id' => 'corporate-'.$doc->id,
                    'section' => 'dnd_requirements',
                    'title' => $doc->typeLabel(),
                    'file_name' => $doc->downloadName(),
                    'mime_type' => $doc->mime_type ?: ($disk->mimeType($doc->file_path) ?: 'application/octet-stream'),
                    'date' => $date,
                    'expiry' => null,
                    'path' => $doc->file_path,
                    'available' => true,
                    'preview_url' => route('corporate-documents.download', [$doc, 'preview' => 1]),
                    'download_url' => route('corporate-documents.download', [$doc]),
                ];

                if ($editable) {
                    $entry['properties'] = $this->editableProperties(
                        title: $entry['title'],
                        type: self::SECTIONS['dnd_requirements'],
                        filename: $entry['file_name'],
                        date: $date,
                        path: $doc->file_path,
                        replaceUrl: route('permits-licenses.documents.evidence.replace', [$site, 'corporate-document', $doc->id], absolute: false),
                        sharedCompany: true,
                    );
                }

                $entries->push($entry);
            }
        }

        foreach ($site->businessPermitApplications as $application) {
            $fileDefs = [
                'permit' => [
                    'title' => 'Business Permit',
                    'path' => $application->permit_file_path,
                    'name' => $application->permit_original_file_name,
                    'date' => $application->issued_recorded_at ?? $application->updated_at ?? $application->created_at,
                    'expiry' => $this->localExpiry($application->confirmed_expiry_date),
                ],
                'receipt' => [
                    'title' => 'Business Permit Official Receipt',
                    'path' => $application->receipt_file_path,
                    'name' => $application->receipt_original_file_name,
                    'date' => $application->receipt_recorded_at ?? $application->updated_at ?? $application->created_at,
                    'expiry' => null,
                ],
                'ctc' => [
                    'title' => 'Business Permit Certified True Copy',
                    'path' => $application->ctc_file_path,
                    'name' => $application->ctc_original_file_name,
                    'date' => $application->ctc_recorded_at ?? $application->updated_at ?? $application->created_at,
                    'expiry' => null,
                ],
            ];

            foreach ($fileDefs as $fileType => $def) {
                $path = $def['path'];
                if (! filled($path)
                    || $application->getAttribute($fileType.'_file_sha256') === CompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256
                    || ! $disk->fileExists($path)) {
                    continue;
                }

                $date = $this->localDate($def['date']);
                $isPinned = in_array($path, $pinned['paths'], true);
                $editable = ! $isClosed && ! $isPinned;
                $entry = [
                    'id' => "bp-{$application->id}-{$fileType}",
                    'section' => 'business_permit',
                    'title' => $def['title'],
                    'file_name' => $def['name'] ?: basename($path),
                    'mime_type' => $disk->mimeType($path) ?: 'application/octet-stream',
                    'date' => $date,
                    'expiry' => $def['expiry'],
                    'path' => $path,
                    'available' => true,
                    'preview_url' => route('permits-licenses.sites.business-permits.download', [$site, $application, $fileType, 'preview' => 1]),
                    'download_url' => route('permits-licenses.sites.business-permits.download', [$site, $application, $fileType]),
                ];

                if ($editable) {
                    $entry['properties'] = $this->editableProperties(
                        title: $entry['title'],
                        type: self::SECTIONS['business_permit'],
                        filename: $entry['file_name'],
                        date: $date,
                        path: $path,
                        evidenceUrl: route('permits-licenses.documents.evidence.replace', [$site, 'business-permit-file', $application->id], absolute: false).'?fileType='.$fileType,
                    );
                }

                $entries->push($entry);
            }
        }

        foreach ($site->permits as $permit) {
            if (! filled($permit->file_path)
                || $permit->file_sha256 === CompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256
                || ! $disk->fileExists($permit->file_path)) {
                continue;
            }

            $section = in_array($permit->permit_type, SitePermit::DND_HANDOFF_TYPES, true)
                ? 'dnd_requirements'
                : 'other_permits';
            $date = $this->localDate($permit->created_at ?? $permit->updated_at);
            $isPinned = in_array($permit->id, $pinned['permit_ids'], true)
                || in_array($permit->file_path, $pinned['paths'], true);
            $editable = ! $isClosed && $permit->is_current && ! $isPinned;

            $entry = [
                'id' => 'permit-'.$permit->id,
                'section' => $section,
                'title' => SitePermit::TYPES[$permit->permit_type] ?? $permit->typeLabel(),
                'file_name' => $permit->original_file_name ?: basename($permit->file_path),
                'mime_type' => $permit->mime_type ?: ($disk->mimeType($permit->file_path) ?: 'application/octet-stream'),
                'date' => $date,
                'expiry' => $this->localExpiry($permit->expiry_date),
                'path' => $permit->file_path,
                'available' => true,
                'preview_url' => route('permits-licenses.sites.permits.download', [$site, $permit, 'preview' => 1]),
                'download_url' => route('permits-licenses.sites.permits.download', [$site, $permit]),
            ];

            if ($editable) {
                $entry['properties'] = $this->editableProperties(
                    title: $entry['title'],
                    type: self::SECTIONS[$section] ?? $section,
                    filename: $entry['file_name'],
                    date: $date,
                    path: $permit->file_path,
                    evidenceUrl: route('permits-licenses.documents.evidence.replace', [$site, 'site-permit', $permit->id], absolute: false),
                );
            }

            $entries->push($entry);
        }

        $archives = ArchivedDocument::forDepartment($this->department())
            ->forSite($site->id)
            ->get();

        foreach ($archives as $archive) {
            if (! filled($archive->file_path) || ! $disk->fileExists($archive->file_path)) {
                continue;
            }

            $replaceUrl = $isClosed ? null : route('permits-licenses.documents.archives.replace', $archive, absolute: false);
            $deleteUrl = $isClosed ? null : route('permits-licenses.documents.archives.destroy', $archive, absolute: false);

            $entries->push($archive->directoryFile(
                route('permits-licenses.documents.archives.file', [$archive, 'preview' => 1]),
                route('permits-licenses.documents.archives.file', [$archive, 'download' => 1]),
                $replaceUrl,
                $deleteUrl,
            ) + [
                'section' => $archive->section_key,
                'date' => CarbonImmutable::create($archive->document_year, 12, 31, 0, 0, 0, $this->timezone()),
                'expiry' => $this->localExpiry($archive->validity_date),
                'path' => $archive->file_path,
            ]);
        }

        return $entries
            ->filter(fn (array $file): bool => $file['date'] !== null)
            ->unique('path')
            ->values();
    }

    /**
     * Collect all SitePermit IDs and file paths pinned by immutable BusinessPermitSubmission snapshots for a site.
     *
     * @return array{permit_ids: list<int>, paths: list<string>}
     */
    public function pinnedSubmissionEvidence(Site $site): array
    {
        $site->loadMissing('businessPermitApplications.submissions');

        $permitIds = [];
        $paths = [];

        foreach ($site->businessPermitApplications as $application) {
            foreach ($application->submissions as $submission) {
                $snapshot = $submission->checklist_snapshot ?? [];
                foreach ($snapshot['items'] ?? [] as $item) {
                    if (! empty($item['permit']['id'])) {
                        $permitIds[] = (int) $item['permit']['id'];
                    }
                    if (! empty($item['permit']['file_path'])) {
                        $paths[] = (string) $item['permit']['file_path'];
                    }
                    if (! empty($item['dnd_file']['file_path'])) {
                        $paths[] = (string) $item['dnd_file']['file_path'];
                    }
                }

                array_walk_recursive($snapshot, static function ($value) use (&$paths): void {
                    if (is_string($value) && str_contains($value, 'compliance-evidence/')) {
                        $paths[] = $value;
                    }
                });
            }
        }

        return [
            'permit_ids' => array_values(array_unique($permitIds)),
            'paths' => array_values(array_unique($paths)),
        ];
    }

    private function editableProperties(
        string $title,
        string $type,
        string $filename,
        ?CarbonImmutable $date,
        string $path,
        ?string $evidenceUrl = null,
        ?string $replaceUrl = null,
        bool $sharedCompany = false,
    ): array {
        return array_filter([
            'title' => $title,
            'type' => $type,
            'filename' => $filename,
            'created' => $date?->format('M j, Y, g:i A'),
            'evidenceUrl' => $evidenceUrl,
            'replaceUrl' => $replaceUrl,
            'sharedCompany' => $sharedCompany,
            'revision' => hash('sha256', $path),
            'workflowLabel' => 'Permits & Licenses',
        ], static fn ($value) => $value !== null);
    }

    public function years(Site $site, Collection $uploads): Collection
    {
        $years = $uploads->toBase()->map(fn (array $file): string => $file['date']->format('Y'));
        if ($years->isEmpty()) {
            $fallback = $site->dealerApplication?->created_at ?? $site->created_at ?? now();
            $years->push($this->localDate($fallback)?->format('Y') ?? now($this->timezone())->format('Y'));
        }

        $stored = DocumentStorageItem::forDepartment($this->department())
            ->where('scope', 'like', "site:{$site->id}:year:%")
            ->distinct()
            ->pluck('scope')
            ->map(fn (string $scope): string => Str::afterLast($scope, ':'));

        $archived = ArchivedDocument::forDepartment($this->department())
            ->forSite($site->id)
            ->distinct()
            ->pluck('document_year')
            ->map(fn ($year): string => (string) $year);

        return $years->concat($stored)->concat($archived)->unique()->values();
    }

    /** @return array<int, string> */
    public function yearSpans(Collection $sites): array
    {
        if ($sites->isEmpty()) {
            return [];
        }

        return $sites->mapWithKeys(function (Site $site): array {
            $years = $this->years($site, $this->files($site))->map(fn (string $year): int => (int) $year);
            $first = $years->min() ?? now($this->timezone())->year;
            $last = $years->max() ?? $first;

            return [$site->id => $first === $last ? (string) $first : $first.'–'.$last];
        })->all();
    }

    public function localDate(CarbonInterface|string|null $date): ?CarbonImmutable
    {
        if ($date === null) {
            return null;
        }

        $carbon = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)
            : CarbonImmutable::parse($date);

        return $carbon->setTimezone($this->timezone());
    }

    private function localExpiry(?CarbonInterface $date): ?CarbonImmutable
    {
        return $date === null
            ? null
            : CarbonImmutable::parse($date->toDateString(), $this->timezone())->startOfDay();
    }

    private function timezone(): string
    {
        return config('compliance.sla.timezone', 'Asia/Manila');
    }

    private function isAuthorizedDndSiteFile(Site $site, string $permitType, SiteFile $siteFile): bool
    {
        $isSiteEvidence = (int) $siteFile->site_id === (int) $site->id
            && Str::startsWith($siteFile->file_path, "dnd-sites/{$site->id}/");

        $isLeaseEvidence = in_array($permitType, [
            SitePermit::TYPE_LEASE_CONTRACT,
            SitePermit::TYPE_TAX_DECLARATION,
            SitePermit::TYPE_RPT_DOCUMENT,
        ], true)
            && $site->lease
            && (int) $siteFile->site_lease_id === (int) $site->lease->id
            && Str::startsWith($siteFile->file_path, 'dnd-sites/');

        return $isSiteEvidence || $isLeaseEvidence;
    }
}
