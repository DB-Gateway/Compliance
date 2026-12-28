<?php

namespace App\Http\Controllers\SalesSupport;

use App\Http\Controllers\Controller;
use App\Models\BusinessPermitApplication;
use App\Models\Company;
use App\Models\DocumentStorageItem;
use App\Models\LtoAccreditation;
use App\Models\LtoDraftItem;
use App\Models\LtoInventoryTask;
use App\Models\LtoPreset;
use App\Models\Site;
use App\Services\DocumentDirectory\DocumentDirectoryHelper;
use App\Services\DocumentDirectory\PrivateFileResponder;
use App\Services\PermitsLicenses\CompanyDocumentDirectory as PermitsCompanyDocumentDirectory;
use App\Services\PermitsLicenses\PermitComplianceStorage;
use App\Services\SalesSupport\LtoBusinessPermitDocuments;
use App\Services\SalesSupport\SalesSupportDocumentDirectory;
use App\Support\WorkflowPagination;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentsController extends Controller
{
    public function __invoke(
        Request $request,
        SalesSupportDocumentDirectory $directory,
        ?Company $company = null,
        ?Site $site = null,
        ?string $year = null,
    ): Response {
        $visibleSites = $directory->visibleSites();
        if ($site !== null) {
            abort_unless($visibleSites->contains('id', $site->id), 404);
            abort_if($company && (int) $site->company_id !== (int) $company->id, 404);
            $company ??= $site->company;
        }

        $isPhotos = $year === SalesSupportDocumentDirectory::PHOTOS_FOLDER;
        $filters = array_map('trim', array_filter($request->only(['search', 'sort', 'section', 'group', 'folder']), 'is_string'));
        $search = $filters['search'] ?? '';
        $groupOptions = DocumentDirectoryHelper::GROUP_OPTIONS;
        $groupLabels = DocumentDirectoryHelper::groupLabels($filters['group'] ?? '');
        $defaultGroup = $company || $request->integer('storage') ? 'company' : 'dealer';
        $group = $filters['group'] ?? $defaultGroup;
        if (($company && ! $site) || ($group !== 'dealer' && ! isset($groupOptions[$group]))) {
            $group = $defaultGroup;
        }
        $groupQuery = $group === 'company' ? [] : ['group' => $group];
        $isGrouped = ! in_array($group, ['company', 'dealer'], true);
        $groupFolder = $isGrouped && ! $site ? ($filters['folder'] ?? '') : '';
        $folderType = match (true) {
            $site !== null => 'year',
            $company !== null, $groupFolder !== '', $group === 'dealer' => 'dealer',
            $isGrouped => match ($group) {
                'hub' => 'facility hub',
                'class' => 'facility class',
                default => $group,
            },
            default => 'company',
        };
        $defaultSort = match (true) {
            $year !== null => 'updated_desc',
            $site !== null => 'name_desc',
            default => 'name_asc',
        };
        $sort = $filters['sort'] ?? '';
        $sort = in_array($sort, ['name_asc', 'name_desc', 'updated_desc'], true) ? $sort : $defaultSort;

        $activeTerm = null;
        $allSections = $directory->sections();
        $section = '';
        $sections = $allSections;
        $folders = collect();
        $photosFolderEntry = null;
        $files = null;

        $crumbs = $request->user()?->isSystemAdministrator()
            ? [
                ['name' => $directory->title(), 'url' => route('admin.documents.index')],
                ['name' => 'Sales Support', 'url' => route('sales-support.documents.index', ['group' => $group])],
            ]
            : [['name' => $directory->title(), 'url' => route('sales-support.documents.index', ['group' => $group])]];

        if ($company && $group === 'company') {
            $crumbs[] = $this->folder($company->documentFolderName(), [$company]);
        }

        if ($site) {
            if ($isGrouped) {
                $key = DocumentDirectoryHelper::siteGroupKey($site, $group);
                $crumbs[] = $this->groupFolder($group, $key, $groupLabels[$key] ?? $key);
            }
            $crumbs[] = $this->dealerFolder($site, $company, $groupQuery);

            $ltoState = $directory->siteLtoState($site);
            $terms = $directory->terms($site, $ltoState);

            if ($isPhotos) {
                $crumbs[] = $this->folder('Photos', [$company, $site, SalesSupportDocumentDirectory::PHOTOS_FOLDER, ...$groupQuery]);
                $allSections = $directory->sectionsForFolder(null, isPhotos: true);
                $section = $filters['section'] ?? '';
                $section = isset($allSections[$section]) ? $section : '';
                $sections = $section === '' ? $allSections : [$section => $allSections[$section]];

                $files = $this->paginateDirectoryFiles(
                    $request,
                    $directory->photoFiles($site, $ltoState),
                    $sections,
                    $search,
                    $sort,
                    $section,
                    $groupQuery,
                    $directory->perPage(),
                );
            } elseif ($year !== null) {
                abort_unless($terms->has($year), 404);
                $activeTerm = $terms->get($year);
                $crumbs[] = $this->folder($year, [$company, $site, $year, ...$groupQuery]);
                $allSections = $directory->sectionsForFolder($activeTerm, isPhotos: false);
                $section = $filters['section'] ?? '';
                $section = isset($allSections[$section]) ? $section : '';
                $sections = $section === '' ? $allSections : [$section => $allSections[$section]];

                $files = $this->paginateDirectoryFiles(
                    $request,
                    $directory->filesForYear($site, $year, $ltoState, $terms),
                    $sections,
                    $search,
                    $sort,
                    $section,
                    $groupQuery,
                    $directory->perPage(),
                );
            } else {
                $folders = $terms->values()->map(fn (array $term): array => $this->folder(
                    $term['year'],
                    [$company, $site, $term['year'], ...$groupQuery],
                    $term['date'],
                ) + [
                    'status_badge' => $term['status_badge'],
                    'status_variant' => $term['status_variant'],
                    'folder_type_label' => $term['section1_label'].' ('.$term['status_badge'].')',
                ]);

                $photoCount = $directory->photoFiles($site, $ltoState)->count();
                $photosFolderEntry = $this->folder(
                    'Photos',
                    [$company, $site, SalesSupportDocumentDirectory::PHOTOS_FOLDER, ...$groupQuery],
                    $site->updated_at,
                ) + [
                    'icon' => 'camera',
                    'is_permanent' => true,
                    'item_count_label' => $photoCount.' '.Str::plural('photo', $photoCount),
                    'folder_type_label' => 'Permanent dealership photos',
                ];
            }
        } elseif ($folderType === 'company') {
            $dealerCounts = $visibleSites->groupBy('company_id')->map->count();
            $folders = Company::query()
                ->orderBy('legal_name')
                ->get()
                ->map(fn (Company $item): array => $this->folder(
                    $item->documentFolderName().($item->is_active ? '' : ' — Archived'),
                    [$item],
                    $item->updated_at,
                ) + ['dealer_count' => $dealerCounts->get($item->id, 0)]);
        } else {
            $dealers = $visibleSites->when($company, fn (Collection $sites): Collection => $sites->where('company_id', $company->id)->values());

            if ($isGrouped) {
                $groups = $dealers->groupBy(fn (Site $dealer): string => DocumentDirectoryHelper::siteGroupKey($dealer, $group));
                $labels = $groupLabels + $groups->keys()->mapWithKeys(fn ($key): array => [$key => (string) $key])->all();
                if ($groupFolder === '') {
                    $folders = collect($labels)->map(fn (string $label, $key): array => $this->groupFolder(
                        $group,
                        (string) $key,
                        $label,
                        $groups->get($key)?->max('updated_at'),
                    ) + ['dealer_count' => $groups->get($key)?->count() ?? 0]);
                } else {
                    abort_unless(isset($labels[$groupFolder]), 404);
                    $crumbs[] = $this->groupFolder($group, $groupFolder, $labels[$groupFolder]);
                    $dealers = $groups->get($groupFolder, collect());
                }
            }

            if ($folderType === 'dealer') {
                $yearSpans = $directory->yearSpans($dealers);
                $folders = $dealers->map(fn (Site $dealer): array => $this->dealerFolder($dealer, $dealer->company, $groupQuery) + [
                    'year_span' => $yearSpans[$dealer->id] ?? null,
                ]);
            }
        }

        $folders = DocumentDirectoryHelper::sortCollection(
            DocumentDirectoryHelper::filterFolders($folders, $search),
            $sort,
            'name',
            $site ? 'name' : 'date',
        );

        if ($folderType === 'region') {
            $folders = DocumentDirectoryHelper::sortRegionFolders($folders, $sort);
        }

        if ($photosFolderEntry !== null) {
            if ($search === '' || Str::contains($photosFolderEntry['name'], $search, ignoreCase: true)) {
                $folders = $folders->push($photosFolderEntry)->values();
            }
        }

        $showStorage = $group === 'company' || $site !== null;
        $isClosedSite = $site?->isDealerClosed() ?? false;
        $isLockedArchivedYear = (bool) ($activeTerm['locked_archive'] ?? false);
        $isReadOnlyLocation = $isClosedSite || $isLockedArchivedYear;
        $canStore = $showStorage && ! $isReadOnlyLocation;
        $storageFolders = $storageFiles = collect();
        $storage = $request->integer('storage');
        abort_if($storage && ! $showStorage, 404);
        $location = array_filter(['company' => $company, 'site' => $site, 'year' => $year, ...$groupQuery]);

        if ($showStorage) {
            $scope = match (true) {
                $site !== null && $isPhotos => DocumentStorageItem::sitePhotosLocation($site),
                $site !== null => DocumentStorageItem::siteLocation($site, $year),
                $company !== null => 'company:'.$company->id,
                default => 'root',
            };

            $storageResult = DocumentDirectoryHelper::storageTrailAndItems(
                $directory->department(),
                $scope,
                $storage,
                $search,
                $sort,
                $section,
                fn (DocumentStorageItem $item): array => $this->folder($item->title, $location + ['storage' => $item->id]),
                fn (DocumentStorageItem $item): array => $item->properties(
                    $isReadOnlyLocation ? '' : route('sales-support.documents.storage.rename', $item),
                    $isReadOnlyLocation || ! $item->path ? null : route('sales-support.documents.storage.replace', $item),
                ),
                fn (DocumentStorageItem $item): array => $item->directoryFile(
                    $isReadOnlyLocation ? '' : route('sales-support.documents.storage.rename', $item),
                    $isReadOnlyLocation || ! $item->path ? null : route('sales-support.documents.storage.replace', $item),
                    route('sales-support.documents.storage.file', $item),
                    route('sales-support.documents.storage.file', [$item, 'download' => 1]),
                ),
            );

            if ($storage) {
                array_push($crumbs, ...$storageResult['trail']);
                $folders = collect();
                $folderType = 'folder';
                $files = null;
                $section = '';
            }
            $storageFolders = $storageResult['folders'];
            $storageFiles = $storageResult['files'];
        }

        $storageFoldersHeading = $directory->storageFoldersHeading();
        $storagePanelTitle = $directory->storagePanelTitle();
        $workflowScopeLabel = 'LTO workflows';
        $storageStoreUrl = route('sales-support.documents.storage.store', Arr::only($location, ['company', 'site', 'group']));
        $canCreateCompany = $directory->supportsCreateCompany();
        $canArchive = $site !== null && ! $isClosedSite && ! $isPhotos && ! $isLockedArchivedYear;
        $archiveDocumentTypes = $canArchive ? $directory->archiveDocumentTypes() : [];
        $archiveStoreUrl = $canArchive ? route('sales-support.documents.archives.store', $site) : null;
        $currentManilaYear = now(config('compliance.sla.timezone', 'Asia/Manila'))->year;
        $archiveDefaultYear = $year !== null && ! $isPhotos && (int) $year < $currentManilaYear ? (int) $year : null;
        $customFolder = null;
        $dealerApplication = null;
        $dealerHeader = $this->buildDealerHeader($site, $company, $activeTerm);

        $showGroupSelect = ! $company && ! $site && $groupFolder === '' && ! $storage;
        $presetSectionTitle = $showGroupSelect ? 'LTO Presets' : null;
        $presetFolders = $showGroupSelect ? $this->buildPresetFolders($search) : collect();

        return response()->view('documents-directory.index', compact(
            'canStore', 'storage', 'storageFolders', 'storageFiles', 'location',
            'site', 'company', 'dealerApplication', 'year', 'folders', 'files', 'sections', 'crumbs',
            'search', 'sort', 'section', 'group', 'groupOptions', 'groupFolder', 'folderType', 'customFolder',
            'allSections', 'storageFoldersHeading', 'storagePanelTitle', 'workflowScopeLabel', 'storageStoreUrl',
            'canCreateCompany', 'dealerHeader', 'canArchive', 'archiveDocumentTypes', 'archiveStoreUrl',
            'archiveDefaultYear', 'showGroupSelect', 'presetSectionTitle', 'presetFolders',
        ))->header('Cache-Control', 'private, no-store');
    }

    public function draftFile(
        Request $request,
        SalesSupportDocumentDirectory $directory,
        Site $site,
        LtoDraftItem $draft,
        int $index,
    ): StreamedResponse {
        abort_unless($directory->isSiteVisible($site), 404);
        abort_unless($directory->draftBelongsToSite($site, $draft), 404);

        $file = $draft->files[$index] ?? null;
        $path = is_array($file) ? ($file['path'] ?? null) : null;
        abort_unless(is_string($path) && $path !== '', 404);

        $name = (string) ($file['name'] ?? basename($path));

        return PrivateFileResponder::stream(
            $path,
            $name,
            'sales-support/lto',
            $request->boolean('preview'),
        );
    }

    public function permitFile(
        Request $request,
        SalesSupportDocumentDirectory $directory,
        LtoBusinessPermitDocuments $businessPermits,
        PermitComplianceStorage $storage,
        Site $site,
        string $fileType,
    ): StreamedResponse {
        abort_unless($directory->isSiteVisible($site), 404);
        abort_unless(in_array($fileType, ['ctc', 'receipt'], true), 404);

        $permitId = $request->integer('permit');
        $permit = $permitId > 0
            ? BusinessPermitApplication::where('site_id', $site->id)->find($permitId)
            : $businessPermits->permitForSite($site);
        abort_unless($permit, 404);
        abort_if(
            $permit->permit_file_sha256 === PermitsCompanyDocumentDirectory::RENEWAL_SAMPLE_SHA256,
            404,
        );

        [$available, $path, $name] = match ($fileType) {
            'ctc' => [$permit->hasCtc(), $permit->ctc_file_path, $permit->ctc_original_file_name ?: basename((string) $permit->ctc_file_path)],
            'receipt' => [$permit->hasReceipt(), $permit->receipt_file_path, $permit->receipt_original_file_name ?: basename((string) $permit->receipt_file_path)],
        };
        abort_unless($available && filled($path) && filled($name), 404);

        return $request->boolean('preview')
            ? $storage->inline((string) $path, (string) $name)
            : $storage->download((string) $path, (string) $name);
    }

    public function permitSnapshotFile(
        Request $request,
        SalesSupportDocumentDirectory $directory,
        PermitComplianceStorage $storage,
        Site $site,
        LtoDraftItem $draft,
        string $fileType,
    ): StreamedResponse {
        abort_unless($directory->isSiteVisible($site), 404);
        abort_unless(in_array($fileType, ['ctc', 'receipt'], true), 404);
        abort_unless(strtoupper($draft->reference) === LtoDraftItem::renewalReference($site->reference_code), 404);
        abort_unless($draft->item_key === LtoDraftItem::ACCREDITATION_KEY, 404);

        $file = $draft->permit_evidence[$fileType] ?? null;
        abort_unless(is_array($file) && filled($file['path'] ?? null), 404);

        $name = (string) ($file['name'] ?? basename((string) $file['path']));

        return $request->boolean('preview')
            ? $storage->inline((string) $file['path'], $name)
            : $storage->download((string) $file['path'], $name);
    }

    public function inventoryFile(
        Request $request,
        SalesSupportDocumentDirectory $directory,
        Site $site,
        LtoInventoryTask $task,
    ): StreamedResponse {
        abort_unless($directory->isSiteVisible($site), 404);
        $accreditation = LtoAccreditation::where('site_id', $site->id)->first();
        abort_unless($accreditation && (int) $task->lto_accreditation_id === (int) $accreditation->id, 404);

        return $task->signedResponse($request->boolean('preview'));
    }

    private function dealerFolder(Site $site, ?Company $company, array $groupQuery): array
    {
        return $this->folder(
            $site->operating_name ?: 'Untitled Dealer Entry',
            array_filter([$company, $site, ...$groupQuery]),
            $site->updated_at,
        ) + [
            'reference' => $site->dealerApplication?->reference_code ?: $site->reference_code,
            'company' => $groupQuery && $company ? $company->documentFolderName() : '',
        ];
    }

    private function groupFolder(string $group, string $key, string $label, ?CarbonInterface $date = null): array
    {
        return $this->folder($label, [
            'group' => $group,
            'folder' => $key,
        ], $date);
    }

    private function paginateDirectoryFiles(
        Request $request,
        Collection $entries,
        array $sections,
        string $search,
        string $sort,
        string $section,
        array $groupQuery,
        int $perPage,
    ): mixed {
        $visible = $entries
            ->filter(fn (array $file): bool => isset($sections[$file['section']]))
            ->map(function (array $file): array {
                unset($file['path']);

                return $file;
            })
            ->filter(fn (array $file): bool => $search === ''
                || Str::contains($file['title'].' '.$file['file_name'], $search, ignoreCase: true));

        return WorkflowPagination::fromRows(
            $request,
            DocumentDirectoryHelper::sortCollection($visible, $sort, 'title', 'date'),
            compact('search', 'sort', 'section') + $groupQuery,
            $perPage,
        );
    }

    /** @return ?array<string, mixed> */
    private function buildDealerHeader(?Site $site, ?Company $company, ?array $activeTerm): ?array
    {
        if (! $site) {
            return null;
        }

        return [
            'name' => $site->operating_name ?: 'Untitled Dealer Entry',
            'reference' => $site->dealerApplication?->reference_code ?: $site->reference_code,
            'ownership' => $site->property_tenure === Site::TENURE_OWNED ? 'Owned' : 'Lease',
            'company_name' => $company?->legal_name ?? '',
            'address' => $site->lease?->site_address ?: $site->lease_reference_address,
            'status_badge' => $activeTerm['status_badge'] ?? null,
            'status_variant' => $activeTerm['status_variant'] ?? null,
        ];
    }

    private function buildPresetFolders(string $search): Collection
    {
        $groupedPresets = LtoPreset::query()
            ->get(['category', 'name', 'designation', 'updated_at'])
            ->groupBy('category');

        return collect(LtoPreset::FOLDERS)
            ->map(function (array $meta, string $slug) use ($groupedPresets): array {
                $items = $groupedPresets->get($meta['category'], collect());
                $count = $items->count();

                return [
                    'name' => $meta['name'],
                    'url' => route('sales-support.documents.presets.index', $slug),
                    'date' => $items->max('updated_at'),
                    'icon' => $meta['icon'],
                    'item_count_label' => $count.' '.Str::plural('preset', $count),
                    'folder_type_label' => 'LTO Presets folder',
                    'search_text' => $meta['name'].' '.$items->pluck('name')->implode(' '),
                ];
            })
            ->when($search !== '', fn (Collection $items): Collection => $items->filter(
                fn (array $entry): bool => Str::contains($entry['search_text'], $search, ignoreCase: true)
            ))
            ->values();
    }

    private function folder(string $name, array $parameters, ?CarbonInterface $date = null): array
    {
        return ['name' => $name, 'url' => route('sales-support.documents.index', $parameters), 'date' => $date];
    }
}
