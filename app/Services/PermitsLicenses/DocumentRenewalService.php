<?php

namespace App\Services\PermitsLicenses;

use App\Models\ArchivedDocument;
use App\Models\BusinessPermitApplication;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Models\SitePermit;
use App\Models\User;
use App\Support\TableSort;
use App\Support\WorkflowPagination;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Backend read-model and helper service for the user-friendly Document Renewal page.
 *
 * Resolves live SitePermit and BusinessPermitApplication records, computes plain-language
 * Expired / Expiring Soon / Valid status banners, and evaluates real prerequisites.
 */
class DocumentRenewalService
{
    public const TYPE_BUSINESS_PERMIT = 'business_permit';

    public function __construct(
        private readonly GreenPrerequisiteEvaluator $evaluator,
    ) {}

    public function isValidDocumentType(string $documentType): bool
    {
        return $documentType === self::TYPE_BUSINESS_PERMIT
            || ($documentType !== SitePermit::TYPE_BIR_REGISTRATION_OCN && array_key_exists($documentType, SitePermit::TYPES));
    }

    public function documentLabel(string $documentType): string
    {
        if ($documentType === SitePermit::TYPE_BFP_FSIC) {
            return 'BFP Certificate';
        }
        if ($documentType === self::TYPE_BUSINESS_PERMIT) {
            return "Mayor's / Business Permit";
        }

        return SitePermit::TYPES[$documentType] ?? $documentType;
    }

    public function shortTitle(string $documentType): string
    {
        return match ($documentType) {
            self::TYPE_BUSINESS_PERMIT => 'Business Permit',
            SitePermit::TYPE_BFP_FSIC => 'BFP Certificate',
            SitePermit::TYPE_SANITARY_PERMIT => 'Sanitary Permit',
            SitePermit::TYPE_DTI_PERMIT => 'DTI Permit',
            SitePermit::TYPE_PCO_DENR_ACCREDITATION => 'PCO DENR Accreditation',
            SitePermit::TYPE_CGLI_INSURANCE => 'CGLI Insurance Policy',
            SitePermit::TYPE_PERFORMANCE_BOND => 'DTI 5-Star Performance Bond',
            default => $this->documentLabel($documentType),
        };
    }

    public function requiresExpiryDate(string $documentType): bool
    {
        return $documentType === self::TYPE_BUSINESS_PERMIT
            || in_array($documentType, SitePermit::EXPIRING_TYPES_REQUIRING_DATE, true);
    }

    public function reminderMonths(string $documentType): int
    {
        return $documentType === SitePermit::TYPE_PCO_DENR_ACCREDITATION ? 6 : 2;
    }

    public function localFileExistsChecker(): callable
    {
        $disk = Storage::disk('local');
        $cache = [];

        return function (string $path) use ($disk, &$cache): bool {
            return $cache[$path] ??= $disk->fileExists($path);
        };
    }

    public function availableSitesForQueue(?callable $fileExists = null): Collection
    {
        $fileExists ??= $this->localFileExistsChecker();

        return Site::query()
            ->availableToPermits()
            ->select(['id', 'operating_name', 'origin_type'])
            ->with([
                'dealerApplication:id,site_id,noa_status,noa_file_id',
                'dealerApplication.noaFile:id,site_id,file_path',
            ])
            ->orderBy('operating_name')
            ->get()
            ->filter(fn (Site $site) => $site->isAvailableToPermits($fileExists));
    }

    /**
     * Build the live renewal queue across all sites for the Renewals index screen.
     *
     * @param  array{search: string, permit_type: string, window: string, dealer: string, document_request: string}  $filters
     */
    public function paginateQueue(
        Request $request,
        array $filters,
        array $sort = ['column' => '', 'direction' => 'asc'],
        ?Collection $availableSiteIds = null,
        ?callable $fileExists = null
    ): LengthAwarePaginator {
        $today = $this->resolveToday(null);
        $dealer = $filters['dealer'];
        $requestType = $filters['document_request'];
        $permitType = $filters['permit_type'];
        $includeBusinessPermits = $permitType === '' || $permitType === self::TYPE_BUSINESS_PERMIT;
        $allSitePermitTypes = [...SitePermit::EXPIRING_TYPES_REQUIRING_DATE, SitePermit::TYPE_BUILDING_INSPECTION];
        $sitePermitTypes = $permitType === ''
            ? $allSitePermitTypes
            : array_intersect($allSitePermitTypes, [$permitType]);
        $todayDate = $today->toDateString();
        $expiryThresholds = [];
        foreach ([self::TYPE_BUSINESS_PERMIT, ...$sitePermitTypes] as $type) {
            $expiryThresholds[$type] = $today->addMonthsNoOverflow($this->reminderMonths($type))->toDateString();
        }

        if ($availableSiteIds !== null && (
            $availableSiteIds->isEmpty()
            || ($dealer !== '' && ! $availableSiteIds->contains(fn ($id) => (string) $id === $dealer))
        )) {
            return WorkflowPagination::fromRows($request, collect(), $filters + TableSort::query($sort));
        }

        $fileExists ??= $this->localFileExistsChecker();

        $siteQuery = Site::query()
            ->when(
                $availableSiteIds !== null,
                fn ($query) => $query->when(
                    $dealer !== '',
                    fn ($q) => $q->whereKey($dealer),
                    fn ($q) => $q->whereIntegerInRaw('id', $availableSiteIds->all())
                ),
                fn ($query) => $query->availableToPermits()
                    ->with(['dealerApplication:id,site_id,noa_status,noa_file_id', 'dealerApplication.noaFile:id,site_id,file_path'])
                    ->when($dealer !== '', fn ($q) => $q->whereKey($dealer))
            )
            ->when($requestType === '', fn ($query) => $query->select(['id', 'operating_name', 'company_id', 'region', 'city', 'origin_type']))
            ->with(['company:id,legal_name'])
            ->when($includeBusinessPermits && $requestType === '', fn ($query) => $query->with([
                'businessPermitApplications' => fn ($applications) => $applications
                    ->where('status', BusinessPermitApplication::STATUS_ISSUED)
                    ->select(['id', 'site_id', 'status', 'permit_year', 'issued_permit_number', 'application_reference',
                        'confirmed_expiry_date', 'permit_original_file_name']),
            ]));

        $siteQuery->where(function ($queue) use ($includeBusinessPermits, $sitePermitTypes) {
            if ($includeBusinessPermits) {
                $queue->whereHas('businessPermitApplications', fn ($applications) => $applications
                    ->where('status', BusinessPermitApplication::STATUS_ISSUED));
            }

            if ($sitePermitTypes !== []) {
                $queue->orWhereHas('currentPermits', function ($permits) use ($sitePermitTypes) {
                    $permits->whereIn('permit_type', $sitePermitTypes)
                        ->where(function ($q) {
                            $q->where('permit_type', '!=', SitePermit::TYPE_BUILDING_INSPECTION)
                                ->orWhereNotNull('expiry_date');
                        });
                });
            }

            if (! $includeBusinessPermits && $sitePermitTypes === []) {
                $queue->whereRaw('1 = 0');
            }
        });

        if ($requestType !== '') {
            $siteQuery->with([
                ...PermitDocumentRequests::RELATIONS,
                'currentPermits',
                'prerequisiteDecisions',
                'businessPermitApplications',
            ]);
        } elseif ($sitePermitTypes !== []) {
            $siteQuery->with([
                'currentPermits' => fn ($permits) => $permits->whereIn('permit_type', $sitePermitTypes)
                    ->select(['id', 'site_id', 'permit_type', 'permit_number', 'expiry_date', 'original_file_name']),
            ]);
        }

        $rows = collect();

        $sites = $siteQuery->orderBy('operating_name')->get();
        if ($availableSiteIds === null) {
            $sites = $sites->filter(fn (Site $site) => $site->isAvailableToPermits($fileExists));
        }
        if ($requestType !== '') {
            $dndSites = $sites->filter->isDndProposal();
            if ($dndSites->isNotEmpty()) {
                $dndSites->loadMissing(array_values(GreenPrerequisiteEvaluator::DND_FILE_RELATIONS));
            }
        }

        foreach ($sites as $site) {
            if ($requestType !== '' && ! PermitDocumentRequests::matchesFilter(
                PermitDocumentRequests::forSite($site, $this->evaluator->evaluateLoaded($site, $today, $fileExists), availableToPermits: true, fileExists: $fileExists),
                $requestType,
            )) {
                continue;
            }

            $latestIssuedBp = $includeBusinessPermits ? $this->latestIssuedBusinessPermit($site) : null;
            if ($latestIssuedBp !== null) {
                $rows->push($this->buildQueueRow(
                    $site,
                    self::TYPE_BUSINESS_PERMIT,
                    $latestIssuedBp->issued_permit_number ?: $latestIssuedBp->application_reference,
                    $latestIssuedBp->confirmed_expiry_date?->toDateString(),
                    $latestIssuedBp->permit_original_file_name,
                    $todayDate,
                    $expiryThresholds[self::TYPE_BUSINESS_PERMIT]
                ));
            }

            foreach ($sitePermitTypes === [] ? [] : $site->currentPermits as $permit) {
                if (! in_array($permit->permit_type, $sitePermitTypes, true)) {
                    continue;
                }
                if ($permit->permit_type === SitePermit::TYPE_BUILDING_INSPECTION && $permit->expiry_date === null) {
                    continue;
                }

                $rows->push($this->buildQueueRow(
                    $site,
                    $permit->permit_type,
                    $permit->permit_number,
                    $permit->expiry_date?->toDateString(),
                    $permit->original_file_name,
                    $todayDate,
                    $expiryThresholds[$permit->permit_type]
                ));
            }
        }

        $search = mb_strtolower($filters['search']);
        $window = $filters['window'];

        $rows = $rows
            ->when($search !== '', function (Collection $items) use ($search): Collection {
                return $items->filter(function (array $row) use ($search): bool {
                    $haystack = mb_strtolower(implode(' ', [
                        $row['site_name'],
                        $row['company_name'],
                        $row['document_label'],
                        (string) $row['permit_number'],
                        (string) $row['region'],
                    ]));

                    return str_contains($haystack, $search);
                });
            })
            ->when($window !== '', fn (Collection $items) => $items->where('state', $window))
            ->sortBy([
                ['sort_priority', 'asc'],
                ['expiry_sort', 'asc'],
                ['site_name', 'asc'],
            ])
            ->values();

        $rows = TableSort::apply($rows, $sort, [
            'dealer' => fn ($row) => $row['site_name'],
            'document' => fn ($row) => $row['document_label'],
            'status' => fn ($row) => $row['sort_priority'],
            'timing' => fn ($row) => $row['expiry_date'],
            'expiry' => fn ($row) => $row['expiry_date'],
        ], fn ($row) => $row['site_name'].' '.$row['document_type'].' '.$row['site_id']);

        return WorkflowPagination::fromRows($request, $rows, $filters + TableSort::query($sort))
            ->through(fn (array $row) => $this->formatQueueRow($row, $today));
    }

    /**
     * Build the complete view model for the single Document Renewal page.
     *
     * @return array<string, mixed>
     */
    public function buildRenewalViewModel(
        Site $site,
        string $documentType,
        User $user,
        ?CarbonInterface $asOf = null
    ): array {
        $today = $this->resolveToday($asOf);

        $site->loadMissing([
            'company:id,legal_name',
            'branch:id,name',
            'currentPermits.uploader:id,name',
            'currentPermits.addressReviewer:id,name',
            'prerequisiteDecisions.decider:id,name',
            'businessPermitApplications.issuer:id,name',
        ]);

        $evaluation = $this->evaluator->evaluate($site, $today);
        $isBusinessPermit = $documentType === self::TYPE_BUSINESS_PERMIT;
        $label = $this->documentLabel($documentType);
        $shortTitle = $this->shortTitle($documentType);

        if ($isBusinessPermit) {
            $currentRecord = $this->latestIssuedBusinessPermit($site);
            $permitNumber = $currentRecord?->issued_permit_number ?: $currentRecord?->application_reference;
            $expiryDate = $currentRecord?->confirmed_expiry_date;
            $issuedDate = $currentRecord?->issued_date;
            $uploadedAt = $currentRecord?->issued_recorded_at ?? $currentRecord?->updated_at;
            $fileName = $currentRecord?->permit_original_file_name;
            $filePath = $currentRecord?->permit_file_path;
            $fileSize = $filePath ? $this->safeStorageFileSize($filePath) : null;
            $mimeType = $fileName ? $this->guessMimeFromFilename($fileName) : null;
            $printedAddress = $currentRecord?->printed_address ?: $site->lease_reference_address;
            $versionLabel = $currentRecord ? "Permit Year {$currentRecord->permit_year}" : null;
        } else {
            /** @var SitePermit|null $currentRecord */
            $currentRecord = $site->currentPermits->firstWhere('permit_type', $documentType);
            $permitNumber = $currentRecord?->permit_number;
            $expiryDate = $currentRecord?->expiry_date;
            $issuedDate = $currentRecord?->issued_date;
            $uploadedAt = $currentRecord?->created_at;
            $fileName = $currentRecord?->original_file_name;
            $filePath = $currentRecord?->file_path;
            $fileSize = $currentRecord?->file_size ?: ($filePath ? $this->safeStorageFileSize($filePath) : null);
            $mimeType = $currentRecord?->mime_type ?: ($fileName ? $this->guessMimeFromFilename($fileName) : null);
            $printedAddress = $currentRecord?->printed_address ?: $site->lease_reference_address;
            $versionLabel = $currentRecord ? "Version {$currentRecord->version_number}" : null;
        }

        $prerequisites = $this->buildPrerequisites($site, $documentType, $evaluation, $user, $today);
        $archivedHistory = ArchivedDocument::forDepartment(DocumentStorageItem::DEPARTMENT_PERMITS)
            ->forSite($site->id)
            ->where('document_type', $documentType)
            ->orderByDesc('document_year')
            ->get()
            ->map(function (ArchivedDocument $archive): array {
                $available = filled($archive->file_path) && PermitComplianceStorage::hasFile($archive->file_path);

                return [
                    'archived' => true,
                    'document_year' => $archive->document_year,
                    'reference_number' => $archive->reference_number,
                    'validity_date' => $archive->validity_date,
                    'name' => $archive->original_file_name ?: 'Archived file',
                    'path' => $archive->file_path,
                    'expiry' => $archive->validity_date,
                    'available' => $available,
                    'preview' => $available ? route('permits-licenses.documents.archives.file', [$archive, 'preview' => 1]) : null,
                    'download' => route('permits-licenses.documents.archives.file', [$archive, 'download' => 1]),
                ];
            });
        $versionHistory = $isBusinessPermit
            ? $site->businessPermitApplications->where('status', BusinessPermitApplication::STATUS_ISSUED)
                ->reject(fn ($version) => $version->id === $currentRecord?->id || blank($version->permit_file_path) || $version->permit_file_path === $filePath)
                ->sortByDesc('permit_year')->unique('permit_file_path')->map(fn ($version) => [
                    'archived' => false,
                    'reference_number' => $version->issued_permit_number ?: $version->application_reference,
                    'name' => $version->permit_original_file_name ?: 'Unnamed file', 'path' => $version->permit_file_path,
                    'expiry' => $version->confirmed_expiry_date,
                    'available' => PermitComplianceStorage::hasFile($version->permit_file_path),
                    'preview' => route('permits-licenses.sites.business-permits.download', [$site, $version, 'permit', 'preview' => 1]),
                    'download' => route('permits-licenses.sites.business-permits.download', [$site, $version, 'permit']),
                ])
            : $site->permits()->where('permit_type', $documentType)->where('is_current', false)
                ->orderByDesc('version_number')->get()->filter(fn ($version) => filled($version->file_path) && $version->file_path !== $filePath)
                ->unique('file_path')->map(fn ($version) => [
                    'archived' => false,
                    'reference_number' => $version->permit_number,
                    'name' => $version->original_file_name ?: 'Unnamed file', 'path' => $version->file_path,
                    'expiry' => $version->expiry_date,
                    'available' => PermitComplianceStorage::hasFile($version->file_path),
                    'preview' => route('permits-licenses.sites.permits.download', [$site, $version, 'preview' => 1]),
                    'download' => route('permits-licenses.sites.permits.download', [$site, $version]),
                ]);
        $history = $archivedHistory->concat($versionHistory)->values();
        $readyPrereqCount = collect($prerequisites)->where('status', 'ready')->count();
        $totalPrereqCount = count($prerequisites);
        $blockingPrerequisites = collect($prerequisites)
            ->whereIn('status', ['needed', 'required'])
            ->filter(fn (array $item): bool => $item['blocks_renewal'] === true)
            ->values();

        $canRenew = true;
        $renewBlockedReason = null;
        $renewBlockerActionUrl = null;
        $renewBlockerActionLabel = null;

        if ($isBusinessPermit && ! $evaluation['ready_for_business_permit']) {
            $canRenew = false;
            $firstBlockerItem = $blockingPrerequisites->first();
            $firstBlocker = $firstBlockerItem['label']
                ?? ($evaluation['blocking_reasons'][0]['label'] ?? 'required prerequisites');
            $renewBlockedReason = "Renew or upload {$firstBlocker} first before renewing the Business Permit.";
            $renewBlockerActionUrl = $firstBlockerItem['action_url'] ?? null;
            $renewBlockerActionLabel = $firstBlockerItem['action_label'] ?? null;
        } elseif ($documentType === SitePermit::TYPE_PERFORMANCE_BOND && ! $evaluation['dti_renewal']['performance_bond']['required']) {
            $canRenew = false;
            $renewBlockedReason = GreenPrerequisiteEvaluator::BOND_ELIGIBILITY_MESSAGE;
        } elseif (! $isBusinessPermit && in_array($documentType, SitePermit::DND_HANDOFF_TYPES, true) && ! $site->canUserManageBaselineDocs($user)) {
            $canRenew = false;
            $renewBlockedReason = 'This baseline document is managed by DND for this proposal site.';
        }

        $status = $this->buildStatusBanner(
            $documentType,
            $currentRecord !== null,
            $this->normalizeCalendarDate($expiryDate, $today),
            $today,
            $blockingPrerequisites,
            $totalPrereqCount > 0 && $readyPrereqCount === $totalPrereqCount
        );

        return [
            'site' => $site,
            'document_type' => $documentType,
            'document_label' => $label,
            'short_title' => $shortTitle,
            'history' => $history,
            'is_business_permit' => $isBusinessPermit,
            'current_permit_id' => $isBusinessPermit ? null : ($currentRecord?->id ?? 0),
            'requires_expiry_date' => $this->requiresExpiryDate($documentType),
            'is_pco' => $documentType === SitePermit::TYPE_PCO_DENR_ACCREDITATION,
            'is_dti' => $documentType === SitePermit::TYPE_DTI_PERMIT,
            'dti_star_rating' => $documentType === SitePermit::TYPE_DTI_PERMIT ? $currentRecord?->dti_star_rating : null,
            'branch_label' => $site->branch?->name ?: $site->operating_name,
            'status' => $status,
            'current_file' => [
                'exists' => filled($filePath) && filled($fileName),
                'name' => $fileName,
                'uploaded_label' => $uploadedAt ? $uploadedAt->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->format('F j, Y') : null,
                'size_label' => $this->formatBytes($fileSize),
                'extension_badge' => strtoupper(pathinfo((string) $fileName, PATHINFO_EXTENSION) ?: 'PDF'),
                'is_pdf' => str_ends_with(strtolower((string) $fileName), '.pdf') || $mimeType === 'application/pdf',
                'is_image' => str_starts_with((string) $mimeType, 'image/'),
                'inline_url' => route('permits-licenses.renewals.document.file', [
                    'site' => $site,
                    'documentType' => $documentType,
                    'disposition' => 'inline',
                ]),
                'download_url' => route('permits-licenses.renewals.document.file', [
                    'site' => $site,
                    'documentType' => $documentType,
                    'disposition' => 'attachment',
                ]),
            ],
            'info' => [
                'document_type' => $label,
                'permit_number' => $permitNumber ?: 'Not recorded yet',
                'branch' => $site->operating_name,
                'expiry_date_label' => $expiryDate ? $expiryDate->format('F j, Y') : 'No expiry date',
                'expiry_date_iso' => $expiryDate?->toDateString(),
                'issued_date_iso' => $issuedDate?->toDateString(),
                'printed_address' => $printedAddress,
                'version_label' => $versionLabel,
            ],
            'raw_permit_number' => $permitNumber,
            'prerequisites' => $prerequisites,
            'prerequisites_summary' => [
                'total' => $totalPrereqCount,
                'ready' => $readyPrereqCount,
                'all_ready' => $totalPrereqCount > 0 && $readyPrereqCount === $totalPrereqCount,
            ],
            'can_renew' => $canRenew,
            'renew_blocked_reason' => $renewBlockedReason,
            'renew_blocker_action_url' => $renewBlockerActionUrl,
            'renew_blocker_action_label' => $renewBlockerActionLabel,
            'default_new_expiry' => $this->suggestedNextExpiryDate($documentType, $today),
            'evaluation' => $evaluation,
        ];
    }

    /**
     * Resolve the current private file path and metadata for secure streaming or downloading.
     *
     * @return array{file_path: string, original_file_name: string, mime_type: string|null}|null
     */
    public function resolveCurrentFile(Site $site, string $documentType): ?array
    {
        if ($documentType === self::TYPE_BUSINESS_PERMIT) {
            $bp = $this->latestIssuedBusinessPermit($site);
            if ($bp === null || blank($bp->permit_file_path) || blank($bp->permit_original_file_name)) {
                return null;
            }

            return [
                'file_path' => (string) $bp->permit_file_path,
                'original_file_name' => (string) $bp->permit_original_file_name,
                'mime_type' => $this->guessMimeFromFilename((string) $bp->permit_original_file_name),
            ];
        }

        $permit = $site->currentPermits()->where('permit_type', $documentType)->first();
        if ($permit === null || blank($permit->file_path) || blank($permit->original_file_name)) {
            return null;
        }

        return [
            'file_path' => (string) $permit->file_path,
            'original_file_name' => (string) $permit->original_file_name,
            'mime_type' => $permit->mime_type ?: $this->guessMimeFromFilename((string) $permit->original_file_name),
        ];
    }

    public function latestIssuedBusinessPermit(Site $site): ?BusinessPermitApplication
    {
        if ($site->relationLoaded('businessPermitApplications')) {
            return $site->businessPermitApplications
                ->where('status', BusinessPermitApplication::STATUS_ISSUED)
                ->sortByDesc(fn (BusinessPermitApplication $app): string => sprintf(
                    '%04d-%010d',
                    $app->permit_year,
                    $app->id
                ))
                ->first();
        }

        return $site->businessPermitApplications()
            ->where('status', BusinessPermitApplication::STATUS_ISSUED)
            ->orderByDesc('permit_year')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $evaluation
     * @return array<int, array<string, mixed>>
     */
    private function buildPrerequisites(
        Site $site,
        string $documentType,
        array $evaluation,
        User $user,
        CarbonImmutable $today
    ): array {
        if ($documentType === self::TYPE_BUSINESS_PERMIT) {
            $items = [];

            foreach ($evaluation['items'] as $key => $item) {
                if ($item['status'] === 'not_applicable') {
                    continue;
                }

                $items[] = $this->formatGreenPrerequisiteRow($site, $key, $item, $user);
            }

            // Show needed items first after ready ones or keep natural order with clear status badges
            return $items;
        }

        if ($documentType === SitePermit::TYPE_DTI_PERMIT) {
            $dti = $evaluation['dti_renewal'];
            $items = [];

            if (! $dti['cgli']['optional']) {
                $items[] = $this->formatSimplePermitPrerequisite(
                    $site,
                    SitePermit::TYPE_CGLI_INSURANCE,
                    $dti['cgli']['permit'],
                    $today,
                    false
                );
            }

            if (($dti['performance_bond']['required'] ?? false) === true) {
                $items[] = $this->formatSimplePermitPrerequisite(
                    $site,
                    SitePermit::TYPE_PERFORMANCE_BOND,
                    $dti['performance_bond']['permit'] ?? null,
                    $today,
                    false
                );
            }

            return $items;
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function formatGreenPrerequisiteRow(Site $site, string $key, array $item, User $user): array
    {
        /** @var SitePermit|null $permit */
        $permit = $item['permit'];
        $canManage = ! in_array($key, SitePermit::DND_HANDOFF_TYPES, true) || $site->canUserManageBaselineDocs($user);

        if ($item['passes_gate']) {
            $note = $permit?->expiry_date
                ? 'Valid until '.$permit->expiry_date->format('F j, Y')
                : 'On file and ready';

            return [
                'key' => $key,
                'label' => $item['label'],
                'note' => $note,
                'status' => 'ready',
                'badge' => 'Ready',
                'blocks_renewal' => false,
                'action_url' => null,
                'action_label' => null,
            ];
        }

        $note = match ($item['status']) {
            'expired' => 'Expired — needs renewal first',
            'missing' => 'Not uploaded yet — upload required',
            'address_pending' => 'Address needs confirmation on site page',
            'undecided' => 'Mark as required or not applicable first',
            'incomplete' => 'Missing required certificate details',
            default => $item['blocking_reason'] ?: 'Needs attention first',
        };

        $actionUrl = null;
        $actionLabel = null;
        if (in_array($item['status'], ['expired', 'missing', 'incomplete'], true) && $canManage) {
            $actionUrl = route('permits-licenses.renewals.document.show', [
                'site' => $site,
                'documentType' => $key,
            ]);
            $actionLabel = 'Open '.$this->shortTitle($key);
        } elseif (in_array($item['status'], ['address_pending', 'undecided'], true)) {
            $actionUrl = route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'prerequisites']);
            $actionLabel = 'Review on Site Page';
        }

        return [
            'key' => $key,
            'label' => $item['label'],
            'note' => $note,
            'status' => $item['status'] === 'expired' ? 'needed' : 'required',
            'badge' => $item['status'] === 'expired' ? 'Needed' : 'Required',
            'blocks_renewal' => true,
            'action_url' => $actionUrl,
            'action_label' => $actionLabel,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSimplePermitPrerequisite(
        Site $site,
        string $key,
        ?SitePermit $permit,
        CarbonImmutable $today,
        bool $blocksRenewal,
        bool $canOpen = true
    ): array {
        $label = $this->documentLabel($key);

        if ($permit !== null && ! $permit->isExpired($today)) {
            $note = $permit->expiry_date
                ? 'Valid until '.$permit->expiry_date->format('F j, Y')
                : 'On file and ready';

            return [
                'key' => $key,
                'label' => $label,
                'note' => $note,
                'status' => 'ready',
                'badge' => 'Ready',
                'blocks_renewal' => false,
                'action_url' => null,
                'action_label' => null,
            ];
        }

        $isExpired = $permit !== null && $permit->isExpired($today);

        return [
            'key' => $key,
            'label' => $label,
            'note' => $isExpired
                ? 'Expired — needs renewal first'
                : 'Prepare or upload current copy',
            'status' => $isExpired ? 'needed' : 'required',
            'badge' => $isExpired ? 'Needed' : 'Required',
            'blocks_renewal' => $blocksRenewal,
            'action_url' => $canOpen
                ? route('permits-licenses.renewals.document.show', ['site' => $site, 'documentType' => $key])
                : null,
            'action_label' => $canOpen ? 'Open '.$this->shortTitle($key) : null,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $blockingPrerequisites
     * @return array{state: string, badge: string, tone: string, message: string}
     */
    private function buildStatusBanner(
        string $documentType,
        bool $hasRecord,
        ?CarbonImmutable $expiryDate,
        CarbonImmutable $today,
        Collection $blockingPrerequisites,
        bool $allPrerequisitesReady
    ): array {
        if (! $hasRecord) {
            return [
                'state' => 'missing',
                'badge' => 'Missing',
                'tone' => 'danger',
                'message' => 'No document file is on record yet. Fill in the Renew Document panel to upload it.',
            ];
        }

        if ($expiryDate !== null && $expiryDate->lt($today)) {
            $daysAgo = (int) $expiryDate->diffInDays($today);
            $when = $daysAgo === 1 ? 'yesterday' : "{$daysAgo} days ago";

            if ($blockingPrerequisites->isNotEmpty()) {
                $firstBlocker = $blockingPrerequisites->first()['label'] ?? 'required documents';
                $message = "This document expired {$when}. Renew {$firstBlocker} first, then complete the Renew Document form.";
            } else {
                $message = "This document expired {$when}. Fill in the Renew Document panel to upload your new file.";
            }

            return [
                'state' => 'expired',
                'badge' => 'Expired',
                'tone' => 'danger',
                'message' => $message,
            ];
        }

        $reminderThreshold = $today->addMonthsNoOverflow($this->reminderMonths($documentType));
        if ($expiryDate !== null && $expiryDate->lte($reminderThreshold)) {
            $daysLeft = (int) $today->diffInDays($expiryDate);
            $dateText = $expiryDate->format('F j, Y');
            $lead = $daysLeft === 0
                ? "Expires today ({$dateText})."
                : ($daysLeft === 1 ? "Expires tomorrow ({$dateText})." : "Expires in {$daysLeft} days ({$dateText}).");

            $tail = $blockingPrerequisites->isNotEmpty()
                ? 'Complete the required prerequisite first before submitting your renewal.'
                : 'Fill in the Renew Document panel to upload your new file.';

            return [
                'state' => 'expiring',
                'badge' => 'Expiring',
                'tone' => 'warning',
                'message' => "{$lead} {$tail}",
            ];
        }

        $validText = $expiryDate
            ? 'This document is up to date until '.$expiryDate->format('F j, Y').'.'
            : 'This document is on file and up to date.';

        return [
            'state' => 'valid',
            'badge' => 'Active',
            'tone' => 'success',
            'message' => $validText,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQueueRow(
        Site $site,
        string $documentType,
        ?string $permitNumber,
        ?string $expiryDate,
        ?string $fileName,
        string $todayDate,
        string $threshold
    ): array {
        if ($expiryDate !== null && $expiryDate < $todayDate) {
            $state = 'expired';
            $badge = 'Expired';
            $badgeVariant = 'danger';
            $sortPriority = 0;
        } elseif ($expiryDate !== null && $expiryDate <= $threshold) {
            $state = 'expiring';
            $badge = 'Expiring';
            $badgeVariant = 'in-progress';
            $sortPriority = 1;
        } else {
            $state = 'valid';
            $badge = 'Active';
            $badgeVariant = 'resolved';
            $sortPriority = 2;
        }

        return [
            'site_id' => $site->id,
            'site_name' => $site->operating_name,
            'company_name' => $site->company?->legal_name ?? '',
            'region' => $site->region ?: ($site->city ?: 'Philippines'),
            'document_type' => $documentType,
            'document_label' => $this->documentLabel($documentType),
            'permit_number' => $permitNumber ?: 'Not recorded',
            'expiry_date' => $expiryDate,
            'expiry_sort' => $expiryDate ?? '9999-12-31',
            'file_name' => $fileName,
            'state' => $state,
            'badge' => $badge,
            'badge_variant' => $badgeVariant,
            'sort_priority' => $sortPriority,
        ];
    }

    private function formatQueueRow(array $row, CarbonImmutable $today): array
    {
        $expiry = $row['expiry_date'] === null ? null
            : CarbonImmutable::createFromFormat('!Y-m-d', $row['expiry_date'], $today->getTimezone());
        $days = $expiry === null ? null : (int) $today->diffInDays($expiry, false);
        $row['expiry_date'] = $expiry?->format('F j, Y') ?? 'No expiry';
        $row['renewal_timing'] = match (true) {
            $days === null => 'No expiry',
            $days === 0 => 'Due today',
            $days === 1 => '1 day left',
            $days === -1 => '1 day overdue',
            $days < 0 => abs($days).' days overdue',
            default => $days.' days left',
        };
        $row['url'] = route('permits-licenses.renewals.document.show', [
            'site' => $row['site_id'],
            'documentType' => $row['document_type'],
        ]);

        return $row;
    }

    private function resolveToday(?CarbonInterface $asOf): CarbonImmutable
    {
        return ($asOf
            ? CarbonImmutable::instance($asOf)
            : CarbonImmutable::now(config('compliance.sla.timezone', 'Asia/Manila'))
        )->startOfDay();
    }

    private function normalizeCalendarDate(?CarbonInterface $date, CarbonImmutable $today): ?CarbonImmutable
    {
        if ($date === null) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $date->toDateString(), $today->getTimezone())->startOfDay();
    }

    private function suggestedNextExpiryDate(string $documentType, CarbonImmutable $today): string
    {
        if ($documentType === self::TYPE_BUSINESS_PERMIT) {
            return sprintf('%04d-12-31', $today->year + 1);
        }

        return $today->addYear()->toDateString();
    }

    private function safeStorageFileSize(string $filePath): ?int
    {
        try {
            if (Storage::disk('local')->exists($filePath)) {
                return Storage::disk('local')->size($filePath);
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function formatBytes(?int $bytes): ?string
    {
        if ($bytes === null || $bytes <= 0) {
            return null;
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        return max(1, (int) round($bytes / 1024)).' KB';
    }

    private function guessMimeFromFilename(string $filename): string
    {
        return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => 'application/octet-stream',
        };
    }
}
