<?php

namespace App\Services\SalesSupport;

use App\Contracts\DocumentDirectoryAdapter;
use App\Models\ArchivedDocument;
use App\Models\BusinessPermitApplication;
use App\Models\DocumentStorageItem;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\Site;
use App\Services\PermitsLicenses\CompanyDocumentDirectory as PermitsCompanyDocumentDirectory;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class SalesSupportDocumentDirectory implements DocumentDirectoryAdapter
{
    public const PHOTOS_FOLDER = 'photos';

    public const SECTIONS = [
        'lto_accreditation' => 'LTO Accreditation',
        'documents_ids' => 'Documents & IDs',
    ];

    public const PHOTO_ITEM_KEYS = [
        'showroom',
        'lto_tarpaulin',
        'glass_door',
        'facade',
    ];

    public const NEW_APP_DOC_KEYS = [
        'signed-form',
        'secretary_certificate',
        'corporate_secretary_ids',
        'authorized_signatory_ids',
        'invoice',
        'inspection_certificate',
    ];

    public const RENEWAL_DOC_KEYS = [
        'renewal-signed-form',
        'secretary_certificate',
        'corporate_secretary_ids',
        'authorized_signatory_ids',
    ];

    public function __construct(private readonly LtoBusinessPermitDocuments $businessPermits) {}

    public function department(): string
    {
        return DocumentStorageItem::DEPARTMENT_SALES_SUPPORT;
    }

    public function title(): string
    {
        return 'Documents Directory';
    }

    public function storageFoldersHeading(): string
    {
        return 'Sales Support folders';
    }

    public function storagePanelTitle(): string
    {
        return 'Sales Support storage';
    }

    public function sections(): array
    {
        return self::SECTIONS;
    }

    /** @return array<string, string> */
    public function sectionsForFolder(?array $term, bool $isPhotos = false): array
    {
        if ($isPhotos) {
            return ['photos' => 'Photos'];
        }

        return [
            'lto_accreditation' => $term['section1_label'] ?? 'New LTO Accreditation',
            'documents_ids' => 'Documents & IDs',
        ];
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
            LtoDraftItem::ACCREDITATION_KEY => [
                'label' => 'LTO Accreditation Certificate',
                'section_key' => 'lto_accreditation',
                'has_validity_hint' => true,
            ],
            'signed_form' => [
                'label' => 'Signed Application / Renewal Form',
                'section_key' => 'documents_ids',
                'has_validity_hint' => false,
            ],
            'secretary_certificate' => [
                'label' => "Secretary's Certificate (Notarized)",
                'section_key' => 'documents_ids',
                'has_validity_hint' => false,
            ],
            'corporate_secretary_ids' => [
                'label' => 'Corporate Secretary IDs',
                'section_key' => 'documents_ids',
                'has_validity_hint' => false,
            ],
            'authorized_signatory_ids' => [
                'label' => 'Authorized Signatory IDs',
                'section_key' => 'documents_ids',
                'has_validity_hint' => false,
            ],
            'business_permit_ctc' => [
                'label' => 'Business Permit CTC',
                'section_key' => 'documents_ids',
                'has_validity_hint' => true,
            ],
            'business_permit_receipt' => [
                'label' => 'Business Permit Receipt',
                'section_key' => 'documents_ids',
                'has_validity_hint' => false,
            ],
            'unsold_units' => [
                'label' => 'Signed Unsold-Unit Document',
                'section_key' => 'documents_ids',
                'has_validity_hint' => false,
            ],
            'invoice' => [
                'label' => 'Invoice',
                'section_key' => 'documents_ids',
                'has_validity_hint' => false,
            ],
            'inspection_certificate' => [
                'label' => 'Inspection Certificate',
                'section_key' => 'documents_ids',
                'has_validity_hint' => false,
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

        $startedReferences = LtoDraftItem::query()
            ->where('reference', 'not like', LtoDraftItem::RENEWAL_PREFIX.'%')
            ->where('reference', '!=', LtoDraftItem::REFERENCE)
            ->distinct()
            ->pluck('reference')
            ->map(fn (string $ref): string => strtoupper($ref));

        $startedLookup = array_fill_keys($startedReferences->all(), true);
        $accreditedIds = LtoAccreditation::query()->pluck('site_id');
        $accreditedLookup = array_fill_keys($accreditedIds->map(fn ($id): int => (int) $id)->all(), true);

        $sites = Site::query()
            ->with(['company', 'dealerApplication.noaFile', 'dealerApplication.bpFile', 'lease'])
            ->where(function ($query) use ($accreditedIds, $startedReferences): void {
                if ($accreditedIds->isNotEmpty()) {
                    $query->whereIn('id', $accreditedIds);
                }

                $query->orWhereHas('dealerApplication', function ($dealerQuery) use ($startedReferences): void {
                    $dealerQuery->where(function ($eligible): void {
                        $eligible->where('noa_status', 'signed_and_notarized')
                            ->whereNotNull('noa_file_id');
                    });

                    if ($startedReferences->isNotEmpty()) {
                        $dealerQuery->orWhereIn('reference_code', $startedReferences);
                    }
                });
            })
            ->get();

        return $sites->filter(function (Site $site) use ($accreditedLookup, $startedLookup, $fileExists): bool {
            if (isset($accreditedLookup[$site->id])) {
                return true;
            }

            $dealer = $site->dealerApplication;
            if (! $dealer) {
                return false;
            }

            if (isset($startedLookup[strtoupper($dealer->reference_code)])) {
                return $site->isAvailableToPermits($fileExists);
            }

            return $dealer->canRequestCompanyDocuments($fileExists);
        })->values();
    }

    public function isSiteVisible(Site $site, ?callable $fileExists = null): bool
    {
        if (LtoAccreditation::query()->where('site_id', $site->id)->exists()) {
            return true;
        }

        $site->loadMissing(['dealerApplication.noaFile', 'dealerApplication.bpFile']);
        $dealer = $site->dealerApplication;
        if (! $dealer) {
            return false;
        }

        $ref = strtoupper((string) $dealer->reference_code);
        if ($ref !== ''
            && $ref !== LtoDraftItem::REFERENCE
            && ! str_starts_with($ref, LtoDraftItem::RENEWAL_PREFIX)
            && LtoDraftItem::query()->where('reference', $ref)->exists()) {
            return $site->isAvailableToPermits($fileExists);
        }

        return $dealer->canRequestCompanyDocuments($fileExists);
    }

    public function draftBelongsToSite(Site $site, LtoDraftItem $draft): bool
    {
        $site->loadMissing('dealerApplication');
        $appRef = $site->dealerApplication?->reference_code;
        $allowedRefs = array_filter([
            $appRef && strtoupper($appRef) !== LtoDraftItem::REFERENCE ? strtoupper($appRef) : null,
            LtoDraftItem::renewalReference($site->reference_code),
        ]);

        return in_array(strtoupper($draft->reference), $allowedRefs, true);
    }

    public function isEditableItemKey(string $itemKey): bool
    {
        return $itemKey === LtoDraftItem::ACCREDITATION_KEY
            || in_array($itemKey, self::NEW_APP_DOC_KEYS, true)
            || in_array($itemKey, self::RENEWAL_DOC_KEYS, true)
            || in_array($itemKey, self::PHOTO_ITEM_KEYS, true);
    }

    /**
     * Load department-wide LTO drafts for a site, picking the latest available row per (cycle, item_key).
     *
     * @return array{
     *     accreditation: ?LtoAccreditation,
     *     new_app: Collection<string, LtoDraftItem>,
     *     renewals: Collection<int, Collection<string, LtoDraftItem>>,
     * }
     */
    public function siteLtoState(Site $site): array
    {
        $site->loadMissing('dealerApplication');

        $accreditation = LtoAccreditation::with('inventoryTasks')
            ->where('site_id', $site->id)
            ->first();

        $appRef = $site->dealerApplication?->reference_code;
        $renewalRef = LtoDraftItem::renewalReference($site->reference_code);

        $references = array_values(array_filter([
            $appRef && strtoupper($appRef) !== LtoDraftItem::REFERENCE ? strtoupper($appRef) : null,
            $renewalRef,
        ]));

        $allDrafts = $references === []
            ? collect()
            : LtoDraftItem::query()
                ->whereIn('reference', $references)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get();

        [$newApp, $renewals] = $this->partitionDrafts($allDrafts);

        return [
            'accreditation' => $accreditation,
            'new_app' => $newApp,
            'renewals' => $renewals,
        ];
    }

    /**
     * Resolve per-year LTO folders for a dealership with lifecycle status badges and lock flags.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function terms(Site $site, ?array $state = null): Collection
    {
        $state ??= $this->siteLtoState($site);

        $archivedYears = ArchivedDocument::forDepartment($this->department())
            ->forSite($site->id)
            ->distinct()
            ->pluck('document_year')
            ->map(fn ($year): string => (string) $year);

        $storedYears = DocumentStorageItem::forDepartment($this->department())
            ->where('scope', 'like', "site:{$site->id}:year:%")
            ->distinct()
            ->pluck('scope')
            ->map(fn (string $scope): string => Str::afterLast($scope, ':'))
            ->filter(fn (string $year): bool => (bool) preg_match('/^\d{4}$/', $year));

        return $this->buildTerms($site, $state, $archivedYears, $storedYears);
    }

    /**
     * @param  Collection<int, string>  $archivedYears
     * @param  Collection<int, string>  $storedYears
     * @return Collection<string, array<string, mixed>>
     */
    private function buildTerms(Site $site, array $state, Collection $archivedYears, Collection $storedYears): Collection
    {
        /** @var ?LtoAccreditation $accreditation */
        $accreditation = $state['accreditation'];
        /** @var Collection<string, LtoDraftItem> $newApp */
        $newApp = $state['new_app'];
        /** @var Collection<int, Collection<string, LtoDraftItem>> $renewals */
        $renewals = $state['renewals'];

        $inventoryTasks = $accreditation?->inventoryTasks->keyBy('renewal_cycle') ?? collect();
        $completedCycle = (int) ($accreditation?->completed_renewal_cycle ?? 0);
        $hasNewApp = $site->dealerApplication !== null || $newApp->isNotEmpty();

        $cycles = collect();
        if ($accreditation) {
            if ($completedCycle >= 1) {
                $cycles = $cycles->merge(range(1, $completedCycle));
            }
            $cycles = $cycles->merge($renewals->keys());
            $cycles = $cycles->merge(
                $inventoryTasks
                    ->filter(fn ($task): bool => $task->requested_at !== null || $task->hasSignedFile() || ! empty($task->units))
                    ->keys()
            );
            $cycles = $cycles->map(fn ($cycle): int => (int) $cycle)
                ->filter(fn (int $cycle): bool => $cycle >= 1)
                ->unique()
                ->sort()
                ->values();
        }

        $terms = [];
        $lastYear = null;

        if ($hasNewApp) {
            $newAppYear = $this->resolveNewApplicationYear($site, $newApp);
            $newAppDate = $this->latestDraftDate($newApp->except(self::PHOTO_ITEM_KEYS))
                ?? $this->localDate($site->dealerApplication?->updated_at ?? $site->updated_at);

            $terms[(string) $newAppYear] = [
                'year' => (string) $newAppYear,
                'kind' => 'new_application',
                'cycle' => null,
                'section1_label' => 'New LTO Accreditation',
                'completed' => (bool) $newApp->get(LtoDraftItem::ACCREDITATION_KEY)?->hasRequiredEvidence(),
                'date' => $newAppDate,
            ];
            $lastYear = $newAppYear;
        } elseif ($accreditation) {
            $cycleOneCert = $renewals->get(1)?->get(LtoDraftItem::ACCREDITATION_KEY);
            $priorExpiryYear = $this->parseYear($cycleOneCert?->fields['prior-expiry-date'] ?? null);

            $baseYear = match (true) {
                $priorExpiryYear !== null => $priorExpiryYear,
                $completedCycle === 0 && $accreditation->expires_on !== null => $accreditation->expires_on->year,
                default => ($this->localDate($accreditation->created_at ?? $site->created_at ?? now()) ?? now($this->timezone()))->year,
            };

            $terms[(string) $baseYear] = [
                'year' => (string) $baseYear,
                'kind' => 'preexisting_accreditation',
                'cycle' => null,
                'section1_label' => 'Renewed LTO Accreditation',
                'completed' => true,
                'date' => $this->localDate($accreditation->created_at ?? $site->updated_at),
            ];
            $lastYear = $baseYear;
        }

        foreach ($cycles as $cycle) {
            $isCompleted = $cycle <= $completedCycle;
            $cycleDrafts = $renewals->get($cycle, collect());
            $certDraft = $cycleDrafts->get(LtoDraftItem::ACCREDITATION_KEY);
            $task = $inventoryTasks->get($cycle);

            $validityYear = $isCompleted ? $this->parseYear($certDraft?->fields['validity-date'] ?? null) : null;
            if ($validityYear !== null) {
                $cycleYear = $lastYear !== null ? max($lastYear + 1, $validityYear) : $validityYear;
            } else {
                $expiryYear = $accreditation?->expires_on?->year;
                $nextFromExpiry = $expiryYear !== null ? $expiryYear + 1 : now($this->timezone())->year;
                $cycleYear = $lastYear !== null ? max($lastYear + 1, $nextFromExpiry) : $nextFromExpiry;
            }

            $cycleDate = $this->latestDraftDate($cycleDrafts);
            $taskDate = $this->localDate($task?->completed_at ?? $task?->updated_at);
            if ($taskDate && (! $cycleDate || $taskDate->gt($cycleDate))) {
                $cycleDate = $taskDate;
            }

            $terms[(string) $cycleYear] = [
                'year' => (string) $cycleYear,
                'kind' => 'renewal',
                'cycle' => $cycle,
                'section1_label' => 'Renewed LTO Accreditation',
                'completed' => $isCompleted,
                'date' => $cycleDate ?? $this->localDate($accreditation?->updated_at),
            ];
            $lastYear = $cycleYear;
        }

        // Determine the single Active workflow year (latest completed renewal, else initial application/accreditation)
        $activeYearKey = null;
        if ($completedCycle >= 1) {
            foreach ($terms as $yearKey => $term) {
                if ($term['kind'] === 'renewal' && $term['cycle'] === $completedCycle) {
                    $activeYearKey = $yearKey;
                }
            }
        }
        if ($activeYearKey === null) {
            foreach ($terms as $yearKey => $term) {
                if (in_array($term['kind'], ['new_application', 'preexisting_accreditation'], true)) {
                    $activeYearKey = $yearKey;
                    break;
                }
            }
        }

        foreach ($terms as $yearKey => $term) {
            if ($term['kind'] === 'renewal' && ! $term['completed']) {
                $terms[$yearKey] += [
                    'status' => 'pending',
                    'status_badge' => 'Pending',
                    'status_variant' => 'in-progress',
                    'locked_archive' => false,
                ];
            } elseif ($yearKey === $activeYearKey) {
                $terms[$yearKey] += [
                    'status' => 'active',
                    'status_badge' => 'Current',
                    'status_variant' => 'neutral',
                    'locked_archive' => false,
                ];
            } else {
                $terms[$yearKey] += [
                    'status' => 'archived',
                    'status_badge' => 'Archived',
                    'status_variant' => 'neutral',
                    'locked_archive' => true,
                ];
            }
        }

        foreach ($archivedYears->concat($storedYears)->unique() as $extraYear) {
            if (! isset($terms[$extraYear])) {
                $terms[$extraYear] = [
                    'year' => $extraYear,
                    'kind' => 'archive',
                    'cycle' => null,
                    'section1_label' => 'Renewed LTO Accreditation',
                    'completed' => true,
                    'status' => 'archived',
                    'status_badge' => 'Archived',
                    'status_variant' => 'neutral',
                    'locked_archive' => false,
                    'date' => CarbonImmutable::create((int) $extraYear, 12, 31, 0, 0, 0, $this->timezone()),
                ];
            }
        }

        return collect($terms);
    }

    public function isLockedArchivedYear(Site $site, string $year): bool
    {
        if ($year === self::PHOTOS_FOLDER) {
            return false;
        }

        $term = $this->terms($site)->get($year);

        return (bool) ($term['locked_archive'] ?? false);
    }

    public function isDraftLockedArchived(Site $site, LtoDraftItem $draft, ?LtoAccreditation $accreditation = null): bool
    {
        if (in_array($draft->item_key, self::PHOTO_ITEM_KEYS, true)) {
            return false;
        }

        $accreditation ??= LtoAccreditation::query()->where('site_id', $site->id)->first();
        $completedCycle = (int) ($accreditation?->completed_renewal_cycle ?? 0);

        if (str_starts_with(strtoupper($draft->reference), LtoDraftItem::RENEWAL_PREFIX)) {
            $cycle = max(1, (int) $draft->renewal_cycle);

            return $completedCycle >= 1 && $cycle < $completedCycle;
        }

        return $completedCycle >= 1;
    }

    /** @return Collection<int, array<string, mixed>> */
    public function filesForYear(Site $site, string $year, ?array $state = null, ?Collection $terms = null): Collection
    {
        $state ??= $this->siteLtoState($site);
        $terms ??= $this->terms($site, $state);
        $term = $terms->get($year);

        if (! $term) {
            return collect();
        }

        $disk = Storage::disk('local');
        $entries = collect();
        $isClosed = $site->isDealerClosed();
        $isReadOnlyTerm = $isClosed || (bool) $term['locked_archive'];
        /** @var ?LtoAccreditation $accreditation */
        $accreditation = $state['accreditation'];
        /** @var Collection<string, LtoDraftItem> $newApp */
        $newApp = $state['new_app'];
        /** @var Collection<int, Collection<string, LtoDraftItem>> $renewals */
        $renewals = $state['renewals'];

        $appLabels = $this->itemLabels(LtoDraftItem::sections());
        $renewalLabels = $this->itemLabels(LtoDraftItem::renewalSections());
        $section1Label = $term['section1_label'];

        if ($term['kind'] === 'new_application') {
            $cert = $newApp->get(LtoDraftItem::ACCREDITATION_KEY);
            if ($cert) {
                $hasActiveAccreditation = $accreditation !== null && (int) $accreditation->completed_renewal_cycle === 0;
                $entries = $entries->merge($this->draftFileEntries(
                    site: $site,
                    draft: $cert,
                    section: 'lto_accreditation',
                    sectionLabel: $section1Label,
                    title: 'LTO Accreditation Certificate',
                    editable: ! $isReadOnlyTerm,
                    allowDelete: ! $hasActiveAccreditation,
                    expiry: $this->localExpiry($cert->fields['validity-date'] ?? null),
                    disk: $disk,
                ));
            }

            foreach (self::NEW_APP_DOC_KEYS as $key) {
                $draft = $newApp->get($key);
                if (! $draft) {
                    continue;
                }
                $entries = $entries->merge($this->draftFileEntries(
                    site: $site,
                    draft: $draft,
                    section: 'documents_ids',
                    sectionLabel: 'Documents & IDs',
                    title: $appLabels->get($key, $key),
                    editable: ! $isReadOnlyTerm,
                    allowDelete: true,
                    expiry: null,
                    disk: $disk,
                ));
            }

            $entries = $entries->merge($this->businessPermitEntriesForTerm($site, (int) $year, $term));
        } elseif ($term['kind'] === 'renewal') {
            $cycle = (int) $term['cycle'];
            /** @var Collection<string, LtoDraftItem> $cycleDrafts */
            $cycleDrafts = $renewals->get($cycle, collect());
            $cert = $cycleDrafts->get(LtoDraftItem::ACCREDITATION_KEY);

            if ($cert) {
                $entries = $entries->merge($this->draftFileEntries(
                    site: $site,
                    draft: $cert,
                    section: 'lto_accreditation',
                    sectionLabel: $section1Label,
                    title: 'LTO Accreditation Certificate',
                    editable: ! $isReadOnlyTerm,
                    allowDelete: false,
                    expiry: $this->localExpiry($cert->fields['validity-date'] ?? null),
                    disk: $disk,
                ));
            }

            foreach (self::RENEWAL_DOC_KEYS as $key) {
                $draft = $cycleDrafts->get($key);
                if (! $draft) {
                    continue;
                }
                $entries = $entries->merge($this->draftFileEntries(
                    site: $site,
                    draft: $draft,
                    section: 'documents_ids',
                    sectionLabel: 'Documents & IDs',
                    title: $renewalLabels->get($key, $key),
                    editable: ! $isReadOnlyTerm,
                    allowDelete: $key !== 'renewal-signed-form',
                    expiry: null,
                    disk: $disk,
                ));
            }

            // Business Permit CTC & Receipt: snapshot for completed renewal, live permit for pending renewal
            if ($term['completed'] && $cert && ! empty($cert->permit_evidence)) {
                $entries = $entries->merge($this->snapshotPermitEntries($site, $cert, $disk));
            } else {
                $entries = $entries->merge($this->businessPermitEntriesForTerm($site, (int) $year, $term));
            }

            // Signed Unsold-Unit Document from Inventory
            $task = $accreditation?->inventoryTasks->firstWhere('renewal_cycle', $cycle);
            if ($task && $task->hasSignedFile()) {
                $date = $this->localDate($task->completed_at ?? $task->updated_at);
                $entries->push([
                    'id' => "inventory-task-{$task->id}",
                    'section' => 'documents_ids',
                    'title' => 'Signed Unsold-Unit Document',
                    'file_name' => $task->signed_name ?: basename((string) $task->signed_path),
                    'mime_type' => 'application/pdf',
                    'date' => $date,
                    'expiry' => null,
                    'path' => $task->signed_path,
                    'available' => true,
                    'preview_url' => route('sales-support.documents.files.inventory', [$site, $task, 'preview' => 1]),
                    'download_url' => route('sales-support.documents.files.inventory', [$site, $task]),
                ]);
            }
        } elseif ($term['kind'] === 'preexisting_accreditation') {
            $entries = $entries->merge($this->businessPermitEntriesForTerm($site, (int) $year, $term));
        }

        // Merge manually archived past-year documents for this year
        $archives = ArchivedDocument::forDepartment($this->department())
            ->forSite($site->id)
            ->where('document_year', (int) $year)
            ->get();

        foreach ($archives as $archive) {
            if (! filled($archive->file_path) || ! $disk->fileExists($archive->file_path)) {
                continue;
            }

            $canEditArchive = ! $isClosed && ! $term['locked_archive'];
            $replaceUrl = $canEditArchive ? route('sales-support.documents.archives.replace', $archive, absolute: false) : null;
            $deleteUrl = $canEditArchive ? route('sales-support.documents.archives.destroy', $archive, absolute: false) : null;

            $entries->push($archive->directoryFile(
                route('sales-support.documents.archives.file', [$archive, 'preview' => 1]),
                route('sales-support.documents.archives.file', [$archive, 'download' => 1]),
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

    /** @return Collection<int, array<string, mixed>> */
    public function photoFiles(Site $site, ?array $state = null): Collection
    {
        $state ??= $this->siteLtoState($site);
        /** @var Collection<string, LtoDraftItem> $newApp */
        $newApp = $state['new_app'];
        $disk = Storage::disk('local');
        $isClosed = $site->isDealerClosed();
        $labels = $this->itemLabels(LtoDraftItem::sections());
        $entries = collect();

        foreach (self::PHOTO_ITEM_KEYS as $key) {
            $draft = $newApp->get($key);
            if (! $draft) {
                continue;
            }

            $itemEntries = $this->draftFileEntries(
                site: $site,
                draft: $draft,
                section: 'photos',
                sectionLabel: 'Photos',
                title: $labels->get($key, $key),
                editable: ! $isClosed,
                allowDelete: true,
                expiry: null,
                disk: $disk,
            );
            if ($key === 'showroom' && $itemEntries->count() > 1) {
                $itemEntries = $itemEntries->values()->map(function (array $entry, int $index): array {
                    $numbered = $entry['title'].' '.($index + 1);
                    $entry['title'] = $numbered;
                    if (isset($entry['properties']['title'])) {
                        $entry['properties']['title'] = $numbered;
                    }

                    return $entry;
                });
            }
            $entries = $entries->merge($itemEntries);
        }

        return $entries
            ->filter(fn (array $file): bool => $file['date'] !== null)
            ->unique('path')
            ->values();
    }

    /** @return array<int, string> */
    public function yearSpans(Collection $sites): array
    {
        if ($sites->isEmpty()) {
            return [];
        }

        EloquentCollection::make($sites->all())->loadMissing('dealerApplication');

        $siteIds = $sites->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $accreditations = LtoAccreditation::with('inventoryTasks')
            ->whereIn('site_id', $siteIds)
            ->get()
            ->keyBy('site_id');

        $referencesBySite = [];
        $allReferences = [];
        foreach ($sites as $site) {
            $appRef = $site->dealerApplication?->reference_code;
            $refs = array_values(array_filter([
                $appRef && strtoupper($appRef) !== LtoDraftItem::REFERENCE ? strtoupper($appRef) : null,
                LtoDraftItem::renewalReference($site->reference_code),
            ]));
            $referencesBySite[$site->id] = $refs;
            array_push($allReferences, ...$refs);
        }

        $draftsByRef = $allReferences === []
            ? collect()
            : LtoDraftItem::query()
                ->whereIn('reference', array_values(array_unique($allReferences)))
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy(fn (LtoDraftItem $draft): string => strtoupper($draft->reference));

        $archivedBySite = ArchivedDocument::forDepartment($this->department())
            ->whereIn('site_id', $siteIds)
            ->select(['site_id', 'document_year'])
            ->distinct()
            ->get()
            ->groupBy('site_id')
            ->map(fn (Collection $rows): Collection => $rows->pluck('document_year')->map(fn ($year): string => (string) $year));

        $siteIdLookup = array_fill_keys($siteIds, true);
        $storedBySite = [];
        DocumentStorageItem::forDepartment($this->department())
            ->where('scope', 'like', 'site:%:year:%')
            ->distinct()
            ->pluck('scope')
            ->each(function (string $scope) use ($siteIdLookup, &$storedBySite): void {
                if (preg_match('/^site:(\d+):year:(\d{4})$/', $scope, $matches)) {
                    $siteId = (int) $matches[1];
                    if (isset($siteIdLookup[$siteId])) {
                        $storedBySite[$siteId][] = $matches[2];
                    }
                }
            });

        $currentYear = now($this->timezone())->year;

        return $sites->mapWithKeys(function (Site $site) use (
            $accreditations,
            $referencesBySite,
            $draftsByRef,
            $archivedBySite,
            $storedBySite,
            $currentYear,
        ): array {
            $siteDrafts = collect();
            foreach ($referencesBySite[$site->id] ?? [] as $ref) {
                $siteDrafts = $siteDrafts->concat($draftsByRef->get($ref, collect()));
            }
            [$newApp, $renewals] = $this->partitionDrafts($siteDrafts);

            $terms = $this->buildTerms(
                $site,
                [
                    'accreditation' => $accreditations->get($site->id),
                    'new_app' => $newApp,
                    'renewals' => $renewals,
                ],
                $archivedBySite->get($site->id, collect()),
                collect($storedBySite[$site->id] ?? []),
            );

            $years = $terms->keys()->map(fn (string $year): int => (int) $year);
            $first = $years->min() ?? $currentYear;
            $last = $years->max() ?? $first;

            return [$site->id => $first === $last ? (string) $first : $first.'–'.$last];
        })->all();
    }

    public function localDate(CarbonInterface|string|null $date): ?CarbonImmutable
    {
        if ($date === null || $date === '') {
            return null;
        }

        try {
            $carbon = $date instanceof CarbonInterface
                ? CarbonImmutable::instance($date)
                : CarbonImmutable::parse($date);
        } catch (\Throwable) {
            return null;
        }

        return $carbon->setTimezone($this->timezone());
    }

    /**
     * @param  Collection<int, LtoDraftItem>  $drafts
     * @return array{0: Collection<string, LtoDraftItem>, 1: Collection<int, Collection<string, LtoDraftItem>>}
     */
    private function partitionDrafts(Collection $drafts): array
    {
        $newApp = collect();
        $renewals = collect();

        foreach ($drafts as $draft) {
            if (str_starts_with(strtoupper($draft->reference), LtoDraftItem::RENEWAL_PREFIX)) {
                $cycle = max(1, (int) $draft->renewal_cycle);
                $bucket = $renewals->get($cycle, collect());
                $existing = $bucket->get($draft->item_key);
                if (! $existing || (! $existing->hasRequiredEvidence() && $draft->hasRequiredEvidence())) {
                    $bucket->put($draft->item_key, $draft);
                    $renewals->put($cycle, $bucket);
                }
            } else {
                $existing = $newApp->get($draft->item_key);
                if (! $existing || (! $existing->hasRequiredEvidence() && $draft->hasRequiredEvidence())) {
                    $newApp->put($draft->item_key, $draft);
                }
            }
        }

        return [$newApp, $renewals->sortKeys()];
    }

    private function parseYear(mixed $value): ?int
    {
        if (! is_string($value) && ! $value instanceof CarbonInterface) {
            return null;
        }

        if ($value === '') {
            return null;
        }

        try {
            return ($value instanceof CarbonInterface
                ? CarbonImmutable::instance($value)->setTimezone($this->timezone())
                : CarbonImmutable::parse($value, $this->timezone()))->year;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return Collection<int, array<string, mixed>> */
    private function draftFileEntries(
        Site $site,
        LtoDraftItem $draft,
        string $section,
        string $sectionLabel,
        string $title,
        bool $editable,
        bool $allowDelete,
        ?CarbonImmutable $expiry,
        Filesystem $disk,
    ): Collection {
        $entries = collect();

        foreach ($draft->files ?? [] as $index => $file) {
            $path = $file['path'] ?? null;
            if (! is_string($path) || $path === '' || ! $disk->fileExists($path)) {
                continue;
            }

            $fileName = (string) ($file['name'] ?? basename($path));
            $date = $this->localDate($file['uploaded_at'] ?? null)
                ?? $this->localDate($draft->updated_at ?? $draft->created_at)
                ?? CarbonImmutable::createFromTimestamp($disk->lastModified($path), $this->timezone());

            $entry = [
                'id' => "lto-draft-{$draft->id}-{$index}",
                'section' => $section,
                'title' => $title,
                'file_name' => $fileName,
                'mime_type' => $disk->mimeType($path) ?: 'application/octet-stream',
                'date' => $date,
                'expiry' => $expiry,
                'path' => $path,
                'available' => true,
                'preview_url' => route('sales-support.documents.files.draft', [$site, $draft, $index, 'preview' => 1]),
                'download_url' => route('sales-support.documents.files.draft', [$site, $draft, $index]),
            ];

            if ($editable) {
                $url = route('sales-support.documents.evidence.replace', [$site, $draft, $index], absolute: false);
                $entry['properties'] = array_filter([
                    'title' => $title,
                    'type' => $sectionLabel,
                    'filename' => $fileName,
                    'created' => $date->format('M j, Y, g:i A'),
                    'evidenceUrl' => $allowDelete ? $url : null,
                    'replaceUrl' => $allowDelete ? null : $url,
                    'revision' => hash('sha256', $path),
                    'workflowLabel' => 'Sales Support',
                ], static fn ($value) => $value !== null);
            }

            $entries->push($entry);
        }

        return $entries;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function businessPermitEntriesForTerm(Site $site, int $year, array $term): Collection
    {
        $permit = $this->resolveBusinessPermitForTerm($site, $year, $term);
        if (! $permit) {
            return collect();
        }

        if ($permit->permit_file_sha256 === PermitsCompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256) {
            return collect();
        }

        $entries = collect();
        $disk = Storage::disk('local');

        foreach (['ctc' => 'Business Permit CTC', 'receipt' => 'Business Permit Receipt'] as $type => $title) {
            $has = $type === 'ctc' ? $permit->hasCtc() : $permit->hasReceipt();
            if (! $has) {
                continue;
            }
            $path = (string) $permit->getAttribute($type.'_file_path');
            if ($path === '' || ! PermitComplianceStorage::hasFile($path)) {
                continue;
            }

            $recordedAt = $permit->getAttribute($type.'_recorded_at') ?? $permit->updated_at ?? $permit->created_at;
            $entries->push([
                'id' => "bp-{$permit->id}-{$type}",
                'section' => 'documents_ids',
                'title' => $title,
                'file_name' => $permit->getAttribute($type.'_original_file_name') ?: basename($path),
                'mime_type' => $disk->mimeType($path) ?: 'application/pdf',
                'date' => $this->localDate($recordedAt),
                'expiry' => null,
                'path' => $path,
                'available' => true,
                'preview_url' => route('sales-support.documents.files.permit', [$site, $type, 'permit' => $permit->id, 'preview' => 1]),
                'download_url' => route('sales-support.documents.files.permit', [$site, $type, 'permit' => $permit->id]),
            ]);
        }

        return $entries;
    }

    private function resolveBusinessPermitForTerm(Site $site, int $year, array $term): ?BusinessPermitApplication
    {
        $site->loadMissing('businessPermitApplications');

        $matchingYear = $site->businessPermitApplications
            ->filter(fn (BusinessPermitApplication $bp): bool => (int) $bp->permit_year === $year && ($bp->hasCtc() || $bp->hasReceipt()))
            ->sortByDesc('id')
            ->first();

        if ($matchingYear) {
            return $matchingYear;
        }

        if ($term['locked_archive']) {
            return null;
        }

        return $this->businessPermits->permitForSite($site);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function snapshotPermitEntries(
        Site $site,
        LtoDraftItem $certDraft,
        Filesystem $disk,
    ): Collection {
        $entries = collect();

        foreach (['ctc' => 'Business Permit CTC', 'receipt' => 'Business Permit Receipt'] as $type => $title) {
            $file = $certDraft->permit_evidence[$type] ?? null;
            $path = $file['path'] ?? null;
            if (! is_string($path) || $path === '' || ! PermitComplianceStorage::hasFile($path)) {
                continue;
            }

            $entries->push([
                'id' => "bp-snapshot-{$certDraft->id}-{$type}",
                'section' => 'documents_ids',
                'title' => $title,
                'file_name' => (string) ($file['name'] ?? basename($path)),
                'mime_type' => $disk->mimeType($path) ?: 'application/pdf',
                'date' => $this->localDate($certDraft->updated_at ?? $certDraft->created_at),
                'expiry' => null,
                'path' => $path,
                'available' => true,
                'preview_url' => route('sales-support.documents.files.permit-snapshot', [$site, $certDraft, $type, 'preview' => 1]),
                'download_url' => route('sales-support.documents.files.permit-snapshot', [$site, $certDraft, $type]),
            ]);
        }

        return $entries;
    }

    private function resolveNewApplicationYear(Site $site, Collection $newApp): int
    {
        $cert = $newApp->get(LtoDraftItem::ACCREDITATION_KEY);
        if ($cert && $cert->hasRequiredEvidence()) {
            $certDate = $this->draftPrimaryDate($cert);
            if ($certDate) {
                return $certDate->year;
            }
        }

        $nonPhoto = $newApp->except(self::PHOTO_ITEM_KEYS)
            ->filter(fn (LtoDraftItem $draft): bool => $draft->hasRequiredEvidence());

        $latest = $this->latestDraftDate($nonPhoto);
        if ($latest) {
            return $latest->year;
        }

        $fallback = $site->dealerApplication?->created_at ?? $site->created_at ?? now();

        return $this->localDate($fallback)?->year ?? now($this->timezone())->year;
    }

    private function draftPrimaryDate(LtoDraftItem $draft): ?CarbonImmutable
    {
        $first = $draft->files[0] ?? null;
        if (is_array($first) && filled($first['uploaded_at'] ?? null)) {
            return $this->localDate($first['uploaded_at']);
        }

        return $this->localDate($draft->updated_at ?? $draft->created_at);
    }

    private function latestDraftDate(Collection $drafts): ?CarbonImmutable
    {
        $latest = null;
        foreach ($drafts as $draft) {
            $date = $this->draftPrimaryDate($draft);
            if ($date && (! $latest || $date->gt($latest))) {
                $latest = $date;
            }
        }

        return $latest;
    }

    private function itemLabels(array $sections): Collection
    {
        return collect($sections)
            ->flatMap(fn (array $section) => collect($section['items'])->values())
            ->pluck('label', 'key')
            ->put(LtoDraftItem::ACCREDITATION_KEY, 'LTO Accreditation Certificate');
    }

    private function localExpiry(CarbonInterface|string|null $date): ?CarbonImmutable
    {
        if ($date === null || $date === '') {
            return null;
        }

        try {
            $string = $date instanceof CarbonInterface ? $date->toDateString() : (string) $date;

            return CarbonImmutable::parse($string, $this->timezone())->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function timezone(): string
    {
        return config('compliance.sla.timezone', 'Asia/Manila');
    }
}
