<?php

namespace App\Http\Controllers\PermitsLicenses;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DocumentStorageItem;
use App\Models\Site;
use App\Services\DocumentDirectory\DocumentDirectoryHelper;
use App\Services\PermitsLicenses\PermitsDocumentDirectory;
use App\Support\WorkflowPagination;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class DocumentsController extends Controller
{
    public function __invoke(
        Request $request,
        PermitsDocumentDirectory $directory,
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
        $allSections = $directory->sections();
        $section = $filters['section'] ?? '';
        $section = $year && isset($allSections[$section]) ? $section : '';
        $sections = $section === '' ? $allSections : [$section => $allSections[$section]];
        $folders = collect();
        $files = null;
        $crumbs = $request->user()?->isSystemAdministrator()
            ? [
                ['name' => $directory->title(), 'url' => route('admin.documents.index')],
                ['name' => 'Permits & Licenses', 'url' => route('permits-licenses.documents.index', ['group' => $group])],
            ]
            : [['name' => $directory->title(), 'url' => route('permits-licenses.documents.index', ['group' => $group])]];

        if ($company && $group === 'company') {
            $crumbs[] = $this->folder($company->documentFolderName(), [$company]);
        }

        if ($site) {
            if ($isGrouped) {
                $key = DocumentDirectoryHelper::siteGroupKey($site, $group);
                $crumbs[] = $this->groupFolder($group, $key, $groupLabels[$key] ?? $key);
            }
            $crumbs[] = $this->dealerFolder($site, $company, $groupQuery);
            $uploads = $directory->files($site);
            $years = $directory->years($site, $uploads);

            if ($year !== null) {
                abort_unless($years->containsStrict($year), 404);
                $crumbs[] = $this->folder($year, [$company, $site, $year, ...$groupQuery]);
                $visible = $uploads
                    ->filter(fn (array $file): bool => $file['date']->format('Y') === $year && isset($sections[$file['section']]))
                    ->map(function (array $file): array {
                        unset($file['path']);

                        return $file;
                    })
                    ->filter(fn (array $file): bool => $search === ''
                        || Str::contains($file['title'].' '.$file['file_name'], $search, ignoreCase: true));

                $files = WorkflowPagination::fromRows(
                    $request,
                    DocumentDirectoryHelper::sortCollection($visible, $sort, 'title', 'date'),
                    compact('search', 'sort', 'section') + $groupQuery,
                    $directory->perPage(),
                );
            } else {
                $folders = $years->map(fn (string $folderYear): array => $this->folder($folderYear, [$company, $site, $folderYear, ...$groupQuery]));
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

        $showStorage = $group === 'company' || $site !== null;
        $isClosedSite = $site?->isDealerClosed() ?? false;
        $canStore = $showStorage && ! $isClosedSite;
        $storageFolders = $storageFiles = collect();
        $storage = $request->integer('storage');
        abort_if($storage && ! $showStorage, 404);
        $location = array_filter(['company' => $company, 'site' => $site, 'year' => $year, ...$groupQuery]);

        if ($showStorage) {
            $scope = $site
                ? DocumentStorageItem::siteLocation($site, $year)
                : ($company ? 'company:'.$company->id : 'root');

            $storageResult = DocumentDirectoryHelper::storageTrailAndItems(
                $directory->department(),
                $scope,
                $storage,
                $search,
                $sort,
                $section,
                fn (DocumentStorageItem $item): array => $this->folder($item->title, $location + ['storage' => $item->id]),
                fn (DocumentStorageItem $item): array => $item->properties(
                    $isClosedSite ? '' : route('permits-licenses.documents.storage.rename', $item),
                    $isClosedSite || ! $item->path ? null : route('permits-licenses.documents.storage.replace', $item),
                ),
                fn (DocumentStorageItem $item): array => $item->directoryFile(
                    $isClosedSite ? '' : route('permits-licenses.documents.storage.rename', $item),
                    $isClosedSite || ! $item->path ? null : route('permits-licenses.documents.storage.replace', $item),
                    route('permits-licenses.documents.storage.file', $item),
                    route('permits-licenses.documents.storage.file', [$item, 'download' => 1]),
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
        $storageStoreUrl = route('permits-licenses.documents.storage.store', Arr::only($location, ['company', 'site', 'group']));
        $canCreateCompany = $directory->supportsCreateCompany();
        $canArchive = $site !== null && ! $isClosedSite;
        $archiveDocumentTypes = $canArchive ? $directory->archiveDocumentTypes() : [];
        $archiveStoreUrl = $canArchive ? route('permits-licenses.documents.archives.store', $site) : null;
        $currentManilaYear = now(config('compliance.sla.timezone', 'Asia/Manila'))->year;
        $archiveDefaultYear = $year !== null && (int) $year < $currentManilaYear ? (int) $year : null;
        $customFolder = null;
        $dealerApplication = null;
        $dealerHeader = $site ? [
            'name' => $site->operating_name ?: 'Untitled Dealer Entry',
            'reference' => $site->dealerApplication?->reference_code ?: $site->reference_code,
            'ownership' => $site->property_tenure === Site::TENURE_OWNED ? 'Owned' : 'Lease',
            'company_name' => $company?->legal_name ?? '',
            'address' => $site->lease?->site_address ?: $site->lease_reference_address,
        ] : null;

        $showGroupSelect = ! $company && ! $site && $groupFolder === '' && ! $storage;

        return response()->view('documents-directory.index', compact(
            'canStore', 'storage', 'storageFolders', 'storageFiles', 'location',
            'site', 'company', 'dealerApplication', 'year', 'folders', 'files', 'sections', 'crumbs',
            'search', 'sort', 'section', 'group', 'groupOptions', 'groupFolder', 'folderType', 'customFolder',
            'allSections', 'storageFoldersHeading', 'storagePanelTitle', 'storageStoreUrl', 'canCreateCompany', 'dealerHeader',
            'canArchive', 'archiveDocumentTypes', 'archiveStoreUrl', 'archiveDefaultYear', 'showGroupSelect',
        ))->header('Cache-Control', 'private, no-store');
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

    private function folder(string $name, array $parameters, ?CarbonInterface $date = null): array
    {
        return ['name' => $name, 'url' => route('permits-licenses.documents.index', $parameters), 'date' => $date];
    }
}
